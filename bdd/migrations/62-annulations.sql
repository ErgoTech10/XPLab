ALTER TABLE Reservation ADD COLUMN IF NOT EXISTS cause_annulation VARCHAR(12) NULL;

CREATE OR REPLACE TRIGGER xplab_origine_annulation BEFORE UPDATE ON Reservation FOR EACH ROW
BEGIN
    IF OLD.etat <> 'ANNULEE' AND NEW.etat = 'ANNULEE' AND @xplab_procedure = 'pa_annuler_reservation' THEN
        SET NEW.cause_annulation = 'PARTICIPANT';
    END IF;
END;
