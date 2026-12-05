ALTER TABLE Participant ADD COLUMN contraintes VARCHAR(500) NULL;
ALTER TABLE Inscription ADD COLUMN commentaire_participant VARCHAR(500) NULL;

CREATE TABLE ConsentementParticipant (
    id_participant INT NOT NULL,
    id_experimentation INT NOT NULL,
    version_consentement VARCHAR(30) NOT NULL,
    empreinte CHAR(64) NULL,
    consenti_le DATETIME NOT NULL,
    ip_consentement VARCHAR(45) NOT NULL,
    PRIMARY KEY (id_participant, id_experimentation, version_consentement),
    FOREIGN KEY (id_participant) REFERENCES Participant(id_utilisateur),
    FOREIGN KEY (id_experimentation) REFERENCES Experimentation(id_experimentation)
) ENGINE=InnoDB;

-- importe les preuves historiques disponibles sans inventer l'empreinte de leur notice.
INSERT INTO ConsentementParticipant (id_participant, id_experimentation, version_consentement, consenti_le, ip_consentement)
SELECT id_participant, id_experimentation, version_consentement, consenti_le, ip_consentement
FROM Inscription;

CREATE TABLE ReservationTemporaire (
    id_participant INT NOT NULL,
    id_experimentation INT NOT NULL,
    numero INT NOT NULL,
    token CHAR(32) NOT NULL,
    taille_selection SMALLINT UNSIGNED NOT NULL,
    expire_le DATETIME NOT NULL,
    PRIMARY KEY (id_participant, id_experimentation, numero),
    INDEX IX_ReservationTemporaire_Creneau (id_experimentation, numero, expire_le),
    FOREIGN KEY (id_participant) REFERENCES Participant(id_utilisateur),
    FOREIGN KEY (id_experimentation, numero) REFERENCES Creneau(id_experimentation, numero) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ParticipationQuestionnaire (
    id_participant INT NOT NULL,
    id_document INT NOT NULL,
    declare_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    PRIMARY KEY (id_participant, id_document),
    FOREIGN KEY (id_participant) REFERENCES Participant(id_utilisateur),
    FOREIGN KEY (id_document) REFERENCES Document(id_document)
) ENGINE=InnoDB;
