<?php
/*
 * Modèle « Gestionnaire » : tout ce que le gestionnaire de laboratoire peut consulter ou modifier.
 *   - salles et équipements de SON laboratoire (ajout, modification, retrait, panne) ;
 *   - planning des créneaux et plages libres ;
 *   - études du laboratoire (lecture) ;
 *   - horaires d'ouverture et taux d'utilisation des ressources.
 *
 * Toutes les requêtes sont limitées au laboratoire du gestionnaire ($this->laboratoire).
 */
declare(strict_types=1);

final class Gestionnaire
{
    private PDO $db;
    private int $idGestionnaire;
    private int $laboratoire;
    /** Horaires d'ouverture déjà lus en base (pour ne pas refaire la requête à chaque jour). */
    private ?array $horaires = null;

    public function __construct(PDO $db, int $actor)
    {
        $this->db = $db;
        $this->idGestionnaire = $actor;

        // laboratoire du gestionnaire (son compte doit être actif)
        $lignes = $this->lire('SELECT g.id_laboratoire FROM Gestionnaire g JOIN Utilisateur u USING (id_utilisateur)
            WHERE g.id_utilisateur = ? AND u.actif = 1', [$actor]);
        $this->laboratoire = (int) ($lignes[0]['id_laboratoire'] ?? 0);
        if (!$this->laboratoire) {
            fault('Accès au laboratoire indisponible.', 'Laboratory access is unavailable.');
        }
    }

    /** Convertit « AAAA-MM-JJ » en date (heure de Paris), ou null si la date est invalide. */
    public static function date(string $value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) || $value < '1900-01-01' || $value > '9998-12-31') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Paris'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null; // par exemple le 31 février
        }
        return $date;
    }

    /** Nom du laboratoire. */
    public function label(): string
    {
        $lignes = $this->lire('SELECT nom FROM Laboratoire WHERE id_laboratoire = ?', [$this->laboratoire]);
        return $lignes[0]['nom'];
    }

    /** Chercheurs du laboratoire (pour le filtre du planning). */
    public function staff(): array
    {
        return $this->lire('SELECT u.id_utilisateur, u.prenom, u.nom FROM Chercheur c
            JOIN Utilisateur u USING (id_utilisateur) WHERE c.id_laboratoire = ? ORDER BY u.nom, u.prenom', [$this->laboratoire]);
    }

    /**
     * Créneaux du laboratoire entre deux dates, avec la salle, le chercheur et le matériel.
     * Filtres facultatifs (0 = pas de filtre) : salle, chercheur, équipement.
     * La colonne « ressource_indisponible » vaut 1 si la salle ou un équipement du créneau est en panne.
     */
    public function planning(DateTimeImmutable $first, DateTimeImmutable $after, int $room = 0, int $researcher = 0, int $equipment = 0): array
    {
        $sql = <<<'SQL'
            SELECT c.id_experimentation, c.numero, c.debut, c.fin, c.places, c.statut, s.nom AS nom_salle,
                s.id_salle, e.titre, CONCAT(u.prenom, ' ', u.nom) AS chercheur,
                GROUP_CONCAT(m.designation ORDER BY m.designation SEPARATOR ', ') AS materiel,
                (c.statut = 'SUSPENDU' OR (c.statut = 'OUVERT' AND c.fin > UTC_TIMESTAMP()
                    AND (COALESCE(s.etat <> 'DISPONIBLE', 0) OR COALESCE(MAX(m.etat <> 'DISPONIBLE'), 0)))) AS ressource_indisponible
            FROM Creneau c
            LEFT JOIN Salle s USING (id_salle)
            JOIN Experimentation e USING (id_experimentation)
            JOIN Chercheur ch ON ch.id_utilisateur = e.id_chercheur
            JOIN Utilisateur u ON u.id_utilisateur = e.id_chercheur
            LEFT JOIN AffectationEquipement a USING (id_experimentation, numero)
            LEFT JOIN Equipement m ON m.id_equipement = a.id_equipement AND m.id_laboratoire = ch.id_laboratoire
            WHERE ch.id_laboratoire = ? AND (c.id_salle IS NULL OR s.id_laboratoire = ch.id_laboratoire)
                AND c.debut < ? AND ? < c.fin
            SQL;
        // un créneau est dans la période s'il commence avant la fin ET finit après le début
        $parametres = [$this->laboratoire, $this->enUtc($after), $this->enUtc($first)];

        if ($room) {
            $sql .= ' AND s.id_salle = ?';
            $parametres[] = $room;
        }
        if ($researcher) {
            $sql .= ' AND e.id_chercheur = ?';
            $parametres[] = $researcher;
        }
        if ($equipment) {
            $sql .= ' AND EXISTS (SELECT 1 FROM AffectationEquipement item WHERE item.id_experimentation = c.id_experimentation
                AND item.numero = c.numero AND item.id_equipement = ?)';
            $parametres[] = $equipment;
        }

        $sql .= '
            GROUP BY c.id_experimentation, c.numero, c.debut, c.fin, c.places, c.statut, s.nom, s.id_salle, s.etat,
                e.titre, u.prenom, u.nom
            ORDER BY c.debut, s.nom, c.numero';
        return $this->lire($sql, $parametres);
    }

    /**
     * Études du laboratoire, avec recherche (titre, description ou chercheur), filtre d'état et tri.
     * $order vaut 'name', 'researcher', 'status' ou '' (date de début, les plus récentes d'abord).
     */
    public function studies(string $term, string $order, string $status = ''): array
    {
        // l'ordre de tri vient d'une liste fixe : on ne met jamais directement le texte de l'URL dans le SQL
        if ($order === 'name') {
            $tri = 'e.titre, e.id_experimentation';
        } elseif ($order === 'researcher') {
            $tri = 'u.nom, u.prenom, e.id_experimentation';
        } elseif ($order === 'status') {
            $tri = 'e.statut, e.date_debut DESC, e.id_experimentation';
        } else {
            $tri = 'e.date_debut DESC, e.id_experimentation DESC';
        }

        $conditions = '';
        $parametres = [$this->laboratoire];
        if (in_array($status, ['OUVERTE', 'BROUILLON', 'ARCHIVEE'], true)) {
            $conditions .= ' AND e.statut = ?';
            $parametres[] = $status;
        }
        if ($term !== '') {
            $conditions .= " AND (LOCATE(?, e.titre) > 0 OR LOCATE(?, e.description) > 0 OR LOCATE(?, CONCAT(u.prenom, ' ', u.nom)) > 0)";
            $parametres[] = $term;
            $parametres[] = $term;
            $parametres[] = $term;
        }

        return $this->lire("SELECT e.id_experimentation, e.titre, e.description, e.date_debut, e.date_fin, e.statut, e.modalite,
            CONCAT(u.prenom, ' ', u.nom) AS chercheur
            FROM Experimentation e JOIN Chercheur c ON c.id_utilisateur = e.id_chercheur
            JOIN Utilisateur u ON u.id_utilisateur = c.id_utilisateur
            WHERE c.id_laboratoire = ? $conditions ORDER BY $tri", $parametres);
    }

    /** Une étude du laboratoire (erreur 404 si elle n'appartient pas au laboratoire). */
    public function study(int $id): array
    {
        $lignes = $this->lire("SELECT e.*, CONCAT(u.prenom, ' ', u.nom) AS chercheur, l.libelle AS langue,
            (SELECT COUNT(*) FROM Creneau c WHERE c.id_experimentation = e.id_experimentation AND c.statut = 'OUVERT') AS nombre_creneaux
            FROM Experimentation e JOIN Chercheur c ON c.id_utilisateur = e.id_chercheur
            JOIN Utilisateur u ON u.id_utilisateur = c.id_utilisateur LEFT JOIN Langue l ON l.code_langue = e.langue_requise
            WHERE e.id_experimentation = ? AND c.id_laboratoire = ?", [$id, $this->laboratoire]);
        if (count($lignes) === 0) {
            http_response_code(404);
            fault('Cette expérimentation est introuvable dans ton laboratoire.', 'This experiment could not be found in your laboratory.');
        }
        return $lignes[0];
    }


    /* ==================================================================
     * Salles
     * ================================================================== */

    /**
     * Ajoute une salle ($id = 0) ou modifie une salle existante. Renvoie l'identifiant de la salle.
     * Si la salle tombe en panne alors que des séances y sont prévues, ces séances sont suspendues
     * et les personnes concernées sont prévenues.
     */
    public function saveRoom(int $id, string $name, int $capacity, string $state, string $location, string $description): int
    {
        $nom = $this->champTexte($name, 80, true);
        $localisation = $this->champTexte($location, 160);
        $descriptionSalle = $this->champTexte($description, 1000);
        $this->verifierEtat($state);
        if ($capacity < 1) {
            fault('Indique une capacité strictement positive.', 'Enter a capacity greater than zero.');
        }

        return $this->modifier(function () use ($id, $nom, $capacity, $state, $localisation, $descriptionSalle): int {
            // --- Nouvelle salle ---
            if (!$id) {
                $this->ecrire('INSERT INTO Salle (id_laboratoire, nom, capacite, etat, localisation, description)
                    VALUES (?,?,?,?,?,?)', [$this->laboratoire, $nom, $capacity, $state, $localisation, $descriptionSalle]);
                return (int) $this->db->lastInsertId();
            }

            // --- Salle existante ---
            $ancienneSalle = $this->ressource('Salle', $id);

            // plus grand nombre de places parmi les créneaux à venir dans cette salle
            $lignes = $this->lire("SELECT MAX(places) AS places FROM Creneau
                WHERE id_salle = ? AND statut IN ('OUVERT','SUSPENDU') AND fin > UTC_TIMESTAMP()", [$id]);
            $placesNecessaires = $lignes[0]['places'];
            if ($placesNecessaires !== null && $capacity < (int) $placesNecessaires) {
                fault('Cette modification rendrait un créneau actif incompatible. Déplace-le ou annule-le d’abord.',
                    'This change would invalidate an active slot. Move or cancel it first.');
            }

            // Cas normal : on passe par notre procédure stockée gl_modifier_salle (rendu BDD).
            if ($placesNecessaires === null || $state === 'DISPONIBLE') {
                BaseDeDonnees::callProcedure($this->db, 'gl_modifier_salle', [$this->idGestionnaire, $id, $capacity, $state],
                    ['nom' => $nom, 'localisation' => $localisation, 'description' => $descriptionSalle]);
                return $id;
            }

            // Panne alors que des séances sont prévues : la procédure le refuse, mais le CdC demande de pouvoir
            // signaler la panne avant de déplacer les séances. On met donc à jour la salle puis on suspend ses créneaux.
            BaseDeDonnees::transaction($this->db, function () use ($id, $nom, $capacity, $state, $localisation, $descriptionSalle, $ancienneSalle): void {
                $this->ecrire('UPDATE Salle SET nom = ?, capacite = ?, etat = ?, localisation = ?, description = ? WHERE id_salle = ?',
                    [$nom, $capacity, $state, $localisation, $descriptionSalle, $id]);
                if ($ancienneSalle['etat'] === 'DISPONIBLE') {
                    $creneauxTouches = $this->lire("SELECT e.id_chercheur, e.id_experimentation, e.titre, c.numero, c.debut
                        FROM Creneau c JOIN Experimentation e USING (id_experimentation)
                        WHERE c.id_salle = ? AND c.statut = 'OUVERT' AND c.fin > UTC_TIMESTAMP() AND e.statut <> 'ARCHIVEE'",
                        [$id]);
                    $this->suspendreLesCreneaux($creneauxTouches, 'Salle indisponible', $nom);
                }
            });
            return $id;
        }, false); // pas de transaction ici : la procédure stockée gère la sienne
    }

    /**
     * Retire une salle. Renvoie true si elle a été supprimée, false si elle a seulement été passée hors service
     * (on la garde quand elle a un historique de créneaux).
     */
    public function removeRoom(int $id): bool
    {
        return $this->modifier(function () use ($id): bool {
            $salle = $this->ressource('Salle', $id);

            $seancesAVenir = $this->lire("SELECT 1 FROM Creneau WHERE id_salle = ? AND statut IN ('OUVERT','SUSPENDU') AND fin > UTC_TIMESTAMP() LIMIT 1", [$id]);
            if (count($seancesAVenir) > 0) {
                fault('Des sessions sont prévues dans cette salle. Passe-la hors service pour avertir les chercheurs. Déplace ou annule ensuite ces sessions avant de retirer la salle.',
                    'Sessions are scheduled in this room. Set it out of service to notify researchers, then move or cancel the sessions before retiring it.');
            }

            $aUnHistorique = count($this->lire('SELECT 1 FROM Creneau WHERE id_salle = ? LIMIT 1', [$id])) > 0
                || count($this->lire('SELECT 1 FROM PropositionCreneau WHERE id_salle = ? LIMIT 1', [$id])) > 0;
            if ($aUnHistorique) {
                BaseDeDonnees::callProcedure($this->db, 'gl_modifier_salle', [$this->idGestionnaire, $id, $salle['capacite'], 'HORS_SERVICE']);
                return false;
            }

            $this->ecrire('DELETE FROM Salle WHERE id_salle = ?', [$id]);
            return true;
        }, false);
    }


    /* ==================================================================
     * Équipements
     * ================================================================== */

    /**
     * Ajoute des équipements ($id = 0) ou modifie un équipement existant.
     * Chaque unité physique est une ligne : ajouter 3 casques crée « CASQUE », « CASQUE-2 » et « CASQUE-3 ».
     */
    public function saveEquipment(int $id, string $reference, string $name, int $quantity, string $state, string $instructions): int
    {
        $referenceEquipement = $this->champTexte($reference, 40, true);
        $designation = $this->champTexte($name, 120, true);
        $consignes = $this->champTexte($instructions, 1000);
        $this->verifierEtat($state);
        if ($quantity < 1 || $quantity > 250 || ($id && $quantity !== 1)) {
            fault('Indique de 1 à 250 unités à ajouter. Tu peux modifier chaque unité séparément.',
                'Add 1 to 250 units. Each existing unit can be edited individually.');
        }

        return $this->modifier(function () use ($id, $referenceEquipement, $designation, $quantity, $state, $consignes): int {
            // --- Ajout d'une ou plusieurs unités ---
            if (!$id) {
                $ajouter = $this->db->prepare('INSERT INTO Equipement (id_laboratoire, reference, designation, quantite, etat, consignes)
                    VALUES (?,?,?,1,?,?)');
                // on garde 36 caractères de la référence pour pouvoir ajouter « -250 » sans dépasser 40
                preg_match('/^.{1,36}/us', $referenceEquipement, $debutReference);
                $idPremiereUnite = 0;
                for ($numero = 1; $numero <= $quantity; $numero++) {
                    if ($numero === 1) {
                        $referenceUnite = $referenceEquipement;
                    } else {
                        $referenceUnite = $debutReference[0] . '-' . $numero;
                    }
                    $ajouter->execute([$this->laboratoire, $referenceUnite, $designation, $state, $consignes]);
                    if ($idPremiereUnite === 0) {
                        $idPremiereUnite = (int) $this->db->lastInsertId();
                    }
                }
                return $idPremiereUnite;
            }

            // --- Modification d'une unité ---
            $ancienEquipement = $this->ressource('Equipement', $id);
            $creneauxAvecCetEquipement = $this->affectationsActives($id);
            $this->ecrire('UPDATE Equipement SET reference = ?, designation = ?, quantite = ?, etat = ?, consignes = ?
                WHERE id_equipement = ?', [$referenceEquipement, $designation, $quantity, $state, $consignes, $id]);
            // l'équipement vient de tomber en panne : on suspend les séances qui l'utilisent
            if ($state !== 'DISPONIBLE' && $ancienEquipement['etat'] !== $state) {
                $this->suspendreLesCreneaux($creneauxAvecCetEquipement, 'Équipement indisponible', $designation);
            }
            return $id;
        });
    }

    /** Retire un équipement. Renvoie true s'il est supprimé, false s'il est passé hors service (historique conservé). */
    public function removeEquipment(int $id): bool
    {
        return $this->modifier(function () use ($id): bool {
            $this->ressource('Equipement', $id); // vérifie qu'il appartient au laboratoire

            if (count($this->affectationsActives($id)) > 0) {
                fault('Cet équipement est affecté à des créneaux actifs. Mets-le hors service pour alerter les chercheurs ou retire ses affectations.',
                    'This equipment is allocated to active slots. Set it out of service to alert researchers, or remove the allocations.');
            }

            $aUnHistorique = count($this->lire('SELECT 1 FROM AffectationEquipement WHERE id_equipement = ? LIMIT 1', [$id])) > 0;
            if ($aUnHistorique) {
                $this->ecrire("UPDATE Equipement SET etat = 'HORS_SERVICE' WHERE id_equipement = ?", [$id]);
                return false;
            }

            $this->ecrire('DELETE FROM Equipement WHERE id_equipement = ?', [$id]);
            return true;
        });
    }


    /* ==================================================================
     * Taux d'utilisation et horaires d'ouverture
     * ================================================================== */

    /**
     * Taux d'utilisation des salles ($kind = 'room') ou des équipements ($kind = 'equipment') sur une période.
     *
     * Principe :
     *   heures ouvrables = horaires d'ouverture du laboratoire, en ne comptant que les moments où la ressource était DISPONIBLE
     *                      (l'historique des états est dans la table EtatRessource) ;
     *   heures occupées  = partie de ces heures ouvrables couverte par des créneaux ouverts ;
     *   taux             = heures occupées / heures ouvrables.
     */
    public function usage(DateTimeImmutable $first, DateTimeImmutable $after, string $kind, int $resource): array
    {
        // noms de table et de colonnes selon le type de ressource (valeurs fixes, jamais tirées de l'URL)
        if ($kind === 'room') {
            $table = 'Salle';
            $colonneId = 'id_salle';
            $colonneNom = 'r.nom';
            $jointureCreneaux = 'JOIN Creneau c ON c.id_salle = e.id_ressource';
        } else {
            $table = 'Equipement';
            $colonneId = 'id_equipement';
            $colonneNom = "CONCAT(r.designation, ' · ', r.reference)";
            $jointureCreneaux = 'JOIN AffectationEquipement a ON a.id_equipement = e.id_ressource JOIN Creneau c USING (id_experimentation, numero)';
        }

        $parametres = [$this->laboratoire];
        $filtreRessource = '';
        if ($resource) {
            $filtreRessource = " AND r.$colonneId = ?";
            $parametres[] = $resource;
        }

        // une ligne « début / fin d'ouverture » par jour ouvré de la période
        $plagesOuvertes = [];
        for ($jour = $first; $jour < $after; $jour = $jour->modify('+1 day')) {
            $plage = $this->plageDOuverture($jour);
            if ($plage !== null) {
                $plagesOuvertes[] = $this->enUtc($plage[0]);
                $plagesOuvertes[] = $this->enUtc($plage[1]);
            }
        }
        if (count($plagesOuvertes) > 0) {
            $nombreDeJours = count($plagesOuvertes) / 2;
            $requeteHeures = implode(' UNION ALL ', array_fill(0, $nombreDeJours, 'SELECT CAST(? AS DATETIME) AS debut, CAST(? AS DATETIME) AS fin'));
        } else {
            // laboratoire jamais ouvert sur la période : table vide
            $requeteHeures = 'SELECT CAST(NULL AS DATETIME) AS debut, CAST(NULL AS DATETIME) AS fin WHERE 1=0';
        }

        // Requête en plusieurs étapes (WITH) :
        //   resources  : les ressources du laboratoire
        //   heures     : les plages d'ouverture calculées ci-dessus
        //   historique : périodes pendant lesquelles chaque ressource avait un état donné
        //   disponible : plages d'ouverture pendant lesquelles la ressource était DISPONIBLE
        //   capacite   : total de secondes disponibles par ressource
        //   occupation : total de secondes occupées par des créneaux ouverts
        $ressources = $this->lire("WITH resources AS (
                SELECT r.$colonneId AS id, $colonneNom AS nom FROM $table r WHERE r.id_laboratoire = ? $filtreRessource
            ), heures AS ($requeteHeures), historique AS (
                SELECT h.id_ressource, h.depuis, h.etat,
                    LEAD(h.depuis) OVER (PARTITION BY h.id_ressource ORDER BY h.depuis, h.id_etat) AS jusqua
                FROM EtatRessource h JOIN resources r ON r.id = h.id_ressource WHERE h.type_ressource = ?
            ), disponible AS (
                SELECT h.id_ressource, GREATEST(o.debut, h.depuis) AS debut, LEAST(o.fin, COALESCE(h.jusqua, o.fin)) AS fin
                FROM historique h JOIN heures o ON h.depuis < o.fin AND (h.jusqua IS NULL OR o.debut < h.jusqua)
                WHERE h.etat = 'DISPONIBLE'
            ), capacite AS (
                SELECT id_ressource, SUM(TIMESTAMPDIFF(SECOND, debut, fin)) AS secondes FROM disponible GROUP BY id_ressource
            ), occupation AS (
                SELECT e.id_ressource, SUM(TIMESTAMPDIFF(SECOND, GREATEST(e.debut,c.debut), LEAST(e.fin,c.fin))) AS secondes
                FROM disponible e $jointureCreneaux WHERE c.statut = 'OUVERT' AND c.debut < e.fin AND e.debut < c.fin GROUP BY e.id_ressource
            )
            SELECT r.id, r.nom, COALESCE(o.secondes, 0) AS occupe, COALESCE(c.secondes, 0) AS capacite
            FROM resources r LEFT JOIN capacite c ON c.id_ressource = r.id LEFT JOIN occupation o ON o.id_ressource = r.id
            ORDER BY r.nom", array_merge($parametres, $plagesOuvertes, [$kind]));

        // conversion en heures et calcul des pourcentages
        foreach ($ressources as $i => $ligne) {
            $secondesOccupees = (int) $ligne['occupe'];
            $secondesOuvrables = (int) $ligne['capacite'];
            $ressources[$i]['heures'] = round($secondesOccupees / 3600, 2);
            $ressources[$i]['ouvrables'] = round($secondesOuvrables / 3600, 2);
            if ($secondesOuvrables > 0) {
                $taux = round(100 * $secondesOccupees / $secondesOuvrables, 1);
                $ressources[$i]['taux'] = $taux;
                $ressources[$i]['inactivite'] = max(0, round(100 - $taux, 1));
            } else {
                $ressources[$i]['taux'] = null;
                $ressources[$i]['inactivite'] = null;
            }
        }
        return $ressources;
    }

    /** Horaires d'ouverture du laboratoire, rangés par jour de la semaine (1 = lundi ... 7 = dimanche). */
    public function openingHours(): array
    {
        if ($this->horaires === null) {
            $lignes = $this->lire('SELECT jour, ouverture, fermeture FROM HoraireLaboratoire
                WHERE id_laboratoire = ? ORDER BY jour', [$this->laboratoire]);
            $this->horaires = [];
            foreach ($lignes as $ligne) {
                $this->horaires[$ligne['jour']] = $ligne;
            }
        }
        return $this->horaires;
    }

    /**
     * Enregistre les horaires d'ouverture. $input[jour] = ['start' => '08:00', 'end' => '18:00'].
     * Un jour avec les deux champs vides est un jour fermé.
     */
    public function saveOpeningHours(array $input): void
    {
        $horairesValides = [];
        for ($jour = 1; $jour <= 7; $jour++) {
            $ouverture = $input[$jour]['start'] ?? '';
            $fermeture = $input[$jour]['end'] ?? '';
            if ($ouverture === '' && $fermeture === '') {
                continue; // jour fermé
            }
            if (!self::heureValide($ouverture) || !self::heureValide($fermeture) || $ouverture >= $fermeture) {
                fault('L’ouverture doit précéder la fermeture. Laisse les deux champs vides pour un jour fermé.',
                    'Opening must be before closing. Leave both fields blank on closed days.');
            }
            $horairesValides[] = [$this->laboratoire, $jour, $ouverture, $fermeture];
        }

        // on remplace tous les horaires du laboratoire
        $this->modifier(function () use ($horairesValides): void {
            $this->ecrire('DELETE FROM HoraireLaboratoire WHERE id_laboratoire = ?', [$this->laboratoire]);
            $ajouter = $this->db->prepare('INSERT INTO HoraireLaboratoire (id_laboratoire, jour, ouverture, fermeture) VALUES (?,?,?,?)');
            foreach ($horairesValides as $ligne) {
                $ajouter->execute($ligne);
            }
        });
        $this->horaires = null; // les horaires en mémoire ne sont plus à jour
    }

    /**
     * Plages libres de chaque salle (ou équipement) DISPONIBLE pour un jour donné, pendant les heures d'ouverture.
     * Exemple de résultat pour une salle : plages = ['08:00 - 10:00', '11:00 - 18:00'].
     */
    public function vacancies(DateTimeImmutable $day, string $kind, int $resource): array
    {
        $plage = $this->plageDOuverture($day);
        if ($plage === null) {
            return []; // laboratoire fermé ce jour-là
        }
        [$ouverture, $fermeture] = $plage;

        if ($kind === 'room') {
            $table = 'Salle';
            $colonneId = 'id_salle';
            $colonneNom = 'r.nom';
            $jointureCreneaux = 'JOIN Creneau c ON c.id_salle = r.id_salle';
        } else {
            $table = 'Equipement';
            $colonneId = 'id_equipement';
            $colonneNom = "CONCAT(r.designation,' · ',r.reference)";
            $jointureCreneaux = 'JOIN AffectationEquipement a USING (id_equipement) JOIN Creneau c USING (id_experimentation, numero)';
        }

        $where = 'WHERE r.id_laboratoire = ? AND r.etat = \'DISPONIBLE\'';
        $parametres = [$this->laboratoire];
        if ($resource) {
            $where .= " AND r.$colonneId = ?";
            $parametres[] = $resource;
        }

        $ressources = $this->lire("SELECT r.$colonneId AS id, $colonneNom AS nom FROM $table r $where ORDER BY nom", $parametres);
        $creneaux = $this->lire("SELECT r.$colonneId AS id, c.debut, c.fin FROM $table r $jointureCreneaux $where
            AND c.statut = 'OUVERT' AND c.debut < ? AND ? < c.fin ORDER BY c.debut",
            array_merge($parametres, [$this->enUtc($fermeture), $this->enUtc($ouverture)]));

        // créneaux rangés par ressource
        $creneauxParRessource = [];
        foreach ($creneaux as $creneau) {
            $creneauxParRessource[$creneau['id']][] = $creneau;
        }

        // On parcourt la journée : chaque « trou » entre deux créneaux est une plage libre.
        foreach ($ressources as $i => $ressource) {
            $plagesLibres = [];
            $curseur = $ouverture;
            foreach ($creneauxParRessource[$ressource['id']] ?? [] as $creneau) {
                $debutCreneau = parisDate($creneau['debut']);
                if ($curseur < $debutCreneau) {
                    $plagesLibres[] = $curseur->format('H:i') . ' - ' . $debutCreneau->format('H:i');
                }
                $curseur = max($curseur, parisDate($creneau['fin']));
            }
            if ($curseur < $fermeture) {
                $plagesLibres[] = $curseur->format('H:i') . ' - ' . $fermeture->format('H:i');
            }
            $ressources[$i]['plages'] = $plagesLibres;
        }
        return $ressources;
    }


    /* ==================================================================
     * Méthodes privées (utilisées seulement dans cette classe)
     * ================================================================== */

    /** Heures d'ouverture d'un jour [ouverture, fermeture], ou null si le laboratoire est fermé ce jour-là. */
    private function plageDOuverture(DateTimeImmutable $jour): ?array
    {
        $numeroDuJour = (int) $jour->format('N'); // 1 = lundi ... 7 = dimanche
        $horaires = $this->openingHours();
        if (!isset($horaires[$numeroDuJour])) {
            return null;
        }
        $ouverture = $horaires[$numeroDuJour]['ouverture']; // format HH:MM:SS
        $fermeture = $horaires[$numeroDuJour]['fermeture'];
        return [
            $jour->setTime((int) substr($ouverture, 0, 2), (int) substr($ouverture, 3, 2)),
            $jour->setTime((int) substr($fermeture, 0, 2), (int) substr($fermeture, 3, 2)),
        ];
    }

    /** Heure au format HH:MM (00:00 à 23:59). */
    private static function heureValide(mixed $valeur): bool
    {
        return is_string($valeur) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $valeur) === 1;
    }

    /** Date au format attendu par la base (UTC). */
    private function enUtc(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function verifierEtat(string $etat): void
    {
        if (!in_array($etat, ['DISPONIBLE', 'MAINTENANCE', 'HORS_SERVICE'], true)) {
            fault('Choisis un état opérationnel valide.', 'Choose a valid operational status.');
        }
    }

    /** Salle ou équipement du laboratoire (erreur 404 s'il appartient à un autre laboratoire). */
    private function ressource(string $table, int $id): array
    {
        if ($table === 'Salle') {
            $lignes = $this->lire('SELECT * FROM Salle WHERE id_salle = ? AND id_laboratoire = ?', [$id, $this->laboratoire]);
        } else {
            $lignes = $this->lire('SELECT * FROM Equipement WHERE id_equipement = ? AND id_laboratoire = ?', [$id, $this->laboratoire]);
        }
        if (count($lignes) === 0) {
            http_response_code(404);
            fault('Cette ressource est introuvable dans ton laboratoire.', 'This resource could not be found in your laboratory.');
        }
        return $lignes[0];
    }

    /** Créneaux à venir (ouverts ou suspendus) qui utilisent un équipement. */
    private function affectationsActives(int $idEquipement): array
    {
        return $this->lire("SELECT c.debut, c.fin, c.numero, c.statut, e.id_chercheur, e.id_experimentation, e.titre
            FROM AffectationEquipement a JOIN Creneau c USING (id_experimentation, numero)
            JOIN Experimentation e USING (id_experimentation)
            WHERE a.id_equipement = ? AND c.statut IN ('OUVERT','SUSPENDU') AND c.fin > UTC_TIMESTAMP() AND e.statut <> 'ARCHIVEE'",
            [$idEquipement]);
    }

    /** Texte saisi : enlève les espaces autour, vérifie la longueur, et renvoie null pour un champ vide. */
    private function champTexte(string $valeur, int $longueurMax, bool $obligatoire = false): ?string
    {
        $valeur = trim($valeur);
        $longueurOk = preg_match('/^.{0,' . $longueurMax . '}$/usD', $valeur) === 1;
        if (!$longueurOk || ($obligatoire && $valeur === '')) {
            fault('Vérifie les champs obligatoires et la longueur du texte.',
                'Check the required fields and the text length.');
        }
        if ($valeur === '') {
            return null;
        }
        return $valeur;
    }

    /**
     * Suspend les créneaux à venir touchés par une panne, puis prévient :
     *   - les participants inscrits sur chaque créneau ;
     *   - une seule fois chaque chercheur concerné.
     */
    private function suspendreLesCreneaux(array $creneaux, string $titre, string $nomRessource): void
    {
        $maintenant = gmdate('Y-m-d H:i:s');
        foreach ($creneaux as $creneau) {
            $dejaCommence = $creneau['debut'] <= $maintenant;
            $dejaSuspendu = ($creneau['statut'] ?? 'OUVERT') === 'SUSPENDU';
            if ($dejaCommence || $dejaSuspendu) {
                continue;
            }
            $idEtude = (int) $creneau['id_experimentation'];
            $numero = (int) $creneau['numero'];

            $this->ecrire("UPDATE Creneau SET statut = 'SUSPENDU' WHERE id_experimentation = ? AND numero = ? AND statut = 'OUVERT'",
                [$idEtude, $numero]);
            // on libère aussi les sélections temporaires de participants qui contenaient ce créneau
            $this->ecrire('DELETE h FROM ReservationTemporaire h
                JOIN ReservationTemporaire item ON item.id_experimentation = h.id_experimentation AND item.id_participant = h.id_participant AND item.token = h.token
                WHERE item.id_experimentation = ? AND item.numero = ?', [$idEtude, $numero]);
            Notifications::toSlot($this->db, $idEtude, $numero, Notifications::URGENT_PLANNING, 'Créneau suspendu',
                $creneau['titre'] . ' · ' . $nomRessource, $this->idGestionnaire);
        }

        // une notification par étude (et donc par chercheur), même si plusieurs créneaux sont touchés
        $etudesPrevenues = [];
        foreach ($creneaux as $creneau) {
            $idEtude = (int) $creneau['id_experimentation'];
            $etudesPrevenues[$idEtude] = $creneau; // la dernière ligne de chaque étude, comme avant
        }
        foreach ($etudesPrevenues as $idEtude => $creneau) {
            Notifications::send($this->db, (int) $creneau['id_chercheur'], Notifications::URGENT_PLANNING,
                $titre, $nomRessource . ' · ' . $creneau['titre'], $idEtude, $this->idGestionnaire);
        }
    }

    /**
     * Exécute une modification du laboratoire :
     *   - sous un verrou (deux gestionnaires ne modifient pas le même laboratoire en même temps) ;
     *   - dans une transaction si $avecTransaction vaut true ;
     *   - avec un message clair si un nom de salle ou une référence existe déjà (erreur MySQL 1062).
     */
    private function modifier(callable $operation, bool $avecTransaction = true): mixed
    {
        $resultat = null;
        $verrou = 'laboratoire:' . $this->laboratoire;
        BaseDeDonnees::withLocks($this->db, [$verrou], function () use ($operation, $avecTransaction, &$resultat): void {
            try {
                if ($avecTransaction) {
                    $resultat = BaseDeDonnees::transaction($this->db, $operation);
                } else {
                    $resultat = $operation();
                }
            } catch (PDOException $erreur) {
                if ((int) ($erreur->errorInfo[1] ?? 0) === 1062) {
                    fault('Ce nom de salle ou cette référence existe déjà.',
                        'This room name or equipment reference already exists.');
                }
                throw $erreur;
            }
        });
        return $resultat;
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
