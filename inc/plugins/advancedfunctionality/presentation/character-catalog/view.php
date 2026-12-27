<?php if (!defined('IN_MYBB')) die('No direct access'); ?>
<section class="af-character-catalog" data-af-character-catalog="<?= af_character_catalog_h($owner) ?>"<?= $component('surface') ?><?= $catalog['attributesHtml'] ?? '' ?>>
    <header class="af-character-catalog__header">
        <h1><?= af_character_catalog_h($catalog['title']) ?></h1>
        <?= $catalog['actionsHtml'] ?? '' ?>
    </header>
    <?php if (!empty($catalog['unavailable'])): ?>
        <p class="af-character-catalog__empty"<?= $component('empty-state') ?>><?= af_character_catalog_h($catalog['unavailable']) ?></p>
    <?php else: ?>
        <div class="af-character-catalog__toolbar"<?= $component('toolbar') ?>>
            <nav class="af-character-catalog__tabs" aria-label="<?= af_character_catalog_h(af_character_catalog_text('sections')) ?>">
                <?= af_character_catalog_frame('navigation') ?>
                <?php foreach ($catalog['tabs'] as $tab): ?>
                    <a href="<?= af_character_catalog_h($tab['url']) ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= af_character_catalog_h($tab['label']) ?></a>
                <?php endforeach; ?>
            </nav>
            <form class="af-character-catalog__form" method="get" action="<?= af_character_catalog_h($catalog['action']) ?>"<?= $component('filter-panel') ?>>
                <?php foreach ($catalog['hidden'] as $name => $value): ?>
                    <input type="hidden" name="<?= af_character_catalog_h($name) ?>" value="<?= af_character_catalog_h($value) ?>">
                <?php endforeach; ?>
                <label class="af-character-catalog__search">
                    <span class="af-character-catalog__sr"><?= af_character_catalog_h(af_character_catalog_text('search')) ?></span>
                    <input type="search" name="<?= af_character_catalog_h($catalog['search']['name']) ?>" value="<?= af_character_catalog_h($catalog['search']['value']) ?>"
                        placeholder="<?= af_character_catalog_h(af_character_catalog_text('search')) ?>">
                </label>
                <input class="af-character-catalog__toggle af-character-catalog__sr" type="checkbox" id="<?= $filterId ?>"<?= $catalog['filtered'] ? ' checked' : '' ?>>
                <label class="af-character-catalog__toggle-label" for="<?= $filterId ?>"><?= af_character_catalog_h(af_character_catalog_text('filters')) ?></label>
                <span class="af-character-catalog__mobile-count" data-af-catalog-mobile-count aria-hidden="true"><?= af_character_catalog_count($catalog['count']) ?></span>
                <div class="af-character-catalog__fields">
                    <?php foreach ($catalog['fields'] as $field): ?>
                        <?= af_character_catalog_control($field) ?>
                    <?php endforeach; ?>
                    <div class="af-character-catalog__filter-actions">
                        <button class="af-character-catalog__button" type="submit"><?= af_character_catalog_h(af_character_catalog_text('apply')) ?></button>
                        <a class="af-character-catalog__button af-character-catalog__secondary" data-af-catalog-reset href="<?= af_character_catalog_h($catalog['reset']) ?>">
                            <?= af_character_catalog_h(af_character_catalog_text('reset')) ?>
                        </a>
                    </div>
                </div>
            </form>
        </div>
        <div class="af-character-catalog__results" data-af-catalog-results aria-live="polite"><?= $catalog['resultsHtml'] ?></div>
    <?php endif; ?>
</section>
