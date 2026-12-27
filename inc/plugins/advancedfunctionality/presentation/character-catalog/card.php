<?php if (!defined('IN_MYBB')) die('No direct access'); ?>
<article class="af-character-catalog__card atf-framed-card"<?= $component('card') ?><?= empty($card['elementKey']) ? '' : ' data-element="' . af_character_catalog_h($card['elementKey']) . '"' ?>>
    <div class="af-character-catalog__backing" aria-hidden="true"></div>
    <?= af_character_catalog_frame('card') ?>
    <div class="af-character-catalog__media"<?= $component('media') ?>>
        <?php if (!empty($card['image'])): ?>
            <img src="<?= af_character_catalog_h($card['image']) ?>" alt="" loading="lazy">
        <?php else: ?>
            <span class="af-character-catalog__placeholder" aria-hidden="true"></span>
        <?php endif; ?>
        <?php if (!empty($card['elementHtml'])): ?>
            <span class="af-character-catalog__element"><?= $card['elementHtml'] ?></span>
        <?php endif; ?>
    </div>
    <div class="af-character-catalog__content"<?= $component('content') ?>>
        <?php if (!empty($card['statusHtml'])): ?>
            <div class="af-character-catalog__status"<?= $component('status') ?>><?= $card['statusHtml'] ?></div>
        <?php endif; ?>
        <h2><a href="<?= $url ?>"><?= af_character_catalog_h($card['title']) ?></a></h2>
        <?php if (($card['subtitle'] ?? '') !== ''): ?>
            <div class="af-character-catalog__subtitle"><?= af_character_catalog_h($card['subtitle']) ?></div>
        <?php endif; ?>
        <?php if (!empty($card['chips'])): ?>
            <ul class="af-character-catalog__chips"<?= $component('chips') ?>>
                <?php foreach ($card['chips'] as $chip): ?>
                    <li><?= af_character_catalog_h($chip) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (($card['excerpt'] ?? '') !== ''): ?>
            <p class="af-character-catalog__excerpt"><?= af_character_catalog_h($card['excerpt']) ?></p>
        <?php endif; ?>
        <?php if (!empty($card['metadataHtml'])): ?>
            <div class="af-character-catalog__metadata"><?= $card['metadataHtml'] ?></div>
        <?php endif; ?>
        <footer class="af-character-catalog__footer"<?= $component('footer') ?>>
            <div class="af-character-catalog__separator" aria-hidden="true"><?= af_character_catalog_frame('separator') ?></div>
            <?= $card['footerHtml'] ?? '' ?>
            <a class="af-character-catalog__button af-character-catalog__more" href="<?= $url ?>"<?= $component('primary-action') ?>>
                <?= af_character_catalog_h(af_character_catalog_text('more')) ?> <span aria-hidden="true">→</span>
            </a>
        </footer>
    </div>
</article>
