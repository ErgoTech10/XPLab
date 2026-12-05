<?php
/*
 * Application des migrations : fichiers de bdd/migrations/ qui ajoutent à notre base du rendu
 * ce dont l'application a besoin (tables, colonnes, déclencheurs).
 * Lancé par scripts/migrer.php (ou par le lanceur de démonstration).
 *
 * Chaque migration n'est appliquée qu'une fois : son nom et son empreinte SHA-256 sont notés dans
 * la table MigrationApplication. Si un fichier déjà appliqué est modifié, on s'arrête avec une erreur.
 */
declare(strict_types=1);

final class Migrations
{
    /** Applique les migrations manquantes, dans l'ordre de leur nom, et renvoie la liste de celles appliquées. */
    public static function apply(array $config): array
    {
        // connexion spéciale : plusieurs requêtes SQL d'un coup (un fichier de migration en contient plusieurs)
        if (defined('Pdo\\Mysql::ATTR_MULTI_STATEMENTS')) {
            $optionMultiRequetes = constant('Pdo\\Mysql::ATTR_MULTI_STATEMENTS'); // nom à partir de PHP 8.4
        } else {
            $optionMultiRequetes = PDO::MYSQL_ATTR_MULTI_STATEMENTS;
        }
        $db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            $optionMultiRequetes => true,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);

        $appliquees = [];
        // verrou : deux installations lancées en même temps ne peuvent pas appliquer les migrations deux fois
        BaseDeDonnees::withLocks($db, ['migrations'], function () use ($db, &$appliquees): void {
            $db->exec('CREATE TABLE IF NOT EXISTS MigrationApplication (
                nom VARCHAR(100) PRIMARY KEY, empreinte CHAR(64) NOT NULL,
                applique_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP()
            ) ENGINE=InnoDB');
            $dejaAppliquees = $db->query('SELECT nom, empreinte FROM MigrationApplication')->fetchAll(PDO::FETCH_KEY_PAIR);

            $dossier = __DIR__ . '/../../bdd/migrations/';
            $fichiers = array_merge(glob($dossier . '*.sql'), glob($dossier . '*.php'));
            sort($fichiers, SORT_STRING); // 00-..., 10-..., 20-...
            $noter = $db->prepare('INSERT INTO MigrationApplication (nom, empreinte) VALUES (?, ?)');

            foreach ($fichiers as $fichier) {
                $nom = basename($fichier);
                $contenu = file_get_contents($fichier);
                if ($contenu === false) {
                    throw new RuntimeException('Migration illisible : ' . $nom);
                }
                // fins de ligne Windows / Linux : même empreinte quel que soit le poste
                $contenu = str_replace("\r\n", "\n", $contenu);
                $empreinte = hash('sha256', $contenu);

                if (isset($dejaAppliquees[$nom])) {
                    if (!hash_equals($dejaAppliquees[$nom], $empreinte)) {
                        throw new RuntimeException('Une migration déjà appliquée a changé : ' . $nom);
                    }
                    continue; // déjà faite
                }

                $resultat = null;
                try {
                    if (str_ends_with($nom, '.php')) {
                        // migration écrite en PHP : le fichier renvoie une fonction qui reçoit la connexion
                        $migration = require $fichier;
                        BaseDeDonnees::transaction($db, function () use ($migration, $db, $noter, $nom, $empreinte): void {
                            $migration($db);
                            $noter->execute([$nom, $empreinte]);
                        });
                        $appliquees[] = $nom;
                        continue;
                    }

                    // migration SQL : on exécute tout le fichier puis on lit tous les résultats intermédiaires
                    $resultat = $db->query($contenu);
                    do {
                        if ($resultat->columnCount() > 0) {
                            $resultat->fetchAll();
                        }
                    } while ($resultat->nextRowset());
                    $resultat->closeCursor();
                    $noter->execute([$nom, $empreinte]);
                    $appliquees[] = $nom;
                } catch (PDOException $erreur) {
                    if ($resultat instanceof PDOStatement) {
                        $resultat->closeCursor();
                    }
                    throw new RuntimeException('Échec de la migration ' . $nom . ' (' . $erreur->getCode() . ')', 0, $erreur);
                }
            }
        });
        return $appliquees;
    }
}
