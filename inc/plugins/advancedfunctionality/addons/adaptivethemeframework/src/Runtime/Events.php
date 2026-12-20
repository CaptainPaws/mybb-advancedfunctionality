<?php
declare(strict_types=1);

namespace ATF\Runtime;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Server-side notifications. Only publish facts from completed operations. */
final class Events
{
    private const FIELDS = [
        'family.created' => ['familyId'=>'id','revision'=>'id'],
        'draft.saved' => ['familyId'=>'id','revision'=>'id','editVersion'=>'id'],
        'resource.validated' => ['revisionId'=>'id'],
        'build.completed' => ['operationId'=>'id','snapshotId'=>'id','kind'=>'key'],
        'family.published' => ['familyId'=>'id','generation'=>'id','operationId'=>'id'],
        'family.rolled_back' => ['familyId'=>'id','generation'=>'id','operationId'=>'id'],
        'preferences.changed' => ['uid'=>'id','preference'=>'key'],
        'component.registered' => ['component'=>'key','owner'=>'key','contractVersion'=>'id'],
        'safe_mode.changed' => ['previous'=>'mode','mode'=>'mode'],
    ];

    public static function notify(string $name, array $facts): void
    {
        global $plugins;
        if (!is_object($plugins) || !is_callable([$plugins,'run_hooks'])) return;
        try {
            $schema = self::FIELDS[$name] ?? [];
            if (!$schema || array_diff_key($schema, $facts) || array_diff_key($facts, $schema)) {
                throw new \DomainException('atf.event_schema');
            }
            foreach ($schema as $key=>$type) {
                $value = $facts[$key];
                $valid = match ($type) {
                    'id' => is_int($value) && $value > 0,
                    'key' => is_string($value) && preg_match('/^[a-z][a-z0-9_.-]{0,95}$/D', $value),
                    'mode' => in_array($value, ['normal','extensions_off','previous','base'], true),
                };
                if (!$valid) throw new \DomainException('atf.event_field');
            }
            $payload = ['version'=>1, 'name'=>$name, 'facts'=>$facts];
            $plugins->run_hooks('af_atf_'.str_replace('.', '_', $name), $payload);
        } catch (\Throwable $error) {
            // Listeners are outside the mutation contract and never decide its result.
            error_log('[ATF] atf.event_listener '.str_replace('.', '_', $name));
        }
    }
}
