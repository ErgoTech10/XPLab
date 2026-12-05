ALTER TABLE Experimentation
    ADD COLUMN IF NOT EXISTS duree_minutes INT NULL,
    ADD COLUMN IF NOT EXISTS min_sessions SMALLINT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS max_sessions SMALLINT NULL,
    ADD COLUMN IF NOT EXISTS thematique VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS lieu VARCHAR(120) NULL;

ALTER TABLE Document
    ADD COLUMN IF NOT EXISTS version_consentement VARCHAR(30) NULL,
    ADD COLUMN IF NOT EXISTS url_externe VARCHAR(1000) NULL,
    ADD COLUMN IF NOT EXISTS numero_creneau INT NULL,
    ADD COLUMN IF NOT EXISTS ouvre_le DATETIME NULL,
    ADD COLUMN IF NOT EXISTS ferme_le DATETIME NULL,
    ADD COLUMN IF NOT EXISTS empreinte CHAR(64) NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_document_notice (id_experimentation, version_consentement);

CREATE TABLE IF NOT EXISTS Notification (
    id_notification BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_destinataire INT NOT NULL,
    id_acteur INT NULL,
    id_experimentation INT NULL,
    type_notification VARCHAR(50) NOT NULL,
    titre VARCHAR(180) NOT NULL,
    message TEXT NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    lu_le DATETIME NULL,
    courriel_envoye_le DATETIME NULL,
    courriel_tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
    courriel_prochain_essai_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    INDEX idx_notification_reception (id_destinataire, lu_le, id_notification),
    INDEX idx_notification_envoi (courriel_envoye_le, courriel_prochain_essai_le),
    CONSTRAINT fk_notification_destinataire FOREIGN KEY (id_destinataire) REFERENCES Utilisateur(id_utilisateur),
    CONSTRAINT fk_notification_acteur FOREIGN KEY (id_acteur) REFERENCES Utilisateur(id_utilisateur) ON DELETE SET NULL,
    CONSTRAINT fk_notification_experimentation FOREIGN KEY (id_experimentation) REFERENCES Experimentation(id_experimentation) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS PreferenceUtilisateur (
    id_utilisateur INT PRIMARY KEY,
    langue CHAR(2) NOT NULL,
    theme VARCHAR(5) NOT NULL,
    CONSTRAINT fk_preference_utilisateur FOREIGN KEY (id_utilisateur) REFERENCES Utilisateur(id_utilisateur) ON DELETE CASCADE,
    CHECK (langue IN ('fr','en')),
    CHECK (theme IN ('light','dark'))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS JournalActivite (
    id_journal BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_acteur INT NULL,
    session_ref CHAR(32) NULL,
    ip VARCHAR(45) NOT NULL,
    evenement VARCHAR(40) NOT NULL,
    page VARCHAR(40) NULL,
    action_nom VARCHAR(40) NULL,
    statut_http SMALLINT UNSIGNED NULL,
    date_utc DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    INDEX idx_journal_retention (date_utc),
    INDEX idx_journal_ip (ip, evenement, date_utc)
) ENGINE=InnoDB;
