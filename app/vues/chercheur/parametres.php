<?php
/*
 * Vue : chercheur/parametres.php
 * Onglet « Paramètres et documents » : formulaire de l'étude en sections repliables, publication, documents.
 */
$documents = Documents::list($db, $studyId);
// $value('titre') : valeur actuelle d'un champ de l'étude, déjà échappée pour le HTML
$value = function (string $champ) use ($study): string {
    return h($study[$champ] ?? '');
};
$textFields = [
    'titre' => [tr('Titre', 'Title'), 160, true],
    'thematique' => [tr('Thématique', 'Topic'), 120, false],
    'lieu' => [tr('Lieu ou espace de passation', 'Location or session space'), 120, false],
];
$genres = ['FEMME', 'HOMME', 'AUTRE', 'NON_PRECISE'];
?>
<section class="panel">
    <h2><?= tr('Paramètres', 'Settings') ?></h2>
    <?php if ($editable): ?>
        <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <details class="form-section" open>
                <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Description et calendrier', 'Description and schedule') ?></summary>
            <div class="fields">
                <?php foreach ($textFields as $key => [$label, $length, $required]): ?>
                    <label><?= h($label) ?><input name="<?= h($key) ?>" value="<?= $value($key) ?>" maxlength="<?= $length ?>" <?= $required ? 'required' : '' ?>></label>
                <?php endforeach ?>
            </div>
            <div class="fields">
                <label><?= tr('Description', 'Description') ?><textarea name="description" rows="4" maxlength="1000" required><?= $value('description') ?></textarea></label>
                <label><?= tr('Consignes de passation', 'Session instructions') ?><textarea name="consignes" rows="4" maxlength="1000"><?= $value('consignes') ?></textarea></label>
            </div>
            <fieldset>
                <legend><?= tr('Dates et sessions', 'Dates and sessions') ?></legend>
                <div class="fields">
                    <label><?= tr('Date de début', 'Start date') ?><input type="date" name="date_debut" value="<?= $value('date_debut') ?>" required></label>
                    <label><?= tr('Date de fin', 'End date') ?><input type="date" name="date_fin" value="<?= $value('date_fin') ?>" required></label>
                    <label><?= tr('Durée en minutes', 'Duration in minutes') ?><input type="number" name="duree_minutes" min="1" max="1440" value="<?= $value('duree_minutes') ?>" <?= $study['statut'] === 'BROUILLON' || $study['duree_minutes'] !== null ? 'required' : '' ?>></label>
                    <label><?= tr('Sessions minimum', 'Minimum sessions') ?><input type="number" name="min_sessions" min="1" max="100" value="<?= $value('min_sessions') ?>" required></label>
                    <label><?= tr('Sessions maximum', 'Maximum sessions') ?><input type="number" name="max_sessions" min="1" max="100" value="<?= $value('max_sessions') ?>"></label>
                    <label><?= tr('Modalité', 'Format') ?><select name="modalite">
                        <option value="PRESENTIEL"><?= tr('En présentiel', 'In person') ?></option>
                        <option value="DISTANCIEL" <?= $study['modalite'] === 'DISTANCIEL' ? 'selected' : '' ?>><?= tr('À distance', 'Online') ?></option>
                    </select></label>
                </div>
            </fieldset>
            </details>
            <details class="form-section">
                <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Critères d’éligibilité', 'Eligibility criteria') ?>
                    <span class="subtle"><?= h($study['age_min'] . '-' . $study['age_max'] . ' ' . tr('ans', 'years')) ?></span></summary>
                <div class="fields">
                    <label><?= tr('Âge minimum', 'Minimum age') ?><input type="number" name="age_min" min="0" max="120" value="<?= $value('age_min') ?>" required></label>
                    <label><?= tr('Âge maximum', 'Maximum age') ?><input type="number" name="age_max" min="0" max="120" value="<?= $value('age_max') ?>" required></label>
                    <label><?= tr('Genre requis', 'Required gender') ?><select name="genre_requis">
                        <option value=""><?= tr('Sans restriction', 'No restriction') ?></option>
                        <?php foreach ($genres as $key): ?><option value="<?= h($key) ?>" <?= $study['genre_requis'] === $key ? 'selected' : '' ?>><?= h(businessLabel($key)) ?></option><?php endforeach ?>
                    </select></label>
                    <label><?= tr('Langue requise', 'Required language') ?><select name="langue_requise">
                        <option value=""><?= tr('Sans restriction', 'No restriction') ?></option>
                        <?php foreach ($researcher->languages() as $language): ?>
                            <option value="<?= h($language['code_langue']) ?>" <?= $study['langue_requise'] === $language['code_langue'] ? 'selected' : '' ?>><?= h($language['libelle']) ?></option>
                        <?php endforeach ?>
                    </select></label>
                    <label><?= tr('Lunettes autorisées', 'Glasses allowed') ?><select name="lunettes_autorisees">
                        <option value="1"><?= tr('Oui', 'Yes') ?></option><option value="0" <?= !(int) $study['lunettes_autorisees'] ? 'selected' : '' ?>><?= tr('Non', 'No') ?></option>
                    </select></label>
                    <label><?= tr('Validation par le chercheur', 'Researcher approval') ?><select name="validation_requise">
                        <option value="0"><?= tr('Réservation directe', 'Direct booking') ?></option>
                        <option value="1" <?= (int) $study['validation_requise'] ? 'selected' : '' ?>><?= tr('Validation requise', 'Approval required') ?></option>
                    </select></label>
                    <label><?= tr('Justificatif à joindre à la candidature', 'Supporting document required with the application') ?><select name="justificatif_requis">
                        <option value="0"><?= tr('Facultatif', 'Optional') ?></option>
                        <option value="1" <?= (int) $study['justificatif_requis'] ? 'selected' : '' ?>><?= tr('Obligatoire', 'Required') ?></option>
                    </select></label>
                </div>
                <div class="fields"><label><?= tr('Critères déclaratifs à confirmer par le participant', 'Eligibility criteria to be confirmed by the participant') ?><textarea name="criteres_declaratifs" rows="2" maxlength="500"><?= $value('criteres_declaratifs') ?></textarea></label></div>
            </details>
            <details class="form-section">
                <summary><?= icon('chevron-down', 'chevron') ?><?= tr('Rétribution et consentement', 'Reward and consent') ?>
                    <span class="subtle"><?= h(rewardLabel($study['type_retribution'], (string) $study['valeur_retribution'])) ?></span></summary>
                <div class="fields">
                    <label><?= tr('Type de rétribution', 'Reward type') ?><select name="type_retribution">
                        <?php foreach (['AUCUNE' => tr('Aucune', 'None'), 'COUPON' => tr('Bon d’achat', 'Voucher'), 'CREDIT' => tr('Crédits', 'Credits'), 'FINANCIERE' => tr('Indemnité financière', 'Financial compensation')] as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $study['type_retribution'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach ?>
                    </select></label>
                    <label><?= tr('Valeur unitaire', 'Unit amount') ?><input type="number" name="valeur_retribution" min="0" step="0.01" value="<?= $value('valeur_retribution') ?>" required></label>
                    <label><?= tr('Version de la notice de consentement', 'Consent notice version') ?>
                        <input name="version_consentement" value="<?= $value('version_consentement') ?>" pattern="[A-Za-z0-9_\-]{1,30}" maxlength="30" required <?= $study['statut'] === 'OUVERTE' ? 'readonly' : '' ?>>
                    </label>
                </div>
                <div class="fields"><label><?= tr('Conditions d’obtention', 'Reward conditions') ?><textarea name="conditions_retribution" rows="2" maxlength="500"><?= $value('conditions_retribution') ?></textarea></label></div>
            </details>
            <button class="button" name="action" value="settings"><?= tr('Enregistrer les paramètres', 'Save settings') ?></button>
        </form>
    <?php else: ?>
        <p><?= h($study['description']) ?></p>
        <dl class="facts">
            <div><dt><?= tr('Période', 'Date range') ?></dt><dd><?= $value('date_debut') ?> / <?= $value('date_fin') ?></dd></div>
            <div><dt><?= tr('Sessions minimum', 'Minimum sessions') ?></dt><dd><?= $value('min_sessions') ?></dd></div>
            <div><dt><?= tr('Rétribution prévue', 'Expected reward') ?></dt><dd><?= h(rewardLabel($study['type_retribution'], (string) $study['valeur_retribution'])) ?></dd></div>
        </dl>
    <?php endif ?>
</section>
<section class="panel">
    <h2><?= tr('Documents et formulaires', 'Documents and forms') ?></h2>
    <?php if (!$documents): ?><p><?= tr('Aucun document associé.', 'No documents attached.') ?></p><?php endif ?>
    <ul>
        <?php foreach ($documents as $document): ?>
            <li><a href="<?= h(url('document', ['id' => $document['id_document']])) ?>"><?= h($document['titre']) ?></a>
                <span class="tag"><?= h($document['type_document']) ?></span>
                <?php if ($document['version_consentement']): ?><span class="subtle"><?= h($document['version_consentement']) ?></span><?php endif ?>
                <?php if ($editable): $documentAction = $safeReturn; require __DIR__ . '/../commun/document-retrait.php'; endif ?>
            </li>
        <?php endforeach ?>
    </ul>
    <?php if ($editable): ?>
        <details class="add-toggle">
        <summary><?= icon('plus') ?><?= tr('Associer un document', 'Attach a document') ?></summary>
        <form class="profile-form" method="post" action="<?= h($safeReturn) ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <div class="fields">
                <label><?= tr('Type', 'Type') ?><select name="type">
                    <option value="PROTOCOLE"><?= tr('Protocole', 'Protocol') ?></option>
                    <option value="CONSENTEMENT"><?= tr('Notice de consentement', 'Consent notice') ?></option>
                    <option value="QUESTIONNAIRE"><?= tr('Questionnaire', 'Survey') ?></option>
                    <option value="AUTRE"><?= tr('Autre document', 'Other document') ?></option>
                </select></label>
                <label><?= tr('Intitulé', 'Title') ?><input name="label" maxlength="160" required></label>
            </div>
            <div class="fields">
                <label><?= tr('Fichier PDF, TXT ou bureautique sans macro', 'PDF, TXT or macro-free office file') ?><input type="file" name="document" accept=".pdf,.txt,.docx,.xlsx,.pptx,.odt,.ods,.odp"></label>
                <label><?= tr('Lien HTTPS', 'HTTPS link') ?><input type="url" name="link" maxlength="250"></label>
                <label><?= tr('Nouvelle version de notice (facultatif)', 'New consent notice version (optional)') ?><input name="notice_version" maxlength="30" pattern="[A-Za-z0-9_\-]+"></label>
            </div>
            <p><?= tr('Les notices de consentement sont au format PDF ou TXT.', 'Consent notices use PDF or TXT format.') ?></p>
            <?php require __DIR__ . '/../commun/document-champs.php'; ?>
            <details>
                <summary><?= tr('Créneau et période du questionnaire (facultatif)', 'Questionnaire slot and period (optional)') ?></summary>
                <div class="fields">
                    <label><?= tr('Créneau du questionnaire', 'Questionnaire slot') ?><select name="questionnaire_slot">
                        <option value=""><?= tr('Tous les créneaux', 'All slots') ?></option>
                        <?php foreach ($planning as $slot): ?>
                            <?php if ($slot['statut'] === 'OUVERT'): ?>
                                <option value="<?= h($slot['numero']) ?>"><?= h(displayDate($slot['debut']) . ' · ' . displayHours($slot['debut'], $slot['fin'])) ?></option>
                            <?php endif ?>
                        <?php endforeach ?>
                    </select></label>
                    <label><?= tr('Ouverture (heure de Paris)', 'Opening (Paris local time)') ?><input name="opens" type="datetime-local"></label>
                    <label><?= tr('Fermeture (heure de Paris)', 'Closing (Paris local time)') ?><input name="closes" type="datetime-local"></label>
                </div>
            </details>
            <button class="button" name="action" value="attach"><?= tr('Associer le document', 'Attach document') ?></button>
        </form>
        </details>
    <?php endif ?>
</section>
<?php if ($editable): ?>
<section class="panel">
    <h2><?= tr('Cycle de vie de l’étude', 'Study lifecycle') ?></h2>
    <?php if ($study['statut'] === 'BROUILLON'): ?>
    <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <button class="button" name="action" value="publish"><?= tr('Ouvrir le recrutement', 'Open recruitment') ?></button>
    </form>
    <?php endif ?>
    <?php foreach (['archive' => tr('Archiver l’étude', 'Archive the study'), 'remove' => tr('Supprimer l’étude', 'Delete the study')] as $action => $label): ?>
        <details class="profile-form">
            <summary><?= h($label) ?></summary>
            <form class="profile-form" method="post" action="<?= h($safeReturn) ?>">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <label class="check"><input type="checkbox" name="confirmed" value="1" required><?= tr('Je confirme cette action.', 'I confirm this action.') ?></label>
                <button class="button secondary" name="action" value="<?= h($action) ?>"><?= h($label) ?></button>
            </form>
        </details>
    <?php endforeach ?>
</section>
<?php endif ?>
