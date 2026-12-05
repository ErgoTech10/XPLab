ALTER TABLE Notification
    ADD COLUMN IF NOT EXISTS id_communication INT NULL,
    ADD CONSTRAINT FK_Notification_Communication FOREIGN KEY (id_communication)
        REFERENCES CommunicationEtude(id_communication) ON DELETE SET NULL;
