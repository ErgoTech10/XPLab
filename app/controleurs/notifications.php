<?php
/*
 * Page « Notifications » (commune aux trois rôles) : index.php?page=notifications
 * Affiche les notifications par pages de 25, et permet de les marquer comme lues.
 *
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

$view = 'commun/notifications';
$title = tr('Notifications', 'Notifications');

// numéro de page (1 par défaut, 10 000 au maximum)
$inboxPage = positiveId(query('p'));
if ($inboxPage < 1) {
    $inboxPage = 1;
}
$inboxPage = min(10000, $inboxPage);

// Marquer une notification (ou toutes) comme lue
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $idNotification = positiveId(post('id'));
    if ($action === 'read-one' && $idNotification) {
        Notifications::markRead($db, $actor, $idNotification);
    } elseif ($action === 'read-all') {
        Notifications::markRead($db, $actor, null);
    } else {
        http_response_code(400);
        fault('Action indisponible.', 'Action unavailable.');
    }
    redirect($safeReturn);
}

// On demande une notification de plus que nécessaire : si elle existe, il y a une page suivante.
$parPage = 25;
$notifications = Notifications::inbox($db, $actor, ($inboxPage - 1) * $parPage);
$hasMoreNotifications = count($notifications) > $parPage;
$notifications = array_slice($notifications, 0, $parPage);
