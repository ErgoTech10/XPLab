ALTER TABLE Salle
    ADD COLUMN IF NOT EXISTS localisation VARCHAR(160) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS description VARCHAR(1000) DEFAULT NULL;

ALTER TABLE Equipement
    ADD COLUMN IF NOT EXISTS quantite INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS consignes VARCHAR(1000) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS PropositionCreneau (
    id_proposition INT AUTO_INCREMENT PRIMARY KEY,
    id_experimentation INT NOT NULL,
    id_salle INT NOT NULL,
    id_chercheur INT NOT NULL,
    cree_par INT NOT NULL,
    debut DATETIME NOT NULL,
    fin DATETIME NOT NULL,
    places INT NOT NULL,
    equipements TEXT NOT NULL,
    accord_le DATETIME NULL,
    commentaire VARCHAR(500) NULL,
    statut VARCHAR(10) NOT NULL DEFAULT 'ATTENTE',
    id_gestionnaire INT NULL,
    traite_le DATETIME NULL,
    note_technique VARCHAR(500) NULL,
    numero_creneau INT NULL,
    CONSTRAINT FK_Proposition_Experimentation FOREIGN KEY (id_experimentation)
        REFERENCES Experimentation(id_experimentation) ON DELETE CASCADE,
    CONSTRAINT FK_Proposition_Salle FOREIGN KEY (id_salle) REFERENCES Salle(id_salle),
    CONSTRAINT FK_Proposition_Chercheur FOREIGN KEY (id_chercheur) REFERENCES Chercheur(id_utilisateur),
    CONSTRAINT FK_Proposition_Auteur FOREIGN KEY (cree_par) REFERENCES Utilisateur(id_utilisateur),
    CONSTRAINT FK_Proposition_Gestionnaire FOREIGN KEY (id_gestionnaire) REFERENCES Gestionnaire(id_utilisateur),
    CONSTRAINT CK_Proposition_Plage CHECK (fin > debut AND places > 0),
    CONSTRAINT CK_Proposition_Statut CHECK (statut IN ('ATTENTE','VALIDEE','REFUSEE','ANNULEE'))
) ENGINE=InnoDB;
