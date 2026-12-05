<?php
/*
 * Vue : participant/documents.php
 * « Documents et questionnaires » : documents des études du participant et questionnaires à remplir.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('Retrouve les documents de tes candidatures et les questionnaires de tes séances confirmées.', 'Find your application documents and surveys for confirmed sessions.') ?></p>
</section>
<?php if ($questionnaire): ?>
    <section class="panel">
        <h2><?= h($questionnaire['titre']) ?></h2>
        <p><?= h($questionnaire['etude']) ?></p>
        <?php if ($questionnaire['verifie_le']): ?>
            <p><?= tr('Réponses enregistrées le', 'Answers saved on') ?> <?= h(displayDate($questionnaire['verifie_le'])) ?>.</p>
        <?php elseif ($questionnaire['declare_le']): ?>
            <p><?= tr('Réponse déclarée le', 'Response declared on') ?> <?= h(displayDate($questionnaire['declare_le'])) ?>.</p>
            <p><?= tr('La confirmation du questionnaire externe est en attente.', 'External survey confirmation is pending.') ?></p>
        <?php elseif ((int) $questionnaire['questionnaire_ouvert'] === 1 && $questionnaire['questions_locales'] !== null): ?>
            <form class="profile-form" method="post" action="<?= h(url('documents', ['questionnaire' => $questionnaireId])) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <?php foreach (Documents::questions($questionnaire) as $index => $question): ?>
                    <label><?= h($question) ?><textarea name="answers[<?= h($index) ?>]" maxlength="2000" rows="3" required></textarea></label>
                <?php endforeach ?>
                <button class="button" name="action" value="answer_questionnaire"><?= tr('Envoyer mes réponses', 'Submit my answers') ?></button>
            </form>
        <?php elseif ((int) $questionnaire['questionnaire_ouvert'] === 1): ?>
            <p><?= tr('Réponds sur le site de l’enquête, puis reviens ici pour déclarer ta réponse.', 'Complete the survey on the external site, then return here to declare your response.') ?></p>
            <div class="row-actions">
                <a class="button" href="<?= h(url('documents', ['questionnaire' => $questionnaireId, 'open' => 1])) ?>" target="_blank" rel="noopener noreferrer"><?= tr('Ouvrir le questionnaire (nouvel onglet)', 'Open the survey (new tab)') ?></a>
                <?php if (!$started): ?>
                    <a class="button secondary" href="<?= h(url('documents', ['questionnaire' => $questionnaireId])) ?>"><?= tr('J’ai terminé le questionnaire', 'I have finished the survey') ?></a>
                <?php endif ?>
            </div>
            <?php if ($started): ?>
                <form class="profile-form" method="post" action="<?= h(url('documents', ['questionnaire' => $questionnaireId])) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <button class="button secondary" name="action" value="declare_questionnaire"><?= tr('Déclarer ma réponse', 'Declare my response') ?></button>
                </form>
            <?php endif ?>
        <?php else: ?>
            <p><?= tr('Le questionnaire est fermé pour le moment ou ta séance n’a pas encore commencé.', 'The survey is currently closed or your session has not started yet.') ?></p>
        <?php endif ?>
        <p><a href="<?= h(url('documents')) ?>"><?= tr('Retour aux documents', 'Back to documents') ?></a></p>
    </section>
<?php elseif (!$files): ?>
    <p class="panel empty"><?= tr('Aucun document n’est disponible pour tes participations.', 'There are no documents available for your bookings.') ?></p>
<?php else: ?>
    <div class="panel table-panel" role="region" tabindex="0" aria-label="<?= h($title) ?>">
        <table>
            <thead><tr><th scope="col"><?= tr('Étude', 'Study') ?></th><th scope="col"><?= tr('Document', 'Document') ?></th><th scope="col"><?= tr('Accès', 'Access') ?></th></tr></thead>
            <tbody>
                <?php foreach ($files as $file): ?>
                    <tr>
                        <th scope="row"><?= h($file['etude']) ?></th>
                        <td><?= h($file['titre']) ?></td>
                        <td>
                            <?php if ($file['type_document'] === 'QUESTIONNAIRE' && ($file['questions_locales'] !== null
                                || ($file['url_externe'] !== null && Documents::isHttpsLink($file['url_externe'])))): ?>
                                <a href="<?= h(url('documents', ['questionnaire' => $file['id_document']])) ?>"><?= tr('Consulter le questionnaire', 'View the survey') ?></a>
                                <?php if ($file['verifie_le']): ?><small><?= tr('Réponses enregistrées', 'Answers saved') ?></small>
                                <?php elseif ($file['declare_le']): ?><small><?= tr('Confirmation en attente', 'Confirmation pending') ?></small>
                                <?php elseif ((int) $file['questionnaire_ouvert'] === 0): ?><small><?= tr('Fermé pour le moment', 'Currently closed') ?></small><?php endif ?>
                            <?php elseif (($file['url_externe'] !== null || Documents::file($config, $file['chemin_stockage']) !== null)
                                && ($file['type_document'] !== 'QUESTIONNAIRE' || (int) $file['questionnaire_ouvert'] === 1)): ?>
                                <a href="<?= h(url('document', ['id' => $file['id_document']])) ?>"><?= $file['url_externe'] === null ? tr('Télécharger', 'Download') : tr('Ouvrir le lien', 'Open link') ?><span class="sr-only"> · <?= h($file['titre']) ?></span></a>
                            <?php else: ?>
                                <?= tr('Document indisponible pour le moment', 'Document currently unavailable') ?>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>
