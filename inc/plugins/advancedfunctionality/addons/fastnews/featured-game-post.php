<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_fastnews_featured_settings(array $input): array
{
    $out = [
        'mode'=>'editorial', 'layout'=>'compact', 'period'=>'all', 'forums'=>[], 'include_children'=>true,
        'show_avatar'=>true, 'show_author'=>true, 'show_topic'=>true, 'show_date'=>true,
        'show_rating'=>false, 'show_link'=>true,
    ];
    $invalid = static fn() => new InvalidArgumentException(af_fastnews_lang('featured_invalid'));
    foreach (['mode'=>['editorial','rated'], 'layout'=>['compact','expanded'], 'period'=>['all','today','week','month']] as $key=>$choices) {
        if (!array_key_exists($key, $input)) continue;
        if (!in_array($input[$key], $choices, true)) throw $invalid();
        $out[$key] = $input[$key];
    }
    if (isset($input['forums'])) {
        if (!is_array($input['forums'])) throw $invalid();
        foreach ($input['forums'] as $fid) {
            if ((!is_int($fid) && !is_string($fid)) || !preg_match('/^[1-9][0-9]{0,9}$/D', trim((string)$fid))) throw $invalid();
        }
        $out['forums'] = af_activity_statistics_ids($input['forums']);
    }
    foreach (['include_children','show_avatar','show_author','show_topic','show_date','show_rating','show_link'] as $key) {
        if (array_key_exists($key, $input)) $out[$key] = af_fastnews_panel_value($input[$key], 'flag', 0);
    }
    return $out;
}

function af_fastnews_featured_ratings_enabled(): bool
{
    global $mybb;
    return !empty($mybb->settings['enablereputation']) && !empty($mybb->settings['postrep']);
}

function af_fastnews_featured_board(array $settings): array
{
    $board = array_intersect_key($settings, array_flip(['period','forums','include_children']));
    return ['post_'.substr(hash('sha256', json_encode($board, JSON_THROW_ON_ERROR)), 0, 40), $board];
}

/** The task stores only the selected PID and public vote count, never post content. */
function af_fastnews_featured_refresh(array $headers): array
{
    global $db;
    if (!af_fastnews_featured_ratings_enabled()) return [];
    $boards = [];
    foreach ($headers as $header) {
        foreach ($header['panel']['blocks'] ?? [] as $block) {
            if ($block['type'] !== 'post' || ($block['featured']['mode'] ?? '') !== 'rated') continue;
            [$id, $board] = af_fastnews_featured_board($block['featured']);
            $boards[$id] = $board;
        }
    }
    $results = [];
    foreach ($boards as $id => $board) {
        $forums = af_activity_statistics_forums($board, 'game');
        $period = af_activity_statistics_period($board, TIME_NOW);
        if ($period === null) continue;
        $winner = null;
        if ($forums) {
            [$from, $until] = $period;
            $end = min($until ?? PHP_INT_MAX, TIME_NOW + 1);
            $fids = implode(',', $forums);
            $prefix = TABLE_PREFIX;
            $query = $db->query("SELECT p.pid, COUNT(DISTINCT r.adduid) AS score
                FROM {$prefix}threads t
                JOIN {$prefix}posts p ON p.tid=t.tid AND p.fid=t.fid
                JOIN {$prefix}reputation r ON r.pid=p.pid AND r.uid=p.uid
                JOIN {$prefix}users voter ON voter.uid=r.adduid
                WHERE t.fid IN ($fids) AND t.visible=1 AND t.closed NOT LIKE 'moved|%' AND p.visible=1
                  AND p.dateline < $end AND p.uid>0 AND r.adduid>0 AND r.adduid<>p.uid AND r.reputation>0
                  AND r.dateline >= $from AND r.dateline < $end
                GROUP BY p.pid,p.dateline
                ORDER BY score DESC,p.dateline DESC,p.pid ASC LIMIT 1");
            if (!$query) throw new RuntimeException('activity_featured_post_query');
            $row = $db->fetch_array($query);
            if ($row) $winner = ['pid'=>(int)$row['pid'], 'score'=>(int)$row['score']];
        }
        $results[$id] = ['config'=>$board, 'forums'=>$forums, 'period'=>$period, 'winner'=>$winner, 'updated_at'=>TIME_NOW];
    }
    return $results;
}

function af_fastnews_featured_snapshot(array $settings, bool $guestPreview): ?array
{
    global $cache;
    if (!af_fastnews_featured_ratings_enabled()) return null;
    [$id, $board] = af_fastnews_featured_board($settings);
    $snapshot = ($cache->read(AF_ACTIVITY_STATISTICS_CACHE) ?: [])[$id] ?? null;
    if (!$snapshot || ($snapshot['config'] ?? null) !== $board
        || $snapshot['period'] !== af_activity_statistics_period($board, TIME_NOW)
        || $snapshot['forums'] !== af_activity_statistics_forums($board, 'game', !$guestPreview)) return null;
    return $snapshot;
}

function af_fastnews_featured_pid(string $source): int
{
    global $mybb;
    $parts = parse_url($source);
    if ($parts === false) return 0;
    $path = $parts['path'] ?? '';
    if (isset($parts['host']) || str_starts_with($path, '/')) {
        $base = parse_url((string)$mybb->settings['bburl']) ?: [];
        if (isset($parts['host']) && strcasecmp($parts['host'], $base['host'] ?? '') !== 0) return 0;
        if (($parts['port'] ?? null) !== ($base['port'] ?? null) && isset($parts['host'])) return 0;
        if (dirname($path) !== (rtrim($base['path'] ?? '', '/') ?: '/')) return 0;
    } elseif (str_contains(str_starts_with($path, './') ? substr($path, 2) : $path, '/')) {
        return 0;
    }
    [$kind, $id] = af_fastnews_panel_target($source) + ['', 0];
    return $kind === 'post' && $id > 0 && $id <= 4294967295 ? $id : 0;
}

function af_fastnews_featured_excerpt(string $message, int $length): string
{
    $message = (string)preg_replace('~\[(quote|spoiler|hide|code|php)(?:=[^\]]*)?\].*?\[/\1\]~is', '', $message);
    // Unknown and unbalanced tags may conceal content. Never send such an excerpt.
    $message = (string)preg_replace('~\[/?(?:b|i|u|s|align|size|color|font)(?:=[^\]]*)?\]~i', '', $message);
    $text = preg_match('/\[[a-z\/]|</i', $message) ? '' : trim((string)preg_replace('/\s+/u', ' ', $message));
    $excerpt = my_substr($text, 0, $length);
    return $excerpt === $text ? $excerpt : $excerpt.'…';
}

function af_fastnews_featured_card(array $block, array $post, ?int $score, bool $inspection = false): string
{
    global $mybb;
    $e = 'af_fastnews_panel_escape';
    $t = 'af_fastnews_lang';
    $settings = $block['featured'];
    if ($inspection) {
        $settings = array_replace($settings, array_fill_keys(['show_avatar','show_author','show_topic','show_date','show_link','show_rating'], true));
    }
    $url = html_entity_decode(get_post_link((int)$post['pid'], (int)$post['tid']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $link = $e(af_fastnews_panel_absolute(explode('#', $url, 2)[0].'#pid'.(int)$post['pid']));
    $subject = $settings['show_topic'] ? $e($post['subject']) : '';
    $identity = $settings['show_author'] ? $e($post['username']) : '';
    if ($settings['show_date']) {
        $date = $e(my_date($inspection ? 'Y-m-d H:i' : $mybb->settings['dateformat'], (int)$post['dateline']));
        $identity .= ($identity === '' ? '' : ' · ').'<time datetime="'.gmdate('c', (int)$post['dateline']).'">'.$date.'</time>';
    }
    $avatarUrl = (string)($post['avatar'] ?? '');
    if (empty($mybb->settings['allowremoteavatars']) && str_contains($avatarUrl, '://')) $avatarUrl = '';
    $avatar = $settings['show_avatar'] ? af_fastnews_panel_avatar($avatarUrl) : '';
    $caption = $subject !== '' && $settings['show_link'] ? '<a href="'.$link.'">'.$subject.'</a>' : $subject;
    $meta = $identity === '' ? '' : '<small>'.$identity.'</small>';
    $head = $avatar.$caption.$meta === '' ? '' : '<div class="af-fastnews-person">'.$avatar
        .($caption.$meta === '' ? '' : '<div>'.$caption.$meta.'</div>').'</div>';
    $excerpt = af_fastnews_featured_excerpt($post['message'], $block['params']['length']);
    $rating = $settings['show_rating'] && $score !== null ? '<small>'.$e($t('featured_score', my_number_format($score))).'</small>' : '';
    $award = $block['params']['award'];
    $comment = $block['params']['comment'];
    $body = $head.$rating.($award !== '' ? '<small>'.$e($award).'</small>' : '')
        .($excerpt === '' ? ($inspection ? '<p>'.$e($t('featured_excerpt_unavailable')).'</p>' : '') : '<p>'.$e($excerpt).'</p>')
        .($comment !== '' && !$inspection ? '<p>'.af_fastnews_panel_text($comment).'</p>' : '')
        .($settings['show_link'] && ($subject === '' || $inspection) ? '<a href="'.$link.'">'.$e($t('featured_original')).'</a>' : '');
    return $body === '' ? '' : '<article class="af-fastnews-featured" data-afn-featured="'.$e($settings['layout']).'">'.$body.'</article>';
}
