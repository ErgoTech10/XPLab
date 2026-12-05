<?php
/*
 * Vue : chercheur/analyses.php
 * Bilan de toutes les études du chercheur, avec export CSV ou JSON.
 */
?>
<section class="panel">
    <h2><?= tr('Rapports par étude', 'Study reports') ?></h2>
    <?php if (!$owned): ?><p><?= tr('Aucune étude à analyser.', 'No studies to analyse.') ?></p><?php endif ?>
    <div class="planning-grid">
        <?php foreach ($owned as $row): ?>
            <article class="panel-tint">
                <h3><?= h($row['titre']) ?></h3>
                <p><?= h($row['candidatures']) ?> <?= tr('candidature(s)', 'application(s)') ?> ·
                    <?= h($row['presences']) ?> <?= tr('présence(s)', 'attendance(s)') ?></p>
                <a class="text-link" href="<?= h(url('researcher', ['id' => $row['id_experimentation'], 'tab' => 'stats'])) ?>"><?= tr('Ouvrir le rapport', 'Open report') ?><span class="sr-only"> - <?= h($row['titre']) ?></span> <?= icon('arrow-right') ?></a>
            </article>
        <?php endforeach ?>
    </div>
    <div class="row-actions">
        <?php foreach (['csv','json'] as $export): ?>
            <a class="utility" href="<?= h($target('reports') . '&export=' . $export) ?>"><?= tr('Exporter tous les rapports', 'Export all reports') ?> <?= strtoupper($export) ?></a>
        <?php endforeach ?>
    </div>
</section>
