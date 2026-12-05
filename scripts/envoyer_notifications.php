<?php
/*
 * Envoi par courriel des notifications en attente (100 au maximum par lancement).
 * À planifier sur le serveur (tâche cron, par exemple toutes les 5 minutes) : php scripts/envoyer_notifications.php
 * Ne fait rien si mail_enabled vaut false dans la configuration.
 */
declare(strict_types=1);

require __DIR__ . '/../app/systeme/fonctions.php';
require __DIR__ . '/../app/systeme/BaseDeDonnees.php';
require __DIR__ . '/../app/modeles/Documents.php';
require __DIR__ . '/../app/modeles/Notifications.php';

try {
    $config = appConfig();
    if (!$config['mail_enabled']) {
        echo "Courriels désactivés.\n";
        exit;
    }
    $db = BaseDeDonnees::connect($config);
    // fonction qui envoie réellement un courriel (fonction mail() de PHP, via le relais configuré sur le serveur)
    $envoyerUnCourriel = function (string $destinataire, string $sujet, string $corps, array $entetes): bool {
        return @mail($destinataire, $sujet, $corps, $entetes);
    };
    $totaux = Notifications::deliver($db, $config, $envoyerUnCourriel);
    printf("Acceptés par le relais : %d. En attente d’une nouvelle tentative : %d.\n", $totaux['sent'], $totaux['failed']);
} catch (Throwable $error) {
    fwrite(STDERR, "La distribution des notifications a échoué. Vérifie la configuration du relais et de la base.\n");
    exit(1);
}
