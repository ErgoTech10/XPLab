CREATE TABLE IF NOT EXISTS StockCoupon (
    code_coupon VARCHAR(100) PRIMARY KEY,
    id_experimentation INT NOT NULL,
    ajoute_le DATETIME NOT NULL DEFAULT UTC_TIMESTAMP(),
    INDEX idx_coupon_etude (id_experimentation, ajoute_le),
    FOREIGN KEY (id_experimentation) REFERENCES Experimentation(id_experimentation) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE SuiviRetribution
    DROP CONSTRAINT CK_SuiviRetribution_Statut,
    ADD CONSTRAINT CK_SuiviRetribution_Statut CHECK (statut IN ('A_VALIDER', 'VALIDEE', 'TRANSMISE', 'ENREGISTREE'));
