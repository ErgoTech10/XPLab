<?php
/*
 * Modèle « Participant » : tout ce que fait un participant.
 *   - profil (âge, genre, langues, lunettes, contraintes) ;
 *   - créneaux compatibles avec son profil (catalogue) ;
 *   - consentement à la notice d'une étude (preuve horodatée avec empreinte et adresse IP) ;
 *   - réservation en 3 étapes : choisir des créneaux → ils sont retenus 10 minutes → confirmer ;
 *   - historique, annulation, documents et questionnaires.
 *
 * Plusieurs écritures passent par nos procédures stockées du rendu BDD :
 *   pa_reserver_creneau, pa_annuler_reservation, pa_modifier_profil.
 */
declare(strict_types=1);

final class Participant
{
    private PDO $db;
    private int $id;        // identifiant du participant connecté
    private array $config;

    public function __construct(PDO $db, int $id, array $config)
    {
        $this->db = $db;
        $this->id = $id;
        $this->config = $config;
    }

    /** Profil du participant (null si le compte est désactivé). */
    public function profile(): ?array
    {
        $lignes = $this->lire(
            'SELECT u.prenom, u.nom, u.email, p.date_naissance, p.genre, p.porte_lunettes, p.contraintes, p.modifie_le
             FROM Participant p JOIN Utilisateur u USING (id_utilisateur)
             WHERE p.id_utilisateur = ? AND u.actif = 1',
            [$this->id]
        );
        return $lignes[0] ?? null;
    }

    /**
     * Langues du participant. Avec $includeUnselected = true : toutes les langues,
     * avec une colonne « selected » (1 si le participant la parle) pour cocher les cases du formulaire.
     */
    public function languages(bool $includeUnselected = false): array
    {
        $jointure = $includeUnselected ? 'LEFT JOIN' : 'JOIN';
        return $this->lire(
            "SELECT l.code_langue, l.libelle, pl.id_participant IS NOT NULL AS selected
             FROM Langue l $jointure ParticipantLangue pl
                ON pl.code_langue = l.code_langue AND pl.id_participant = ?
             ORDER BY l.libelle",
            [$this->id]
        );
    }

    /** Nombre d'absences non excusées (affiché sur le profil). */
    public function unexcusedAbsences(): int
    {
        $lignes = $this->lire(
            "SELECT COUNT(*) AS nombre FROM Reservation
             WHERE id_participant = ? AND etat = 'ABSENT' AND absence_excusee = 0 AND emarge_le IS NOT NULL",
            [$this->id]
        );
        return (int) $lignes[0]['nombre'];
    }

    /**
     * Créneaux futurs auxquels CE participant peut s'inscrire (reprend la requête PA01 du rendu BDD).
     * Un créneau est proposé seulement si :
     *   - l'étude est ouverte, le créneau est ouvert et sa salle / son matériel sont disponibles ;
     *   - le participant respecte les critères (âge, genre, lunettes, langue) ;
     *   - il n'a pas été refusé dans l'étude, ne l'a pas déjà réservé et n'a pas de rendez-vous au même moment ;
     *   - il reste au moins une place (en comptant les sélections temporaires des autres participants).
     *
     * $study : limiter à une étude.  $filters : filtres du catalogue.
     * $replacing : numéro d'un créneau du participant à ne pas compter comme conflit (réaffectation).
     */
    public function slots(?int $study = null, array $filters = [], int $replacing = 0): array
    {
        $sql = <<<'SQL'
            SELECT e.id_experimentation, e.titre, e.description, e.type_retribution, e.valeur_retribution,
                e.validation_requise, e.justificatif_requis, e.version_consentement, e.min_sessions, e.max_sessions, e.thematique,
                e.lieu, e.modalite, e.conditions_retribution, e.consignes, e.criteres_declaratifs,
                c.numero, c.debut, c.fin, TIMESTAMPDIFF(MINUTE, c.debut, c.fin) AS duree_minutes,
                s.nom AS salle, l.nom AS laboratoire, CONCAT(u.prenom, ' ', u.nom) AS chercheur,
                c.places - (
                    SELECT COUNT(*) FROM Reservation r
                    JOIN Inscription i USING (id_participant, id_experimentation)
                    WHERE r.id_experimentation = c.id_experimentation AND r.numero = c.numero
                        AND r.etat = 'RESERVEE' AND r.validation_creneau <> 'REFUSEE'
                        AND i.statut IN ('ATTENTE', 'VALIDEE')
                ) - (
                    SELECT COUNT(*) FROM ReservationTemporaire t
                    WHERE t.id_experimentation = c.id_experimentation AND t.numero = c.numero
                        AND t.expire_le > UTC_TIMESTAMP() AND t.id_participant <> p.id_utilisateur
                ) AS places_libres
            FROM Experimentation e
            JOIN Creneau c USING (id_experimentation)
            JOIN Chercheur ch ON ch.id_utilisateur = e.id_chercheur
            LEFT JOIN Salle s USING (id_salle)
            JOIN Laboratoire l ON l.id_laboratoire = COALESCE(s.id_laboratoire, ch.id_laboratoire)
            JOIN Utilisateur u ON u.id_utilisateur = e.id_chercheur
            JOIN Participant p ON p.id_utilisateur = ?
            JOIN Utilisateur compte ON compte.id_utilisateur = p.id_utilisateur AND compte.actif = 1
            WHERE e.statut = 'OUVERTE' AND u.actif = 1 AND c.statut = 'OUVERT' AND c.debut > UTC_TIMESTAMP()
            SQL;
        // salle et matériel disponibles (condition partagée avec le modèle Creneaux)
        $sql .= ' AND ' . Creneaux::AVAILABLE_RESOURCES;
        // critères d'éligibilité et absence de conflit
        $sql .= <<<'SQL'
                AND TIMESTAMPDIFF(YEAR, p.date_naissance, DATE(c.debut)) BETWEEN e.age_min AND e.age_max
                AND (e.genre_requis IS NULL OR e.genre_requis = p.genre)
                AND (e.lunettes_autorisees = 1 OR p.porte_lunettes = 0)
                AND (e.langue_requise IS NULL OR EXISTS (
                    SELECT 1 FROM ParticipantLangue pl
                    WHERE pl.id_participant = p.id_utilisateur AND pl.code_langue = e.langue_requise
                ))
                AND NOT EXISTS (
                    SELECT 1 FROM Inscription i
                    WHERE i.id_participant = p.id_utilisateur AND i.id_experimentation = e.id_experimentation
                        AND i.statut IN ('REFUSEE', 'ANNULEE')
                )
                AND NOT EXISTS (
                    SELECT 1 FROM Reservation r
                    WHERE r.id_participant = p.id_utilisateur AND r.id_experimentation = c.id_experimentation AND r.numero = c.numero
                )
                AND NOT EXISTS (
                    SELECT 1 FROM Reservation r
                    JOIN Inscription i USING (id_participant, id_experimentation)
                    JOIN Creneau reserve USING (id_experimentation, numero)
                    WHERE r.id_participant = p.id_utilisateur AND r.etat = 'RESERVEE' AND r.validation_creneau <> 'REFUSEE'
                        AND i.statut IN ('ATTENTE', 'VALIDEE') AND reserve.statut = 'OUVERT'
                        AND reserve.debut < c.fin AND c.debut < reserve.fin
                        AND NOT (r.id_experimentation = c.id_experimentation AND r.numero = ?)
                )
            SQL;
        $parametres = [$this->id, $replacing];

        if ($study !== null) {
            $sql .= ' AND e.id_experimentation = ?';
            $parametres[] = $study;
        }

        // filtres du catalogue : on ajoute une condition seulement si le filtre est rempli
        $conditionsDesFiltres = [
            'search' => "LOCATE(?, CONCAT_WS(' ', e.titre, e.description, e.thematique)) > 0",
            'location' => "LOCATE(?, CONCAT_WS(' ', e.lieu, s.nom, l.nom)) > 0",
            'mode' => 'e.modalite = ?',
            'reward' => 'e.type_retribution = ?',
            'start' => 'c.debut >= ?',
            'end' => 'c.debut < ?',
        ];
        foreach ($conditionsDesFiltres as $nomFiltre => $condition) {
            $valeur = $filters[$nomFiltre] ?? '';
            if ($valeur !== '') {
                $sql .= ' AND ' . $condition;
                $parametres[] = $valeur;
            }
        }

        $sql .= ' HAVING places_libres > 0 ORDER BY c.debut, e.id_experimentation, c.numero';
        return $this->lire($sql, $parametres);
    }

    /** Vrai si le participant peut encore s'inscrire à au moins un créneau de l'étude. */
    public function eligibleStudy(int $study): bool
    {
        return count($this->slots($study)) > 0;
    }

    /** Historique : inscriptions, séances, présence et rétributions. Filtres : start, end, status. */
    public function history(array $filters = []): array
    {
        $sql = <<<'SQL'
                SELECT i.id_experimentation, i.statut, i.motif_decision, e.titre, r.numero, r.etat,
                    c.debut, c.fin, c.statut AS slot_status, s.nom AS salle, t.type_retribution, t.valeur,
                    c.lien_virtuel, c.motif_annulation, r.validation_creneau, r.absence_excusee,
                    i.version_consentement, i.consenti_le, t.attribue_le, sr.statut AS reward_status, sr.code_coupon,
                    (c.debut > UTC_TIMESTAMP() AND r.etat = 'RESERVEE' AND i.statut IN ('ATTENTE','VALIDEE')
                        AND (c.statut = 'SUSPENDU' OR (c.statut = 'OUVERT' AND NOT (
            SQL;
        $sql .= Creneaux::AVAILABLE_RESOURCES;
        $sql .= <<<'SQL'
                    )))) AS ressource_indisponible,
                    (c.debut > UTC_TIMESTAMP() AND r.etat = 'RESERVEE'
                        AND r.validation_creneau <> 'REFUSEE' AND c.statut IN ('OUVERT','SUSPENDU')
                        AND i.statut IN ('ATTENTE','VALIDEE')) AS annulable
                FROM Inscription i
                JOIN Experimentation e USING (id_experimentation)
                LEFT JOIN Reservation r USING (id_participant, id_experimentation)
                LEFT JOIN Creneau c ON c.id_experimentation = r.id_experimentation AND c.numero = r.numero
                LEFT JOIN Salle s ON s.id_salle = c.id_salle
                LEFT JOIN Retribution t ON t.id_participant = r.id_participant
                    AND t.id_experimentation = r.id_experimentation AND t.numero = r.numero
                LEFT JOIN SuiviRetribution sr ON sr.id_participant = r.id_participant
                    AND sr.id_experimentation = r.id_experimentation AND sr.numero = r.numero
                WHERE i.id_participant = ?
                SQL;
        $parametres = [$this->id];

        $conditionsDesFiltres = ['start' => 'c.debut >= ?', 'end' => 'c.debut < ?', 'status' => 'i.statut = ?'];
        foreach ($conditionsDesFiltres as $nomFiltre => $condition) {
            $valeur = $filters[$nomFiltre] ?? '';
            if ($valeur !== '') {
                $sql .= ' AND ' . $condition;
                $parametres[] = $valeur;
            }
        }
        return $this->lire($sql . ' ORDER BY c.debut DESC, e.titre, r.numero', $parametres);
    }


    /* ==================================================================
     * Consentement
     * ================================================================== */

    /** Notice de consentement d'une étude (texte, identifiant, empreinte). */
    public function consent(int $study, string $version): ?array
    {
        return Documents::notice($this->db, $this->config, $study, $version);
    }

    /** Preuve que le participant a accepté CETTE notice (même version et même empreinte), ou null. */
    public function acceptedConsent(int $study, string $version, string $hash): ?array
    {
        $lignes = $this->lire(
            'SELECT consenti_le, ip_consentement FROM ConsentementParticipant
             WHERE id_participant = ? AND id_experimentation = ? AND version_consentement = ? AND empreinte = ?',
            [$this->id, $study, $version, $hash]
        );
        return $lignes[0] ?? null;
    }

    /**
     * Enregistre le consentement : date (UTC), adresse IP, version et empreinte SHA-256 de la notice lue.
     * $declaredEligible : le participant a coché qu'il remplit les critères déclaratifs de l'étude.
     */
    public function acceptConsent(int $study, string $version, string $hash, string $ip, bool $declaredEligible): void
    {
        $verrous = ['etude:' . $study, 'participant:' . $this->id];
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($study, $version, $hash, $ip, $declaredEligible): void {
            // la notice envoyée doit être celle en vigueur, d'une étude encore accessible au participant
            $creneaux = $this->slots($study);
            $etude = $creneaux[0] ?? null;
            $notice = null;
            if ($etude !== null && $etude['version_consentement'] === $version) {
                $notice = $this->consent($study, $version);
            }
            if ($notice === null || !filter_var($ip, FILTER_VALIDATE_IP) || !hash_equals($notice['hash'], $hash)) {
                fault('La notice n’est plus à jour. Relis la version publiée.', 'The notice is out of date. Review the published version.');
            }
            if ($etude['criteres_declaratifs'] && !$declaredEligible) {
                fault('Confirme que tu remplis les critères déclaratifs de l’étude.', 'Confirm that you meet the declared eligibility criteria.');
            }

            // consentement déjà donné pour cette version ?
            $lignes = $this->lire('SELECT empreinte FROM ConsentementParticipant
                WHERE id_participant = ? AND id_experimentation = ? AND version_consentement = ?',
                [$this->id, $study, $version]);
            $ancien = $lignes[0] ?? null;

            if ($ancien !== null && $ancien['empreinte'] !== null && !hash_equals($ancien['empreinte'], $hash)) {
                // même numéro de version mais fichier différent : interdit (le chercheur doit changer de version)
                fault('Cette version a changé. Le responsable doit publier une nouvelle version de la notice.',
                    'This version has changed. The study lead must publish a new notice version.');
            }
            if ($ancien === null) {
                $this->ecrire('INSERT INTO ConsentementParticipant (id_participant, id_experimentation, version_consentement, empreinte,
                    consenti_le, ip_consentement) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)', [$this->id, $study, $version, $hash, $ip]);
            } elseif ($ancien['empreinte'] === null) {
                // ancien consentement (données importées) sans empreinte : on le complète.
                // L'horodatage d'origine reste conservé dans la table Inscription.
                $this->ecrire('UPDATE ConsentementParticipant SET empreinte = ?, consenti_le = UTC_TIMESTAMP(), ip_consentement = ?
                    WHERE id_participant = ? AND id_experimentation = ? AND version_consentement = ?', [$hash, $ip, $this->id, $study, $version]);
            }
        });
    }


    /* ==================================================================
     * Réservation : sélection temporaire puis confirmation
     * ================================================================== */

    /** Créneaux actuellement retenus par le participant pour une étude (sélection non expirée). */
    public function bookingHolds(int $study): array
    {
        return $this->lire(
            'SELECT t.token, t.taille_selection, t.expire_le, c.numero, c.debut, c.fin, s.nom AS salle
             FROM ReservationTemporaire t JOIN Creneau c USING (id_experimentation, numero)
             LEFT JOIN Salle s USING (id_salle)
             WHERE t.id_participant = ? AND t.id_experimentation = ? AND t.expire_le > UTC_TIMESTAMP()
             ORDER BY c.debut, c.numero',
            [$this->id, $study]
        );
    }

    /**
     * Étape 2 : retient les créneaux choisis pendant 10 minutes (le temps de relire et confirmer).
     * Pendant ce temps, ces places ne sont pas proposées aux autres participants.
     */
    public function hold(int $study, array $numbers, string $version, string $hash): void
    {
        $this->avecLaSelection($study, $numbers, function (array $etude) use ($study, $numbers, $version, $hash): void {
            $this->preuveDeConsentement($study, $etude, $version, $hash);

            BaseDeDonnees::transaction($this->db, function () use ($study, $numbers): void {
                // une seule sélection à la fois : on efface l'ancienne
                $this->ecrire('DELETE FROM ReservationTemporaire WHERE id_participant = ?', [$this->id]);

                $jeton = bin2hex(random_bytes(16)); // identifie cette sélection
                $expiration = gmdate('Y-m-d H:i:s', time() + 600); // dans 10 minutes
                foreach ($numbers as $numero) {
                    $this->ecrire('INSERT INTO ReservationTemporaire (id_participant, id_experimentation, numero, token, taille_selection, expire_le)
                        VALUES (?, ?, ?, ?, ?, ?)', [$this->id, $study, $numero, $jeton, count($numbers), $expiration]);
                }
            });
        });
    }

    /** Abandonne la sélection en cours. */
    public function releaseHold(int $study, string $token): void
    {
        $verrous = ['etude:' . $study, 'participant:' . $this->id];
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($study, $token): void {
            $this->ecrire('DELETE FROM ReservationTemporaire WHERE id_participant = ? AND id_experimentation = ? AND token = ?',
                [$this->id, $study, $token]);
        });
    }

    /** Inscription du participant à l'étude (null s'il n'a encore jamais candidaté). */
    public function registration(int $study): ?array
    {
        $lignes = $this->lire('SELECT version_consentement FROM Inscription WHERE id_participant = ? AND id_experimentation = ?',
            [$this->id, $study]);
        return $lignes[0] ?? null;
    }

    /**
     * Étape 3 : confirme la sélection retenue.
     * Si quelque chose échoue après l'enregistrement du justificatif, on supprime le fichier (sauf s'il a bien été enregistré en base).
     */
    public function confirmBooking(int $study, string $token, string $version, string $hash, string $comment, ?array $upload = null): void
    {
        $justificatifEnregistre = null; // [chemin, empreinte] une fois le fichier rangé
        try {
            $this->reserverLaSelection($study, $token, $version, $hash, $comment, $upload, $justificatifEnregistre);
        } catch (Throwable $erreur) {
            if ($justificatifEnregistre !== null) {
                try {
                    $dejaEnBase = $this->lire('SELECT 1 FROM JustificatifCandidature WHERE chemin_stockage = ?', [$justificatifEnregistre[0]]);
                    if (count($dejaEnBase) === 0) {
                        Documents::purge($this->config, $justificatifEnregistre[0]);
                    }
                } catch (PDOException) {
                    // si on ne sait pas si la transaction a abouti, on préfère garder le fichier
                }
            }
            throw $erreur;
        }
    }

    /**
     * Réservation effective des créneaux retenus.
     *   - un seul créneau : notre procédure stockée pa_reserver_creneau ;
     *   - plusieurs créneaux : la procédure ne gère qu'un créneau à la fois, alors on fait tout dans
     *     UNE transaction (soit tous les créneaux sont réservés, soit aucun).
     * Si l'étude demande une validation, l'inscription est « en attente » et le chercheur est prévenu.
     */
    private function reserverLaSelection(int $idEtude, string $jeton, string $version, string $empreinte, string $commentaire, ?array $fichier, ?array &$justificatifEnregistre): void
    {
        if (!preg_match('/^.{0,500}$/usD', $commentaire)) {
            fault('Le commentaire doit contenir au plus 500 caractères.', 'The comment must be at most 500 characters.');
        }
        $selectionRetenue = $this->bookingHolds($idEtude);
        $this->verifierJetonDeSelection($selectionRetenue, $jeton);
        $numeros = [];
        foreach ($selectionRetenue as $ligne) {
            $numeros[] = (int) $ligne['numero'];
        }

        $this->avecLaSelection($idEtude, $numeros, function (array $etude, array $creneaux, int $nombreDeSeances) use ($idEtude, $jeton, $version, $empreinte, $commentaire, $fichier, &$justificatifEnregistre): void {
            // on revérifie sous verrou : la sélection a pu expirer entre-temps
            $this->verifierJetonDeSelection($this->bookingHolds($idEtude), $jeton);
            $preuve = $this->preuveDeConsentement($idEtude, $etude, $version, $empreinte);
            $avecValidation = (int) $etude['validation_requise'] === 1;
            $inscription = $this->registration($idEtude);

            // justificatif : seulement pour une première candidature à une étude avec validation
            if ($avecValidation && $inscription === null) {
                if ($fichier === null && (int) $etude['justificatif_requis'] === 1) {
                    fault('Joins le justificatif demandé avant d’envoyer ta candidature.', 'Attach the required supporting document before submitting your application.');
                }
                if ($fichier !== null) {
                    $justificatifEnregistre = Documents::storeJustification($this->config, $fichier);
                }
            }

            // description lisible des créneaux, ex. « 20/11/2026 à 14:30 - Salle 101 ; ... »
            $morceaux = [];
            foreach ($creneaux as $creneau) {
                $morceaux[] = parisDate($creneau['debut'])->format('d/m/Y à H:i') . ' - ' . ($creneau['salle'] ?? 'à distance');
            }
            $description = implode(' ; ', $morceaux);

            // informations transmises à la procédure stockée (ou utilisées plus bas pour plusieurs créneaux)
            $details = [
                'nouvelle' => $inscription === null ? 1 : 0,
                'version' => $version,
                'consenti_le' => $preuve['consenti_le'],
                'ip' => $preuve['ip_consentement'],
                'commentaire' => ($avecValidation && $commentaire !== '') ? $commentaire : null,
                // avec validation et plusieurs séances, le chercheur valide chaque créneau séparément
                'validation' => (!$avecValidation || $nombreDeSeances === 1) ? 'VALIDEE' : 'ATTENTE',
                'token' => $jeton,
                'titre' => $avecValidation ? 'Demande de participation enregistrée' : 'Réservation confirmée',
                'message' => $etude['titre'] . ' · ' . $description . ($avecValidation ? ' · En attente de validation.' : '.'),
                'courriel' => validText($description, 1000) ? $description : null,
                'candidature' => $avecValidation ? 'Une demande de participation est à traiter pour « ' . $etude['titre'] . ' ».' : null,
            ];
            if ($justificatifEnregistre !== null) {
                $details['justificatif'] = $justificatifEnregistre[0];
                $details['empreinte_justificatif'] = $justificatifEnregistre[1];
            }

            // --- Un seul créneau : procédure stockée du rendu ---
            if (count($creneaux) === 1) {
                BaseDeDonnees::callProcedure($this->db, 'pa_reserver_creneau',
                    [$this->id, $idEtude, $creneaux[0]['numero'], 1, $version, $preuve['ip_consentement']], $details);
                return;
            }

            // --- Plusieurs créneaux : tout ou rien, dans une transaction ---
            BaseDeDonnees::transaction($this->db, function () use ($idEtude, $etude, $creneaux, $inscription, $avecValidation, $details): void {
                if ($inscription === null) {
                    $statut = $avecValidation ? 'ATTENTE' : 'VALIDEE';
                    $this->ecrire('INSERT INTO Inscription (id_participant, id_experimentation, statut, consenti_le,
                        ip_consentement, version_consentement, commentaire_participant) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$this->id, $idEtude, $statut, $details['consenti_le'], $details['ip'], $details['version'], $details['commentaire']]);
                } elseif ($inscription['version_consentement'] !== $details['version']) {
                    // nouvelle version de la notice acceptée : on met à jour la preuve de l'inscription
                    $this->ecrire('UPDATE Inscription SET consenti_le = ?, ip_consentement = ?, version_consentement = ?
                        WHERE id_participant = ? AND id_experimentation = ?',
                        [$details['consenti_le'], $details['ip'], $details['version'], $this->id, $idEtude]);
                }

                if (isset($details['justificatif'])) {
                    $this->ecrire('INSERT INTO JustificatifCandidature (id_participant, id_experimentation, chemin_stockage, empreinte)
                        VALUES (?, ?, ?, ?)', [$this->id, $idEtude, $details['justificatif'], $details['empreinte_justificatif']]);
                }

                foreach ($creneaux as $creneau) {
                    $this->ecrire('INSERT INTO Reservation (id_participant, id_experimentation, numero, validation_creneau)
                        VALUES (?, ?, ?, ?)', [$this->id, $idEtude, $creneau['numero'], $details['validation']]);
                }
                // la sélection temporaire n'est plus utile
                $this->ecrire('DELETE FROM ReservationTemporaire WHERE id_participant = ? AND id_experimentation = ? AND token = ?',
                    [$this->id, $idEtude, $details['token']]);

                Notifications::send($this->db, $this->id, 'reservation', $details['titre'], $details['message'],
                    $idEtude, $this->id, $details['courriel']);
                if ($avecValidation) {
                    Notifications::send($this->db, (int) $etude['id_chercheur'], 'candidature', 'Nouvelle demande de participation',
                        $details['candidature'], $idEtude, $this->id);
                }
            });
        });
    }

    /**
     * Le participant annule une de ses réservations à venir (procédure stockée pa_annuler_reservation).
     */
    public function cancel(int $study, int $number): void
    {
        $verrous = ['etude:' . $study, 'participant:' . $this->id, 'creneau:' . $study . ':' . $number];
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($study, $number): void {
            // la réservation doit être la sienne, active, et le créneau pas encore commencé
            $reservationActive = $this->lire("SELECT 1 FROM Reservation r JOIN Inscription i USING (id_participant,id_experimentation)
                JOIN Creneau c ON c.id_experimentation=r.id_experimentation AND c.numero=r.numero
                WHERE r.id_participant=? AND r.id_experimentation=? AND r.numero=? AND r.etat='RESERVEE'
                AND r.validation_creneau<>'REFUSEE' AND i.statut IN ('ATTENTE','VALIDEE') AND c.statut IN ('OUVERT','SUSPENDU')
                AND c.debut>UTC_TIMESTAMP()", [$this->id, $study, $number]);
            if (count($reservationActive) === 0) {
                fault('Seule une réservation personnelle à venir peut être annulée.', 'Only an upcoming booking of your own can be cancelled.');
            }
            BaseDeDonnees::callProcedure($this->db, 'pa_annuler_reservation', [$this->id, $study, $number]);
        });
    }

    /** Met à jour le profil (procédure stockée pa_modifier_profil, plus les langues et les contraintes). */
    public function updateProfile(string $birth, string $gender, string $glasses, array $languages, string $constraints = ''): void
    {
        $dateValide = false;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $birth)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birth, new DateTimeZone('UTC'));
            $dateValide = $date !== false && $date->format('Y-m-d') === $birth
                && $birth >= '1900-01-01' && $birth <= gmdate('Y-m-d');
        }
        $choixValides = in_array($gender, ['FEMME', 'HOMME', 'AUTRE', 'NON_PRECISE'], true)
            && in_array($glasses, ['0', '1'], true)
            && preg_match('/^.{0,500}$/usD', $constraints);
        if (!$dateValide || !$choixValides) {
            fault('Vérifie la date de naissance, le genre et le port de lunettes.', 'Check your birth date, gender and glasses preference.');
        }

        // langues autorisées = celles de la table Langue
        $languesExistantes = [];
        foreach ($this->languages(true) as $langue) {
            $languesExistantes[] = $langue['code_langue'];
        }
        foreach ($languages as $langue) {
            if (!is_string($langue) || !in_array($langue, $languesExistantes, true)) {
                fault('Choisis les langues dans la liste.', 'Select languages from the list.');
            }
        }

        BaseDeDonnees::withLocks($this->db, ['participant:' . $this->id], function () use ($birth, $gender, $glasses, $languages, $constraints): void {
            if ($this->profile() === null) {
                fault('Le profil participant est indisponible.', 'The participant profile is unavailable.');
            }
            $contraintes = $constraints !== '' ? $constraints : null;
            BaseDeDonnees::callProcedure($this->db, 'pa_modifier_profil', [$this->id, $birth, $gender, $glasses],
                ['langues' => array_values(array_unique($languages)), 'contraintes' => $contraintes]);
        });
    }


    /* ==================================================================
     * Documents et questionnaires
     * ================================================================== */

    /**
     * Documents des études où le participant a une séance (hors séances refusées).
     * La colonne « questionnaire_ouvert » vaut 1 si le questionnaire peut être rempli maintenant :
     * inscription validée, séance commencée, et dans la période d'ouverture.
     */
    public function questionnaireDocuments(): array
    {
        return $this->lire(
            <<<'SQL'
                SELECT d.id_document, d.id_experimentation, d.titre, d.type_document, d.url_externe, d.chemin_stockage,
                    d.ouvre_le, d.ferme_le, d.questions_locales, e.titre AS etude, q.declare_le, q.verifie_le,
                    (
                        d.type_document = 'QUESTIONNAIRE' AND i.statut = 'VALIDEE' AND d.retire_le IS NULL
                        AND (d.ouvre_le IS NULL OR d.ouvre_le <= UTC_TIMESTAMP())
                        AND (d.ferme_le IS NULL OR d.ferme_le > UTC_TIMESTAMP())
                        AND EXISTS (
                            SELECT 1 FROM Reservation r JOIN Creneau c USING (id_experimentation, numero)
                            WHERE r.id_experimentation = d.id_experimentation AND r.id_participant = i.id_participant
                                AND (d.numero_creneau IS NULL OR r.numero = d.numero_creneau)
                                AND r.etat IN ('RESERVEE','PRESENT') AND r.validation_creneau = 'VALIDEE' AND c.statut = 'OUVERT'
                                AND c.debut <= UTC_TIMESTAMP()
                        )
                    ) AS questionnaire_ouvert
                FROM Document d JOIN Experimentation e USING (id_experimentation)
                JOIN Inscription i USING (id_experimentation)
                LEFT JOIN ParticipationQuestionnaire q ON q.id_document = d.id_document AND q.id_participant = i.id_participant
                WHERE i.id_participant = ? AND i.statut IN ('ATTENTE','VALIDEE')
                    AND (d.retire_le IS NULL OR q.verifie_le IS NOT NULL)
                    AND (d.type_document <> 'CONSENTEMENT' OR d.version_consentement IS NULL OR d.version_consentement = i.version_consentement)
                    AND EXISTS (
                        SELECT 1 FROM Reservation r
                        WHERE r.id_experimentation = d.id_experimentation AND r.id_participant = i.id_participant
                            AND (d.numero_creneau IS NULL OR r.numero = d.numero_creneau)
                            AND r.etat IN ('RESERVEE','PRESENT','ABSENT') AND r.validation_creneau <> 'REFUSEE'
                    )
                ORDER BY e.titre, d.type_document, d.titre, d.id_document
                SQL,
            [$this->id]
        );
    }

    /** Un questionnaire (XPLab ou lien HTTPS externe) accessible au participant, ou null. */
    public function questionnaire(int $document): ?array
    {
        foreach ($this->questionnaireDocuments() as $ligne) {
            if ((int) $ligne['id_document'] !== $document || $ligne['type_document'] !== 'QUESTIONNAIRE') {
                continue;
            }
            $estUnQuestionnaireXplab = $ligne['questions_locales'] !== null;
            $estUnLienValide = $ligne['url_externe'] !== null && Documents::isHttpsLink($ligne['url_externe']);
            if ($estUnQuestionnaireXplab || $estUnLienValide) {
                return $ligne;
            }
        }
        return null;
    }

    /** Questionnaire externe : le participant déclare l'avoir rempli. */
    public function declareQuestionnaire(int $document): void
    {
        $questionnaire = $this->questionnaire($document);
        if (!$questionnaire || $questionnaire['url_externe'] === null) {
            fault('Questionnaire indisponible pour ta participation.', 'The questionnaire is unavailable for your participation.');
        }
        $verrous = ['etude:' . $questionnaire['id_experimentation'], 'participant:' . $this->id];
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($document): void {
            $questionnaire = $this->questionnaire($document);
            if (!$questionnaire || (int) $questionnaire['questionnaire_ouvert'] !== 1) {
                fault('Le questionnaire n’est pas ouvert pour ta participation.', 'The questionnaire is not open for your participation.');
            }
            // ON DUPLICATE KEY : une deuxième déclaration ne change rien
            $this->ecrire('INSERT INTO ParticipationQuestionnaire (id_participant, id_document)
                VALUES (?, ?) ON DUPLICATE KEY UPDATE declare_le = declare_le', [$this->id, $document]);
        });
    }

    /** Questionnaire XPLab : enregistre les réponses (une réponse obligatoire par question, 2 000 caractères maximum). */
    public function answerQuestionnaire(int $document, array $answers): void
    {
        $questionnaire = $this->questionnaire($document);
        if (!$questionnaire || $questionnaire['questions_locales'] === null) {
            fault('Questionnaire indisponible pour ta participation.', 'The questionnaire is unavailable for your participation.');
        }
        $verrous = ['etude:' . $questionnaire['id_experimentation'], 'participant:' . $this->id];
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($document, $answers): void {
            $questionnaire = $this->questionnaire($document);
            if (!$questionnaire || (int) $questionnaire['questionnaire_ouvert'] !== 1 || $questionnaire['questions_locales'] === null) {
                fault('Le questionnaire n’est pas ouvert pour ta participation.', 'The questionnaire is not open for your participation.');
            }

            $reponses = [];
            foreach (Documents::questions($questionnaire) as $numeroQuestion => $question) {
                $reponse = '';
                if (isset($answers[$numeroQuestion]) && is_string($answers[$numeroQuestion])) {
                    $reponse = trim($answers[$numeroQuestion]);
                }
                if (!validText($reponse, 2000)) {
                    fault('Vérifie que chaque question a une réponse de 1 à 2 000 caractères.',
                        'Check that each question has an answer of 1 to 2,000 characters.');
                }
                $reponses[] = $reponse;
            }
            // ON DUPLICATE KEY : on ne peut répondre qu'une seule fois
            $this->ecrire('INSERT INTO ParticipationQuestionnaire (id_participant, id_document, reponses_locales, verifie_le)
                VALUES (?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id_document = id_document',
                [$this->id, $document, json_encode($reponses, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        });
    }


    /* ==================================================================
     * Méthodes privées
     * ================================================================== */

    /** La sélection retenue doit être complète (rien n'a expiré) et correspondre au jeton du formulaire. */
    private function verifierJetonDeSelection(array $selection, string $jeton): void
    {
        $valide = count($selection) > 0
            && count($selection) === (int) $selection[0]['taille_selection']
            && hash_equals($selection[0]['token'], $jeton);
        if (!$valide) {
            fault('La sélection a expiré. Choisis de nouveau tes créneaux.', 'Your selection has expired. Select your time slots again.');
        }
    }

    /** Preuve de consentement à la notice EN VIGUEUR de l'étude (sinon : erreur). */
    private function preuveDeConsentement(int $idEtude, array $etude, string $version, string $empreinte): array
    {
        $preuve = null;
        if ($etude['version_consentement'] === $version) {
            $notice = $this->consent($idEtude, $version);
            if ($notice !== null && hash_equals($notice['hash'], $empreinte)) {
                $preuve = $this->acceptedConsent($idEtude, $version, $empreinte);
            }
        }
        if ($preuve === null) {
            fault('Valide d’abord la notice en vigueur pour sélectionner les créneaux.',
                'Accept the current consent notice before selecting any time slots.');
        }
        return $preuve;
    }

    /**
     * Vérifie une sélection de créneaux puis exécute $operation($etude, $creneaux, $nombreDeSeances) sous verrous.
     * Contrôles : créneaux distincts, encore accessibles, qui ne se chevauchent pas, et nombre de séances
     * (avec les réservations existantes) compris entre le minimum et le maximum de l'étude.
     */
    private function avecLaSelection(int $idEtude, array $numeros, callable $operation): void
    {
        if (count($numeros) === 0 || count($numeros) > 100 || count($numeros) !== count(array_unique($numeros))) {
            fault('Sélectionne des créneaux distincts.', 'Select distinct time slots.');
        }
        sort($numeros, SORT_NUMERIC);

        // verrous : laboratoire, étude, participant, et chaque créneau (toujours dans le même ordre)
        $laboratoire = BaseDeDonnees::studyLaboratory($this->db, $idEtude);
        $verrous = ['laboratoire:' . $laboratoire, 'etude:' . $idEtude, 'participant:' . $this->id];
        foreach ($numeros as $numero) {
            $verrous[] = 'creneau:' . $idEtude . ':' . $numero;
        }

        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($idEtude, $numeros, $operation): void {
            $lignes = $this->lire('SELECT titre, id_chercheur, version_consentement, min_sessions, max_sessions,
                validation_requise, justificatif_requis FROM Experimentation WHERE id_experimentation = ?', [$idEtude]);
            if (count($lignes) === 0) {
                fault('Cette étude n’est plus disponible.', 'This study is no longer available.');
            }
            $etude = $lignes[0];

            // créneaux encore accessibles, rangés par numéro
            $creneauxAccessibles = [];
            foreach ($this->slots($idEtude) as $creneau) {
                $creneauxAccessibles[$creneau['numero']] = $creneau;
            }
            $selection = [];
            foreach ($numeros as $numero) {
                if (!isset($creneauxAccessibles[$numero])) {
                    fault('Un créneau n’est plus accessible ou a été réservé. Revois ta sélection.',
                        'A time slot is no longer available or has been booked. Review your selection.');
                }
                $selection[] = $creneauxAccessibles[$numero];
            }

            // les créneaux choisis ne doivent pas se chevaucher entre eux
            usort($selection, function (array $a, array $b): int {
                return strcmp($a['debut'], $b['debut']);
            });
            $finPrecedente = null;
            foreach ($selection as $creneau) {
                if ($finPrecedente !== null && $creneau['debut'] < $finPrecedente) {
                    fault('Les créneaux sélectionnés se chevauchent.', 'The selected time slots overlap.');
                }
                $finPrecedente = $creneau['fin'];
            }

            // nombre total de séances = nouvelles + déjà réservées
            $lignes = $this->lire("SELECT COUNT(*) AS nombre FROM Reservation WHERE id_participant = ? AND id_experimentation = ?
                AND etat <> 'ANNULEE' AND validation_creneau <> 'REFUSEE'", [$this->id, $idEtude]);
            $nombreDeSeances = count($numeros) + (int) $lignes[0]['nombre'];
            $tropPeu = $nombreDeSeances < (int) $etude['min_sessions'];
            $trop = $etude['max_sessions'] !== null && $nombreDeSeances > (int) $etude['max_sessions'];
            if ($tropPeu || $trop) {
                fault('Le nombre de créneaux doit respecter les limites de l’étude, en comptant tes réservations existantes.',
                    'The number of time slots must meet the study limits, including your existing bookings.');
            }

            $operation($etude, $selection, $nombreDeSeances);
        });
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
        $requete->closeCursor();
    }
}
