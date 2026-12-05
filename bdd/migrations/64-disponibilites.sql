ALTER TABLE Equipement ADD CONSTRAINT CK_Equipement_Unite CHECK (quantite = 1);

ALTER TABLE Creneau
    DROP CONSTRAINT CK_Creneau_Statut,
    ADD CONSTRAINT CK_Creneau_Statut CHECK (statut IN ('OUVERT','ANNULE','SUSPENDU'));

CREATE TABLE IF NOT EXISTS HoraireLaboratoire (
    id_laboratoire INT NOT NULL,
    jour TINYINT UNSIGNED NOT NULL,
    ouverture TIME NOT NULL,
    fermeture TIME NOT NULL,
    PRIMARY KEY (id_laboratoire, jour),
    FOREIGN KEY (id_laboratoire) REFERENCES Laboratoire(id_laboratoire),
    CHECK (jour BETWEEN 1 AND 7 AND ouverture < fermeture)
) ENGINE=InnoDB;

INSERT IGNORE INTO HoraireLaboratoire (id_laboratoire, jour, ouverture, fermeture)
SELECT id_laboratoire, jour, '08:00:00', '18:00:00' FROM Laboratoire
CROSS JOIN (SELECT 1 AS jour UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5) semaine;

CREATE TABLE IF NOT EXISTS EtatRessource (
    id_etat BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_ressource VARCHAR(10) NOT NULL,
    id_ressource INT NOT NULL,
    depuis DATETIME(6) NOT NULL DEFAULT UTC_TIMESTAMP(6),
    etat VARCHAR(15) NOT NULL,
    INDEX idx_etat_ressource (type_ressource, id_ressource, depuis, id_etat),
    CHECK (type_ressource IN ('room','equipment'))
) ENGINE=InnoDB;

INSERT INTO EtatRessource (type_ressource, id_ressource, depuis, etat)
SELECT 'room', s.id_salle, LEAST(COALESCE(MIN(c.debut), UTC_TIMESTAMP()), UTC_TIMESTAMP()), s.etat
FROM Salle s LEFT JOIN Creneau c USING (id_salle)
WHERE NOT EXISTS (SELECT 1 FROM EtatRessource h WHERE h.type_ressource = 'room' AND h.id_ressource = s.id_salle)
GROUP BY s.id_salle, s.etat;

INSERT INTO EtatRessource (type_ressource, id_ressource, depuis, etat)
SELECT 'equipment', m.id_equipement, LEAST(COALESCE(MIN(c.debut), UTC_TIMESTAMP()), UTC_TIMESTAMP()), m.etat
FROM Equipement m LEFT JOIN AffectationEquipement a USING (id_equipement)
LEFT JOIN Creneau c ON c.id_experimentation = a.id_experimentation AND c.numero = a.numero
WHERE NOT EXISTS (SELECT 1 FROM EtatRessource h WHERE h.type_ressource = 'equipment' AND h.id_ressource = m.id_equipement)
GROUP BY m.id_equipement, m.etat;

CREATE OR REPLACE TRIGGER xplab_historique_nouvelle_salle AFTER INSERT ON Salle FOR EACH ROW
    INSERT INTO EtatRessource (type_ressource, id_ressource, etat) VALUES ('room', NEW.id_salle, NEW.etat);

CREATE OR REPLACE TRIGGER xplab_historique_etat_salle AFTER UPDATE ON Salle FOR EACH ROW
BEGIN
    IF OLD.etat <> NEW.etat THEN
        INSERT INTO EtatRessource (type_ressource, id_ressource, etat) VALUES ('room', NEW.id_salle, NEW.etat);
    END IF;
END;

CREATE OR REPLACE TRIGGER xplab_historique_supprimer_salle AFTER DELETE ON Salle FOR EACH ROW
    DELETE FROM EtatRessource WHERE type_ressource = 'room' AND id_ressource = OLD.id_salle;

CREATE OR REPLACE TRIGGER xplab_historique_nouvel_equipement AFTER INSERT ON Equipement FOR EACH ROW
    INSERT INTO EtatRessource (type_ressource, id_ressource, etat) VALUES ('equipment', NEW.id_equipement, NEW.etat);

CREATE OR REPLACE TRIGGER xplab_historique_etat_equipement AFTER UPDATE ON Equipement FOR EACH ROW
BEGIN
    IF OLD.etat <> NEW.etat THEN
        INSERT INTO EtatRessource (type_ressource, id_ressource, etat) VALUES ('equipment', NEW.id_equipement, NEW.etat);
    END IF;
END;

CREATE OR REPLACE TRIGGER xplab_historique_supprimer_equipement AFTER DELETE ON Equipement FOR EACH ROW
    DELETE FROM EtatRessource WHERE type_ressource = 'equipment' AND id_ressource = OLD.id_equipement;
