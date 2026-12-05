<?php
/*
 * Vue : commun/preferences.php
 * Préférences du compte : langue (français / anglais) et thème (clair / sombre).
 */
?>
<section class="banner"><h1><?= h($title) ?></h1></section>
<section class="panel profile-panel">
    <form class="profile-form settings-form" method="post" action="<?= h(url('preferences')) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <div class="fields">
            <label><?= tr('Langue de l’interface', 'Interface language') ?>
                <select name="locale">
                    <option value="fr" <?= ($_SESSION['lang'] ?? 'fr') === 'fr' ? 'selected' : '' ?> lang="fr">Français</option>
                    <option value="en" <?= ($_SESSION['lang'] ?? 'fr') === 'en' ? 'selected' : '' ?> lang="en">English</option>
                </select>
            </label>
            <label><?= tr('Apparence', 'Appearance') ?>
                <select name="theme">
                    <option value="light" <?= ($_SESSION['theme'] ?? 'light') === 'light' ? 'selected' : '' ?>><?= tr('Clair', 'Light') ?></option>
                    <option value="dark" <?= ($_SESSION['theme'] ?? 'light') === 'dark' ? 'selected' : '' ?>><?= tr('Sombre', 'Dark') ?></option>
                </select>
            </label>
        </div>
        <button class="button" name="action" value="preferences"><?= tr('Enregistrer les préférences', 'Save preferences') ?></button>
    </form>
</section>
