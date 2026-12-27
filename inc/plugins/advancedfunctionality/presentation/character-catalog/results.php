<?php if (!defined('IN_MYBB')) die('No direct access'); ?>
<p class="af-character-catalog__count" data-af-catalog-count tabindex="-1"><?= af_character_catalog_count($results['count']) ?></p>
<?php if ($results['cardsHtml'] !== ''): ?>
    <div class="af-character-catalog__grid"<?= $component('grid') ?>><?= $results['cardsHtml'] ?></div>
<?php else: ?>
    <p class="af-character-catalog__empty"<?= $component('empty-state') ?>><?= af_character_catalog_h($results['empty']) ?></p>
<?php endif; ?>
<?php if ($results['paginationHtml'] !== ''): ?>
    <nav class="af-character-catalog__pagination" aria-label="<?= af_character_catalog_h(af_character_catalog_text('pages')) ?>"<?= $component('pagination') ?>>
        <?= $results['paginationHtml'] ?>
    </nav>
<?php endif; ?>
