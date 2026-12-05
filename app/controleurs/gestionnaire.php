<?php
/*
 * Contrôleur de l'espace gestionnaire de laboratoire (?page=manager).
 *
 * Onglets (?tab=) :
 *   planning  : planning des salles et équipements (vue jour, semaine ou mois)
 *   requests  : demandes de créneaux envoyées par les chercheurs
 *   rooms     : salles du laboratoire          equipment : équipements
 *   studies   : études du laboratoire (lecture, ajout de documents)
 *   usage     : taux d'utilisation des ressources
 *   slot      : détail d'un créneau           new-slot  : proposer un créneau à un chercheur
 *
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

// Seul un compte gestionnaire peut ouvrir cet espace.
if (!$account['manager']) {
    http_response_code(403);
    fault('Ce compte n’a pas accès à l’espace gestionnaire.', 'This account cannot access the lab manager area.');
}

$manager = new Gestionnaire($db, $actor);
$schedule = new Creneaux($db, $actor, 'manager');


/* ------------------------------------------------------------------
 * Paramètres de l'URL
 * ------------------------------------------------------------------ */

$ongletsPossibles = ['planning', 'rooms', 'equipment', 'requests', 'studies', 'usage', 'slot', 'new-slot'];
$tab = query('tab');
if (!in_array($tab, $ongletsPossibles, true)) {
    $tab = 'planning';
}

$id = positiveId(query('id'));                       // étude, salle ou équipement choisi
$number = positiveId(query('number'));               // numéro du créneau
$room = positiveId(query('room'));                   // filtre du planning : salle
$equipmentFilter = positiveId(query('equipment'));   // filtre du planning : équipement
$researcher = positiveId(query('researcher'));       // filtre du planning : chercheur

$period = query('period');                           // vue du planning
if (!in_array($period, ['day', 'week', 'month'], true)) {
    $period = 'week';
}

$today = parisDate('now')->setTime(0, 0);
$day = Gestionnaire::date(query('day'));             // jour affiché dans le planning
if ($day === null) {
    $day = $today;
}

// filtres du planning (array_filter enlève ceux qui sont vides ou à 0)
$filters = array_filter([
    'day' => $day->format('Y-m-d'),
    'period' => $period,
    'room' => $room,
    'equipment' => $equipmentFilter,
    'researcher' => $researcher,
]);

// page où revenir après un formulaire (par défaut : la page actuelle)
$parametresDeRetour = ['tab' => $tab];
if ($id) {
    $parametresDeRetour['id'] = $id;
}
if ($number) {
    $parametresDeRetour['number'] = $number;
}
$destination = url('manager', $parametresDeRetour + $filters);

// données utilisées par plusieurs onglets
$rooms = $schedule->rooms();
$equipment = $schedule->equipment();
$staff = $manager->staff();         // chercheurs du laboratoire (filtre du planning)
$labName = $manager->label();       // nom du laboratoire


/* ------------------------------------------------------------------
 * 1. Formulaires envoyés (POST)
 * ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $idRessource = positiveId(post('resource')); // salle ou équipement concerné
    $message = tr('La modification a été enregistrée.', 'The change has been saved.');

    switch ($action) {

        // ----- Horaires d'ouverture du laboratoire (onglet Utilisation) -----
        case 'opening-hours':
            $horaires = $_POST['hours'] ?? null;
            if (!is_array($horaires)) {
                fault('Renseigne les horaires du laboratoire.', 'Enter the laboratory opening hours.');
            }
            $manager->saveOpeningHours($horaires);
            $destination = url('manager', ['tab' => 'usage', 'start' => query('start'), 'end' => query('end'), 'resource' => query('resource')]);
            break;

        // ----- Salles et équipements -----
        case 'save-room':
            // $idRessource = 0 pour une nouvelle salle
            $manager->saveRoom($idRessource, post('name'), positiveId(post('capacity')), post('state'), post('location'), post('description'));
            $destination = url('manager', ['tab' => 'rooms']);
            break;

        case 'save-equipment':
            $manager->saveEquipment($idRessource, post('reference'), post('name'), positiveId(post('quantity')), post('state'), post('instructions'));
            $destination = url('manager', ['tab' => 'equipment']);
            break;

        case 'delete-room':
        case 'delete-equipment':
            if (!$idRessource || post('confirm') !== '1') {
                fault('Confirme le retrait de la ressource.', 'Confirm that you want to retire the resource.');
            }
            // si la ressource a un historique, elle n'est pas supprimée mais passée « hors service »
            if ($action === 'delete-room') {
                $supprimee = $manager->removeRoom($idRessource);
                $destination = url('manager', ['tab' => 'rooms']);
            } else {
                $supprimee = $manager->removeEquipment($idRessource);
                $destination = url('manager', ['tab' => 'equipment']);
            }
            if ($supprimee) {
                $message = tr('La ressource a été retirée.', 'The resource has been removed.');
            } else {
                $message = tr('La ressource est hors service et son historique reste consultable.', 'The resource is out of service and its history remains available.');
            }
            break;

        // ----- Demandes de créneaux des chercheurs -----
        case 'decide-slot':
            $decision = post('decision');
            $decisionValide = $decision === 'accept' || $decision === 'refuse';
            // pour accepter, le gestionnaire doit cocher qu'il a vérifié l'accord du chercheur
            if (!$decisionValide || ($decision === 'accept' && post('confirm') !== '1')) {
                fault('Vérifie l’accord du chercheur et confirme la décision.', 'Review the researcher’s agreement and confirm the decision.');
            }
            $schedule->decide(positiveId(post('proposal')), $decision === 'accept', post('note'));
            $destination = url('manager', ['tab' => 'requests']);
            break;

        // ----- Proposer ou modifier un créneau -----
        case 'propose-slot':
        case 'edit-slot':
            $equipementsChoisis = $_POST['equipment'] ?? [];
            if (!is_array($equipementsChoisis)) {
                fault('Sélection de matériel invalide.', 'The equipment selection is invalid.');
            }
            $idSalle = positiveId(post('room_id'));
            if (!$idSalle) {
                fault('Sélectionne une salle du laboratoire.', 'Choose a room in the laboratory.');
            }
            $debut = Creneaux::fromLocal(post('start'));
            $fin = Creneaux::fromLocal(post('end'));
            $places = positiveId(post('capacity'));

            if ($action === 'propose-slot') {
                // le créneau sera créé quand le chercheur aura donné son accord
                $schedule->propose(positiveId(post('study')), $idSalle, $debut, $fin, $places, $equipementsChoisis, post('note'));
                $message = tr('La demande d’accord a été envoyée au chercheur.', 'The researcher has been asked to approve the request.');
                $destination = url('manager', ['tab' => 'requests'] + $filters);
            } else {
                $schedule->edit($id, $number, $idSalle, $debut, $fin, $places, $equipementsChoisis);
                $destination = url('manager', ['tab' => 'planning', 'day' => substr(post('start'), 0, 10), 'period' => $period]);
            }
            break;

        case 'cancel-slot':
            if (post('confirm') !== '1') {
                fault('Confirme l’annulation du créneau.', 'Confirm that you want to cancel the slot.');
            }
            $schedule->cancel($id, $number, post('note'));
            $message = tr('Le créneau a été annulé et les participants concernés ont été prévenus.', 'The slot was cancelled and affected participants were notified.');
            $destination = url('manager', ['tab' => 'planning'] + $filters);
            break;

        // ----- Documents d'une étude du laboratoire -----
        case 'attach-document':
        case 'retire-document':
            ajouterOuRetirerDocument($db, $config, $manager, $id, $action);
            if ($action === 'retire-document') {
                $message = tr('Le document a été retiré de la liste active.', 'The document has been removed from the active list.');
            } else {
                $message = tr('La ressource documentaire a été associée à l’étude.', 'The document has been added to the experiment.');
            }
            $destination = url('manager', ['tab' => 'studies', 'id' => $id]);
            break;

        default:
            http_response_code(400);
            fault('Action indisponible.', 'Action unavailable.');
    }

    // chaque action du gestionnaire est tracée dans le journal
    $access->audit('gestionnaire.' . $action, $actor);
    flash($message);
    redirect($destination);
}


/* ------------------------------------------------------------------
 * 2. Données affichées par les onglets (GET)
 * ------------------------------------------------------------------ */

$view = 'gestionnaire/espace';
$tabs = [
    'planning' => tr('Planning', 'Schedule'),
    'requests' => tr('Demandes de créneaux', 'Slot requests'),
    'rooms' => tr('Salles', 'Rooms'),
    'equipment' => tr('Équipements', 'Equipment'),
    'studies' => tr('Études du laboratoire', 'Laboratory experiments'),
    'usage' => tr('Utilisation', 'Usage report'),
];

if ($tab === 'planning') {
    $title = tr('Planning des salles et équipements', 'Rooms and equipment schedule');
} elseif ($tab === 'slot') {
    $title = tr('Détail du créneau', 'Slot details');
} elseif ($tab === 'new-slot') {
    $title = tr('Réserver une ressource', 'Book a resource');
} else {
    $title = $tabs[$tab];
}

switch ($tab) {

    // ----- Salles ou équipements : liste, et fiche de la ressource choisie -----
    case 'rooms':
    case 'equipment':
        $inventoryIsRooms = $tab === 'rooms';
        if ($inventoryIsRooms) {
            $items = $rooms;
            $itemKey = 'id_salle';
        } else {
            $items = $equipment;
            $itemKey = 'id_equipement';
        }
        // ressource en cours de modification (?id=...)
        $editing = null;
        if ($id) {
            foreach ($items as $ressource) {
                if ((int) $ressource[$itemKey] === $id) {
                    $editing = $ressource;
                }
            }
            if ($editing === null) {
                http_response_code(404);
                fault('Ressource introuvable dans ce laboratoire.', 'Resource not found in this laboratory.');
            }
        }
        break;

    // ----- Planning -----
    case 'planning':
        // premier jour affiché et durée de la période
        if ($period === 'month') {
            $first = $day->modify('first day of this month');
            $duree = 'month';
        } elseif ($period === 'week') {
            $first = $day->modify('monday this week');
            $duree = 'week';
        } else {
            $first = $day;
            $duree = 'day';
        }
        $after = $first->modify('+1 ' . $duree);     // lendemain de la fin de période
        $previous = $first->modify('-1 ' . $duree);  // début de la période précédente (bouton ‹)
        $last = $after->modify('-1 day');            // dernier jour affiché

        $calendar = $manager->planning($first, $after, $room, $researcher, $equipmentFilter);

        // en vue « jour », on affiche aussi les plages libres des salles et du matériel
        $availableRooms = [];
        $availableUnits = [];
        if ($period === 'day') {
            $availableRooms = $manager->vacancies($day, 'room', $room);
            $availableUnits = $manager->vacancies($day, 'equipment', $equipmentFilter);
        }

        // on range les créneaux par jour (un créneau sur deux jours apparaît les deux jours)
        $days = [];
        for ($date = $first; $date < $after; $date = $date->modify('+1 day')) {
            $days[$date->format('Y-m-d')] = [];
        }
        foreach ($calendar as $creneau) {
            $premierJour = max($first, parisDate($creneau['debut'])->setTime(0, 0));
            $finCreneau = min($after, parisDate($creneau['fin']));
            for ($date = $premierJour; $date < $finCreneau; $date = $date->modify('+1 day')) {
                $days[$date->format('Y-m-d')][] = $creneau;
            }
        }
        break;

    // ----- Détail d'un créneau en salle -----
    case 'slot':
        $slot = null;
        if ($id && $number) {
            $slot = $schedule->slot($id, $number);
        }
        if ($slot === null || $slot['id_salle'] === null) {
            http_response_code(404);
            fault('Ce créneau est introuvable dans le planning des salles.', 'This slot could not be found in the room schedule.');
        }
        $study = $manager->study($id);
        break;

    // ----- Proposer un créneau : seulement pour les études en présentiel non archivées -----
    case 'new-slot':
        $studyList = [];
        foreach ($manager->studies('', 'name') as $etude) {
            if ($etude['modalite'] === 'PRESENTIEL' && $etude['statut'] !== 'ARCHIVEE') {
                $studyList[] = $etude;
            }
        }
        $slot = null;
        break;

    // ----- Demandes de créneaux -----
    case 'requests':
        $requests = $schedule->requests();
        break;

    // ----- Études du laboratoire : liste, ou fiche d'une étude -----
    case 'studies':
        $order = query('sort');
        $term = trim(query('q'));
        $status = query('status');
        if ($id) {
            $study = $manager->study($id);
            $documents = Documents::list($db, $id);

            // créneaux de l'étude entre sa date de début et sa date de fin
            $first = Gestionnaire::date($study['date_debut']) ?? $today;
            $finEtude = Gestionnaire::date($study['date_fin']) ?? $today;
            $after = $finEtude->modify('+1 day');
            $studySlots = [];
            foreach ($manager->planning($first, $after, 0, (int) $study['id_chercheur']) as $creneau) {
                if ((int) $creneau['id_experimentation'] === $id) {
                    $studySlots[] = $creneau;
                }
            }
        } else {
            $study = null;
            $studyList = $manager->studies(substr($term, 0, 400), $order, $status);
        }
        break;

    // ----- Taux d'utilisation des ressources -----
    case 'usage':
        // ressource choisie : « room:3 » ou « equipment:5 » (vide = toutes les salles)
        $morceaux = explode(':', query('resource'), 2);
        $scope = 'room';
        if ($morceaux[0] === 'equipment') {
            $scope = 'equipment';
        }
        $resource = positiveId($morceaux[1] ?? '');

        // période : le mois en cours par défaut
        $first = Gestionnaire::date(query('start')) ?? $today->modify('first day of this month');
        $last = Gestionnaire::date(query('end')) ?? $today->modify('last day of this month');
        if ($last < $first || $first->diff($last)->days > 366) {
            http_response_code(400);
            fault('Choisis une période d’au plus 367 jours, avec une fin postérieure ou égale au début.',
                'Choose a period of up to 367 days, with an end on or after the start.');
        }

        $usage = $manager->usage($first, $last->modify('+1 day'), $scope, $resource);

        if (query('export') === 'csv') {
            exporterUtilisationEnCsv($usage, $tabs['usage'], $first, $last);
        }
        break;
}


/* ------------------------------------------------------------------
 * Fonctions utilisées ci-dessus
 * ------------------------------------------------------------------ */

/**
 * Ajoute un document à une étude du laboratoire, ou en retire un.
 * Le verrou et la transaction évitent qu'un chercheur modifie l'étude au même moment.
 */
function ajouterOuRetirerDocument(PDO $db, array $config, Gestionnaire $manager, int $idEtude, string $action): void
{
    $modifierLesDocuments = function () use ($db, $config, $manager, $idEtude, $action): void {
        $etude = $manager->study($idEtude); // vérifie aussi que l'étude est bien dans le laboratoire
        if ($etude['statut'] === 'ARCHIVEE') {
            fault('Une expérimentation archivée reste en lecture seule.', 'An archived experiment is read-only.');
        }

        if ($action === 'retire-document') {
            Documents::retire($db, $idEtude, positiveId(post('file_id')));
            return;
        }

        $type = post('type');

        $fichier = null;
        $fichierEnvoye = $_FILES['attachment'] ?? null;
        if (is_array($fichierEnvoye) && ($fichierEnvoye['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $fichier = $fichierEnvoye;
        }

        $ouverture = null;
        if (post('opens') !== '') {
            $ouverture = Creneaux::fromLocal(post('opens'));
        }
        $fermeture = null;
        if (post('closes') !== '') {
            $fermeture = Creneaux::fromLocal(post('closes'));
        }

        $lienExterne = post('external_url') ?: null;
        $versionNotice = null;
        if ($type === 'CONSENTEMENT') {
            $versionNotice = $etude['version_consentement'];
        }

        Documents::attach($db, $config, $idEtude, $type, post('title'), $fichier, $lienExterne, $versionNotice,
            positiveId(post('questionnaire_slot')) ?: null, $ouverture, $fermeture, post('questions'),
            positiveId(post('replace_document')) ?: null);
    };

    BaseDeDonnees::withLocks($db, ["etude:$idEtude"], function () use ($db, $modifierLesDocuments): void {
        BaseDeDonnees::transaction($db, $modifierLesDocuments);
    });
}

/**
 * Envoie le rapport d'utilisation au navigateur en fichier CSV, puis arrête le script.
 */
function exporterUtilisationEnCsv(array $usage, string $titre, DateTimeImmutable $debut, DateTimeImmutable $fin): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="xplab-utilisation.csv"');

    $sortie = fopen('php://output', 'wb');
    fwrite($sortie, "\xEF\xBB\xBF"); // BOM : Excel lit alors correctement les accents
    fputcsv($sortie, [$titre, $debut->format('Y-m-d'), $fin->format('Y-m-d')], ';', '"', '');
    fputcsv($sortie, [
        tr('Ressource', 'Resource'), tr('Heures occupées', 'Booked hours'), tr('Heures ouvrables', 'Opening hours'),
        tr('Taux d’utilisation (%)', 'Usage rate (%)'), tr('Taux d’inactivité (%)', 'Inactivity rate (%)'),
    ], ';', '"', '');

    foreach ($usage as $ligne) {
        // protection « injection CSV » : un nom qui commence par = + @ ou - serait lu comme une formule
        $nom = $ligne['nom'];
        if (preg_match('/^\s*[=+@-]/u', $nom)) {
            $nom = "'" . $nom;
        }
        fputcsv($sortie, [$nom, $ligne['heures'], $ligne['ouvrables'], $ligne['taux'], $ligne['inactivite']], ';', '"', '');
    }
    fclose($sortie);
    exit;
}
