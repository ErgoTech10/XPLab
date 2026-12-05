<?php
/*
 * Outils d'accès à la base de données (MySQL / MariaDB), utilisés par tous les modèles :
 *   - connexion PDO ;
 *   - transactions ;
 *   - appel de nos procédures stockées du rendu BDD ;
 *   - verrous nommés (GET_LOCK) pour éviter que deux personnes modifient la même chose en même temps.
 */
declare(strict_types=1);

final class BaseDeDonnees
{
    /** Ouvre la connexion avec les paramètres de la configuration (page Paramètres ou config.local.php). */
    public static function connect(array $config): PDO
    {
        return new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // une erreur SQL lance une exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,  // lignes sous forme de tableaux ['colonne' => valeur]
            PDO::ATTR_EMULATE_PREPARES => false,               // vraies requêtes préparées (protection contre l'injection SQL)
        ]);
    }

    /** Identifiant d'un compte ACTIF à partir de son e-mail (0 s'il n'existe pas). */
    public static function activeUser(PDO $db, string $email): int
    {
        $requete = $db->prepare('SELECT id_utilisateur FROM Utilisateur WHERE email = ? AND actif = 1');
        $requete->execute([$email]);
        return (int) $requete->fetchColumn();
    }

    /**
     * Nom et rôles d'un compte actif : les colonnes participant, researcher et manager valent 1 si
     * l'utilisateur est présent dans la table correspondante. Renvoie null si le compte n'existe pas ou est désactivé.
     */
    public static function account(PDO $db, int $id): ?array
    {
        $requete = $db->prepare(
            'SELECT u.prenom, u.nom,
                p.id_utilisateur IS NOT NULL AS participant,
                c.id_utilisateur IS NOT NULL AS researcher,
                g.id_utilisateur IS NOT NULL AS manager
             FROM Utilisateur u
             LEFT JOIN Participant p USING (id_utilisateur)
             LEFT JOIN Chercheur c USING (id_utilisateur)
             LEFT JOIN Gestionnaire g USING (id_utilisateur)
             WHERE u.id_utilisateur = ? AND u.actif = 1'
        );
        $requete->execute([$id]);
        $compte = $requete->fetch();
        if ($compte === false) {
            return null;
        }
        return $compte;
    }

    /** Laboratoire d'une étude (celui de son chercheur). */
    public static function studyLaboratory(PDO $db, int $study): int
    {
        $requete = $db->prepare('SELECT c.id_laboratoire FROM Experimentation e
            JOIN Chercheur c ON c.id_utilisateur = e.id_chercheur WHERE e.id_experimentation = ?');
        $requete->execute([$study]);
        $laboratoire = (int) $requete->fetchColumn();
        if ($laboratoire === 0) {
            fault('Cette étude n’est plus disponible.', 'This study is no longer available.');
        }
        return $laboratoire;
    }

    /**
     * Exécute $action() dans une transaction : tout est enregistré (commit), ou rien en cas d'erreur (rollback).
     * Renvoie ce que renvoie $action().
     */
    public static function transaction(PDO $db, callable $action): mixed
    {
        $db->beginTransaction();
        try {
            $resultat = $action();
            $db->commit();
            return $resultat;
        } catch (Throwable $erreur) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $erreur;
        }
    }

    /**
     * Appelle une de nos procédures stockées du rendu BDD (ec_..., gl_..., pa_...).
     *
     * $parameters : paramètres de la procédure, dans l'ordre.
     * $context    : informations en plus (texte des notifications, équipements...). Elles sont placées dans des
     *               variables MySQL (@xplab_contexte) que lisent les déclencheurs de la migration 50-procedures.sql :
     *               ces écritures complémentaires se font donc dans la MÊME transaction que la procédure.
     */
    public static function callProcedure(PDO $db, string $name, array $parameters, array $context = []): void
    {
        // Les procédures du rendu font elles-mêmes leur COMMIT : on ne doit pas les appeler dans une transaction.
        // Le nom est vérifié car il est écrit directement dans la requête CALL.
        if ($db->inTransaction() || !preg_match('/\A(?:ec|gl|pa)_[a-z_]+\z/', $name)) {
            throw new LogicException('Appel de procédure invalide. Les procédures du rendu gèrent leur transaction.');
        }

        if (count($context) > 0) {
            $requete = $db->query("SELECT 1 FROM MigrationApplication WHERE nom = '50-procedures.sql'");
            if (!$requete->fetchColumn()) {
                throw new RuntimeException('Applique la migration 50-procedures.sql avant d’utiliser les procédures depuis XPLab.');
            }
            // on n'envoie pas les valeurs nulles
            $contexteSansNull = [];
            foreach ($context as $cle => $valeur) {
                if ($valeur !== null) {
                    $contexteSansNull[$cle] = $valeur;
                }
            }
            $db->prepare('SET @xplab_procedure = ?, @xplab_contexte = ?')
                ->execute([$name, json_encode($contexteSansNull, JSON_THROW_ON_ERROR)]);
        }

        try {
            // CALL nom_procedure(?, ?, ?...) avec autant de « ? » que de paramètres
            $pointsDInterrogation = implode(', ', array_fill(0, count($parameters), '?'));
            $requete = $db->prepare("CALL $name($pointsDInterrogation)");
            $requete->execute($parameters);
            $requete->closeCursor();
        } finally {
            // on vide toujours le contexte, même en cas d'erreur
            if (count($context) > 0) {
                $db->exec('SET @xplab_procedure = NULL, @xplab_contexte = NULL');
            }
        }
    }

    /**
     * Exécute $action() en tenant des verrous nommés MySQL (GET_LOCK), par exemple « etude:12 » ou « participant:21 ».
     * Si une autre requête tient déjà le même verrou, on attend jusqu'à 5 secondes puis on abandonne.
     * Les verrous sont toujours libérés à la fin, même en cas d'erreur.
     */
    public static function withLocks(PDO $db, array $keys, callable $action): void
    {
        $verrousPris = [];
        $nomDeLaBase = $db->query('SELECT DATABASE()')->fetchColumn();
        $prendre = $db->prepare('SELECT GET_LOCK(?, 5)');
        $liberer = $db->prepare('SELECT RELEASE_LOCK(?)');
        try {
            // Les verrous appartiennent à la connexion (et pas à la transaction) : ils restent valables
            // même quand une procédure stockée fait son propre COMMIT.
            foreach ($keys as $cle) {
                // nom court et unique par base (MySQL limite la longueur des noms de verrous)
                $nomDuVerrou = 'xplab:' . substr(hash('sha256', $nomDeLaBase . ':' . $cle), 0, 48);
                $prendre->execute([$nomDuVerrou]);
                $obtenu = (int) $prendre->fetchColumn();
                $prendre->closeCursor();
                if ($obtenu !== 1) {
                    fault('Une mise à jour est en cours. Réessaie dans quelques secondes.', 'An update is in progress. Please try again shortly.');
                }
                $verrousPris[] = $nomDuVerrou;
            }
            $action();
        } finally {
            // libération dans l'ordre inverse de la prise
            foreach (array_reverse($verrousPris) as $nomDuVerrou) {
                $liberer->execute([$nomDuVerrou]);
                $liberer->closeCursor();
            }
        }
    }
}
