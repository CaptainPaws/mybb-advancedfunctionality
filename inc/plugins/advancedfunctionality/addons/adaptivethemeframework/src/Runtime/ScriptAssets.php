<?php
declare(strict_types=1);

namespace ATF\Runtime;

use ATF\Infrastructure\Storage;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Panel.php';
require_once __DIR__.'/Safety.php';

final class ScriptAssets
{
    public const ACTION = 'atf_studio_script';
    public const PAGES = ['index','forumdisplay','showthread','member'];

    /** Resolve the visitor's active, available publication again for every asset request. */
    public static function respond(object $db, object $request): never
    {
        $GLOBALS['af_disable_pre_output'] = true;
        header('Cache-Control: private, no-store');
        if (!in_array($request->request_method, ['get','head'], true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            exit;
        }
        try {
            $build = $request->get_input('build');
            $version = $request->get_input('moduleVersion');
            $digest = $request->get_input('digest');
            $document = Panel::document();
            if (!$document || ($document['scriptBuild'] ?? null) !== $build) throw new DomainException('atf.trust_build');
            $entry = $document['scriptModules'][$version] ?? null;
            if (!$entry || $entry['digest'] !== $digest
                || !Safety::scriptApproved($db,$document['scriptSnapshot'],$digest,$build,$version)) {
                throw new DomainException('atf.trust_resource');
            }
            $bytes = Storage::configured()->readPrivate($digest, 32768);
            if (strlen($bytes) !== $entry['bytes']) throw new DomainException('atf.invalid_artifact_size');
        } catch (\Throwable) {
            http_response_code(404);
            exit;
        }
        header_remove('Set-Cookie');
        header('Content-Type: text/javascript; charset=UTF-8');
        header('Content-Length: '.strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        if ($request->request_method === 'get') echo $bytes;
        exit;
    }

    public static function tags(object $db, string $page): string
    {
        global $mybb;
        if ($page === 'member' && $mybb->get_input('action') !== 'profile') return '';
        if (!in_array($page, self::PAGES, true) || !Safety::publicScriptsEnabled() || Safety::mode() !== 'normal') return '';
        $document = Panel::document();
        $tags = '';
        foreach ($document['scriptModules'] ?? [] as $version=>$entry) {
            if (isset($entry['page']) && $entry['page'] !== 'all' && $entry['page'] !== $page) continue;
            if (!Safety::scriptApproved($db,$document['scriptSnapshot'],$entry['digest'],$document['scriptBuild'],$version)) continue;
            $url = af_atf_style_url('misc.php?'.http_build_query(['action'=>self::ACTION,'build'=>$document['scriptBuild'],
                'moduleVersion'=>$version,'digest'=>$entry['digest']]));
            $tags .= '<script defer data-atf-trusted-script src="'.htmlspecialchars_uni($url)
                .'" integrity="sha256-'.base64_encode(hex2bin($entry['digest'])).'"></script>';
        }
        if ($tags === '') return '';
        $api = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/script-effects.js');
        return '<script defer src="'.htmlspecialchars_uni($api).'"></script>'.$tags;
    }
}
