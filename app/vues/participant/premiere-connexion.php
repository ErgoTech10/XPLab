<?php
/*
 * Vue : participant/premiere-connexion.php
 * Formulaire de création du profil participant (première connexion). Préparé par app/controleurs/premiere-connexion.php.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('Ces informations servent à proposer les expérimentations compatibles avec ton profil.', 'This information is used to show experiments that match your profile.') ?></p>
</section>
<section class="panel profile-panel">
    <?php if ($demoProfile): ?>
        <p><?= tr('Utilise des données de test. Ce navigateur retrouvera ton profil après déconnexion, jusqu’à l’arrêt de la démonstration.',
            'Use test data. This browser can reopen your profile after sign-out until the demo stops.') ?></p>
    <?php else: ?>
        <p><?= tr('Compte universitaire vérifié', 'Verified university account') ?> · <strong><?= h($pending['email']) ?></strong></p>
    <?php endif ?>
    <form class="profile-form" method="post" action="<?= h(url('welcome')) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <div class="fields">
            <label><?= tr('Prénom', 'First name') ?><input name="first" autocomplete="given-name" maxlength="80" value="<?= h($draft['first'] ?? $pending['prenom']) ?>" required></label>
            <label><?= tr('Nom', 'Last name') ?><input name="last" autocomplete="family-name" maxlength="80" value="<?= h($draft['last'] ?? $pending['nom']) ?>" required></label>
        </div>
        <div class="fields">
            <label><?= tr('Date de naissance', 'Date of birth') ?><input type="date" name="birth" min="1900-01-01" max="<?= h(gmdate('Y-m-d')) ?>" value="<?= h($draft['birth'] ?? '') ?>" required></label>
            <label><?= tr('Genre', 'Gender') ?><select name="gender" required>
                <option value="" disabled><?= tr('Choisir', 'Choose') ?></option>
                <?php foreach (['NON_PRECISE' => tr('Non précisé', 'Undisclosed'), 'FEMME' => tr('Femme', 'Woman'), 'HOMME' => tr('Homme', 'Man'), 'AUTRE' => tr('Autre', 'Other')] as $code => $label): ?>
                    <option value="<?= h($code) ?>" <?= ($draft['gender'] ?? 'NON_PRECISE') === $code ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <label><?= tr('Porte des lunettes ou des lentilles', 'Wears glasses or contact lenses') ?><select name="glasses" required>
                <option value=""><?= tr('Choisir', 'Choose') ?></option>
                <option value="1" <?= ($draft['glasses'] ?? '') === '1' ? 'selected' : '' ?>><?= tr('Oui', 'Yes') ?></option>
                <option value="0" <?= ($draft['glasses'] ?? '') === '0' ? 'selected' : '' ?>><?= tr('Non', 'No') ?></option>
            </select></label>
        </div>
        <fieldset><legend><?= tr('Langues maîtrisées', 'Languages spoken') ?></legend>
            <div class="language-options">
                <?php foreach ($languageOptions as $language): ?>
                    <label class="check"><input type="checkbox" name="languages[]" value="<?= h($language['code_langue']) ?>" <?= in_array($language['code_langue'], $draft['languages'] ?? [], true) ? 'checked' : '' ?>><?= h($language['libelle']) ?></label>
                <?php endforeach ?>
            </div>
        </fieldset>
        <label class="check"><input type="checkbox" name="ack" value="1" <?= !empty($draft['ack']) ? 'checked' : '' ?> required><?= tr('J’ai pris connaissance de la notice de confidentialité.', 'I have read the privacy notice.') ?></label>
        <div class="row-actions">
            <button class="button" name="action" value="onboard"><?= tr('Créer mon profil', 'Create my profile') ?></button>
            <button class="button secondary" name="action" value="read-privacy" formnovalidate><?= tr('Lire la notice de confidentialité', 'Read the privacy notice') ?></button>
        </div>
        <?php if ($demoProfile): ?>
            <a class="text-link" href="<?= h(url()) ?>"><?= tr('Retour au portail', 'Back to the portal') ?></a>
        <?php endif ?>
    </form>
</section>
