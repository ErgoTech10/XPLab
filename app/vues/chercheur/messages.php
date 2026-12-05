<?php
/*
 * Vue : chercheur/messages.php
 * Onglet « Messages » : écrire aux participants et historique des messages envoyés.
 */
?>
<?php if ($editable): ?>
<section class="panel">
    <h2><?= tr('Envoyer un message ou une information', 'Send a message or announcement') ?></h2>
    <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <div class="fields"><label><?= tr('Destinataires', 'Recipients') ?><select name="target">
            <option value="all"><?= tr('Tous les inscrits confirmés de l’étude', 'All confirmed participants in this study') ?></option>
            <optgroup label="<?= tr('Participant', 'Participant') ?>">
                <?php foreach ($candidates as $candidate): ?>
                    <?php if ($candidate['statut'] === 'VALIDEE'): ?>
                        <option value="p:<?= h($candidate['id_participant']) ?>"><?= h($candidate['prenom'] . ' ' . $candidate['nom']) ?></option>
                    <?php endif ?>
                <?php endforeach ?>
            </optgroup>
            <optgroup label="<?= tr('Créneau', 'Time slot') ?>">
                <?php foreach ($planning as $slot): ?>
                    <?php if ($slot['statut'] === 'OUVERT'): ?>
                        <option value="s:<?= h($slot['numero']) ?>"><?= h(displayDate($slot['debut']) . ' · ' . displayHours($slot['debut'], $slot['fin'])) ?></option>
                    <?php endif ?>
                <?php endforeach ?>
            </optgroup>
        </select></label></div>
        <div class="fields"><label><?= tr('Objet', 'Subject') ?><input name="subject" maxlength="120" required></label></div>
        <div class="fields"><label><?= tr('Message', 'Message') ?><textarea name="body" rows="5" maxlength="2000" required></textarea></label></div>
        <button class="button" name="action" value="message"><?= tr('Envoyer', 'Send') ?></button>
    </form>
</section>
<?php endif ?>
<section class="panel">
    <h2><?= tr('Messages envoyés', 'Sent messages') ?></h2>
    <?php $history = $researcher->communications($studyId); ?>
    <?php if (!$history): ?><p><?= tr('Aucun message envoyé dans cette étude.', 'No messages sent for this study.') ?></p><?php endif ?>
    <?php foreach ($history as $record): ?>
        <details class="panel-tint">
            <summary><?= h($record['objet']) ?> · <?= h(displayDate($record['envoye_le'])) ?></summary>
            <p><?= h($record['id_participant'] ? $record['prenom'] . ' ' . $record['nom'] : ($record['numero']
                ? tr('Créneau', 'Time slot') . ' #' . $record['numero'] : tr('Toute l’étude', 'Whole study'))) ?> · <?= h($record['destinataires']) ?> <?= tr('destinataire(s)', 'recipient(s)') ?></p>
            <?php if ((int) $record['remises'] > 0): ?>
                <p><?= h($record['lues']) ?> / <?= h($record['remises']) ?> <?= tr('notification(s) marquée(s) comme lue(s)', 'notification(s) marked as read') ?></p>
            <?php endif ?>
            <p class="notice-text"><?= h($record['corps']) ?></p>
        </details>
    <?php endforeach ?>
</section>
