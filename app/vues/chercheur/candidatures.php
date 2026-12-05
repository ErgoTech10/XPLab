<?php
/*
 * Vue : chercheur/candidatures.php
 * Onglet « Inscriptions et profils » : candidatures (accepter / refuser) et décision sur chaque créneau choisi.
 */
$byCandidate = [];
foreach ($bookings as $link) {
    $byCandidate[(int) $link['id_participant']][] = $link;
}
// créneaux proposables en remplacement : ouverts, à venir, avec ressources disponibles et des places libres
$availableForReplacement = [];
foreach ($planning as $slot) {
    if ($slot['statut'] === 'OUVERT' && !$slot['ressource_indisponible'] && $slot['debut'] > gmdate('Y-m-d H:i:s')
        && (int) $slot['reservees'] < (int) $slot['places']) {
        $availableForReplacement[] = $slot;
    }
}
?>
<?php if (!$candidates): ?>
    <p class="panel empty"><?= tr('Aucune candidature pour cette étude.', 'There are no applications for this study.') ?></p>
<?php else: ?>
    <?php foreach ($candidates as $candidate): $person = (int) $candidate['id_participant']; ?>
        <section class="panel" id="participant-<?= $person ?>">
            <div class="panel-head">
                <h2><?= h($candidate['prenom'] . ' ' . $candidate['nom']) ?></h2>
                <span class="tag"><?= h(businessLabel($candidate['statut'])) ?></span>
            </div>
            <?php if (in_array($candidate['statut'], ['ATTENTE','VALIDEE'], true)): ?>
                <details class="profile-form" <?= positiveId(query('participant')) === $person ? 'open' : '' ?>>
                    <summary><?= tr('Voir le profil autorisé', 'View authorised profile data') ?></summary>
                    <dl class="facts">
                        <div><dt><?= tr('Âge', 'Age') ?></dt><dd><?= h($candidate['age']) ?></dd></div>
                        <div><dt><?= tr('Langues déclarées', 'Declared languages') ?></dt><dd><?= h($candidate['langues'] ?? '-') ?></dd></div>
                        <div><dt><?= tr('Port de lunettes', 'Wears glasses') ?></dt><dd><?= (int) $candidate['porte_lunettes'] ? tr('Oui', 'Yes') : tr('Non', 'No') ?></dd></div>
                    </dl>
                </details>
            <?php endif ?>
            <?php if ($candidate['commentaire_participant'] ?? null): ?><p><?= h($candidate['commentaire_participant']) ?></p><?php endif ?>
            <?php if ((int) $candidate['a_justificatif'] === 1): ?>
                <a class="text-link" href="<?= h(url('justification', ['id' => $studyId, 'participant' => $person])) ?>"><?= tr('Télécharger le justificatif', 'Download supporting document') ?></a>
            <?php endif ?>
            <?php if ($candidate['motif_decision']): ?><p><?= h($candidate['motif_decision']) ?></p><?php endif ?>
            <?php if ($editable && $candidate['statut'] === 'ATTENTE'): ?>
                <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="action" value="decide">
                    <input type="hidden" name="participant" value="<?= $person ?>">
                    <div class="fields"><label><?= tr('Motif du refus (facultatif)', 'Reason for declining (optional)') ?><input name="reason" maxlength="250"></label></div>
                    <div class="row-actions">
                        <button class="button" name="decision" value="accept"><?= tr('Accepter', 'Accept') ?><span class="sr-only"> - <?= h($candidate['prenom'] . ' ' . $candidate['nom']) ?></span></button>
                        <button class="button secondary" name="decision" value="refuse"><?= tr('Refuser', 'Decline') ?><span class="sr-only"> - <?= h($candidate['prenom'] . ' ' . $candidate['nom']) ?></span></button>
                    </div>
                </form>
            <?php endif ?>
            <?php if (isset($byCandidate[$person])): ?>
                <?php $options = array_diff_key(array_column($availableForReplacement, null, 'numero'),
                    array_column($byCandidate[$person], null, 'numero')); ?>
                <div class="planning-grid">
                    <?php foreach ($byCandidate[$person] as $appointment): ?>
                        <div class="panel-tint">
                            <strong><?= h(displayDate($appointment['debut']) . ' · ' . displayHours($appointment['debut'], $appointment['fin'])) ?></strong>
                            <p class="tag"><?= h($appointment['etat'] === 'ANNULEE' ? businessLabel('ANNULEE') : businessLabel($appointment['validation_creneau'])) ?></p>
                            <?php if ($editable && $candidate['statut'] === 'VALIDEE' && $appointment['etat'] === 'RESERVEE'
                                && $appointment['validation_creneau'] === 'ATTENTE' && utcDate($appointment['debut']) > utcDate('now')): ?>
                                <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                                    <input type="hidden" name="action" value="decideSlot">
                                    <input type="hidden" name="participant" value="<?= $person ?>">
                                    <input type="hidden" name="number" value="<?= h($appointment['numero']) ?>">
                                    <div class="fields"><label><?= tr('Motif (facultatif)', 'Reason (optional)') ?><input name="reason" maxlength="250"></label></div>
                                    <div class="row-actions">
                                        <button class="button" name="decision" value="accept"><?= tr('Valider ce créneau', 'Approve this slot') ?></button>
                                        <button class="button secondary" name="decision" value="refuse"><?= tr('Refuser ce créneau', 'Decline this slot') ?></button>
                                    </div>
                                </form>
                                <?php if ($options): ?>
                                    <details>
                                        <summary><?= tr('Attribuer un autre créneau', 'Assign another slot') ?></summary>
                                        <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                                            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                                            <input type="hidden" name="action" value="decideSlot">
                                            <input type="hidden" name="participant" value="<?= $person ?>">
                                            <input type="hidden" name="number" value="<?= h($appointment['numero']) ?>">
                                            <div class="fields">
                                                <label><?= tr('Créneau de remplacement', 'Replacement slot') ?>
                                                    <select name="replacement" required>
                                                        <option value=""><?= tr('Choisir', 'Choose') ?></option>
                                                        <?php foreach ($options as $option): ?>
                                                            <option value="<?= h($option['numero']) ?>"><?= h(displayDate($option['debut']) . ' · ' . displayHours($option['debut'], $option['fin']) . ' · ' . ($option['salle'] ?? tr('À distance', 'Remote'))) ?></option>
                                                        <?php endforeach ?>
                                                    </select>
                                                </label>
                                            </div>
                                            <button class="button secondary" name="decision" value="replace"><?= tr('Confirmer le remplacement', 'Confirm replacement') ?></button>
                                        </form>
                                    </details>
                                <?php endif ?>
                            <?php endif ?>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
        </section>
    <?php endforeach ?>
<?php endif ?>
