<?php
/*
 * Vue : participant/historique.php
 * « Mes réservations » : historique des séances, états, rétributions et annulation.
 */
?>
<?php $dateFilters = count(array_filter([$filters['from'], $filters['to']])); ?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('L’état de tes inscriptions et les rétributions attribuées.', 'The status of your bookings and any rewards you have received.') ?></p>
</section>
<section aria-labelledby="history-filters">
    <h2 id="history-filters" class="sr-only"><?= tr('Filtrer l’historique', 'Filter booking history') ?></h2>
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="history">
            <label><?= tr('État de l’inscription', 'Registration status') ?>
                <select name="status">
                    <option value=""><?= tr('Tous', 'All') ?></option>
                    <?php foreach (['ATTENTE', 'VALIDEE', 'REFUSEE', 'ANNULEE'] as $status): ?>
                        <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h(businessLabel($status)) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <div class="row-actions">
            <button class="button"><?= tr('Filtrer', 'Filter') ?></button>
            <?php if (array_filter($filters)): ?><a class="button secondary" href="<?= h(url('history')) ?>"><?= tr('Réinitialiser', 'Reset') ?></a><?php endif ?>
        </div>
        <details class="more-filters" <?= $dateFilters ? 'open' : '' ?>>
            <summary><?= icon('filter') ?><?= tr('Filtrer par dates', 'Filter by dates') ?>
                <?php if ($dateFilters): ?><span class="filter-count"><?= h($dateFilters) ?><span class="sr-only"> <?= tr('actif(s)', 'active') ?></span></span><?php endif ?>
                <?= icon('chevron-down', 'chevron') ?></summary>
            <div class="fields">
                <label><?= tr('Du', 'From') ?><input type="date" name="from" value="<?= h($filters['from']) ?>"></label>
                <label><?= tr('Au', 'To') ?><input type="date" name="to" value="<?= h($filters['to']) ?>"></label>
            </div>
        </details>
    </form>
</section>
<?php if (!$history): ?>
    <p class="panel empty"><?= array_filter($filters) ? tr('Aucune réservation ne correspond à ces filtres.', 'No bookings match these filters.') : tr('Tu n’as aucune réservation pour le moment.', 'You have no bookings yet.') ?>
        <a href="<?= h(url('catalogue')) ?>"><?= tr('Parcourir les expérimentations', 'Browse experiments') ?></a></p>
<?php else: ?>
    <div class="panel table-panel" role="region" tabindex="0" aria-label="<?= h($title) ?>">
        <table>
            <thead><tr><th scope="col"><?= tr('Étude', 'Study') ?></th><th scope="col"><?= tr('Créneau', 'Time slot') ?></th><th scope="col"><?= tr('État', 'Status') ?></th><th scope="col"><?= tr('Rétribution', 'Reward') ?></th><th scope="col"><?= tr('Action', 'Action') ?></th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <th scope="row"><?= h($row['titre']) ?></th>
                    <td>
                        <?php if ($row['debut']): ?>
                            <strong><?= h(displayDate($row['debut'])) ?></strong>
                            <small><?= h(displayHours($row['debut'], $row['fin'])) ?> · <?= h($row['salle'] ?? tr('À distance', 'Online')) ?></small>
                            <?php if ($row['statut'] === 'VALIDEE' && $row['validation_creneau'] === 'VALIDEE' && $row['etat'] === 'RESERVEE'
                                && $row['slot_status'] === 'OUVERT' && $row['lien_virtuel'] !== null && Documents::isHttpsLink($row['lien_virtuel'])): ?>
                                <a href="<?= h($row['lien_virtuel']) ?>" rel="noreferrer"><?= tr('Rejoindre la séance', 'Join the session') ?></a>
                            <?php endif ?>
                        <?php else: ?>-<?php endif ?>
                    </td>
                    <td>
                        <?php
                        // état affiché : cas particuliers d'abord, sinon le libellé général
                        if ($row['slot_status'] === 'SUSPENDU' && $row['etat'] === 'RESERVEE') {
                            $label = tr('Séance suspendue', 'Session suspended');
                        } elseif ($row['statut'] !== 'REFUSEE' && $row['validation_creneau'] === 'REFUSEE') {
                            $label = tr('Créneau refusé', 'Time slot declined');
                        } elseif ($row['slot_status'] === 'OUVERT' && $row['etat'] === 'RESERVEE' && $row['statut'] === 'VALIDEE'
                            && $row['validation_creneau'] === 'ATTENTE') {
                            $label = tr('Créneau en attente', 'Time slot pending');
                        } elseif ($row['etat'] === 'ABSENT' && (int) $row['absence_excusee'] === 1) {
                            $label = tr('Absence excusée', 'Excused absence');
                        } else {
                            $label = statusLabel($row);
                        }
                        ?>
                        <span class="tag"><?= h($label) ?></span>
                        <?php if ($row['ressource_indisponible']): ?>
                            <small><?= tr('Une ressource est indisponible. L’organisation de la séance est à confirmer.', 'A resource is unavailable. Session arrangements need confirmation.') ?></small>
                        <?php endif ?>
                        <?php if ($row['statut'] === 'REFUSEE' && $row['motif_decision']): ?><small><?= h($row['motif_decision']) ?></small><?php endif ?>
                        <?php if ($row['slot_status'] === 'ANNULE' && $row['motif_annulation']): ?><small><?= h($row['motif_annulation']) ?></small><?php endif ?>
                    </td>
                    <td>
                        <?php if ($row['type_retribution']): ?>
                            <?= h(rewardLabel($row['type_retribution'], (string) $row['valeur'])) ?>
                            <?php if ($row['reward_status'] === null || $row['reward_status'] === 'TRANSMISE'): ?>
                                <small><?= tr('Attribuée le', 'Issued on') ?> <?= h(displayDate($row['attribue_le'])) ?></small>
                                <?php if ($row['code_coupon']): ?><strong><?= h($row['code_coupon']) ?></strong><?php endif ?>
                            <?php elseif ($row['reward_status'] === 'ENREGISTREE'): ?><small><?= tr('Enregistrée, transmission à venir', 'Recorded, awaiting transfer') ?></small>
                            <?php else: ?><small><?= tr('En cours de traitement', 'Being processed') ?></small><?php endif ?>
                        <?php elseif ($row['reward_status']): ?><?= tr('En cours de traitement', 'Being processed') ?>
                        <?php else: ?>-<?php endif ?>
                    </td>
                    <td>
                        <?php if ((int) $row['annulable'] === 1): ?>
                            <details>
                                <summary><?= tr('Annuler', 'Cancel') ?><span class="sr-only"> - <?= h($row['titre'] . ' ' . displayDate($row['debut'])) ?></span></summary>
                                <form method="post" action="<?= h(url('history')) ?>">
                                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                                    <input type="hidden" name="study" value="<?= h($row['id_experimentation']) ?>">
                                    <input type="hidden" name="number" value="<?= h($row['numero']) ?>">
                                    <button class="button secondary" name="action" value="cancel"><?= tr('Confirmer l’annulation', 'Confirm cancellation') ?></button>
                                </form>
                            </details>
                        <?php else: ?>-<?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>
