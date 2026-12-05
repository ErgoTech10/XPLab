<?php
/*
 * Vue : commun/document-retrait.php
 * Morceau de formulaire réutilisé : bouton pour retirer un document de la liste active.
 */
?>
<?php if ($document['type_document'] !== 'CONSENTEMENT'): ?>
    <form class="inline-form" method="post" action="<?= h($documentAction) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="file_id" value="<?= h($document['id_document']) ?>">
        <button class="utility" name="action" value="retire-document"><?= tr('Retirer', 'Remove') ?><span class="sr-only"> <?= h($document['titre']) ?></span></button>
    </form>
<?php endif ?>
