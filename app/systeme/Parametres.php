<?php
declare(strict_types=1);

/**
 * Paramètres de l'application modifiables depuis la page « Paramètres » (CA-16 / CG015).
 *
 * Les valeurs sont enregistrées dans un fichier JSON situé hors de la racine web
 * (config/parametres.json par défaut). Elles remplacent celles de config.local.php.
 */
final class Parametres
{
    /** Libellés proposés directement dans la page : texte français d'origine => texte anglais d'origine. */
    public const LIBELLES = [
        'Expérimentations' => 'Experiments',
        'Mes réservations' => 'My bookings',
        'Mon profil' => 'My profile',
        'Documents et questionnaires' => 'Documents and surveys',
        'Mes expérimentations' => 'My experiments',
        'Ressources du laboratoire' => 'Laboratory resources',
        'Notifications' => 'Notifications',
        'Préférences' => 'Preferences',
        'Déconnexion' => 'Sign out',
        'Appliquer les filtres' => 'Apply filters',
        'Enregistrer mon profil' => 'Save my profile',
        'Portail de recherche expérimentale' => 'Experimental research portal',
    ];

    public static function fichier(array $config): string
    {
        return $config['settings_file'] !== '' ? $config['settings_file'] : __DIR__ . '/../../config/parametres.json';
    }

    /** Applique le fichier de paramètres sur la configuration chargée. */
    public static function appliquer(array $config): array
    {
        $config['labels'] = self::libellesSurs($config['labels'] ?? []);
        $chemin = self::fichier($config);
        if (!is_file($chemin) || !($flux = fopen($chemin, 'rb'))) {
            return $config;
        }
        try {
            $enregistre = flock($flux, LOCK_SH) ? json_decode((string) stream_get_contents($flux, 65536), true) : null;
        } finally {
            fclose($flux);
        }
        if (!is_array($enregistre)) {
            return $config;
        }
        foreach (['name' => 50, 'privacy_contact' => 120, 'dsn' => 300, 'db_user' => 80] as $cle => $max) {
            if (is_string($enregistre[$cle] ?? null) && validText($enregistre[$cle], $max)) {
                $config[$cle] = $enregistre[$cle];
            }
        }
        if (is_string($enregistre['db_password'] ?? null)) {
            $config['db_password'] = $enregistre['db_password'];
        }
        foreach (['session_timeout_minutes' => [5, 480], 'login_attempt_limit' => [1, 1000]] as $cle => [$min, $max]) {
            if (is_int($enregistre[$cle] ?? null) && $enregistre[$cle] >= $min && $enregistre[$cle] <= $max) {
                $config[$cle] = $enregistre[$cle];
            }
        }
        if (is_array($enregistre['labels'] ?? null)) {
            foreach (['fr', 'en'] as $langue) {
                $config['labels'][$langue] = array_replace($config['labels'][$langue] ?? [],
                    self::libellesSurs($enregistre['labels'])[$langue] ?? []);
            }
        }
        return $config;
    }

    /** Valeurs affichées dans le formulaire (le mot de passe n'est jamais renvoyé). */
    public static function formulaire(array $config): array
    {
        preg_match('/host=([^;]*)/', $config['dsn'], $hote);
        preg_match('/port=(\d+)/', $config['dsn'], $port);
        preg_match('/dbname=([^;]*)/', $config['dsn'], $base);
        $autres = ['fr' => [], 'en' => []];
        foreach (['fr', 'en'] as $langue) {
            foreach ($config['labels'][$langue] ?? [] as $origine => $texte) {
                if (!array_key_exists($origine, self::LIBELLES)) {
                    $autres[$langue][] = $origine . ' = ' . $texte;
                }
            }
        }
        return [
            'name' => $config['name'],
            'privacy_contact' => $config['privacy_contact'],
            'db_host' => $hote[1] ?? 'localhost',
            'db_port' => $port[1] ?? '3306',
            'db_name' => $base[1] ?? '',
            'db_user' => $config['db_user'],
            'session_timeout_minutes' => (int) $config['session_timeout_minutes'],
            'login_attempt_limit' => (int) $config['login_attempt_limit'],
            'labels' => $config['labels'],
            'autres_fr' => implode("\n", $autres['fr']),
            'autres_en' => implode("\n", $autres['en']),
        ];
    }

    /**
     * Valide le formulaire, teste la base si besoin puis enregistre le fichier.
     * Lève une DomainException avec un message affichable en cas d'erreur.
     */
    public static function enregistrer(array $config, array $saisie): void
    {
        $nom = trim($saisie['name'] ?? '');
        if (!validText($nom, 50)) {
            fault('Le nom de l’application doit faire de 1 à 50 caractères.', 'The application name must be 1 to 50 characters long.');
        }
        $contact = trim($saisie['privacy_contact'] ?? '');
        if (!validText($contact, 120, false)) {
            fault('Le contact de confidentialité dépasse 120 caractères.', 'The privacy contact exceeds 120 characters.');
        }

        $hote = trim($saisie['db_host'] ?? '');
        $base = trim($saisie['db_name'] ?? '');
        $utilisateur = trim($saisie['db_user'] ?? '');
        $port = filter_var($saisie['db_port'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (!preg_match('/^[A-Za-z0-9.\-]{1,100}$/D', $hote) || !preg_match('/^[A-Za-z0-9_\-]{1,64}$/D', $base)
            || !validText($utilisateur, 80) || $port === false) {
            fault('Vérifie l’adresse, le port, le nom de la base et l’utilisateur SQL.', 'Check the database host, port, name and user.');
        }
        $dsn = "mysql:host=$hote;port=$port;dbname=$base;charset=utf8mb4";
        $motDePasse = (string) ($saisie['db_password'] ?? '');
        $motDePasse = $motDePasse === '' ? $config['db_password'] : $motDePasse;
        if ($dsn !== $config['dsn'] || $utilisateur !== $config['db_user'] || $motDePasse !== $config['db_password']) {
            self::testerConnexion($dsn, $utilisateur, $motDePasse);
        }

        $duree = filter_var($saisie['session_timeout_minutes'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 5, 'max_range' => 480]]);
        $tentatives = filter_var($saisie['login_attempt_limit'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($duree === false || $tentatives === false) {
            fault('La durée de session (5 à 480 min) ou le nombre de tentatives (1 à 1000) est invalide.',
                'The session length (5 to 480 min) or the number of attempts (1 to 1000) is invalid.');
        }

        $libelles = ['fr' => [], 'en' => []];
        foreach (array_keys(self::LIBELLES) as $index => $origine) {
            foreach (['fr', 'en'] as $langue) {
                $texte = trim($saisie["label_{$index}_{$langue}"] ?? '');
                if ($texte !== '') {
                    $libelles[$langue][$origine] = $texte;
                }
            }
        }
        foreach (['fr', 'en'] as $langue) {
            foreach (preg_split('/\R/', (string) ($saisie["autres_$langue"] ?? '')) as $ligne) {
                if (trim($ligne) === '') {
                    continue;
                }
                if (!str_contains($ligne, '=')) {
                    fault('Chaque libellé supplémentaire s’écrit « texte d’origine = nouveau texte ».',
                        'Each extra label must be written “original text = new text”.');
                }
                [$origine, $texte] = array_map('trim', explode('=', $ligne, 2));
                $libelles[$langue][$origine] = $texte;
            }
        }
        foreach ($libelles as $liste) {
            foreach ($liste as $origine => $texte) {
                if (!self::libelleValide((string) $origine) || !self::libelleValide($texte)) {
                    fault('Un libellé est vide, dépasse 120 caractères ou contient l’un des caractères < > " &.',
                        'A label is empty, exceeds 120 characters or contains one of < > " &.');
                }
            }
        }

        $donnees = [
            'name' => $nom, 'privacy_contact' => $contact,
            'dsn' => $dsn, 'db_user' => $utilisateur, 'db_password' => $motDePasse,
            'session_timeout_minutes' => $duree, 'login_attempt_limit' => $tentatives,
            'labels' => $libelles,
        ];
        self::ecrire(self::fichier($config), $donnees);
    }

    private static function testerConnexion(string $dsn, string $utilisateur, string $motDePasse): void
    {
        try {
            $essai = new PDO($dsn, $utilisateur, $motDePasse, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
            // vérifie qu'il s'agit bien d'une base XPLab (table du rendu BDD).
            $essai->query('SELECT COUNT(*) FROM Utilisateur')->fetchColumn();
        } catch (PDOException) {
            fault('Connexion impossible avec ces paramètres : rien n’a été modifié.',
                'Connection failed with these settings: nothing was changed.');
        }
    }

    private static function ecrire(string $chemin, array $donnees): void
    {
        $json = json_encode($donnees, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $temporaire = $chemin . '.tmp';
        if (file_put_contents($temporaire, $json, LOCK_EX) !== strlen($json) || !rename($temporaire, $chemin)) {
            @unlink($temporaire);
            throw new RuntimeException('Impossible d’enregistrer les paramètres.');
        }
    }

    private static function libelleValide(string $texte): bool
    {
        return validText($texte, 120) && !preg_match('/[<>"&]/', $texte);
    }

    /** Ne garde que les libellés sûrs à afficher sans échappement (tr() est affiché tel quel). */
    private static function libellesSurs(array $libelles): array
    {
        $sortie = [];
        foreach (['fr', 'en'] as $langue) {
            foreach (is_array($libelles[$langue] ?? null) ? $libelles[$langue] : [] as $origine => $texte) {
                if (is_string($texte) && self::libelleValide((string) $origine) && self::libelleValide($texte)) {
                    $sortie[$langue][(string) $origine] = $texte;
                }
            }
        }
        return $sortie;
    }
}
