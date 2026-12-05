<?php
/*
 * Retour de la page de connexion de l'université (SSO / CAS) : index.php?page=cas&ticket=...&state=...
 *
 * Le serveur CAS renvoie un « ticket ». On vérifie ce ticket auprès du CAS (Acces::identity),
 * ce qui nous donne l'adresse e-mail de la personne. Ensuite :
 *   - si un compte XPLab existe avec cet e-mail, on connecte la personne ;
 *   - sinon, si son domaine est autorisé, on l'envoie créer son profil participant ;
 *   - sinon, la connexion est refusée.
 *
 * Remarque : le SSO n'est pas raccordé pour la SAÉ, mais le code reste prêt.
 * Fichier inclus par public/index.php.
 */
declare(strict_types=1);

try {
    if ($db === null) {
        $db = BaseDeDonnees::connect($config);
    }
    $access->useDatabase($db);

    $identite = $access->identity(query('ticket'), query('state'));
    $idUtilisateur = BaseDeDonnees::activeUser($db, $identite['email']);

    if (!$idUtilisateur) {
        // pas encore de compte : création d'un profil participant si le domaine est autorisé
        if (!$access->canOnboard($identite['email'])) {
            fault('Aucun compte actif XPLab ne correspond à cette identité universitaire.',
                'No active XPLab account matches this university identity.');
        }
        $access->signOut();
        $_SESSION['onboarding'] = $identite;
        $_SESSION['onboarding']['expires'] = time() + 600; // 10 minutes pour remplir le formulaire
        $access->audit('identite_universitaire_verifiee');
        redirect(url('welcome'));
    }

    // compte existant : connexion
    $access->signIn($idUtilisateur);
    Preferences::load($db, $idUtilisateur);
    redirect(url());
} catch (DomainException $erreur) {
    // ticket invalide, expiré ou identité refusée : on le note dans le journal (CG003)
    $access->audit('connexion_refusee');
    flash($erreur->getMessage(), 'error');
    redirect(url());
}
