<?php
/*
 * Vue : participant/catalogue.php
 * Catalogue des expérimentations compatibles avec le profil, avec recherche et filtres. Préparé par app/controleurs/participant.php.
 */
?>
<?php $extraFilters = count(array_filter(array_diff_key($filters, ['search' => true]))); ?>
<section class="banner">
    <h1><?= tr('Expérimentations disponibles', 'Available experiments') ?></h1>
    <p><?= tr('Les études compatibles avec ton profil et leurs prochains créneaux.', 'Studies that match your profile and their next time slots.') ?></p>
</section>
<section aria-labelledby="catalogue-filters">
    <h2 id="catalogue-filters" class="sr-only"><?= tr('Filtrer les expérimentations', 'Filter experiments') ?></h2>
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="catalogue">
        <label><?= tr('Mot-clé ou thématique', 'Keyword or topic') ?><input name="search" type="search" maxlength="120" value="<?= h($filters['search']) ?>"></label>
        <div class="row-actions">
            <button class="button"><?= icon('search') ?><?= tr('Rechercher', 'Search') ?></button>
            <?php if (array_filter($filters)): ?><a class="button secondary" href="<?= h(url('catalogue')) ?>"><?= tr('Réinitialiser', 'Reset') ?></a><?php endif ?>
        </div>
        <details class="more-filters" <?= $extraFilters ? 'open' : '' ?>>
            <summary><?= icon('filter') ?><?= tr('Plus de filtres', 'More filters') ?>
                <?php if ($extraFilters): ?><span class="filter-count"><?= h($extraFilters) ?><span class="sr-only"> <?= tr('actif(s)', 'active') ?></span></span><?php endif ?>
                <?= icon('chevron-down', 'chevron') ?></summary>
        <div class="fields">
            <label><?= tr('Salle ou lieu', 'Room or location') ?><input name="location" type="search" maxlength="120" value="<?= h($filters['location']) ?>"></label>
            <label><?= tr('Modalité', 'Format') ?>
                <select name="mode">
                    <option value=""><?= tr('Toutes', 'All') ?></option>
                    <option value="PRESENTIEL" <?= $filters['mode'] === 'PRESENTIEL' ? 'selected' : '' ?>><?= tr('Sur place', 'In person') ?></option>
                    <option value="DISTANCIEL" <?= $filters['mode'] === 'DISTANCIEL' ? 'selected' : '' ?>><?= tr('À distance', 'Online') ?></option>
                </select>
            </label>
            <label><?= tr('Rétribution', 'Reward') ?>
                <select name="reward">
                    <option value=""><?= tr('Toutes', 'All') ?></option>
                    <?php foreach (['AUCUNE' => tr('Sans rétribution', 'No reward'), 'COUPON' => tr('Coupon', 'Voucher'),
                        'CREDIT' => tr('Crédit', 'Credit'), 'FINANCIERE' => tr('Financière', 'Financial')] as $code => $label): ?>
                        <option value="<?= h($code) ?>" <?= $filters['reward'] === $code ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><?= tr('Du', 'From') ?><input type="date" name="from" value="<?= h($filters['from']) ?>"></label>
            <label><?= tr('Au', 'To') ?><input type="date" name="to" value="<?= h($filters['to']) ?>"></label>
        </div>
        </details>
    </form>
</section>
<?php if (!$studies): ?>
    <p class="panel empty"><?= array_filter($filters) ? tr('Aucune expérimentation ne correspond à ces filtres.', 'No experiments match these filters.') : tr('Aucun créneau disponible pour ton profil actuellement.', 'There are currently no available time slots for your profile.') ?></p>
<?php else: ?>
    <div class="study-grid">
        <?php foreach ($studies as $study): ?>
            <article class="panel study-card">
                <div class="study-meta">
                    <?php $topic = (string) ($study['thematique'] ?: $study['laboratoire']); ?>
                    <span class="tag <?= h(themeClass($topic)) ?>"><?= h($topic) ?></span>
                    <span class="count"><?= h($study['count']) ?> <?= $study['count'] === 1 ? tr('créneau', 'slot') : tr('créneaux', 'slots') ?></span>
                </div>
                <h2><?= h($study['titre']) ?></h2>
                <p><?= h($study['description']) ?></p>
                <p><?= h($study['salle'] ?? tr('À distance', 'Online')) ?> · <?= h($study['duree_minutes']) ?> min ·
                    <?= h(rewardLabel($study['type_retribution'], (string) $study['valeur_retribution'])) ?></p>
                <div class="card-bottom">
                    <span><small><?= tr('Prochain créneau', 'Next slot') ?></small><strong><?= h(displayDate($study['debut'])) ?></strong></span>
                    <a class="button secondary" href="<?= h(url('study', ['id' => $study['id_experimentation']])) ?>"><?= tr('Voir les créneaux', 'View time slots') ?><span class="sr-only"> - <?= h($study['titre']) ?></span><?= icon('arrow-right') ?></a>
                </div>
            </article>
        <?php endforeach ?>
    </div>
    <?php if ($studyPages > 1): ?>
        <nav class="pagination" aria-label="<?= tr('Pages du catalogue', 'Catalogue pages') ?>">
            <?php for ($p = 1; $p <= $studyPages; $p++): ?>
                <a class="utility" <?= $p === $studyPage ? 'aria-current="page"' : '' ?> href="<?= h(url('catalogue', ['p' => $p] + array_filter($filters))) ?>"><?= h($p) ?></a>
            <?php endfor ?>
        </nav>
    <?php endif ?>
<?php endif ?>
