<?php
/*
 * Vue : participant/etude.php
 * Page d'une étude : notice de consentement, calendrier des créneaux, puis récapitulatif avant confirmation.
 */
?>
<nav class="breadcrumbs" aria-label="<?= tr('Fil d’Ariane', 'Breadcrumb') ?>">
    <a href="<?= h(url('catalogue')) ?>"><?= tr('Expérimentations', 'Experiments') ?></a><span aria-hidden="true"> / </span><?= tr('Réservation', 'Booking') ?>
</nav>
<section class="banner">
    <h1><?= h($study['titre']) ?></h1>
    <p><?= tr('Lis la notice de l’étude, choisis tes créneaux puis vérifie ta sélection.', 'Review the study notice, choose your time slots and verify your selection.') ?></p>
</section>
<div class="booking-grid">
    <div class="booking-primary">
        <section class="panel study-intro" aria-label="<?= tr('À propos de l’étude', 'About the study') ?>">
            <?php $topic = (string) ($study['thematique'] ?: $study['laboratoire']); ?>
            <span class="tag <?= h(themeClass($topic)) ?>"><?= h($topic) ?></span>
            <p><?= h($study['description']) ?></p>
            <dl class="facts">
                <div><dt><?= tr('Responsable de l’étude', 'Study lead') ?></dt><dd><?= h($study['chercheur']) ?></dd></div>
                <div><dt><?= tr('Inscription', 'Registration') ?></dt><dd><?= (int) $study['validation_requise'] === 1 ? tr('Validation requise', 'Approval required') : tr('Confirmation directe', 'Instant confirmation') ?></dd></div>
                <div><dt><?= tr('Rétribution prévue', 'Expected reward') ?></dt><dd><?= h(rewardLabel($study['type_retribution'], (string) $study['valeur_retribution'])) ?></dd></div>
            </dl>
            <?php if ($study['lieu']): ?><p><strong><?= tr('Lieu', 'Location') ?></strong> · <?= h($study['lieu']) ?></p><?php endif ?>
            <?php if ($study['conditions_retribution']): ?><p><strong><?= tr('Conditions de rétribution', 'Reward requirements') ?></strong> · <?= h($study['conditions_retribution']) ?></p><?php endif ?>
            <?php if ($study['consignes']): ?><p><strong><?= tr('Consignes', 'Instructions') ?></strong> · <?= h($study['consignes']) ?></p><?php endif ?>
            <?php if ($studySurveys): ?>
                <p><strong><?= tr('Questionnaires prévus', 'Scheduled surveys') ?></strong> · <?= h(implode(' · ', $studySurveys)) ?></p>
            <?php endif ?>
            <?php if ($study['criteres_declaratifs']): ?><p><strong><?= tr('Critères déclaratifs', 'Declared criteria') ?></strong> · <?= h($study['criteres_declaratifs']) ?></p><?php endif ?>
        </section>
        <?php if ($review): ?>
            <section class="panel schedule" id="recapitulatif">
                <h2><?= tr('Récapitulatif de ta sélection', 'Review your selection') ?></h2>
                <p><?= tr('Les places sont retenues jusqu’à', 'Seats are held until') ?>
                    <strong><?= h(parisDate($holds[0]['expire_le'])->format('H:i')) ?></strong>
                    <?= tr('(heure de Paris).', '(Paris time).') ?></p>
                <ul>
                    <?php foreach ($holds as $slot): ?>
                        <li><?= h(displayDate($slot['debut'])) ?> · <?= h(displayHours($slot['debut'], $slot['fin'])) ?>
                            · <?= h($slot['salle'] ?? tr('À distance', 'Online')) ?></li>
                    <?php endforeach ?>
                </ul>
                <form class="profile-form" method="post" enctype="multipart/form-data" action="<?= h(url('study', ['id' => $studyId, 'step' => 'review'])) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="study" value="<?= h($studyId) ?>">
                    <input type="hidden" name="version" value="<?= h($study['version_consentement']) ?>">
                    <input type="hidden" name="notice" value="<?= h($notice['hash']) ?>">
                    <input type="hidden" name="token" value="<?= h($holds[0]['token']) ?>">
                    <?php if ((int) $study['validation_requise'] === 1 && $firstApplication): ?>
                        <label class="participant-field"><?= tr('Commentaire pour le responsable (facultatif)', 'Comment for the study lead (optional)') ?>
                            <textarea name="comment" rows="3" maxlength="500"></textarea>
                        </label>
                        <label class="participant-field"><?= (int) $study['justificatif_requis'] ? tr('Justificatif obligatoire (PDF ou TXT)', 'Required supporting document (PDF or TXT)')
                            : tr('Justificatif facultatif (PDF ou TXT)', 'Optional supporting document (PDF or TXT)') ?>
                            <input type="file" name="justification" accept=".pdf,.txt" <?= (int) $study['justificatif_requis'] ? 'required' : '' ?>>
                        </label>
                    <?php endif ?>
                    <div class="row-actions">
                        <button class="button" name="action" value="confirm"><?= (int) $study['validation_requise'] === 1 ? tr('Envoyer ma demande', 'Submit my request') : tr('Confirmer ma réservation', 'Confirm my booking') ?></button>
                        <button class="button secondary" name="action" value="release" formnovalidate><?= tr('Libérer et modifier la sélection', 'Release and change selection') ?></button>
                    </div>
                </form>
            </section>
        <?php elseif ($proof !== null): ?>
            <section class="panel schedule" id="disponibilites">
                <h2><?= tr('Dates et disponibilités', 'Dates and availability') ?></h2>
                <p><?= tr('Heure locale de Paris.', 'Paris local time.') ?>
                    <?= tr('Minimum de séances', 'Minimum sessions') ?> · <strong><?= h($study['min_sessions']) ?></strong>
                    <?php if ($study['max_sessions'] !== null): ?>
                        <span> / </span><?= tr('Maximum', 'Maximum') ?> · <strong><?= h($study['max_sessions']) ?></strong>
                    <?php endif ?>
                </p>
                <?php if ($holds): ?>
                    <p><a href="<?= h(url('study', ['id' => $studyId, 'step' => 'review'])) ?>#recapitulatif"><?= tr('Reprendre la sélection en cours', 'Resume the current selection') ?></a></p>
                <?php endif ?>
                <nav class="participant-days" aria-label="<?= tr('Dates proposées', 'Available dates') ?>">
                    <?php foreach ($weeks as $monday): ?>
                        <div>
                            <strong><?= tr('Semaine du', 'Week of') ?> <?= h($monday->format(tr('d/m', 'd M'))) ?></strong>
                            <div class="week-days">
                                <?php foreach (explode(' ', tr('Lun Mar Mer Jeu Ven Sam Dim', 'Mon Tue Wed Thu Fri Sat Sun')) as $i => $weekday):
                                    $date = $monday->modify("+$i days");
                                    $key = $date->format('Y-m-d');
                                    $num = count($byDay[$key] ?? []);
                                    ?>
                                    <?php if ($num): ?>
                                        <a class="day" href="#date-<?= h($key) ?>" aria-label="<?= h($date->format(tr('d/m/Y', 'd M Y'))) ?> · <?= $num ?> <?= tr('créneau(x)', 'slot(s)') ?>">
                                            <span><?= h($weekday) ?></span><strong><?= h($date->format('d')) ?></strong><small><?= $num ?> <?= $num === 1 ? tr('créneau', 'slot') : tr('créneaux', 'slots') ?></small>
                                        </a>
                                    <?php else: ?>
                                        <div class="day unavailable"><span><?= h($weekday) ?></span><strong><?= h($date->format('d')) ?></strong><small><?= tr('0 créneau', '0 slots') ?></small></div>
                                    <?php endif ?>
                                <?php endforeach ?>
                            </div>
                        </div>
                    <?php endforeach ?>
                </nav>
                <form class="profile-form" id="booking" method="post" action="<?= h(url('study', ['id' => $studyId])) ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="study" value="<?= h($studyId) ?>">
                    <input type="hidden" name="version" value="<?= h($study['version_consentement']) ?>">
                    <input type="hidden" name="notice" value="<?= h($notice['hash']) ?>">
                    <?php foreach ($byDay as $date => $options): ?>
                        <fieldset id="date-<?= h($date) ?>">
                            <legend><?= tr('Créneaux du', 'Time slots for') ?> <?= h(displayDate($options[0]['debut'])) ?></legend>
                            <div class="slot-grid">
                                <?php foreach ($options as $slot): ?>
                                    <label class="slot">
                                        <span>
                                            <strong><?= h(displayHours($slot['debut'], $slot['fin'])) ?></strong>
                                            <small><?= h($slot['salle'] ?? tr('À distance', 'Online')) ?> · <?= h($slot['places_libres']) ?>
                                                <?= (int) $slot['places_libres'] === 1 ? tr('place libre', 'seat left') : tr('places libres', 'seats left') ?></small>
                                        </span>
                                        <input type="<?= (int) $study['max_sessions'] === 1 ? 'radio' : 'checkbox' ?>" name="numbers[]" value="<?= h($slot['numero']) ?>">
                                    </label>
                                <?php endforeach ?>
                            </div>
                        </fieldset>
                    <?php endforeach ?>
                    <button class="button" name="action" value="hold"><?= tr('Vérifier ma sélection', 'Review my selection') ?></button>
                </form>
            </section>
        <?php else: ?>
            <section class="panel schedule">
                <h2><?= tr('Créneaux', 'Time slots') ?></h2>
                <p><?= tr('Valide la notice de consentement pour accéder aux disponibilités.', 'Accept the consent notice to see availability.') ?></p>
            </section>
        <?php endif ?>
    </div>
    <aside class="booking-secondary" aria-label="<?= tr('Profil et consentement', 'Profile and consent') ?>">
        <section class="panel">
            <div class="profile-card"><span class="avatar" aria-hidden="true"><?= h(preg_replace('/^(.).*$/us', '$1', $profile['prenom']) . preg_replace('/^(.).*$/us', '$1', $profile['nom'])) ?></span>
                <div><h2><?= h($profile['prenom'] . ' ' . $profile['nom']) ?></h2><p><?= tr('Participant', 'Participant') ?></p></div>
            </div>
            <div class="panel-tint">
                <strong><?= tr('Langues du profil', 'Profile languages') ?></strong>
                <p><?= h($languages ? implode(', ', array_column($languages, 'libelle')) : tr('Aucune langue renseignée', 'No languages set')) ?></p>
            </div>
            <a class="text-link" href="<?= h(url('profile')) ?>"><?= tr('Modifier mon profil', 'Edit my profile') ?> <?= icon('arrow-right') ?></a>
        </section>
        <section class="panel consent-panel">
            <h2><?= tr('Consentement éclairé', 'Informed consent') ?></h2>
            <?php if ($notice === null): ?>
                <p class="feedback error"><?= tr('La notice de consentement est indisponible. La réservation est suspendue pour cette étude.', 'The consent notice is unavailable. Booking is suspended for this study.') ?></p>
            <?php else: ?>
                <details class="panel-tint" <?= $proof === null ? 'open' : '' ?>>
                    <summary><?= tr('Notice de l’étude', 'Study notice') ?> <span class="subtle">· <?= h($study['version_consentement']) ?></span></summary>
                    <?php if ($notice['text'] !== null): ?><p class="notice-text"><?= h($notice['text']) ?></p><?php endif ?>
                    <?php if ($notice['document'] !== null): ?>
                        <p><a href="<?= h(url('document', ['id' => $notice['document']])) ?>"><?= tr('Télécharger la notice', 'Download the study notice') ?></a></p>
                    <?php endif ?>
                </details>
                <?php if ($proof): ?>
                    <p><?= tr('Consentement enregistré le', 'Consent recorded on') ?> <strong><?= h(displayDate($proof['consenti_le'])) ?></strong>.</p>
                <?php else: ?>
                    <form method="post" action="<?= h(url('study', ['id' => $studyId])) ?>">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="study" value="<?= h($studyId) ?>">
                        <input type="hidden" name="version" value="<?= h($study['version_consentement']) ?>">
                        <input type="hidden" name="notice" value="<?= h($notice['hash']) ?>">
                        <label class="check">
                            <input type="checkbox" name="consent" value="1" required>
                            <span><?= tr('J’ai lu cette notice et je consens à participer à cette étude.', 'I have read this notice and consent to take part in this study.') ?></span>
                        </label>
                        <?php if ($study['criteres_declaratifs']): ?>
                            <label class="check"><input type="checkbox" name="eligible" value="1" required>
                                <span><?= tr('Je confirme remplir les critères déclaratifs de cette étude.', 'I confirm that I meet this study’s declared eligibility criteria.') ?></span>
                            </label>
                        <?php endif ?>
                        <button class="button full" name="action" value="consent"><?= tr('Valider mon consentement', 'Submit my consent') ?></button>
                    </form>
                <?php endif ?>
            <?php endif ?>
        </section>
    </aside>
</div>
