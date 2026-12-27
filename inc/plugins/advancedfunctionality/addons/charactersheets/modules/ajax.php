<?php
if (!defined('IN_MYBB')) {
    die('No direct access');
}

function af_charactersheets_handle_api(): void
{
    try {
        af_charactersheets_handle_api_impl();
    } catch (Throwable $e) {
        if (str_starts_with($e->getMessage(),'INV_')) af_charactersheets_json_error('inventory_conflict',$e->getMessage(),[],409);
        $debug = [];
        if (af_charactersheets_is_api_debug_user()) {
            $debug = [
                'exception' => get_class($e),
                'file' => (string)$e->getFile(),
                'line' => (int)$e->getLine(),
                'trace' => $e->getTraceAsString(),
            ];
        }

        af_charactersheets_json_error(
            'internal_error',
            'Internal server error',
            $debug,
            500
        );
    }
}

function af_charactersheets_handle_api_impl(): void
{
    global $mybb;

    if (!af_charactersheets_is_enabled()) {
        af_charactersheets_json_error('addon_disabled', 'Addon disabled');
    }

    $do = (string)$mybb->get_input('do');
    $sheet_id = (int)$mybb->get_input('sheet_id');
    $sheet = af_charactersheets_get_sheet_by_id($sheet_id);
    if (empty($sheet)) {
        af_charactersheets_json_error('sheet_not_found', 'Sheet not found', [], 404);
    }

    $fid_for_mod = 0;
    if (!empty($sheet['tid'])) {
        global $db;
        $tid = (int)$sheet['tid'];
        if ($tid > 0) {
            $fid_for_mod = (int)$db->fetch_field(
                $db->simple_select('threads', 'fid', 'tid=' . $tid, ['limit' => 1]),
                'fid'
            );
        }
    }

    $can_edit = af_charactersheets_user_can_edit_sheet($sheet, $mybb->user ?? []);
    $can_edit_loadout = $can_edit || af_charactersheets_user_is_admin_or_moderator($mybb->user ?? [], $fid_for_mod);
    $can_manage = af_cs_can_manage_sheet((int)($mybb->user['uid'] ?? 0), (int)($sheet['uid'] ?? 0));
    $can_award = af_charactersheets_user_can_award_exp($mybb->user ?? [], $fid_for_mod);
    $can_staff_reset = af_charactersheets_user_can_staff_reset($mybb->user ?? [], $fid_for_mod);
    $is_staff = af_cs_is_staff($mybb->user ?? [], $fid_for_mod);
    $can_manage_knowledge_selection = af_charactersheets_user_can_manage_knowledge_selection($sheet, $mybb->user ?? [], $fid_for_mod);

    if (in_array($do, [
        'save_attributes',
        'save_choice',
        'cs_skill_buy',
        'buy_skill',
        'cs_skill_set_rank',
        'cs_skill_unbuy',
        'add_knowledge',
        'remove_knowledge',
        'delete_sheet',
        'add_ability',
        'remove_ability',
        'toggle_ability',
        'inventory_add_item',
        'inventory_remove_item',
        'inventory_set_qty',
        'inventory_toggle_item',
        'equip_augmentation',
        'unequip_augmentation',
        'move_augmentation',
        'equip_equipment',
        'unequip_equipment',
        'set_active_weapon',
        'equip_talent',
        'unequip_talent',
        'reset_talent_slots',
        'reset_attributes',
        'reset_skills',
    ], true)) {
        if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
            af_charactersheets_json_error('invalid_post_key', 'Invalid post key', [], 403);
        }
    }

    if ($do === 'delete_sheet') {
        $reason = trim((string)$mybb->get_input('reason'));
        if (!af_charactersheets_user_can_delete_sheet($sheet, $mybb->user ?? [])) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }

        if (!af_charactersheets_delete_sheet($sheet_id, $mybb->user ?? [], $reason)) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Delete failed']);
        }

        $redirect = (string)$mybb->get_input('redirect');
        if ($redirect === '') {
            $redirect = af_charactersheets_url(['action' => 'list']);
        }

        af_charactersheets_json_response([
            'success' => true,
            'deleted' => true,
            'redirect' => $redirect,
        ]);
    }

    $base = af_charactersheets_json_decode((string)($sheet['base_json'] ?? ''));
    $build = af_charactersheets_json_decode((string)($sheet['build_json'] ?? ''));
    $progress = af_charactersheets_json_decode((string)($sheet['progress_json'] ?? ''));
    $build = af_charactersheets_normalize_build($build);
    $updated_skill_key = '';

    if ($do === 'save_attributes') {
        if (!$can_manage) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }

        $allocations = $mybb->get_input('allocations', MyBB::INPUT_ARRAY);
        $allowed = array_keys(af_charactersheets_default_attributes());
        $sanitized = [];
        foreach ($allowed as $key) {
            $value = (int)($allocations[$key] ?? 0);
            if ($value < 0) {
                $value = 0;
            }
            $sanitized[$key] = $value;
        }

        if (!empty($build['attributes_locked']) && !$is_staff) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Attributes are locked']);
        }

        $prev_build = $build;
        $build['attributes_allocated'] = $sanitized;
        $build['allocated_stats'] = $sanitized;
        $prev_spent = 0;
        foreach ((array)($prev_build['attributes_allocated'] ?? []) as $value) {
            $prev_spent += (int)$value;
        }
        $new_spent = 0;
        foreach ($sanitized as $value) {
            $new_spent += (int)$value;
        }
        $delta = $new_spent - $prev_spent;
        $view = af_charactersheets_compute_sheet_view($sheet);
        $available = (int)($view['pool_max'] ?? 0) - $prev_spent;
        if ($delta > $available) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Not enough attribute points']);
        }
        if ($is_staff) {
            $build['attributes_locked'] = 0;
            $build['locked_attributes'] = 0;
        } else {
            $build['attributes_locked'] = 1;
            $build['locked_attributes'] = 1;
        }
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
        if ($delta !== 0) {
            af_charactersheets_log_points(
                $sheet_id,
                'attribute',
                -$delta,
                'attributes_allocation',
                ['delta' => $delta]
            );
        }
    } elseif ($do === 'save_choice') {
        if (!$can_edit) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }

        $choice_key = (string)$mybb->get_input('choice_key');
        $choice_value = (string)$mybb->get_input('choice_value');
        $choice_values = array_values(array_filter(array_map('trim', explode(',', $choice_value)), static function ($value) {
            return $value !== '';
        }));
        $allowed_attr_choices = ['race_attr_bonus_choice', 'race_variant_attr_bonus_choice', 'class_attr_bonus_choice', 'theme_attr_bonus_choice'];
        $is_stat_bonus_choice = (bool)preg_match('/^(race|race_variant|class|theme)_stat_bonus_choice(?:_.+)?$/', $choice_key);
        if (!empty($build['attributes_locked']) && !$is_staff && (in_array($choice_key, $allowed_attr_choices, true) || $is_stat_bonus_choice)) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Attributes are locked']);
        }

        if (in_array($choice_key, $allowed_attr_choices, true)) {
            if (!array_key_exists($choice_value, af_charactersheets_default_attributes())) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid attribute']);
            }
        } elseif ($is_stat_bonus_choice) {
            if (empty($choice_values)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid attributes']);
            }
            foreach ($choice_values as $value) {
                if (!array_key_exists($value, af_charactersheets_default_attributes())) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Invalid attribute']);
                }
            }
            $choice_value = implode(',', $choice_values);
        } elseif (strpos($choice_key, 'skill_bonus_choice_') === 0) {
            $skills = af_charactersheets_get_skills_catalog(true);
            $allowed = array_map(static function ($row) {
                return (string)($row['slug'] ?? '');
            }, $skills);
            if ($choice_value === '' || !in_array($choice_value, $allowed, true)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid skill']);
            }
        } elseif (preg_match('/^(race|race_variant|class|theme)_skill_pick_choice_/', $choice_key)) {
            $context = cs_resolve_character_kb_context($sheet_id);
            $choice_config = [];
            foreach (af_charactersheets_collect_skill_pick_choices($context, $build) as $item) {
                if ((string)($item['choice_key'] ?? '') === $choice_key) {
                    $choice_config = $item;
                    break;
                }
            }
            if (!$choice_config) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Unknown skill choice']);
            }

            $allowed_options = array_keys((array)($choice_config['options'] ?? []));
            $pick_limit = max(1, (int)($choice_config['pick'] ?? 1));
            if (empty($choice_values)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Select at least one skill']);
            }
            if (count($choice_values) > $pick_limit) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Too many selected skills']);
            }
            foreach ($choice_values as $value) {
                if (!in_array($value, $allowed_options, true)) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Invalid skill']);
                }
            }
            $choice_value = implode(',', array_values(array_unique($choice_values)));
        } else {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid choice']);
        }
        $build['choices'][$choice_key] = $choice_value;
        $build['picks'][$choice_key] = $choice_value;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif (in_array($do, ['cs_skill_buy',
        'buy_skill', 'cs_skill_set_rank', 'cs_skill_unbuy'], true)) {
        if (!$can_manage) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        $skill_key = trim((string)$mybb->get_input('skill_key'));
        if ($skill_key === '') {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid skill']);
        }

        $context = cs_resolve_character_kb_context($sheet_id);
        $skill_map = [];
        foreach ((array)($context['skills_all'] ?? []) as $resolved) {
            $key = (string)($resolved['key'] ?? '');
            if ($key !== '') {
                $skill_map[$key] = $resolved;
            }
        }
        if (!isset($skill_map[$skill_key])) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Unknown skill']);
        }

        $rows = af_charactersheets_get_sheet_skills($sheet_id);
        $existing = [];
        foreach ($rows as $row) {
            if ((string)($row['skill_key'] ?? '') === $skill_key) {
                $existing = $row;
                break;
            }
        }

        $view = af_charactersheets_compute_sheet_view($sheet);
        $available = (int)($view['skill_pool_remaining'] ?? 0);
        $skill_data = (array)($skill_map[$skill_key]['data']['skill'] ?? []);
        $view_skill = [];
        foreach ((array)($view['skills'] ?? []) as $item) {
            if ((string)($item['skill_key'] ?? '') === $skill_key) {
                $view_skill = (array)$item;
                break;
            }
        }
        $rank_max = max(1, (int)($view_skill['rank_max'] ?? $skill_data['rank_max_final'] ?? $skill_data['rank_max'] ?? $skill_data['max_rank'] ?? 5));
        $rank_min = max(0, (int)($view_skill['rank_min'] ?? 0));

        if ($do === 'cs_skill_buy' || $do === 'buy_skill') {
            $current_rank = max(0, (int)($existing['skill_rank'] ?? 0));
            $source = (string)($existing['source'] ?? 'manual');
            $next_rank = $current_rank + 1;
            if ($next_rank > $rank_max) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Rank max reached']);
            }
            $cost = af_charactersheets_skill_rank_cost_for_target($next_rank);
            if ($available < $cost) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Not enough skill points']);
            }
            if ($source === '') {
                $source = 'manual';
            }
            af_charactersheets_upsert_sheet_skill($sheet_id, (int)($sheet['uid'] ?? 0), $skill_key, $next_rank, 1, $source);
            $updated_skill_key = $skill_key;
        } elseif ($do === 'cs_skill_set_rank') {
            $next_rank = (int)$mybb->get_input('skill_rank');
            $current_rank = max(0, (int)($existing['skill_rank'] ?? 0));
            $source = (string)($existing['source'] ?? 'manual');
            if ($next_rank < $rank_min || $next_rank > $rank_max) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Rank out of bounds']);
            }
            $cost_delta = af_charactersheets_skill_rank_total_cost($next_rank) - af_charactersheets_skill_rank_total_cost($current_rank);
            if ($cost_delta > $available) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Not enough skill points']);
            }
            if ($source === '') {
                $source = 'manual';
            }
            $is_active = $next_rank > 0 ? 1 : 0;
            af_charactersheets_upsert_sheet_skill($sheet_id, (int)($sheet['uid'] ?? 0), $skill_key, $next_rank, $is_active, $source);
            $updated_skill_key = $skill_key;
        } else {
            if (!$can_staff_reset) {
                af_charactersheets_json_error('no_permission', 'Permission denied', [], 403);
            }
            if (empty($existing)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Skill not found']);
            }
            $current_rank = max(0, (int)($existing['skill_rank'] ?? 0));
            $source = (string)($existing['source'] ?? 'manual');
            if ($current_rank <= $rank_min) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Rank already at minimum']);
            }
            if ($rank_min <= 0) {
                af_charactersheets_delete_sheet_skill($sheet_id, $skill_key);
            } else {
                af_charactersheets_upsert_sheet_skill($sheet_id, (int)($sheet['uid'] ?? 0), $skill_key, $rank_min, 1, $source !== '' ? $source : 'manual');
            }
            $updated_skill_key = $skill_key;
        }
        $build['locked_skills'] = 0;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif ($do === 'add_knowledge' || $do === 'remove_knowledge') {
        if (!$can_edit) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        $type = (string)$mybb->get_input('type');
        $key = (string)$mybb->get_input('key');
        if (!in_array($type, ['knowledge', 'language'], true) || $key === '') {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid knowledge request']);
        }
        $knowledge = (array)($build['knowledge'] ?? []);
        $list_key = $type === 'knowledge' ? 'knowledges' : 'languages';
        $selected = array_values(array_unique(array_filter((array)($knowledge[$list_key] ?? []))));

        if ($do === 'add_knowledge') {
            $view = af_charactersheets_compute_sheet_view($sheet);
            $remaining = $type === 'knowledge'
                ? (int)($view['knowledge']['remaining'] ?? 0)
                : (int)($view['languages']['remaining'] ?? 0);
            if ($remaining <= 0) {
                af_charactersheets_json_response(['success' => false, 'error' => 'No slots available']);
            }
            $entry = af_charactersheets_kb_get_entry($type, $key);
            if (empty($entry)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Unknown knowledge']);
            }
            if (!in_array($key, $selected, true)) {
                $selected[] = $key;
            }
        } else {
            if (!$can_manage_knowledge_selection) {
                af_charactersheets_json_error('knowledge_locked', 'Knowledge and language choices are locked', [], 403);
            }
            $selected = array_values(array_filter($selected, static function ($item) use ($key) {
                return $item !== $key;
            }));
        }

        $knowledge[$list_key] = $selected;
        $build['knowledge'] = $knowledge;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif ($do === 'add_ability' || $do === 'remove_ability' || $do === 'toggle_ability') {
        if (!$can_edit) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        $type = (string)$mybb->get_input('type');
        $key = (string)$mybb->get_input('key');
        if ($type === '' || $key === '') {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid ability']);
        }
        $entry = af_charactersheets_kb_get_entry($type, $key);
        if (empty($entry)) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Unknown ability']);
        }

        $abilities = (array)($build['abilities'] ?? []);
        $owned = (array)($abilities['owned'] ?? []);
        $slots_total = (int)($abilities['slots_total'] ?? 0);

        if ($do === 'add_ability') {
            if ($slots_total <= count($owned)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'No slots available']);
            }
            foreach ($owned as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if ((string)($item['type'] ?? '') === $type && (string)($item['key'] ?? '') === $key) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Ability already owned']);
                }
            }
            $owned[] = [
                'type' => $type,
                'key' => $key,
                'equipped' => false,
                'slot' => '',
                'added_at' => TIME_NOW,
            ];
        } elseif ($do === 'remove_ability') {
            $owned = array_values(array_filter($owned, static function ($item) use ($type, $key) {
                return !is_array($item) || (string)($item['type'] ?? '') !== $type || (string)($item['key'] ?? '') !== $key;
            }));
        } else {
            $equip = (int)$mybb->get_input('equipped') === 1;
            $found = false;
            foreach ($owned as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                if ((string)($item['type'] ?? '') === $type && (string)($item['key'] ?? '') === $key) {
                    $owned[$idx]['equipped'] = $equip;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Ability not owned']);
            }
            if ($slots_total <= 0) {
                foreach ($owned as $idx => $item) {
                    if (is_array($item)) {
                        $owned[$idx]['equipped'] = false;
                    }
                }
            } else {
                $equipped_count = 0;
                foreach ($owned as $item) {
                    if (!empty($item['equipped'])) {
                        $equipped_count++;
                    }
                }
                if ($equipped_count > $slots_total) {
                    for ($i = count($owned) - 1; $i >= 0 && $equipped_count > $slots_total; $i--) {
                        if (!empty($owned[$i]['equipped'])) {
                            $owned[$i]['equipped'] = false;
                            $equipped_count--;
                        }
                    }
                }
            }
        }

        $abilities['owned'] = array_values($owned);
        $build['abilities'] = $abilities;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif (in_array($do, ['inventory_add_item', 'inventory_remove_item', 'inventory_set_qty', 'inventory_toggle_item'], true)) {
        if (!$can_edit) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        $type = (string)$mybb->get_input('type');
        $key = (string)$mybb->get_input('key');
        if ($type === '' || $key === '') {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid item']);
        }
        $entry = af_charactersheets_kb_get_entry($type, $key);
        if (empty($entry)) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Unknown item']);
        }

        $inventory = (array)($build['inventory'] ?? []);
        $items = (array)($inventory['items'] ?? []);
        $found = false;
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (af_charactersheets_get_inventory_item_type($item) === $type && af_charactersheets_get_inventory_item_key($item) === $key) {
                $found = true;
                $items[$idx]['kb_type'] = $type;
                $items[$idx]['kb_key'] = $key;
                if ($do === 'inventory_add_item') {
                    $items[$idx]['qty'] = (int)($item['qty'] ?? 0) + max(1, (int)$mybb->get_input('qty'));
                } elseif ($do === 'inventory_set_qty') {
                    $qty = (int)$mybb->get_input('qty');
                    if ($qty <= 0) {
                        unset($items[$idx]);
                    } else {
                        $items[$idx]['qty'] = $qty;
                    }
                } elseif ($do === 'inventory_toggle_item') {
                    $items[$idx]['equipped'] = (int)$mybb->get_input('equipped') === 1;
                } else {
                    unset($items[$idx]);
                }
                break;
            }
        }

        if (!$found && $do === 'inventory_toggle_item') {
            af_charactersheets_json_response(['success' => false, 'error' => 'Item not found']);
        }

        if (!$found && $do !== 'inventory_remove_item' && $do !== 'inventory_toggle_item') {
            $qty = max(1, (int)$mybb->get_input('qty'));
            $items[] = [
                'kb_type' => $type,
                'kb_key' => $key,
                'qty' => $qty,
                'equipped' => false,
                'slot' => '',
            ];
        }

        $inventory['items'] = array_values($items);
        $build['inventory'] = $inventory;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif ($do === 'equip_augmentation' || $do === 'unequip_augmentation' || $do === 'move_augmentation') {
        if (!$can_edit_loadout) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        $slot_configs = af_charactersheets_get_augmentation_slots();
        $slot = (string)$mybb->get_input('slot');
        if ($slot === '' || !array_key_exists($slot, $slot_configs)) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Invalid slot']);
        }
        $max_equipped = (int)($slot_configs[$slot]['max_equipped'] ?? 1);

        $augmentations = (array)($build['augmentations'] ?? []);
        $slots = (array)($augmentations['slots'] ?? []);

        if ($do === 'move_augmentation') {
            $from_slot = (string)$mybb->get_input('from_slot');
            $item_key = (string)$mybb->get_input('key');
            if ($from_slot === '' || !array_key_exists($from_slot, $slot_configs) || $item_key === '') {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid move payload']);
            }
            if ($from_slot !== $slot) {
                $source_items = af_charactersheets_normalize_slot_items($slots[$from_slot] ?? []);
                $move_item = null;
                $source_after = [];
                foreach ($source_items as $source_item) {
                    if (!is_array($source_item)) {
                        continue;
                    }
                    $source_key = (string)($source_item['key'] ?? $source_item['kb_key'] ?? '');
                    if ($move_item === null && $source_key === $item_key) {
                        $move_item = $source_item;
                        continue;
                    }
                    $source_after[] = $source_item;
                }
                if (!is_array($move_item)) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Augmentation not found in source slot']);
                }

                $move_type = (string)($move_item['type'] ?? $move_item['kb_type'] ?? '');
                $entry = af_charactersheets_kb_get_entry($move_type, $item_key);
                if (empty($entry)) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Unknown augmentation']);
                }
                $allowed_slots = af_charactersheets_pick_augmentation_slots($entry);
                if ($allowed_slots && !in_array($slot, $allowed_slots, true)) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Slot not allowed for this augmentation']);
                }

                $target_max = (int)($slot_configs[$slot]['max_equipped'] ?? 1);
                if ($target_max <= 1) {
                    if (!empty($slots[$slot])) {
                        af_charactersheets_json_response(['success' => false, 'error' => 'Slot is occupied']);
                    }
                    $slots[$slot] = [
                        'type' => $move_type,
                        'key' => $item_key,
                    ];
                } else {
                    $target_items = af_charactersheets_normalize_slot_items($slots[$slot] ?? []);
                    if (count($target_items) >= $target_max) {
                        af_charactersheets_json_response(['success' => false, 'error' => 'Slot is full']);
                    }
                    $target_items[] = [
                        'type' => $move_type,
                        'key' => $item_key,
                    ];
                    $slots[$slot] = $target_items;
                }

                $source_max = (int)($slot_configs[$from_slot]['max_equipped'] ?? 1);
                $slots[$from_slot] = $source_max <= 1 ? null : array_values($source_after);
            }
        } elseif ($do === 'equip_augmentation') {
            $type = (string)$mybb->get_input('type');
            $key = (string)$mybb->get_input('key');
            if ($type === '' || $key === '') {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid augmentation']);
            }
            $entry = af_charactersheets_kb_get_entry($type, $key);
            if (empty($entry)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Unknown augmentation']);
            }
            $allowed_slots = af_charactersheets_pick_augmentation_slots($entry);
            if ($allowed_slots && !in_array($slot, $allowed_slots, true)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Slot not allowed for this augmentation']);
            }

            $qty_owned = 0;
            $inventory = (array)($build['inventory'] ?? []);
            foreach ((array)($inventory['items'] ?? []) as $inv_item) {
                if (!is_array($inv_item)) {
                    continue;
                }
                if (af_charactersheets_get_inventory_item_type($inv_item) === $type
                    && af_charactersheets_get_inventory_item_key($inv_item) === $key
                ) {
                    $qty_owned = (int)($inv_item['qty'] ?? 0);
                    break;
                }
            }

            if ($qty_owned <= 0) {
                $owned = (array)($augmentations['owned'] ?? []);
                foreach ($owned as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    if ((string)($item['type'] ?? '') === $type && (string)($item['key'] ?? '') === $key) {
                        $qty_owned = 1;
                        break;
                    }
                }
            }

            if ($qty_owned <= 0) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Augmentation not owned']);
            }

            $equipped_count = 0;
            foreach ($slots as $slot_value) {
                foreach (af_charactersheets_normalize_slot_items($slot_value) as $equipped_item) {
                    if (!is_array($equipped_item)) {
                        continue;
                    }
                    if ((string)($equipped_item['type'] ?? $equipped_item['kb_type'] ?? '') === $type
                        && (string)($equipped_item['key'] ?? $equipped_item['kb_key'] ?? '') === $key
                    ) {
                        $equipped_count++;
                    }
                }
            }

            if ($equipped_count >= $qty_owned) {
                af_charactersheets_json_response(['success' => false, 'error' => 'No available augmentation copies']);
            }

            if ($max_equipped <= 1) {
                $slots[$slot] = [
                    'type' => $type,
                    'key' => $key,
                ];
            } else {
                $slot_items = af_charactersheets_normalize_slot_items($slots[$slot] ?? []);
                if (count($slot_items) >= $max_equipped) {
                    af_charactersheets_json_response(['success' => false, 'error' => 'Slot is full']);
                }
                $slot_items[] = [
                    'type' => $type,
                    'key' => $key,
                ];
                $slots[$slot] = $slot_items;
            }
        } else {
            $remove_key = (string)$mybb->get_input('key');
            if ($max_equipped <= 1) {
                $slots[$slot] = null;
            } else {
                $slot_items = af_charactersheets_normalize_slot_items($slots[$slot] ?? []);
                if ($remove_key !== '') {
                    $slot_items = array_values(array_filter($slot_items, function ($item) use ($remove_key) {
                        if (!is_array($item)) {
                            return false;
                        }
                        $item_key = (string)($item['key'] ?? $item['kb_key'] ?? '');
                        return $item_key !== $remove_key;
                    }));
                } else {
                    $slot_items = [];
                }
                $slots[$slot] = $slot_items;
            }
        }

        $augmentations['slots'] = $slots;
        $build['augmentations'] = $augmentations;
        af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
    } elseif (in_array($do,['equip_talent','unequip_talent','reset_talent_slots'],true)) {
        if (!$can_edit_loadout) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }
        require_once __DIR__.'/talent_requirements.php';
        global $db;
        if ($mybb->request_method !== 'post') af_charactersheets_json_error('invalid_method',af_cs_talent_label('requirement'),[],405);
        $ownerUid = (int)$sheet['uid'];
        $write = static function () use ($db,$mybb,$sheet,$ownerUid,$sheet_id,$do): ?string {
            $table = TABLE_PREFIX.AF_CS_SHEETS_TABLE;
            $result = $db->write_query("SELECT * FROM `{$table}` WHERE id={$sheet_id} FOR UPDATE",true);
            $fresh = $result ? $db->fetch_array($result) : null;
            if (!$fresh || $fresh['build_json'] !== $sheet['build_json'] || (int)$fresh['uid'] !== $ownerUid
                || $fresh['tid'] !== $sheet['tid']) return 'changed';
            if (af_is_addon_enabled('advancedcombatsystem') || $db->table_exists('af_acs_encounters')) {
                try {
                    require_once AF_ADDONS.'advancedcombatsystem/advancedcombatsystem.php';
                    af_advancedcombatsystem_assert_talent_loadout_editable($ownerUid,$sheet_id);
                } catch (RuntimeException $error) {
                    return $error->getMessage() === 'ACS_TALENT_LOADOUT_LOCKED' ? 'combat_locked' : 'unavailable';
                }
            }
            $build = af_charactersheets_json_decode((string)$fresh['build_json']);
            $slots = (array)($build['talents']['slots'] ?? []);
            $key = trim($mybb->get_input('key'));
            if ($do !== 'reset_talent_slots' && $key === '') return 'requirement';
            if ($do === 'reset_talent_slots') {
                if (!hash_equals(af_cs_talent_slot_revision($slots),$mybb->get_input('slot_revision'))) return 'changed';
                $slots = [];
            } elseif ($do === 'unequip_talent') {
                $slots = array_filter($slots,static fn($assigned): bool => $assigned !== $key);
            } else {
                $catalog = af_charactersheets_arpg_talent_catalog();
                $state = af_charactersheets_arpg_talent_state($build,$ownerUid);
                if (!isset($catalog[$key],$state['owned'][$key])) return 'requirement';
                $slot = trim($mybb->get_input('slot'));
                $allowed = af_cs_talent_slots($catalog[$key]['rules']);
                if ($slot === '') $slot = $allowed[0] ?? '';
                if (!in_array($slot,$allowed,true)) return 'requirement';
                $replaced = (string)($slots[$slot] ?? '');
                if ($replaced !== $key && $replaced !== $mybb->get_input('replace_talent_key')) return 'changed';
                $slots = array_filter($slots,static fn($assigned): bool => $assigned !== $key);
                $slots[$slot] = $key;
                $state['slots'] = array_intersect($slots,array_keys($state['owned']));
                $facts = [];
                if (!empty($catalog[$key]['rules']['requirements'])) {
                    af_charactersheets_require_modules(['combat_snapshot']);
                    if (af_is_addon_enabled('knowledgebase') && af_is_addon_enabled('advancedinventory')) {
                        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
                        $snapshot = af_cs_snapshot_read($fresh,['mechanical_projection'=>'acs-mechanical-properties.v1']);
                        $facts = af_cs_talent_snapshot_facts($snapshot);
                    }
                }
                if (af_cs_talent_requirements($state,$catalog,$facts)->reason($key) !== null) return 'requirement';
            }
            $build['talents']['slots'] = $slots;
            $json = $db->escape_string(af_charactersheets_json_encode($build));
            if (!$db->write_query("UPDATE `{$table}` SET build_json='{$json}',updated_at=".TIME_NOW." WHERE id={$sheet_id}",true)) {
                throw new RuntimeException('CS_TALENT_WRITE_FAILED');
            }
            return null;
        };
        require_once AF_ADDONS.'advancedinventory/modules/WriterBoundary.php';
        if (af_advinv_reservation_writers_enabled()) {
            $failure = af_advinv_writer()->run([$ownerUid],$write);
        } else {
            if (!$db->write_query('START TRANSACTION',true)) throw new RuntimeException('CS_TALENT_WRITE_FAILED');
            try {
                $failure = $write();
                if (!$db->write_query('COMMIT',true)) throw new RuntimeException('CS_TALENT_WRITE_FAILED');
            } catch (Throwable $error) {
                $db->write_query('ROLLBACK',true);
                throw $error;
            }
        }
        if ($failure !== null) af_charactersheets_json_error('talent_'.$failure,af_cs_talent_label($failure),[],409);
    } elseif ($do === 'equip_equipment' || $do === 'unequip_equipment' || $do === 'set_active_weapon') {
        if (!$can_edit_loadout) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Permission denied']);
        }

        $owner_uid = (int)($sheet['uid'] ?? 0);
        if ($owner_uid <= 0) {
            af_charactersheets_json_response(['success' => false, 'error' => 'Owner not found']);
        }

        if (!af_is_addon_enabled('advancedinventory') || !function_exists('af_advancedinventory_is_installed')
            || !af_advancedinventory_is_installed() || !function_exists('af_advinv_bind_legacy_support_slot')
            || !function_exists('af_advinv_unbind_legacy_slot')) {
            af_charactersheets_json_error('inventory_unavailable', 'AdvancedInventory is unavailable.', [], 409);
        }

        $loadoutWrite=function () use ($do,$owner_uid,$sheet_id,$base,$build,$progress) {
            global $mybb;
        if ($do === 'set_active_weapon') {
            $slot = (string)$mybb->get_input('slot');
            $allowedWeaponSlots = ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged'];
            if ($slot === '' || !in_array($slot, $allowedWeaponSlots, true)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid weapon slot']);
            }
            $state = function_exists('af_advinv_export_charactersheet_equipment_state')
                ? af_advinv_export_charactersheet_equipment_state($owner_uid)
                : [];
            if (empty((array)($state['equipped'][$slot] ?? []))) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Weapon is not equipped in this slot']);
            }
            if (af_advinv_reservation_writers_enabled()) {
                $fresh=af_advinv_writer()->rows('SELECT build_json FROM `'.TABLE_PREFIX.AF_CS_SHEETS_TABLE.'` WHERE id=? AND uid=?',[$sheet_id,$owner_uid])[0]??null;
                if (!$fresh) throw new RuntimeException('INV_SHEET_UNAVAILABLE');
                $current=json_decode((string)$fresh['build_json'],true,64,JSON_THROW_ON_ERROR);
                $oldSlot=(string)($current['equipment']['active_weapon_slot']??'');
                af_advinv_writer()->loadout($owner_uid,[$oldSlot,$slot],static fn()=>null);
            }
            $buildEquipment = (array)($build['equipment'] ?? []);
            $buildEquipment['active_weapon_slot'] = $slot;
            $build['equipment'] = $buildEquipment;
            af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
        } elseif ($do === 'equip_equipment') {
            $item_id = (int)$mybb->get_input('item_id');
            $slot = (string)$mybb->get_input('slot');
            $item = function_exists('af_inv_get_item_for_owner') ? af_inv_get_item_for_owner($owner_uid, $item_id) : [];
            if (empty($item)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Equipment not found']);
            }

            $subtype = trim((string)($item['subtype'] ?? ''));
            if ($subtype === '') {
                $subtype = af_advinv_classify_equipment_from_kb_meta(af_advinv_decode_meta_json((string)($item['meta_json'] ?? '')));
            }
            if (!in_array($subtype, ['weapon', 'armor', 'ammo', 'consumable', 'gear', 'artifact'], true)) {
                af_charactersheets_json_response(['success' => false, 'error' => 'Item is not valid equipment']);
            }

            if ($subtype !== 'consumable') {
                $equip = af_advinv_writer()->equip($owner_uid,$item_id,$slot,(int)$mybb->get_input('replace_item_id'));
                if (!$equip['ok']) {
                    return ['success'=>false] + $equip;
                }
                $slot = $equip['slot'];
            } else {
                $slot = $slot === '' ? 'support_1' : $slot;
                $slotCode = af_inv_map_legacy_support_slot($slot);
                $slotConfigs = af_inv_support_slots();
                if (!isset($slotConfigs[$slotCode])) {
                    return ['success'=>false,'error'=>'Invalid support slot'];
                }
                if (af_advinv_reservation_writers_enabled()) {
                    af_advinv_writer()->bind($owner_uid,$item_id,$slotCode,true);
                } else {
                    af_advinv_bind_legacy_support_slot($owner_uid, $item_id, $slotCode, (int)($slotConfigs[$slotCode]['sortorder'] ?? 0));
                }
            }
            $allowedWeaponSlots = ['weapon_mainhand', 'weapon_offhand', 'weapon_twohand', 'weapon_melee', 'weapon_ranged'];
            if (in_array($slot, $allowedWeaponSlots, true) && !empty((array)($build['equipment'] ?? [])) && empty((string)((array)($build['equipment'] ?? [])['active_weapon_slot'] ?? ''))) {
                $buildEquipment = (array)($build['equipment'] ?? []);
                $buildEquipment['active_weapon_slot'] = $slot;
                $build['equipment'] = $buildEquipment;
                af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
            }
        } else {
            $slot = (string)$mybb->get_input('slot');
            if ($slot === '') {
                af_charactersheets_json_response(['success' => false, 'error' => 'Invalid slot']);
            }
            $slotCode = af_inv_map_legacy_support_slot($slot);
            $itemId = (int)$mybb->get_input('item_id');
            $support = array_key_exists($slotCode, af_inv_support_slots());
            $bindingSlot = $support ? $slotCode : $slot;
            if (af_advinv_reservation_writers_enabled()) {
                af_advinv_writer()->unbind($owner_uid, $bindingSlot, $itemId, $support);
            } else {
                af_advinv_unbind_legacy_slot($owner_uid, $bindingSlot, $itemId, $support);
            }
            $buildEquipment = (array)($build['equipment'] ?? []);
            if ((string)($buildEquipment['active_weapon_slot'] ?? '') === $slot) {
                $buildEquipment['active_weapon_slot'] = '';
                $build['equipment'] = $buildEquipment;
                af_charactersheets_update_sheet_json($sheet_id, $base, $build, $progress);
            }
        }
        };
        $failure = af_advinv_reservation_writers_enabled()
            ? af_advinv_writer()->run([$owner_uid],$loadoutWrite) : $loadoutWrite();
        if (is_array($failure)) af_charactersheets_json_response($failure);
    } elseif ($do === 'reset_attributes') {
        if (!$can_staff_reset) {
            af_charactersheets_json_error('no_permission', 'Permission denied', [], 403);
        }
        if (!af_charactersheets_reset_attributes($sheet_id)) {
            af_charactersheets_json_error('reset_failed', 'Reset failed');
        }
    } elseif ($do === 'reset_skills') {
        if (!$can_staff_reset) {
            af_charactersheets_json_error('no_permission', 'Permission denied', [], 403);
        }
        if (!af_charactersheets_reset_skills($sheet_id)) {
            af_charactersheets_json_error('reset_failed', 'Reset failed');
        }
    } elseif ($do === 'grant_exp') {
        af_charactersheets_json_error('disabled', 'Manual EXP adjust moved to balance_manage', [], 410);
    } else {
        af_charactersheets_json_error('unknown_action', 'Unknown action', [], 400);
    }

    $sheet = af_charactersheets_get_sheet_by_id($sheet_id);
    $view = af_charactersheets_compute_sheet_view($sheet);
    $can_view_ledger = af_charactersheets_user_can_view_ledger($sheet, $mybb->user ?? [], $fid_for_mod);
    $build = af_charactersheets_normalize_build(af_charactersheets_json_decode((string)($sheet['build_json'] ?? '')));
    $attributes_locked = !empty($build['attributes_locked']);
    $can_edit_attributes = ($can_edit && !$attributes_locked) || $is_staff;

    $attributes_html = af_charactersheets_build_attributes_html($view, $can_edit_attributes, $can_view_ledger, $can_staff_reset, $attributes_locked);
    $progress_html = af_charactersheets_build_progress_html($view, $sheet, $can_award, $can_view_ledger);
    $skills_locked = !empty($build['locked_skills']);
    $can_manage_skills = $can_manage && (!$skills_locked || $is_staff);
    $skills_html = af_charactersheets_build_skills_html($view, $can_manage_skills, $can_view_ledger, $can_staff_reset, $skills_locked);
    $knowledge_html = af_charactersheets_build_knowledge_html($view, $can_edit, $can_view_ledger, $can_manage_knowledge_selection);
    $abilities_html = af_charactersheets_build_abilities_html((int)($sheet['uid'] ?? 0));
    $inventory_uid = (int)($sheet['uid'] ?? 0);
    $augmentations_html = af_charactersheets_build_augments_html($build, $can_edit_loadout, $view, $inventory_uid);
    $atf_index = [];
    $tid = (int)($sheet['tid'] ?? 0);
    if ($tid > 0) {
        $atf_index = af_charactersheets_index_fields(af_charactersheets_get_atf_fields($tid));
    }
    $render_profile = af_charactersheets_resolve_render_path($sheet, $view, $atf_index);
    $equipment_html = $render_profile === 'arpg'
        ? af_charactersheets_build_arpg_equipment_html($build, $can_edit_loadout, $inventory_uid)
        : af_charactersheets_build_equipment_html($build, $can_edit_loadout, $inventory_uid);
    $mechanics_html = af_charactersheets_build_mechanics_html($view);

    $response_payload = [
        'pool' => [
            'total' => (int)($view['skill_pool_total'] ?? 0),
            'spent' => (int)($view['skill_pool_spent'] ?? 0),
            'available' => (int)($view['skill_pool_remaining'] ?? 0),
            'remaining' => (int)($view['skill_pool_remaining'] ?? 0),
        ],
        'rank_bonus_map' => (array)($view['rank_bonus_map'] ?? []),
        'skill_row' => $updated_skill_key !== '' ? af_charactersheets_find_skill_view_row($view, $updated_skill_key) : null,
        'view' => $view,
        'attributes_html' => $attributes_html,
        'progress_html' => $progress_html,
        'skills_html' => $skills_html,
        'html_skills' => $skills_html,
        'knowledge_html' => $knowledge_html,
        'abilities_html' => $abilities_html,
        'augmentations_html' => $augmentations_html,
        'equipment_html' => $equipment_html,
        'mechanics_html' => $mechanics_html,
    ];

    af_cs_json_ok(array_merge($response_payload, [
        'payload' => $response_payload,
    ]));
}

function af_charactersheets_json_response(array $data, int $status = 200): void
{
    $data = af_charactersheets_normalize_api_payload($data);

    $buffered = 0;
    while (ob_get_level() > 0) {
        $buffered += (int)ob_get_length();
        @ob_end_clean();
    }

    if ($buffered > 0) {
        error_log('[AF CS] Cleared buffered output before JSON response: ' . $buffered . ' bytes');
    }

    if (function_exists('http_response_code') && !headers_sent()) {
        if ($status < 100) {
            $status = 200;
        }
        http_response_code($status);
    }

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
    }

    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function af_charactersheets_json_ok(array $payload = []): void
{
    af_cs_json_ok($payload);
}

function af_cs_json_ok(array $payload = []): void
{
    af_charactersheets_json_response(array_merge(['ok' => true, 'success' => true], $payload), 200);
}

function af_charactersheets_json_error(string $code, string $message, array $debug = [], int $status = 200): void
{
    af_cs_json_err($message, array_merge(['code' => $code], $debug), $status);
}

function af_cs_json_err(string $message, array $extra = [], int $http = 400): void
{
    $code = (string)($extra['code'] ?? 'request_failed');
    unset($extra['code']);

    $payload = [
        'ok' => false,
        'success' => false,
        'error' => [
            'code' => $code,
            'message' => $message,
        ],
    ];

    if (!empty($extra)) {
        $payload['_debug'] = $extra;
    }

    af_charactersheets_json_response($payload, $http);
}

function af_charactersheets_normalize_api_payload(array $data): array
{
    global $mybb;

    $ok = null;
    if (array_key_exists('ok', $data)) {
        $ok = (bool)$data['ok'];
    } elseif (array_key_exists('success', $data)) {
        $ok = (bool)$data['success'];
    }

    if ($ok === null) {
        $ok = !array_key_exists('error', $data);
    }

    $data['ok'] = $ok;
    $data['success'] = $ok;

    if ($ok === false) {
        $rawError = $data['error'] ?? 'Unknown error';
        if (is_array($rawError)) {
            $code = (string)($rawError['code'] ?? 'request_failed');
            $message = (string)($rawError['message'] ?? 'Request failed');
            $debug = isset($rawError['debug']) && is_array($rawError['debug']) ? $rawError['debug'] : [];
        } else {
            $code = 'request_failed';
            $message = trim((string)$rawError);
            $debug = [];
        }

        if ($message === '') {
            $message = 'Request failed';
        }

        $data['error'] = [
            'code' => $code,
            'message' => $message,
        ];

        if (!isset($data['message'])) {
            $data['message'] = $message;
        }

        if (!empty($debug)) {
            $data['_debug'] = array_merge((array)($data['_debug'] ?? []), $debug);
        }
    }

    if (af_charactersheets_is_api_debug_user()) {
        $debugMeta = [
            'action' => (string)$mybb->get_input('action'),
            'do' => (string)$mybb->get_input('do'),
            'request_method' => (string)($_SERVER['REQUEST_METHOD'] ?? ''),
        ];
        $data['_debug'] = array_merge($debugMeta, (array)($data['_debug'] ?? []));
    } else {
        unset($data['_debug']);
    }

    return $data;
}

function af_charactersheets_is_api_debug_user(): bool
{
    global $mybb;

    return !empty($mybb->usergroup['cancp']) || !empty($mybb->usergroup['issupermod']);
}

function af_charactersheets_find_skill_view_row(array $view, string $skill_key): ?array
{
    if ($skill_key === '') {
        return null;
    }
    foreach ((array)($view['skills'] ?? []) as $skill) {
        if (!is_array($skill)) {
            continue;
        }
        if ((string)($skill['skill_key'] ?? '') === $skill_key) {
            return $skill;
        }
    }
    return null;
}
