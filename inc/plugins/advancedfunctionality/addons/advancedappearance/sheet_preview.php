<?php
/** Inert workshop samples using the CharacterSheets presentation helpers. */
if (!defined('IN_MYBB')) die('No direct access');

function af_aa_studio_sheet_equipment_preview(int $uid,string $variant): array
{
    if (!function_exists('af_charactersheets_require_modules')) return [];
    af_charactersheets_require_modules(['equipment_presentation']);
    if (!function_exists('af_cs_equipment_panel') || !function_exists('af_cs_arpg_equipment_panel')) return [];

    $t='af_aa_studio_text';
    $description=$t('Демонстрационный предмет','Sample item');
    $slot=$t('Оружие','Weapon');
    $item=$t('Учебный клинок','Practice blade');
    $close=$t('Закрыть','Close');
    $inventory=af_aa_sheet_inventory_available();
    // Augmentations open a real, in-sheet popover; it is independent of Inventory.
    $samples=$variant==='dnd'?['augments'=>'<div class="af-cs-augment-popover" data-afcs-augmentation-popover>'
        .'<div class="af-cs-equip-popover__head"><strong>'.$t('Аугментация','Augmentation').'</strong></div>'
        .'<div class="af-cs-equip-popover__line">'.$description.'</div></div>']:[];
    if (!$inventory) {
        $tab=$variant==='arpg'?'arpg-equipment':'equipment';
        return $samples+[$tab=>'<div class="af-cs-muted">'.$t('Экипировка недоступна','Equipment unavailable').'</div>'];
    }
    $link='<a class="af-cs-btn af-cs-btn--ghost" href="#">'.$t('Открыть арсенал','Open arsenal').'</a>';
    if ($variant==='arpg') {
        $card=af_cs_arpg_equipment_card(0,$item,'',$slot,'',$slot,['DEF 24'],'<p>'.$description.'</p>');
        $samples['arpg-equipment']=af_cs_arpg_equipment_panel($card,$link,$t('Оружие и экипировка','Weapons and equipment'));
    } else {
        $button=static fn(string $text,string $attribute,string $state=''): string=>
            '<button type="button" class="af-cs-btn af-cs-btn--ghost" '.$attribute.$state.'>'.$text.'</button>';
        $active=$t('Активное оружие','Active weapon');
        $slotPreview='<div class="af-cs-equipment-slot-grid">'
            .'<button type="button" class="af-cs-slot af-cs-slot--equipment is-filled is-active-weapon">'
            .'<span class="af-cs-slot__label">'.$slot.'</span><span class="af-cs-slot__item">'.$item.'</span>'
            .'<span class="af-cs-slot__state-badge">'.$active.'</span></button>'
            .'<button type="button" class="af-cs-slot af-cs-slot--equipment"><span class="af-cs-slot__label">'
            .$t('Занятый слот','Occupied slot').'</span><span class="af-cs-slot__item">'.$description.'</span></button></div>';
        $actions=$button($t('Снять','Unequip'),'data-afcs-equipment-unequip')
            .$button($t('Сделать активным','Set active weapon'),'data-afcs-equipment-set-active-weapon')
            .$button($t('Недоступно','Unavailable'),'data-afcs-equipment-set-active-weapon',' disabled');
        $info='<div class="af-cs-augment-preview af-cs-equipment-info-preview"><div class="af-cs-equip-preview__head">'
            .'<strong class="af-cs-augment-preview__title">'.$t('Информация о предмете','Item information').'</strong></div>'
            .'<div class="af-cs-augment-preview__desc">'.$description.'</div><div class="af-cs-equip-popover__actions">'.$actions.'</div></div>';
        $card='<div class="af-cs-augment-card af-cs-equipment-item-card"><div class="af-cs-augment-card__title">'.$item.'</div></div>';
        $labels=['equipped'=>$t('Надетая экипировка','Equipped gear'),'preview'=>$t('Превью','Preview'),
            'items'=>$t('Доступные предметы','Available items'),'all'=>$t('Все','All'),'armor'=>$t('Броня','Armor'),
            'weapon'=>$slot,'ammo'=>$t('Боеприпасы','Ammo'),'consumable'=>$t('Расходники','Consumables'),
            'gear'=>$t('Снаряжение / аксессуары','Gear / accessories'),'save'=>$t('Сохранить','Save'),'cancel'=>$t('Отменить','Cancel')];
        $samples['equipment']='<div class="af-cs-equipment-wrap">'
            .af_cs_equipment_panel($slotPreview,$card,'',$link,true,$info,true,$labels).'</div>';
    }
    // The live Inventory modal is appended to .af-cs-arsenal. Only its inert dialog is shown here.
    $tab=$variant==='arpg'?'arpg-arsenal':'arsenal';
    $samples[$tab]='<div class="af-cs-arsenal" data-owner="'.$uid.'"><div class="af-inv-support-modal__dialog" role="dialog" aria-label="'.$t('Выберите быстрый слот','Choose a quick slot').'">'
        .'<div class="af-inv-support-modal__header"><strong>'.$t('Выберите быстрый слот','Choose a quick slot').'</strong>'
        .'<button type="button" class="af-cs-btn af-cs-btn--ghost">'.$close.'</button></div>'
        .'<div class="af-inv-support-modal__body"><p>'.$t('Быстрый слот · пусто','Quick slot · empty').'</p></div></div></div>';
    return $samples;
}
