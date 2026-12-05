<?php
/*
 * Vue : chercheur/statistiques.php
 * Onglet « Statistiques » : indicateurs de l'étude ou d'un créneau (calculés dans app/controleurs/chercheur.php).
 */
?>
<section class="panel">
    <h2><?= tr('Rapport de l’étude', 'Study report') ?></h2>
    <div class="row-actions">
        <a class="utility" href="<?= h($target('stats')) ?>" <?= !$number ? 'aria-current="page"' : '' ?>><?= tr('Toute l’étude', 'Whole study') ?></a>
        <?php foreach ($planning as $slot): ?>
            <a class="utility" href="<?= h($target('stats') . '&number=' . $slot['numero']) ?>" <?= $number === (int) $slot['numero'] ? 'aria-current="page"' : '' ?>>
                <?= h(displayDate($slot['debut']) . ' · ' . displayHours($slot['debut'], $slot['fin'])) ?>
            </a>
        <?php endforeach ?>
    </div>
</section>
<div class="metrics">
    <?php foreach ($entries as [$label, $value]): ?>
        <div class="panel">
            <span><?= h($label) ?></span><strong><?= h($value) ?></strong>
            <?php if (str_ends_with((string) $value, '%')): ?>
                <meter min="0" max="100" value="<?= h(rtrim($value, '%')) ?>" aria-label="<?= h($label) ?>"><?= h($value) ?></meter>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>
<div class="row-actions">
    <a class="utility" href="<?= h($safeReturn . '&export=csv') ?>"><?= tr('Exporter CSV', 'Export CSV') ?></a>
    <a class="utility" href="<?= h($safeReturn . '&export=json') ?>"><?= tr('Exporter JSON', 'Export JSON') ?></a>
</div>
