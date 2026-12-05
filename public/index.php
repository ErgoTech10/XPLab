<?php
/*
 * XPLab - point d'entrée unique de l'application (contrôleur frontal).
 * Toutes les pages passent par ce fichier : index.php?page=catalogue, index.php?page=researcher, etc.
 *
 * Déroulement :
 *   1. chargement du code et de la configuration
 *   2. ouverture de la session
 *   3. en-têtes HTTP de sécurité
 *   4. préparation des variables utilisées par les vues
 *   5. traitement de la requête (actions communes, puis contrôleur de la page)
 *   6. affichage de la page dans le gabarit app/vues/layout.php
 */
declare(strict_types=1);

// Le navigateur demande parfois /favicon.ico : on répond « pas de contenu » sans charger l'application.
$cheminDemande = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
if (basename($cheminDemande) === 'favicon.ico') {
    http_response_code(204);
    exit;
}


// ============================================================
// 1. Chargement du code et de la configuration
// ============================================================

// briques techniques
require __DIR__ . '/../app/systeme/fonctions.php';
require __DIR__ . '/../app/systeme/BaseDeDonnees.php';
require __DIR__ . '/../app/systeme/Journal.php';
require __DIR__ . '/../app/systeme/Acces.php';
require __DIR__ . '/../app/systeme/Preferences.php';
// modèles (logique métier)
require __DIR__ . '/../app/modeles/Documents.php';
require __DIR__ . '/../app/modeles/Notifications.php';
require __DIR__ . '/../app/modeles/PremiereConnexion.php';
require __DIR__ . '/../app/modeles/Participant.php';
require __DIR__ . '/../app/modeles/Creneaux.php';
require __DIR__ . '/../app/modeles/Chercheur.php';
require __DIR__ . '/../app/modeles/Gestionnaire.php';

// on n'affiche jamais les erreurs PHP à l'utilisateur (elles pourraient révéler des informations)
ini_set('display_errors', '0');

try {
    $config = appConfig();
} catch (Throwable) {
    error_log('XPLab : impossible de charger la configuration.');
    serviceUnavailable();
}

$access = new Acces($config);
$demo = $access->demo(); // vrai seulement pour la démonstration lancée sur le poste (comptes de test)


// ============================================================
// 2. Ouverture de la session
// ============================================================

$connexionHttps = ($_SERVER['HTTPS'] ?? '') === 'on' || $access->casConfigured();

ini_set('session.use_strict_mode', '1'); // refuse un identifiant de session inventé par le navigateur
ini_set('session.use_only_cookies', '1'); // l'identifiant de session ne passe jamais dans l'URL

if ($demo) {
    // un nom de cookie par port : plusieurs démos peuvent tourner sur le même poste
    session_name('xplab_demo_' . (int) $_SERVER['SERVER_PORT']);
} else {
    session_name('xplab_session');
}

$dossierDuSite = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
session_set_cookie_params([
    'path' => $dossierDuSite,
    'httponly' => true,                          // cookie inaccessible au JavaScript
    'secure' => $connexionHttps && !$demo,       // cookie envoyé seulement en HTTPS sur le vrai serveur
    'samesite' => 'Lax',                         // limite l'envoi du cookie depuis un autre site (CSRF)
]);

if (!@session_start()) {
    error_log('XPLab : impossible d’ouvrir la session.');
    serviceUnavailable();
}


// ============================================================
// 3. En-têtes HTTP de sécurité
// ============================================================

http_response_code(200);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');          // les pages (données personnelles) ne sont pas mises en cache
header('Referrer-Policy: no-referrer');     // on ne transmet pas l'adresse de la page aux autres sites
header('X-Content-Type-Options: nosniff');

// le lanceur de démo vérifie cet en-tête pour savoir que le portail a bien démarré
if ($demo && getenv('XPLAB_DEMO_INSTANCE') !== false) {
    header('X-XPLab-Demo: ' . getenv('XPLAB_DEMO_INSTANCE'));
}

// Politique de sécurité du contenu (CSP) : aucun script autorisé, styles / images / polices
// uniquement depuis notre serveur, et la page ne peut pas être affichée dans un cadre (iframe).
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; "
    . "form-action " . $access->formSources() . "; frame-ancestors 'none'; base-uri 'none'");


// ============================================================
// 4. Variables utilisées par les contrôleurs et les vues
// ============================================================

$page = query('page');                 // page demandée (index.php?page=...)
$studyId = positiveId(query('id'));    // identifiant de l'étude, 0 s'il est absent ou invalide

// Après un formulaire, on revient sur la même page avec les mêmes filtres.
// Pour éviter de renvoyer n'importe quoi, on ne garde que les paramètres connus de chaque page.
$parametresParPage = [
    'catalogue' => ['p', 'search', 'mode', 'location', 'from', 'to', 'reward'],
    'history' => ['p', 'q', 'state', 'status', 'date', 'from', 'to', 'start', 'end'],
    'study' => ['id', 'day', 'step'],
    'documents' => ['questionnaire', 'p'],
    'notifications' => ['p'],
    'researcher' => ['id', 'tab', 'day', 'start', 'end', 'period', 'room', 'number', 'scope', 'resource', 'q', 'sort', 'status', 'template', 'p'],
    'manager' => ['id', 'tab', 'day', 'start', 'end', 'period', 'room', 'equipment', 'researcher', 'number', 'scope', 'resource', 'q', 'sort', 'status', 'p'],
    'preferences' => [],
    'profile' => [],
    'welcome' => [],
    'privacy' => [],
    'settings' => [],
];

if (array_key_exists($page, $parametresParPage)) {
    $parametresDeRetour = [];
    foreach ($parametresParPage[$page] as $nomParametre) {
        $valeur = query($nomParametre);
        if ($valeur !== '' && strlen($valeur) <= 400) {
            $parametresDeRetour[$nomParametre] = $valeur;
        }
    }
    $safeReturn = url($page, $parametresDeRetour);
} else {
    // page inconnue : retour à l'accueil
    $safeReturn = url();
}

$title = $config['name'];          // titre de la page (onglet du navigateur)
$view = 'commun/connexion';        // vue affichée par défaut : le portail de connexion
$home = url('catalogue');          // page d'accueil de l'utilisateur connecté
$account = null;                   // rôles de l'utilisateur connecté (participant, chercheur, gestionnaire)
$profile = null;
$pageError = null;                 // message d'erreur à afficher en haut de la page
$expiredForm = false;              // vrai si le jeton CSRF du formulaire n'est plus valable
$unreadNotifications = 0;
$db = null;                        // connexion à la base (ouverte seulement quand on en a besoin)

// À la fin de chaque requête, on l'enregistre dans le journal d'activité (exigence CG003).
$acteurAuDebut = $_SESSION['uid'] ?? null;
$sessionAuDebut = $_SESSION['session_ref'] ?? null;
register_shutdown_function('journaliserLaRequete');

function journaliserLaRequete(): void
{
    global $db, $page, $acteurAuDebut, $sessionAuDebut;

    $acteur = $acteurAuDebut ?? $_SESSION['uid'] ?? null;
    $session = $sessionAuDebut ?? $_SESSION['session_ref'] ?? null;

    // on journalise les utilisateurs connectés, les retours du SSO et tous les formulaires envoyés
    if ($acteur || $page === 'cas' || $_SERVER['REQUEST_METHOD'] === 'POST') {
        $nomPage = Journal::label($page) ?? 'portail';
        $nomAction = Journal::label(post('action'));
        $codeHttp = http_response_code() ?: 200;
        Journal::event($db, 'requete', $acteur, $session, $nomPage, $nomAction, $codeHttp);
    }
}


// ============================================================
// 5. Traitement de la requête
// ============================================================
// fault() lance une DomainException : elle est attrapée plus bas pour afficher un message propre.

try {
    // --- 5.1 Utilisateur connecté : connexion à la base et contrôle de l'inactivité ---
    if (isset($_SESSION['uid'])) {
        $db = BaseDeDonnees::connect($config);
        $access->useDatabase($db);

        $dureeMaxSecondes = max(1, (int) $config['session_timeout_minutes']) * 60;
        $inactifDepuis = time() - (int) ($_SESSION['last_seen'] ?? 0);
        if ($inactifDepuis > $dureeMaxSecondes) {
            $access->signOut(true);
            flash(tr('Ta session a expiré. Reconnecte-toi.', 'Your session has expired. Please sign in again.'), 'error');
        }
    }

    // --- 5.2 Formulaire envoyé : vérification du jeton CSRF puis actions communes ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // le jeton caché dans chaque formulaire doit correspondre à celui de la session
        if (!hash_equals(csrf(), post('csrf'))) {
            http_response_code(403);
            $expiredForm = true;
            fault('Le formulaire a expiré.', 'The form has expired.');
        }
        require __DIR__ . '/../app/controleurs/actions-communes.php';
    }

    // --- 5.3 Retour du SSO de l'université ---
    if ($page === 'cas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        require __DIR__ . '/../app/controleurs/connexion-cas.php';
    }

    // --- 5.4 Choix du contrôleur ---
    $connecte = isset($_SESSION['uid']);

    if ($page === 'privacy' && !$connecte && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // la notice de confidentialité est consultable sans être connecté
        $view = 'commun/confidentialite';
        $title = tr('Confidentialité', 'Privacy');
    } elseif ($page === 'welcome' && !$connecte) {
        // création du profil lors de la première connexion
        require __DIR__ . '/../app/controleurs/premiere-connexion.php';
    } elseif ($connecte) {
        $_SESSION['last_seen'] = time();
        if (!isset($_SESSION['session_ref'])) {
            $_SESSION['session_ref'] = bin2hex(random_bytes(16));
        }
        $actor = $_SESSION['uid'];

        // on relit les rôles en base à chaque requête (un rôle retiré prend effet tout de suite)
        $account = BaseDeDonnees::account($db, $actor);
        $aUnRole = $account !== null && ($account['participant'] || $account['researcher'] || $account['manager']);
        if (!$aUnRole) {
            $access->signOut();
            flash(tr('Aucun des trois espaces XPLab n’est attribué à ce compte.', 'This account has no assigned XPLab workspace.'), 'error');
            redirect(url());
        }

        // page d'accueil selon le rôle
        if ($account['participant']) {
            $home = url('catalogue');
        } elseif ($account['researcher']) {
            $home = url('researcher');
        } else {
            $home = url('manager');
        }
        if ($page === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            redirect($home);
        }

        $unreadNotifications = Notifications::unread($db, $actor);

        // chaque contrôleur vérifie lui-même que l'utilisateur a le bon rôle (sinon erreur 403)
        switch ($page) {
            case 'researcher':
                require __DIR__ . '/../app/controleurs/chercheur.php';
                break;
            case 'manager':
                require __DIR__ . '/../app/controleurs/gestionnaire.php';
                break;
            case 'notifications':
                require __DIR__ . '/../app/controleurs/notifications.php';
                break;
            case 'document':
                require __DIR__ . '/../app/controleurs/documents.php';
                break;
            case 'justification':
                require __DIR__ . '/../app/controleurs/justificatif.php';
                break;
            case 'settings':
                require __DIR__ . '/../app/controleurs/parametres.php';
                break;
            case 'preferences':
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    Preferences::save($db, $actor, post('locale'), post('theme'));
                    flash(tr('Préférences enregistrées.', 'Preferences saved.'));
                    redirect($safeReturn);
                }
                $view = 'commun/preferences';
                $title = tr('Préférences', 'Preferences');
                break;
            case 'privacy':
                $view = 'commun/confidentialite';
                $title = tr('Confidentialité', 'Privacy');
                break;
            default:
                // toutes les autres pages (catalogue, study, history, profile, documents) : espace participant
                require __DIR__ . '/../app/controleurs/participant.php';
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // formulaire envoyé sans être connecté
        http_response_code(403);
        fault('Connecte-toi pour effectuer cette action.', 'Sign in to perform this action.');
    } elseif ($page !== '') {
        // page interne demandée sans être connecté : retour au portail
        redirect(url());
    }
} catch (DomainException $erreur) {
    // erreur « normale » (formulaire invalide, accès refusé...) : on affiche son message
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && http_response_code() === 200) {
        // après un formulaire, on revient sur la page avec le message en haut
        flash($erreur->getMessage(), 'error');
        redirect($safeReturn);
    }
    $pageError = $erreur->getMessage();
    $view = $account === null ? 'commun/connexion' : 'commun/message';
} catch (PDOException $erreur) {
    // code 45000 : refus volontaire d'une de nos procédures stockées (SIGNAL dans le SQL)
    if ($erreur->getCode() === '45000' && $account !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
        flash(tr('Cette opération a été refusée. Vérifie l’état de la candidature ou du créneau.',
            'This request was refused. Check the status of the application or time slot.'), 'error');
        redirect($safeReturn);
    }
    // autre erreur SQL : on ne montre pas le détail (il pourrait contenir des informations sensibles)
    if ($demo) {
        error_log($erreur->getMessage());
    }
    $access->audit('erreur_base', $_SESSION['uid'] ?? null);
    http_response_code(503);
    $pageError = tr('La base de données est temporairement indisponible.', 'The database is temporarily unavailable.');
    $view = $account === null ? 'commun/connexion' : 'commun/message';
} catch (Throwable $erreur) {
    // erreur inattendue (bug) : message générique
    if ($demo) {
        error_log($erreur->getMessage());
    }
    $access->audit('erreur_application', $_SESSION['uid'] ?? null);
    http_response_code(500);
    $pageError = tr('Cette action est temporairement indisponible.', 'This action is temporarily unavailable.');
    $view = $account === null ? 'commun/connexion' : 'commun/message';
}


// ============================================================
// 6. Affichage
// ============================================================

// message temporaire (« Profil enregistré », erreur...) affiché une seule fois
$noticeFlash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require __DIR__ . '/../app/vues/layout.php';
