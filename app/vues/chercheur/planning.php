<?php
/*
 * Vue : chercheur/planning.php
 * Onglet « Planning et créneaux » : créneaux de l'étude, création ou demande de salle, propositions du gestionnaire.
 */
?>
<?php $requests = $slotsService->requests($studyId); ?>
<section class="panel">
    <h2><?= tr('Créneaux de l’étude', 'Study time slots') ?></h2>
    <?php if (!$planning): ?><p><?= tr('Aucun créneau planifié.', 'No planned time slots.') ?></p><?php endif ?>
    <div class="planning-grid">
        <?php foreach ($planning as $slot): ?>
        <article class="panel-tint">
            <strong><?= h(displayDate($slot['debut']) . ' · ' . displayHours($slot['debut'], $slot['fin'])) ?></strong>
            <h3><?= h($slot['salle'] ?? tr('À distance', 'Online')) ?></h3>
            <p><?= h($slot['reservees']) ?> / <?= h($slot['places']) ?> <?= tr('places réservées', 'seats booked') ?></p>
            <?php if ($slot['statut'] !== 'OUVERT'): ?><p class="tag"><?= h(businessLabel($slot['statut'])) ?></p><?php endif ?>
            <?php if ($slot['ressource_indisponible']): ?>
                <p><strong><?= tr('Ressource indisponible', 'Resource unavailable') ?></strong></p>
            <?php endif ?>
            <?php if ($slot['motif_annulation']): ?><p><?= h($slot['motif_annulation']) ?></p><?php endif ?>
            <div class="row-actions">
                <a class="utility" href="<?= h($target('attendance') . '&number=' . $slot['numero']) ?>"><?= tr('Feuille de session', 'Session sheet') ?><span class="sr-only"> - <?= h(displayDate($slot['debut']) . ' ' . displayHours($slot['debut'], $slot['fin'])) ?></span></a>
                <?php if ($editable && ($slot['statut'] === 'SUSPENDU' || ($slot['statut'] === 'OUVERT' && utcDate($slot['debut']) > utcDate('now')))): ?>
                    <a class="utility" href="<?= h($target('planning') . '&number=' . $slot['numero'] . '#modifier-creneau') ?>"><?= tr('Modifier', 'Edit') ?><span class="sr-only"> - <?= h(displayDate($slot['debut']) . ' ' . displayHours($slot['debut'], $slot['fin'])) ?></span></a>
                <?php endif ?>
            </div>
        </article>
        <?php endforeach ?>
    </div>
</section>
<?php if ($editable): ?>
<section class="panel" id="modifier-creneau">
    <h2><?= $selectedSlot ? tr('Modifier le créneau', 'Edit time slot') : tr('Planifier un créneau', 'Schedule a time slot') ?></h2>
    <p><?= tr('Les horaires sont saisis en heure de Paris.', 'Enter times in the Paris time zone.') ?>
        <?php if ($study['duree_minutes']): ?><?= tr('Durée prévue', 'Planned duration') ?> <?= h($study['duree_minutes']) ?> min.<?php endif ?>
    </p>
    <?php if ($selectedSlot && $selectedSlot['statut'] !== 'SUSPENDU' && ($selectedSlot['statut'] !== 'OUVERT' || utcDate($selectedSlot['debut']) <= utcDate('now'))): ?>
        <p><?= tr('Ce créneau est passé ou annulé.', 'This slot has started or has been cancelled.') ?></p>
        <a class="text-link" href="<?= h($target('planning')) ?>"><?= tr('Planifier un autre créneau', 'Schedule another time slot') ?></a>
    <?php else: ?>
        <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <?php if ($selectedSlot): ?><input type="hidden" name="number" value="<?= h($number) ?>"><?php endif ?>
            <div class="fields">
                <label><?= tr('Début', 'Start') ?><input type="datetime-local" name="start"
                    value="<?= $selectedSlot ? h(parisDate($selectedSlot['debut'])->format('Y-m-d\TH:i')) : '' ?>" required></label>
                <label><?= tr('Fin', 'End') ?><input type="datetime-local" name="end"
                    value="<?= $selectedSlot ? h(parisDate($selectedSlot['fin'])->format('Y-m-d\TH:i')) : '' ?>" required></label>
                <label><?= tr('Nombre de places', 'Number of seats') ?><input type="number" name="places" min="1" max="100000" value="<?= h($selectedSlot['places'] ?? '') ?>" required></label>
                <?php if ($study['modalite'] === 'DISTANCIEL'): ?>
                    <label><?= tr('Lien de visioconférence HTTPS', 'HTTPS meeting link') ?><input type="url" name="virtual" maxlength="250" value="<?= h($selectedSlot['lien_virtuel'] ?? '') ?>" required></label>
                <?php else: ?>
                    <label><?= tr('Salle', 'Room') ?><select name="room" required>
                        <option value=""><?= tr('Choisir une salle', 'Select a room') ?></option>
                        <?php foreach ($slotsService->rooms() as $room): ?>
                            <option value="<?= h($room['id_salle']) ?>" <?= (int) $room['id_salle'] === (int) ($selectedSlot['id_salle'] ?? 0) ? 'selected' : '' ?>>
                                <?= h($room['nom']) ?> · <?= h($room['capacite']) ?> <?= tr('places', 'seats') ?> · <?= h(businessLabel($room['etat'])) ?>
                            </option>
                        <?php endforeach ?>
                    </select></label>
                <?php endif ?>
            </div>
            <?php if ($study['modalite'] === 'PRESENTIEL'): ?>
                <fieldset>
                    <legend><?= tr('Équipements associés', 'Associated equipment') ?></legend>
                    <?php $availableItems = $slotsService->equipment(); ?>
                    <?php if (!$availableItems): ?><p><?= tr('Aucun équipement dans ce laboratoire.', 'No equipment in this laboratory.') ?></p><?php endif ?>
                    <?php foreach ($availableItems as $item): ?>
                        <label class="check">
                            <input type="checkbox" name="equipment[]" value="<?= h($item['id_equipement']) ?>" <?= in_array((int) $item['id_equipement'], array_map('intval', $selectedSlot['equipment_ids'] ?? []), true) ? 'checked' : '' ?>>
                            <?= h($item['designation'] . ' · ' . $item['reference']) ?> · <?= h(businessLabel($item['etat'])) ?>
                        </label>
                    <?php endforeach ?>
                </fieldset>
                <?php if (!$selectedSlot): ?>
                    <div class="fields"><label><?= tr('Note au gestionnaire (facultatif)', 'Note to lab manager (optional)') ?><input name="note" maxlength="250"></label></div>
                <?php endif ?>
            <?php endif ?>
            <div class="row-actions">
                <?php $roomRequest = !$selectedSlot && $study['modalite'] === 'PRESENTIEL'; ?>
                <button class="button" name="action" value="<?= $selectedSlot ? 'editSlot' : ($roomRequest ? 'proposeSlot' : 'createSlot') ?>"><?= $selectedSlot
                    ? tr('Enregistrer le créneau', 'Save time slot') : ($roomRequest
                        ? tr('Demander la validation du gestionnaire', 'Request lab manager approval')
                        : tr('Créer le créneau', 'Create time slot')) ?></button>
                <?php if ($selectedSlot): ?><a class="utility" href="<?= h($target('planning')) ?>"><?= tr('Annuler la modification', 'Discard changes') ?></a><?php endif ?>
            </div>
        </form>
        <?php if ($selectedSlot): ?>
        <details class="profile-form">
            <summary><?= tr('Annuler la session', 'Cancel the session') ?></summary>
            <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="number" value="<?= h($number) ?>">
                <div class="fields"><label><?= tr('Motif communiqué aux inscrits', 'Reason shown to participants') ?><input name="reason" maxlength="250"></label></div>
                <label class="check"><input type="checkbox" name="confirmed" value="1" required><?= tr('Je confirme l’annulation de la session.', 'I confirm cancellation of the session.') ?></label>
                <button class="button secondary" name="action" value="cancelSlot"><?= tr('Confirmer l’annulation', 'Confirm cancellation') ?></button>
            </form>
        </details>
        <?php endif ?>
    <?php endif ?>
</section>
<?php endif ?>
<?php if ($requests): ?>
<section class="panel">
    <h2><?= tr('Demandes de réservation', 'Booking requests') ?></h2>
    <div class="planning-grid">
        <?php foreach ($requests as $request): ?>
            <article class="panel-tint">
                <strong><?= h(displayDate($request['debut']) . ' · ' . displayHours($request['debut'], $request['fin'])) ?></strong>
                <p><?= h($request['salle'] ?? $request['nom_salle'] ?? '') ?></p>
                <p class="tag"><?= h(businessLabel($request['statut'])) ?></p>
                <?php if ($request['note_technique'] ?? null): ?><p><?= h($request['note_technique']) ?></p><?php endif ?>
                <?php if ($editable && $request['statut'] === 'ATTENTE'): ?>
                    <form class="row-actions" method="post" action="<?= h($safeReturn) ?>">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="proposal" value="<?= h($request['id_proposition']) ?>">
                        <?php if (!$request['accord_le']): ?><button class="button" name="action" value="agree"><?= tr('Donner mon accord', 'Give my approval') ?></button><?php endif ?>
                        <button class="button secondary" name="action" value="withdraw"><?= tr('Retirer la demande', 'Withdraw request') ?></button>
                    </form>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    </div>
</section>
<?php endif ?>
