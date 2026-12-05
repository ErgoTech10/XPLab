<?php
/*
 * Modèle « Creneaux » : planification des séances (créneaux), utilisé par le chercheur ET par le gestionnaire.
 *
 * Règles principales :
 *   - un créneau à distance est créé directement par le chercheur (avec un lien HTTPS) ;
 *   - un créneau en salle passe par une PROPOSITION : le chercheur la fait (ou la reçoit du gestionnaire),
 *     le chercheur donne son accord, puis le gestionnaire la valide ;
 *   - on vérifie toujours : dates de l'étude, durée de séance, salle libre et assez grande, matériel disponible ;
 *   - modifier ou annuler un créneau prévient les participants inscrits.
 * Les écritures se font sous verrou (laboratoire + étude) pour éviter deux réservations en même temps.
 */
declare(strict_types=1);

final class Creneaux
{
    /**
     * Morceau de requête SQL : vrai si la salle et tout le matériel d'un créneau sont DISPONIBLES.
     * Utilisé aussi par le modèle Participant pour ne proposer que des créneaux réalisables.
     */
    public const AVAILABLE_RESOURCES = <<<'SQL'
        (c.id_salle IS NULL OR s.etat = 'DISPONIBLE') AND NOT EXISTS (
            SELECT 1 FROM AffectationEquipement a JOIN Equipement m USING (id_equipement)
            WHERE a.id_experimentation = c.id_experimentation AND a.numero = c.numero
                AND m.etat <> 'DISPONIBLE'
        )
        SQL;

    private PDO $db;
    private int $idUtilisateur;
    /** 'researcher' (chercheur) ou 'manager' (gestionnaire) */
    private string $role;
    private int $laboratoire;

    public function __construct(PDO $db, int $actor, string $role)
    {
        $this->db = $db;
        $this->idUtilisateur = $actor;
        $this->role = $role;

        if ($role === 'researcher') {
            $sql = 'SELECT id_laboratoire FROM Chercheur r JOIN Utilisateur u USING (id_utilisateur) WHERE r.id_utilisateur = ? AND u.actif = 1';
        } elseif ($role === 'manager') {
            $sql = 'SELECT id_laboratoire FROM Gestionnaire r JOIN Utilisateur u USING (id_utilisateur) WHERE r.id_utilisateur = ? AND u.actif = 1';
        } else {
            throw new LogicException('Rôle de planification invalide.');
        }
        $lignes = $this->lire($sql, [$actor]);
        $this->laboratoire = (int) ($lignes[0]['id_laboratoire'] ?? 0);
        if (!$this->laboratoire) {
            fault('Accès au laboratoire indisponible.', 'Laboratory access is unavailable.');
        }
    }

    /**
     * Convertit une date saisie dans un champ « datetime-local » (heure de Paris, ex. 2026-11-20T14:30)
     * en date UTC pour la base (ex. 2026-11-20 13:30:00).
     * Au changement d'heure, certaines heures n'existent pas (printemps) ou existent deux fois (automne) : on les refuse.
     */
    public static function fromLocal(string $value): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
            fault('Renseigne une date et une heure valides.', 'Enter a valid date and time.');
        }
        $heureSaisie = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if ($heureSaisie === false || $heureSaisie->format('Y-m-d\TH:i') !== $value) {
            fault('Renseigne une date et une heure valides.', 'Enter a valid date and time.');
        }

        $paris = new DateTimeZone('Europe/Paris');
        $timestamp = $heureSaisie->getTimestamp();

        // décalages horaires possibles autour de cette date (+1 h en hiver, +2 h en été)
        $decalages = [];
        foreach ($paris->getTransitions($timestamp - 86400, $timestamp + 86400) as $transition) {
            $decalages[$transition['offset']] = $transition['offset'];
        }

        // on garde les instants UTC qui, affichés à Paris, redonnent exactement l'heure saisie
        $instantsPossibles = [];
        foreach ($decalages as $decalage) {
            $instant = $heureSaisie->setTimestamp($timestamp - $decalage);
            if ($instant->setTimezone($paris)->format('Y-m-d\TH:i') === $value) {
                $instantsPossibles[] = $instant;
            }
        }
        if (count($instantsPossibles) !== 1) {
            fault('Cette heure est ambiguë ou inexistante à cause du changement d’heure. Choisis-en une autre.',
                'This time is ambiguous or unavailable because of daylight saving. Choose another time.');
        }
        return $instantsPossibles[0]->format('Y-m-d H:i:s');
    }

    /** Salles du laboratoire. */
    public function rooms(): array
    {
        return $this->lire('SELECT * FROM Salle WHERE id_laboratoire = ? ORDER BY nom', [$this->laboratoire]);
    }

    /** Équipements du laboratoire. */
    public function equipment(): array
    {
        return $this->lire('SELECT * FROM Equipement WHERE id_laboratoire = ? ORDER BY designation, reference', [$this->laboratoire]);
    }

    /** Un créneau, avec la liste des équipements affectés (clé 'equipment_ids'), ou null. */
    public function slot(int $study, int $number): ?array
    {
        $this->etude($study); // vérifie que l'utilisateur a le droit de voir cette étude
        $lignes = $this->lire('SELECT * FROM Creneau WHERE id_experimentation = ? AND numero = ?', [$study, $number]);
        if (count($lignes) === 0) {
            return null;
        }
        $creneau = $lignes[0];

        $equipements = $this->lire('SELECT id_equipement FROM AffectationEquipement WHERE id_experimentation = ? AND numero = ? ORDER BY id_equipement',
            [$study, $number]);
        $creneau['equipment_ids'] = [];
        foreach ($equipements as $ligne) {
            $creneau['equipment_ids'][] = (int) $ligne['id_equipement'];
        }
        return $creneau;
    }

    /** Le chercheur crée directement un créneau À DISTANCE. Renvoie le numéro du créneau. */
    public function create(int $study, ?int $room, string $start, string $end, int $places, array $equip = [], ?string $virtualLink = null): int
    {
        $this->reserveAuRole('researcher');
        if ($room !== null) {
            fault('Soumets la demande de salle au gestionnaire.', 'Submit the room request to the lab manager.');
        }
        return $this->modifier($study, function () use ($study, $room, $start, $end, $places, $equip, $virtualLink): int {
            $equipements = $this->listeEquipements($equip);
            $this->verifierCreneau($study, $room, $start, $end, $places, $equipements, $virtualLink);
            return $this->insererCreneau($study, $room, $start, $end, $places, $equipements, $virtualLink);
        });
    }

    /**
     * Proposition d'un créneau EN SALLE.
     *   - faite par le chercheur : son accord est donné d'office, le gestionnaire est prévenu ;
     *   - faite par le gestionnaire : le chercheur est prévenu et doit donner son accord.
     * Renvoie l'identifiant de la proposition.
     */
    public function propose(int $study, int $room, string $start, string $end, int $places, array $equip = [], string $note = ''): int
    {
        return $this->modifier($study, function () use ($study, $room, $start, $end, $places, $equip, $note): int {
            $equipements = $this->listeEquipements($equip);
            $idChercheur = (int) $this->etude($study)['id_chercheur'];
            $this->verifierCreneau($study, $room, $start, $end, $places, $equipements, null);
            $commentaire = $this->noteFacultative($note);

            $accordDuChercheur = null;
            if ($this->role === 'researcher') {
                $accordDuChercheur = gmdate('Y-m-d H:i:s');
            }
            $this->ecrire('INSERT INTO PropositionCreneau
                (id_experimentation, id_salle, id_chercheur, cree_par, debut, fin, places, equipements, commentaire, accord_le)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$study, $room, $idChercheur, $this->idUtilisateur,
                $start, $end, $places, json_encode($equipements, JSON_THROW_ON_ERROR), $commentaire, $accordDuChercheur]);
            $idProposition = (int) $this->db->lastInsertId();

            if ($this->role === 'researcher') {
                $this->prevenirLesGestionnaires($study, 'Demande de créneau à traiter', $this->horaireLisible($start, $end));
            } else {
                $this->prevenirLeChercheur($study, 'Accord requis pour un créneau proposé', $this->horaireLisible($start, $end));
            }
            return $idProposition;
        });
    }

    /** Propositions de créneaux (toutes celles du laboratoire, ou celles d'une étude), en attente d'abord. */
    public function requests(?int $study = null): array
    {
        $sql = $this->requeteDesPropositions();
        $parametres = $this->parametresDesPropositions();
        if ($study !== null) {
            $sql .= ' AND p.id_experimentation = ?';
            $parametres[] = $study;
        }
        $sql .= " ORDER BY (p.statut = 'ATTENTE') DESC, p.debut, p.id_proposition DESC";
        return $this->lire($sql, $parametres);
    }

    /** Le chercheur retire une de ses propositions en attente. */
    public function withdraw(int $proposal): void
    {
        $this->reserveAuRole('researcher');
        $idEtude = (int) $this->proposition($proposal)['id_experimentation'];
        $this->modifier($idEtude, function () use ($proposal): void {
            $this->propositionEnAttente($proposal);
            $this->ecrire("UPDATE PropositionCreneau SET statut = 'ANNULEE', traite_le = UTC_TIMESTAMP() WHERE id_proposition = ?", [$proposal]);
        });
    }

    /** Le chercheur donne son accord à une proposition faite par le gestionnaire. */
    public function agree(int $proposal): void
    {
        $this->reserveAuRole('researcher');
        $idEtude = (int) $this->proposition($proposal)['id_experimentation'];
        $this->modifier($idEtude, function () use ($idEtude, $proposal): void {
            $demande = $this->propositionEnAttente($proposal);
            if ($demande['accord_le'] !== null || $demande['debut'] <= gmdate('Y-m-d H:i:s')) {
                fault('Cette demande ne peut plus recevoir d’accord.', 'Agreement can no longer be given for this request.');
            }
            $this->ecrire('UPDATE PropositionCreneau SET accord_le = UTC_TIMESTAMP() WHERE id_proposition = ?', [$proposal]);
            $this->prevenirLesGestionnaires($idEtude, 'Accord du chercheur reçu', $this->horaireLisible($demande['debut'], $demande['fin']));
        });
    }

    /**
     * Le gestionnaire valide ou refuse une proposition.
     * Pour valider, l'accord du chercheur est obligatoire (exigence FD_GL10).
     * Si l'étude est ouverte et les dates dans sa période, on utilise notre procédure stockée gl_creer_creneau.
     */
    public function decide(int $proposal, bool $accept, string $note): void
    {
        $this->reserveAuRole('manager');
        $idEtude = (int) $this->proposition($proposal)['id_experimentation'];

        $this->modifier($idEtude, function () use ($idEtude, $proposal, $accept, $note): void {
            $demande = $this->propositionEnAttente($proposal);
            $noteTechnique = $this->noteFacultative($note);
            $message = $this->horaireLisible($demande['debut'], $demande['fin']);
            if ($noteTechnique) {
                $message .= "\n" . $noteTechnique;
            }

            $equipements = [];
            if ($accept) {
                if ($demande['accord_le'] === null) {
                    fault('Le chercheur doit donner son accord avant la validation.', 'The researcher must approve before validation.');
                }
                $idSalle = (int) $demande['id_salle'];
                $places = (int) $demande['places'];
                $equipements = $this->listeEquipements(json_decode($demande['equipements'], true, flags: JSON_THROW_ON_ERROR));
                // on revérifie tout : la situation a pu changer depuis la proposition
                $etude = $this->verifierCreneau($idEtude, $idSalle, $demande['debut'], $demande['fin'], $places, $equipements, null);

                // Notre procédure gl_creer_creneau ne crée des créneaux que pour une étude ouverte, dans sa période.
                $dansLaPeriode = substr($demande['debut'], 0, 10) >= $etude['date_debut']
                    && substr($demande['fin'], 0, 10) <= $etude['date_fin'];
                if ($etude['statut'] === 'OUVERTE' && $dansLaPeriode) {
                    BaseDeDonnees::callProcedure($this->db, 'gl_creer_creneau',
                        [$this->idUtilisateur, $idEtude, $this->numeroSuivant($idEtude), $idSalle, $demande['debut'], $demande['fin'], $places],
                        ['proposition' => $proposal, 'acteur' => $this->idUtilisateur, 'chercheur' => (int) $demande['id_chercheur'],
                            'equipements' => $equipements, 'note' => $noteTechnique, 'message' => $message]);
                    return;
                }
            }

            // Refus, ou validation pour une étude encore en brouillon : on fait l'écriture nous-mêmes.
            BaseDeDonnees::transaction($this->db, function () use ($idEtude, $proposal, $demande, $accept, $noteTechnique, $message, $equipements): void {
                $numeroCreneau = null;
                if ($accept) {
                    $numeroCreneau = $this->insererCreneau($idEtude, (int) $demande['id_salle'], $demande['debut'], $demande['fin'],
                        (int) $demande['places'], $equipements, null);
                }
                $statut = $accept ? 'VALIDEE' : 'REFUSEE';
                $this->ecrire('UPDATE PropositionCreneau
                    SET statut = ?, id_gestionnaire = ?, traite_le = UTC_TIMESTAMP(), note_technique = ?, numero_creneau = ?
                    WHERE id_proposition = ?', [$statut, $this->idUtilisateur, $noteTechnique, $numeroCreneau, $proposal]);

                $titre = $accept ? 'Créneau validé par le gestionnaire' : 'Demande de créneau refusée';
                Notifications::send($this->db, (int) $demande['id_chercheur'], 'planning', $titre, $message, $idEtude, $this->idUtilisateur);
            });
        }, null, false); // pas de transaction globale : la procédure stockée gère la sienne
    }

    /**
     * Modifie un créneau futur (horaire, salle, places, matériel, lien).
     * Cas particulier : si le gestionnaire ajoute seulement UN équipement libre, on passe par notre
     * procédure stockée gl_affecter_equipement.
     */
    public function edit(int $study, int $number, ?int $room, string $start, string $end, int $places, array $equip = [], ?string $virtualLink = null): void
    {
        $this->modifierCreneauExistant($study, $number, function (array $ancien) use ($study, $number, $room, $start, $end, $places, $equip, $virtualLink): void {
            $equipements = $this->listeEquipements($equip);
            $this->verifierCreneau($study, $room, $start, $end, $places, $equipements, $virtualLink, $number);

            $nombreDInscrits = count($this->reservationsActives($study, $number));
            if ($places < $nombreDInscrits) {
                fault('La capacité doit couvrir les réservations en cours.', 'The capacity must cover active bookings.');
            }

            $horaireChange = $ancien['debut'] !== $start || $ancien['fin'] !== $end;
            if ($horaireChange) {
                // les participants inscrits ne doivent pas avoir un autre rendez-vous au nouvel horaire
                $this->verifierAgendasDesParticipants($study, $number, $start, $end);
            }

            $nouvelleSalle = $room === null ? null : (int) $room;
            $ancienneSalle = $ancien['id_salle'] === null ? null : (int) $ancien['id_salle'];
            // changement important = les participants doivent être prévenus
            $changementImportant = $ancien['statut'] === 'SUSPENDU' || $ancienneSalle !== $nouvelleSalle
                || $ancien['lien_virtuel'] !== $virtualLink || $horaireChange;
            $horaire = $this->horaireLisible($start, $end);

            // --- Cas « ajout d'un seul équipement » par le gestionnaire : procédure gl_affecter_equipement ---
            $equipementsAjoutes = array_values(array_diff($equipements, $ancien['equipment_ids']));
            $ajoutDUnSeulEquipement = $this->role === 'manager' && !$changementImportant
                && (int) $ancien['places'] === $places
                && count($equipements) === count($ancien['equipment_ids']) + 1
                && count($equipementsAjoutes) === 1;
            if ($ajoutDUnSeulEquipement && count($this->chevauchementsEquipement($equipementsAjoutes[0], $start, $end, $study, $number)) === 0) {
                BaseDeDonnees::callProcedure($this->db, 'gl_affecter_equipement', [$this->idUtilisateur, $study, $number, $equipementsAjoutes[0]],
                    ['acteur' => $this->idUtilisateur, 'message' => $horaire]);
                return;
            }

            // --- Cas général ---
            BaseDeDonnees::transaction($this->db, function () use ($study, $number, $room, $start, $end, $places, $equipements, $virtualLink, $ancien, $changementImportant, $horaire): void {
                $this->ecrire("UPDATE Creneau SET id_salle = ?, debut = ?, fin = ?, places = ?, lien_virtuel = ?, statut = 'OUVERT'
                    WHERE id_experimentation = ? AND numero = ?", [$room, $start, $end, $places, $virtualLink, $study, $number]);
                $this->enregistrerEquipements($study, $number, $equipements);

                // les sélections temporaires en cours ne correspondent plus au créneau : on les libère
                if ($changementImportant || (int) $ancien['places'] !== $places || $ancien['equipment_ids'] !== $equipements) {
                    $this->libererSelectionsTemporaires($study, $number);
                }
                if ($changementImportant) {
                    $detail = $horaire . ' · ' . $this->nomDeLaSalle($room);
                    Notifications::toSlot($this->db, $study, $number, Notifications::URGENT_PLANNING, 'Créneau modifié',
                        $detail, $this->idUtilisateur, "Créneau modifié.\n" . $detail);
                }
                $this->prevenirLeChercheur($study, 'Créneau mis à jour', $horaire);
            });
        }, false);
    }

    /**
     * Annule un créneau futur. Un motif est obligatoire s'il y a des inscrits.
     * Les réservations sont annulées (cause « SESSION »), et l'inscription aussi si le participant n'a plus d'autre séance.
     */
    public function cancel(int $study, int $number, string $reason = ''): void
    {
        $this->modifierCreneauExistant($study, $number, function (array $creneau) use ($study, $number, $reason): void {
            $motif = $this->noteFacultative($reason, 250);
            if ($motif === null && count($this->reservationsActives($study, $number)) > 0) {
                fault('Renseigne un motif d’annulation pour informer les participants inscrits.',
                    'Enter a reason for cancellation to inform booked participants.');
            }

            $horaire = $this->horaireLisible($creneau['debut'], $creneau['fin']);
            $detail = $horaire;
            if ($motif) {
                $detail .= "\n" . $motif;
            }
            // on prévient AVANT de modifier les réservations (sinon on ne retrouverait plus les inscrits)
            Notifications::toSlot($this->db, $study, $number, Notifications::URGENT_PLANNING, 'Créneau annulé',
                $detail, $this->idUtilisateur, "Créneau annulé.\n" . $horaire);
            $this->prevenirLeChercheur($study, 'Créneau annulé', $detail);

            $this->ecrire("UPDATE Creneau SET statut = 'ANNULE', motif_annulation = ? WHERE id_experimentation = ? AND numero = ?",
                [$motif, $study, $number]);
            $this->ecrire("UPDATE Reservation SET etat = 'ANNULEE', cause_annulation = 'SESSION'
                WHERE id_experimentation = ? AND numero = ? AND etat = 'RESERVEE'", [$study, $number]);
            // inscription annulée si le participant n'a plus aucune séance active dans l'étude
            $this->ecrire("UPDATE Inscription i SET statut = 'ANNULEE'
                WHERE id_experimentation = ? AND statut IN ('ATTENTE','VALIDEE')
                AND EXISTS (SELECT 1 FROM Reservation r WHERE r.id_experimentation = i.id_experimentation
                    AND r.id_participant = i.id_participant AND r.numero = ? AND r.etat = 'ANNULEE')
                AND NOT EXISTS (SELECT 1 FROM Reservation r WHERE r.id_experimentation = i.id_experimentation
                    AND r.id_participant = i.id_participant AND r.etat IN ('RESERVEE','PRESENT','ABSENT'))", [$study, $number]);
            $this->libererSelectionsTemporaires($study, $number);
        });
    }

    /**
     * Nombre maximal d'intervalles qui se chevauchent en même temps.
     * Exemple : [9h-11h], [10h-12h], [10h30-11h] → 3 (entre 10h30 et 11h).
     * Méthode : +1 à chaque début, -1 à chaque fin, puis on parcourt dans l'ordre chronologique.
     */
    public static function peak(array $intervals): int
    {
        $evenements = [];
        foreach ($intervals as $intervalle) {
            $evenements[$intervalle['debut']] = ($evenements[$intervalle['debut']] ?? 0) + 1;
            $evenements[$intervalle['fin']] = ($evenements[$intervalle['fin']] ?? 0) - 1;
        }
        ksort($evenements);
        $maximum = 0;
        $enCours = 0;
        foreach ($evenements as $variation) {
            $enCours += $variation;
            $maximum = max($maximum, $enCours);
        }
        return $maximum;
    }


    /* ==================================================================
     * Méthodes privées
     * ================================================================== */

    /**
     * Exécute une modification du planning sous verrous (laboratoire + étude), dans une transaction si demandé.
     * Si $numeroCreneau est donné, on verrouille aussi le créneau et chaque participant inscrit dessus.
     */
    private function modifier(int $idEtude, callable $operation, ?int $numeroCreneau = null, bool $avecTransaction = true): mixed
    {
        $resultat = null;
        $verrous = ['laboratoire:' . $this->laboratoire, 'etude:' . $idEtude];

        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($idEtude, $operation, $numeroCreneau, $avecTransaction, &$resultat): void {
            $this->etude($idEtude); // vérifie les droits sur l'étude

            $executer = function () use ($operation, $avecTransaction, &$resultat): void {
                if ($avecTransaction) {
                    $resultat = BaseDeDonnees::transaction($this->db, $operation);
                } else {
                    $resultat = $operation();
                }
            };

            if ($numeroCreneau === null) {
                $executer();
                return;
            }
            // le verrou d'étude garantit que la liste des inscrits ne change pas pendant qu'on la lit
            $verrousCreneau = [];
            foreach ($this->reservationsActives($idEtude, $numeroCreneau) as $reservation) {
                $verrousCreneau[] = 'participant:' . $reservation['id_participant'];
            }
            $verrousCreneau[] = 'creneau:' . $idEtude . ':' . $numeroCreneau;
            BaseDeDonnees::withLocks($this->db, $verrousCreneau, $executer);
        });
        return $resultat;
    }

    /** Comme modifier(), mais pour un créneau existant qui doit être futur et ouvert (ou suspendu). */
    private function modifierCreneauExistant(int $idEtude, int $numero, callable $operation, bool $avecTransaction = true): void
    {
        $this->modifier($idEtude, function () use ($idEtude, $numero, $operation): void {
            $creneau = $this->slot($idEtude, $numero);
            $modifiable = $creneau !== null && in_array($creneau['statut'], ['OUVERT', 'SUSPENDU'], true);
            if ($modifiable && $creneau['statut'] === 'OUVERT' && $creneau['debut'] <= gmdate('Y-m-d H:i:s')) {
                $modifiable = false; // déjà commencé
            }
            if (!$modifiable) {
                fault('Seul un créneau futur ouvert ou suspendu peut être modifié ou annulé.',
                    'Only a future open or suspended slot can be changed or cancelled.');
            }
            if ($this->role === 'manager' && $creneau['id_salle'] === null) {
                fault('Les créneaux à distance sont gérés par le chercheur.', 'Remote slots are managed by the researcher.');
            }
            $operation($creneau);
        }, $numero, $avecTransaction);
    }

    /**
     * Vérifie qu'un créneau est possible. Renvoie l'étude.
     * $numeroIgnore : numéro du créneau en cours de modification (il ne doit pas entrer en conflit avec lui-même).
     */
    private function verifierCreneau(int $idEtude, ?int $idSalle, string $debut, string $fin, int $places, array $equipements, ?string $lien, int $numeroIgnore = 0): array
    {
        $etude = $this->etude($idEtude);

        // 1. dates : dans le futur, dans la période de l'étude, et au moins une place
        $datesValides = $etude['statut'] !== 'ARCHIVEE'
            && $debut > gmdate('Y-m-d H:i:s')
            && $debut < $fin
            && parisDate($debut)->format('Y-m-d') >= $etude['date_debut']
            && parisDate($fin)->format('Y-m-d') <= $etude['date_fin']
            && $places >= 1;
        if (!$datesValides) {
            fault('Choisis une plage future comprise dans la période d’une étude non archivée et indique sa capacité.',
                'Choose a future time within a non-archived experiment and enter its capacity.');
        }

        // 2. durée : doit correspondre à la durée de séance de l'étude
        $dureeAttendue = (int) $etude['duree_minutes'] * 60;
        $duree = utcDate($fin)->getTimestamp() - utcDate($debut)->getTimestamp();
        if ($dureeAttendue > 0 && $duree !== $dureeAttendue) {
            fault('La plage doit respecter la durée de session indiquée dans l’étude.', 'The slot must match the experiment’s session length.');
        }

        // 3. en salle ou à distance, selon la modalité de l'étude
        $estADistance = $idSalle === null;
        if ($estADistance !== ($etude['modalite'] === 'DISTANCIEL')) {
            fault('Le créneau doit respecter le mode de passation de l’étude (en salle ou à distance).',
                'The slot must match whether the experiment is on site or remote.');
        }

        if ($estADistance) {
            // créneau à distance : seul le chercheur le crée, avec un lien HTTPS et sans matériel
            $lienValide = $lien && strlen($lien) <= 250 && Documents::isHttpsLink($lien);
            if ($this->role !== 'researcher' || !$lienValide || count($equipements) > 0) {
                fault('Un créneau à distance requiert un lien HTTPS et n’utilise pas de matériel du laboratoire.',
                    'A remote slot requires an HTTPS link and uses no laboratory equipment.');
            }
            return $etude;
        }

        // 4. créneau en salle
        if ($lien !== null && $lien !== '') {
            fault('Retire le lien de visio pour un créneau en salle.', 'Remove the online link for an on-site slot.');
        }
        $salles = $this->lire('SELECT capacite, etat FROM Salle WHERE id_salle = ? AND id_laboratoire = ?', [$idSalle, $this->laboratoire]);
        if (count($salles) === 0 || $salles[0]['etat'] !== 'DISPONIBLE' || (int) $salles[0]['capacite'] < $places) {
            fault('La salle est indisponible ou sa capacité est insuffisante.', 'The room is unavailable or its capacity is too low.');
        }
        // la salle ne doit pas être occupée par un autre créneau sur la même plage
        $conflits = $this->lire("SELECT 1 FROM Creneau WHERE id_salle = ? AND statut = 'OUVERT'
            AND debut < ? AND ? < fin AND NOT (id_experimentation = ? AND numero = ?) LIMIT 1", [$idSalle, $fin, $debut, $idEtude, $numeroIgnore]);
        if (count($conflits) > 0) {
            fault('La salle est déjà réservée sur cette plage.', 'The room is already booked during this time.');
        }

        // 5. chaque équipement doit être disponible et libre sur la plage
        foreach ($equipements as $idEquipement) {
            $lignes = $this->lire('SELECT designation, quantite, etat FROM Equipement WHERE id_equipement = ? AND id_laboratoire = ?',
                [$idEquipement, $this->laboratoire]);
            if (count($lignes) === 0 || $lignes[0]['etat'] !== 'DISPONIBLE') {
                fault('Un équipement sélectionné est indisponible.', 'A selected item is unavailable.');
            }
            if (count($this->chevauchementsEquipement($idEquipement, $debut, $fin, $idEtude, $numeroIgnore)) > 0) {
                fault('Cette unité est déjà affectée sur cette plage : ' . $lignes[0]['designation'] . '.',
                    'This unit is already allocated during this time: ' . $lignes[0]['designation'] . '.');
            }
        }
        return $etude;
    }

    /** Autres créneaux ouverts qui utilisent déjà cet équipement pendant la plage [début, fin[. */
    private function chevauchementsEquipement(int $idEquipement, string $debut, string $fin, int $idEtude, int $numeroIgnore): array
    {
        return $this->lire("SELECT GREATEST(c.debut, ?) AS debut, LEAST(c.fin, ?) AS fin
            FROM AffectationEquipement a JOIN Creneau c USING (id_experimentation, numero)
            WHERE a.id_equipement = ? AND c.statut = 'OUVERT' AND c.debut < ? AND ? < c.fin
              AND NOT (c.id_experimentation = ? AND c.numero = ?)", [$debut, $fin, $idEquipement, $fin, $debut, $idEtude, $numeroIgnore]);
    }

    /** Lors d'un déplacement : refuse si un participant inscrit a déjà un autre rendez-vous au nouvel horaire. */
    private function verifierAgendasDesParticipants(int $idEtude, int $numero, string $debut, string $fin): void
    {
        $conflits = $this->lire("SELECT 1 FROM Reservation r
            JOIN Inscription i USING (id_participant, id_experimentation)
            JOIN Reservation autre ON autre.id_participant = r.id_participant
            JOIN Inscription ia ON ia.id_participant = autre.id_participant AND ia.id_experimentation = autre.id_experimentation
            JOIN Creneau c ON c.id_experimentation = autre.id_experimentation AND c.numero = autre.numero
            WHERE r.id_experimentation = ? AND r.numero = ? AND r.etat = 'RESERVEE' AND i.statut IN ('ATTENTE','VALIDEE')
              AND autre.etat = 'RESERVEE' AND ia.statut IN ('ATTENTE','VALIDEE') AND c.statut = 'OUVERT'
              AND NOT (autre.id_experimentation = r.id_experimentation AND autre.numero = r.numero)
              AND c.debut < ? AND ? < c.fin LIMIT 1", [$idEtude, $numero, $fin, $debut]);
        if (count($conflits) > 0) {
            fault('Le déplacement entre en conflit avec un autre rendez-vous d’un participant.',
                'The move conflicts with another booking for a participant.');
        }
    }

    /** Ajoute un créneau (avec son matériel) et renvoie son numéro. */
    private function insererCreneau(int $idEtude, ?int $idSalle, string $debut, string $fin, int $places, array $equipements, ?string $lien): int
    {
        $numero = $this->numeroSuivant($idEtude);
        $this->ecrire('INSERT INTO Creneau (id_experimentation, numero, id_salle, debut, fin, places, lien_virtuel)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$idEtude, $numero, $idSalle, $debut, $fin, $places, $lien]);
        $this->enregistrerEquipements($idEtude, $numero, $equipements);
        return $numero;
    }

    /** Les créneaux sont numérotés 1, 2, 3... dans chaque étude. */
    private function numeroSuivant(int $idEtude): int
    {
        $lignes = $this->lire('SELECT COALESCE(MAX(numero), 0) + 1 AS prochain FROM Creneau WHERE id_experimentation = ?', [$idEtude]);
        return (int) $lignes[0]['prochain'];
    }

    /** Remplace la liste des équipements affectés à un créneau. */
    private function enregistrerEquipements(int $idEtude, int $numero, array $equipements): void
    {
        $this->ecrire('DELETE FROM AffectationEquipement WHERE id_experimentation = ? AND numero = ?', [$idEtude, $numero]);
        foreach ($equipements as $idEquipement) {
            $this->ecrire('INSERT INTO AffectationEquipement (id_experimentation, numero, id_equipement) VALUES (?,?,?)',
                [$idEtude, $numero, $idEquipement]);
        }
    }

    /** Supprime les sélections temporaires (réservations en cours de confirmation) qui contiennent ce créneau. */
    private function libererSelectionsTemporaires(int $idEtude, int $numero): void
    {
        $selections = $this->lire('SELECT id_participant, token FROM ReservationTemporaire WHERE id_experimentation = ? AND numero = ?',
            [$idEtude, $numero]);
        foreach ($selections as $selection) {
            // on supprime toute la sélection (elle peut contenir plusieurs créneaux)
            $this->ecrire('DELETE FROM ReservationTemporaire WHERE id_experimentation = ? AND id_participant = ? AND token = ?',
                [$idEtude, $selection['id_participant'], $selection['token']]);
        }
    }

    /** Participants inscrits (réservation active) sur un créneau. */
    private function reservationsActives(int $idEtude, int $numero): array
    {
        return $this->lire("SELECT r.id_participant FROM Reservation r JOIN Inscription i USING (id_participant, id_experimentation)
            WHERE r.id_experimentation = ? AND r.numero = ? AND r.etat = 'RESERVEE' AND i.statut IN ('ATTENTE','VALIDEE') ORDER BY r.id_participant",
            [$idEtude, $numero]);
    }

    /**
     * Étude du laboratoire. Un chercheur ne peut agir que sur SES études, le gestionnaire sur toutes celles du laboratoire.
     */
    private function etude(int $idEtude): array
    {
        $lignes = $this->lire('SELECT e.* FROM Experimentation e JOIN Chercheur c ON c.id_utilisateur = e.id_chercheur
            WHERE e.id_experimentation = ? AND c.id_laboratoire = ?', [$idEtude, $this->laboratoire]);
        $autorise = count($lignes) > 0;
        if ($autorise && $this->role === 'researcher' && (int) $lignes[0]['id_chercheur'] !== $this->idUtilisateur) {
            $autorise = false;
        }
        if (!$autorise) {
            fault('Cette expérimentation est hors de ton périmètre.', 'This experiment is outside your scope.');
        }
        return $lignes[0];
    }

    /** Début de la requête des propositions (le chercheur ne voit que les siennes). */
    private function requeteDesPropositions(): string
    {
        $sql = "SELECT p.*, e.titre, s.nom AS salle, CONCAT(u.prenom, ' ', u.nom) AS chercheur
            FROM PropositionCreneau p JOIN Experimentation e USING (id_experimentation)
            JOIN Salle s USING (id_salle) JOIN Utilisateur u ON u.id_utilisateur = p.id_chercheur
            WHERE s.id_laboratoire = ?";
        if ($this->role === 'researcher') {
            $sql .= ' AND p.id_chercheur = ?';
        }
        return $sql;
    }

    /** Paramètres qui correspondent à requeteDesPropositions(). */
    private function parametresDesPropositions(): array
    {
        if ($this->role === 'researcher') {
            return [$this->laboratoire, $this->idUtilisateur];
        }
        return [$this->laboratoire];
    }

    /** Une proposition visible par l'utilisateur. */
    private function proposition(int $idProposition): array
    {
        $parametres = $this->parametresDesPropositions();
        $parametres[] = $idProposition;
        $lignes = $this->lire($this->requeteDesPropositions() . ' AND p.id_proposition = ?', $parametres);
        if (count($lignes) === 0) {
            fault('Demande de créneau introuvable dans ton espace.', 'The slot request could not be found in your area.');
        }
        return $lignes[0];
    }

    /** Une proposition qui doit encore être en attente. */
    private function propositionEnAttente(int $idProposition): array
    {
        $proposition = $this->proposition($idProposition);
        if ($proposition['statut'] !== 'ATTENTE') {
            fault('Cette demande de créneau a déjà été traitée.', 'This slot request has already been processed.');
        }
        return $proposition;
    }

    private function reserveAuRole(string $role): void
    {
        if ($this->role !== $role) {
            fault('Tu ne peux pas effectuer cette action avec ton rôle.', 'Your role cannot perform this action.');
        }
    }

    /** Identifiants d'équipements valides, sans doublon, triés par ordre croissant. */
    private function listeEquipements(array $valeurs): array
    {
        $identifiants = [];
        foreach ($valeurs as $valeur) {
            $id = 0;
            if (is_string($valeur) || is_int($valeur)) {
                $id = positiveId((string) $valeur);
            }
            if (!$id) {
                fault('Sélection de matériel invalide.', 'The equipment selection is invalid.');
            }
            $identifiants[$id] = $id; // la clé évite les doublons
        }
        sort($identifiants);
        return $identifiants;
    }

    /** Note ou motif facultatif (null si vide), limité en longueur. */
    private function noteFacultative(string $texte, int $longueurMax = 500): ?string
    {
        $texte = trim($texte);
        if (!preg_match('/^.{0,' . $longueurMax . '}$/usD', $texte)) {
            fault('La note est limitée à ' . $longueurMax . ' caractères.', 'Notes are limited to ' . $longueurMax . ' characters.');
        }
        if ($texte === '') {
            return null;
        }
        return $texte;
    }

    private function nomDeLaSalle(?int $idSalle): string
    {
        if ($idSalle === null) {
            return 'À distance';
        }
        $lignes = $this->lire('SELECT nom FROM Salle WHERE id_salle = ?', [$idSalle]);
        return $lignes[0]['nom'] ?? '';
    }

    /** Exemple : « 20/11/2026 14:30 - 20/11/2026 15:15 (Paris) ». */
    private function horaireLisible(string $debut, string $fin): string
    {
        return parisDate($debut)->format('d/m/Y H:i') . ' - ' . parisDate($fin)->format('d/m/Y H:i') . ' (Paris)';
    }

    /** Le gestionnaire agit sur le planning d'un chercheur : on prévient ce chercheur. */
    private function prevenirLeChercheur(int $idEtude, string $titre, string $message): void
    {
        if ($this->role === 'manager') {
            $idChercheur = (int) $this->etude($idEtude)['id_chercheur'];
            Notifications::send($this->db, $idChercheur, 'planning', $titre, $message, $idEtude, $this->idUtilisateur);
        }
    }

    /** Prévient tous les gestionnaires (actifs) du laboratoire. */
    private function prevenirLesGestionnaires(int $idEtude, string $titre, string $message): void
    {
        $gestionnaires = $this->lire('SELECT g.id_utilisateur FROM Gestionnaire g JOIN Utilisateur u USING (id_utilisateur)
            WHERE g.id_laboratoire = ? AND u.actif = 1', [$this->laboratoire]);
        foreach ($gestionnaires as $gestionnaire) {
            Notifications::send($this->db, (int) $gestionnaire['id_utilisateur'], 'planning', $titre, $message, $idEtude, $this->idUtilisateur);
        }
    }

    /** Exécute une requête SELECT préparée et renvoie toutes les lignes. */
    private function lire(string $sql, array $parametres): array
    {
        $requete = $this->db->prepare($sql);
        $requete->execute($parametres);
        return $requete->fetchAll();
    }

    /** Exécute une requête INSERT / UPDATE / DELETE préparée. */
    private function ecrire(string $sql, array $parametres): void
    {
        $requete = $this->db->prepare($sql);
        $requete->execute($parametres);
    }
}
