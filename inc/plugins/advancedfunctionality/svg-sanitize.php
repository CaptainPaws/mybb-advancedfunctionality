<?php
declare(strict_types=1);

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Offline SVG sanitation. Callers must apply their own output policy. */
function af_sanitize_svg(string $bytes): string
{
    if (!class_exists(DOMDocument::class) || strlen($bytes) > 524288
        || !preg_match('//u', $bytes) || str_contains($bytes, "\0")
        || str_contains($bytes, '<!') || str_contains($bytes, '<?')) {
        throw new DomainException('af.svg_envelope');
    }

    $prefix = 'enshrined\\svgSanitize\\';
    $load = static function (string $class) use ($prefix): void {
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__.'/vendor/svg-sanitize/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) require_once $file;
        }
    };
    spl_autoload_register($load, true, true);
    try {
        $sanitizer = new enshrined\svgSanitize\Sanitizer();
        $sanitizer->removeRemoteReferences(true);
        $clean = $sanitizer->sanitize($bytes);
    } finally {
        spl_autoload_unregister($load);
    }
    if (!is_string($clean) || $clean === '') {
        throw new DomainException('af.svg_sanitize');
    }

    // The library may emit an XML declaration. Return only the element.
    $document = new DOMDocument();
    if (!@$document->loadXML($clean, LIBXML_NONET) || $document->doctype || !$document->documentElement) {
        throw new DomainException('af.svg_output');
    }
    $output = $document->saveXML($document->documentElement);
    if (!is_string($output) || strlen($output) > 524288) {
        throw new DomainException('af.svg_output');
    }
    return $output;
}
