<?php
/*
 * Création du profil participant lors de la première connexion : index.php?page=welcome
 *
 * On arrive ici :
 *   - après le SSO de l'université, quand aucun compte XPLab n'existe encore pour cet e-mail ;
 *   - ou en démonstration, avec le bouton « Créer mon profil participant ».
 * Les informations en attente sont dans $_SESSION['onboarding'] (valables 10 minutes).
 *
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

$enAttente = $_SESSION['onboarding'] ?? null;
$profilDeDemo = ($enAttente['demo'] ?? false) === true;

// Le formulaire n'est accessible que si la demande est récente et toujours autorisée.
$demandeValide = false;
if ($enAttente !== null && $enAttente['expires'] >= time()) {
    if ($profilDeDemo) {
        $demandeValide = $access->demoProfiles();
    } else {
        $demandeValide = $access->canOnboard($enAttente['email']); // domaine e-mail autorisé
    }
}
if (!$demandeValide) {
    unset($_SESSION['onboarding']);
    if ($profilDeDemo) {
        flash(tr('Le formulaire de création a expiré. Recommence depuis le portail.', 'The profile form has expired. Start again from the portal.'), 'error');
    } else {
        flash(tr('Connecte-toi avec ton compte universitaire pour créer ton profil.', 'Sign in with your university account to create your profile.'), 'error');
    }
    redirect(url());
}

// Brouillon : on garde ce qui a été saisi si l'utilisateur va lire la notice de confidentialité puis revient.
$draft = $enAttente['draft'] ?? [];
$formulaireEnvoye = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($formulaireEnvoye) {
    $action = post('action');
    if ($action !== 'onboard' && $action !== 'read-privacy') {
        fault('Action indisponible.', 'Action unavailable.');
    }

    // champs texte et longueur maximale de chacun
    $champs = ['first' => 80, 'last' => 80, 'birth' => 10, 'gender' => 12, 'glasses' => 1];
    foreach ($champs as $champ => $longueurMax) {
        $valeur = post($champ);
        if (validText($valeur, $longueurMax, false)) {
            $draft[$champ] = $valeur;
        } else {
            $draft[$champ] = '';
        }
    }

    // langues cochées : uniquement des codes de deux lettres (fr, en...)
    $languages = $_POST['languages'] ?? [];
    $draft['languages'] = [];
    if (is_array($languages)) {
        foreach ($languages as $code) {
            if (is_string($code) && preg_match('/\A[a-z]{2}\z/', $code) && !in_array($code, $draft['languages'], true)) {
                $draft['languages'][] = $code;
            }
        }
    }

    $draft['ack'] = post('ack') === '1'; // case « j'ai lu la notice de confidentialité »
    $_SESSION['onboarding']['draft'] = $draft;

    if ($action === 'read-privacy') {
        redirect(url('privacy'));
    }
    if (!$draft['ack']) {
        fault('Vérifie les informations et confirme la lecture de la notice.', 'Review your information and acknowledge the privacy notice.');
    }
    if (!is_array($languages)) {
        fault('Choisis les langues dans la liste.', 'Choose languages from the list.');
    }
}

$db = BaseDeDonnees::connect($config);
$access->useDatabase($db);

if ($formulaireEnvoye) {
    // création du compte, du rôle participant et du profil (les données sont vérifiées dans PremiereConnexion)
    $idNouveauCompte = PremiereConnexion::create($db, $enAttente['email'], post('first'), post('last'),
        post('birth'), post('gender'), post('glasses'), $languages);
    if ($profilDeDemo) {
        // cookie signé qui permet de reprendre ce profil de démo plus tard
        $access->setDemoProfileCookie($idNouveauCompte);
    }
    $access->signIn($idNouveauCompte);
    flash(tr('Ton compte participant est prêt.', 'Your participant account is ready.'));
    redirect(url('catalogue'));
}

// Affichage du formulaire
$title = tr('Créer mon profil participant', 'Create my participant profile');
$view = 'participant/premiere-connexion';
$languageOptions = $db->query('SELECT code_langue, libelle FROM Langue ORDER BY libelle')->fetchAll();
