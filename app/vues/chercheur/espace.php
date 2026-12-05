<?php
/*
 * Vue : chercheur/espace.php
 * Cadre de l'espace chercheur : titre, fil d'Ariane, onglets de l'étude, puis la vue de l'onglet demandé ($tab).
 */
$labels = [
    'settings' => tr('Paramètres et documents', 'Settings and documents'),
    'planning' => tr('Planning et créneaux', 'Schedule and time slots'),
    'applications' => tr('Inscriptions et profils', 'Applications and profiles'),
    'attendance' => tr('Suivi et rétributions', 'Attendance and rewards'),
    'stats' => tr('Statistiques', 'Statistics'),
    'messages' => tr('Messages', 'Messages'),
    'list' => tr('Mes expérimentations', 'My experiments'),
    'new' => tr('Nouvelle expérimentation', 'New experiment'),
    'directory' => tr('Répertoire participants', 'Participant directory'),
    'resources' => tr('Ressources et matériel', 'Rooms and equipment'),
    'reports' => tr('Analyses et métriques', 'Analytics and metrics'),
];
$editable = $study && $study['statut'] !== 'ARCHIVEE';
?>
<?php if ($tab !== 'list'): ?>
<nav class="breadcrumbs" aria-label="<?= tr('Fil d’Ariane', 'Breadcrumb') ?>">
    <a href="<?= h(url('researcher')) ?>"><?= $labels['list'] ?></a><span aria-hidden="true"> / </span><?= $labels[$tab] ?>
</nav>
<?php endif ?>
<section class="banner">
    <h1><?= h($study['titre'] ?? $labels[$tab]) ?></h1>
    <?php if ($study): ?>
        <p><?= h(businessLabel($study['statut'])) ?></p>
    <?php elseif ($tab === 'list'): ?>
        <p><?= tr('Candidatures, présences et rétributions des études dont tu es responsable.', 'Applications, attendance and rewards for your studies.') ?></p>
        <a class="button" href="<?= h($target('new')) ?>"><?= icon('plus') ?><?= $labels['new'] ?></a>
    <?php endif ?>
</section>
<?php if ($study): ?>
<nav class="row-actions breadcrumbs" aria-label="<?= tr('Gestion de l’étude', 'Study management') ?>">
    <?php foreach ($availableTabs as $item): ?>
        <a class="utility" href="<?= h($target($item)) ?>" <?= $tab === $item ? 'aria-current="page"' : '' ?>><?= $labels[$item] ?></a>
    <?php endforeach ?>
</nav>
<?php endif ?>
<?php
// chaque onglet (paramètre "tab" de l'URL) correspond à une vue de ce dossier.
$vuesOnglets = [
    'settings' => 'parametres', 'planning' => 'planning', 'applications' => 'candidatures',
    'attendance' => 'suivi', 'stats' => 'statistiques', 'messages' => 'messages', 'list' => 'liste',
    'new' => 'nouvelle', 'directory' => 'annuaire', 'resources' => 'ressources', 'reports' => 'analyses',
];
require __DIR__ . '/' . $vuesOnglets[$tab] . '.php';
?>
