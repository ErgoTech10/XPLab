<?php
/*
 * Vue : chercheur/ressources.php
 * Salles et matériel du laboratoire, avec les créneaux déjà prévus pour un jour donné.
 */
?>
<section class="panel">
    <h2><?= tr('Disponibilité des ressources', 'Resource availability') ?></h2>
    <form class="profile-form" method="get" action="index.php">
        <input type="hidden" name="page" value="researcher">
        <input type="hidden" name="tab" value="resources">
        <div class="fields">
            <label><?= tr('Date du planning', 'Schedule date') ?><input type="date" name="date" value="<?= h($resourceDate) ?>" required></label>
        </div>
        <button class="button"><?= tr('Afficher les occupations', 'Show bookings') ?></button>
    </form>
    <div class="planning-grid">
        <?php foreach ($slotsService->rooms() as $room): ?>
            <article class="panel-tint">
                <h3><?= h($room['nom']) ?></h3>
                <p><?= h($room['capacite']) ?> <?= tr('places', 'seats') ?> · <?= h(businessLabel($room['etat'])) ?></p>
                <?php
                // créneaux déjà prévus dans CETTE salle ce jour-là
                $roomBookings = [];
                foreach ($occupied as $period) {
                    if ((int) $period['id_salle'] === (int) $room['id_salle']) {
                        $roomBookings[] = $period;
                    }
                }
                ?>
                <?php if ($roomBookings): ?>
                    <ul>
                        <?php foreach ($roomBookings as $period): ?>
                            <li><?= h(displayDate($period['debut']) . ' · ' . displayHours($period['debut'], $period['fin'])) ?></li>
                        <?php endforeach ?>
                    </ul>
                <?php elseif ($room['etat'] === 'DISPONIBLE'): ?>
                    <p><?= tr('Aucune occupation planifiée à cette date.', 'No bookings scheduled for this date.') ?></p>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    </div>
</section>
<section class="panel">
    <h2><?= tr('Matériel du laboratoire', 'Laboratory equipment') ?></h2>
    <?php $items = $slotsService->equipment(); ?>
    <?php if (!$items): ?><p><?= tr('Aucun équipement répertorié.', 'No equipment listed.') ?></p><?php endif ?>
    <ul>
        <?php foreach ($items as $item): ?>
            <li><?= h($item['designation'] . ' · ' . $item['reference']) ?> <span class="tag"><?= h(businessLabel($item['etat'])) ?></span></li>
        <?php endforeach ?>
    </ul>
</section>
<section class="panel">
    <h2><?= tr('Demander une réservation pour une étude', 'Request a booking for a study') ?></h2>
    <div class="row-actions">
        <?php foreach ($owned as $row): ?>
            <?php if ($row['statut'] !== 'ARCHIVEE' && $row['modalite'] === 'PRESENTIEL'): ?>
                <a class="utility" href="<?= h(url('researcher', ['id' => $row['id_experimentation'], 'tab' => 'planning']) . '#modifier-creneau') ?>"><?= h($row['titre']) ?></a>
            <?php endif ?>
        <?php endforeach ?>
    </div>
    <div class="row-actions"><a class="button secondary" href="<?= h($target('new')) ?>"><?= icon('plus') ?><?= $labels['new'] ?></a></div>
</section>
