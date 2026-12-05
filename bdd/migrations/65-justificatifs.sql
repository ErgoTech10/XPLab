ALTER TABLE Experimentation ADD COLUMN IF NOT EXISTS justificatif_requis TINYINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS JustificatifCandidature (
    id_participant INT NOT NULL,
    id_experimentation INT NOT NULL,
    chemin_stockage VARCHAR(250) NOT NULL UNIQUE,
    empreinte CHAR(64) NOT NULL,
    PRIMARY KEY (id_participant, id_experimentation),
    FOREIGN KEY (id_participant, id_experimentation) REFERENCES Inscription(id_participant, id_experimentation)
) ENGINE=InnoDB;

CREATE OR REPLACE TRIGGER xplab_justificatif_candidature AFTER INSERT ON Reservation FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'pa_reserver_creneau' AND JSON_CONTAINS_PATH(@xplab_contexte, 'one', '$.justificatif') THEN
        INSERT INTO JustificatifCandidature (id_participant, id_experimentation, chemin_stockage, empreinte)
        VALUES (NEW.id_participant, NEW.id_experimentation,
            JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.justificatif')), JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.empreinte_justificatif')));
    END IF;
END;

CREATE OR REPLACE TRIGGER xplab_options_modele BEFORE INSERT ON Experimentation FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'ec_creer_experimentation' AND JSON_CONTAINS_PATH(@xplab_contexte, 'one', '$.justificatif_requis') THEN
        SET NEW.justificatif_requis = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.justificatif_requis'));
        IF JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.modele_retribution')) = 'FINANCIERE' THEN
            SET NEW.type_retribution = 'FINANCIERE';
            SET NEW.valeur_retribution = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.modele_valeur'));
        END IF;
    END IF;
END;
