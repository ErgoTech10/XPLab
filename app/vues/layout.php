<?php
/*
 * Vue : layout.php
 * Gabarit commun à toutes les pages : <head>, menu latéral selon le rôle, barre du haut (langue, thème, déconnexion), messages, puis la vue $view, et le pied de page.
 */
require_once __DIR__ . '/commun/icones.php';
// couleur d'accent de l'espace affiché : vert d'eau (participant), indigo (chercheur), ambre (gestionnaire).
$space = null;
if ($account) {
    // l'espace est donné par le dossier de la vue ; pour une page commune, on prend le rôle principal du compte
    if (str_starts_with($view, 'chercheur/')) {
        $space = 'chercheur';
    } elseif (str_starts_with($view, 'gestionnaire/')) {
        $space = 'gestionnaire';
    } elseif (str_starts_with($view, 'participant/')) {
        $space = 'participant';
    } elseif ($account['participant']) {
        $space = 'participant';
    } elseif ($account['researcher']) {
        $space = 'chercheur';
    } else {
        $space = 'gestionnaire';
    }
}
$spaceLabels = [
    'participant' => tr('Espace participant', 'Participant area'),
    'chercheur' => tr('Espace chercheur', 'Researcher area'),
    'gestionnaire' => tr('Espace gestionnaire', 'Lab manager area'),
];
$navLink = static function (bool $current, string $href, string $iconName, string $label): string {
    return '<a ' . ($current ? 'aria-current="page" ' : '') . 'href="' . h($href) . '">' . icon($iconName) . '<span>' . $label . '</span></a>';
};
$darkTheme = ($_SESSION['theme'] ?? 'light') === 'dark';
?>
<!doctype html>
<html lang="<?= h($_SESSION['lang'] ?? 'fr') ?>" data-theme="<?= h($_SESSION['theme'] ?? 'light') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?><?= $title === $config['name'] ? '' : ' | ' . h($config['name']) ?></title>
    <link rel="icon" href="assets/img/xplab-icone.svg?v=2" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php foreach (['chercheur', 'gestionnaire', 'participant'] as $module): ?>
        <?php if (is_file(__DIR__ . '/../../public/assets/css/' . $module . '.css')): ?>
            <link rel="stylesheet" href="assets/css/<?= h($module) ?>.css">
        <?php endif ?>
    <?php endforeach ?>
</head>
<body class="<?= $account ? 'app space-' . h($space) : 'landing' ?>">
<a class="skip-link" href="#contenu"><?= tr('Aller au contenu', 'Skip to content') ?></a>
<?php if ($account): ?>
    <aside class="sidebar">
        <a class="wordmark" href="<?= h($home) ?>">
            <img src="assets/img/xplab-icone.svg" alt="" width="32" height="32">
            <span class="brand-name">XP<span>Lab</span></span>
            <span class="sr-only"> - <?= tr('accueil', 'home') ?></span>
        </a>
        <nav aria-label="<?= tr('Navigation principale', 'Main navigation') ?>">
            <?php if ($account['participant']): ?>
                <?= $navLink(in_array($view, ['participant/catalogue', 'participant/etude'], true), url('catalogue'), 'flask', tr('Expérimentations', 'Experiments')) ?>
                <?= $navLink($view === 'participant/historique', url('history'), 'calendar', tr('Mes réservations', 'My bookings')) ?>
                <?= $navLink($view === 'participant/profil', url('profile'), 'user', tr('Mon profil', 'My profile')) ?>
                <?= $navLink($page === 'documents', url('documents'), 'file', tr('Documents et questionnaires', 'Documents and surveys')) ?>
            <?php endif ?>
            <?php if ($account['researcher']): ?>
                <?= $navLink($page === 'researcher' && !in_array(query('tab'), ['directory', 'resources', 'reports'], true), url('researcher'), 'flask', tr('Mes expérimentations', 'My experiments')) ?>
                <?= $navLink($page === 'researcher' && query('tab') === 'directory', url('researcher', ['tab' => 'directory']), 'users', tr('Participants', 'Participants')) ?>
                <?= $navLink($page === 'researcher' && query('tab') === 'resources', url('researcher', ['tab' => 'resources']), 'package', tr('Ressources', 'Resources')) ?>
                <?= $navLink($page === 'researcher' && query('tab') === 'reports', url('researcher', ['tab' => 'reports']), 'chart', tr('Analyses', 'Reports')) ?>
            <?php endif ?>
            <?php if ($account['manager']): ?>
                <?= $navLink($view === 'gestionnaire/espace', url('manager'), 'building', tr('Ressources du laboratoire', 'Laboratory resources')) ?>
                <?= $navLink($view === 'gestionnaire/parametres-application', url('settings'), 'sliders', tr('Paramètres de l’application', 'Application settings')) ?>
            <?php endif ?>
            <div class="sidebar-divider" aria-hidden="true"></div>
            <a <?= $view === 'commun/notifications' ? 'aria-current="page"' : '' ?> href="<?= h(url('notifications')) ?>">
                <?= icon('bell') ?><span><?= tr('Notifications', 'Notifications') ?></span>
                <?php if ($unreadNotifications): ?><small class="nav-count"><?= h($unreadNotifications) ?><span class="sr-only"> <?= tr('non lues', 'unread') ?></span></small><?php endif ?>
            </a>
            <?= $navLink($view === 'commun/preferences', url('preferences'), 'settings', tr('Préférences', 'Preferences')) ?>
        </nav>
    </aside>
<?php endif ?>
<div class="workspace">
    <header class="topbar">
        <div class="topbar-identity">
            <a class="topbar-brand" href="<?= h($account ? $home : url()) ?>">
                <img class="lab-logo" src="assets/img/logo-lium.png" alt="" width="94" height="46">
                <strong>Le Mans Université • LIUM</strong>
                <span class="sr-only"> - <?= tr('accueil', 'home') ?></span>
            </a>
            <?php if ($account): ?>
                <span class="space-chip"><?= $spaceLabels[$space] ?></span>
            <?php endif ?>
        </div>
        <div class="top-actions">
            <form method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <button class="utility" name="action" value="lang" aria-label="<?= tr('EN - Passer en anglais', 'FR - Switch to French') ?>"><?= icon('globe') ?><?= tr('EN', 'FR') ?></button>
            </form>
            <form method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <button class="utility" name="action" value="theme"><?= icon($darkTheme ? 'sun' : 'moon') ?><?= $darkTheme ? tr('Clair', 'Light') : tr('Sombre', 'Dark') ?></button>
            </form>
            <?php if ($account): ?>
                <form method="post" action="<?= h(url()) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <button class="utility signout" name="action" value="logout"><?= icon('logout') ?><?= tr('Déconnexion', 'Sign out') ?></button>
                </form>
            <?php endif ?>
        </div>
    </header>
    <main id="contenu" tabindex="-1" class="<?= $view === 'commun/connexion' ? 'portal-main' : 'main' ?>">
        <?php if ($noticeFlash): ?>
            <p class="feedback <?= $noticeFlash[0] === 'error' ? 'error' : 'success' ?>" role="<?= $noticeFlash[0] === 'error' ? 'alert' : 'status' ?>"><?= h($noticeFlash[1]) ?></p>
        <?php endif ?>
        <?php if ($pageError): ?>
            <p class="feedback error" role="alert">
                <?= h($pageError) ?>
                <?php if ($expiredForm): ?><a href="<?= h($safeReturn) ?>"><?= tr('Ouvrir une nouvelle page', 'Open a fresh page') ?></a><?php endif ?>
            </p>
        <?php endif ?>
        <?php require __DIR__ . '/' . $view . '.php'; ?>
    </main>
    <footer class="footer">
        <span>LIUM (EA 4029) · Le Mans Université</span>
        <?php if ($view !== 'participant/premiere-connexion'): ?>
            <a href="<?= h(url('privacy')) ?>"><?= tr('Confidentialité', 'Privacy') ?></a>
        <?php endif ?>
    </footer>
</div>
</body>
</html>
