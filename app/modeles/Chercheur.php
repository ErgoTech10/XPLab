<?php
/*
 * Modèle « Chercheur » : tout ce que fait l'enseignant-chercheur sur SES études.
 *   - cycle de vie : créer (vierge ou depuis un modèle), paramétrer, publier, archiver, supprimer ;
 *   - candidatures : accepter / refuser un participant, valider / refuser / remplacer un créneau choisi ;
 *   - suivi : émargement (présent, absent, excusé), incidents ;
 *   - rétributions : validation puis émission (coupons, crédits, indemnités), stock de coupons ;
 *   - messages aux participants.
 *
 * Plusieurs écritures passent par nos procédures stockées du rendu BDD :
 *   ec_creer_experimentation, ec_decider_inscription, ec_valider_presence.
 * Chaque requête vérifie que l'étude appartient bien au chercheur connecté ($this->id).
 */
declare(strict_types=1);

final class Chercheur
{
    private PDO $db;
    private int $id;        // identifiant du chercheur connecté
    private array $config;

    public function __construct(PDO $db, int $id, array $config)
    {
        $this->db = $db;
        $this->id = $id;
        $this->config = $config;
    }

    /** Une étude du chercheur, ou null si elle n'existe pas ou appartient à quelqu'un d'autre. */
    public function study(int $studyId): ?array
    {
        $lignes = $this->lire('SELECT * FROM Experimentation WHERE id_experimentation = ? AND id_chercheur = ?', [$studyId, $this->id]);
        return $lignes[0] ?? null;
    }

    /** Toutes les études du chercheur, avec les chiffres des vues SQL du rendu BDD (candidatures, présences...). */
    public function studies(): array
    {
        return $this->lire(
            'SELECT e.*, v.candidatures, b.presences, b.absences, b.taux_presence_pourcent, b.valeur_attribuee
             FROM Experimentation e JOIN vue_etudes_candidatures v USING (id_experimentation, id_chercheur)
             JOIN vue_bilan_experimentations b USING (id_experimentation, id_chercheur)
             WHERE e.id_chercheur = ? ORDER BY e.date_debut DESC, e.id_experimentation DESC',
            [$this->id]
        );
    }

    /** Langues disponibles (liste du critère « langue requise »). */
    public function languages(): array
    {
        return $this->lire('SELECT code_langue, libelle FROM Langue ORDER BY libelle');
    }


    /* ==================================================================
     * Cycle de vie d'une étude
     * ================================================================== */

    /**
     * Crée un brouillon avec notre procédure stockée ec_creer_experimentation et renvoie son identifiant.
     * $data['template'] : '' (vierge), 'standard' (modèle standard) ou le numéro d'une étude à dupliquer.
     */
    public function create(array $data): int
    {
        $modele = $data['template'] ?? '';
        $copie = []; // paramètres de l'étude dupliquée (vide pour une étude vierge)
        if ($modele !== 'standard' && $modele !== '') {
            $copie = $this->study(positiveId($modele));
            if ($copie === null) {
                fault('Ce modèle n’est pas disponible.', 'This template is unavailable.');
            }
        }

        $aujourdhui = parisDate('now');
        $titre = self::text($data['title'] ?? '', 160);
        $description = self::text($data['description'] ?? '', 1000, false);
        if ($description === '' && $copie) {
            $description = $copie['description'];
        }

        $typeRetribution = $copie['type_retribution'] ?? 'AUCUNE';
        $valeurRetribution = $copie['valeur_retribution'] ?? 0;
        // La procédure du rendu ne connaît pas l'indemnité financière : on crée sans rétribution,
        // puis le déclencheur de la migration remet le type et la valeur du modèle.
        $typePourLaProcedure = $typeRetribution === 'FINANCIERE' ? 'AUCUNE' : $typeRetribution;
        $valeurPourLaProcedure = $typeRetribution === 'FINANCIERE' ? 0 : $valeurRetribution;

        // validation requise : celle du modèle copié, sinon oui pour le modèle standard et non pour une étude vierge
        $validationRequise = $copie['validation_requise'] ?? ($modele === 'standard' ? 1 : 0);

        // La procédure exige une description : si elle est vide, on envoie le titre
        // (le déclencheur remet ensuite la description exacte du brouillon).
        $descriptionPourLaProcedure = $description === '' ? $titre : $description;

        BaseDeDonnees::callProcedure($this->db, 'ec_creer_experimentation', [
            $this->id, $titre, $descriptionPourLaProcedure,
            $aujourdhui->format('Y-m-d'), $aujourdhui->modify('+1 day')->format('Y-m-d'),
            $validationRequise,
            $copie['age_min'] ?? 18, $copie['age_max'] ?? 120, $copie['genre_requis'] ?? null, $copie['langue_requise'] ?? null,
            $copie['lunettes_autorisees'] ?? 1, 'v1', $typePourLaProcedure, $valeurPourLaProcedure,
        ], [
            // champs complémentaires, écrits par le déclencheur dans la même transaction
            'description' => $description,
            'duree' => $copie['duree_minutes'] ?? 60,
            'minimum' => $copie['min_sessions'] ?? 1,
            'maximum' => $copie ? $copie['max_sessions'] : 1,
            'thematique' => $copie['thematique'] ?? null,
            'lieu' => $copie['lieu'] ?? null,
            'modalite' => $copie['modalite'] ?? 'PRESENTIEL',
            'conditions' => $copie['conditions_retribution'] ?? null,
            'consignes' => $copie['consignes'] ?? null,
            'criteres' => $copie['criteres_declaratifs'] ?? null,
            'justificatif_requis' => (int) ($copie['justificatif_requis'] ?? 0),
            'modele_retribution' => $typeRetribution,
            'modele_valeur' => $valeurRetribution,
        ]);
        return (int) $this->db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    }

    /** Enregistre les paramètres d'une étude (formulaire « Paramètres et documents »). */
    public function update(int $studyId, array $data): void
    {
        // --- Lecture et validation de chaque champ (l'ordre compte : c'est l'ordre de l'UPDATE) ---
        $codesLangues = [''];
        foreach ($this->languages() as $langue) {
            $codesLangues[] = $langue['code_langue'];
        }
        $champs = [
            'titre' => self::text($data['titre'], 160),
            'description' => self::text($data['description'], 1000),
            'date_debut' => self::dateValide($data['date_debut']),
            'date_fin' => self::dateValide($data['date_fin']),
            'duree_minutes' => $data['duree_minutes'] === '' ? null : self::number($data['duree_minutes'], 1, 1440),
            'min_sessions' => self::number($data['min_sessions'], 1, 100),
            'max_sessions' => $data['max_sessions'] === '' ? null : self::number($data['max_sessions'], 1, 100),
            'thematique' => self::text($data['thematique'], 120, false) ?: null,
            'lieu' => self::text($data['lieu'], 120, false) ?: null,
            'modalite' => self::choice($data['modalite'], ['PRESENTIEL', 'DISTANCIEL']),
            'age_min' => self::number($data['age_min'], 0, 120),
            'age_max' => self::number($data['age_max'], 0, 120),
            'genre_requis' => self::choice($data['genre_requis'], ['', 'FEMME', 'HOMME', 'AUTRE', 'NON_PRECISE']) ?: null,
            'langue_requise' => self::choice($data['langue_requise'], $codesLangues) ?: null,
            'lunettes_autorisees' => (int) self::choice($data['lunettes_autorisees'], ['0', '1']),
            'validation_requise' => (int) self::choice($data['validation_requise'], ['0', '1']),
            'justificatif_requis' => (int) self::choice($data['justificatif_requis'] ?? '0', ['', '0', '1']),
            'version_consentement' => $data['version_consentement'],
            'type_retribution' => self::choice($data['type_retribution'], ['AUCUNE', 'COUPON', 'CREDIT', 'FINANCIERE']),
            'valeur_retribution' => str_replace(',', '.', trim($data['valeur_retribution'])), // accepte « 10,50 »
            'conditions_retribution' => self::text($data['conditions_retribution'], 500, false) ?: null,
            'consignes' => self::text($data['consignes'], 1000, false) ?: null,
            'criteres_declaratifs' => self::text($data['criteres_declaratifs'], 500, false) ?: null,
        ];

        // --- Règles entre les champs ---
        if (!$champs['validation_requise'] && $champs['justificatif_requis']) {
            fault('Une candidature avec justificatif doit être validée par le chercheur.', 'Applications with supporting documents require researcher approval.');
        }
        $bornesInvalides = $champs['age_max'] < $champs['age_min']
            || ($champs['max_sessions'] !== null && $champs['max_sessions'] < $champs['min_sessions']);
        if ($bornesInvalides || !preg_match('/^[A-Za-z0-9_-]{1,30}$/D', $champs['version_consentement'])) {
            fault('Vérifie les bornes d’âge et de sessions, puis la version de consentement.', 'Check the age and session ranges and consent version.');
        }

        // montant : 2 décimales maximum, > 0 seulement s'il y a une rétribution, et sous le plafond éventuel
        $montant = $champs['valeur_retribution'];
        $type = $champs['type_retribution'];
        $plafond = $this->config['reward_limits'][$type] ?? 999999.99;
        $formatOk = preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $montant) === 1;
        $coherent = ((float) $montant > 0) === ($type !== 'AUCUNE');
        if (!$formatOk || !$coherent || (float) $montant > $plafond) {
            fault('Vérifie le montant et le plafond de la rétribution choisie.', 'Check the amount and limit for the selected reward.');
        }

        // --- Contrôles qui dépendent de l'état actuel de l'étude, puis enregistrement ---
        $this->edit($studyId, function (array $etudeActuelle) use ($studyId, $champs): void {
            // une étude déjà ouverte peut garder une période d'un seul jour ; sinon la fin doit être après le début
            $memePeriode = $etudeActuelle['statut'] === 'OUVERTE'
                && $champs['date_debut'] === $etudeActuelle['date_debut'] && $champs['date_fin'] === $etudeActuelle['date_fin'];
            if ($champs['date_fin'] < $champs['date_debut'] || ($champs['date_fin'] === $champs['date_debut'] && !$memePeriode)) {
                fault('La date de fin doit être postérieure à la date de début.', 'The end date must be after the start date.');
            }
            if ($champs['duree_minutes'] === null && ($etudeActuelle['statut'] === 'BROUILLON' || $etudeActuelle['duree_minutes'] !== null)) {
                fault('Renseigne une durée de séance strictement positive.', 'Enter a session length greater than zero.');
            }

            // Dès qu'il y a une candidature, les critères et modalités ne peuvent plus changer (équité entre participants).
            $aDesCandidatures = count($this->lire("SELECT 1 FROM Inscription WHERE id_experimentation = ? AND statut IN ('VALIDEE','ATTENTE') LIMIT 1", [$studyId])) > 0;
            if ($aDesCandidatures) {
                $champsVerrouilles = ['age_min', 'age_max', 'genre_requis', 'langue_requise', 'lunettes_autorisees', 'validation_requise',
                    'min_sessions', 'max_sessions', 'modalite', 'type_retribution', 'valeur_retribution', 'criteres_declaratifs', 'justificatif_requis'];
                foreach ($champsVerrouilles as $champ) {
                    if ($champ === 'valeur_retribution') {
                        $inchange = (float) $etudeActuelle[$champ] === (float) $champs[$champ];
                    } else {
                        $inchange = (string) $etudeActuelle[$champ] === (string) $champs[$champ];
                    }
                    if (!$inchange) {
                        fault('Les critères et modalités sont verrouillés dès qu’une candidature est en cours ou confirmée.', 'Eligibility and participation terms are locked once there is a pending or confirmed application.');
                    }
                }
            }

            // les créneaux ouverts doivent rester compatibles (période, durée, salle ou distance)
            foreach ($this->planning($studyId) as $creneau) {
                if ($creneau['statut'] !== 'OUVERT') {
                    continue;
                }
                $debut = parisDate($creneau['debut']);
                $fin = parisDate($creneau['fin']);
                $horsPeriode = $debut->format('Y-m-d') < $champs['date_debut'] || $fin->format('Y-m-d') > $champs['date_fin'];
                $mauvaiseDuree = $champs['duree_minutes'] !== null && $fin->getTimestamp() - $debut->getTimestamp() !== 60 * $champs['duree_minutes'];
                $mauvaiseModalite = ($creneau['id_salle'] === null) !== ($champs['modalite'] === 'DISTANCIEL');
                if ($horsPeriode || $mauvaiseDuree || $mauvaiseModalite) {
                    fault('Les nouveaux paramètres sont incompatibles avec un créneau ouvert. Modifie d’abord le planning.', 'The new settings are incompatible with an open slot. Edit the schedule first.');
                }
            }

            // nouvelle version de notice sur une étude ouverte : le fichier doit déjà être déposé
            $nouvelleVersion = (string) $etudeActuelle['version_consentement'] !== $champs['version_consentement'];
            if ($etudeActuelle['statut'] === 'OUVERTE' && $nouvelleVersion
                && Documents::notice($this->db, $this->config, $studyId, $champs['version_consentement']) === null) {
                fault('Dépose la nouvelle version de la notice avant de l’activer.', 'Attach the new consent notice before activating it.');
            }

            // UPDATE Experimentation SET titre = ?, description = ?, ... (les noms de colonnes viennent du tableau ci-dessus, pas du formulaire)
            $morceaux = [];
            foreach (array_keys($champs) as $colonne) {
                $morceaux[] = $colonne . ' = ?';
            }
            $parametres = array_values($champs);
            $parametres[] = $studyId;
            $this->ecrire('UPDATE Experimentation SET ' . implode(', ', $morceaux) . ', modifie_le = UTC_TIMESTAMP() WHERE id_experimentation = ?',
                $parametres);
        });
    }

    /**
     * Ouvre le recrutement (le brouillon passe « OUVERTE » et apparaît dans le catalogue).
     * Conditions : description et durée renseignées, période valide, assez de créneaux futurs, notice déposée.
     */
    public function publish(int $studyId): void
    {
        $this->edit($studyId, function (array $etude) use ($studyId): void {
            $brouillonComplet = $etude['statut'] === 'BROUILLON'
                && trim($etude['description']) !== ''
                && $etude['duree_minutes'] !== null
                && $etude['date_fin'] > $etude['date_debut']
                && $etude['date_fin'] >= parisDate('now')->format('Y-m-d');
            if (!$brouillonComplet) {
                fault('Complète les paramètres du brouillon avant de l’ouvrir.', 'Complete the draft settings before opening this study.');
            }

            $lignes = $this->lire(
                "SELECT COUNT(*) AS nombre FROM Creneau c LEFT JOIN Salle s USING (id_salle)
                 WHERE c.id_experimentation = ? AND c.statut = 'OUVERT' AND c.debut > UTC_TIMESTAMP()
                     AND " . Creneaux::AVAILABLE_RESOURCES, [$studyId]
            );
            if ((int) $lignes[0]['nombre'] < (int) $etude['min_sessions']) {
                fault('Planifie assez de créneaux futurs avec des ressources disponibles pour le nombre minimal de séances.',
                    'Schedule enough future slots with available resources to meet the minimum session count.');
            }
            if (Documents::notice($this->db, $this->config, $studyId, $etude['version_consentement']) === null) {
                fault('Associe une notice de consentement correspondant à la version choisie.', 'Attach a consent notice matching the selected version.');
            }
            $this->ecrire("UPDATE Experimentation SET statut = 'OUVERTE', modifie_le = UTC_TIMESTAMP() WHERE id_experimentation = ?", [$studyId]);
        }, false, [], true);
    }

    /** Archive l'étude (lecture seule ensuite). Il ne doit plus rien rester en attente. */
    public function archive(int $studyId): void
    {
        $this->edit($studyId, function (array $etude) use ($studyId): void {
            $creneauxEnCours = $this->lire(
                "SELECT 1 FROM Creneau c WHERE c.id_experimentation = ? AND c.statut IN ('OUVERT','SUSPENDU')
                 AND (c.fin > UTC_TIMESTAMP() OR EXISTS (
                    SELECT 1 FROM Reservation r JOIN Inscription i USING (id_participant,id_experimentation)
                    WHERE r.id_experimentation = c.id_experimentation AND r.numero = c.numero
                    AND r.etat = 'RESERVEE' AND i.statut IN ('ATTENTE','VALIDEE')
                 )) LIMIT 1", [$studyId]);
            $candidaturesEnAttente = $this->lire("SELECT 1 FROM Inscription WHERE id_experimentation = ? AND statut = 'ATTENTE' LIMIT 1", [$studyId]);
            $retributionsEnAttente = $this->lire("SELECT 1 FROM SuiviRetribution WHERE id_experimentation = ? AND statut IN ('A_VALIDER','VALIDEE') LIMIT 1", [$studyId]);
            if (count($creneauxEnCours) > 0 || count($candidaturesEnAttente) > 0 || count($retributionsEnAttente) > 0) {
                fault('Traite les créneaux, candidatures et rétributions en attente avant d’archiver l’étude.', 'Resolve pending slots, applications and rewards before archiving the study.');
            }
            $this->ecrire("UPDATE PropositionCreneau SET statut = 'ANNULEE' WHERE id_experimentation = ? AND statut = 'ATTENTE'", [$studyId]);
            $this->ecrire("UPDATE Experimentation SET statut = 'ARCHIVEE', modifie_le = UTC_TIMESTAMP() WHERE id_experimentation = ?", [$studyId]);
        });
    }

    /** Supprime définitivement une étude SANS historique (sinon il faut l'archiver). */
    public function remove(int $studyId): void
    {
        $fichiersASupprimer = [];
        $this->edit($studyId, function (array $etude) use ($studyId, &$fichiersASupprimer): void {
            $aUnHistorique = count($this->lire('SELECT 1 FROM Inscription WHERE id_experimentation = ? LIMIT 1', [$studyId])) > 0
                || count($this->lire('SELECT 1 FROM ConsentementParticipant WHERE id_experimentation = ? LIMIT 1', [$studyId])) > 0
                || count($this->lire("SELECT 1 FROM Creneau WHERE id_experimentation = ? AND statut = 'OUVERT' AND debut <= UTC_TIMESTAMP() LIMIT 1", [$studyId])) > 0;
            if ($aUnHistorique) {
                fault('Cette étude contient un historique. Archive-la lorsque le suivi est terminé.', 'This study has recorded history. Archive it when follow-up is complete.');
            }

            foreach (Documents::list($this->db, $studyId, true) as $document) {
                $fichiersASupprimer[] = $document['chemin_stockage'];
            }
            // suppression dans l'ordre des clés étrangères (les tables « enfants » d'abord)
            $this->ecrire('DELETE FROM PropositionCreneau WHERE id_experimentation = ?', [$studyId]);
            $this->ecrire('DELETE FROM AffectationEquipement WHERE id_experimentation = ?', [$studyId]);
            $this->ecrire('DELETE FROM Creneau WHERE id_experimentation = ?', [$studyId]);
            $this->ecrire('DELETE FROM Document WHERE id_experimentation = ?', [$studyId]);
            $this->ecrire('DELETE FROM Experimentation WHERE id_experimentation = ?', [$studyId]);
        }, true);

        // les fichiers sont supprimés seulement une fois la base modifiée avec succès
        foreach ($fichiersASupprimer as $chemin) {
            if (is_string($chemin)) {
                Documents::purge($this->config, $chemin);
            }
        }
    }


    /* ==================================================================
     * Consultation
     * ================================================================== */

    /** Créneaux de l'étude avec le nombre de places réservées et l'état des ressources. */
    public function planning(int $studyId): array
    {
        return $this->lire(
            "SELECT c.*, s.nom AS salle, COUNT(CASE WHEN r.etat <> 'ANNULEE' THEN 1 END) AS reservees,
                (c.statut = 'SUSPENDU' OR (c.statut = 'OUVERT' AND c.fin > UTC_TIMESTAMP()
                    AND NOT (" . Creneaux::AVAILABLE_RESOURCES . "))) AS ressource_indisponible
             FROM Experimentation e JOIN Creneau c USING (id_experimentation)
             LEFT JOIN Salle s ON s.id_salle = c.id_salle
             LEFT JOIN Reservation r USING (id_experimentation, numero)
             WHERE e.id_experimentation = ? AND e.id_chercheur = ?
             GROUP BY c.id_experimentation, c.numero, c.id_salle, c.debut, c.fin, c.places, c.statut,
                c.lien_virtuel, c.motif_annulation, s.nom, s.etat
             ORDER BY c.debut, c.numero",
            [$studyId, $this->id]
        );
    }

    /** Candidats de l'étude avec un profil limité (âge, genre, lunettes, langues), les candidatures en attente d'abord. */
    public function candidates(int $studyId): array
    {
        return $this->lire(
            "SELECT i.*, u.nom, u.prenom, TIMESTAMPDIFF(YEAR,p.date_naissance,CURDATE()) AS age,
                p.genre, p.porte_lunettes, (j.id_participant IS NOT NULL) AS a_justificatif,
                (SELECT GROUP_CONCAT(l.libelle ORDER BY l.libelle SEPARATOR ', ')
                 FROM ParticipantLangue pl JOIN Langue l USING (code_langue)
                 WHERE pl.id_participant = i.id_participant) AS langues
             FROM Experimentation e JOIN Inscription i USING (id_experimentation)
             JOIN Participant p ON p.id_utilisateur = i.id_participant
             JOIN Utilisateur u ON u.id_utilisateur = i.id_participant
             LEFT JOIN JustificatifCandidature j ON j.id_participant = i.id_participant AND j.id_experimentation = i.id_experimentation
             WHERE e.id_experimentation = ? AND e.id_chercheur = ?
             ORDER BY (i.statut = 'ATTENTE') DESC, u.nom, u.prenom",
            [$studyId, $this->id]
        );
    }

    /** Répertoire : participants inscrits (ou en attente) dans au moins une étude du chercheur. */
    public function directory(): array
    {
        return $this->lire(
            "SELECT i.id_participant, e.id_experimentation, e.titre, u.nom, u.prenom, i.statut
             FROM Experimentation e JOIN Inscription i USING (id_experimentation)
             JOIN Utilisateur u ON u.id_utilisateur = i.id_participant
             WHERE e.id_chercheur = ? AND i.statut IN ('ATTENTE','VALIDEE')
             ORDER BY u.nom,u.prenom,e.titre,i.id_participant",
            [$this->id]
        );
    }

    /** Créneaux déjà prévus dans les salles du laboratoire pour un jour donné (onglet Ressources). */
    public function availability(string $calendarDate): array
    {
        $jour = new DateTimeImmutable(self::dateValide($calendarDate), new DateTimeZone('Europe/Paris'));
        $utc = new DateTimeZone('UTC');
        $debutDuJour = $jour->setTimezone($utc)->format('Y-m-d H:i:s');
        $finDuJour = $jour->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        return $this->lire(
            "SELECT c.id_salle, c.debut, c.fin, s.nom AS salle FROM Creneau c
             JOIN Salle s USING (id_salle) JOIN Chercheur x USING (id_laboratoire)
             WHERE x.id_utilisateur = ? AND c.statut = 'OUVERT' AND c.debut < ? AND c.fin > ?
             ORDER BY s.nom, c.debut",
            [$this->id, $finDuJour, $debutDuJour]
        );
    }

    /** Réservations de l'étude (ou d'un seul créneau), avec l'état de la rétribution. */
    public function bookings(int $studyId, ?int $number = null): array
    {
        $sql = "SELECT r.*, i.statut AS inscription, u.nom, u.prenom, c.debut, c.fin, c.statut AS creneau_statut,
                t.type_retribution, t.valeur, sr.statut AS suivi_retribution, sr.emis_le
             FROM Experimentation e JOIN Reservation r USING (id_experimentation)
             JOIN Inscription i USING (id_participant,id_experimentation)
             JOIN Utilisateur u ON u.id_utilisateur = r.id_participant
             JOIN Creneau c USING (id_experimentation,numero)
             LEFT JOIN Retribution t USING (id_participant,id_experimentation,numero)
             LEFT JOIN SuiviRetribution sr USING (id_participant,id_experimentation,numero)
             WHERE e.id_experimentation = ? AND e.id_chercheur = ?";
        $parametres = [$studyId, $this->id];
        if ($number !== null) {
            $sql .= ' AND r.numero = ?';
            $parametres[] = $number;
        }
        return $this->lire($sql . ' ORDER BY c.debut,u.nom,u.prenom', $parametres);
    }


    /* ==================================================================
     * Candidatures
     * ================================================================== */

    /**
     * Accepte ou refuse une candidature en attente (procédure stockée ec_decider_inscription).
     * Pour accepter, le participant doit encore avoir assez de créneaux futurs, avec salle et matériel disponibles.
     */
    public function decide(int $studyId, int $person, bool $accept, string $reason): void
    {
        $motif = self::text($reason, 250, false);
        $verrous = ['participant:' . $person];

        $this->avecVerrouSurLEtude($studyId, function (array $etude) use ($studyId, $person, $accept, $motif): void {
            $lignes = $this->lire('SELECT statut FROM Inscription WHERE id_experimentation = ? AND id_participant = ?', [$studyId, $person]);
            if (($lignes[0]['statut'] ?? '') !== 'ATTENTE') {
                fault('La candidature n’est plus en attente.', 'This application is no longer pending.');
            }

            $creneauxChoisis = [];
            if ($accept) {
                $creneauxChoisis = $this->lire(
                    "SELECT r.numero, r.validation_creneau, c.debut, c.fin, s.nom, (" . Creneaux::AVAILABLE_RESOURCES . ") AS ressources_disponibles
                     FROM Reservation r
                     JOIN Creneau c USING (id_experimentation,numero) LEFT JOIN Salle s USING (id_salle)
                     WHERE r.id_experimentation = ? AND r.id_participant = ? AND r.etat = 'RESERVEE'
                        AND r.validation_creneau <> 'REFUSEE' AND c.statut = 'OUVERT' AND c.debut > UTC_TIMESTAMP()
                     ORDER BY c.debut",
                    [$studyId, $person]
                );
                if (count($creneauxChoisis) < (int) $etude['min_sessions']) {
                    fault('Le nombre de créneaux futurs sélectionnés ne permet plus de valider la candidature.', 'The selected future slots no longer meet the minimum session count.');
                }
                foreach ($creneauxChoisis as $creneau) {
                    if ((int) $creneau['ressources_disponibles'] === 0) {
                        fault('Un créneau sélectionné est indisponible. Vérifie la salle et le matériel avant d’accepter la candidature.',
                            'A selected slot is unavailable. Check its room and equipment before accepting the application.');
                    }
                }
            }

            // texte de la notification et du courriel envoyés au participant
            $titre = $accept ? 'Candidature acceptée' : 'Candidature refusée';
            $message = $etude['titre'];
            $courriel = $titre . '. Consulte tes réservations pour retrouver la décision.';
            if (!$accept && $motif !== '') {
                $message .= "\n" . $motif;
            }
            if ($accept) {
                if (count($creneauxChoisis) === 1 && $creneauxChoisis[0]['validation_creneau'] === 'VALIDEE') {
                    // une seule séance déjà confirmée : on donne la convocation directement
                    $rendezVous = displayDate($creneauxChoisis[0]['debut']) . ' · ' . displayHours($creneauxChoisis[0]['debut'], $creneauxChoisis[0]['fin'])
                        . ' (heure de Paris) · ' . ($creneauxChoisis[0]['nom'] ?? 'À distance');
                    $message .= "\n" . $rendezVous;
                    $courriel = $titre . ".\n" . $rendezVous;
                } else {
                    $message .= "\nConsulte ton calendrier pour suivre la validation de tes créneaux.";
                }
            }

            $motifPourLaProcedure = (!$accept && $motif !== '') ? $motif : null;
            BaseDeDonnees::callProcedure($this->db, 'ec_decider_inscription',
                [$this->id, $person, $studyId, (int) $accept, $motifPourLaProcedure],
                ['acteur' => $this->id, 'titre' => $titre, 'message' => $message, 'courriel' => $courriel]);
        }, false, $verrous, $accept);
    }

    /**
     * Décision sur UN créneau choisi par un participant déjà accepté :
     * accepter, refuser, ou le remplacer par un autre créneau ($replacement).
     */
    public function decideSlot(int $studyId, int $number, int $person, bool $accept, string $reason, int $replacement = 0): void
    {
        $motif = self::text($reason, 250, false);
        $verrous = ['participant:' . $person, 'creneau:' . $studyId . ':' . $number];
        if ($replacement) {
            $verrous[] = 'creneau:' . $studyId . ':' . $replacement;
        }

        $this->edit($studyId, function (array $etude) use ($studyId, $number, $person, $accept, $motif, $replacement): void {
            $reservation = $this->reservation($studyId, $number, $person);
            $enAttente = $reservation['inscription'] === 'VALIDEE'
                && $reservation['etat'] === 'RESERVEE'
                && $reservation['validation_creneau'] === 'ATTENTE'
                && $reservation['creneau_statut'] === 'OUVERT'
                && utcDate($reservation['debut']) > utcDate('now');
            if (!$enAttente) {
                fault('Ce créneau n’est plus en attente de décision.', 'This slot is no longer awaiting a decision.');
            }

            $creneauDeRemplacement = null;
            if ($replacement) {
                // le créneau de remplacement doit être accessible à CE participant (places, critères, conflits)
                $participant = new Participant($this->db, $person, $this->config);
                foreach ($participant->slots($studyId, [], $number) as $creneau) {
                    if ((int) $creneau['numero'] === $replacement) {
                        $creneauDeRemplacement = $creneau;
                    }
                }
                if ($creneauDeRemplacement === null) {
                    fault('Le créneau de remplacement est complet, indisponible ou incompatible avec le participant.',
                        'The replacement slot is full, unavailable or unsuitable for the participant.');
                }
            } elseif ($accept) {
                $disponible = $this->lire('SELECT 1 FROM Creneau c LEFT JOIN Salle s USING (id_salle)
                     WHERE c.id_experimentation = ? AND c.numero = ? AND ' . Creneaux::AVAILABLE_RESOURCES, [$studyId, $number]);
                if (count($disponible) === 0) {
                    fault('Ce créneau est indisponible. Vérifie la salle et le matériel avant de le confirmer.',
                        'This slot is unavailable. Check its room and equipment before confirming it.');
                }
            }

            // accepté : VALIDEE / RESERVEE ; refusé ou remplacé : REFUSEE / ANNULEE
            if ($accept && !$replacement) {
                $validation = 'VALIDEE';
                $etat = 'RESERVEE';
            } else {
                $validation = 'REFUSEE';
                $etat = 'ANNULEE';
            }
            $this->ecrire('UPDATE Reservation SET validation_creneau = ?, etat = ?
                WHERE id_experimentation = ? AND numero = ? AND id_participant = ?', [$validation, $etat, $studyId, $number, $person]);

            if ($replacement) {
                $this->ecrire("INSERT INTO Reservation (id_participant, id_experimentation, numero, validation_creneau)
                    VALUES (?, ?, ?, 'VALIDEE')", [$person, $studyId, $replacement]);
                $this->ecrire('DELETE FROM ReservationTemporaire WHERE id_participant = ? AND id_experimentation = ?', [$person, $studyId]);
                $detail = displayDate($creneauDeRemplacement['debut']) . ' · ' . displayHours($creneauDeRemplacement['debut'], $creneauDeRemplacement['fin'])
                    . ' (heure de Paris) · ' . ($creneauDeRemplacement['salle'] ?? 'À distance');
                Notifications::send($this->db, $person, Notifications::URGENT_PLANNING, 'Nouveau créneau attribué',
                    $etude['titre'] . "\n" . $detail, $studyId, $this->id, "Nouveau créneau attribué.\n" . $detail);
                return;
            }

            $titre = $accept ? 'Créneau confirmé' : 'Créneau non retenu';
            $horaire = displayDate($reservation['debut']) . ' · ' . displayHours($reservation['debut'], $reservation['fin']) . ' (heure de Paris)';
            $message = $etude['titre'] . "\n" . $horaire;
            if (!$accept && $motif !== '') {
                $message .= "\n" . $motif;
            }
            Notifications::send($this->db, $person, 'DECISION', $titre, $message, $studyId, $this->id, $titre . ".\n" . $horaire);
        }, false, $verrous, $accept || $replacement > 0);
    }


    /* ==================================================================
     * Suivi des séances et rétributions
     * ================================================================== */

    /**
     * Émargement après la séance (procédure stockée ec_valider_presence).
     * $attendance : 'present', 'absent' ou 'excused' (absence excusée).
     */
    public function markAttendance(int $studyId, int $number, int $person, string $attendance): void
    {
        self::choice($attendance, ['present', 'absent', 'excused']);
        $verrous = ['participant:' . $person, 'creneau:' . $studyId . ':' . $number];

        $this->avecVerrouSurLEtude($studyId, function () use ($studyId, $number, $person, $attendance): void {
            $reservation = $this->reservation($studyId, $number, $person);
            $peutEmarger = $reservation['inscription'] === 'VALIDEE'
                && $reservation['validation_creneau'] === 'VALIDEE'
                && $reservation['etat'] === 'RESERVEE'
                && $reservation['creneau_statut'] === 'OUVERT'
                && utcDate($reservation['fin']) <= utcDate('now'); // la séance doit être terminée
            if (!$peutEmarger) {
                fault('L’émargement exige un créneau terminé et une réservation confirmée.', 'Attendance requires a completed slot and a confirmed booking.');
            }
            $present = $attendance === 'present' ? 1 : 0;
            $excusee = $attendance === 'excused' ? 1 : 0;
            BaseDeDonnees::callProcedure($this->db, 'ec_valider_presence',
                [$this->id, $person, $studyId, $number, $present], ['excusee' => $excusee]);
        }, false, $verrous);
    }

    /** Rétribution d'un participant : $action = 'validate' (valider) puis 'issue' (émettre). */
    public function reward(int $studyId, int $number, int $person, string $action, string $code): void
    {
        self::choice($action, ['validate', 'issue']);
        $verrous = ['participant:' . $person, 'creneau:' . $studyId . ':' . $number, 'stock-coupons'];
        $this->edit($studyId, function (array $etude) use ($number, $person, $action, $code): void {
            $this->enregistrerRetribution($etude, $number, $person, $action, trim($code));
        }, false, $verrous);
    }

    /** Codes de coupons encore disponibles (pas encore attribués) pour l'étude. */
    public function stockCoupons(int $studyId): array
    {
        return $this->lire('SELECT b.code_coupon FROM StockCoupon b JOIN Experimentation e USING (id_experimentation)
            WHERE b.id_experimentation = ? AND e.id_chercheur = ?
                AND NOT EXISTS (SELECT 1 FROM SuiviRetribution r WHERE r.code_coupon = b.code_coupon)
            ORDER BY b.ajoute_le, b.code_coupon', [$studyId, $this->id]);
    }

    /** Ajoute des codes de coupons au stock (un par ligne, 250 au maximum). Renvoie le nombre de codes ajoutés. */
    public function addCoupons(int $studyId, string $input): int
    {
        $codes = [];
        foreach (preg_split('/\R/u', $input) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ($ligne !== '' && !in_array($ligne, $codes, true)) {
                $codes[] = $ligne;
            }
        }
        if (count($codes) === 0 || count($codes) > 250) {
            fault('Saisis entre 1 et 250 codes, un par ligne.', 'Enter between 1 and 250 codes, one per line.');
        }

        $this->edit($studyId, function (array $etude) use ($studyId, $codes): void {
            if ($etude['type_retribution'] !== 'COUPON') {
                fault('Cette étude n’utilise pas de bons.', 'This study does not use vouchers.');
            }
            foreach ($codes as $code) {
                self::text($code, 100);
                $dejaUtilise = $this->lire('SELECT 1 FROM StockCoupon WHERE code_coupon = ? UNION ALL SELECT 1 FROM SuiviRetribution WHERE code_coupon = ?', [$code, $code]);
                if (count($dejaUtilise) > 0) {
                    fault('Un des codes est déjà présent ou a déjà été émis.', 'One of the codes already exists or has been issued.');
                }
                $this->ecrire('INSERT INTO StockCoupon (id_experimentation, code_coupon) VALUES (?,?)', [$studyId, $code]);
            }
        }, false, ['stock-coupons']);
        return count($codes);
    }

    /**
     * Émission groupée : émet toutes les rétributions déjà validées d'un créneau.
     * Tout se fait dans une seule transaction : si une émission échoue (stock vide...), aucune n'est enregistrée.
     */
    public function issueRewards(int $studyId, int $number): int
    {
        $nombre = 0;
        $verrous = ['creneau:' . $studyId . ':' . $number, 'stock-coupons'];
        $this->edit($studyId, function (array $etude) use ($studyId, $number, &$nombre): void {
            foreach ($this->bookings($studyId, $number) as $reservation) {
                if ($reservation['suivi_retribution'] === 'VALIDEE') {
                    $this->enregistrerRetribution($etude, $number, (int) $reservation['id_participant'], 'issue', '');
                    $nombre++;
                }
            }
        }, false, $verrous);
        return $nombre;
    }

    /**
     * Raison pour laquelle la rétribution ne peut pas encore être donnée, ou null si tout est bon.
     * Il faut : assez de présences validées, et les réponses aux questionnaires requis.
     */
    public function rewardBlockReason(int $studyId, int $person, int $minimumSessions): ?string
    {
        $lignes = $this->lire(
            <<<'SQL'
                WITH Presences AS (
                    SELECT r.numero FROM Reservation r JOIN Creneau c USING (id_experimentation, numero)
                    WHERE r.id_experimentation = ? AND r.id_participant = ? AND r.etat = 'PRESENT'
                        AND r.validation_creneau = 'VALIDEE' AND c.statut = 'OUVERT'
                )
                SELECT (SELECT COUNT(*) FROM Presences) AS presences,
                    EXISTS (
                        SELECT 1 FROM Document d
                        WHERE d.id_experimentation = ? AND d.type_document = 'QUESTIONNAIRE' AND d.retire_le IS NULL
                            AND (d.url_externe IS NOT NULL OR d.questions_locales IS NOT NULL)
                            AND (d.numero_creneau IS NULL OR d.numero_creneau IN (SELECT numero FROM Presences))
                            AND NOT EXISTS (
                                SELECT 1 FROM ParticipationQuestionnaire q
                                WHERE q.id_document = d.id_document AND q.id_participant = ? AND q.verifie_le IS NOT NULL
                            )
                    ) AS questionnaires_manquants
                SQL,
            [$studyId, $person, $studyId, $person]
        );
        $avancement = $lignes[0];
        if ((int) $avancement['presences'] < $minimumSessions) {
            return tr('Le nombre de présences obligatoires du protocole n’est pas atteint.',
                'The required number of attended sessions has not been met.');
        }
        if ((int) $avancement['questionnaires_manquants'] === 1) {
            return tr('Les réponses aux questionnaires requis doivent être vérifiées avant l’émission.',
                'Required questionnaire responses must be verified before issuing the reward.');
        }
        return null;
    }

    /** Incidents signalés sur un créneau. */
    public function incidents(int $studyId, int $number): array
    {
        return $this->lire(
            'SELECT i.*, e.designation FROM IncidentSession i LEFT JOIN Equipement e USING (id_equipement)
             WHERE i.id_experimentation = ? AND i.numero = ? ORDER BY i.signale_le DESC',
            [$studyId, $number]
        );
    }

    /**
     * Signale un incident sur une séance en cours ou terminée depuis moins de 30 jours.
     * Pour un incident MATÉRIEL, les gestionnaires du laboratoire sont prévenus.
     */
    public function reportIncident(int $studyId, int $number, string $nature, string $description, ?int $equipment): void
    {
        self::choice($nature, ['MATERIEL', 'LOGICIEL', 'ABANDON', 'AUTRE']);
        $texte = self::text($description, 1500);

        $this->edit($studyId, function (array $etude) use ($studyId, $number, $nature, $texte, $equipment): void {
            $lignes = $this->lire("SELECT * FROM Creneau WHERE id_experimentation = ? AND numero = ? AND statut = 'OUVERT'
                AND debut <= UTC_TIMESTAMP() AND fin >= UTC_TIMESTAMP() - INTERVAL 30 DAY", [$studyId, $number]);
            if (count($lignes) === 0) {
                fault('Le signalement concerne une session commencée au cours des 30 derniers jours ou encore en cours.', 'Report incidents for a session currently underway or within 30 days of its end.');
            }
            $creneau = $lignes[0];

            if ($equipment !== null) {
                $affecte = $this->lire('SELECT 1 FROM AffectationEquipement
                    WHERE id_experimentation = ? AND numero = ? AND id_equipement = ?', [$studyId, $number, $equipment]);
                if (count($affecte) === 0) {
                    fault('Cet équipement n’est pas affecté à la session.', 'This item is not allocated to the session.');
                }
            }

            $this->ecrire('INSERT INTO IncidentSession (id_experimentation,numero,id_equipement,nature,description)
                VALUES (?,?,?,?,?)', [$studyId, $number, $equipment, $nature, $texte]);

            if ($nature === 'MATERIEL') {
                // gestionnaires du laboratoire de la salle (ou, à distance, du laboratoire du chercheur)
                $gestionnaires = $this->lire('SELECT g.id_utilisateur FROM Gestionnaire g JOIN Utilisateur u USING(id_utilisateur)
                    WHERE u.actif = 1 AND g.id_laboratoire = COALESCE((SELECT id_laboratoire FROM Salle WHERE id_salle = ?),
                    (SELECT id_laboratoire FROM Chercheur WHERE id_utilisateur = ?))', [$creneau['id_salle'], $this->id]);
                foreach ($gestionnaires as $gestionnaire) {
                    Notifications::send($this->db, (int) $gestionnaire['id_utilisateur'], 'INCIDENT', 'Incident matériel',
                        $etude['titre'] . "\n" . $texte, $studyId, $this->id);
                }
            }
        }, false, ['creneau:' . $studyId . ':' . $number]);
    }


    /* ==================================================================
     * Messages aux participants
     * ================================================================== */

    /** Messages déjà envoyés pour l'étude, avec le nombre de destinataires et de lectures. */
    public function communications(int $studyId): array
    {
        return $this->lire(
            'SELECT c.*, u.prenom, u.nom,
                (SELECT COUNT(*) FROM Notification n WHERE n.id_communication = c.id_communication) AS remises,
                (SELECT COUNT(*) FROM Notification n WHERE n.id_communication = c.id_communication AND n.lu_le IS NOT NULL) AS lues
             FROM CommunicationEtude c JOIN Experimentation e USING (id_experimentation)
             LEFT JOIN Utilisateur u ON u.id_utilisateur = c.id_participant
             WHERE c.id_experimentation = ? AND e.id_chercheur = ? ORDER BY c.envoye_le DESC, c.id_communication DESC', [$studyId, $this->id]);
    }

    /**
     * Envoie un message aux participants acceptés : à tous, à un seul ($person) ou aux inscrits d'un créneau ($number).
     * Renvoie le nombre de destinataires.
     */
    public function communicate(int $studyId, string $subject, string $body, ?int $person, ?int $number): int
    {
        $objet = self::text($subject, 120);
        $corps = self::text($body, 2000);
        $nombre = 0;

        $this->edit($studyId, function (array $etude) use ($studyId, $objet, $corps, $person, $number, &$nombre): void {
            // (? IS NULL OR ...) : la condition ne s'applique que si le paramètre est renseigné
            $destinataires = $this->lire(
                "SELECT i.id_participant FROM Inscription i JOIN Utilisateur u ON u.id_utilisateur = i.id_participant
                 WHERE i.id_experimentation = ? AND i.statut = 'VALIDEE' AND u.actif = 1
                 AND (? IS NULL OR i.id_participant = ?) AND (? IS NULL OR EXISTS (
                    SELECT 1 FROM Reservation r JOIN Creneau c USING (id_experimentation,numero)
                    WHERE r.id_experimentation = i.id_experimentation AND r.id_participant = i.id_participant
                    AND r.numero = ? AND r.etat = 'RESERVEE' AND c.statut = 'OUVERT'))",
                [$studyId, $person, $person, $number, $number]
            );
            if (count($destinataires) === 0) {
                fault('Aucun inscrit ne correspond à cette cible.', 'No registered participant matches this audience.');
            }
            $nombre = count($destinataires);

            // le message est archivé une fois, puis chaque destinataire reçoit une notification liée à cet envoi
            $this->ecrire('INSERT INTO CommunicationEtude (id_experimentation,id_participant,numero,objet,corps,destinataires)
                VALUES (?,?,?,?,?,?)', [$studyId, $person, $number, $objet, $corps, $nombre]);
            $idCommunication = (int) $this->db->lastInsertId();
            foreach ($destinataires as $destinataire) {
                Notifications::send($this->db, (int) $destinataire['id_participant'], 'MESSAGE', $objet, $corps, $studyId, $this->id,
                    null, $idCommunication);
            }
        });
        return $nombre;
    }


    /* ==================================================================
     * Modification sécurisée d'une étude
     * ================================================================== */

    /**
     * Exécute $action($etude) dans une transaction, sous verrou sur l'étude.
     *   $allowArchived  : autoriser une étude archivée (sinon : erreur, une étude archivée est en lecture seule) ;
     *   $extraLocks     : verrous supplémentaires (participant, créneau...) ;
     *   $lockLaboratory : verrouiller aussi le laboratoire (quand on touche au planning partagé).
     * Utilisée aussi par le contrôleur pour les documents.
     */
    public function edit(int $studyId, callable $action, bool $allowArchived = false, array $extraLocks = [], bool $lockLaboratory = false): void
    {
        $this->avecVerrouSurLEtude($studyId, function (array $etude) use ($action): void {
            BaseDeDonnees::transaction($this->db, function () use ($action, $etude) {
                return $action($etude);
            });
        }, $allowArchived, $extraLocks, $lockLaboratory);
    }

    /** Comme edit(), mais SANS transaction (pour les procédures stockées qui gèrent la leur). */
    private function avecVerrouSurLEtude(int $idEtude, callable $action, bool $autoriserArchivee, array $verrousEnPlus, bool $verrouLaboratoire = false): void
    {
        $verrous = array_merge(['etude:' . $idEtude], $verrousEnPlus);
        if ($verrouLaboratoire) {
            $laboratoire = BaseDeDonnees::studyLaboratory($this->db, $idEtude);
            array_unshift($verrous, 'laboratoire:' . $laboratoire); // le laboratoire en premier, comme partout
        }
        BaseDeDonnees::withLocks($this->db, $verrous, function () use ($idEtude, $action, $autoriserArchivee): void {
            $etude = $this->study($idEtude); // relue sous verrou : elle a pu changer
            if ($etude === null || (!$autoriserArchivee && $etude['statut'] === 'ARCHIVEE')) {
                fault('Cette étude n’est pas modifiable.', 'This study cannot be modified.');
            }
            $action($etude);
        });
    }

    /**
     * Valide ($action = 'validate') ou émet ($action = 'issue') la rétribution d'un participant présent.
     * À l'émission d'un coupon : code saisi, ou à défaut le premier code du stock.
     */
    private function enregistrerRetribution(array $etude, int $numero, int $idParticipant, string $action, string $code): void
    {
        $idEtude = (int) $etude['id_experimentation'];
        $reservation = $this->reservation($idEtude, $numero, $idParticipant);

        $etapeAttendue = $action === 'validate' ? 'A_VALIDER' : 'VALIDEE';
        if ($reservation['etat'] !== 'PRESENT' || $reservation['inscription'] !== 'VALIDEE' || $reservation['suivi_retribution'] !== $etapeAttendue) {
            fault('Cette rétribution n’est pas à l’étape attendue.', 'This reward is not at the expected stage.');
        }
        $blocage = $this->rewardBlockReason($idEtude, $idParticipant, (int) $etude['min_sessions']);
        if ($blocage !== null) {
            throw new DomainException($blocage); // message déjà traduit
        }

        // --- Validation ---
        if ($action === 'validate') {
            $this->ecrire("UPDATE SuiviRetribution SET statut = 'VALIDEE', valide_le = UTC_TIMESTAMP()
                WHERE id_experimentation = ? AND numero = ? AND id_participant = ?", [$idEtude, $numero, $idParticipant]);
            return;
        }

        // --- Émission ---
        $coupon = null;
        if ($reservation['type_retribution'] === 'COUPON') {
            if ($code === '') {
                $stock = $this->stockCoupons($idEtude);
                $coupon = $stock[0]['code_coupon'] ?? null;
            } else {
                $coupon = self::text($code, 100);
            }
            if ($coupon === null) {
                fault('Ajoute des codes au stock de bons avant l’émission.', 'Add voucher codes to stock before issuing rewards.');
            }
            // un code ne peut servir qu'une fois (et ne doit pas appartenir au stock d'une autre étude)
            $dejaPris = $this->lire('SELECT 1 FROM SuiviRetribution WHERE code_coupon = ? UNION ALL
                SELECT 1 FROM StockCoupon WHERE code_coupon = ? AND id_experimentation <> ?', [$coupon, $coupon, $idEtude]);
            if (count($dejaPris) > 0) {
                fault('Ce code de bon est déjà réservé ou attribué.', 'This voucher code is already reserved or issued.');
            }
        }

        // coupon : transmis au participant ; crédit ou indemnité : enregistré, en attente de versement par l'université
        $statut = $coupon === null ? 'ENREGISTREE' : 'TRANSMISE';
        $this->ecrire('UPDATE SuiviRetribution SET statut = ?, emis_le = UTC_TIMESTAMP(), code_coupon = ?
            WHERE id_experimentation = ? AND numero = ? AND id_participant = ?', [$statut, $coupon, $idEtude, $numero, $idParticipant]);

        $titre = $coupon === null ? 'Rétribution enregistrée' : 'Rétribution disponible';
        $message = $etude['titre'] . "\n" . rewardLabel($reservation['type_retribution'], (string) $reservation['valeur']);
        if ($coupon !== null) {
            $message .= "\nCode du bon : " . $coupon;
        }
        Notifications::send($this->db, $idParticipant, 'RETRIBUTION', $titre, $message, $idEtude, $this->id);
    }

    /** La réservation d'un participant sur un créneau de l'étude (erreur si elle n'existe pas). */
    private function reservation(int $idEtude, int $numero, int $idParticipant): array
    {
        foreach ($this->bookings($idEtude, $numero) as $ligne) {
            if ((int) $ligne['id_participant'] === $idParticipant) {
                return $ligne;
            }
        }
        fault('Réservation introuvable dans cette étude.', 'This booking was not found in the study.');
    }

    /** Exécute une requête SELECT préparée et renvoie toutes les lignes. */
    private function lire(string $sql, array $parametres = []): array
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


    /* ==================================================================
     * Validation des champs de formulaire (aussi utilisées par le contrôleur)
     * ================================================================== */

    /** Texte sans caractères de contrôle, de longueur maximale $limit (obligatoire par défaut). */
    public static function text(string $value, int $limit, bool $required = true): string
    {
        $value = trim($value);
        if (!validText($value, $limit, $required)) {
            fault('Un champ est vide, trop long ou invalide.', 'A field is empty, too long or invalid.');
        }
        return $value;
    }

    /** Nombre entier compris entre $minimum et $maximum. */
    public static function number(string $value, int $minimum, int $maximum): int
    {
        $nombre = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);
        if ($nombre === false) {
            fault('Une valeur numérique est hors des limites autorisées.', 'A numeric value is outside the allowed range.');
        }
        return $nombre;
    }

    /** Valeur qui doit faire partie d'une liste autorisée. */
    public static function choice(string $value, array $allowed): string
    {
        if (!in_array($value, $allowed, true)) {
            fault('Une option sélectionnée est indisponible.', 'A selected option is unavailable.');
        }
        return $value;
    }

    /** Date AAAA-MM-JJ qui existe vraiment (à partir de 1900). */
    private static function dateValide(string $value): string
    {
        $valide = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $morceaux) === 1
            && (int) $morceaux[1] >= 1900
            && checkdate((int) $morceaux[2], (int) $morceaux[3], (int) $morceaux[1]);
        if (!$valide) {
            fault('Une date est invalide.', 'A date is invalid.');
        }
        return $value;
    }
}
