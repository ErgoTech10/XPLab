<?php
/*
 * Vue : chercheur/reponses-questionnaire.php
 * Réponses à un questionnaire XPLab (visibles par le chercheur responsable). Préparée par app/controleurs/documents.php.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <?php if ($canReadAnswers): ?><p><?= h(count($surveyAnswers)) ?> <?= tr('réponse(s) enregistrée(s)', 'saved answer set(s)') ?></p><?php endif ?>
</section>
<?php $questions = Documents::questions($document); ?>
<section class="panel">
    <h2><?= tr('Questions', 'Questions') ?></h2>
    <ol><?php foreach ($questions as $question): ?><li><?= h($question) ?></li><?php endforeach ?></ol>
</section>
<?php if ($canReadAnswers && $surveyAnswers): ?>
    <section class="panel">
        <h2><?= tr('Réponses', 'Answers') ?></h2>
        <?php foreach ($surveyAnswers as $index => $answer): ?>
            <details class="response-record">
                <summary><?= tr('Réponse', 'Answer') ?> <?= h($index + 1) ?> · <?= h(displayDate($answer['verifie_le'])) ?></summary>
                <dl>
                    <?php foreach (json_decode($answer['reponses_locales'], true, flags: JSON_THROW_ON_ERROR) as $i => $value): ?>
                        <dt><?= h($questions[$i] ?? '') ?></dt><dd class="notice-text"><?= h($value) ?></dd>
                    <?php endforeach ?>
                </dl>
            </details>
        <?php endforeach ?>
    </section>
<?php endif ?>
