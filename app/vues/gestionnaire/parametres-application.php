<?php
/*
 * Vue : gestionnaire/parametres-application.php
 * Page « Paramètres de l'application » (CA-16) : base de données, nom, règles de connexion, libellés.
 */
// une section repliée s'ouvre d'elle-même quand le dernier enregistrement a échoué à cause de l'un de ses champs.
$erreur = ($noticeFlash[0] ?? '') === 'error' ? (string) $noticeFlash[1] : '';
// $ouvrir(['base', 'SQL']) renvoie « open » si le message d'erreur contient un de ces mots
$ouvrir = function (array $mots) use ($erreur): string {
    if ($erreur === '') {
        return '';
    }
    foreach ($mots as $mot) {
        if (stripos($erreur, $mot) !== false) {
            return 'open';
        }
    }
    return '';
};
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('Ces réglages remplacent ceux du fichier de configuration du serveur. Laisse un libellé vide pour garder le texte d’origine.', 'These settings override the server configuration file. Leave a label empty to keep the original text.') ?></p>
</section>
<section class="panel settings-panel">
    <form class="profile-form" method="post" action="<?= h(url('settings')) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">

        <details class="form-section" open>
            <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Application', 'Application') ?></summary>
            <div class="fields">
                <label><?= tr('Nom de l’application', 'Application name') ?>
                    <input name="name" maxlength="50" required value="<?= h($valeurs['name']) ?>"></label>
                <label><?= tr('Contact pour la confidentialité (RGPD)', 'Privacy contact (GDPR)') ?>
                    <input name="privacy_contact" maxlength="120" value="<?= h($valeurs['privacy_contact']) ?>"></label>
            </div>
        </details>

        <details class="form-section" <?= $ouvrir(['base', 'SQL', 'database', 'Connexion impossible', 'Connection failed']) ?>>
            <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Base de données', 'Database') ?>
                <span class="subtle"><?= h($valeurs['db_name'] . ' · ' . $valeurs['db_host']) ?></span></summary>
            <p><?= tr('La connexion est testée avant l’enregistrement. Si elle échoue, rien n’est modifié.', 'The connection is tested before saving. If it fails, nothing is changed.') ?></p>
            <div class="fields">
                <label><?= tr('Adresse du serveur', 'Server address') ?>
                    <input name="db_host" maxlength="100" required value="<?= h($valeurs['db_host']) ?>" autocomplete="off"></label>
                <label><?= tr('Port', 'Port') ?>
                    <input name="db_port" type="number" min="1" max="65535" required value="<?= h($valeurs['db_port']) ?>"></label>
                <label><?= tr('Nom de la base', 'Database name') ?>
                    <input name="db_name" maxlength="64" required value="<?= h($valeurs['db_name']) ?>" autocomplete="off"></label>
                <label><?= tr('Utilisateur SQL', 'SQL user') ?>
                    <input name="db_user" maxlength="80" required value="<?= h($valeurs['db_user']) ?>" autocomplete="off"></label>
                <label><?= tr('Mot de passe SQL (vide = inchangé)', 'SQL password (empty = unchanged)') ?>
                    <input name="db_password" type="password" maxlength="200" autocomplete="new-password"></label>
            </div>
        </details>

        <details class="form-section" <?= $ouvrir(['session', 'tentatives', 'attempts']) ?>>
            <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Règles de connexion', 'Sign-in rules') ?>
                <span class="subtle"><?= h($valeurs['session_timeout_minutes']) ?> min · <?= h($valeurs['login_attempt_limit']) ?> <?= tr('tentatives', 'attempts') ?></span></summary>
            <div class="fields">
                <label><?= tr('Déconnexion après inactivité (minutes)', 'Sign out after inactivity (minutes)') ?>
                    <input name="session_timeout_minutes" type="number" min="5" max="480" required value="<?= h($valeurs['session_timeout_minutes']) ?>"></label>
                <label><?= tr('Tentatives de connexion autorisées (par 10 minutes)', 'Sign-in attempts allowed (per 10 minutes)') ?>
                    <input name="login_attempt_limit" type="number" min="1" max="1000" required value="<?= h($valeurs['login_attempt_limit']) ?>"></label>
            </div>
        </details>

        <details class="form-section" <?= $ouvrir(['libellé', 'label']) ?>>
            <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Libellés de l’interface', 'Interface labels') ?></summary>
            <?php foreach (array_keys(Parametres::LIBELLES) as $index => $origine): ?>
                <div class="fields">
                    <label><?= tr('Français', 'French') ?> · « <?= h($origine) ?> »
                        <input name="label_<?= $index ?>_fr" maxlength="120" value="<?= h($valeurs['labels']['fr'][$origine] ?? '') ?>" placeholder="<?= h($origine) ?>"></label>
                    <label><?= tr('Anglais', 'English') ?> · « <?= h(Parametres::LIBELLES[$origine]) ?> »
                        <input name="label_<?= $index ?>_en" maxlength="120" value="<?= h($valeurs['labels']['en'][$origine] ?? '') ?>" placeholder="<?= h(Parametres::LIBELLES[$origine]) ?>"></label>
                </div>
            <?php endforeach ?>
            <p><?= tr('Autres libellés : une ligne par texte, au format « texte français d’origine = nouveau texte ».', 'Other labels: one line per text, written “original French text = new text”.') ?></p>
            <div class="fields">
                <label><?= tr('Autres libellés en français', 'Other French labels') ?>
                    <textarea name="autres_fr" rows="4"><?= h($valeurs['autres_fr']) ?></textarea></label>
                <label><?= tr('Autres libellés en anglais', 'Other English labels') ?>
                    <textarea name="autres_en" rows="4"><?= h($valeurs['autres_en']) ?></textarea></label>
            </div>
        </details>

        <div class="row-actions">
            <button class="button" name="action" value="settings"><?= tr('Enregistrer les paramètres', 'Save settings') ?></button>
        </div>
    </form>
</section>
