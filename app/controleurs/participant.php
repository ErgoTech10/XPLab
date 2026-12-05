<?php
/*
 * Contrôleur de l'espace participant.
 *
 * Pages gérées (paramètre ?page=) :
 *   - catalogue : liste des expérimentations disponibles, avec filtres
 *   - study     : une étude (notice de consentement, choix des créneaux, récapitulatif)
 *   - history   : mes réservations
 *   - profile   : mon profil (âge, genre, langues, lunettes...)
 *   - documents : documents et questionnaires de mes participations
 *
 * Fichier inclus par public/index.php (variables disponibles : $db, $actor, $config, $page, $studyId...).
 */
declare(strict_types=1);

// Seul un compte participant peut ouvrir cet espace.
if (!$account['participant']) {
    http_response_code(403);
    fault('Ce compte n’a pas accès à l’espace participant.', 'This account cannot access the participant area.');
}

$participant = new Participant($db, $actor, $config);
$profile = $participant->profile();
if ($profile === null) {
    http_response_code(403);
    fault('Le profil participant est indisponible.', 'The participant profile is unavailable.');
}


/* ------------------------------------------------------------------
 * Fonctions utilitaires pour les filtres de date
 * ------------------------------------------------------------------ */

/**
 * Lit une date dans l'URL (format AAAA-MM-JJ).
 * Renvoie la date si elle est valide, sinon une chaîne vide (le filtre est alors ignoré).
 */
function dateDuFiltre(string $nomParametre): string
{
    $valeur = query($nomParametre);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valeur)) {
        return '';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $valeur, new DateTimeZone('Europe/Paris'));
    // on vérifie aussi que la date existe (pas de 31 février par exemple)
    if ($date === false || $date->format('Y-m-d') !== $valeur) {
        return '';
    }
    return $valeur;
}

/**
 * Les créneaux sont enregistrés en heure UTC dans la base.
 * On convertit donc les dates « Du » et « Au » (heure de Paris) en début et fin de période UTC.
 */
function periodeEnUtc(array $filtres): array
{
    $heureDeParis = new DateTimeZone('Europe/Paris');
    $utc = new DateTimeZone('UTC');

    $debut = '';
    if ($filtres['from'] !== '') {
        $debut = (new DateTimeImmutable($filtres['from'], $heureDeParis))->setTimezone($utc)->format('Y-m-d H:i:s');
    }

    $fin = '';
    if ($filtres['to'] !== '') {
        // « Au 20/11 » inclut toute la journée du 20 : on va jusqu'au 21 à minuit
        $fin = (new DateTimeImmutable($filtres['to'], $heureDeParis))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    }

    return ['start' => $debut, 'end' => $fin];
}


/* ------------------------------------------------------------------
 * 1. Formulaires envoyés (POST)
 * ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $study = positiveId(post('study'));
    $number = positiveId(post('number'));

    // --- Actions sur la page d'une étude ---
    // L'étude envoyée par le formulaire doit être la même que celle de l'URL (protection contre un formulaire modifié).
    if ($page === 'study' && $studyId && $study === $studyId) {
        $version = post('version'); // version de la notice de consentement affichée
        $hash = post('notice');     // empreinte de cette notice

        // Étape 1 : donner son consentement
        if ($action === 'consent') {
            if (post('consent') !== '1') {
                fault('Accepte la notice pour continuer.', 'Accept the notice to continue.');
            }
            $adresseIp = $_SERVER['REMOTE_ADDR'] ?? '';
            $participant->acceptConsent($studyId, $version, $hash, $adresseIp, post('eligible') === '1');
            flash(tr('Ton consentement est enregistré. Choisis tes créneaux.', 'Your consent has been recorded. Choose your time slots.'));
            redirect(url('study', ['id' => $studyId]) . '#disponibilites');
        }

        // Étape 2 : choisir un ou plusieurs créneaux (ils sont retenus quelques minutes)
        if ($action === 'hold') {
            $numerosEnvoyes = $_POST['numbers'] ?? [];
            if (!is_array($numerosEnvoyes)) {
                $numerosEnvoyes = [];
            }
            $numerosDeCreneaux = [];
            foreach ($numerosEnvoyes as $valeur) {
                if (is_string($valeur)) {
                    $numerosDeCreneaux[] = positiveId($valeur);
                } else {
                    $numerosDeCreneaux[] = 0;
                }
            }
            if (count($numerosDeCreneaux) === 0 || in_array(0, $numerosDeCreneaux, true)) {
                fault('Sélectionne au moins un créneau valide.', 'Select at least one valid time slot.');
            }
            $participant->hold($studyId, $numerosDeCreneaux, $version, $hash);
            redirect(url('study', ['id' => $studyId, 'step' => 'review']) . '#recapitulatif');
        }

        // Étape 3 : confirmer la sélection (avec un justificatif si l'étude en demande un)
        if ($action === 'confirm') {
            $justificatif = null;
            $fichierEnvoye = $_FILES['justification'] ?? null;
            if (is_array($fichierEnvoye) && ($fichierEnvoye['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $justificatif = $fichierEnvoye;
            }
            $participant->confirmBooking($studyId, post('token'), $version, $hash, trim(post('comment')), $justificatif);
            flash(tr('Tes choix ont été enregistrés. Leur état figure dans tes réservations.', 'Your selection has been saved. Check its status under My bookings.'));
            redirect(url('history'));
        }

        // Annuler la sélection en cours pour en choisir une autre
        if ($action === 'release') {
            $participant->releaseHold($studyId, post('token'));
            flash(tr('La sélection a été libérée.', 'Your selection has been released.'));
            redirect(url('study', ['id' => $studyId]) . '#disponibilites');
        }
    }

    // --- Annuler une de mes réservations ---
    if ($action === 'cancel' && $page === 'history' && $study && $number) {
        $participant->cancel($study, $number);
        flash(tr('La réservation a été annulée.', 'The booking has been cancelled.'));
        redirect(url('history'));
    }

    // --- Enregistrer mon profil ---
    if ($action === 'profile' && $page === 'profile') {
        $langues = $_POST['languages'] ?? [];
        if (!is_array($langues)) {
            $langues = [$langues];
        }
        $participant->updateProfile(post('birth'), post('gender'), post('glasses'), $langues, trim(post('constraints')));
        flash(tr('Ton profil a été enregistré.', 'Your profile has been saved.'));
        redirect(url('profile'));
    }

    // --- Déclarer avoir rempli un questionnaire externe (LimeSurvey...) ---
    if ($action === 'declare_questionnaire' && $page === 'documents') {
        $idDocument = positiveId(query('questionnaire'));
        // on n'accepte la déclaration que si le participant a d'abord ouvert le questionnaire
        if (!isset($_SESSION['questionnaires_ouverts'][$actor][$idDocument])) {
            fault('Ouvre le questionnaire avant de déclarer ta réponse.', 'Open the questionnaire before declaring your response.');
        }
        $participant->declareQuestionnaire($idDocument);
        flash(tr('Ta déclaration a été enregistrée.', 'Your declaration has been saved.'));
        redirect(url('documents', ['questionnaire' => $idDocument]));
    }

    // --- Répondre à un questionnaire intégré à XPLab ---
    if ($action === 'answer_questionnaire' && $page === 'documents') {
        $idDocument = positiveId(query('questionnaire'));
        $reponses = $_POST['answers'] ?? [];
        if (!is_array($reponses)) {
            $reponses = [];
        }
        $participant->answerQuestionnaire($idDocument, $reponses);
        flash(tr('Tes réponses ont été enregistrées.', 'Your answers have been saved.'));
        redirect(url('documents', ['questionnaire' => $idDocument]));
    }

    // aucune action reconnue
    http_response_code(400);
    fault('Action indisponible.', 'Action unavailable.');
}


/* ------------------------------------------------------------------
 * 2. Affichage des pages (GET)
 * ------------------------------------------------------------------ */

switch ($page) {

    // --- Catalogue des expérimentations ---
    case 'catalogue':
        $view = 'participant/catalogue';
        $title = tr('Expérimentations', 'Experiments');

        // filtres saisis par le participant (les valeurs inconnues sont ignorées)
        $modalite = query('mode');
        if (!in_array($modalite, ['PRESENTIEL', 'DISTANCIEL'], true)) {
            $modalite = '';
        }
        $retribution = query('reward');
        if (!in_array($retribution, ['AUCUNE', 'COUPON', 'CREDIT', 'FINANCIERE'], true)) {
            $retribution = '';
        }
        $filters = [
            'search' => trim(query('search')),
            'location' => trim(query('location')),
            'mode' => $modalite,
            'reward' => $retribution,
            'from' => dateDuFiltre('from'),
            'to' => dateDuFiltre('to'),
        ];

        // la base renvoie des créneaux : on les regroupe par étude et on compte les créneaux de chacune
        $creneaux = $participant->slots(filters: array_merge($filters, periodeEnUtc($filters)));
        $studies = [];
        foreach ($creneaux as $creneau) {
            $idEtude = $creneau['id_experimentation'];
            if (!isset($studies[$idEtude])) {
                $studies[$idEtude] = $creneau;
                $studies[$idEtude]['count'] = 0;
            }
            $studies[$idEtude]['count']++;
        }

        // pagination : 9 études par page
        $etudesParPage = 9;
        $studyPages = (int) ceil(count($studies) / $etudesParPage);
        $studyPage = positiveId(query('p'));
        if ($studyPage < 1) {
            $studyPage = 1;
        }
        if ($studyPage > $studyPages) {
            $studyPage = max(1, $studyPages);
        }
        $studies = array_slice($studies, ($studyPage - 1) * $etudesParPage, $etudesParPage);
        break;

    // --- Page d'une étude ---
    case 'study':
        // créneaux de l'étude encore accessibles à ce participant (selon son profil)
        $slots = [];
        if ($studyId > 0) {
            $slots = $participant->slots($studyId);
        }
        if (count($slots) === 0) {
            http_response_code(404);
            $view = 'commun/message';
            $title = tr('Étude indisponible', 'Study unavailable');
            break;
        }

        $view = 'participant/etude';
        $study = $slots[0]; // chaque ligne contient aussi les informations de l'étude
        $title = $study['titre'];
        $languages = $participant->languages();

        // notice de consentement en vigueur, et preuve que le participant l'a acceptée
        $notice = $participant->consent($studyId, $study['version_consentement']);
        $proof = null;
        if ($notice !== null) {
            $proof = $participant->acceptedConsent($studyId, $study['version_consentement'], $notice['hash']);
        }

        // titres des questionnaires de l'étude (affichés pour information)
        $studySurveys = [];
        foreach (Documents::list($db, $studyId) as $document) {
            if ($document['type_document'] === 'QUESTIONNAIRE') {
                $studySurveys[] = $document['titre'];
            }
        }

        // créneaux retenus temporairement par le participant (étape « récapitulatif »)
        $holds = [];
        if ($proof !== null) {
            $holds = $participant->bookingHolds($studyId);
        }
        // si une partie de la sélection a expiré, on considère qu'il n'y a plus de sélection
        if (count($holds) > 0 && count($holds) !== (int) $holds[0]['taille_selection']) {
            $holds = [];
        }
        $review = query('step') === 'review' && count($holds) > 0;
        $firstApplication = $review && $participant->registration($studyId) === null;

        // créneaux rangés par jour, et liste des semaines pour le calendrier
        $byDay = [];
        $weeks = [];
        foreach ($slots as $creneau) {
            $date = parisDate($creneau['debut']);
            $byDay[$date->format('Y-m-d')][] = $creneau;
            $lundi = $date->modify('monday this week')->setTime(12, 0);
            $weeks[$lundi->format('Y-m-d')] = $lundi;
        }
        break;

    // --- Mes réservations ---
    case 'history':
        $view = 'participant/historique';
        $title = tr('Mes réservations', 'My bookings');

        $statut = query('status');
        if (!in_array($statut, ['ATTENTE', 'VALIDEE', 'REFUSEE', 'ANNULEE'], true)) {
            $statut = '';
        }
        $filters = [
            'status' => $statut,
            'from' => dateDuFiltre('from'),
            'to' => dateDuFiltre('to'),
        ];
        $history = $participant->history(array_merge($filters, periodeEnUtc($filters)));
        break;

    // --- Mon profil ---
    case 'profile':
        $view = 'participant/profil';
        $title = tr('Mon profil', 'My profile');
        $languages = $participant->languages(true);
        break;

    // --- Documents et questionnaires ---
    case 'documents':
        $view = 'participant/documents';
        $title = tr('Documents et questionnaires', 'Documents and questionnaires');
        $files = $participant->questionnaireDocuments();

        $questionnaireId = positiveId(query('questionnaire'));
        $questionnaire = null;
        if ($questionnaireId) {
            $questionnaire = $participant->questionnaire($questionnaireId);
            if ($questionnaire === null) {
                http_response_code(404);
                fault('Ce questionnaire n’est pas disponible pour ta participation.', 'This questionnaire is unavailable for your participation.');
            }
        }
        $started = isset($_SESSION['questionnaires_ouverts'][$actor][$questionnaireId]);

        // ouverture d'un questionnaire externe : on note l'ouverture puis on redirige vers le site de l'enquête
        if ($questionnaire && $questionnaire['url_externe'] !== null && query('open') === '1') {
            if ((int) $questionnaire['questionnaire_ouvert'] !== 1) {
                http_response_code(403);
                fault('Ce questionnaire n’est pas ouvert.', 'This questionnaire is not open.');
            }
            $_SESSION['questionnaires_ouverts'][$actor][$questionnaireId] = true;
            redirect($questionnaire['url_externe']);
        }
        break;

    default:
        http_response_code(404);
        $view = 'commun/message';
        $title = tr('Page introuvable', 'Page not found');
}
