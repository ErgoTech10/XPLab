<?php
/*
 * Vue : gestionnaire/demandes.php
 * Onglet « Demandes de créneaux » : propositions des chercheurs à valider ou refuser.
 */
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2><?= tr('Accords et validations', 'Agreements and approvals') ?></h2>
            <p><?= tr('Vérifie l’accord du chercheur et confirme le créneau après contrôle des salles et du matériel.',
                'Review the researcher’s agreement and confirm the slot after checking rooms and equipment.') ?></p>
        </div>
        <a class="button" href="<?= h(url('manager', ['tab' => 'new-slot'] + $filters)) ?>"><?= tr('Proposer un créneau', 'Propose a slot') ?></a>
    </div>
</section>
<?php if (!$requests): ?>
    <p class="panel empty"><?= tr('Le laboratoire n’a reçu aucune demande.', 'The laboratory has received no requests.') ?></p>
<?php endif ?>
<?php $inventory = array_column($equipment, 'designation', 'id_equipement'); ?>
<?php foreach ($requests as $item): ?>
    <article class="panel manager-request">
        <div class="panel-head">
            <h2><?= h($item['titre']) ?></h2>
            <span class="tag"><?= h($item['statut'] === 'ATTENTE' && $item['accord_le'] === null
                ? tr('Accord chercheur attendu', 'Awaiting researcher agreement') : businessLabel($item['statut'])) ?></span>
        </div>
        <p><?= h(displayDate($item['debut'])) ?> · <?= h(displayHours($item['debut'], $item['fin'])) ?> · <?= h($item['salle']) ?> · <?= h($item['chercheur']) ?> · <?= h($item['places']) ?> <?= tr('place(s)', 'seat(s)') ?></p>
        <?php
        // noms du matériel demandé (« Équipement retiré » s'il n'existe plus dans l'inventaire)
        $requestedItems = json_decode($item['equipements'], true) ?? [];
        $nomsDuMateriel = [];
        foreach ($requestedItems as $idEquipement) {
            $nomsDuMateriel[] = $inventory[$idEquipement] ?? tr('Équipement retiré', 'Equipment retired');
        }
        ?>
        <?php if ($requestedItems): ?>
            <p><?= tr('Matériel', 'Equipment') ?> · <?= h(implode(', ', $nomsDuMateriel)) ?></p>
        <?php endif ?>
        <?php if ($item['commentaire']): ?><p><?= h($item['commentaire']) ?></p><?php endif ?>
        <?php if ($item['accord_le']): ?><p><?= tr('Accord reçu le', 'Agreement received on') ?> <?= h(displayDate($item['accord_le'])) ?> · <?= h(parisDate($item['accord_le'])->format('H:i')) ?></p><?php endif ?>
        <?php if ($item['note_technique']): ?><p><?= tr('Note technique', 'Technical note') ?> · <?= h($item['note_technique']) ?></p><?php endif ?>
        <?php if ($item['numero_creneau']): ?>
            <a class="text-link" href="<?= h(url('manager', ['tab' => 'slot', 'id' => $item['id_experimentation'], 'number' => $item['numero_creneau']] + $filters)) ?>"><?= tr('Voir le créneau', 'View slot') ?></a>
        <?php endif ?>
        <?php if ($item['statut'] === 'ATTENTE'): ?>
            <form class="manager-form" method="post" action="<?= h($destination) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="action" value="decide-slot">
                <input type="hidden" name="proposal" value="<?= h($item['id_proposition']) ?>">
                <label><?= tr('Note technique (facultatif)', 'Technical note (optional)') ?><textarea name="note" maxlength="500" rows="2"></textarea></label>
                <?php $canApprove = $item['accord_le'] !== null && $item['debut'] > gmdate('Y-m-d H:i:s'); ?>
                <?php if ($canApprove): ?>
                    <label class="check"><input type="checkbox" name="confirm" value="1"><?= tr('J’ai vérifié l’accord enregistré pour ce créneau.', 'I have reviewed the agreement for this slot.') ?></label>
                <?php endif ?>
                <div class="row-actions">
                    <?php if ($canApprove): ?><button class="button" name="decision" value="accept"><?= tr('Valider le créneau', 'Approve slot') ?></button><?php endif ?>
                    <button class="button secondary" name="decision" value="refuse"><?= tr('Refuser la demande', 'Decline request') ?></button>
                </div>
            </form>
        <?php endif ?>
    </article>
<?php endforeach ?>
