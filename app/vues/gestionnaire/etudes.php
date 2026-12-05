<?php
/*
 * Vue : gestionnaire/etudes.php
 * Onglet « Études du laboratoire » : liste des études et fiche détaillée en lecture, avec ajout de documents.
 */
?>
<?php if ($study === null): ?>
    <?php $extraFilters = (int) ($status !== '') + (int) ($order !== '' && $order !== 'date'); ?>
    <section aria-labelledby="manager-study-search">
        <h2 id="manager-study-search" class="sr-only"><?= tr('Rechercher une expérimentation', 'Find an experiment') ?></h2>
        <form method="get" class="filter-bar" action="index.php">
            <input type="hidden" name="page" value="manager">
            <input type="hidden" name="tab" value="studies">
            <label><?= tr('Titre, description ou chercheur', 'Title, description or researcher') ?><input type="search" name="q" maxlength="120" value="<?= h($term) ?>"></label>
            <div class="row-actions">
                <button class="button"><?= icon('search') ?><?= tr('Rechercher', 'Search') ?></button>
            </div>
            <details class="more-filters" <?= $extraFilters ? 'open' : '' ?>>
                <summary><?= icon('filter') ?><?= tr('Plus de filtres', 'More filters') ?>
                    <?php if ($extraFilters): ?><span class="filter-count"><?= h($extraFilters) ?><span class="sr-only"> <?= tr('actif(s)', 'active') ?></span></span><?php endif ?>
                    <?= icon('chevron-down', 'chevron') ?></summary>
            <div class="fields">
            <label><?= tr('État', 'Status') ?><select name="status">
                <option value=""><?= tr('Tous les états', 'All statuses') ?></option>
                <?php foreach (['OUVERTE', 'BROUILLON', 'ARCHIVEE'] as $state): ?>
                    <option value="<?= h($state) ?>" <?= $state === $status ? 'selected' : '' ?>><?= h(businessLabel($state)) ?></option>
                <?php endforeach ?>
            </select></label>
            <label><?= tr('Trier par', 'Sort by') ?><select name="sort">
                <?php foreach (['date' => tr('Date', 'Date'), 'name' => tr('Titre', 'Title'), 'status' => tr('État', 'Status'), 'researcher' => tr('Chercheur', 'Researcher')] as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $key === $order ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach ?>
            </select></label>
            </div>
            </details>
        </form>
    </section>
    <section class="panel table-panel" tabindex="0" aria-label="<?= h($title) ?>">
        <table>
            <thead><tr><th scope="col"><?= tr('Expérimentation', 'Experiment') ?></th><th scope="col"><?= tr('Chercheur', 'Researcher') ?></th>
                <th scope="col"><?= tr('Période', 'Period') ?></th><th scope="col"><?= tr('État', 'Status') ?></th></tr></thead>
            <tbody>
            <?php foreach ($studyList as $entry): ?>
                <tr>
                    <th scope="row"><a href="<?= h(url('manager', ['tab' => 'studies', 'id' => $entry['id_experimentation'], 'q' => $term, 'sort' => $order, 'status' => $status])) ?>"><?= h($entry['titre']) ?></a></th>
                    <td><?= h($entry['chercheur']) ?></td>
                    <td><?= h($entry['date_debut'] . ' - ' . $entry['date_fin']) ?></td>
                    <td><span class="tag"><?= h(businessLabel($entry['statut'])) ?></span></td>
                </tr>
            <?php endforeach ?>
            <?php if (!$studyList): ?><tr><td colspan="4"><?= tr('Aucune étude pour ces critères.', 'No experiments match these criteria.') ?></td></tr><?php endif ?>
            </tbody>
        </table>
    </section>
<?php else: ?>
    <a class="text-link manager-back" href="<?= h(url('manager', ['tab' => 'studies', 'q' => $term, 'sort' => $order, 'status' => $status])) ?>"><?= tr('Retour aux études du laboratoire', 'Back to laboratory experiments') ?></a>
    <section class="panel">
        <div class="panel-head">
            <h2><?= h($study['titre']) ?></h2>
            <span class="tag"><?= h(businessLabel($study['statut'])) ?></span>
        </div>
        <p><?= h($study['description']) ?></p>
        <dl class="facts">
            <div><dt><?= tr('Responsable', 'Research lead') ?></dt><dd><?= h($study['chercheur']) ?></dd></div>
            <div><dt><?= tr('Période', 'Period') ?></dt><dd><?= h($study['date_debut'] . ' - ' . $study['date_fin']) ?></dd></div>
            <div><dt><?= tr('Créneaux ouverts', 'Open slots') ?></dt><dd><?= h($study['nombre_creneaux']) ?></dd></div>
            <div><dt><?= tr('Séances requises', 'Required sessions') ?></dt><dd><?= h($study['min_sessions']) ?></dd></div>
            <div><dt><?= tr('Séances maximum', 'Maximum sessions') ?></dt><dd><?= h($study['max_sessions'] ?? tr('Sans limite', 'Unlimited')) ?></dd></div>
            <div><dt><?= tr('Âges admis', 'Eligible age range') ?></dt><dd><?= h($study['age_min'] . ' - ' . $study['age_max']) ?></dd></div>
            <div><dt><?= tr('Genre requis', 'Required gender') ?></dt><dd><?= h($study['genre_requis'] ? businessLabel($study['genre_requis']) : tr('Sans restriction', 'No restriction')) ?></dd></div>
            <div><dt><?= tr('Langue requise', 'Required language') ?></dt><dd><?= h($study['langue'] ?? tr('Toutes', 'Any')) ?></dd></div>
            <div><dt><?= tr('Port de lunettes', 'Wearing glasses') ?></dt><dd><?= (int) $study['lunettes_autorisees'] ? tr('Autorisé', 'Allowed') : tr('Non autorisé', 'Not allowed') ?></dd></div>
        </dl>
        <?php if ($study['criteres_declaratifs']): ?>
            <p class="notice-text"><strong><?= tr('Critères déclaratifs', 'Self-reported criteria') ?></strong><br><?= h($study['criteres_declaratifs']) ?></p>
        <?php endif ?>
    </section>
    <section class="panel">
        <h2><?= tr('Calendrier de l’étude', 'Experiment schedule') ?></h2>
        <?php if (!$studySlots): ?><p><?= tr('Aucun créneau enregistré.', 'No slots have been recorded.') ?></p><?php endif ?>
        <ul class="manager-list">
            <?php foreach ($studySlots as $entry): ?>
                <li>
                    <?php if ($entry['id_salle'] !== null): ?><a href="<?= h(url('manager', ['tab' => 'slot', 'id' => $id, 'number' => $entry['numero'], 'day' => parisDate($entry['debut'])->format('Y-m-d')])) ?>"><?php endif ?>
                    <?= h(displayDate($entry['debut'])) ?> · <?= h(displayHours($entry['debut'], $entry['fin'])) ?> · <?= h($entry['nom_salle'] ?? tr('À distance', 'Remote')) ?>
                    <?php if ($entry['id_salle'] !== null): ?></a><?php endif ?>
                    <?php if ($entry['statut'] !== 'OUVERT'): ?><span class="tag"><?= h(businessLabel($entry['statut'])) ?></span><?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
    <section class="panel">
        <h2><?= tr('Documents de l’étude', 'Experiment documents') ?></h2>
        <?php if (!$documents): ?><p><?= tr('Aucun document associé.', 'No documents have been attached.') ?></p><?php endif ?>
        <ul class="manager-list">
            <?php foreach ($documents as $document): ?>
                <li><a href="<?= h(url('document', ['id' => $document['id_document']])) ?>"><?= h($document['titre']) ?></a>
                    <?php if ($study['statut'] !== 'ARCHIVEE'): ?>
                        <?php $documentAction = url('manager', ['tab' => 'studies', 'id' => $id]); require __DIR__ . '/../commun/document-retrait.php'; ?>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
        <?php if ($study['statut'] !== 'ARCHIVEE'): ?>
            <details class="manager-details">
                <summary><?= tr('Associer un document', 'Attach a document') ?></summary>
                <form class="manager-form" enctype="multipart/form-data" method="post" action="<?= h(url('manager', ['tab' => 'studies', 'id' => $id])) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <div class="manager-filters">
                        <label><?= tr('Titre', 'Title') ?><input name="title" maxlength="160" required></label>
                        <label><?= tr('Type', 'Type') ?><select name="type">
                            <option value="PROTOCOLE"><?= tr('Protocole', 'Protocol') ?></option>
                            <option value="CONSENTEMENT"><?= tr('Consentement', 'Consent') ?></option>
                            <option value="QUESTIONNAIRE"><?= tr('Questionnaire', 'Questionnaire') ?></option>
                            <option value="AUTRE"><?= tr('Autre document', 'Other document') ?></option>
                        </select></label>
                    </div>
                    <label><?= tr('Fichier PDF, texte ou bureautique', 'PDF, text or office file') ?>
                        <input type="file" name="attachment" accept=".pdf,.txt,.docx,.xlsx,.pptx,.odt,.ods,.odp">
                    </label>
                    <label><?= tr('Adresse HTTPS (pour un lien externe)', 'HTTPS address (for an external link)') ?><input type="url" name="external_url" maxlength="250"></label>
                    <?php require __DIR__ . '/../commun/document-champs.php'; ?>
                    <details>
                        <summary><?= tr('Planification du questionnaire (facultatif)', 'Questionnaire scheduling (optional)') ?></summary>
                        <div class="manager-filters">
                            <label><?= tr('Créneau ciblé', 'Target slot') ?><select name="questionnaire_slot">
                                <option value=""><?= tr('Toute l’étude', 'Entire experiment') ?></option>
                                <?php foreach ($studySlots as $entry): ?>
                                    <?php if ($entry['statut'] !== 'OUVERT'): continue; endif ?>
                                    <option value="<?= h($entry['numero']) ?>">
                                        <?= h(displayDate($entry['debut']) . ' · ' . displayHours($entry['debut'], $entry['fin'])) ?>
                                    </option>
                                <?php endforeach ?>
                            </select></label>
                            <label><?= tr('Ouvre le (heure de Paris)', 'Opens (Paris time)') ?><input type="datetime-local" name="opens"></label>
                            <label><?= tr('Ferme le (heure de Paris)', 'Closes (Paris time)') ?><input type="datetime-local" name="closes"></label>
                        </div>
                    </details>
                    <div><button class="button" name="action" value="attach-document"><?= tr('Associer à l’étude', 'Attach to experiment') ?></button></div>
                </form>
            </details>
        <?php endif ?>
    </section>
<?php endif ?>
