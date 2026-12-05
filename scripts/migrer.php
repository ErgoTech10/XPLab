<?php
/*
 * Applique les migrations de bdd/migrations/ sur la base configurée : php scripts/migrer.php
 * À lancer une fois à l'installation, puis après chaque nouvelle migration (sauvegarder la base avant).
 * Affiche la liste des migrations appliquées, ou « Base à jour. ».
 */
declare(strict_types=1);

require __DIR__ . '/../app/systeme/fonctions.php';
require __DIR__ . '/../app/systeme/BaseDeDonnees.php';
require __DIR__ . '/../app/systeme/Migrations.php';

try {
    $migrationsAppliquees = Migrations::apply(appConfig());
    if (count($migrationsAppliquees) > 0) {
        echo implode(PHP_EOL, $migrationsAppliquees) . PHP_EOL;
    } else {
        echo "Base à jour.\n";
    }
} catch (Throwable $erreur) {
    // on n'affiche pas le détail d'une erreur de connexion (il pourrait contenir des informations sensibles)
    if ($erreur instanceof PDOException) {
        $detail = 'Connexion SQL impossible.';
    } else {
        $detail = $erreur->getMessage();
    }
    fwrite(STDERR, "Migration interrompue. " . $detail . "\n");
    exit(1);
}
