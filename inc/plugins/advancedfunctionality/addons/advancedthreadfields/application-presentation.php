<?php
declare(strict_types=1);

if (!defined('IN_MYBB')) { die('No direct access'); }

function af_atf_application_header(string $title, string $element = ''): string
{
    if ($title === '' && $element === '') return '';
    return '<header class="af-atf-wiki__header"><div class="af-atf-wiki__heading">'
        .$element.($title !== '' ? '<h1 class="af-atf-wiki__title">'.$title.'</h1>' : '').'</div></header>';
}

function af_atf_application_section(string $class, int $id, string $label, string $content): string
{
    return '<section class="af-atf-wiki__section'.$class.'" data-fieldid="'.$id.'">'
        .'<div class="af-atf-wiki__section-heading"><h2 class="af-atf-wiki__section-title">'.$label.'</h2></div>'
        .'<div class="af-atf-wiki__section-body">'.$content.'</div></section>';
}

function af_atf_shipped_templates(): array
{
    $path = __DIR__.'/templates/advancedthreadfields.html';
    if (!is_file($path)) return [];
    $source = file_get_contents($path);
    if ($source === false) return [];
    $chunks = preg_split('~<!--\s*TEMPLATE:\s*([a-z0-9_-]+)\s*-->~i', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
    $templates = [];
    for ($i = 1; $i < count($chunks); $i += 2) {
        $templates[trim($chunks[$i])] = trim($chunks[$i + 1]);
    }
    return $templates;
}
