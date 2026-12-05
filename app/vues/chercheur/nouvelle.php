<?php
/*
 * Vue : chercheur/nouvelle.php
 * Formulaire de création d'une étude (vierge, modèle standard ou copie d'une étude existante).
 */
?>
<section class="panel profile-panel">
    <h2><?= tr('Créer une fiche', 'Create an experiment record') ?></h2>
    <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <div class="fields"><label><?= tr('Modèle', 'Template') ?>
            <select name="template">
                <option value=""><?= tr('À partir de zéro', 'Start from scratch') ?></option>
                <option value="standard"><?= tr('Modèle standard avec validation', 'Standard template with approval') ?></option>
                <?php foreach ($owned as $row): ?>
                    <option value="<?= h($row['id_experimentation']) ?>"><?= h($row['titre']) ?></option>
                <?php endforeach ?>
            </select>
        </label></div>
        <div class="fields"><label><?= tr('Titre de l’étude', 'Study title') ?><input name="title" maxlength="160" required></label></div>
        <div class="fields"><label><?= tr('Résumé scientifique', 'Scientific summary') ?><textarea name="description" rows="4" maxlength="1000"></textarea></label></div>
        <div class="row-actions">
            <button class="button" name="action" value="create"><?= tr('Créer le brouillon', 'Create draft') ?></button>
            <a class="utility" href="<?= h(url('researcher')) ?>"><?= tr('Annuler', 'Cancel') ?></a>
        </div>
    </form>
</section>
