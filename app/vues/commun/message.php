<?php
/*
 * Vue : commun/message.php
 * Page simple qui affiche un message (erreur, étude indisponible, page introuvable...). Préparée par public/index.php.
 */
?>
<section class="panel">
    <h1><?= h($pageError === null ? $title : tr('Opération indisponible', 'Action unavailable')) ?></h1>
    <p><a href="<?= h($home) ?>"><?= tr('Revenir à mon espace', 'Back to my area') ?></a></p>
</section>
