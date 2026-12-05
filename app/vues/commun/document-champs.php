<?php
/*
 * Vue : commun/document-champs.php
 * Morceau de formulaire réutilisé : champs supplémentaires d'un document (questionnaire, créneau, dates d'ouverture).
 */
?>
<label><?= tr('Remplacer un document existant', 'Replace an existing document') ?>
    <select name="replace_document">
        <option value=""><?= tr('Ajouter un nouveau document', 'Add a new document') ?></option>
        <?php foreach ($documents as $entry): ?>
            <?php if ($entry['type_document'] !== 'CONSENTEMENT'): ?>
                <option value="<?= h($entry['id_document']) ?>"><?= h($entry['titre'] . ' · ' . $entry['type_document']) ?></option>
            <?php endif ?>
        <?php endforeach ?>
    </select>
</label>
<details>
    <summary><?= tr('Créer un questionnaire dans XPLab', 'Create a survey in XPLab') ?></summary>
    <label><?= tr('Questions (une par ligne)', 'Questions (one per line)') ?><textarea name="questions" rows="4" maxlength="2900"></textarea></label>
    <p><?= tr('Choisis le type Questionnaire et saisis les questions à la place du fichier ou du lien.',
        'Choose the Survey type and enter questions in place of a file or link.') ?></p>
</details>
