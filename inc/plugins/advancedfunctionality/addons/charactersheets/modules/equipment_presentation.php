<?php
/** CharacterSheets equipment view markup. The caller supplies already prepared display data. */
if (!defined('IN_MYBB')) die('No direct access');

function af_cs_arpg_equipment_card(int $itemId,string $title,string $icon,string $slotLabel,string $rarity,string $subtype,array $stats,string $detail): string
{
    return '<article class="af-cs-arpg-equip-card is-equipped" data-afcs-equipment-card="1" data-afcs-equipment-item-id="' . $itemId . '">'
        . '<div class="af-cs-arpg-equip-card__inner">'
        . '<div class="af-cs-arpg-equip-card__face af-cs-arpg-equip-card__face--front">'
        . ($icon !== '' ? '<img src="' . $icon . '" alt="' . $title . '" loading="lazy" />' : '<div class="af-cs-arpg-equip-card__empty"></div>')
        . '<h4>' . $title . '</h4>'
        . '<div class="af-cs-arpg-equip-card__chips"><span>' . htmlspecialchars_uni($slotLabel) . '</span>' . ($rarity !== '' ? '<span>' . htmlspecialchars_uni($rarity) . '</span>' : '')
        . implode('', array_map(static function ($stat): string { return '<span>' . htmlspecialchars_uni($stat) . '</span>'; }, $stats)) . '</div>'
        . '</div>'
        . '<div class="af-cs-arpg-equip-card__face af-cs-arpg-equip-card__face--back">'
        . '<h4>' . $title . '</h4>'
        . '<div class="af-cs-arpg-equip-card__meta"><span>' . htmlspecialchars_uni($subtype) . '</span><span>' . htmlspecialchars_uni($slotLabel) . '</span>' . ($rarity !== '' ? '<span>' . htmlspecialchars_uni($rarity) . '</span>' : '') . '</div>'
        . '<div class="af-cs-arpg-equip-card__desc">' . $detail . '</div>'
        . '</div>'
        . '</div>'
        . '<button type="button" class="af-cs-btn af-cs-btn--ghost af-cs-arpg-equip-card__info" data-afcs-arpg-flip="1">Инфо</button>'
        . '</article>';
}

function af_cs_arpg_equipment_panel(string $cards,string $inventoryAction,string $heading='Оружие и экипировка'): string
{
    return '<div class="af-cs-arpg-equipment" data-afcs-arpg-equipment-root="1" data-afcs-equipment-can-edit="0">'
        . '<section class="af-cs-arpg-panel"><div class="af-cs-arpg-equip-head"><h2>' . htmlspecialchars_uni($heading) . '</h2>'
        . $inventoryAction
        . '</div><div class="af-cs-arpg-equip-grid">' . $cards . '</div></section></div>';
}

function af_cs_equipment_panel(string $slots,string $cards,string $gear_btn,string $inventory_action,bool $can_edit,
    ?string $itemInfo=null,bool $expanded=false,array $labels=[]): string
{
    $label=static fn(string $key,string $default): string=>htmlspecialchars_uni($labels[$key]??$default);
    $info_preview_html = $itemInfo ?? '<div class="af-cs-augment-preview af-cs-equipment-info-preview" data-afcs-equipment-info-preview="1">'
        . '<div class="af-cs-augment-preview__title">Выберите слот</div>'
        . '<div class="af-cs-augment-preview__desc">Наведите или нажмите на слот экипировки, чтобы увидеть детали.</div>'
        . '</div>';

    return '<div class="af-cs-augmentations-ui af-cs-equipment-ui af-cs-equipment-ui--public' . ($expanded ? ' is-editing' : '') . '" data-afcs-equipment-root="1" data-afcs-equipment-mode="public" data-afcs-equipment-can-edit="' . ($can_edit ? '1' : '0') . '">'
        . '<div class="af-cs-augmentations-top-row af-cs-equipment-top-row">'
            . '<div class="af-cs-augmentations-column af-cs-equipment-slots-column">'
                . '<div class="af-cs-panel-title af-cs-panel-title--with-actions"><span>' . $label('equipped','Надетая экипировка') . '</span><span class="af-cs-panel-actions">' . $inventory_action . $gear_btn . '</span></div>'
                . '<div class="af-cs-equipment-preview" data-afcs-equipment-preview-root="1">' . $slots . '</div>'
            . '</div>'
            . '<div class="af-cs-augmentations-column af-cs-augmentations-preview-column">'
                . '<div class="af-cs-panel-title">' . $label('preview','Превью') . '</div>'
                . $info_preview_html
            . '</div>'
        . '</div>'
        . ($can_edit
            ? ('<div class="af-cs-equipment-edit-section" data-afcs-equipment-edit-section="1"' . ($expanded ? '' : ' hidden') . '>'
                . '<div class="af-cs-augmentations-column af-cs-augmentations-column--full af-cs-equipment-available-block">'
                    . '<div class="af-cs-panel-title">' . $label('items','Доступные предметы') . '</div>'
                    . '<div class="af-cs-equipment-filters">'
                        . '<button type="button" class="af-cs-tab-btn is-active" data-afcs-equipment-filter="all">' . $label('all','Все') . '</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="armor">' . $label('armor','Броня') . '</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="weapon">' . $label('weapon','Оружие') . '</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="ammo">' . $label('ammo','Боеприпасы') . '</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="consumable">' . $label('consumable','Расходники') . '</button>'
                        . '<button type="button" class="af-cs-tab-btn" data-afcs-equipment-filter="gear">' . $label('gear','Снаряжение / аксессуары') . '</button>'
                    . '</div>'
                    . '<div class="af-cs-augmentations-list af-cs-equipment-cards-grid" data-afcs-equipment-cards-grid="1">' . $cards . '</div>'
                . '</div>'
                . '<div class="af-cs-equipment-edit-actions">'
                    . '<button type="button" class="af-cs-btn" data-afcs-equipment-edit-save="1">' . $label('save','Сохранить') . '</button>'
                    . '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-edit-cancel="1">' . $label('cancel','Отменить') . '</button>'
                . '</div>'
            . '</div>')
            : '')
        . '<div class="af-cs-equip-popover" data-afcs-equipment-popover="1" hidden></div>'
        . '</div>';
}
