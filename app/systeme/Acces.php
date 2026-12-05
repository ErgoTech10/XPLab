<?php
/*
 * Connexion et déconnexion des utilisateurs.
 *
 * Deux façons d'entrer dans XPLab :
 *   1. le SSO de l'université (serveur CAS) : connexion normale, prévue pour le serveur de l'IUT ;
 *   2. les comptes de démonstration : UNIQUEMENT avec le serveur PHP intégré lancé sur le poste
 *      (scripts/lancer_demo.py), appelé depuis 127.0.0.1. Sur un vrai serveur, ce mode est impossible.
 *
 * Fonctionnement du CAS :
 *   start()    → redirige vers la page de connexion de l'université
 *   identity() → au retour, vérifie le « ticket » auprès du serveur CAS et récupère l'e-mail de la personne
 */
declare(strict_types=1);

final class Acces
{
    private array $config;
    private ?PDO $db = null;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /** Vrai seulement pour la démonstration locale (les 4 conditions sont nécessaires). */
    public function demo(): bool
    {
        $hoteLocal = preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/D', $_SERVER['HTTP_HOST'] ?? '') === 1;
        return $this->config['dev'] === true            // configuration de démonstration
            && PHP_SAPI === 'cli-server'                  // serveur intégré de PHP (pas Apache)
            && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1' // visiteur sur le poste lui-même
            && $hoteLocal;                                // adresse localhost / 127.0.0.1
    }

    /** En démonstration, on peut aussi créer son propre profil participant. */
    public function demoProfiles(): bool
    {
        return $this->demo() && !$this->casConfigured() && $this->config['demo_profile_key'] !== '';
    }

    /**
     * Identifiant du profil de démonstration créé dans ce navigateur (0 sinon).
     * Le cookie contient « identifiant.signature » : la signature HMAC empêche de le falsifier.
     */
    public function demoProfileId(): int
    {
        $cookie = $_COOKIE[session_name() . '_participant'] ?? '';
        if (!$this->demoProfiles() || !is_string($cookie)) {
            return 0;
        }
        if (!preg_match('/\A([1-9][0-9]{0,9})\.([a-f0-9]{64})\z/', $cookie, $morceaux)) {
            return 0;
        }
        $id = positiveId($morceaux[1]);
        if ($id > 0 && hash_equals($this->signatureDuProfil($id), $morceaux[2])) {
            return $id;
        }
        return 0;
    }

    /** Dépose (ou supprime avec null) le cookie du profil de démonstration, valable 7 jours. */
    public function setDemoProfileCookie(?int $id): void
    {
        if ($id === null) {
            $valeur = '';
            $expiration = time() - 3600; // date passée = suppression du cookie
        } else {
            $valeur = $id . '.' . $this->signatureDuProfil($id);
            $expiration = time() + 7 * 86400;
        }
        setcookie(session_name() . '_participant', $valeur, [
            'expires' => $expiration,
            'path' => session_get_cookie_params()['path'],
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /** Vrai si l'adresse du CAS et l'adresse de retour sont configurées (en HTTPS). */
    public function casConfigured(): bool
    {
        return $this->urlHttps($this->config['cas_url']) && $this->urlHttps($this->config['service_url']);
    }

    /** Sites vers lesquels les formulaires peuvent être envoyés (en-tête CSP form-action). */
    public function formSources(): string
    {
        if (!$this->casConfigured()) {
            return "'self'";
        }
        $morceaux = parse_url($this->config['cas_url']);
        $port = '';
        if (isset($morceaux['port'])) {
            $port = ':' . $morceaux['port'];
        }
        return "'self' https://" . $morceaux['host'] . $port;
    }

    /** Début de la connexion : redirige vers la page de connexion de l'université. */
    public function start(): never
    {
        if (!$this->casConfigured()) {
            fault('La connexion universitaire doit être configurée.', 'University sign-in needs to be configured.');
        }
        // jeton « state » à usage unique : on vérifiera au retour que c'est bien NOUS qui avons lancé la connexion
        $state = bin2hex(random_bytes(32));
        $_SESSION['cas'] = ['state' => $state, 'expires' => time() + 300]; // valable 5 minutes
        redirect(rtrim($this->config['cas_url'], '/') . '/login?' . http_build_query(['service' => $this->adresseDeRetour($state)]));
    }

    /** Connexion à la base, utilisée pour le journal d'activité. */
    public function useDatabase(PDO $db): void
    {
        $this->db = $db;
    }

    /**
     * Retour du CAS : vérifie le ticket auprès du serveur de l'université et renvoie ['email', 'prenom', 'nom'].
     * Toute anomalie (jeton state différent, ticket invalide, réponse illisible...) refuse la connexion.
     */
    public function identity(string $ticket, string $state): array
    {
        $demande = $_SESSION['cas'] ?? null;
        unset($_SESSION['cas']); // le jeton ne peut servir qu'une fois

        $demandeValide = $this->casConfigured()
            && $demande !== null
            && $demande['expires'] >= time()
            && hash_equals($demande['state'], $state)
            && preg_match('/^ST-[!-~]{1,509}$/D', $ticket); // format d'un ticket CAS
        if (!$demandeValide) {
            $this->ticketInvalide();
        }

        // appel du serveur CAS en HTTPS, avec vérification de son certificat
        $options = stream_context_create([
            'http' => ['timeout' => 5, 'follow_location' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $adresse = rtrim($this->config['cas_url'], '/') . '/p3/serviceValidate?' . http_build_query([
            'ticket' => $ticket,
            'service' => $this->adresseDeRetour($state),
        ]);
        // le @ évite d'écrire l'adresse (qui contient le ticket) dans les journaux en cas d'erreur réseau
        $xml = @file_get_contents($adresse, false, $options, 0, 32768);
        if ($xml === false || strlen($xml) === 32768 || stripos($xml, '<!DOCTYPE') !== false) {
            $this->ticketInvalide(); // pas de réponse, réponse trop longue ou DOCTYPE (attaque XXE)
        }
        return $this->lireIdentite($xml);
    }

    /** Lit la réponse XML du CAS (protocole CAS 3). */
    private function lireIdentite(string $xml): array
    {
        // LIBXML_NONET : interdit tout accès réseau pendant la lecture du XML
        $reponse = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($reponse === false) {
            $this->ticketInvalide();
        }
        $espaceDeNoms = 'http://www.yale.edu/tp/cas';
        $reponse->registerXPathNamespace('cas', $espaceDeNoms);
        $succes = $reponse->xpath('/cas:serviceResponse/cas:authenticationSuccess');
        if (count($succes ?: []) !== 1) {
            $this->ticketInvalide();
        }

        $contenu = $succes[0]->children($espaceDeNoms);
        if (!isset($contenu->attributes) || trim((string) $contenu->user) === '') {
            $this->ticketInvalide();
        }
        $attributs = $contenu->attributes->children($espaceDeNoms);
        $nomDeLAttributEmail = $this->config['cas_mail_attribute'];
        $attributEmail = $attributs->{$nomDeLAttributEmail};
        $email = trim((string) $attributEmail);
        if (count($attributEmail) !== 1 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->ticketInvalide();
        }

        return [
            'email' => $email,
            'prenom' => trim((string) $attributs->givenName),
            'nom' => trim((string) $attributs->sn),
        ];
    }

    /** Une personne sans compte peut créer un profil participant si son domaine e-mail est autorisé. */
    public function canOnboard(string $email): bool
    {
        $arobase = strrchr($email, '@');
        if ($arobase === false) {
            return false;
        }
        $domaine = strtolower(substr($arobase, 1));
        $domainesAutorises = [];
        foreach ($this->config['cas_allowed_domains'] as $domaineAutorise) {
            $domainesAutorises[] = strtolower($domaineAutorise);
        }
        return $domaine !== '' && in_array($domaine, $domainesAutorises, true);
    }

    /** Connecte un utilisateur. */
    public function signIn(int $id): void
    {
        session_regenerate_id(true); // nouvel identifiant de session (protection contre la fixation de session)
        unset($_SESSION['csrf']);    // nouveau jeton CSRF après la connexion
        $_SESSION['uid'] = $id;
        $_SESSION['last_seen'] = time();
        $_SESSION['session_ref'] = bin2hex(random_bytes(16)); // référence de la session dans le journal
        unset($_SESSION['onboarding']);
        $this->audit('connexion', $id);
    }

    /** Déconnecte l'utilisateur ($expired = true quand c'est à cause de l'inactivité). */
    public function signOut(bool $expired = false): void
    {
        if (isset($_SESSION['uid'])) {
            $reference = $_SESSION['session_ref'] ?? null;
            $evenement = $expired ? 'expiration' : 'deconnexion';
            try {
                if ($reference === null || $this->db === null) {
                    $this->audit($evenement, $_SESSION['uid']);
                } elseif ($expired) {
                    Journal::closeExpired($this->db, (int) $this->config['session_timeout_minutes'], $reference);
                } else {
                    Journal::finishSession($this->db, $_SESSION['uid'], $reference);
                }
            } catch (Throwable) {
                // la base ne répond pas : on garde quand même une trace dans le journal d'erreurs
                Journal::event(null, $evenement, $_SESSION['uid'], $reference);
            }
        }
        unset($_SESSION['uid'], $_SESSION['last_seen'], $_SESSION['csrf'], $_SESSION['cas'], $_SESSION['session_ref'],
            $_SESSION['onboarding'], $_SESSION['questionnaires_ouverts']);
        session_regenerate_id(true);
    }

    /** Ajoute un événement au journal d'activité pour la session en cours. */
    public function audit(string $event, ?int $actor = null): void
    {
        Journal::event($this->db, $event, $actor, $_SESSION['session_ref'] ?? null);
    }

    /** Signature HMAC du cookie de profil de démonstration (clé secrète propre à chaque démo). */
    private function signatureDuProfil(int $id): string
    {
        return hash_hmac('sha256', 'participant:' . $id, $this->config['demo_profile_key']);
    }

    /** Adresse où le CAS renvoie l'utilisateur après sa connexion. */
    private function adresseDeRetour(string $state): string
    {
        return $this->config['service_url'] . '?' . http_build_query(['page' => 'cas', 'state' => $state]);
    }

    /** Adresse HTTPS « simple » : pas de paramètres, d'ancre, ni d'identifiant/mot de passe dans l'URL. */
    private function urlHttps(string $valeur): bool
    {
        $morceaux = parse_url($valeur);
        if ($morceaux === false || ($morceaux['scheme'] ?? '') !== 'https' || !isset($morceaux['host'])) {
            return false;
        }
        if (isset($morceaux['query']) || isset($morceaux['fragment']) || isset($morceaux['user']) || isset($morceaux['pass'])) {
            return false;
        }
        return filter_var($valeur, FILTER_VALIDATE_URL) !== false;
    }

    private function ticketInvalide(): never
    {
        fault('La connexion universitaire a échoué. Réessaie depuis le portail.', 'University sign-in failed. Please start again from the portal.');
    }
}
