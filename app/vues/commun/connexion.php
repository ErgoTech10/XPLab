<?php
/*
 * Vue : commun/connexion.php
 * Portail d'accueil : connexion par le SSO de l'université et, en démonstration locale, accès aux comptes de test.
 */
?>
<section class="portal-card" aria-labelledby="portal-title">
    <div class="portal-heading">
        <span class="portal-brand"><img src="assets/img/xplab-icone.svg" alt="" width="44" height="44"><span class="brand-name">XP<span>Lab</span></span></span>
        <div>
            <h1 id="portal-title"><?= tr('Portail de recherche expérimentale', 'Experimental research portal') ?></h1>
            <p><?= tr('Consulte les études, réserve un créneau ou organise les expérimentations de ton laboratoire.', 'Browse studies, book a session or organise experiments for your laboratory.') ?></p>
        </div>
        <div class="portal-lab">
            <span><?= tr("Laboratoire d'Informatique de l’Université du Mans", 'Le Mans University Computer Science Laboratory') ?></span>
        </div>
    </div>
    <div class="portal-body">
        <div class="portal-signin">
            <h2><?= tr('Se connecter', 'Sign in') ?></h2>
            <p><?= tr('Utilise ton compte Le Mans Université pour accéder à ton espace.', 'Use your Le Mans Université account to access your workspace.') ?></p>
        </div>
        <form method="post" action="<?= h(url()) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <button class="button portal-login" name="action" value="login">
                <?= tr('Connexion avec le SSO universitaire', 'Sign in with university SSO') ?><?= icon('arrow-right') ?>
            </button>
        </form>
        <?php if ($demo): ?>
            <div class="demo-access">
                <h2><?= tr('Démonstration locale', 'Local demo') ?></h2>
                <?php if ($access->demoProfiles()): ?>
                    <?php $resumeProfile = $access->demoProfileId() > 0; ?>
                    <form class="demo-profile-entry" method="post" action="<?= h(url()) ?>">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <button class="button secondary" name="action" value="<?= $resumeProfile ? 'demo-resume' : 'demo-profile' ?>">
                            <?= $resumeProfile ? tr('Reprendre mon profil participant', 'Resume my participant profile')
                                : tr('Créer mon profil participant', 'Create my participant profile') ?><?= icon('arrow-right') ?>
                        </button>
                    </form>
                    <p class="demo-account-label"><?= tr('Ou ouvrir un compte de test', 'Or open a sample account') ?></p>
                <?php elseif (!$access->casConfigured()): ?>
                    <p class="demo-account-label"><?= tr(
                        'Cette ancienne démo est encore ouverte. Lance « Lancer la démo.cmd » et utilise l’adresse indiquée pour créer ton profil.',
                        'An older demo is still open. Run “Lancer la démo.cmd” and use the address it displays to create your profile.'
                    ) ?></p>
                <?php endif ?>
                <form method="post" action="<?= h(url()) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="action" value="demo">
                    <div class="demo-roles">
                        <button class="button secondary role-participant" name="role" value="participant"><?= tr('Participant', 'Participant') ?><?= icon('arrow-up-right') ?></button>
                        <button class="button secondary role-chercheur" name="role" value="researcher"><?= tr('Chercheur', 'Researcher') ?><?= icon('arrow-up-right') ?></button>
                        <button class="button secondary role-gestionnaire" name="role" value="manager"><?= tr('Gestionnaire', 'Lab manager') ?><?= icon('arrow-up-right') ?></button>
                    </div>
                </form>
            </div>
        <?php endif ?>
    </div>
</section>
