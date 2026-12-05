<?php
/*
 * Vue : commun/confidentialite.php
 * Notice de confidentialité (RGPD) : données collectées, durée de conservation, contact.
 */
?>
<section class="banner">
    <h1><?= h($title) ?></h1>
</section>
<article class="panel privacy-notice">
    <h2><?= tr('Compte et accès', 'Account and access') ?></h2>
    <?php if ($demo): ?>
        <p><?= tr('La démonstration utilise une base locale temporaire et des adresses de test. Si tu crées un profil, un témoin dans ce navigateur permet de le retrouver pendant la démonstration.',
            'The demo uses a temporary local database and test addresses. If you create a profile, a cookie lets this browser reopen it during the demo.') ?></p>
    <?php else: ?>
        <p><?= tr('La connexion se fait avec le compte universitaire. XPLab conserve l’adresse associée au compte, les rôles attribués et les préférences d’affichage.',
            'Sign-in uses the university account. XPLab stores the associated email address, assigned roles and display preferences.') ?></p>
    <?php endif ?>
    <h2><?= tr('Profil et participation', 'Profile and participation') ?></h2>
    <p><?= tr('Le profil sert à vérifier l’éligibilité aux études. XPLab enregistre les réservations, la présence et les rétributions associées. Lors d’un consentement, il conserve la version de la notice, la date et l’adresse IP.',
        'The profile is used to check study eligibility. XPLab records bookings, attendance and associated rewards. When consent is given, it retains the notice version, date and IP address.') ?></p>
    <p><?= tr('Si tu joins un justificatif à une candidature, le chercheur chargé de l’étude peut le consulter. XPLab enregistre aussi tes réponses aux questionnaires intégrés et les met à disposition du chercheur.',
        'If you attach a supporting document to an application, the researcher in charge of the study can access it. XPLab also saves your answers to built-in questionnaires and makes them available to the researcher.') ?></p>
    <h2><?= tr('Traçabilité', 'Activity logging') ?></h2>
    <p><?= tr('Le journal enregistre les connexions, l’activité et l’adresse IP pour le suivi des accès et la sécurité du service.',
        'The audit log records sign-ins, activity and IP addresses for access tracking and service security.') ?></p>
    <?php if (filter_var($config['privacy_contact'], FILTER_VALIDATE_EMAIL)): ?>
        <h2><?= tr('Contact', 'Contact') ?></h2>
        <p><?= tr('Pour une question sur tes données personnelles, contacte', 'For questions about your personal data, contact') ?>
            <a href="mailto:<?= h($config['privacy_contact']) ?>"><?= h($config['privacy_contact']) ?></a>.</p>
    <?php endif ?>
    <?php if (isset($_SESSION['onboarding'])): ?>
        <p><a href="<?= h(url('welcome')) ?>"><?= tr('Revenir au formulaire', 'Return to the form') ?></a></p>
    <?php else: ?>
        <p><a href="<?= h($account ? $home : url()) ?>"><?= tr('Revenir à mon espace', 'Return to my area') ?></a></p>
    <?php endif ?>
</article>
