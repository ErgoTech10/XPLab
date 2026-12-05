<?php
/*
 * Vue : commun/notifications.php
 * Liste des notifications de l'utilisateur, par pages de 25. Préparée par app/controleurs/notifications.php.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('Retrouve les décisions, les changements de créneau et les informations de tes études.', 'Find decisions, schedule changes and updates about your studies.') ?></p>
</section>
<?php if ($unreadNotifications): ?>
    <form class="list-actions" method="post" action="<?= h($safeReturn) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <button class="button secondary" name="action" value="read-all"><?= tr('Tout marquer comme lu', 'Mark all as read') ?></button>
    </form>
<?php endif ?>
<?php if (!$notifications): ?>
    <p class="panel empty"><?= tr('Aucune notification sur cette page.', 'No notifications on this page.') ?></p>
<?php else: ?>
    <ul class="inbox">
        <?php foreach ($notifications as $item): ?>
            <li class="panel inbox-item">
                <div>
                    <h2><?= h($item['titre']) ?></h2>
                    <small><time datetime="<?= h(utcDate($item['cree_le'])->format(DATE_ATOM)) ?>"><?= h(displayDate($item['cree_le'])) ?> · <?= h(parisDate($item['cree_le'])->format('H:i')) ?></time></small>
                    <p><?= nl2br(h($item['message']), false) ?></p>
                </div>
                <?php if ($item['lu_le'] === null): ?>
                    <form method="post" action="<?= h($safeReturn) ?>">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="id" value="<?= h($item['id_notification']) ?>">
                        <button class="button secondary" name="action" value="read-one"><?= tr('Marquer comme lue', 'Mark as read') ?><span class="sr-only"> - <?= h($item['titre']) ?></span></button>
                    </form>
                <?php endif ?>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
<nav class="pagination" aria-label="<?= tr('Pages des notifications', 'Notification pages') ?>">
    <?php if ($inboxPage > 1): ?><a class="utility" href="<?= h(url('notifications', ['p' => $inboxPage - 1])) ?>"><?= tr('Page précédente', 'Previous page') ?></a><?php endif ?>
    <?php if ($hasMoreNotifications): ?><a class="utility" href="<?= h(url('notifications', ['p' => $inboxPage + 1])) ?>"><?= tr('Page suivante', 'Next page') ?></a><?php endif ?>
</nav>
