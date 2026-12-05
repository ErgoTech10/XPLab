<?php
/*
 * Vue : chercheur/annuaire.php
 * Répertoire des participants inscrits aux études du chercheur.
 */
?>
<?php $rows = $researcher->directory(); ?>
<?php if (!$rows): ?>
    <p class="panel empty"><?= tr('Aucun participant inscrit à tes études.', 'No participants are registered for your studies.') ?></p>
<?php else: ?>
<section class="panel table-panel" tabindex="0" aria-label="<?= $labels[$tab] ?>">
    <table>
        <thead><tr>
            <th scope="col"><?= tr('Participant', 'Participant') ?></th>
            <th scope="col"><?= tr('Expérimentation', 'Experiment') ?></th>
            <th scope="col"><?= tr('État', 'Status') ?></th>
        </tr></thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <th scope="row"><a href="<?= h(url('researcher', ['id' => $row['id_experimentation'], 'tab' => 'applications', 'participant' => $row['id_participant']]) . '#participant-' . $row['id_participant']) ?>">
                        <?= h($row['prenom'] . ' ' . $row['nom']) ?>
                    </a></th>
                    <td><?= h($row['titre']) ?></td>
                    <td><?= h(businessLabel($row['statut'])) ?></td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</section>
<?php endif ?>
