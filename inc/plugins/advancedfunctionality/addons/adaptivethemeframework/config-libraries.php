<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_config_store(string $kind): AF_Config_Store
{
    global $db;
    return new AF_Config_Store($db, 'af_atf_'.$kind, 1, static function (array $data) use ($kind): array {
        if ($kind === 'config') {
            if (isset($data['legacy'])) {
                if (!is_array($data['legacy'])) throw new InvalidArgumentException('Invalid migration marker.');
                foreach ($data['legacy'] as $name => $backup) {
                    if (!in_array($name, af_atf_config_legacy_keys(), true) || !is_array($backup)) {
                        throw new InvalidArgumentException('Invalid legacy backup.');
                    }
                    foreach (['sha256','archive_id'] as $key) {
                        if (!is_string($backup[$key] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/D', $backup[$key])) {
                            throw new InvalidArgumentException('Invalid legacy digest.');
                        }
                    }
                }
                return ['legacy'=>$data['legacy']];
            }
            if (!is_string($data['default'] ?? null)) throw new InvalidArgumentException('Invalid library policy.');
            if (isset($data['stock'])) {
                if (!is_array($data['stock']) || !is_bool($data['enabled'] ?? null)
                    || !is_bool($data['allow_none'] ?? null)) throw new InvalidArgumentException('Invalid background policy.');
                $stock = $data['stock'];
                if ($stock) {
                    foreach (['image','thumbnail'] as $key) {
                        if (!is_string($stock[$key] ?? null) || ($stock[$key] !== '' && !af_atf_background_path($stock[$key]))) {
                            throw new InvalidArgumentException('Invalid stock background path.');
                        }
                    }
                    if (isset($stock['original']) && !af_atf_background_original_path($stock['original'])) {
                        throw new InvalidArgumentException('Invalid stock original path.');
                    }
                    if (!is_array($stock['effects'] ?? null) || af_atf_background_effects($stock['effects'], true) === null) {
                        throw new InvalidArgumentException('Invalid stock background effects.');
                    }
                }
            }
            return array_intersect_key($data, array_flip(['default','stock','enabled','allow_none','mutation']));
        }

        if ($kind === 'backgrounds') {
            $normalized = af_atf_normalize_background_library([], ['records'=>['entry'=>$data]])['records']['entry'] ?? null;
            if ($normalized === null || !is_array($data['effects'] ?? null) || af_atf_background_effects($data['effects'], true) === null) {
                throw new InvalidArgumentException('Invalid background record.');
            }
            return $normalized;
        }

        foreach (['seed_main','seed_light','seed_dark'] as $key) {
            if (!af_atf_preset_hex($data[$key] ?? null)) throw new InvalidArgumentException('Invalid preset seed.');
        }
        if (!is_bool($data['builtin'] ?? null) || !is_string($data['name'] ?? null)
            || !is_string($data['ru'] ?? null) || !is_string($data['en'] ?? null)
            || !is_array($data['colors'] ?? null) || !is_array($data['levels'] ?? null)
            || (!$data['builtin'] && trim($data['name']) === '')) throw new InvalidArgumentException('Invalid preset record.');
        $input = $data;
        if ($input['name'] === '') $input['name'] = $data['ru'];
        if (af_atf_preset_validate($input, $data, true) === null) throw new InvalidArgumentException('Invalid preset values.');
        return array_intersect_key($data, af_atf_preset_custom_seed());
    });
}

function af_atf_config_legacy_keys(): array
{
    return ['af_atf_preset_library','af_atf_background_library','af_atf_style_collection',
        'af_atf_style_default_accent','af_atf_style_presets','af_atf_style_backgrounds',
        'af_atf_style_default_background','af_atf_style_no_background'];
}

/** Used only before cutover and by the owning migration. */
function af_atf_config_legacy_library(string $kind, array $settings): array
{
    $key = $kind === 'presets' ? 'af_atf_preset_library' : 'af_atf_background_library';
    $raw = (string)($settings[$key] ?? '');
    $stored = $raw === '' ? [] : json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if ($raw !== '' && (!is_array($stored) || !is_array($stored['records'] ?? null) || !is_string($stored['default'] ?? null))) {
        throw new UnexpectedValueException('Invalid ATF legacy library.');
    }
    $library = $kind === 'presets' ? af_atf_normalize_preset_library($settings, $stored)
        : af_atf_normalize_background_library($settings, $stored);
    if (array_diff_key($stored['records'] ?? [], $library['records'])) {
        throw new UnexpectedValueException('ATF legacy library has invalid record IDs or records.');
    }
    foreach ($stored['records'] ?? [] as $id => $record) {
        if (!is_array($record)) throw new UnexpectedValueException('Invalid ATF legacy record.');
        if ($kind === 'presets') {
            $seed = $library['records'][$id];
            if ($seed['builtin'] && ($record['name'] ?? '') === '') $record['name'] = $seed['ru'];
            if (af_atf_preset_validate($record, $seed, true) === null) {
                throw new UnexpectedValueException('Invalid ATF legacy preset values.');
            }
        } else {
            af_atf_config_validate_legacy_effects($record);
        }
    }
    if ($kind === 'backgrounds' && isset($stored['stock'])) {
        if (!is_array($stored['stock'])) throw new UnexpectedValueException('Invalid ATF stock background.');
        af_atf_config_validate_legacy_effects($stored['stock']);
    }
    return $library;
}

function af_atf_config_validate_legacy_effects(array $row): void
{
    if (!array_key_exists('effects', $row)) return;
    if (!is_array($row['effects']) || af_atf_background_effects($row['effects'], true) === null) {
        throw new UnexpectedValueException('Invalid ATF legacy background effects.');
    }
}

function af_atf_config_library(string $kind, bool $fresh = false): array
{
    global $mybb;
    $preset = $kind === 'presets';
    $normalize = $preset ? 'af_atf_normalize_preset_library' : 'af_atf_normalize_background_library';
    $library = $normalize([], []);
    $issues = [];
    $rows = [];
    $policy = ['revision'=>null, 'source'=>'default'];
    $migration = 'pending';
    try {
        $config = af_atf_config_store('config');
        $marker = $config->read('migration-1', [], $fresh);
        $migration = $marker['source'] === 'current' && isset($marker['data']['legacy']) ? 'ready' : ($marker['reason'] ?? 'invalid_marker');
        if ($migration !== 'ready') {
            // Existing sites can render legacy data until their upgrade has finished.
            if ($migration === 'not_found') {
                $library = af_atf_config_legacy_library($kind, $mybb->settings);
            }
        } else {
            $policy = $config->read($kind, array_diff_key($library, ['records'=>true]), $fresh);
            if ($policy['source'] !== 'current') $issues['policy'] = $policy['reason'];
            $store = af_atf_config_store($kind);
            $records = [];
            foreach ($store->ids() as $id) {
                $row = $store->read($id, [], $fresh);
                $rows[$id] = $row;
                if ($row['source'] !== 'current') $issues[$id] = $row['reason'];
                if ($row['source'] !== 'default') $records[$id] = $row['data'];
            }
            $library = $normalize([], ['records'=>$records] + $policy['data']);
        }
    } catch (Throwable) {
        $issues['library'] = 'unavailable_or_invalid';
    }
    return compact('library','issues','rows','policy','migration') + ['revision'=>$policy['revision'] ?? ''];
}

/** Serialize edits through the policy revision, then commit changed entity rows together. */
function af_atf_config_save(string $kind, array $state, array $library, bool $inTransaction = false): string
{
    $config = af_atf_config_store('config');
    $store = af_atf_config_store($kind);
    $save = static function () use ($config, $store, $kind, $state, $library): string {
        $policy = array_diff_key($library, ['records'=>true]);
        // Every edit advances the policy revision, even if only one entity changed.
        $policy['mutation'] = bin2hex(random_bytes(8));
        $claim = $config->update($kind, $policy, $state['revision']);
        if ($claim['status'] !== 'saved') throw new RuntimeException('Конфликт ревизии или ошибка записи настроек библиотеки.');
        foreach ($library['records'] as $id => $data) {
            $row = $state['rows'][$id] ?? null;
            if ($row && $data === ($state['library']['records'][$id] ?? null)) continue;
            $result = $row ? $store->update($id, $data, $row['revision']) : $store->create($id, $data);
            if (!in_array($result['status'], ['saved','unchanged'], true)) throw new RuntimeException('Запись объекта не подтверждена.');
        }
        foreach (array_diff_key($state['rows'], $library['records']) as $id => $row) {
            if ($store->delete($id, $row['revision'])['status'] !== 'saved') throw new RuntimeException('Удаление объекта не подтверждено.');
        }
        return $claim['revision'];
    };
    return $inTransaction ? $save() : $config->transaction($save);
}
