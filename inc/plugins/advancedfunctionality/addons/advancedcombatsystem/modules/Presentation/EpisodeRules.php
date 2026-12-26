<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Application/EpisodeRulesService.php';

final class AF_ACS_EpisodeRulesPage
{
    public static function text(string $key): string
    {
        global $mybb,$lang;
        $key = 'af_acs_rules_'.strtolower($key);
        if (isset($lang->{$key})) return (string)$lang->{$key};
        static $labels = null;
        if ($labels === null) {
            $language = strtolower((string)(($mybb->user['language'] ?? '') ?: ($mybb->settings['bblanguage'] ?? 'english')));
            $file = str_starts_with($language, 'russian') ? 'russian' : 'english';
            $labels = require __DIR__.'/../../languages/'.$file.'.php';
        }
        return $labels[$key] ?? $labels['af_acs_rules_acs_ruleset_unavailable'];
    }

    private static function esc(mixed $value): string
    {
        return htmlspecialchars_uni((string)$value);
    }

    public static function render(AF_ACS_EpisodeRulesService $service, array $session, array $encounter, array $participants,
        string $url, ?array $preview, string $notice,?array $actionPreview=null): void
    {
        echo '<section><h3>'.self::esc(self::text('heading')).'</h3>'.$notice;
        try {
            $status = $service->status($session['id'],$encounter['id'],$session['tid']);
        } catch (RuntimeException $error) {
            echo '<p>'.self::esc(self::text(AF_ACS_EpisodeRulesService::reason($error))).'</p></section>';
            return;
        }
        echo '<p>'.self::esc(self::text('revision')).' · '.self::esc($status['rules']['revision'] ?? self::text('historical')).'</p>';
        echo '<p>'.self::esc(self::text('configuration')).' · #'.self::esc($status['configuration']).'</p>';
        echo '<p>'.self::esc(self::text($status['reason'] ?? 'available')).'</p>';
        if ($status['reason']===null) {
            echo '<details><summary>'.self::esc(self::text('action_heading')).'</summary>';
            AF_ACS_GmPanel::form($url,'action_definition',$session,$encounter);
            echo '<label>'.self::esc(self::text('action_key')).' <input name="action_key" maxlength="64" required></label>';
            echo '<label>'.self::esc(self::text('action_template')).' <input name="action_template" maxlength="64"></label>';
            echo '<label>'.self::esc(self::text('action_record')).' <textarea name="action_record" maxlength="32768"></textarea></label>';
            echo '<button type="submit">'.self::esc(self::text('action_save')).'</button></form></details>';
            if ($actionPreview!==null) {
                echo '<section><h4>'.self::esc($actionPreview['name']).'</h4><p>'.self::esc($actionPreview['description']).'</p>';
                $scopeSession=array_replace($session,['session_version'=>$actionPreview['session_version']]);
                $scopeEncounter=array_replace($encounter,['encounter_version'=>$actionPreview['encounter_version']]);
                AF_ACS_GmPanel::form($url,'action_definition',$scopeSession,$scopeEncounter);
                AF_ACS_GmPanel::fields(['action_key'=>$actionPreview['key'],'action_template'=>$actionPreview['template'],
                    'template_fingerprint'=>$actionPreview['fingerprint'],'action_record'=>json_encode($actionPreview['overrides'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                echo '<label><input type="checkbox" name="template_confirmed" value="1" required> '.self::esc(self::text('action_template_confirm')).'</label> '
                    .'<button type="submit">'.self::esc(self::text('action_save')).'</button></form></section>';
            }
        }

        if ($status['rules'] !== null && $participants) {
            AF_ACS_GmPanel::form($url,'rules_preview',$session,$encounter);
            echo '<label>'.self::esc(self::text('participant')).' <select name="entity_id">';
            foreach ($participants as $participant) {
                echo '<option value="'.self::esc($participant['entity_id']).'">'.self::esc($participant['name']).'</option>';
            }
            echo '</select></label><button type="submit">'.self::esc(self::text('preview')).'</button></form>';
        }
        if ($preview !== null) {
            if ($preview['reason'] !== null) echo '<p role="status">'.self::esc(self::text($preview['reason'])).'</p>';
            if (isset($preview['proposed_revision'])) {
                echo '<h4>'.self::esc(self::text('changes')).'</h4>';
                echo '<p>'.self::esc(self::text('revision')).' '.self::esc($preview['rules_revision']).' → '.self::esc($preview['proposed_revision']).'</p><ul>';
                foreach ($preview['definition_changes'] as $key=>$change) {
                    echo '<li>'.self::esc($key).' · '.self::esc($change['before'] ?? '—').' → '.self::esc($change['after'] ?? '—').'</li>';
                }
                foreach ($preview['property_changes'] as $key=>$change) {
                    echo '<li>'.self::esc($key).' · '.self::esc(json_encode($change['before'])).' → '.self::esc(json_encode($change['after'])).'</li>';
                }
                echo '</ul><p>'.self::esc(self::text('drafts')).'</p>';
                if ($preview['reason'] === null && $status['reason'] === null) {
                    AF_ACS_GmPanel::form($url,'rules_confirm',$session,$encounter);
                    AF_ACS_GmPanel::fields(array_intersect_key($preview,['entity_id'=>true,'rules_revision'=>true,'preview_token'=>true]));
                    echo '<label><input type="checkbox" name="confirm" value="1" required> '.self::esc(self::text('confirm')).'</label> ';
                    echo '<label>'.self::esc(self::text('reason')).' <input name="reason" maxlength="1000" required></label> ';
                    echo '<button type="submit">'.self::esc(self::text('apply')).'</button></form>';
                }
            }
        }
        if ($status['history']) {
            echo '<h4>'.self::esc(self::text('history')).'</h4><ul>';
            foreach ($status['history'] as $entry) {
                $result = json_decode($entry['result_json'], true, 64, JSON_THROW_ON_ERROR);
                echo '<li>#'.self::esc($entry['id']).' · '.self::esc($result['previous_rules_revision']).' → '.self::esc($result['rules_revision'])
                    .' · '.self::esc(my_date('relative',(int)$entry['created_at'])).' · '.self::esc($result['reason']).'</li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
}
