<?php
/*
 * Vue : gestionnaire/ressources.php
 * Onglets « Salles » et « Équipements » : inventaire, ajout, modification et retrait.
 */
?>
<section class="panel table-panel" tabindex="0" aria-label="<?= h($title) ?>">
    <table>
        <thead><tr>
            <th scope="col"><?= $inventoryIsRooms ? tr('Salle', 'Room') : tr('Équipement', 'Equipment') ?></th>
            <th scope="col"><?= $inventoryIsRooms ? tr('Capacité', 'Capacity') : tr('Stock', 'Stock') ?></th>
            <th scope="col"><?= tr('État', 'Status') ?></th>
            <th scope="col"><?= tr('Détails', 'Details') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
            <tr>
                <th scope="row"><?= h($inventoryIsRooms ? $item['nom'] : $item['designation']) ?>
                    <?php if (!$inventoryIsRooms): ?><span class="tag"><?= h($item['reference']) ?></span><?php endif ?></th>
                <td><?= h($inventoryIsRooms ? $item['capacite'] : $item['quantite']) ?></td>
                <td><span class="tag"><?= h(businessLabel($item['etat'])) ?></span></td>
                <td><a href="<?= h(url('manager', ['tab' => $tab, 'id' => $item[$itemKey]])) ?>#resource-form"><?= tr('Gérer', 'Manage') ?><span class="sr-only"> · <?= h($inventoryIsRooms ? $item['nom'] : $item['designation']) ?></span></a></td>
            </tr>
        <?php endforeach ?>
        <?php if (!$items): ?><tr><td colspan="4"><?= tr('L’inventaire est vide.', 'The inventory is empty.') ?></td></tr><?php endif ?>
        </tbody>
    </table>
</section>
<?php if (!$editing): ?>
<details class="add-toggle" id="resource-form">
    <summary><?= icon('plus') ?><?= $inventoryIsRooms ? tr('Ajouter une salle', 'Add a room') : tr('Ajouter un équipement', 'Add equipment') ?></summary>
<?php endif ?>
    <section class="panel manager-edit" <?= $editing ? 'id="resource-form"' : '' ?> aria-label="<?= $editing ? h($inventoryIsRooms ? $editing['nom'] : $editing['designation'])
            : ($inventoryIsRooms ? tr('Ajouter une salle', 'Add a room') : tr('Ajouter un équipement', 'Add equipment')) ?>">
        <?php if ($editing): ?><h2><?= h($inventoryIsRooms ? $editing['nom'] : $editing['designation']) ?></h2><?php endif ?>
        <form class="manager-form" method="post" action="<?= h(url('manager', ['tab' => $tab] + ($id ? ['id' => $id] : []))) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="resource" value="<?= h($id) ?>">
            <div class="manager-filters">
                <?php if (!$inventoryIsRooms): ?>
                    <label><?= tr('Référence inventaire', 'Inventory reference') ?><input name="reference" maxlength="40" required value="<?= h($editing['reference'] ?? '') ?>"></label>
                <?php endif ?>
                <label><?= $inventoryIsRooms ? tr('Nom de la salle', 'Room name') : tr('Désignation', 'Name') ?><input name="name" maxlength="<?= $inventoryIsRooms ? 80 : 120 ?>" required value="<?= h(($inventoryIsRooms ? ($editing['nom'] ?? '') : ($editing['designation'] ?? ''))) ?>"></label>
                <?php if ($inventoryIsRooms): ?>
                    <label><?= tr('Capacité', 'Capacity') ?><input type="number" name="capacity" min="1" required value="<?= h($editing['capacite'] ?? '') ?>"></label>
                <?php elseif (!$editing): ?>
                    <label><?= tr('Unités à ajouter', 'Units to add') ?><input type="number" name="quantity" min="1" max="250" required value="1"></label>
                <?php else: ?><input type="hidden" name="quantity" value="1"><?php endif ?>
                <label><?= tr('État opérationnel', 'Operational status') ?>
                    <select name="state">
                        <?php foreach (['DISPONIBLE', 'MAINTENANCE', 'HORS_SERVICE'] as $state): ?>
                            <option value="<?= h($state) ?>" <?= ($editing['etat'] ?? 'DISPONIBLE') === $state ? 'selected' : '' ?>><?= h(businessLabel($state)) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <?php if ($inventoryIsRooms): ?>
                    <label><?= tr('Bâtiment et accès', 'Building and access') ?><input name="location" maxlength="160" value="<?= h($editing['localisation'] ?? '') ?>"></label>
                <?php endif ?>
            </div>
            <label><?= $inventoryIsRooms ? tr('Aménagements et description', 'Features and description') : tr('Consignes d’utilisation', 'Usage instructions') ?>
                <textarea name="<?= $inventoryIsRooms ? 'description' : 'instructions' ?>" maxlength="1000" rows="3"><?= h($inventoryIsRooms ? ($editing['description'] ?? '') : ($editing['consignes'] ?? '')) ?></textarea>
            </label>
            <div class="row-actions">
                <button class="button" name="action" value="<?= $inventoryIsRooms ? 'save-room' : 'save-equipment' ?>"><?= $editing ? tr('Enregistrer', 'Save') : tr('Ajouter à l’inventaire', 'Add to inventory') ?></button>
                <?php if ($editing): ?><a class="button secondary" href="<?= h(url('manager', ['tab' => $tab])) ?>"><?= tr('Annuler', 'Cancel') ?></a><?php endif ?>
            </div>
        </form>
        <?php if ($editing): ?>
            <details class="manager-details">
                <summary><?= tr('Retirer la ressource', 'Retire the resource') ?></summary>
                <form method="post" action="<?= h(url('manager', ['tab' => $tab, 'id' => $id])) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="resource" value="<?= h($id) ?>">
                    <label class="check"><input type="checkbox" name="confirm" value="1" required><?= tr('Je confirme le retrait de cette ressource de l’inventaire actif.', 'I confirm that this resource should be removed from the active inventory.') ?></label>
                    <button class="button secondary" name="action" value="<?= $inventoryIsRooms ? 'delete-room' : 'delete-equipment' ?>"><?= tr('Confirmer le retrait', 'Confirm retirement') ?></button>
                </form>
            </details>
        <?php endif ?>
    </section>
<?php if (!$editing): ?>
</details>
<?php endif ?>
