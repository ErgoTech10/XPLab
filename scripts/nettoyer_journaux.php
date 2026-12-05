<?php
/*
 * Entretien de la base, à planifier sur le serveur (par exemple une fois par jour) : php scripts/nettoyer_journaux.php
 *   1. clôture dans le journal les sessions abandonnées (navigateur fermé sans déconnexion) ;
 *   2. supprime les lignes du journal et les notifications plus anciennes que la durée de conservation
 *      configurée (RGPD : on ne garde pas les données plus longtemps que nécessaire).
 */
declare(strict_types=1);

require __DIR__ . '/../app/systeme/fonctions.php';
require __DIR__ . '/../app/systeme/BaseDeDonnees.php';
require __DIR__ . '/../app/systeme/Journal.php';

try {
    $config = appConfig();
    $db = BaseDeDonnees::connect($config);

    // 1. sessions inactives
    $sessionsCloturees = Journal::closeExpired($db, (int) $config['session_timeout_minutes']);
    printf("Sessions inactives clôturées : %d.\n", $sessionsCloturees);

    // 2. purge (sous verrou : deux entretiens ne tournent jamais en même temps)
    BaseDeDonnees::withLocks($db, ['maintenance'], function () use ($db, $config): void {
        // Les preuves de consentement, les candidatures et les rétributions ne sont PAS supprimées ici :
        // elles suivent une politique de conservation à part.
        $joursJournal = max(1, min(3650, (int) $config['audit_retention_days']));             // entre 1 jour et 10 ans
        $joursNotifications = max(1, min(3650, (int) $config['notification_retention_days']));

        $purgerJournal = $db->prepare('DELETE FROM JournalActivite WHERE date_utc < UTC_TIMESTAMP() - INTERVAL ? DAY');
        $purgerJournal->execute([$joursJournal]);
        $purgerNotifications = $db->prepare('DELETE FROM Notification WHERE cree_le < UTC_TIMESTAMP() - INTERVAL ? DAY');
        $purgerNotifications->execute([$joursNotifications]);

        printf("Entrées expirées retirées du journal : %d. Notifications expirées : %d.\n",
            $purgerJournal->rowCount(), $purgerNotifications->rowCount());
    });
} catch (Throwable $erreur) {
    fwrite(STDERR, "L’entretien de la base a échoué.\n");
    exit(1);
}
