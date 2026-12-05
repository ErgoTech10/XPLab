<?php
/*
 * Vue : gestionnaire/planning.php
 * Onglet « Planning » : créneaux du laboratoire en vue jour, semaine ou mois, avec filtres et plages libres.
 */
?>
<div class="metrics">
    <div class="panel"><span><?= tr('Salles du laboratoire', 'Laboratory rooms') ?></span><strong><?= count($rooms) ?></strong></div>
    <div class="panel"><span><?= tr('Unités de matériel', 'Equipment units') ?></span><strong><?= h((int) array_sum(array_column($equipment, 'quantite'))) ?></strong></div>
    <div class="panel"><span><?= tr('Créneaux sur la période', 'Slots in this period') ?></span><strong><?= count($calendar) ?></strong></div>
</div>

<section class="panel schedule">
    <div class="panel-head">
        <div>
            <h2><?= tr('Calendrier du laboratoire', 'Laboratory calendar') ?></h2>
            <p><?= tr('Heure locale de Paris', 'Paris local time') ?></p>
        </div>
        <a class="button" href="<?= h(url('manager', ['tab' => 'new-slot'] + $filters)) ?>"><?= tr('Réserver une ressource', 'Book a resource') ?></a>
    </div>
    <?php $extraFilters = count(array_filter([$room, $equipmentFilter, $researcher])); ?>
    <form class="filter-bar planning-filters" method="get" action="index.php">
        <input type="hidden" name="page" value="manager">
        <input type="hidden" name="tab" value="planning">
        <label><?= tr('Date', 'Date') ?><input type="date" name="day" value="<?= h($day->format('Y-m-d')) ?>" required></label>
        <label><?= tr('Vue', 'View') ?>
            <select name="period">
                <?php foreach (['day' => tr('Jour', 'Day'), 'week' => tr('Semaine', 'Week'), 'month' => tr('Mois', 'Month')] as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $period === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <div class="row-actions"><button class="button secondary"><?= tr('Afficher', 'Show') ?></button></div>
        <details class="more-filters" <?= $extraFilters ? 'open' : '' ?>>
            <summary><?= icon('filter') ?><?= tr('Filtrer par salle, équipement ou chercheur', 'Filter by room, equipment or researcher') ?>
                <?php if ($extraFilters): ?><span class="filter-count"><?= h($extraFilters) ?><span class="sr-only"> <?= tr('actif(s)', 'active') ?></span></span><?php endif ?>
                <?= icon('chevron-down', 'chevron') ?></summary>
        <div class="fields">
        <label><?= tr('Lieu', 'Location') ?>
            <select name="room"><option value=""><?= tr('Toutes les salles', 'All rooms') ?></option>
                <?php foreach ($rooms as $space): ?>
                    <option value="<?= h($space['id_salle']) ?>" <?= $room === (int) $space['id_salle'] ? 'selected' : '' ?>><?= h($space['nom']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= tr('Équipement', 'Equipment') ?>
            <select name="equipment"><option value=""><?= tr('Tous les équipements', 'All equipment') ?></option>
                <?php foreach ($equipment as $item): ?>
                    <option value="<?= h($item['id_equipement']) ?>" <?= $equipmentFilter === (int) $item['id_equipement'] ? 'selected' : '' ?>><?= h($item['designation'] . ' · ' . $item['reference']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= tr('Chercheur', 'Researcher') ?>
            <select name="researcher"><option value=""><?= tr('Tous', 'All') ?></option>
                <?php foreach ($staff as $person): ?>
                    <option value="<?= h($person['id_utilisateur']) ?>" <?= $researcher === (int) $person['id_utilisateur'] ? 'selected' : '' ?>><?= h($person['prenom'] . ' ' . $person['nom']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        </div>
        </details>
    </form>
    <nav class="manager-calendar-nav" aria-label="<?= tr('Périodes du planning', 'Schedule periods') ?>">
        <a class="utility" aria-label="<?= tr('Période précédente', 'Previous period') ?>" href="<?= h(url('manager', ['tab' => 'planning', 'day' => $previous->format('Y-m-d')] + $filters)) ?>">‹</a>
        <strong><time datetime="<?= h($first->format('Y-m-d')) ?>"><?= h($first->format(tr('d/m/Y', 'd M Y'))) ?></time>
            <?php if ($first != $last): ?> <?= tr('au', 'to') ?> <time datetime="<?= h($last->format('Y-m-d')) ?>"><?= h($last->format(tr('d/m/Y', 'd M Y'))) ?></time><?php endif ?>
        </strong>
        <a class="utility" aria-label="<?= tr('Période suivante', 'Next period') ?>" href="<?= h(url('manager', ['tab' => 'planning', 'day' => $after->format('Y-m-d')] + $filters)) ?>">›</a>
        <a class="text-link" href="<?= h(url('manager', ['tab' => 'planning', 'day' => $today->format('Y-m-d')] + $filters)) ?>"><?= tr('Aujourd’hui', 'Today') ?></a>
    </nav>

    <?php $weekday = explode(' ', tr('Lundi Mardi Mercredi Jeudi Vendredi Samedi Dimanche', 'Monday Tuesday Wednesday Thursday Friday Saturday Sunday')); ?>
    <div class="manager-calendar manager-calendar-<?= h($period) ?><?= $period === 'month' ? ' month-start-' . h($first->format('N')) : '' ?>">
        <?php $todayKey = $today->format('Y-m-d'); ?>
        <?php foreach ($days as $dateKey => $events): ?>
            <?php $date = Gestionnaire::date($dateKey); ?>
            <section class="manager-day<?= $events ? '' : ' is-empty' ?><?= $dateKey === $todayKey ? ' is-today' : '' ?>">
                <h3><a href="<?= h(url('manager', ['tab' => 'planning', 'day' => $dateKey, 'period' => 'day'] + $filters)) ?>" <?= $dateKey === $todayKey ? 'aria-current="date"' : '' ?>>
                    <?= h($weekday[(int) $date->format('N') - 1]) ?> <time datetime="<?= h($dateKey) ?>"><?= h($date->format(tr('d/m', 'd M'))) ?></time>
                </a><?php if ($dateKey === $todayKey): ?> <span class="today-label"><?= tr('aujourd’hui', 'today') ?></span><?php endif ?></h3>
                <?php if (!$events): ?>
                    <p class="manager-empty"><?= tr('Aucun créneau', 'No slots') ?></p>
                <?php endif ?>
                <?php foreach ($events as $event): ?>
                    <article class="manager-event <?= $event['statut'] === 'ANNULE' ? 'cancelled' : '' ?>">
                        <strong class="event-time"><?= h(displayHours($event['debut'], $event['fin'])) ?></strong>
                        <h4><a title="<?= h($event['titre']) ?>" href="<?= h(url('manager', [
                            'tab' => $event['id_salle'] === null ? 'studies' : 'slot', 'id' => $event['id_experimentation'],
                            'number' => $event['numero'],
                        ] + $filters)) ?>"><?= h($event['titre']) ?></a></h4>
                        <p class="event-meta"><?= h($event['nom_salle'] ?? tr('À distance', 'Remote')) ?> · <?= h($event['chercheur']) ?></p>
                        <?php if ($event['materiel']): ?><p class="event-meta"><?= h($event['materiel']) ?></p><?php endif ?>
                        <?php if ($event['statut'] !== 'OUVERT'): ?><span class="tag"><?= h(businessLabel($event['statut'])) ?></span><?php endif ?>
                        <?php if ($event['ressource_indisponible']): ?><p class="event-alert"><strong><?= tr('Ressource indisponible', 'Resource unavailable') ?></strong></p><?php endif ?>
                    </article>
                <?php endforeach ?>
            </section>
        <?php endforeach ?>
    </div>

    <?php if ($period === 'day'): ?>
        <?php foreach ([[tr('Plages libres dans les salles', 'Available room hours'), $availableRooms],
            [tr('Plages libres des équipements', 'Available equipment hours'), $availableUnits]] as [$freeTitle, $resources]): ?>
            <details class="manager-details">
                <summary><?= h($freeTitle) ?></summary>
                <?php if (!$resources): ?><p><?= tr('Aucune ressource disponible pendant les horaires d’ouverture.', 'No resource available during opening hours.') ?></p><?php endif ?>
                <?php foreach ($resources as $resourceRow): ?>
                    <p><strong><?= h($resourceRow['nom']) ?></strong> · <?= h($resourceRow['plages'] ? implode(' · ', $resourceRow['plages']) : tr('Aucune plage libre', 'No available slots')) ?></p>
                <?php endforeach ?>
            </details>
        <?php endforeach ?>
    <?php endif ?>
</section>
