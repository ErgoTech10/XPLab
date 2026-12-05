<?php
/*
 * Vue : participant/profil.php
 * « Mon profil » : date de naissance, genre, langues, lunettes et contraintes.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
    <p><?= tr('Ces informations déterminent les expérimentations auxquelles tu peux participer.', 'This information determines which experiments you can take part in.') ?></p>
</section>
<section class="panel profile-panel">
    <h2><?= h($profile['prenom'] . ' ' . $profile['nom']) ?></h2>
    <p><?= h($profile['email']) ?></p>
    <p><?= tr('Absences injustifiées enregistrées', 'Recorded unexcused absences') ?> · <strong><?= h($participant->unexcusedAbsences()) ?></strong></p>
    <form class="profile-form" method="post" action="<?= h(url('profile')) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <div class="fields">
            <label><?= tr('Date de naissance', 'Date of birth') ?><input type="date" name="birth" min="1900-01-01" max="<?= h(gmdate('Y-m-d')) ?>" value="<?= h($profile['date_naissance']) ?>" required></label>
            <label><?= tr('Genre', 'Gender') ?>
                <select name="gender" required>
                    <option value="" disabled><?= tr('Choisir', 'Choose') ?></option>
                    <?php foreach (['FEMME' => tr('Femme','Woman'), 'HOMME' => tr('Homme','Man'), 'AUTRE' => tr('Autre','Other'), 'NON_PRECISE' => tr('Non précisé','Undisclosed')] as $code => $label): ?>
                        <option value="<?= h($code) ?>" <?= $profile['genre'] === $code ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><?= tr('Port de lunettes', 'Wear glasses') ?><select name="glasses" required>
                <option value="" disabled><?= tr('Choisir', 'Choose') ?></option>
                <option value="1" <?= (int) $profile['porte_lunettes'] === 1 ? 'selected' : '' ?>><?= tr('Oui', 'Yes') ?></option>
                <option value="0" <?= (int) $profile['porte_lunettes'] === 0 ? 'selected' : '' ?>><?= tr('Non', 'No') ?></option>
            </select></label>
        </div>
        <fieldset><legend><?= tr('Langues maîtrisées', 'Languages spoken') ?></legend>
            <div class="language-options">
                <?php foreach ($languages as $language): ?>
                    <label class="check"><input type="checkbox" name="languages[]" value="<?= h($language['code_langue']) ?>" <?= (int) $language['selected'] === 1 ? 'checked' : '' ?>><?= h($language['libelle']) ?></label>
                <?php endforeach ?>
            </div>
        </fieldset>
        <label class="participant-field"><?= tr('Contraintes à signaler (facultatif)', 'Accessibility needs or constraints (optional)') ?>
            <textarea name="constraints" rows="3" maxlength="500"><?= h($profile['contraintes']) ?></textarea>
        </label>
        <?php if ($profile['modifie_le']): ?><p><?= tr('Dernière mise à jour le', 'Last updated on') ?> <?= h(displayDate($profile['modifie_le'])) ?></p><?php endif ?>
        <button class="button" name="action" value="profile"><?= tr('Enregistrer mon profil', 'Save my profile') ?></button>
    </form>
</section>
