<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once __DIR__.'/header-panel.php';
require_once __DIR__.'/header-diagnostics.php';
require_once __DIR__.'/header-logo.php';

function af_fastnews_header_store(): AF_Config_Store
{
    global $db;
    return new AF_Config_Store($db, 'af_fastnews_config', 1, static function (array $record): array {
        if (isset($record['legacy'])) {
            if (!is_array($record['legacy']) || !in_array($record['selected'] ?? null,
                ['', 'af_fastnews_header_config', 'af_atf_header_config'], true)) {
                throw new InvalidArgumentException('Invalid FastNews migration marker.');
            }
            foreach ($record['legacy'] as $name => $backup) {
                if (!in_array($name, ['af_fastnews_header_config', 'af_atf_header_config'], true)
                    || !is_array($backup) || !is_string($backup['archive_id'] ?? null) || !is_string($backup['sha256'] ?? null)
                    || !preg_match('/\A[a-f0-9]{64}\z/D', $backup['archive_id'])
                    || !preg_match('/\A[a-f0-9]{64}\z/D', $backup['sha256'])) {
                    throw new InvalidArgumentException('Invalid FastNews legacy archive reference.');
                }
            }
            return ['legacy'=>$record['legacy'], 'selected'=>$record['selected']];
        }

        if (!is_array($record['header'] ?? null) || !is_string($record['stamp'] ?? null)
            || !preg_match('/\A[a-f0-9]{32}\z/D', $record['stamp'])) {
            throw new InvalidArgumentException('Invalid FastNews revision.');
        }
        return ['header'=>af_fastnews_header_validate($record['header']), 'stamp'=>$record['stamp']];
    });
}

function af_fastnews_header_validate(array $input): array
{
    [$header, $errors] = af_forum_header_validate($input);
    if ($errors) throw new InvalidArgumentException(implode(' ', $errors));

    if ($header['banner_effects']) {
        // Load only the ATF parameter contract. FastNews does not need active ATF settings.
        if (!function_exists('af_atf_background_effects') || !function_exists('af_atf_preset_hex')) {
            $dir = dirname(__DIR__).'/adaptivethemeframework/';
            if (is_file($dir.'preset-library.php') && is_file($dir.'background-library.php')) {
                require_once $dir.'preset-library.php';
                require_once $dir.'background-library.php';
            }
        }
        $effects = function_exists('af_atf_background_effects') && function_exists('af_atf_preset_hex')
            ? af_atf_background_effects($header['banner_effects'], true) : null;
        if ($effects === null) throw new InvalidArgumentException('Не удалось проверить эффекты баннера.');
        $header['banner_effects'] = $effects;
    }

    $panel = af_fastnews_panel_config($input['panel'] ?? null);
    if (isset($input['panel'])) {
        if ($panel === null) throw new InvalidArgumentException('Неизвестная версия композиции.');
        foreach (['blocks', 'news'] as $kind) {
            $original = $input['panel'][$kind] ?? [];
            if (array_keys($original) !== array_keys($panel[$kind])) {
                throw new InvalidArgumentException('Композиция содержит недопустимые блоки или объявления.');
            }
            foreach ($original as $id => $item) {
                $normalized = $panel[$kind][$id];
                if (!is_array($item['params'] ?? [])) throw new InvalidArgumentException('Блок '.$id.': некорректная структура параметров.');
                foreach (af_fastnews_panel_fields($normalized['type']) as $key => [$label, $type]) {
                    $value = $item['params'][$key] ?? null;
                    if ($value !== null && $value !== '' && $type !== 'flag' && $normalized['params'][$key] === '') {
                        throw new InvalidArgumentException('Блок '.$id.': проверьте поле «'.$label.'».');
                    }
                }
            }
        }
    }
    if (array_key_exists('logo', $input)) {
        $logo = af_fastnews_normalize_header_logo($input['logo']);
        if ($logo === null || $panel === null) {
            throw new InvalidArgumentException('Укажите допустимые параметры логотипа в сохранённой композиции.');
        }
        $header['logo'] = $logo;
    }

    return $header + ['panel'=>$panel];
}

function af_fastnews_decode_header_config(string $raw): array
{
    if ($raw === '') return [];
    if (!str_starts_with(ltrim($raw), '{')) {
        throw new UnexpectedValueException('Ожидался объект JSON конфигурации шапки.');
    }
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}

function af_fastnews_header_draft(): array
{
    $store = af_fastnews_header_store();
    $marker = $store->read('migration-1', []);
    if ($marker['source'] !== 'current' || !isset($marker['data']['legacy'])) {
        throw new RuntimeException('Миграция конфигурации FastNews не завершена. Выполните обновление аддона.');
    }
    $draft = $store->read('draft', [], true);
    if ($draft['source'] !== 'current' || !isset($draft['data']['header'])) {
        throw new RuntimeException('Черновик FastNews недоступен или повреждён.');
    }
    return $draft;
}

function af_fastnews_header_save_draft(array $header, array $draft): array
{
    $result = af_fastnews_header_store()->update('draft', ['header'=>$header, 'stamp'=>$draft['data']['stamp']], $draft['revision']);
    $error = match ($result['status']) {
        'saved', 'unchanged' => '',
        'conflict' => 'Черновик изменился в другой вкладке. Обновите страницу.',
        'invalid_data' => 'Черновик содержит недопустимые данные или превышает допустимый объём.',
        default => 'Сохранение черновика не подтверждено.',
    };
    return ['error'=>$error, 'status'=>$result['status'], 'discard_upload'=>in_array($result['status'],
        ['conflict','invalid_data','invalid_revision','invalid_current'], true)];
}

/** The news feed preference is independent of the AF addon lifecycle switch. */
function af_fastnews_news_enabled(): bool
{
    global $mybb;
    return ($mybb->settings['af_fastnews_news_enabled'] ?? $mybb->settings['af_fastnews_enabled'] ?? '0') === '1';
}

function af_fastnews_ensure_news_setting(): void
{
    global $mybb, $lang;
    af_ensure_setting('af_fastnews', 'af_fastnews_news_enabled',
        $lang->af_fastnews_enabled ?? 'Показывать ленту новостей',
        $lang->af_fastnews_enabled_desc ?? 'Управляет новостями и объявлениями FastNews.',
        'yesno', ($mybb->settings['af_fastnews_enabled'] ?? '1') === '1' ? '1' : '0', 3, true);
}

/** The public provider consumes only confirmed published snapshots after cutover. */
function af_fastnews_header_content(?string &$revision = null): array
{
    global $mybb;
    $store = af_fastnews_header_store();
    $revision = null;
    $marker = $store->read('migration-1', []);
    if ($marker['source'] === 'current' && isset($marker['data']['legacy'])) {
        $published = $store->read('published', []);
        $revision = $published['revision'];
        if ($published['source'] === 'previous' || !isset($published['data']['header'])) {
            af_fastnews_header_diagnostic('read_published_snapshot', new RuntimeException('Publication source: '.$published['source']),
                ['reason'=>$published['reason'], 'revision'=>$revision, 'fallback'=>$published['source']]);
        }
        return $published['data']['header'] ?? (af_forum_header_defaults() + ['panel'=>null]);
    }
    $legacy = $mybb->settings['af_fastnews_header_config'] ?? $mybb->settings['af_atf_header_config'] ?? null;
    if (in_array($marker['reason'], ['not_found', 'database_unavailable'], true) && is_string($legacy)) {
        if ($marker['reason'] === 'database_unavailable') {
            af_fastnews_header_diagnostic('read_publication_marker', new RuntimeException('Publication store unavailable before legacy cutover.'),
                ['source'=>$marker['source'], 'reason'=>$marker['reason'], 'fallback'=>'legacy_setting']);
        }
        return af_fastnews_header_validate(af_fastnews_decode_header_config($legacy));
    }
    if ($marker['reason'] !== 'not_found') {
        af_fastnews_header_diagnostic('read_publication_marker', new RuntimeException('FastNews publication marker is unavailable.'),
            ['source'=>$marker['source'], 'reason'=>$marker['reason'], 'fallback'=>'default']);
    }
    return af_forum_header_defaults() + ['panel'=>null];
}
