<?php
/*
 * Téléchargement d'un document d'étude : index.php?page=document&id=NUMERO_DU_DOCUMENT
 *
 * Qui a le droit d'ouvrir un document ?
 *   - le chercheur responsable de l'étude ;
 *   - le gestionnaire du laboratoire de l'étude ;
 *   - un participant, seulement dans certains cas (voir participantPeutOuvrir() plus bas).
 * Dans tous les autres cas, on répond « document introuvable » (404) : on ne dit pas qu'il existe.
 *
 * Fichier inclus par public/index.php. Ici, $studyId contient le numéro du DOCUMENT (paramètre id).
 */
declare(strict_types=1);

// cette page ne sert qu'à lire (GET), jamais à envoyer un formulaire
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    fault('Action indisponible.', 'Action unavailable.');
}

$idDocument = $studyId;
$document = null;
if ($idDocument) {
    $document = Documents::find($db, $idDocument);
}

$autorise = false;

if ($document) {
    $idEtude = (int) $document['id_experimentation'];

    // 1. Le chercheur responsable de l'étude
    $estLeChercheurResponsable = $account['researcher'] && (int) $document['id_chercheur'] === $actor;
    $autorise = $estLeChercheurResponsable;

    // 2. Le gestionnaire du même laboratoire
    if (!$autorise && $account['manager']) {
        $requete = $db->prepare('SELECT id_laboratoire FROM Gestionnaire WHERE id_utilisateur = ?');
        $requete->execute([$actor]);
        $laboratoireDuGestionnaire = (int) $requete->fetchColumn();
        $autorise = $laboratoireDuGestionnaire === (int) $document['id_laboratoire'];
    }

    // Questionnaire intégré à XPLab : on affiche une page avec les réponses au lieu de télécharger un fichier
    if ($autorise && $document['questions_locales'] !== null) {
        $view = 'chercheur/reponses-questionnaire';
        $title = $document['titre'];
        $surveyAnswers = [];
        // seules les personnes responsables de l'étude lisent les réponses (pas le gestionnaire)
        $canReadAnswers = $estLeChercheurResponsable;
        if ($canReadAnswers) {
            $requete = $db->prepare('SELECT reponses_locales, verifie_le FROM ParticipationQuestionnaire
                WHERE id_document = ? AND reponses_locales IS NOT NULL ORDER BY verifie_le, id_participant');
            $requete->execute([$idDocument]);
            $surveyAnswers = $requete->fetchAll();
        }
        return; // retour à index.php, qui affiche la vue
    }

    // Document qui est un lien externe (questionnaire en ligne...) : redirection
    if ($autorise && $document['url_externe'] !== null && Documents::isHttpsLink($document['url_externe'])) {
        redirect($document['url_externe']);
    }

    // 3. Un participant (seulement pour un document encore actif)
    if (!$autorise && $account['participant'] && $document['retire_le'] === null) {
        $autorise = participantPeutOuvrir($db, $config, $actor, $document);
    }

    if ($autorise && $document['type_document'] !== 'QUESTIONNAIRE' && $document['url_externe'] !== null
        && Documents::isHttpsLink($document['url_externe'])) {
        redirect($document['url_externe']);
    }
}

// Envoi du fichier. Si l'accès n'est pas autorisé, on passe null : download() répond alors 404.
$documentAEnvoyer = null;
if ($autorise && $document['url_externe'] === null) {
    $documentAEnvoyer = $document;
}
Documents::download($config, $documentAEnvoyer);


/**
 * Règles d'accès d'un participant à un document :
 *   - notice de consentement : s'il l'a déjà acceptée, ou si c'est la notice en vigueur d'une étude
 *     à laquelle il peut participer (il doit pouvoir la lire avant de s'inscrire) ;
 *   - autre document : seulement s'il fait partie de ses participations ;
 *   - questionnaire : en plus, sa séance doit avoir commencé et le questionnaire doit être ouvert.
 */
function participantPeutOuvrir(PDO $db, array $config, int $idParticipant, array $document): bool
{
    $idEtude = (int) $document['id_experimentation'];
    $participant = new Participant($db, $idParticipant, $config);

    // --- Notice de consentement ---
    if ($document['type_document'] === 'CONSENTEMENT' && $document['version_consentement'] !== null) {
        $requete = $db->prepare('SELECT 1 FROM ConsentementParticipant
            WHERE id_participant = ? AND id_experimentation = ? AND version_consentement = ?');
        $requete->execute([$idParticipant, $idEtude, $document['version_consentement']]);
        if ($requete->fetchColumn()) {
            return true; // il a déjà accepté cette notice
        }
        $estLaNoticeEnVigueur = $document['version_consentement'] === $document['version_active'];
        return $estLaNoticeEnVigueur && $participant->eligibleStudy($idEtude);
    }

    // --- Autres documents : ils doivent apparaître dans « Documents et questionnaires » du participant ---
    $documentsDuParticipant = [];
    foreach ($participant->questionnaireDocuments() as $ligne) {
        $documentsDuParticipant[] = (int) $ligne['id_document'];
    }
    if (!in_array((int) $document['id_document'], $documentsDuParticipant, true)) {
        return false;
    }
    if ($document['type_document'] !== 'QUESTIONNAIRE') {
        return true;
    }

    // --- Questionnaire : la séance réservée (et validée) doit avoir commencé ---
    $requete = $db->prepare("SELECT 1 FROM Reservation r JOIN Creneau c USING (id_experimentation, numero)
        WHERE r.id_participant = ? AND r.id_experimentation = ? AND (? IS NULL OR r.numero = ?)
            AND r.etat IN ('RESERVEE','PRESENT') AND r.validation_creneau = 'VALIDEE'
            AND c.statut = 'OUVERT' AND c.debut <= UTC_TIMESTAMP() LIMIT 1");
    $numeroCreneau = $document['numero_creneau'];
    $requete->execute([$idParticipant, $idEtude, $numeroCreneau, $numeroCreneau]);
    if (!$requete->fetchColumn()) {
        return false;
    }

    // ... et le questionnaire doit être dans sa période d'ouverture
    $maintenant = gmdate('Y-m-d H:i:s');
    $estOuvert = $document['ouvre_le'] === null || $document['ouvre_le'] <= $maintenant;
    $nEstPasFerme = $document['ferme_le'] === null || $document['ferme_le'] > $maintenant;
    return $estOuvert && $nEstPasFerme;
}
