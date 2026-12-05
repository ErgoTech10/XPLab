<?php
/*
 * Modèle « Notifications » : avertir les utilisateurs (décision, changement de créneau, rétribution, message...).
 *
 * Une notification est d'abord enregistrée dans la table Notification (visible dans XPLab, page Notifications).
 * Le script scripts/envoyer_notifications.php peut ensuite l'envoyer aussi par courriel (méthode deliver()).
 */
declare(strict_types=1);

final class Notifications
{
    /** Type des notifications urgentes (créneau annulé ou déplacé) : envoyées en premier par courriel. */
    public const URGENT_PLANNING = 'planning_urgent';

    /**
     * Crée une notification pour un utilisateur (seulement si son compte est actif).
     * $mailExcerpt : court texte ajouté au courriel (par exemple la date et la salle d'une convocation).
     */
    public static function send(
        PDO $db, int $recipient, string $type, string $title, string $body, ?int $study = null,
        ?int $actor = null, ?string $mailExcerpt = null, ?int $communication = null
    ): void {
        if (!validText($type, 50) || !validText($title, 180) || !validText($body, 6000)) {
            throw new DomainException(tr('Le texte de la notification est trop long ou invalide.', 'The notification text is too long or invalid.'));
        }
        // un extrait de courriel trop long ou invalide est simplement ignoré
        if ($mailExcerpt !== null && !validText($mailExcerpt, 1000)) {
            $mailExcerpt = null;
        }

        $requete = $db->prepare('INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message, courriel_detail, id_communication)
            SELECT id_utilisateur, ?, ?, ?, ?, ?, ?, ? FROM Utilisateur WHERE id_utilisateur = ? AND actif = 1');
        $requete->execute([$actor, $study, $type, $title, $body, $mailExcerpt, $communication, $recipient]);
    }

    /** Envoie la même notification à tous les participants inscrits sur un créneau. */
    public static function toSlot(
        PDO $db, int $study, int $number, string $type, string $title, string $body,
        ?int $actor = null, ?string $mailExcerpt = null
    ): void {
        $requete = $db->prepare('SELECT r.id_participant FROM Reservation r JOIN Inscription i USING (id_participant, id_experimentation)
            WHERE r.id_experimentation = ? AND r.numero = ? AND r.etat = \'RESERVEE\' AND i.statut IN (\'ATTENTE\', \'VALIDEE\')');
        $requete->execute([$study, $number]);
        $participants = $requete->fetchAll(PDO::FETCH_COLUMN);

        foreach ($participants as $idParticipant) {
            self::send($db, (int) $idParticipant, $type, $title, $body, $study, $actor, $mailExcerpt);
        }
    }

    /** Envoie la même notification à tous les participants inscrits (ou en attente) à une étude. */
    public static function toStudy(PDO $db, int $study, string $type, string $title, string $body, ?int $actor = null): void
    {
        $requete = $db->prepare("SELECT id_participant FROM Inscription WHERE id_experimentation = ? AND statut IN ('ATTENTE', 'VALIDEE')");
        $requete->execute([$study]);
        $participants = $requete->fetchAll(PDO::FETCH_COLUMN);

        foreach ($participants as $idParticipant) {
            self::send($db, (int) $idParticipant, $type, $title, $body, $study, $actor);
        }
    }

    /** Nombre de notifications non lues (pastille du menu). */
    public static function unread(PDO $db, int $recipient): int
    {
        $requete = $db->prepare('SELECT COUNT(*) FROM Notification WHERE id_destinataire = ? AND lu_le IS NULL');
        $requete->execute([$recipient]);
        return (int) $requete->fetchColumn();
    }

    /**
     * Notifications d'un utilisateur, les plus récentes d'abord.
     * On en lit 26 : la page en affiche 25, la 26e sert seulement à savoir s'il existe une page suivante.
     */
    public static function inbox(PDO $db, int $recipient, int $offset): array
    {
        $requete = $db->prepare('SELECT id_notification, titre, message, cree_le, lu_le, type_notification FROM Notification
            WHERE id_destinataire = :recipient ORDER BY id_notification DESC LIMIT 26 OFFSET :offset');
        $requete->bindValue('recipient', $recipient, PDO::PARAM_INT);
        $requete->bindValue('offset', $offset, PDO::PARAM_INT);
        $requete->execute();

        $notifications = [];
        foreach ($requete->fetchAll() as $ligne) {
            $notifications[] = self::traduire($ligne);
        }
        return $notifications;
    }

    /**
     * Les notifications automatiques sont enregistrées en français.
     * Si l'interface est en anglais, on traduit le titre et les morceaux de phrase connus.
     * Les messages écrits par les chercheurs restent dans la langue de leur auteur.
     */
    private static function traduire(array $notification): array
    {
        $langue = $_SESSION['lang'] ?? 'fr';
        if ($langue !== 'en' || strtoupper($notification['type_notification']) === 'MESSAGE') {
            return $notification;
        }

        $titresEnAnglais = [
            'Candidature acceptée' => 'Application accepted',
            'Candidature refusée' => 'Application declined',
            'Demande de participation enregistrée' => 'Application submitted',
            'Réservation confirmée' => 'Booking confirmed',
            'Nouvelle demande de participation' => 'New application',
            'Créneau confirmé' => 'Time slot confirmed',
            'Créneau non retenu' => 'Time slot declined',
            'Nouveau créneau attribué' => 'New time slot assigned',
            'Créneau annulé' => 'Time slot cancelled',
            'Créneau modifié' => 'Time slot changed',
            'Créneau suspendu' => 'Time slot suspended',
            'Créneau mis à jour' => 'Time slot updated',
            'Créneau validé par le gestionnaire' => 'Time slot approved by the lab manager',
            'Demande de créneau refusée' => 'Time slot request declined',
            'Demande de créneau à traiter' => 'New time slot request',
            'Accord du chercheur reçu' => 'Researcher approval received',
            'Accord requis pour un créneau proposé' => 'Proposed time slot needs approval',
            'Salle indisponible' => 'Room unavailable',
            'Équipement indisponible' => 'Equipment unavailable',
            'Incident matériel' => 'Equipment incident',
            'Rétribution disponible' => 'Reward available',
            'Rétribution enregistrée' => 'Reward recorded',
            'Indemnité enregistrée' => 'Compensation recorded',
        ];
        $titre = $notification['titre'];
        $notification['titre'] = tr($titre, $titresEnAnglais[$titre] ?? $titre);

        $texte = $notification['message'];
        $type = $notification['type_notification'];

        if ($type === 'reservation') {
            $texte = preg_replace('/ · En attente de validation\.$/u', ' · Awaiting approval.', $texte);
            $texte = preg_replace('/(\d{2}\/\d{2}\/\d{4}) à (\d{2}:\d{2})/u', '$1 at $2', $texte);
            $texte = preg_replace('/ - à distance(?=\s*(?:;|·|\.|$))/u', ' - remote', $texte);
        } elseif ($type === 'candidature') {
            $texte = preg_replace('/^Une demande de participation est à traiter pour « (.+) »\.$/us', 'Review the new application for “$1”.', $texte);
        } elseif ($type === 'DECISION' || $type === self::URGENT_PLANNING) {
            $texte = preg_replace('/(\d{2}:\d{2}) \(heure de Paris\)/u', '$1 (Paris time)', $texte);
            $texte = preg_replace('/\nConsulte ton calendrier pour suivre la validation de tes créneaux\.$/u',
                "\nCheck your schedule for time slot approval.", $texte);
        } elseif (strtoupper($type) === 'RETRIBUTION') {
            // ligne 2 : la rétribution, ligne 3 : éventuellement le code du bon
            $lignes = explode("\n", $texte);
            if (isset($lignes[1])) {
                $lignes[1] = strtr($lignes[1], ['Coupon de ' => 'Voucher of ', 'Indemnité de ' => 'Compensation of ', ' crédit(s)' => ' credit(s)']);
            }
            if (isset($lignes[2]) && str_starts_with($lignes[2], 'Code du bon : ')) {
                $lignes[2] = 'Voucher code: ' . substr($lignes[2], strlen('Code du bon : '));
            }
            $texte = implode("\n", $lignes);
        }

        // preg_replace renvoie null en cas d'erreur : on garde alors le texte d'origine
        if ($texte !== null) {
            $notification['message'] = $texte;
        }
        return $notification;
    }

    /** Marque une notification comme lue, ou toutes si $id vaut null. */
    public static function markRead(PDO $db, int $recipient, ?int $id): void
    {
        $sql = 'UPDATE Notification SET lu_le = UTC_TIMESTAMP() WHERE id_destinataire = ? AND lu_le IS NULL';
        $parametres = [$recipient];
        if ($id !== null) {
            $sql .= ' AND id_notification = ?';
            $parametres[] = $id;
        }
        $db->prepare($sql)->execute($parametres);
    }

    /**
     * Envoie par courriel les notifications en attente (100 au maximum par appel, les urgentes d'abord).
     * $transport est la fonction qui envoie réellement le courriel (mail() sur le serveur).
     * En cas d'échec, on réessaie 15 minutes plus tard, 5 fois au maximum.
     * Renvoie le nombre de courriels envoyés et en échec.
     */
    public static function deliver(PDO $db, array $config, callable $transport): array
    {
        if (!$config['mail_enabled']) {
            return ['sent' => 0, 'failed' => 0, 'enabled' => false];
        }
        $expediteur = $config['mail_from'];
        if (!filter_var($expediteur, FILTER_VALIDATE_EMAIL) || !Documents::isHttpsLink($config['public_url'])) {
            throw new RuntimeException('Renseigner l’expéditeur et l’URL publique HTTPS dans la configuration.');
        }

        $totaux = ['sent' => 0, 'failed' => 0, 'enabled' => true];

        // le verrou empêche deux envois en même temps (et donc des courriels en double)
        BaseDeDonnees::withLocks($db, ['notification-mailer'], function () use ($db, $config, $expediteur, $transport, &$totaux): void {
            $fileDAttente = $db->prepare('SELECT n.id_notification, n.type_notification, n.courriel_detail, u.email FROM Notification n
                JOIN Utilisateur u ON u.id_utilisateur = n.id_destinataire
                WHERE u.actif = 1 AND n.courriel_envoye_le IS NULL AND n.courriel_tentatives < 5
                    AND n.courriel_prochain_essai_le <= UTC_TIMESTAMP()
                ORDER BY (n.type_notification = ?) DESC, n.id_notification LIMIT 100');
            $fileDAttente->execute([self::URGENT_PLANNING]);

            $marquerEnvoye = $db->prepare('UPDATE Notification SET courriel_envoye_le = UTC_TIMESTAMP() WHERE id_notification = ?');
            $reessayerPlusTard = $db->prepare('UPDATE Notification SET courriel_tentatives = courriel_tentatives + 1,
                courriel_prochain_essai_le = UTC_TIMESTAMP() + INTERVAL 15 MINUTE WHERE id_notification = ?');

            foreach ($fileDAttente->fetchAll() as $notification) {
                // Le courriel annonce seulement la notification : le contenu complet reste dans XPLab (données personnelles).
                $sujet = '=?UTF-8?B?' . base64_encode($config['name'] . ' - Nouvelle notification') . '?=';
                $detail = '';
                if ($notification['courriel_detail'] !== null) {
                    $detail = $notification['courriel_detail'] . "\n\n";
                }
                $corps = "Une nouvelle notification est disponible.\nA new notification is available.\n\n" . $detail . $config['public_url'];

                $entetes = ['From' => $expediteur, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8'];
                if ($notification['type_notification'] === self::URGENT_PLANNING) {
                    $entetes['Importance'] = 'high';
                }

                $envoye = filter_var($notification['email'], FILTER_VALIDATE_EMAIL)
                    && $transport($notification['email'], $sujet, $corps, $entetes);
                if ($envoye) {
                    $marquerEnvoye->execute([$notification['id_notification']]);
                    $totaux['sent']++;
                } else {
                    $reessayerPlusTard->execute([$notification['id_notification']]);
                    $totaux['failed']++;
                }
            }
        });

        return $totaux;
    }
}
