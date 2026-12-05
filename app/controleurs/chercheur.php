<?php
/*
 * Contrôleur de l'espace enseignant-chercheur (?page=researcher).
 *
 * Sans étude choisie, les onglets (?tab=) sont :
 *   list (mes études), new (nouvelle étude), directory (participants), resources (salles et matériel), reports (analyses)
 * Avec une étude choisie (?id=...), les onglets sont :
 *   settings (paramètres et documents), planning (créneaux), applications (candidatures),
 *   attendance (suivi et rétributions), stats (statistiques), messages
 *
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../modeles/Chercheur.php';
require_once __DIR__ . '/../modeles/Creneaux.php';

// Seul un compte enseignant-chercheur peut ouvrir cet espace.
if (!$account['researcher']) {
    http_response_code(403);
    fault('Ce compte n’a pas accès à l’espace enseignant-chercheur.', 'This account cannot access the researcher area.');
}

$researcher = new Chercheur($db, $actor, $config);
$slotsService = new Creneaux($db, $actor, 'researcher');

// L'étude demandée doit appartenir à ce chercheur (sinon : introuvable).
$study = null;
if ($studyId) {
    $study = $researcher->study($studyId);
    if ($study === null) {
        http_response_code(404);
        fault('Cette expérimentation est introuvable dans ton espace.', 'This experiment could not be found in your area.');
    }
}

// Onglet demandé, et onglets autorisés selon qu'une étude est choisie ou non.
if ($study) {
    $availableTabs = ['settings', 'planning', 'applications', 'attendance', 'stats', 'messages'];
    $ongletParDefaut = 'applications';
} else {
    $availableTabs = ['list', 'new', 'directory', 'resources', 'reports'];
    $ongletParDefaut = 'list';
}
$tab = query('tab');
if ($tab === '') {
    $tab = $ongletParDefaut;
}
if (!in_array($tab, $availableTabs, true)) {
    http_response_code(404);
    fault('Cette page est introuvable dans ton espace.', 'This page could not be found in your area.');
}

// $target('planning') donne l'adresse d'un onglet (utilisée aussi par les vues pour les liens).
$target = function (string $onglet) use ($studyId): string {
    if ($studyId) {
        return url('researcher', ['id' => $studyId, 'tab' => $onglet]);
    }
    return url('researcher', ['tab' => $onglet]);
};

$number = positiveId(query('number')); // numéro du créneau choisi (0 si aucun)
$view = 'chercheur/espace';
$title = $study['titre'] ?? tr('Mes expérimentations', 'My experiments');

// page où revenir après un formulaire
$safeReturn = $target($tab);
if ($number && in_array($tab, ['planning', 'attendance', 'stats'], true)) {
    $safeReturn .= '&number=' . $number;
}


/* ------------------------------------------------------------------
 * 1. Formulaires envoyés (POST)
 * ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    // --- Créer une nouvelle étude (seule action possible sans étude choisie) ---
    if ($tab === 'new' && $action === 'create') {
        $idNouvelleEtude = $researcher->create([
            'title' => post('title'),
            'description' => post('description'),
            'template' => post('template'),
        ]);
        flash(tr('Brouillon créé. Complète ses paramètres pour poursuivre.', 'Draft created. Complete its settings to continue.'));
        redirect(url('researcher', ['id' => $idNouvelleEtude, 'tab' => 'settings']));
    }

    if (!$study) {
        http_response_code(400);
        fault('Cette action exige une expérimentation.', 'This action requires an experiment.');
    }

    // Onglet sur lequel revenir après chaque action.
    $ongletDeLAction = [
        'settings' => 'settings', 'publish' => 'settings', 'archive' => 'settings', 'remove' => 'settings',
        'attach' => 'settings', 'retire-document' => 'settings',
        'createSlot' => 'planning', 'proposeSlot' => 'planning', 'editSlot' => 'planning',
        'cancelSlot' => 'planning', 'withdraw' => 'planning', 'agree' => 'planning',
        'decide' => 'applications', 'decideSlot' => 'applications',
        'attendance' => 'attendance', 'incident' => 'attendance', 'reward' => 'attendance',
        'stock-coupons' => 'attendance', 'issue-rewards' => 'attendance',
        'message' => 'messages',
    ];
    if (!isset($ongletDeLAction[$action])) {
        http_response_code(400);
        fault('Action indisponible.', 'Action unavailable.');
    }
    $ongletDeRetour = $ongletDeLAction[$action];
    $safeReturn = $target($ongletDeRetour);

    $candidate = positiveId(post('participant')); // participant concerné par l'action
    $slotNumber = positiveId(post('number'));     // créneau concerné par l'action
    if ($slotNumber && $ongletDeRetour === 'attendance') {
        $safeReturn .= '&number=' . $slotNumber;
    }

    // message de confirmation affiché après l'action
    $messageOk = tr('Modification enregistrée.', 'Change saved.');

    switch ($action) {

        // ----- Paramètres de l'étude -----
        case 'settings':
            $champs = ['titre', 'description', 'date_debut', 'date_fin', 'duree_minutes', 'min_sessions', 'max_sessions',
                'thematique', 'lieu', 'modalite', 'age_min', 'age_max', 'genre_requis', 'langue_requise',
                'lunettes_autorisees', 'validation_requise', 'justificatif_requis', 'version_consentement',
                'type_retribution', 'valeur_retribution', 'conditions_retribution', 'consignes', 'criteres_declaratifs'];
            $valeurs = [];
            foreach ($champs as $champ) {
                $valeurs[$champ] = post($champ);
            }
            $researcher->update($studyId, $valeurs);
            break;

        case 'publish':
            $researcher->publish($studyId);
            $messageOk = tr('Étude ouverte au catalogue.', 'Study opened in the catalogue.');
            break;

        case 'archive':
        case 'remove':
            if (post('confirmed') !== '1') {
                fault('Confirme cette action.', 'Confirm this action.');
            }
            if ($action === 'archive') {
                $researcher->archive($studyId);
                $messageOk = tr('Étude archivée.', 'Study archived.');
            } else {
                $researcher->remove($studyId);
                $messageOk = tr('Étude supprimée.', 'Study deleted.');
            }
            $safeReturn = url('researcher');
            break;

        // ----- Documents de l'étude -----
        case 'attach':
            // edit() vérifie que l'étude est modifiable, puis exécute la fonction dans une transaction
            $researcher->edit($studyId, function (array $etudeActuelle) use ($db, $config, $studyId): void {
                $type = Chercheur::choice(post('type'), ['PROTOCOLE', 'CONSENTEMENT', 'QUESTIONNAIRE', 'AUTRE']);

                $fichier = null;
                $fichierEnvoye = $_FILES['document'] ?? null;
                if (is_array($fichierEnvoye) && ($fichierEnvoye['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $fichier = $fichierEnvoye;
                }

                $lien = trim(post('link'));
                if ($lien === '') {
                    $lien = null;
                }

                // un questionnaire peut être lié à un créneau et avoir des dates d'ouverture / fermeture
                $creneauDuQuestionnaire = null;
                $ouverture = null;
                $fermeture = null;
                if ($type === 'QUESTIONNAIRE') {
                    $creneauDuQuestionnaire = positiveId(post('questionnaire_slot')) ?: null;
                    if (post('opens') !== '') {
                        $ouverture = Creneaux::fromLocal(post('opens'));
                    }
                    if (post('closes') !== '') {
                        $fermeture = Creneaux::fromLocal(post('closes'));
                    }
                }

                // une notice de consentement a un numéro de version (par défaut : la version de l'étude)
                $versionNotice = null;
                if ($type === 'CONSENTEMENT') {
                    $versionNotice = trim(post('notice_version'));
                    if ($versionNotice === '') {
                        $versionNotice = $etudeActuelle['version_consentement'];
                    }
                }

                $documentRemplace = positiveId(post('replace_document')) ?: null;

                Documents::attach($db, $config, $studyId, $type, post('label'), $fichier, $lien, $versionNotice,
                    $creneauDuQuestionnaire, $ouverture, $fermeture, post('questions'), $documentRemplace);
            });
            break;

        case 'retire-document':
            $idDocument = positiveId(post('file_id'));
            $researcher->edit($studyId, function () use ($db, $studyId, $idDocument): void {
                Documents::retire($db, $studyId, $idDocument);
            });
            $messageOk = tr('Le document a été retiré de la liste active.', 'The document has been removed from the active list.');
            break;

        // ----- Créneaux -----
        case 'createSlot':
        case 'editSlot':
        case 'proposeSlot':
            $debut = Creneaux::fromLocal(post('start'));
            $fin = Creneaux::fromLocal(post('end'));
            $salle = positiveId(post('room')) ?: null;
            $lienVisio = trim(post('virtual'));
            if ($lienVisio === '') {
                $lienVisio = null;
            }
            $places = Chercheur::number(post('places'), 1, 100000);

            // équipements cochés
            $equipements = [];
            $equipementsEnvoyes = $_POST['equipment'] ?? [];
            if (is_array($equipementsEnvoyes)) {
                foreach ($equipementsEnvoyes as $valeur) {
                    $equipements[] = is_string($valeur) ? positiveId($valeur) : 0;
                }
            }
            if (in_array(0, $equipements, true)) {
                fault('Un équipement sélectionné est invalide.', 'A selected equipment item is invalid.');
            }

            if ($action === 'editSlot' && $slotNumber) {
                // modifier un créneau existant
                $slotsService->edit($studyId, $slotNumber, $salle, $debut, $fin, $places, $equipements, $lienVisio);
            } elseif ($salle !== null && ($action === 'proposeSlot' || $action === 'createSlot')) {
                // une séance en salle doit être validée par le gestionnaire : on envoie une demande
                $slotsService->propose($studyId, $salle, $debut, $fin, $places, $equipements, post('note'));
                $messageOk = tr('Demande transmise pour validation.', 'Request submitted for approval.');
            } elseif ($action === 'createSlot') {
                // séance à distance : créée directement
                $slotsService->create($studyId, $salle, $debut, $fin, $places, $equipements, $lienVisio);
            } else {
                fault('Sélectionne le créneau ou la salle à réserver.', 'Select a slot or a room to reserve.');
            }
            break;

        case 'cancelSlot':
            if (!$slotNumber || post('confirmed') !== '1') {
                fault('Confirme l’annulation du créneau.', 'Confirm cancellation of this slot.');
            }
            $slotsService->cancel($studyId, $slotNumber, post('reason'));
            break;

        // accepter ou retirer une proposition de créneau faite par le gestionnaire
        case 'agree':
        case 'withdraw':
            $idProposition = positiveId(post('proposal'));
            $propositionsDeLEtude = [];
            foreach ($slotsService->requests($studyId) as $demande) {
                $propositionsDeLEtude[] = (int) $demande['id_proposition'];
            }
            if (!$idProposition || !in_array($idProposition, $propositionsDeLEtude, true)) {
                fault('Demande de réservation introuvable.', 'The booking request was not found.');
            }
            if ($action === 'agree') {
                $slotsService->agree($idProposition);
            } else {
                $slotsService->withdraw($idProposition);
            }
            break;

        // ----- Candidatures -----
        case 'decide':
            $decision = Chercheur::choice(post('decision'), ['accept', 'refuse']);
            $researcher->decide($studyId, $candidate, $decision === 'accept', post('reason'));
            $messageOk = tr('La décision a été enregistrée.', 'The decision has been saved.');
            break;

        case 'decideSlot':
            // décision sur un créneau choisi : accepter, refuser ou proposer un autre créneau
            $decision = Chercheur::choice(post('decision'), ['accept', 'refuse', 'replace']);
            $creneauDeRemplacement = 0;
            if ($decision === 'replace') {
                $creneauDeRemplacement = positiveId(post('replacement'));
                if (!$creneauDeRemplacement) {
                    fault('Choisis le créneau de remplacement.', 'Choose a replacement slot.');
                }
            }
            $researcher->decideSlot($studyId, $slotNumber, $candidate, $decision === 'accept', post('reason'), $creneauDeRemplacement);
            $messageOk = tr('La décision a été enregistrée.', 'The decision has been saved.');
            break;

        // ----- Suivi des séances et rétributions -----
        case 'attendance':
            $researcher->markAttendance($studyId, $slotNumber, $candidate, post('presence'));
            break;

        case 'incident':
            $materiel = positiveId(post('item')) ?: null;
            $researcher->reportIncident($studyId, $slotNumber, post('nature'), post('description'), $materiel);
            break;

        case 'reward':
            $researcher->reward($studyId, $slotNumber, $candidate, post('stage'), post('code'));
            break;

        case 'stock-coupons':
            $nombre = $researcher->addCoupons($studyId, post('codes'));
            flash(sprintf(tr('%d code(s) ajouté(s) au stock.', '%d code(s) added to stock.'), $nombre));
            redirect($safeReturn);

        case 'issue-rewards':
            if (!$slotNumber || $slotsService->slot($studyId, $slotNumber) === null) {
                fault('Choisis un créneau.', 'Select a time slot.');
            }
            $nombre = $researcher->issueRewards($studyId, $slotNumber);
            flash(sprintf(tr('%d rétribution(s) traitée(s).', '%d reward(s) processed.'), $nombre));
            redirect($safeReturn);

        // ----- Messages aux participants -----
        case 'message':
            // destinataires : « all » (tous), « p:12 » (le participant 12) ou « s:3 » (les inscrits du créneau 3)
            $destinataires = post('target');
            if ($destinataires !== 'all' && !preg_match('/^[ps]:[1-9][0-9]*$/D', $destinataires)) {
                fault('Sélectionne les destinataires du message.', 'Select the message recipients.');
            }
            $idParticipant = null;
            $numeroCreneau = null;
            if (str_starts_with($destinataires, 'p:')) {
                $idParticipant = positiveId(substr($destinataires, 2));
            }
            if (str_starts_with($destinataires, 's:')) {
                $numeroCreneau = positiveId(substr($destinataires, 2));
            }
            if ($idParticipant === 0 || $numeroCreneau === 0) {
                fault('Sélectionne des destinataires valides.', 'Select valid recipients.');
            }
            $nombre = $researcher->communicate($studyId, post('subject'), post('body'), $idParticipant, $numeroCreneau);
            flash(sprintf(tr('Message enregistré pour %d destinataire(s).', 'Message saved for %d recipient(s).'), $nombre));
            redirect($safeReturn);
    }

    flash($messageOk);
    redirect($safeReturn);
}


/* ------------------------------------------------------------------
 * 2. Données affichées par les onglets (GET)
 * ------------------------------------------------------------------ */

// Créneaux de l'étude (utiles à presque tous les onglets d'une étude)
$planning = [];
if ($study && in_array($tab, ['settings', 'planning', 'applications', 'attendance', 'stats', 'messages'], true)) {
    $planning = $researcher->planning($studyId);
}

// Onglet « Suivi » sans créneau choisi : on ouvre la séance passée la plus récente (sinon la prochaine).
if (!$number && $tab === 'attendance' && count($planning) > 0) {
    $number = numeroDuCreneauParDefaut($planning);
    $safeReturn .= '&number=' . $number;
}

$candidates = [];
if ($study && in_array($tab, ['applications', 'messages'], true)) {
    $candidates = $researcher->candidates($studyId);
}

$bookings = [];
if ($study && in_array($tab, ['applications', 'attendance', 'stats'], true)) {
    // sur les onglets suivi et statistiques, on peut se limiter à un seul créneau
    $creneauFiltre = null;
    if ($number && $tab !== 'applications') {
        $creneauFiltre = $number;
    }
    $bookings = $researcher->bookings($studyId, $creneauFiltre);
}

$selectedSlot = null;
if ($number && in_array($tab, ['planning', 'attendance', 'stats'], true)) {
    $selectedSlot = $slotsService->slot($studyId, $number);
    if ($selectedSlot === null) {
        http_response_code(404);
        fault('Ce créneau est introuvable dans cette étude.', 'This slot cannot be found in this study.');
    }
}

// Liste de mes études (onglets sans étude choisie)
$owned = [];
if (!$study) {
    $owned = $researcher->studies();
}

if ($tab === 'list') {
    // recherche par titre ou par numéro, et filtre par état
    $term = trim(query('q'));
    $filter = query('status');
    $listed = [];
    foreach ($owned as $etude) {
        $correspondALaRecherche = $term === ''
            || stripos($etude['titre'], $term) !== false
            || (string) $etude['id_experimentation'] === $term;
        $correspondAuFiltre = $filter === '' || $etude['statut'] === $filter;
        if ($correspondALaRecherche && $correspondAuFiltre) {
            $listed[] = $etude;
        }
    }
    // 12 études par page
    $pages = max(1, (int) ceil(count($listed) / 12));
    $currentPage = positiveId(query('p'));
    if ($currentPage < 1) {
        $currentPage = 1;
    }
    $currentPage = min($pages, $currentPage);
}

if ($tab === 'stats') {
    $entries = statistiquesDeLEtude($planning, $bookings, $number);
}

if ($tab === 'resources') {
    $resourceDate = query('date');
    if ($resourceDate === '') {
        $resourceDate = parisDate('now')->format('Y-m-d');
    }
    $occupied = $researcher->availability($resourceDate);
}


/* ------------------------------------------------------------------
 * 3. Export CSV ou JSON (lien « Exporter » des onglets)
 * ------------------------------------------------------------------ */

$format = query('export');
if (in_array($format, ['csv', 'json'], true) && in_array($tab, ['list', 'stats', 'reports', 'attendance'], true)) {
    if ($tab === 'attendance') {
        // suivi des rétributions
        $lignes = [[tr('Créneau', 'Time slot'), tr('Participant', 'Participant'), tr('Rétribution', 'Reward'), tr('État', 'Status'), tr('Date de traitement', 'Processing date')]];
        foreach ($bookings as $reservation) {
            if ($reservation['type_retribution'] === null) {
                continue; // pas de rétribution pour cette réservation
            }
            $dateDeTraitement = '';
            if ($reservation['emis_le']) {
                $dateDeTraitement = displayDate($reservation['emis_le']);
            }
            $lignes[] = [
                (int) $reservation['numero'],
                $reservation['prenom'] . ' ' . $reservation['nom'],
                rewardLabel($reservation['type_retribution'], (string) $reservation['valeur']),
                (string) ($reservation['suivi_retribution'] ?? 'TRANSMISE'),
                $dateDeTraitement,
            ];
        }
    } elseif ($tab === 'stats') {
        $lignes = [[tr('Indicateur', 'Indicator'), tr('Valeur', 'Value')]];
        foreach ($entries as $indicateur) {
            $lignes[] = $indicateur;
        }
    } else {
        // liste des études (onglets list et reports)
        $lignes = [['Identifiant', 'Titre', 'État', 'Candidatures', 'Présences', 'Absences']];
        $etudesExportees = $tab === 'list' ? $listed : $owned;
        foreach ($etudesExportees as $etude) {
            $lignes[] = [(int) $etude['id_experimentation'], $etude['titre'], $etude['statut'],
                (int) $etude['candidatures'], (int) $etude['presences'], (int) $etude['absences']];
        }
    }
    envoyerExport($format, $lignes);
}


/* ------------------------------------------------------------------
 * Fonctions utilisées ci-dessus
 * ------------------------------------------------------------------ */

/**
 * Choisit le créneau à afficher par défaut dans l'onglet « Suivi » :
 * la séance passée la plus récente, ou à défaut la prochaine séance. Les séances annulées passent en dernier.
 */
function numeroDuCreneauParDefaut(array $planning): int
{
    $maintenant = utcDate('now');

    $nonAnnules = [];
    foreach ($planning as $creneau) {
        if ($creneau['statut'] !== 'ANNULE') {
            $nonAnnules[] = $creneau;
        }
    }
    if (count($nonAnnules) === 0) {
        $nonAnnules = $planning;
    }

    $passes = [];
    foreach ($nonAnnules as $creneau) {
        if (utcDate($creneau['debut']) <= $maintenant) {
            $passes[] = $creneau;
        }
    }

    if (count($passes) > 0) {
        // le plus récent d'abord
        usort($passes, function (array $a, array $b): int {
            return strcmp($b['debut'], $a['debut']);
        });
        return (int) $passes[0]['numero'];
    }

    // aucune séance passée : la plus proche d'abord
    usort($nonAnnules, function (array $a, array $b): int {
        return strcmp($a['debut'], $b['debut']);
    });
    return (int) $nonAnnules[0]['numero'];
}

/**
 * Calcule les indicateurs de l'onglet « Statistiques » (pour toute l'étude, ou pour un seul créneau).
 * Renvoie une liste de lignes [libellé, valeur].
 */
function statistiquesDeLEtude(array $planning, array $reservations, int $numeroCreneau): array
{
    $placesPrevues = 0;
    $placesReservees = 0;
    $seancesAnnulees = 0;
    foreach ($planning as $creneau) {
        $estConcerne = !$numeroCreneau || (int) $creneau['numero'] === $numeroCreneau;
        if (!$estConcerne) {
            continue;
        }
        if ($creneau['statut'] === 'ANNULE') {
            $seancesAnnulees++;
        }
        if ($creneau['statut'] === 'OUVERT') {
            $placesPrevues += (int) $creneau['places'];
            $placesReservees += (int) $creneau['reservees'];
        }
    }

    $presences = 0;
    $absences = 0;
    $desistements = 0;            // le participant a annulé lui-même
    $reservationsAnnulees = 0;    // la séance a été annulée
    $annulationsSansMotif = 0;    // anciennes annulations sans cause enregistrée
    $participantsConfirmes = [];
    foreach ($reservations as $reservation) {
        if ($reservation['etat'] === 'ANNULEE') {
            // une candidature refusée n'est pas comptée comme une annulation
            if ($reservation['inscription'] !== 'REFUSEE' && $reservation['validation_creneau'] !== 'REFUSEE') {
                if ($reservation['cause_annulation'] === 'PARTICIPANT') {
                    $desistements++;
                } elseif ($reservation['cause_annulation'] === 'SESSION') {
                    $reservationsAnnulees++;
                } else {
                    $annulationsSansMotif++;
                }
            }
            continue;
        }
        $estConfirme = $reservation['inscription'] === 'VALIDEE'
            && $reservation['validation_creneau'] === 'VALIDEE'
            && $reservation['creneau_statut'] === 'OUVERT';
        if ($estConfirme) {
            $participantsConfirmes[(int) $reservation['id_participant']] = true;
        }
        if ($reservation['etat'] === 'PRESENT') {
            $presences++;
        } elseif ($reservation['etat'] === 'ABSENT') {
            $absences++;
        }
    }

    $tauxDeRemplissage = '-';
    if ($placesPrevues > 0) {
        $tauxDeRemplissage = round(100 * $placesReservees / $placesPrevues, 1) . '%';
    }
    $tauxDePresence = '-';
    if ($presences + $absences > 0) {
        $tauxDePresence = round(100 * $presences / ($presences + $absences), 1) . '%';
    }

    $indicateurs = [
        [tr('Taux de remplissage', 'Occupancy rate'), $tauxDeRemplissage],
        [tr('Taux de présence', 'Attendance rate'), $tauxDePresence],
        [tr('Participants confirmés', 'Confirmed participants'), count($participantsConfirmes)],
        [tr('Présences', 'Attended'), $presences],
        [tr('Absences', 'Absent'), $absences],
        [tr('Désistements', 'Withdrawals'), $desistements],
        [tr('Séances annulées', 'Cancelled sessions'), $seancesAnnulees],
        [tr('Réservations touchées par une annulation de séance', 'Bookings affected by a session cancellation'), $reservationsAnnulees],
    ];
    if ($annulationsSansMotif > 0) {
        $indicateurs[] = [tr('Annulations historiques sans motif enregistré', 'Historical cancellations with no recorded reason'), $annulationsSansMotif];
    }
    return $indicateurs;
}

/**
 * Envoie un tableau au navigateur sous forme de fichier CSV ou JSON, puis arrête le script.
 * La première ligne de $lignes contient les titres des colonnes.
 */
function envoyerExport(string $format, array $lignes): never
{
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
    } else {
        header('Content-Type: application/json; charset=UTF-8');
    }
    header('Content-Disposition: attachment; filename="xplab-etudes.' . $format . '"');

    if ($format === 'json') {
        // chaque ligne devient un objet { "titre de colonne": valeur }
        $titres = array_shift($lignes);
        $objets = [];
        foreach ($lignes as $ligne) {
            $objets[] = array_combine($titres, $ligne);
        }
        echo json_encode($objets, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    $sortie = fopen('php://output', 'w');
    fwrite($sortie, "\xef\xbb\xbf"); // BOM : Excel lit alors correctement les accents
    foreach ($lignes as $ligne) {
        // protection « injection CSV » : une cellule qui commence par = + @ ou - serait lue comme une formule par Excel
        foreach ($ligne as $i => $valeur) {
            if (is_string($valeur) && preg_match('/^\s*[=+@-]/', $valeur)) {
                $ligne[$i] = "'" . $valeur;
            }
        }
        fputcsv($sortie, $ligne, ';', '"', '');
    }
    fclose($sortie);
    exit;
}
