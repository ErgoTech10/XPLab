<?php
/*
 * Modèle « Documents » : documents rattachés aux études
 * (protocole, notice de consentement, questionnaire, autre document) et justificatifs de candidature.
 *
 * Un document peut être :
 *   - un fichier téléversé (PDF, texte ou bureautique), rangé HORS de la racine web avec un nom aléatoire ;
 *   - un lien HTTPS externe (questionnaire LimeSurvey par exemple) ;
 *   - un questionnaire intégré à XPLab (liste de questions enregistrée en JSON).
 * Les fichiers ne sont jamais servis directement par Apache : ils passent par download(), qui vérifie les droits avant.
 */
declare(strict_types=1);

final class Documents
{
    /** Extensions acceptées et type MIME envoyé au navigateur. */
    private const MEDIA = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=UTF-8',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
    ];

    /** Taille maximale d'un fichier téléversé : 8 Mio. */
    private const TAILLE_MAX = 8 * 1024 * 1024;

    /**
     * Ajoute un document à une étude et renvoie son identifiant.
     * Il faut fournir UNE seule ressource : un fichier, OU un lien, OU des questions.
     * $replaces : identifiant d'un ancien document à retirer (remplacement).
     */
    public static function attach(
        PDO $db,
        array $config,
        int $study,
        string $type,
        string $title,
        ?array $file,
        ?string $externalUrl,
        ?string $consentVersion = null,
        ?int $number = null,
        ?string $opens = null,
        ?string $closes = null,
        string $localQuestions = '',
        ?int $replaces = null
    ): int {
        $titre = trim($title);

        $lien = trim($externalUrl ?? '');
        if ($lien === '') {
            $lien = null;
        }

        $aUnFichier = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        // questions d'un questionnaire XPLab : une par ligne, sans les lignes vides
        $questions = [];
        $lignes = preg_split('/\R/u', trim($localQuestions)) ?: [];
        foreach ($lignes as $ligne) {
            $ligne = trim($ligne);
            if ($ligne !== '') {
                $questions[] = $ligne;
            }
        }

        // --- Vérifications ---
        $nombreDeRessources = 0;
        if ($aUnFichier) {
            $nombreDeRessources++;
        }
        if ($lien !== null) {
            $nombreDeRessources++;
        }
        if (count($questions) > 0) {
            $nombreDeRessources++;
        }
        $typeValide = in_array($type, ['CONSENTEMENT', 'PROTOCOLE', 'QUESTIONNAIRE', 'AUTRE'], true);
        if ($study <= 0 || !$typeValide || !validText($titre, 160) || $nombreDeRessources !== 1) {
            fault('Indique un titre et une seule ressource.', 'Enter a title and provide exactly one resource.');
        }

        if ($lien !== null && ($type === 'CONSENTEMENT' || !self::isHttpsLink($lien))) {
            fault('Utilise un lien HTTPS valide. Une notice de consentement doit être un fichier.',
                'Use a valid HTTPS link. A consent notice must be uploaded as a file.');
        }

        if (count($questions) > 0) {
            $questionsValides = $type === 'QUESTIONNAIRE' && count($questions) <= 12;
            foreach ($questions as $question) {
                if (!validText($question, 240)) {
                    $questionsValides = false;
                }
            }
            if (!$questionsValides) {
                fault('Saisis jusqu’à 12 questions de 240 caractères, une par ligne, pour un questionnaire XPLab.',
                    'Enter up to 12 questions of 240 characters, one per line, for an XPLab survey.');
            }
        }

        // une notice de consentement a obligatoirement un numéro de version
        if ($type === 'CONSENTEMENT') {
            if ($consentVersion === null || !self::isVersion($consentVersion)) {
                fault('Indique une version de notice valide (lettres, chiffres, tirets).', 'Enter a valid notice version (letters, numbers, hyphens).');
            }
        } else {
            $consentVersion = null;
        }

        if ($replaces !== null) {
            self::retire($db, $study, $replaces, $type);
        }

        // un questionnaire peut être lié à un créneau et avoir une période d'ouverture
        if ($number !== null || $opens !== null || $closes !== null) {
            $periodeValide = $type === 'QUESTIONNAIRE';
            if ($opens !== null && !self::isTimestamp($opens)) {
                $periodeValide = false;
            }
            if ($closes !== null && !self::isTimestamp($closes)) {
                $periodeValide = false;
            }
            if ($opens !== null && $closes !== null && $opens >= $closes) {
                $periodeValide = false;
            }
            if (!$periodeValide) {
                fault('Vérifie la période d’ouverture du questionnaire.', 'Check the survey availability period.');
            }
            if ($number !== null) {
                $requete = $db->prepare('SELECT 1 FROM Creneau WHERE id_experimentation = ? AND numero = ? AND statut = \'OUVERT\'');
                $requete->execute([$study, $number]);
                if (!$requete->fetchColumn()) {
                    fault('Le créneau du questionnaire est indisponible.', 'The survey time slot is unavailable.');
                }
            }
        }

        // --- Enregistrement ---
        // chemin_stockage ne peut pas être vide : pour un lien ou des questions, on met un nom unique « external/... »
        $chemin = 'external/' . bin2hex(random_bytes(20));
        $empreinte = null;
        if ($aUnFichier) {
            [$chemin, $empreinte] = self::storeFile($config, $file, $type);
        }

        $questionsEnJson = null;
        if (count($questions) > 0) {
            $questionsEnJson = json_encode($questions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        try {
            $requete = $db->prepare(
                'INSERT INTO Document (id_experimentation, titre, type_document, chemin_stockage, url_externe,
                    version_consentement, empreinte, numero_creneau, ouvre_le, ferme_le, questions_locales)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $requete->execute([$study, $titre, $type, $chemin, $lien, $consentVersion, $empreinte, $number, $opens, $closes, $questionsEnJson]);
            return (int) $db->lastInsertId();
        } catch (Throwable $erreur) {
            // l'enregistrement a échoué : on supprime le fichier déjà copié pour ne pas le laisser orphelin
            self::purge($config, $chemin);
            // erreur MySQL 1062 = doublon : cette version de notice existe déjà
            $estUnDoublon = $erreur instanceof PDOException && ($erreur->errorInfo[1] ?? null) === 1062;
            if ($estUnDoublon && $consentVersion !== null) {
                fault('Cette version de notice existe déjà. Publie une nouvelle version pour modifier le document.',
                    'This notice version already exists. Publish a new version to change the document.');
            }
            throw $erreur;
        }
    }

    /**
     * Retire un document de la liste active (il n'est pas supprimé : on garde l'historique).
     * Une notice de consentement ne peut pas être retirée : on publie une nouvelle version à la place.
     */
    public static function retire(PDO $db, int $study, int $document, ?string $type = null): void
    {
        $requete = $db->prepare("UPDATE Document SET retire_le = UTC_TIMESTAMP()
            WHERE id_experimentation = ? AND id_document = ? AND retire_le IS NULL AND type_document <> 'CONSENTEMENT'
                AND (? IS NULL OR type_document = ?)");
        $requete->execute([$study, $document, $type, $type]);
        if ($requete->rowCount() !== 1) {
            fault('Choisis un document actif de même type. Pour une notice, ajoute une nouvelle version.',
                'Choose an active document of the same type. For a consent notice, upload a new version.');
        }
    }

    /** Documents d'une étude, les plus récents d'abord (sans les documents retirés, sauf si demandé). */
    public static function list(PDO $db, int $study, bool $includeRetired = false): array
    {
        if ($includeRetired) {
            $sql = 'SELECT * FROM Document WHERE id_experimentation = ? ORDER BY depose_le DESC, id_document DESC';
        } else {
            $sql = 'SELECT * FROM Document WHERE id_experimentation = ? AND retire_le IS NULL ORDER BY depose_le DESC, id_document DESC';
        }
        $requete = $db->prepare($sql);
        $requete->execute([$study]);
        return $requete->fetchAll();
    }

    /** Questions d'un questionnaire XPLab (tableau vide pour les autres documents). */
    public static function questions(array $document): array
    {
        if ($document['questions_locales'] === null) {
            return [];
        }
        return json_decode($document['questions_locales'], true, flags: JSON_THROW_ON_ERROR);
    }

    /** Un document, avec le chercheur et le laboratoire de son étude (pour vérifier les droits). */
    public static function find(PDO $db, int $id): ?array
    {
        $requete = $db->prepare('SELECT d.*, e.id_chercheur, e.version_consentement AS version_active, c.id_laboratoire
            FROM Document d JOIN Experimentation e USING (id_experimentation)
            JOIN Chercheur c ON c.id_utilisateur = e.id_chercheur WHERE d.id_document = ?');
        $requete->execute([$id]);
        $document = $requete->fetch();
        if ($document === false) {
            return null;
        }
        return $document;
    }

    /**
     * Notice de consentement d'une étude pour une version donnée.
     * Renvoie son texte (pour un .txt), son identifiant et son empreinte SHA-256, ou null si elle est indisponible.
     * L'empreinte sert de preuve : le participant consent à CE fichier précis.
     */
    public static function notice(PDO $db, array $config, int $study, string $version): ?array
    {
        if (!self::isVersion($version)) {
            return null;
        }
        $requete = $db->prepare('SELECT id_document, chemin_stockage, empreinte FROM Document
            WHERE id_experimentation = ? AND type_document = \'CONSENTEMENT\' AND version_consentement = ?');
        $requete->execute([$study, $version]);
        $document = $requete->fetch();

        if ($document) {
            $chemin = self::file($config, $document['chemin_stockage']);
            $empreinte = false;
            if ($chemin) {
                $empreinte = hash_file('sha256', $chemin);
            }
            // le fichier doit exister et ne pas avoir été modifié depuis son dépôt
            if ($empreinte === false || !hash_equals((string) $document['empreinte'], $empreinte)) {
                return null;
            }
            $texte = null;
            if (str_ends_with($chemin, '.txt')) {
                $texte = self::readText($chemin);
            }
            return ['text' => $texte, 'document' => (int) $document['id_document'], 'hash' => $empreinte];
        }

        // pas de document en base : notice texte de secours (utilisée par la démonstration)
        $cheminDeSecours = self::file($config, "consentements/$study/$version.txt");
        if (!$cheminDeSecours) {
            return null;
        }
        $texte = self::readText($cheminDeSecours);
        if ($texte === null) {
            return null;
        }
        return ['text' => $texte, 'document' => null, 'hash' => hash('sha256', $texte)];
    }

    /**
     * Chemin complet d'un fichier du dossier des documents, ou null s'il n'existe pas.
     * Protection contre la « traversée de répertoire » : on refuse les chemins avec .., \, / au début ou un octet nul,
     * puis on vérifie avec realpath() que le fichier est bien DANS le dossier des documents.
     */
    public static function file(array $config, string $relative): ?string
    {
        if ($config['documents'] === '' || $relative === '') {
            return null;
        }
        if (str_contains($relative, "\0") || str_contains($relative, '\\') || str_starts_with($relative, '/')) {
            return null;
        }
        if (preg_match('~(^|/)\.\.?(/|$)~', $relative)) {
            return null; // « .. » ou « . » dans le chemin
        }

        $dossier = realpath($config['documents']);
        if ($dossier === false) {
            return null;
        }
        $chemin = realpath($dossier . DIRECTORY_SEPARATOR . $relative);
        if ($chemin === false || !str_starts_with($chemin, $dossier . DIRECTORY_SEPARATOR) || !is_file($chemin)) {
            return null;
        }
        return $chemin;
    }

    /** Supprime un fichier téléversé (seulement s'il a bien un nom généré par storeFile()). */
    public static function purge(array $config, string $relative): void
    {
        if (!preg_match('~^uploads/[a-f0-9]{40}\.[a-z]+$~D', $relative) || self::media($relative) === null) {
            return;
        }
        $chemin = self::file($config, $relative);
        if ($chemin) {
            @unlink($chemin);
        }
    }

    /** Type MIME d'après l'extension du fichier, ou null si l'extension n'est pas acceptée. */
    public static function media(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return self::MEDIA[$extension] ?? null;
    }

    /** Enregistre le justificatif d'une candidature (mêmes règles qu'une notice : PDF ou texte). */
    public static function storeJustification(array $config, array $file): array
    {
        return self::storeFile($config, $file, 'CONSENTEMENT');
    }

    /**
     * Envoie un fichier au navigateur puis arrête le script.
     * $document vaut null quand l'accès est refusé : on répond alors « introuvable » (404).
     */
    public static function download(array $config, ?array $document): never
    {
        $chemin = null;
        if ($document !== null) {
            $chemin = self::file($config, $document['chemin_stockage']);
        }
        $typeMime = null;
        if ($chemin) {
            $typeMime = self::media($chemin);
        }

        $disponible = $chemin && $typeMime !== null;
        // si une empreinte est enregistrée, le fichier ne doit pas avoir été modifié
        if ($disponible && $document['empreinte'] !== null) {
            $disponible = hash_equals($document['empreinte'], (string) hash_file('sha256', $chemin));
        }
        if (!$disponible) {
            http_response_code(404);
            fault('Ce document est introuvable ou indisponible dans ton espace.', 'This document is unavailable in your area.');
        }

        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        header('Content-Type: ' . $typeMime);
        header('Content-Security-Policy: sandbox'); // même ouvert dans le navigateur, le fichier ne peut rien exécuter
        header('Content-Disposition: attachment; filename="document.' . $extension . '"; filename*=UTF-8\'\''
            . rawurlencode($document['titre'] . '.' . $extension));
        header('Content-Length: ' . filesize($chemin));
        session_write_close();
        readfile($chemin);
        exit;
    }

    /** Lien HTTPS valide, sans identifiant/mot de passe ni caractère suspect. */
    public static function isHttpsLink(string $url): bool
    {
        if (strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $morceaux = parse_url($url);
        if (strtolower($morceaux['scheme'] ?? '') !== 'https' || !isset($morceaux['host'])) {
            return false;
        }
        if (isset($morceaux['user']) || isset($morceaux['pass'])) {
            return false;
        }
        // pas d'antislash, d'espace ni de caractère de contrôle
        return !preg_match('/[\\\\\x00-\x20\x7f]/', $url);
    }

    /** Version de notice : lettres, chiffres, _ et -, 30 caractères au maximum. */
    private static function isVersion(string $version): bool
    {
        return preg_match('/^[a-zA-Z0-9_-]{1,30}$/D', $version) === 1;
    }

    /** Date et heure au format AAAA-MM-JJ HH:MM:SS, qui existe vraiment. */
    private static function isTimestamp(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }

    /** Contenu d'un fichier texte UTF-8 de moins de 32 Kio, ou null. */
    private static function readText(string $path): ?string
    {
        $texte = file_get_contents($path, false, null, 0, 32768);
        if ($texte === false || strlen($texte) >= 32768) {
            return null;
        }
        $texte = trim($texte);
        if (!validText($texte, 32767)) {
            return null;
        }
        return $texte;
    }

    /**
     * Vérifie puis range un fichier téléversé. Renvoie [chemin relatif, empreinte SHA-256].
     * On vérifie le CONTENU et pas seulement l'extension (un script renommé en .pdf est refusé).
     */
    private static function storeFile(array $config, array $file, string $type): array
    {
        $fichierTemporaire = $file['tmp_name'] ?? '';
        $taille = $file['size'] ?? 0;
        $envoiCorrect = ($file['error'] ?? null) === UPLOAD_ERR_OK && is_string($fichierTemporaire) && is_uploaded_file($fichierTemporaire);
        if (!$envoiCorrect || $taille > self::TAILLE_MAX || $taille <= 0) {
            fault('Le fichier doit être téléversé correctement et faire au plus 8 Mio.',
                'Upload a valid file up to 8 MiB.');
        }

        $nomDOrigine = is_string($file['name'] ?? null) ? $file['name'] : '';
        $extension = strtolower(pathinfo($nomDOrigine, PATHINFO_EXTENSION));

        if ($extension === 'pdf') {
            // un vrai PDF commence toujours par « %PDF- »
            $valide = file_get_contents($fichierTemporaire, false, null, 0, 5) === '%PDF-';
        } elseif ($extension === 'txt') {
            $valide = self::readText($fichierTemporaire) !== null;
        } else {
            // documents bureautiques : interdits pour une notice de consentement
            $valide = $type !== 'CONSENTEMENT' && self::validOfficeFile($fichierTemporaire, $extension);
        }
        if (!$valide) {
            if ($type === 'CONSENTEMENT') {
                fault('Pour une notice de consentement, choisis un PDF ou un texte UTF-8 de moins de 32 Kio.',
                    'For a consent notice, choose a PDF or UTF-8 text under 32 KiB.');
            }
            fault('Choisis un PDF, un texte UTF-8 de moins de 32 Kio ou un document bureautique sans macros.',
                'Choose a PDF, UTF-8 text under 32 KiB or a macro-free office document.');
        }

        // dossier de stockage (créé au besoin)
        $dossier = rtrim($config['documents'], '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if ($config['documents'] === '') {
            throw new RuntimeException('Stockage documentaire indisponible.');
        }
        if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            throw new RuntimeException('Stockage documentaire indisponible.');
        }

        // sécurité : le dossier ne doit surtout pas être accessible depuis le web (dans public/)
        $dossierReel = realpath($dossier);
        $dossierPublic = realpath(__DIR__ . '/../../public');
        if ($dossierReel === false || $dossierPublic === false) {
            throw new RuntimeException('Le stockage documentaire doit être hors de la racine web.');
        }
        if ($dossierReel === $dossierPublic || str_starts_with($dossierReel, $dossierPublic . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Le stockage documentaire doit être hors de la racine web.');
        }

        // nom aléatoire : impossible à deviner, et le nom d'origine ne sert jamais de chemin
        $nomDuFichier = bin2hex(random_bytes(20)) . '.' . $extension;
        $empreinte = hash_file('sha256', $fichierTemporaire);
        if ($empreinte === false || !move_uploaded_file($fichierTemporaire, $dossier . DIRECTORY_SEPARATOR . $nomDuFichier)) {
            throw new RuntimeException('Écriture du document impossible.');
        }
        return ['uploads/' . $nomDuFichier, $empreinte];
    }

    /**
     * Vérifie qu'un fichier bureautique (Word, Excel, PowerPoint, LibreOffice) est valide et SANS macros.
     * Ces fichiers sont des archives ZIP : on regarde leur contenu.
     */
    private static function validOfficeFile(string $path, string $extension): bool
    {
        // fichier qui doit obligatoirement se trouver dans l'archive selon le format
        $fichierObligatoire = [
            'docx' => 'word/document.xml',
            'xlsx' => 'xl/workbook.xml',
            'pptx' => 'ppt/presentation.xml',
            'odt' => 'content.xml',
            'ods' => 'content.xml',
            'odp' => 'content.xml',
        ];
        if (!isset($fichierObligatoire[$extension]) || !class_exists(ZipArchive::class)) {
            return false;
        }

        $archive = new ZipArchive();
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            if ($archive->numFiles > 2000 || $archive->locateName($fichierObligatoire[$extension]) === false) {
                return false;
            }
            // présence de macros (VBA pour Microsoft, Basic ou scripts pour LibreOffice) : refusé
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $nom = strtolower((string) $archive->getNameIndex($i));
                if (str_contains($nom, 'vbaproject') || str_starts_with($nom, 'basic/') || str_starts_with($nom, 'scripts/')) {
                    return false;
                }
            }
            if (in_array($extension, ['odt', 'ods', 'odp'], true)) {
                // LibreOffice : le fichier « mimetype » indique le vrai type du document
                return $archive->getFromName('mimetype', 300) === self::MEDIA[$extension];
            }
            // Microsoft Office : refuse les formats « macroEnabled »
            $types = $archive->getFromName('[Content_Types].xml', 32768);
            return $types !== false && !str_contains(strtolower($types), 'macroenabled');
        } finally {
            $archive->close();
        }
    }
}
