<?php

return [
    'name' => 'XPLab',
    'dsn' => 'mysql:host=localhost;dbname=sae;charset=utf8mb4',
    'db_user' => 'etu',
    'db_password' => '',
    'documents' => __DIR__ . '/../stockage/documents',
    'dev' => false,
    'settings_file' => '', // fichier JSON de la page Paramètres (vide = config/parametres.json).
    'demo_profile_key' => '', // clé propre à chaque instance de démonstration.
    'cas_url' => '',
    'service_url' => '', // URL HTTPS canonique de public/index.php enregistrée dans CAS.
    'cas_mail_attribute' => 'mail',
    'cas_allowed_domains' => [], // domaines universitaires autorisés à créer un profil participant.
    'session_timeout_minutes' => 30,
    'login_attempt_limit' => 20,
    'mail_enabled' => false,
    'mail_from' => '',
    'public_url' => '',
    'privacy_contact' => '',
    'labels' => [], // traductions personnalisées : langue => [libellé français source => texte].
    'audit_retention_days' => 90,
    'notification_retention_days' => 365,
];
