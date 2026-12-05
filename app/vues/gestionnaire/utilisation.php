<?php
/*
 * Vue : gestionnaire/utilisation.php
 * Onglet « Utilisation » : taux d'utilisation des salles et du matériel, horaires d'ouverture, export CSV.
 */
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2><?= tr('Rapport d’utilisation', 'Usage report') ?></h2>
            <p><?= tr('Part des heures disponibles réservées, calculée d’après les horaires du laboratoire et les états enregistrés pour chaque ressource.',
                'Share of available hours booked, based on the laboratory schedule and each resource’s recorded status.') ?></p>
        </div>
        <a class="button secondary" href="<?= h(url('manager', ['tab' => 'usage', 'start' => $first->format('Y-m-d'), 'end' => $last->format('Y-m-d'),
            'resource' => $scope . ($resource ? ':' . $resource : ''), 'export' => 'csv'])) ?>"><?= tr('Exporter en CSV', 'Export CSV') ?></a>
    </div>
    <form class="manager-filters" method="get" action="index.php">
        <input type="hidden" name="page" value="manager">
        <input type="hidden" name="tab" value="usage">
        <label><?= tr('Du', 'From') ?><input type="date" name="start" value="<?= h($first->format('Y-m-d')) ?>" required></label>
        <label><?= tr('Au', 'To') ?><input type="date" name="end" value="<?= h($last->format('Y-m-d')) ?>" required></label>
        <label><?= tr('Ressource', 'Resource') ?>
            <select name="resource">
                <option value="room" <?= $scope === 'room' && !$resource ? 'selected' : '' ?>><?= tr('Toutes les salles', 'All rooms') ?></option>
                <option value="equipment" <?= $scope === 'equipment' && !$resource ? 'selected' : '' ?>><?= tr('Tous les équipements', 'All equipment') ?></option>
                <optgroup label="<?= tr('Salles', 'Rooms') ?>">
                    <?php foreach ($rooms as $row): ?>
                        <option value="room:<?= h($row['id_salle']) ?>" <?= $scope === 'room' && $resource === (int) $row['id_salle'] ? 'selected' : '' ?>><?= h($row['nom']) ?></option>
                    <?php endforeach ?>
                </optgroup>
                <optgroup label="<?= tr('Équipements', 'Equipment') ?>">
                    <?php foreach ($equipment as $row): ?>
                        <option value="equipment:<?= h($row['id_equipement']) ?>" <?= $scope === 'equipment' && $resource === (int) $row['id_equipement'] ? 'selected' : '' ?>><?= h($row['designation'] . ' · ' . $row['reference']) ?></option>
                    <?php endforeach ?>
                </optgroup>
            </select>
        </label>
        <button class="button"><?= tr('Calculer', 'Calculate') ?></button>
    </form>
</section>
<section class="panel table-panel" tabindex="0" aria-label="<?= tr('Taux d’utilisation des ressources', 'Resource usage rates') ?>">
    <table>
        <thead><tr><th scope="col"><?= tr('Ressource', 'Resource') ?></th><th scope="col"><?= tr('Heures occupées', 'Booked hours') ?></th>
            <th scope="col"><?= tr('Heures ouvrables', 'Opening hours') ?></th><th scope="col"><?= tr('Utilisation', 'Usage') ?></th>
            <th scope="col"><?= tr('Inactivité', 'Inactivity') ?></th></tr></thead>
        <tbody>
        <?php foreach ($usage as $row): ?>
            <tr><th scope="row"><?= h($row['nom']) ?></th><td><?= h((string) $row['heures']) ?></td><td><?= h((string) $row['ouvrables']) ?></td>
                <td>
                    <?php if ($row['taux'] === null): ?>-<?php else: ?>
                        <meter min="0" max="100" value="<?= h((string) min(100, $row['taux'])) ?>" aria-label="<?= h($row['nom']) ?>"></meter>
                        <?= h((string) $row['taux']) ?> %
                    <?php endif ?>
                </td>
                <td><?= $row['inactivite'] === null ? '-' : h((string) $row['inactivite']) . ' %' ?></td>
            </tr>
        <?php endforeach ?>
        <?php if (!$usage): ?><tr><td colspan="5"><?= tr('Aucune ressource pour ces critères.', 'No resources match these criteria.') ?></td></tr><?php endif ?>
        </tbody>
    </table>
</section>
<details class="add-toggle">
    <summary><?= icon('settings') ?><?= tr('Horaires d’ouverture du laboratoire', 'Laboratory opening hours') ?></summary>
    <section class="panel" aria-label="<?= tr('Horaires d’ouverture du laboratoire', 'Laboratory opening hours') ?>">
        <form class="profile-form hours-form" method="post" action="<?= h(url('manager', ['tab' => 'usage', 'start' => $first->format('Y-m-d'),
            'end' => $last->format('Y-m-d'), 'resource' => $scope . ($resource ? ':' . $resource : '')])) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <?php $opening = $manager->openingHours(); ?>
            <p><?= tr('Ces horaires servent au calcul du taux d’utilisation. Heure de Paris ; laisse les deux champs vides si le laboratoire est fermé ce jour-là.',
                'These hours are used to compute the usage rate. Paris time; leave both fields blank if the laboratory is closed on that day.') ?></p>
            <?php foreach (explode(' ', tr('Lundi Mardi Mercredi Jeudi Vendredi Samedi Dimanche', 'Monday Tuesday Wednesday Thursday Friday Saturday Sunday')) as $index => $weekday): ?>
                <?php $dayIndex = $index + 1; ?>
                <fieldset class="hours-row">
                    <legend><?= h($weekday) ?></legend>
                    <label><?= tr('Ouverture', 'Opening') ?><input type="time" name="hours[<?= h($dayIndex) ?>][start]" value="<?= h(substr($opening[$dayIndex]['ouverture'] ?? '', 0, 5)) ?>"></label>
                    <label><?= tr('Fermeture', 'Closing') ?><input type="time" name="hours[<?= h($dayIndex) ?>][end]" value="<?= h(substr($opening[$dayIndex]['fermeture'] ?? '', 0, 5)) ?>"></label>
                </fieldset>
            <?php endforeach ?>
            <div><button class="button secondary" name="action" value="opening-hours"><?= tr('Enregistrer les horaires', 'Save opening hours') ?></button></div>
        </form>
    </section>
</details>
