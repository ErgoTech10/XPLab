<?php
/*
 * Modèle « PremiereConnexion » : création du compte d'un nouveau participant
 * (utilisé par app/controleurs/premiere-connexion.php).
 */
declare(strict_types=1);

final class PremiereConnexion
{
    /**
     * Crée en une seule transaction : l'utilisateur, son rôle participant et ses langues.
     * Renvoie l'identifiant du nouveau compte.
     */
    public static function create(PDO $db, string $email, string $first, string $last, string $birth, string $gender, string $glasses, array $languages): int
    {
        $prenom = trim($first);
        $nom = trim($last);

        // --- Vérification des champs ---
        $erreur = false;
        if (!validText($prenom, 80) || !validText($nom, 80)) {
            $erreur = true;
        }
        if (strpbrk($prenom . $nom, "\r\n\t") !== false) {
            $erreur = true; // pas de retour à la ligne ni de tabulation dans un nom
        }
        if (!self::dateDeNaissanceValide($birth)) {
            $erreur = true;
        }
        if (!in_array($gender, ['FEMME', 'HOMME', 'AUTRE', 'NON_PRECISE'], true)) {
            $erreur = true;
        }
        if (!in_array($glasses, ['0', '1'], true)) {
            $erreur = true;
        }
        if ($erreur) {
            fault('Vérifie le nom, le prénom, la date de naissance et les choix du profil.',
                'Check your name, date of birth and profile settings.');
        }

        // les langues cochées doivent exister dans la table Langue
        $languesExistantes = $db->query('SELECT code_langue FROM Langue')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($languages as $langue) {
            if (!is_string($langue) || !in_array($langue, $languesExistantes, true)) {
                fault('Choisis les langues dans la liste.', 'Choose languages from the list.');
            }
        }

        // --- Création du compte ---
        // Le verrou sur l'adresse e-mail empêche de créer deux fois le même compte (double clic par exemple).
        $idNouveauCompte = 0;
        $verrou = 'identite:' . strtolower($email);
        BaseDeDonnees::withLocks($db, [$verrou], function () use ($db, $email, $prenom, $nom, $birth, $gender, $glasses, $languages, &$idNouveauCompte): void {
            $db->beginTransaction();
            try {
                $requete = $db->prepare('SELECT id_utilisateur FROM Utilisateur WHERE email = ?');
                $requete->execute([$email]);
                if ($requete->fetchColumn() !== false) {
                    fault('Ce compte existe déjà. Reviens au portail de connexion.', 'This account already exists. Return to the sign-in portal.');
                }

                $db->prepare('INSERT INTO Utilisateur (prenom, nom, email) VALUES (?, ?, ?)')->execute([$prenom, $nom, $email]);
                $idNouveauCompte = (int) $db->lastInsertId();

                $db->prepare('INSERT INTO Participant (id_utilisateur, date_naissance, genre, porte_lunettes) VALUES (?, ?, ?, ?)')
                    ->execute([$idNouveauCompte, $birth, $gender, $glasses]);

                $ajouterLangue = $db->prepare('INSERT INTO ParticipantLangue (id_participant, code_langue) VALUES (?, ?)');
                foreach (array_unique($languages) as $codeLangue) {
                    $ajouterLangue->execute([$idNouveauCompte, $codeLangue]);
                }

                $db->commit();
            } catch (Throwable $erreurSql) {
                // en cas de problème, on annule tout : pas de compte à moitié créé
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $erreurSql;
            }
        });

        return $idNouveauCompte;
    }

    /** Date au format AAAA-MM-JJ, qui existe vraiment, entre 1900 et aujourd'hui. */
    private static function dateDeNaissanceValide(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return false;
        }
        $dateLue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dateLue === false || $dateLue->format('Y-m-d') !== $date) {
            return false;
        }
        return $date >= '1900-01-01' && $date <= gmdate('Y-m-d');
    }
}
