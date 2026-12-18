<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_fastnews_activity_install(): void
{
    af_load_addon_lang('fastnews', true);
    foreach (['game', 'non_game'] as $index => $scope) {
        af_ensure_setting('af_fastnews', 'af_fastnews_activity_'.$scope.'_forums',
            af_fastnews_lang('activity_'.$scope.'_forums'), af_fastnews_lang('activity_'.$scope.'_forums_hint'),
            'text', '', 20 + $index, true);
    }
}
