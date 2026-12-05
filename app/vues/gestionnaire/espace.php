<?php
/*
 * Vue : gestionnaire/espace.php
 * Cadre de l'espace gestionnaire : titre, onglets, puis la vue de l'onglet demandé ($tab).
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= h($labName) ?></p>
</section>
<nav class="manager-tabs" aria-label="<?= tr('Navigation de l’espace gestionnaire', 'Lab manager navigation') ?>">
    <?php foreach ($tabs as $key => $label): ?>
        <a class="utility" <?= ($key === $tab || ($key === 'planning' && in_array($tab, ['slot', 'new-slot'], true))) ? 'aria-current="page"' : '' ?>
            href="<?= h(url('manager', ['tab' => $key] + ($key === 'planning' ? $filters : []))) ?>"><?= h($label) ?></a>
    <?php endforeach ?>
</nav>

<?php
// chaque onglet (paramètre "tab" de l'URL) correspond à une vue de ce dossier.
$vuesOnglets = [
    'slot' => 'creneau',
    'new-slot' => 'creneau',
    'rooms' => 'ressources',
    'equipment' => 'ressources',
    'requests' => 'demandes',
    'studies' => 'etudes',
    'usage' => 'utilisation',
];
$vueDeLOnglet = $vuesOnglets[$tab] ?? 'planning';
require __DIR__ . '/' . $vueDeLOnglet . '.php';
?>
