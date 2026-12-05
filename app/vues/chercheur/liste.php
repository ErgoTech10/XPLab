<?php
/* Vue « Mes études » du chercheur : chiffres clés, recherche et liste des études (tableau sur grand écran, fiches sur mobile). */
$nombreEtudesOuvertes = 0;
foreach ($owned as $etude) {
    if ($etude['statut'] === 'OUVERTE') {
        $nombreEtudesOuvertes++;
    }
}
?>
<div class="metrics researcher-overview">
    <div class="panel"><span><?= tr('Études ouvertes', 'Open studies') ?></span><strong><?= $nombreEtudesOuvertes ?></strong></div>
    <div class="panel"><span><?= tr('Candidatures', 'Applications') ?></span><strong><?= h((int) array_sum(array_column($owned, 'candidatures'))) ?></strong></div>
    <div class="panel"><span><?= tr('Présences validées', 'Attendance confirmed') ?></span><strong><?= h((int) array_sum(array_column($owned, 'presences'))) ?></strong></div>
</div>
<section aria-labelledby="study-search">
    <h2 id="study-search" class="sr-only"><?= tr('Rechercher une étude', 'Find a study') ?></h2>
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="researcher">
        <label><?= tr('Titre ou identifiant', 'Title or identifier') ?><input type="search" name="q" value="<?= h($term) ?>"></label>
        <div class="row-actions">
            <button class="button"><?= icon('search') ?><?= tr('Rechercher', 'Search') ?></button>
            <?php if ($term !== '' || $filter !== ''): ?><a class="button secondary" href="<?= h(url('researcher')) ?>"><?= tr('Effacer les filtres', 'Clear filters') ?></a><?php endif ?>
        </div>
        <details class="more-filters" <?= $filter !== '' ? 'open' : '' ?>>
            <summary><?= icon('filter') ?><?= tr('Plus de filtres et exports', 'More filters and exports') ?>
                <?php if ($filter !== ''): ?><span class="filter-count">1<span class="sr-only"> <?= tr('actif', 'active') ?></span></span><?php endif ?>
                <?= icon('chevron-down', 'chevron') ?></summary>
            <div class="fields">
                <label><?= tr('État', 'Status') ?>
                    <select name="status">
                        <option value=""><?= tr('Tous les états', 'All statuses') ?></option>
                        <?php foreach (['BROUILLON','OUVERTE','ARCHIVEE'] as $status): ?>
                            <option value="<?= h($status) ?>" <?= $status === $filter ? 'selected' : '' ?>><?= h(businessLabel($status)) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="row-actions">
                    <?php foreach (['csv','json'] as $export): ?>
                        <a class="utility" href="<?= h(url('researcher', ['q' => $term, 'status' => $filter, 'export' => $export])) ?>"><?= tr('Exporter', 'Export') ?> <?= strtoupper($export) ?></a>
                    <?php endforeach ?>
                </div>
            </div>
        </details>
    </form>
</section>
<?php if (!$listed): ?>
    <p class="panel empty"><?= tr('Aucune expérimentation ne correspond.', 'No experiments match.') ?></p>
<?php else: ?>
    <?php $pageStudies = array_slice($listed, ($currentPage - 1) * 12, 12); ?>
    <section class="panel table-panel researcher-study-table" tabindex="0" aria-label="<?= h($title) ?>">
        <table>
            <thead><tr>
                <th scope="col"><?= tr('Expérimentation', 'Experiment') ?></th><th scope="col"><?= tr('État', 'Status') ?></th>
                <th scope="col"><?= tr('Période', 'Date range') ?></th><th scope="col"><?= tr('Candidatures', 'Applications') ?></th>
                <th scope="col"><?= tr('Présences / absences', 'Present / absent') ?></th><th scope="col"><?= tr('Actions', 'Actions') ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($pageStudies as $row): ?>
                    <tr>
                        <th scope="row"><?= h($row['titre']) ?> <small class="tag">#<?= h($row['id_experimentation']) ?></small></th>
                        <td><span class="tag"><?= h(businessLabel($row['statut'])) ?></span></td>
                        <td><?= h($row['date_debut'] . ' / ' . $row['date_fin']) ?></td>
                        <td><a href="<?= h(url('researcher', ['id' => $row['id_experimentation'], 'tab' => 'applications'])) ?>"><?= h($row['candidatures']) ?> <?= tr('à consulter', 'to review') ?><span class="sr-only"> - <?= h($row['titre']) ?></span></a></td>
                        <td><?= h($row['presences'] . ' / ' . $row['absences']) ?></td>
                        <td><a class="utility" href="<?= h(url('researcher', ['id' => $row['id_experimentation'], 'tab' => 'settings'])) ?>"><?= tr('Détails', 'Details') ?><span class="sr-only"> - <?= h($row['titre']) ?></span></a></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
    <ul class="researcher-study-cards" role="list" aria-label="<?= h($title) ?>">
        <?php foreach ($pageStudies as $row): ?>
            <?php $id = (int) $row['id_experimentation']; ?>
            <li class="panel">
                <div class="panel-head">
                    <h2><?= h($row['titre']) ?></h2>
                    <span class="tag"><?= h(businessLabel($row['statut'])) ?></span>
                </div>
                <dl class="facts">
                    <div><dt><?= tr('Période', 'Date range') ?></dt><dd><?= h($row['date_debut'] . ' / ' . $row['date_fin']) ?></dd></div>
                    <div><dt><?= tr('Candidatures', 'Applications') ?></dt><dd><?= h($row['candidatures']) ?></dd></div>
                    <div><dt><?= tr('Présences / absences', 'Present / absent') ?></dt><dd><?= h($row['presences'] . ' / ' . $row['absences']) ?></dd></div>
                </dl>
                <div class="row-actions">
                    <a class="utility" href="<?= h(url('researcher', ['id' => $id, 'tab' => 'applications'])) ?>"><?= tr('Candidatures', 'Applications') ?><span class="sr-only"> - <?= h($row['titre']) ?></span></a>
                    <a class="utility" href="<?= h(url('researcher', ['id' => $id, 'tab' => 'settings'])) ?>"><?= tr('Détails', 'Details') ?><span class="sr-only"> - <?= h($row['titre']) ?></span></a>
                </div>
            </li>
        <?php endforeach ?>
    </ul>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="<?= tr('Pages des expérimentations', 'Experiment pages') ?>">
            <?php foreach (range(1, $pages) as $index): ?>
                <a class="utility" <?= $currentPage === $index ? 'aria-current="page"' : '' ?> href="<?= h(url('researcher', ['q' => $term, 'status' => $filter, 'p' => $index])) ?>"><?= $index ?></a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>
<?php endif ?>
