<?php
/*
 * Fonctions utilitaires utilisées dans toute l'application :
 *   - configuration :          appConfig()
 *   - traduction et affichage : tr(), h(), dates, libellés
 *   - requêtes HTTP :          url(), redirect(), post(), query(), csrf(), flash()
 *   - validation :             positiveId(), validText()
 *   - erreurs :                fault(), serviceUnavailable()
 */
declare(strict_types=1);

require_once __DIR__ . '/Parametres.php';


/* ------------------------------------------------------------------
 * Configuration
 * ------------------------------------------------------------------ */

/**
 * Configuration de l'application, chargée dans cet ordre (la suivante remplace la précédente) :
 *   1. config/config.exemple.php (valeurs par défaut)
 *   2. config/config.local.php, ou le fichier indiqué par la variable d'environnement XPLAB_CONFIG
 *   3. config/parametres.json, modifié depuis la page « Paramètres » du gestionnaire
 * Le résultat est gardé en mémoire (variable static) : les fichiers ne sont lus qu'une fois par requête.
 */
function appConfig(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $valeursParDefaut = require __DIR__ . '/../../config/config.exemple.php';

    $fichierIndique = getenv('XPLAB_CONFIG');
    if ($fichierIndique !== false && $fichierIndique !== '') {
        if (!is_file($fichierIndique)) {
            throw new RuntimeException('Configuration XPLab indisponible.');
        }
        $configuration = (require $fichierIndique) + $valeursParDefaut; // + : complète les clés manquantes
    } else {
        $fichierLocal = __DIR__ . '/../../config/config.local.php';
        if (is_file($fichierLocal)) {
            $configuration = (require $fichierLocal) + $valeursParDefaut;
        } else {
            $configuration = $valeursParDefaut;
        }
    }

    $config = Parametres::appliquer($configuration);
    return $config;
}


/* ------------------------------------------------------------------
 * Traduction et affichage
 * ------------------------------------------------------------------ */

/**
 * Renvoie le texte dans la langue de l'utilisateur : tr('Bonjour', 'Hello').
 * Un libellé personnalisé dans la page Paramètres remplace le texte d'origine.
 */
function tr(string $fr, string $en): string
{
    $langue = 'fr';
    if (($_SESSION['lang'] ?? 'fr') === 'en') {
        $langue = 'en';
    }
    $libellesPersonnalises = appConfig()['labels'];
    if (isset($libellesPersonnalises[$langue][$fr])) {
        return $libellesPersonnalises[$langue][$fr];
    }
    return $langue === 'en' ? $en : $fr;
}

/** Échappe un texte avant de l'afficher dans le HTML (protection contre les failles XSS). */
function h(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Date et heure UTC (format de la base). */
function utcDate(string $value): DateTimeImmutable
{
    return new DateTimeImmutable($value, new DateTimeZone('UTC'));
}

/** Date de la base (UTC) convertie à l'heure de Paris pour l'affichage. */
function parisDate(string $value): DateTimeImmutable
{
    return utcDate($value)->setTimezone(new DateTimeZone('Europe/Paris'));
}

/** Date affichée : « 20/11/2026 » en français, « 20 Nov 2026 » en anglais. */
function displayDate(string $value): string
{
    return parisDate($value)->format(tr('d/m/Y', 'd M Y'));
}

/** Heures affichées : « 14:30 - 15:15 » (heure de Paris). */
function displayHours(string $start, string $end): string
{
    return parisDate($start)->format('H:i') . ' - ' . parisDate($end)->format('H:i');
}

/** État d'une réservation affiché dans « Mes réservations ». */
function statusLabel(array $row): string
{
    if ($row['statut'] === 'REFUSEE') {
        return tr('Refusée', 'Declined');
    }
    if ($row['slot_status'] === 'ANNULE' || $row['etat'] === 'ANNULEE' || $row['statut'] === 'ANNULEE') {
        return tr('Annulée', 'Cancelled');
    }
    if ($row['statut'] === 'ATTENTE') {
        return tr('En attente', 'Pending');
    }
    if ($row['etat'] === 'PRESENT') {
        return tr('Participation validée', 'Attendance confirmed');
    }
    if ($row['etat'] === 'ABSENT') {
        return tr('Absence', 'Absent');
    }
    return tr('Confirmée', 'Confirmed');
}

/** Rétribution affichée : « Coupon de 10 € », « 2 crédit(s) »... */
function rewardLabel(string $type, string $amount): string
{
    // « 10.00 » → « 10 », « 2.50 » → « 2.5 »
    $valeur = $amount;
    if (str_contains($amount, '.')) {
        $valeur = rtrim(rtrim($amount, '0'), '.');
    }

    switch ($type) {
        case 'COUPON':
            return tr('Coupon de ', 'Voucher of ') . $valeur . ' €';
        case 'FINANCIERE':
            return tr('Indemnité de ', 'Compensation of ') . $valeur . ' €';
        case 'CREDIT':
            return $valeur . tr(' crédit(s)', ' credit(s)');
        default:
            return tr('Sans rétribution', 'No reward');
    }
}

/** Traduction des codes enregistrés en base (OUVERTE, BROUILLON, FEMME...) en texte lisible. */
function businessLabel(string $code): string
{
    switch ($code) {
        case 'OUVERTE':
        case 'OUVERT':
            return tr('Ouvert', 'Open');
        case 'BROUILLON':
            return tr('Brouillon', 'Draft');
        case 'ARCHIVEE':
            return tr('Archivée', 'Archived');
        case 'DISPONIBLE':
            return tr('Disponible', 'Available');
        case 'MAINTENANCE':
            return tr('En maintenance', 'Under maintenance');
        case 'HORS_SERVICE':
            return tr('Hors service', 'Out of service');
        case 'FEMME':
            return tr('Femme', 'Woman');
        case 'HOMME':
            return tr('Homme', 'Man');
        case 'AUTRE':
            return tr('Autre', 'Other');
        case 'NON_PRECISE':
            return tr('Non précisé', 'Undisclosed');
        case 'ATTENTE':
            return tr('En attente', 'Pending');
        case 'VALIDEE':
            return tr('Acceptée', 'Accepted');
        case 'REFUSEE':
            return tr('Refusée', 'Declined');
        case 'ANNULEE':
        case 'ANNULE':
            return tr('Annulé', 'Cancelled');
        case 'SUSPENDU':
            return tr('Suspendu', 'Suspended');
        default:
            return $code;
    }
}


/* ------------------------------------------------------------------
 * Requêtes HTTP
 * ------------------------------------------------------------------ */

/** Adresse d'une page : url('study', ['id' => 11]) donne « index.php?page=study&id=11 ». */
function url(string $page = '', array $params = []): string
{
    if ($page === '') {
        return 'index.php';
    }
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

/** Redirige vers une autre page et arrête le script (code 303 : la page suivante est chargée en GET). */
function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/** Valeur d'un champ de formulaire envoyé en POST (chaîne vide s'il est absent ou n'est pas un texte). */
function post(string $key): string
{
    if (isset($_POST[$key]) && is_string($_POST[$key])) {
        return $_POST[$key];
    }
    return '';
}

/** Valeur d'un paramètre de l'URL (?cle=valeur), chaîne vide s'il est absent. */
function query(string $key): string
{
    if (isset($_GET[$key]) && is_string($_GET[$key])) {
        return $_GET[$key];
    }
    return '';
}

/**
 * Jeton CSRF de la session : il est placé dans un champ caché de chaque formulaire et vérifié par index.php.
 * Un site pirate ne peut pas le connaître, donc il ne peut pas envoyer de formulaire à la place de l'utilisateur.
 */
function csrf(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Message affiché une seule fois en haut de la page suivante (« Profil enregistré »...). */
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$type, $message];
}


/* ------------------------------------------------------------------
 * Validation
 * ------------------------------------------------------------------ */

/** Identifiant entier strictement positif, ou 0 si la valeur n'en est pas un (« 12abc », « -3 »...). */
function positiveId(string $value): int
{
    $nombre = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($nombre === false) {
        return 0;
    }
    return $nombre;
}

/**
 * Texte valide : au plus $max caractères et aucun caractère de contrôle (sauf tabulation et retours à la ligne).
 * Un texte vide n'est accepté que si le champ est facultatif.
 */
function validText(string $value, int $max, bool $required = true): bool
{
    if ($value === '') {
        return !$required;
    }
    return preg_match('/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]{1,' . $max . '}$/uD', $value) === 1;
}


/* ------------------------------------------------------------------
 * Erreurs
 * ------------------------------------------------------------------ */

/**
 * Erreur « normale » (formulaire invalide, accès refusé...) : lance une exception avec un message traduit.
 * index.php l'attrape et affiche le message à l'utilisateur.
 */
function fault(string $fr, string $en): never
{
    throw new DomainException(tr($fr, $en));
}

/** Page d'erreur minimale quand la configuration ou la session ne peut pas être chargée. */
function serviceUnavailable(): never
{
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>XPLab indisponible</title>'
        . '<main><h1>XPLab est temporairement indisponible</h1>'
        . '<p>Attends que le serveur soit relancé, puis <a href="index.php">reviens au portail</a>.</p></main></html>';
    exit;
}
