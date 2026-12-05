-- Les procédures du rendu pilotent leurs transactions. Ces déclencheurs y ajoutent
-- les écritures demandées par XPLab lorsque le serveur fournit le contexte de l'appel.
DROP TRIGGER IF EXISTS xplab_etude_creee;
CREATE TRIGGER xplab_etude_creee BEFORE INSERT ON Experimentation FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'ec_creer_experimentation' THEN
        SET NEW.statut = 'BROUILLON',
            NEW.description = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.description')),
            NEW.duree_minutes = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.duree')),
            NEW.min_sessions = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.minimum')),
            NEW.max_sessions = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.maximum')),
            NEW.thematique = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.thematique')),
            NEW.lieu = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.lieu')),
            NEW.modalite = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.modalite')),
            NEW.conditions_retribution = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.conditions')),
            NEW.consignes = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.consignes')),
            NEW.criteres_declaratifs = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.criteres')),
            NEW.modifie_le = UTC_TIMESTAMP();
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_decision_inscription;
CREATE TRIGGER xplab_decision_inscription AFTER UPDATE ON Inscription FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'ec_decider_inscription' AND OLD.statut = 'ATTENTE' THEN
        IF NEW.statut = 'REFUSEE' THEN
            UPDATE Reservation SET validation_creneau = 'REFUSEE'
            WHERE id_participant = NEW.id_participant AND id_experimentation = NEW.id_experimentation
                AND etat = 'RESERVEE';
        END IF;
        INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message, courriel_detail)
        SELECT id_utilisateur, JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.acteur')), NEW.id_experimentation,
            'DECISION', JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.titre')),
            JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.message')), JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.courriel'))
        FROM Utilisateur WHERE id_utilisateur = NEW.id_participant AND actif = 1;
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_emargement;
CREATE TRIGGER xplab_emargement BEFORE UPDATE ON Reservation FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'ec_valider_presence' THEN
        SET NEW.emarge_le = UTC_TIMESTAMP(),
            NEW.absence_excusee = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.excusee'));
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_suivi_retribution;
CREATE TRIGGER xplab_suivi_retribution AFTER INSERT ON Retribution FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'ec_valider_presence' THEN
        INSERT INTO SuiviRetribution (id_participant, id_experimentation, numero)
        VALUES (NEW.id_participant, NEW.id_experimentation, NEW.numero);
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_creneau_cree;
CREATE TRIGGER xplab_creneau_cree AFTER INSERT ON Creneau FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'gl_creer_creneau' THEN
        UPDATE PropositionCreneau
        SET statut = 'VALIDEE', id_gestionnaire = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.acteur')),
            traite_le = UTC_TIMESTAMP(), note_technique = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.note')),
            numero_creneau = NEW.numero
        WHERE id_proposition = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.proposition'))
            AND id_experimentation = NEW.id_experimentation AND id_salle = NEW.id_salle
            AND statut = 'ATTENTE' AND accord_le IS NOT NULL;
        IF ROW_COUNT() <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Proposition en attente avec accord requise';
        END IF;
        INSERT INTO AffectationEquipement (id_experimentation, numero, id_equipement)
        SELECT NEW.id_experimentation, NEW.numero, id_equipement FROM Equipement
        WHERE JSON_CONTAINS(@xplab_contexte, CAST(id_equipement AS CHAR), '$.equipements');
        IF ROW_COUNT() <> JSON_LENGTH(@xplab_contexte, '$.equipements') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Equipement selectionne introuvable';
        END IF;
        INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message)
        SELECT id_utilisateur, JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.acteur')), NEW.id_experimentation, 'planning',
            'Créneau validé par le gestionnaire', JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.message'))
        FROM Utilisateur WHERE id_utilisateur = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.chercheur')) AND actif = 1;
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_materiel_affecte;
CREATE TRIGGER xplab_materiel_affecte AFTER INSERT ON AffectationEquipement FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'gl_affecter_equipement' THEN
        DELETE t FROM ReservationTemporaire t
        JOIN ReservationTemporaire c ON c.id_experimentation = t.id_experimentation
            AND c.id_participant = t.id_participant AND c.token = t.token
        WHERE c.id_experimentation = NEW.id_experimentation AND c.numero = NEW.numero;
        INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message)
        SELECT u.id_utilisateur, JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.acteur')), NEW.id_experimentation,
            'planning', 'Créneau mis à jour', JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.message'))
        FROM Experimentation e JOIN Utilisateur u ON u.id_utilisateur = e.id_chercheur
        WHERE e.id_experimentation = NEW.id_experimentation AND u.actif = 1;
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_salle_modifiee;
CREATE TRIGGER xplab_salle_modifiee BEFORE UPDATE ON Salle FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'gl_modifier_salle' THEN
        SET NEW.nom = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.nom')),
            NEW.localisation = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.localisation')),
            NEW.description = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.description'));
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_profil_modifie;
CREATE TRIGGER xplab_profil_modifie BEFORE UPDATE ON Participant FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'pa_modifier_profil' THEN
        SET NEW.contraintes = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.contraintes'));
        DELETE FROM ParticipantLangue WHERE id_participant = NEW.id_utilisateur;
        INSERT INTO ParticipantLangue (id_participant, code_langue)
        SELECT NEW.id_utilisateur, code_langue FROM Langue
        WHERE JSON_CONTAINS(@xplab_contexte, JSON_QUOTE(code_langue), '$.langues');
    END IF;
END;

DROP TRIGGER IF EXISTS xplab_creneau_reserve;
CREATE TRIGGER xplab_creneau_reserve BEFORE INSERT ON Reservation FOR EACH ROW
BEGIN
    IF @xplab_procedure = 'pa_reserver_creneau' THEN
        SET NEW.validation_creneau = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.validation'));
        UPDATE Inscription
        SET consenti_le = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.consenti_le')),
            ip_consentement = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.ip')),
            version_consentement = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.version'))
        WHERE id_participant = NEW.id_participant AND id_experimentation = NEW.id_experimentation
            AND (JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.nouvelle')) = '1'
                OR version_consentement <> JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.version')));
        IF JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.nouvelle')) = '1' THEN
            UPDATE Inscription SET commentaire_participant = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.commentaire'))
            WHERE id_participant = NEW.id_participant AND id_experimentation = NEW.id_experimentation;
        END IF;
        DELETE FROM ReservationTemporaire WHERE id_participant = NEW.id_participant AND id_experimentation = NEW.id_experimentation
            AND token = JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.token'));
        IF ROW_COUNT() <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Selection de creneau invalide';
        END IF;
        INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message, courriel_detail)
        VALUES (NEW.id_participant, NEW.id_participant, NEW.id_experimentation, 'reservation',
            JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.titre')), JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.message')),
            JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.courriel')));
        IF JSON_CONTAINS_PATH(@xplab_contexte, 'one', '$.candidature') THEN
            INSERT INTO Notification (id_destinataire, id_acteur, id_experimentation, type_notification, titre, message)
            SELECT u.id_utilisateur, NEW.id_participant, NEW.id_experimentation, 'candidature', 'Nouvelle demande de participation',
                JSON_UNQUOTE(JSON_EXTRACT(@xplab_contexte, '$.candidature'))
            FROM Experimentation e JOIN Utilisateur u ON u.id_utilisateur = e.id_chercheur
            WHERE e.id_experimentation = NEW.id_experimentation AND u.actif = 1;
        END IF;
    END IF;
END;
