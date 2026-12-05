<?php
/*
 * Actions disponibles sur toutes les pages (formulaires envoyés en POST) :
 *   - lang         : passer du français à l'anglais (ou l'inverse)
 *   - theme        : passer du thème clair au thème sombre (ou l'inverse)
 *   - logout       : se déconnecter
 *   - login        : se connecter avec le SSO de l'université (CAS)
 *   - demo         : ouvrir un compte de test (seulement en démonstration locale)
 *   - demo-profile : créer son propre profil participant de test
 *   - demo-resume  : reprendre ce profil après une déconnexion
 *
 * Ce fichier est inclus par public/index.php : il utilise donc ses variables
 * ($config, $access, $db, $demo, $safeReturn).
 * Chaque action se termine par une redirection : le reste de index.php n'est alors pas exécuté.
 */
declare(strict_types=1);

$action = post('action');

// --- Changer de langue ---
if ($action === 'lang') {
    // tr() renvoie le premier texte en français, le second en anglais :
    // si on est en français on passe en 'en', sinon en 'fr'.
    $nouvelleLangue = tr('en', 'fr');
    $themeActuel = $_SESSION['theme'] ?? 'light';
    if (isset($_SESSION['uid'])) {
        // utilisateur connecté : on enregistre son choix en base
        Preferences::save($db, $_SESSION['uid'], $nouvelleLangue, $themeActuel);
    } else {
        $_SESSION['lang'] = $nouvelleLangue;
    }
    redirect($safeReturn);
}

// --- Changer de thème ---
if ($action === 'theme') {
    $themeActuel = $_SESSION['theme'] ?? 'light';
    if ($themeActuel === 'light') {
        $nouveauTheme = 'dark';
    } else {
        $nouveauTheme = 'light';
    }
    if (isset($_SESSION['uid'])) {
        Preferences::save($db, $_SESSION['uid'], $_SESSION['lang'] ?? 'fr', $nouveauTheme);
    } else {
        $_SESSION['theme'] = $nouveauTheme;
    }
    redirect($safeReturn);
}

// --- Déconnexion ---
if ($action === 'logout') {
    $access->signOut();
    redirect(url());
}

// --- Connexion par le SSO de l'université ---
if ($action === 'login') {
    if ($access->casConfigured()) {
        if ($db === null) {
            $db = BaseDeDonnees::connect($config);
        }
        $access->useDatabase($db);
        // protection contre la force brute : bloque l'adresse IP après trop d'essais
        Journal::throttleLogin($db, (int) $config['login_attempt_limit']);
    }
    // redirige vers la page de connexion de l'université (ou affiche une erreur si le CAS n'est pas configuré)
    $access->start();
}

// --- Démonstration : créer ou reprendre son propre profil participant ---
if ($action === 'demo-profile' || $action === 'demo-resume') {
    if (!$access->demoProfiles()) {
        http_response_code(403);
        fault('Accès indisponible.', 'Access unavailable.');
    }

    if ($action === 'demo-profile') {
        // on prépare un compte de test avec une adresse e-mail aléatoire,
        // puis on envoie l'utilisateur sur le formulaire de première connexion
        $access->signOut();
        $_SESSION['onboarding'] = [
            'demo' => true,
            'email' => 'profil-' . bin2hex(random_bytes(16)) . '@xplab.example',
            'prenom' => '',
            'nom' => '',
            'expires' => time() + 600, // 10 minutes pour remplir le formulaire
        ];
        redirect(url('welcome'));
    }

    // demo-resume : on retrouve le profil grâce au cookie signé déposé à sa création
    $idProfil = $access->demoProfileId();
    if ($db === null) {
        $db = BaseDeDonnees::connect($config);
    }
    $access->useDatabase($db);

    $compte = null;
    if ($idProfil > 0) {
        $compte = BaseDeDonnees::account($db, $idProfil);
    }
    // le profil doit encore exister et être uniquement participant
    $profilValide = $compte !== null && $compte['participant'] && !$compte['researcher'] && !$compte['manager'];
    if (!$profilValide) {
        $access->setDemoProfileCookie(null);
        fault('Le profil de démonstration n’est plus disponible. Tu peux en créer un depuis le portail.',
            'The demo profile is no longer available. You can create one from the portal.');
    }

    $access->signOut();
    $access->signIn($idProfil);
    Preferences::load($db, $idProfil);
    redirect(url('catalogue'));
}

// --- Démonstration : ouvrir un des trois comptes de test ---
if ($action === 'demo') {
    // ces comptes ne fonctionnent qu'en démonstration locale (voir Acces::demo())
    if (!$demo) {
        http_response_code(403);
        fault('Accès indisponible.', 'Access unavailable.');
    }
    if ($db === null) {
        $db = BaseDeDonnees::connect($config);
    }
    $access->useDatabase($db);

    // adresse e-mail du compte de test correspondant au bouton cliqué
    $comptesDeTest = [
        '' => 'participant01@xplab.example',
        'participant' => 'participant01@xplab.example',
        'researcher' => 'chercheur01@xplab.example',
        'manager' => 'gestionnaire01@xplab.example',
    ];
    $role = post('role');
    $email = $comptesDeTest[$role] ?? '';

    $idUtilisateur = BaseDeDonnees::activeUser($db, $email);
    if (!$idUtilisateur) {
        fault('Le compte de démonstration est introuvable.', 'The demo account is unavailable.');
    }
    $access->signIn($idUtilisateur);
    Preferences::load($db, $idUtilisateur);
    redirect(url());
}

// Autre action : elle sera traitée par le contrôleur de la page demandée.
