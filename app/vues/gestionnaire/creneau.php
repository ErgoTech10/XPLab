<?php
/*
 * Vue : gestionnaire/creneau.php
 * Détail d'un créneau (déplacer, changer le matériel, annuler) ou proposition d'un nouveau créneau à un chercheur.
 */
?>
<?php $isNew = $tab === 'new-slot'; ?>
<a class="text-link manager-back" href="<?= h(url('manager', ['tab' => 'planning'] + $filters)) ?>"><?= tr('Retour au planning', 'Back to schedule') ?></a>
<?php if (!$isNew && $slot['statut'] !== 'SUSPENDU' && ($slot['statut'] !== 'OUVERT' || $slot['debut'] <= gmdate('Y-m-d H:i:s'))): ?>
    <section class="panel">
        <h2><?= h($study['titre']) ?></h2>
        <p><?= h(displayDate($slot['debut'])) ?> · <?= h(displayHours($slot['debut'], $slot['fin'])) ?></p>
        <p><?= tr('État', 'Status') ?> <span class="tag"><?= h(businessLabel($slot['statut'])) ?></span></p>
    </section>
<?php else: ?>
    <section class="panel manager-edit">
        <h2><?= $isNew ? tr('Proposer un créneau au chercheur', 'Propose a slot to the researcher') : h($study['titre']) ?></h2>
        <?php if ($isNew): ?><p><?= tr('La plage sera réservable lorsque l’étude sera publiée, après l’accord du chercheur et ta validation.', 'Participants can book this slot once the researcher has approved, you have confirmed it and the study is published.') ?></p><?php endif ?>
        <form class="manager-form" method="post" action="<?= h($destination) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <?php if ($isNew): ?>
                <label><?= tr('Étude du laboratoire', 'Laboratory experiment') ?><select name="study" required>
                    <option value=""><?= tr('Choisir une expérimentation', 'Choose an experiment') ?></option>
                    <?php foreach ($studyList as $entry): ?><option value="<?= h($entry['id_experimentation']) ?>"><?= h($entry['titre']) ?> · <?= h($entry['chercheur']) ?></option><?php endforeach ?>
                </select></label>
            <?php endif ?>
            <div class="manager-filters">
                <label><?= tr('Salle', 'Room') ?><select name="room_id" required>
                    <option value=""><?= tr('Choisir une salle', 'Choose a room') ?></option>
                    <?php foreach ($rooms as $space): ?>
                        <?php if ($space['etat'] !== 'DISPONIBLE'): continue; endif ?>
                        <option value="<?= h($space['id_salle']) ?>" <?= (int) ($slot['id_salle'] ?? 0) === (int) $space['id_salle'] ? 'selected' : '' ?>>
                            <?= h($space['nom']) ?> · <?= h($space['capacite']) ?> <?= (int) $space['capacite'] === 1 ? tr('place', 'seat') : tr('places', 'seats') ?>
                        </option>
                    <?php endforeach ?>
                </select></label>
                <label><?= tr('Début (heure de Paris)', 'Start (Paris time)') ?><input type="datetime-local" name="start" value="<?= $slot ? h(parisDate($slot['debut'])->format('Y-m-d\TH:i')) : '' ?>" required></label>
                <label><?= tr('Fin (heure de Paris)', 'End (Paris time)') ?><input type="datetime-local" name="end" value="<?= $slot ? h(parisDate($slot['fin'])->format('Y-m-d\TH:i')) : '' ?>" required></label>
                <label><?= tr('Nombre de places', 'Number of places') ?><input type="number" name="capacity" min="1" value="<?= h($slot['places'] ?? '') ?>" required></label>
            </div>
            <fieldset class="manager-equipment">
                <legend><?= tr('Matériel requis', 'Equipment needed') ?></legend>
                <?php foreach ($equipment as $item): ?>
                    <?php $chosen = in_array((int) $item['id_equipement'], $slot['equipment_ids'] ?? [], true); ?>
                    <?php if ($item['etat'] !== 'DISPONIBLE' && !$chosen): continue; endif ?>
                    <label class="check">
                        <input type="checkbox" name="equipment[]" value="<?= h($item['id_equipement']) ?>" <?= $chosen ? 'checked' : '' ?>>
                        <?= h($item['designation'] . ' · ' . $item['reference']) ?>
                        <?php if ($item['etat'] !== 'DISPONIBLE'): ?><small><?= h(businessLabel($item['etat'])) ?></small><?php endif ?>
                    </label>
                <?php endforeach ?>
                <?php if (!$equipment): ?><p><?= tr('Aucun équipement référencé.', 'No registered equipment.') ?></p><?php endif ?>
            </fieldset>
            <?php if ($isNew): ?><label><?= tr('Note pour le chercheur (facultatif)', 'Note for the researcher (optional)') ?><textarea name="note" maxlength="500" rows="3"></textarea></label><?php endif ?>
            <div class="row-actions">
                <button class="button" name="action" value="<?= $isNew ? 'propose-slot' : 'edit-slot' ?>"><?= $isNew ? tr('Demander l’accord', 'Request approval') : tr('Enregistrer le créneau', 'Save slot') ?></button>
                <a class="button secondary" href="<?= h(url('manager', ['tab' => 'planning'] + $filters)) ?>"><?= tr('Retour au planning', 'Back to schedule') ?></a>
            </div>
        </form>
        <?php if (!$isNew): ?>
            <details class="manager-details">
                <summary><?= tr('Annuler le créneau', 'Cancel slot') ?></summary>
                <form class="manager-form" method="post" action="<?= h($destination) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <label><?= tr('Motif (obligatoire en cas de réservations)', 'Reason (required if participants have booked)') ?><textarea name="note" maxlength="250" rows="2"></textarea></label>
                    <label class="check"><input type="checkbox" name="confirm" value="1" required><?= tr('Je confirme l’annulation des rendez-vous de ce créneau.', 'I confirm the cancellation of all bookings for this slot.') ?></label>
                    <div><button class="button secondary" name="action" value="cancel-slot"><?= tr('Confirmer l’annulation', 'Confirm cancellation') ?></button></div>
                </form>
            </details>
        <?php endif ?>
    </section>
<?php endif ?>
