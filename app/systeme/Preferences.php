<?php
/*
 * Préférences de chaque compte : langue (fr / en) et thème (clair / sombre).
 * Elles sont enregistrées en base et recopiées dans la session à la connexion.
 */
declare(strict_types=1);

final class Preferences
{
    /** Recharge dans la session les préférences enregistrées du compte (appelé à la connexion). */
    public static function load(PDO $db, int $actor): void
    {
        $requete = $db->prepare('SELECT langue, theme FROM PreferenceUtilisateur WHERE id_utilisateur = ?');
        $requete->execute([$actor]);
        $preferences = $requete->fetch();
        if ($preferences) {
            $_SESSION['lang'] = $preferences['langue'];
            $_SESSION['theme'] = $preferences['theme'];
        }
    }

    /** Enregistre les préférences (en base et dans la session). */
    public static function save(PDO $db, int $actor, string $locale, string $theme): void
    {
        if (!in_array($locale, ['fr', 'en'], true) || !in_array($theme, ['light', 'dark'], true)) {
            fault('Vérifie les préférences saisies.', 'Check your preferences.');
        }
        // ON DUPLICATE KEY UPDATE : crée la ligne la première fois, puis la met à jour
        $db->prepare('INSERT INTO PreferenceUtilisateur (id_utilisateur, langue, theme) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE langue = VALUES(langue), theme = VALUES(theme)')->execute([$actor, $locale, $theme]);
        $_SESSION['lang'] = $locale;
        $_SESSION['theme'] = $theme;
    }
}
