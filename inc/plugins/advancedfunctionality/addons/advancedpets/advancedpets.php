<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/modules/Collection.php';

function af_advancedpets_install(): bool
{
    global $db;
    (new AF_Pets_Store($db))->install();
    af_ensure_settinggroup('af_advancedpets','AdvancedPets','Collection and kennel settings');
    af_ensure_setting('af_advancedpets','af_advancedpets_treats_enabled','Kennel treats',
        'Permit healing with eligible AdvancedInventory items.','yesno','1',1,true);
    af_ensure_setting('af_advancedpets','af_advancedpets_transfers_enabled','Mutually confirmed transfers',
        'Permit owner offers and recipient acceptance for species marked transferable in KB.','yesno','0',2,true);
    af_rebuild_and_reload_settings();
    return true;
}

function af_advancedpets_activate(): bool
{
    unset($GLOBALS['af_pets_deactivated']);
    return af_advancedpets_install();
}

function af_advancedpets_upgrade(): bool
{
    return af_advancedpets_activate();
}

function af_advancedpets_deactivate(): bool
{
    $GLOBALS['af_pets_deactivated'] = true;
    return true;
}

function af_advancedpets_uninstall(): bool
{
    global $db;
    $db->delete_query('settings',"name IN ('af_advancedpets_treats_enabled','af_advancedpets_transfers_enabled')");
    // Retain collection, outstanding obligations and receipts for reinstallation.
    return af_advancedpets_deactivate();
}

function af_advancedpets_collection(): AF_Pets_Collection
{
    global $db;
    if (!af_is_addon_enabled('advancedpets') || !empty($GLOBALS['af_pets_deactivated'])) {
        throw new RuntimeException('PETS_DISABLED');
    }
    $store = new AF_Pets_Store($db);
    $store->assertReady();
    return new AF_Pets_Collection($store);
}

function af_pets_labels(): array
{
    global $mybb;
    $language = (string)($mybb->user['language'] ?? '');
    if ($language === '') $language = (string)($mybb->settings['bblanguage'] ?? '');
    $language = $language === 'russian' ? 'russian' : 'english';
    return require __DIR__.'/languages/'.$language.'.php';
}

function af_pets_treats_enabled(): bool
{
    global $mybb;
    return !empty($mybb->settings['af_advancedpets_treats_enabled']);
}
