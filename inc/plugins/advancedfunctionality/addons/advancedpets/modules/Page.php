<?php

if (!defined('IN_MYBB')) { die('No direct access'); }

function af_pets_render_page(): void
{
    global $mybb, $header, $headerinclude, $footer;
    $actor = (int)($mybb->user['uid'] ?? 0);
    if (!$actor || empty($mybb->usergroup['canview']) || !empty($mybb->usergroup['isbannedgroup'])) error_no_permission();

    $labels = af_pets_labels();
    $id = $mybb->get_input('pet_id',MyBB::INPUT_INT);
    try {
        $collection = af_advancedpets_collection();
    } catch (Throwable) {
        error($labels['unavailable']);
    }

    $offer = $mybb->get_input('offer');
    if ($mybb->request_method === 'post') {
        verify_post_check($mybb->get_input('my_post_key'));
        $version = $mybb->get_input('version',MyBB::INPUT_INT);
        $operation = 'owner:'.$actor.':'.$mybb->get_input('operation');
        try {
            $action = $mybb->get_input('action');
            $receipt = match ($action) {
                'offer_transfer' => $collection->offerTransfer($actor,$id,$version,$mybb->get_input('recipient',MyBB::INPUT_INT),$operation),
                'accept_transfer' => $collection->acceptTransfer($actor,$offer,$operation),
                'rename' => $collection->rename($actor,$id,$version,$mybb->get_input('name'),$operation),
                'treat' => $collection->applyTreat($actor,$id,$version,$mybb->get_input('item_id',MyBB::INPUT_INT),
                    $mybb->get_input('inventory_version',MyBB::INPUT_INT),$mybb->get_input('definition_fingerprint'),$operation),
                default => throw new RuntimeException('PETS_OPERATION_INVALID'),
            };
        } catch (Throwable $exception) {
            $label = match ($exception->getMessage()) {
                'PETS_TRANSFER_UNAVAILABLE', 'PETS_OWNER_REQUIRED' => 'transfer_unavailable',
                'PETS_VERSION_CONFLICT' => 'version_conflict',
                'PETS_BATTLE_BUSY' => 'battle_busy',
                'PETS_TREAT_FULL_HP' => 'treat_full',
                'PETS_TREAT_INVENTORY_CHANGED' => 'treat_changed',
                default => 'failed',
            };
            error($labels[$label]);
        }
        if ($action === 'offer_transfer') {
            redirect('pets.php?pet_id='.$id.'&sent='.rawurlencode($receipt['operation_key']),$labels['offer_created']);
        }
        redirect('pets.php?pet_id='.$receipt['pet_id'],$labels['collection']);
    }

    if ($offer !== '') {
        $transfer = $collection->transferOffer($actor,$offer);
        if (!$transfer) error_no_permission();
        $body = '<p>'.htmlspecialchars_uni($labels['accept_transfer']).' #'.$transfer['pet_id']
            .' · UID '.$transfer['sender_uid'].'</p><form method="post" action="pets.php?offer='.rawurlencode($offer).'">'
            .af_pets_post_fields($transfer,'accept_transfer').'<button class="button" type="submit">'
            .htmlspecialchars_uni($labels['accept_transfer']).'</button></form>';
    } elseif ($id > 0) {
        $pet = $collection->read($actor,$id);
        if (!$pet) error_no_permission();
        $body = af_pets_render_card($collection,$actor,$pet,$labels);
    } else {
        $filter = $mybb->get_input('phase');
        if (!in_array($filter,['kennel','pending','active','return_pending'],true)) $filter = '';
        $page = $collection->page($actor,$mybb->get_input('after',MyBB::INPUT_INT),$filter);
        $rows = '';
        foreach ($page['items'] as $pet) {
            $rows .= '<tr><td class="trow1"><a href="pets.php?pet_id='.$pet['pet_id'].'">'.htmlspecialchars_uni($pet['name'])
                .'</a></td><td class="trow1">'.htmlspecialchars_uni($pet['species']['title']).'</td><td class="trow1">'
                .$pet['hp'].' / '.$pet['max_hp'].'</td><td class="trow1">'.htmlspecialchars_uni(af_pets_state_label($pet,$labels)).'</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td class="trow1" colspan="4">'.htmlspecialchars_uni($labels['empty']).'</td></tr>';
        $body = '<p><a href="kb.php?type=arpg_pet">'.htmlspecialchars_uni($labels['catalog']).'</a></p>'
            .'<form method="get" action="pets.php"><label>'.htmlspecialchars_uni($labels['state']).' <select name="phase">';
        foreach ([''=>'all','kennel'=>'kennel','pending'=>'pending','active'=>'active','return_pending'=>'return_pending'] as $key=>$label) {
            $body .= '<option value="'.$key.'"'.($key === $filter ? ' selected' : '').'>'.htmlspecialchars_uni($labels[$label]).'</option>';
        }
        $body .= '</select></label> <button class="button" type="submit">'.htmlspecialchars_uni($labels['filter']).'</button></form>'
            .'<table class="tborder"><thead><tr>';
        foreach (['name','species','health','state'] as $column) $body .= '<th class="tcat" scope="col">'.htmlspecialchars_uni($labels[$column]).'</th>';
        $body .= '</tr></thead><tbody>'.$rows.'</tbody></table>';
        if ($page['next_after'] !== null) {
            $body .= '<p><a href="pets.php?after='.$page['next_after'].'&amp;phase='.$filter.'">'.htmlspecialchars_uni($labels['next']).'</a></p>';
        }
    }
    $title = htmlspecialchars_uni($labels['collection']);
    add_breadcrumb($labels['collection'],'pets.php');
    output_page('<!DOCTYPE html><html><head><title>'.$title.'</title>'.$headerinclude.'</head><body>'.$header
        .'<div class="pun atf-page-shell"><main><h1>'.$title.'</h1>'.$body.'</main></div>'.$footer.'</body></html>');
}

function af_pets_state_label(array $pet, array $labels): string
{
    if ($pet['life_state'] === 'dead') return $labels['dead'];
    return $labels[$pet['phase']] ?? $labels['unavailable'];
}

function af_pets_render_card(AF_Pets_Collection $collection, int $actor, array $pet, array $labels): string
{
    global $mybb;
    $id = $pet['pet_id'];
    $name = htmlspecialchars_uni($pet['name']);
    $key = rawurlencode($pet['species']['key']);
    $body = '<p><a href="pets.php">'.htmlspecialchars_uni($labels['collection']).'</a></p><section class="tborder">'
        .'<h2 class="thead">'.$name.'</h2><div class="trow1"><p><a href="kb.php?type=arpg_pet&amp;key='.$key.'">'
        .htmlspecialchars_uni($pet['species']['title']).'</a> · '.htmlspecialchars_uni($pet['species']['definition_version']['declared_version'])
        .' · #'.$id.'</p><p>'.htmlspecialchars_uni(af_pets_state_label($pet,$labels)).' · '.$pet['hp'].' / '.$pet['max_hp'].' HP</p>';
    $body .= '<p>'.htmlspecialchars_uni($labels['source']).' '.htmlspecialchars_uni($labels['source_'.$pet['source_system']] ?? $pet['source_system']).'</p>';
    if ($pet['recovery_seconds'] > 0) {
        $minutes = intdiv($pet['recovery_seconds'] + 59,60);
        $body .= '<p>'.htmlspecialchars_uni(sprintf($labels['recovery_time'],$minutes)).'</p>';
    }
    if (!empty($pet['species']['icon_url'])) {
        $body .= '<img src="'.htmlspecialchars_uni($pet['species']['icon_url']).'" alt="" width="64" height="64">';
    }
    if ($pet['phase'] === 'kennel') {
        $body .= '<form method="post" action="pets.php?pet_id='.$id.'">'.af_pets_post_fields($pet,'rename')
            .'<label>'.htmlspecialchars_uni($labels['name']).' <input class="textbox" name="name" maxlength="191" value="'.$name.'" required></label> '
            .'<button class="button" type="submit">'.htmlspecialchars_uni($labels['rename']).'</button></form>';
    }
    if (AF_Pets_Collection::transferAllowed($pet)) {
        $body .= '<form method="post" action="pets.php?pet_id='.$id.'">'.af_pets_post_fields($pet,'offer_transfer')
            .'<label>'.htmlspecialchars_uni($labels['recipient']).' <input class="textbox" type="number" name="recipient" min="1" required></label> '
            .'<button class="button" type="submit">'.htmlspecialchars_uni($labels['offer_transfer']).'</button></form>';
        $sent = $mybb->get_input('sent');
        $receipt = $sent !== '' ? $collection->lookup($actor,$sent) : null;
        if ($receipt && ($receipt['reason'] ?? '') === 'owner_transfer_offer' && $receipt['pet_id'] === $id
            && $receipt['version'] === $pet['version']) {
            $link = htmlspecialchars_uni(rtrim((string)$mybb->settings['bburl'],'/').'/pets.php?offer='.rawurlencode($sent));
            $body .= '<p><label>'.htmlspecialchars_uni($labels['share_offer']).' <input class="textbox" readonly value="'.$link.'"></label></p>';
        }
    }
    if ($pet['phase'] === 'kennel' && $pet['life_state'] === 'alive' && $pet['hp'] < $pet['max_hp']
        && af_pets_treats_enabled() && af_is_addon_enabled('advancedinventory')) {
        $treatPage = $mybb->get_input('treat_page',MyBB::INPUT_INT);
        if ($treatPage > 0) {
            try {
                $options = $collection->treatOptions($actor,$pet,$treatPage);
            } catch (Throwable) {
                $options = ['items'=>[],'next_page'=>null];
            }
            $body .= '<ul>';
            foreach ($options['items'] as $option) {
                $body .= '<li><a href="pets.php?pet_id='.$id.'&amp;item_id='.$option['item_id'].'">'
                    .htmlspecialchars_uni($option['label']).'</a></li>';
            }
            if (!$options['items']) $body .= '<li>'.htmlspecialchars_uni($labels['no_treats']).'</li>';
            $body .= '</ul>';
            if ($options['next_page'] !== null) {
                $body .= '<p><a href="pets.php?pet_id='.$id.'&amp;treat_page='.$options['next_page'].'">'
                    .htmlspecialchars_uni($labels['next']).'</a></p>';
            }
        } else {
            $body .= '<p><a href="pets.php?pet_id='.$id.'&amp;treat_page=1">'.htmlspecialchars_uni($labels['treats']).'</a></p>';
        }
        $itemId = $mybb->get_input('item_id',MyBB::INPUT_INT);
        if ($itemId > 0) {
            try {
                $choice = $collection->treatChoice($actor,$itemId);
            } catch (Throwable) {
                $choice = null;
            }
            $body .= $choice ? '<form method="post" action="pets.php?pet_id='.$id.'">'.af_pets_post_fields($pet,'treat')
                .'<input type="hidden" name="item_id" value="'.$choice['item_id'].'">'
                .'<input type="hidden" name="inventory_version" value="'.$choice['inventory_version'].'">'
                .'<input type="hidden" name="definition_fingerprint" value="'.htmlspecialchars_uni($choice['fingerprint']).'">'
                .htmlspecialchars_uni($choice['label']).' · '.htmlspecialchars_uni(sprintf($labels['recovery_bonus'],$choice['recovery_seconds']))
                .' <button class="button" type="submit">'.htmlspecialchars_uni($labels['use_treat']).'</button></form>'
                : '<p>'.htmlspecialchars_uni($labels['no_treat']).'</p>';
        }
    }
    return $body.'</div></section>';
}

function af_pets_post_fields(array $pet, string $action): string
{
    global $mybb;
    return '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
        .'<input type="hidden" name="operation" value="'.bin2hex(random_bytes(16)).'">'
        .'<input type="hidden" name="version" value="'.$pet['version'].'">'
        .'<input type="hidden" name="action" value="'.$action.'">';
}
