-- complète uniquement la base locale jetable avec des créneaux futurs et des notices fictives.
USE XPLab_SAE3;
SET NAMES utf8mb4;
SET @jour = UTC_DATE() + INTERVAL 2 DAY;
SET @jour_bilan = UTC_DATE() - INTERVAL 2 DAY;

INSERT INTO Experimentation (id_experimentation, id_chercheur, titre, description, date_debut, date_fin,
    validation_requise, age_min, age_max, langue_requise, version_consentement, type_retribution, valeur_retribution)
VALUES
    (11, 1, 'Reconnaissance visuelle à faible contraste',
        'Observe des formes sur un écran calibré et indique lesquelles tu reconnais. La session mesure le temps de réponse selon le contraste.',
        UTC_DATE(), UTC_DATE() + INTERVAL 30 DAY, 1, 18, 65, 'fr', 'demo-v1', 'COUPON', 10),
    (12, 2, 'Écoute de phrases en environnement sonore',
        'Écoute des phrases courtes au casque et identifie les mots entendus à différents niveaux de bruit.',
        UTC_DATE(), UTC_DATE() + INTERVAL 30 DAY, 0, 18, 65, 'fr', 'demo-v1', 'CREDIT', 2),
    (13, 1, 'Mémoire de travail et attention visuelle',
        'Mémorise des suites de formes et réponds à de courts exercices sur ordinateur.',
        UTC_DATE(), UTC_DATE() + INTERVAL 30 DAY, 0, 18, 65, 'fr', 'demo-v1', 'AUCUNE', 0),
    (14, 1, 'Attention soutenue en deux séances',
        'Effectue deux séries de tâches visuelles lors de séances distinctes.',
        UTC_DATE(), UTC_DATE() + INTERVAL 30 DAY, 1, 18, 65, 'fr', 'demo-v1', 'AUCUNE', 0),
    (15, 1, 'Temps de réaction visuelle',
        'Observe les signaux à l’écran et réponds le plus rapidement possible lorsqu’une forme apparaît.',
        @jour_bilan - INTERVAL 7 DAY, @jour_bilan, 1, 18, 65, 'fr', 'demo-v1', 'COUPON', 10);

UPDATE Experimentation
SET min_sessions = 2, max_sessions = 2, duree_minutes = 30, thematique = 'Cognition', lieu = 'Laval'
WHERE id_experimentation = 14;

UPDATE Experimentation SET thematique = 'Cognition', lieu = 'Laval' WHERE id_experimentation IN (11, 13);
UPDATE Experimentation SET thematique = 'Acoustique', lieu = 'Laval' WHERE id_experimentation = 12;
UPDATE Experimentation SET thematique = 'Cognition', lieu = 'Laval', duree_minutes = 45 WHERE id_experimentation = 15;

INSERT INTO Creneau (id_experimentation, numero, id_salle, debut, fin, places)
VALUES
    (11, 1, 1, TIMESTAMP(@jour, '08:30:00'), TIMESTAMP(@jour, '09:15:00'), 4),
    (11, 2, 1, TIMESTAMP(@jour, '10:00:00'), TIMESTAMP(@jour, '10:45:00'), 4),
    (11, 3, 1, TIMESTAMP(@jour + INTERVAL 1 DAY, '08:30:00'), TIMESTAMP(@jour + INTERVAL 1 DAY, '09:15:00'), 4),
    (11, 4, 1, TIMESTAMP(@jour + INTERVAL 7 DAY, '13:00:00'), TIMESTAMP(@jour + INTERVAL 7 DAY, '13:45:00'), 4),
    (12, 1, 2, TIMESTAMP(@jour, '10:00:00'), TIMESTAMP(@jour, '10:30:00'), 4),
    (13, 1, 1, TIMESTAMP(@jour, '13:00:00'), TIMESTAMP(@jour, '13:30:00'), 1),
    (14, 1, 1, TIMESTAMP(@jour + INTERVAL 1 DAY, '14:00:00'), TIMESTAMP(@jour + INTERVAL 1 DAY, '14:30:00'), 5),
    (14, 2, 1, TIMESTAMP(@jour + INTERVAL 3 DAY, '14:00:00'), TIMESTAMP(@jour + INTERVAL 3 DAY, '14:30:00'), 5),
    (14, 3, 1, TIMESTAMP(@jour + INTERVAL 7 DAY, '14:00:00'), TIMESTAMP(@jour + INTERVAL 7 DAY, '14:30:00'), 5),
    (15, 1, 1, TIMESTAMP(@jour_bilan, '14:00:00'), TIMESTAMP(@jour_bilan, '14:45:00'), 4);

INSERT INTO Inscription (id_participant, id_experimentation, statut, consenti_le, ip_consentement, version_consentement, decision_le)
VALUES
    (21, 15, 'VALIDEE', TIMESTAMP(@jour_bilan - INTERVAL 1 DAY, '09:00:00'), '192.0.2.21', 'demo-v1', TIMESTAMP(@jour_bilan - INTERVAL 1 DAY, '10:00:00')),
    (22, 15, 'VALIDEE', TIMESTAMP(@jour_bilan - INTERVAL 1 DAY, '09:00:00'), '192.0.2.22', 'demo-v1', TIMESTAMP(@jour_bilan - INTERVAL 1 DAY, '10:00:00'));

INSERT INTO Reservation (id_participant, id_experimentation, numero, reserve_le, validation_creneau)
SELECT id_participant, id_experimentation, 1, consenti_le, 'VALIDEE'
FROM Inscription WHERE id_experimentation = 15;
