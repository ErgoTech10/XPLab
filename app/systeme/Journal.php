<?php
/*
 * Journal d'activité (exigence CG003 / CA-03) : table JournalActivite.
 * On y enregistre l'acteur, l'adresse IP, la session, la date, les connexions, déconnexions,
 * expirations de session, erreurs de connexion et chaque requête des utilisateurs connectés.
 * Il sert aussi à limiter les tentatives de connexion (protection contre la force brute).
 */
declare(strict_types=1);

final class Journal
{
    /**
     * Ajoute une ligne au journal. Si la base est indisponible, l'événement est écrit dans le journal d'erreurs
     * de PHP pour ne pas perdre la trace.
     */
    public static function event(?PDO $db, string $event, ?int $actor, ?string $session, ?string $page = null, ?string $action = null, ?int $status = null): void
    {
        $adresseIp = self::adresseIp();
        if ($db !== null) {
            try {
                $requete = $db->prepare('INSERT INTO JournalActivite (id_acteur, session_ref, ip, evenement, page, action_nom, statut_http)
                    VALUES (?, ?, ?, ?, ?, ?, ?)');
                $requete->execute([$actor, $session, $adresseIp, $event, $page, $action, $status]);
                return;
            } catch (PDOException) {
                // la base ne répond pas : on passe au journal d'erreurs ci-dessous
            }
        }
        $trace = [
            'application' => 'xplab', 'event' => $event, 'actor' => $actor,
            'session' => $session, 'ip' => $adresseIp, 'page' => $page, 'action' => $action,
            'http' => $status, 'utc' => gmdate(DATE_ATOM),
        ];
        error_log(json_encode($trace, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Protection contre la force brute : au-delà de $limit tentatives de connexion en 10 minutes
     * depuis la même adresse IP, on répond « 429 Trop de requêtes ».
     */
    public static function throttleLogin(PDO $db, int $limit): void
    {
        if ($limit < 1) {
            return; // limitation désactivée
        }
        $adresseIp = self::adresseIp();
        $compter = $db->prepare("SELECT COUNT(*) FROM JournalActivite
            WHERE ip = ? AND evenement = 'connexion_tentative' AND date_utc > UTC_TIMESTAMP() - INTERVAL 10 MINUTE");

        // verrou par adresse IP : deux tentatives simultanées ne peuvent pas passer toutes les deux sous la limite
        BaseDeDonnees::withLocks($db, ['connexion:' . $adresseIp], function () use ($db, $compter, $limit, $adresseIp): void {
            $compter->execute([$adresseIp]);
            $nombreDeTentatives = (int) $compter->fetchColumn();
            $compter->closeCursor();
            if ($nombreDeTentatives >= $limit) {
                http_response_code(429);
                header('Retry-After: 600'); // réessayer dans 10 minutes
                fault('Trop de tentatives. Réessaie dans quelques minutes.', 'Too many attempts. Try again in a few minutes.');
            }
            self::event($db, 'connexion_tentative', null, null);
        });
    }

    /** Note la fin d'une session (déconnexion), une seule fois par session. */
    public static function finishSession(PDO $db, int $actor, string $session): void
    {
        BaseDeDonnees::withLocks($db, ['journal-fin-session'], function () use ($db, $actor, $session): void {
            $requete = $db->prepare("INSERT INTO JournalActivite (id_acteur, session_ref, ip, evenement)
                SELECT ?, ?, ?, 'deconnexion' WHERE NOT EXISTS (SELECT 1 FROM JournalActivite
                    WHERE session_ref = ? AND evenement IN ('deconnexion','expiration'))");
            $requete->execute([$actor, $session, self::adresseIp(), $session]);
        });
    }

    /**
     * Les utilisateurs qui ferment leur navigateur sans se déconnecter laissent une session ouverte.
     * Cette méthode ajoute un événement « expiration » pour chaque session inactive depuis plus de $minutes,
     * daté de la dernière activité + $minutes (l'heure de fin de session réelle).
     * Avec $session : seulement cette session. Renvoie le nombre de sessions clôturées.
     */
    public static function closeExpired(PDO $db, int $minutes, ?string $session = null): int
    {
        $minutes = max(1, $minutes);
        $nombre = 0;
        BaseDeDonnees::withLocks($db, ['journal-fin-session'], function () use ($db, $minutes, $session, &$nombre): void {
            if ($session === null) {
                $filtreSession = '';
                $parametres = [$minutes, $minutes];
            } else {
                $filtreSession = ' AND session_ref = ?';
                $parametres = [$minutes, $session, $minutes];
            }
            // « candidates » : sessions sans déconnexion ni expiration, dont la dernière activité est trop ancienne
            $requete = $db->prepare("INSERT INTO JournalActivite (id_acteur, session_ref, ip, evenement, date_utc)
                SELECT recent.id_acteur, recent.session_ref, recent.ip, 'expiration', candidates.derniere + INTERVAL ? MINUTE
                FROM (SELECT session_ref, MAX(id_journal) AS dernier, MAX(date_utc) AS derniere
                    FROM JournalActivite WHERE session_ref IS NOT NULL AND id_acteur IS NOT NULL $filtreSession
                    GROUP BY session_ref HAVING MAX(evenement IN ('expiration','deconnexion')) = 0
                    AND MAX(date_utc) <= UTC_TIMESTAMP() - INTERVAL ? MINUTE) candidates
                JOIN JournalActivite recent ON recent.id_journal = candidates.dernier");
            $requete->execute($parametres);
            $nombre = $requete->rowCount();
        });
        return $nombre;
    }

    /** Nom de page ou d'action « propre » à mettre dans le journal (sinon null). */
    public static function label(string $value): ?string
    {
        if (preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', $value)) {
            return $value;
        }
        return null;
    }

    /** Adresse IP du visiteur (chaîne vide si elle est invalide). */
    private static function adresseIp(): string
    {
        $adresse = $_SERVER['REMOTE_ADDR'] ?? '';
        if (filter_var($adresse, FILTER_VALIDATE_IP)) {
            return $adresse;
        }
        return '';
    }
}
