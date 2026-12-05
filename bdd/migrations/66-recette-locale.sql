CREATE INDEX IF NOT EXISTS idx_journal_session ON JournalActivite (session_ref, evenement, date_utc);
CREATE INDEX IF NOT EXISTS idx_creneau_catalogue ON Creneau (statut, debut, id_experimentation);
