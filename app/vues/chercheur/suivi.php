<?php
/*
 * Vue : chercheur/suivi.php
 * Onglet « Suivi et rétributions » : émargement, rétributions, stock de coupons et incidents d'un créneau.
 */
?>
<section class="panel">
    <h2><?= tr('Feuille de session', 'Session sheet') ?></h2>
    <div class="row-actions">
        <?php foreach ($planning as $slot): ?>
            <a class="utility" href="<?= h($target('attendance') . '&number=' . $slot['numero']) ?>" <?= $number === (int) $slot['numero'] ? 'aria-current="page"' : '' ?>>
                <?= h(displayDate($slot['debut']) . ' · ' . displayHours($slot['debut'], $slot['fin'])) ?>
                <?= $slot['statut'] === 'ANNULE' ? ' · ' . tr('Annulé', 'Cancelled') : '' ?>
            </a>
        <?php endforeach ?>
    </div>
    <?php if (!$selectedSlot): ?>
        <p><?= $planning ? tr('Sélectionne un créneau pour ouvrir sa feuille de suivi.', 'Select a slot to open its session sheet.')
            : tr('Aucun créneau planifié dans cette étude.', 'No slots planned in this study.') ?></p>
    <?php elseif (!$bookings): ?>
        <p><?= tr('Aucune réservation sur ce créneau.', 'No bookings for this time slot.') ?></p>
    <?php endif ?>
</section>
<?php if ($selectedSlot): ?>
    <?php $stockCount = $study['type_retribution'] === 'COUPON' ? count($researcher->stockCoupons($studyId)) : 0; ?>
    <?php
    // nombre de rétributions validées, prêtes à être émises
    $readyCount = 0;
    foreach ($bookings as $row) {
        if ($row['suivi_retribution'] === 'VALIDEE') {
            $readyCount++;
        }
    }
    ?>
    <section class="panel">
        <div class="panel-head">
            <div><h2><?= tr('Rétributions du créneau', 'Session rewards') ?></h2>
                <p><?= h($readyCount) ?> <?= tr('rétribution(s) validée(s) à traiter', 'approved reward(s) to process') ?></p></div>
            <a class="utility" href="<?= h($safeReturn . '&export=csv') ?>"><?= tr('Exporter le suivi', 'Export reward report') ?></a>
        </div>
        <?php if ($editable && $study['type_retribution'] === 'COUPON'): ?>
            <details class="profile-form">
                <summary><?= tr('Stock de bons', 'Voucher stock') ?> · <?= h($stockCount) ?> <?= tr('disponible(s)', 'available') ?></summary>
                <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="number" value="<?= h($number) ?>">
                    <label><?= tr('Codes de bons, un par ligne', 'Voucher codes, one per line') ?><textarea name="codes" rows="3" maxlength="25500" required></textarea></label>
                    <button class="button secondary" name="action" value="stock-coupons"><?= tr('Ajouter au stock', 'Add to stock') ?></button>
                </form>
            </details>
        <?php endif ?>
        <?php if ($editable && $readyCount): ?>
            <form class="row-actions" method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="number" value="<?= h($number) ?>">
                <button class="button" name="action" value="issue-rewards"><?= tr('Traiter les rétributions validées du créneau', 'Process approved rewards for this slot') ?></button>
            </form>
        <?php endif ?>
    </section>
    <?php foreach ($bookings as $row): ?>
    <section class="panel">
        <div class="panel-head">
            <h2><?= h($row['prenom'] . ' ' . $row['nom']) ?></h2>
            <?php
            if ($row['etat'] === 'ABSENT' && (int) $row['absence_excusee'] === 1) {
                $state = tr('Absent excusé', 'Excused absence');
            } elseif ($row['etat'] === 'ABSENT') {
                $state = tr('Absent', 'Absent');
            } elseif ($row['etat'] === 'PRESENT') {
                $state = tr('Présent', 'Present');
            } elseif ($row['etat'] === 'ANNULEE') {
                $state = tr('Annulée', 'Cancelled');
            } elseif ($row['validation_creneau'] === 'ATTENTE' || $row['inscription'] === 'ATTENTE') {
                $state = tr('En attente', 'Pending');
            } else {
                $state = tr('Confirmée', 'Confirmed');
            }
            ?>
            <span class="tag"><?= h($state) ?></span>
        </div>
        <?php if ($editable && $row['etat'] === 'RESERVEE' && $row['inscription'] === 'VALIDEE' && $row['validation_creneau'] === 'VALIDEE'
            && $selectedSlot['statut'] === 'OUVERT' && utcDate($selectedSlot['fin']) <= utcDate('now')): ?>
            <form class="row-actions" method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="action" value="attendance">
                <input type="hidden" name="participant" value="<?= h($row['id_participant']) ?>">
                <input type="hidden" name="number" value="<?= h($number) ?>">
                <button class="button" name="presence" value="present"><?= tr('Présent', 'Present') ?></button>
                <button class="button secondary" name="presence" value="absent"><?= tr('Absent injustifié', 'Unexcused absence') ?></button>
                <button class="button secondary" name="presence" value="excused"><?= tr('Absent excusé', 'Excused absence') ?></button>
            </form>
        <?php endif ?>
        <?php if ($row['type_retribution']): ?>
            <?php
            $stage = $row['suivi_retribution'] ?? 'TRANSMISE';
            // étapes d'une rétribution : À valider → Prête à transmettre → Transmise (ou Enregistrée pour un crédit)
            if ($stage === 'A_VALIDER') {
                $stageLabel = tr('À valider', 'Awaiting validation');
            } elseif ($stage === 'VALIDEE') {
                $stageLabel = tr('Prête à transmettre', 'Ready to issue');
            } elseif ($stage === 'ENREGISTREE') {
                $stageLabel = tr('Enregistrée, transmission à venir', 'Recorded, awaiting transfer');
            } else {
                $stageLabel = tr('Transmise', 'Issued');
            }
            ?>
            <p><?= h(rewardLabel($row['type_retribution'], (string) $row['valeur'])) ?> · <?= h($stageLabel) ?></p>
            <?php if ($editable && in_array($stage, ['A_VALIDER','VALIDEE'], true)): ?>
                <?php $reason = $researcher->rewardBlockReason($studyId, (int) $row['id_participant'], (int) $study['min_sessions']); ?>
                <?php if ($reason !== null): ?>
                    <p><?= h($reason) ?></p>
                <?php else: ?>
                <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="action" value="reward">
                    <input type="hidden" name="participant" value="<?= h($row['id_participant']) ?>">
                    <input type="hidden" name="number" value="<?= h($number) ?>">
                    <?php if ($stage === 'VALIDEE' && $row['type_retribution'] === 'COUPON'): ?>
                        <div class="fields"><label><?= tr('Code du bon (facultatif si le stock est disponible)', 'Voucher code (optional with stock)') ?><input name="code" maxlength="100"></label></div>
                    <?php elseif ($stage === 'VALIDEE'): ?>
                        <p><?= tr('La rétribution est enregistrée pour transmission à l’établissement.', 'The reward is recorded for transfer to the university.') ?></p>
                    <?php endif ?>
                    <button class="button" name="stage" value="<?= $stage === 'A_VALIDER' ? 'validate' : 'issue' ?>">
                        <?= $stage === 'A_VALIDER' ? tr('Valider l’attribution', 'Approve the reward')
                            : ($row['type_retribution'] === 'COUPON' ? tr('Transmettre la rétribution', 'Issue the reward') : tr('Enregistrer la rétribution', 'Record the reward')) ?>
                    </button>
                </form>
                <?php endif ?>
            <?php endif ?>
        <?php endif ?>
    </section>
    <?php endforeach ?>
    <section class="panel">
        <h2><?= tr('Journal des incidents', 'Incident log') ?></h2>
        <?php $incidents = $researcher->incidents($studyId, $number); ?>
        <?php if (!$incidents): ?><p><?= tr('Aucun incident signalé.', 'No incidents reported.') ?></p><?php endif ?>
        <?php foreach ($incidents as $incident): ?>
            <article class="panel-tint">
                <strong><?= h($incident['nature']) ?></strong> · <?= h(displayDate($incident['signale_le'])) ?>
                <?php if ($incident['designation']): ?> · <?= h($incident['designation']) ?><?php endif ?>
                <p class="notice-text"><?= h($incident['description']) ?></p>
            </article>
        <?php endforeach ?>
        <?php if ($editable && $selectedSlot['statut'] === 'OUVERT' && utcDate($selectedSlot['debut']) <= utcDate('now')
            && utcDate($selectedSlot['fin']) >= utcDate('now')->modify('-30 days')): ?>
            <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="number" value="<?= h($number) ?>">
                <div class="fields">
                    <label><?= tr('Type d’incident', 'Incident type') ?><select name="nature">
                        <option value="MATERIEL"><?= tr('Panne matérielle', 'Equipment failure') ?></option>
                        <option value="LOGICIEL"><?= tr('Incident logiciel', 'Software issue') ?></option>
                        <option value="ABANDON"><?= tr('Abandon de session', 'Session interruption') ?></option>
                        <option value="AUTRE"><?= tr('Autre', 'Other') ?></option>
                    </select></label>
                    <label><?= tr('Équipement impliqué (facultatif)', 'Equipment involved (optional)') ?><select name="item">
                        <option value=""><?= tr('Aucun', 'None') ?></option>
                        <?php foreach ($slotsService->equipment() as $item): ?>
                            <?php if (in_array((int) $item['id_equipement'], array_map('intval', $selectedSlot['equipment_ids']), true)): ?>
                                <option value="<?= h($item['id_equipement']) ?>"><?= h($item['designation']) ?></option>
                            <?php endif ?>
                        <?php endforeach ?>
                    </select></label>
                </div>
                <div class="fields"><label><?= tr('Description de l’incident', 'Incident description') ?><textarea name="description" maxlength="1500" required></textarea></label></div>
                <button class="button" name="action" value="incident"><?= tr('Signaler l’incident', 'Report incident') ?></button>
            </form>
        <?php elseif ($editable && $selectedSlot['statut'] === 'OUVERT' && utcDate($selectedSlot['debut']) > utcDate('now')): ?>
            <a class="utility text-link" href="<?= h($target('planning') . '&number=' . $number . '#modifier-creneau') ?>"><?= tr('Modifier ou annuler la session', 'Edit or cancel the session') ?></a>
        <?php endif ?>
    </section>
<?php endif ?>
