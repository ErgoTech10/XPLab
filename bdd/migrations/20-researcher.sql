ALTER TABLE Experimentation
    ADD COLUMN modalite VARCHAR(12) NOT NULL DEFAULT 'PRESENTIEL',
    ADD COLUMN conditions_retribution VARCHAR(500) NULL,
    ADD COLUMN consignes VARCHAR(1000) NULL,
    ADD COLUMN criteres_declaratifs VARCHAR(500) NULL,
    ADD COLUMN modifie_le DATETIME NULL,
    ADD CONSTRAINT CK_Experimentation_Modalite CHECK (modalite IN ('PRESENTIEL', 'DISTANCIEL'));

ALTER TABLE Creneau
    MODIFY COLUMN id_salle INT NULL,
    ADD COLUMN lien_virtuel VARCHAR(250) NULL,
    ADD COLUMN motif_annulation VARCHAR(250) NULL,
    ADD CONSTRAINT CK_Creneau_Lieu CHECK (
        (id_salle IS NOT NULL AND lien_virtuel IS NULL)
        OR (id_salle IS NULL AND lien_virtuel IS NOT NULL)
    );

ALTER TABLE Reservation
    ADD COLUMN validation_creneau VARCHAR(8) NOT NULL DEFAULT 'VALIDEE',
    ADD COLUMN absence_excusee TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN emarge_le DATETIME NULL,
    ADD CONSTRAINT CK_Reservation_Validation CHECK (validation_creneau IN ('ATTENTE', 'VALIDEE', 'REFUSEE')),
    ADD CONSTRAINT CK_Reservation_Absence CHECK (absence_excusee IN (0, 1) AND (absence_excusee = 0 OR etat = 'ABSENT'));

ALTER TABLE Experimentation
    DROP CONSTRAINT CK_Experimentation_Retribution,
    ADD CONSTRAINT CK_Experimentation_Retribution
        CHECK ((type_retribution = 'AUCUNE' AND valeur_retribution = 0)
            OR (type_retribution IN ('COUPON', 'CREDIT', 'FINANCIERE') AND valeur_retribution > 0));

ALTER TABLE Retribution
    DROP CONSTRAINT CK_Retribution_TypeValeur,
    ADD CONSTRAINT CK_Retribution_TypeValeur
        CHECK (type_retribution IN ('COUPON', 'CREDIT', 'FINANCIERE') AND valeur > 0);

CREATE TABLE IncidentSession (
    id_incident INT AUTO_INCREMENT PRIMARY KEY,
    id_experimentation INT NOT NULL,
    numero INT NOT NULL,
    id_equipement INT NULL,
    nature VARCHAR(20) NOT NULL,
    description VARCHAR(1500) NOT NULL,
    signale_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    CONSTRAINT FK_IncidentSession_Creneau FOREIGN KEY (id_experimentation, numero)
        REFERENCES Creneau (id_experimentation, numero),
    CONSTRAINT FK_IncidentSession_Equipement FOREIGN KEY (id_equipement)
        REFERENCES Equipement (id_equipement) ON DELETE SET NULL,
    CONSTRAINT CK_IncidentSession_Nature CHECK (nature IN ('MATERIEL', 'LOGICIEL', 'ABANDON', 'AUTRE'))
) ENGINE=InnoDB;

CREATE TABLE SuiviRetribution (
    id_participant INT NOT NULL,
    id_experimentation INT NOT NULL,
    numero INT NOT NULL,
    statut VARCHAR(10) NOT NULL DEFAULT 'A_VALIDER',
    valide_le DATETIME NULL,
    emis_le DATETIME NULL,
    code_coupon VARCHAR(100) NULL UNIQUE,
    PRIMARY KEY (id_participant, id_experimentation, numero),
    CONSTRAINT FK_SuiviRetribution_Retribution FOREIGN KEY (id_participant, id_experimentation, numero)
        REFERENCES Retribution (id_participant, id_experimentation, numero),
    CONSTRAINT CK_SuiviRetribution_Statut CHECK (statut IN ('A_VALIDER', 'VALIDEE', 'TRANSMISE'))
) ENGINE=InnoDB;

CREATE TABLE CommunicationEtude (
    id_communication INT AUTO_INCREMENT PRIMARY KEY,
    id_experimentation INT NOT NULL,
    id_participant INT NULL,
    numero INT NULL,
    objet VARCHAR(120) NOT NULL,
    corps VARCHAR(2000) NOT NULL,
    destinataires INT NOT NULL,
    envoye_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    CONSTRAINT FK_CommunicationEtude_Experimentation FOREIGN KEY (id_experimentation)
        REFERENCES Experimentation (id_experimentation),
    CONSTRAINT FK_CommunicationEtude_Participant FOREIGN KEY (id_participant)
        REFERENCES Participant (id_utilisateur)
) ENGINE=InnoDB;
