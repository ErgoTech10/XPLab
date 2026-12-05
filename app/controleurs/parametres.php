<?php
declare(strict_types=1);

/*
 * Page « Paramètres de l'application » : index.php?page=settings (exigences CA-16 / CG015).
 * Réservée au gestionnaire. Les réglages sont validés puis enregistrés par la classe Parametres
 * (app/systeme/Parametres.php) dans le fichier config/parametres.json.
 *
 * Fichier inclus par public/index.php.
 */

// Seul le gestionnaire peut ouvrir cette page.
if (!$account['manager']) {
    http_response_code(403);
    fault('Seul le gestionnaire peut modifier les paramètres de l’application.', 'Only the lab manager can change the application settings.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'settings') {
    $saisie = [];
    foreach ($_POST as $cle => $valeur) {
        if (is_string($cle) && is_string($valeur)) {
            $saisie[$cle] = $valeur;
        }
    }
    Parametres::enregistrer($config, $saisie);
    $access->audit('parametres_modifies', $actor);
    flash(tr('Paramètres enregistrés. Ils s’appliquent dès la page suivante.', 'Settings saved. They apply from the next page.'));
    redirect(url('settings'));
}

$view = 'gestionnaire/parametres-application';
$title = tr('Paramètres de l’application', 'Application settings');
$valeurs = Parametres::formulaire($config);
