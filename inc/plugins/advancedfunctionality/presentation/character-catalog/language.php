<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_character_catalog_language(string $language): array
{
    $column = $language === 'russian' ? 0 : 1;
    $labels = [
        'af_character_catalog_active' => ['Активный поиск', 'Active search'],
        'af_character_catalog_all' => ['Все', 'All'],
        'af_character_catalog_application' => ['С анкетой', 'Application submitted'],
        'af_character_catalog_apply' => ['Применить', 'Apply'],
        'af_character_catalog_archive' => ['Архив', 'Archive'],
        'af_character_catalog_author' => ['Автор', 'Author'],
        'af_character_catalog_canon' => ['Каноны', 'Canons'],
        'af_character_catalog_characters' => ['Персонажи', 'Characters'],
        'af_character_catalog_create_request' => ['Создать заявку', 'Create request'],
        'af_character_catalog_element' => ['Стихия', 'Element'],
        'af_character_catalog_filters' => ['Фильтры', 'Filters'],
        'af_character_catalog_found' => ['Найдено', 'Results'],
        'af_character_catalog_gender' => ['Пол', 'Gender'],
        'af_character_catalog_more' => ['Подробнее', 'Details'],
        'af_character_catalog_newest' => ['Новые сначала', 'Newest first'],
        'af_character_catalog_no' => ['Нет', 'No'],
        'af_character_catalog_no_characters' => ['Персонажи пока не добавлены.', 'No characters have been added yet.'],
        'af_character_catalog_no_matches' => ['По выбранным фильтрам ничего не найдено.', 'No matches for the selected filters.'],
        'af_character_catalog_no_requests' => ['В этом разделе пока нет заявок.', 'There are no requests in this section yet.'],
        'af_character_catalog_oldest' => ['Старые сначала', 'Oldest first'],
        'af_character_catalog_open' => ['Свободные', 'Available'],
        'af_character_catalog_origin' => ['Происхождение', 'Origin'],
        'af_character_catalog_original' => ['Авторские', 'Original characters'],
        'af_character_catalog_pages' => ['Страницы', 'Pages'],
        'af_character_catalog_player' => ['Игрок', 'Player'],
        'af_character_catalog_reserved' => ['Придержанные', 'Reserved'],
        'af_character_catalog_reset' => ['Сбросить', 'Reset'],
        'af_character_catalog_search' => ['Поиск персонажей', 'Search characters'],
        'af_character_catalog_sections' => ['Разделы каталога', 'Catalog sections'],
        'af_character_catalog_sort' => ['Сортировка', 'Sort'],
        'af_character_catalog_status' => ['Статус', 'Status'],
        'af_character_catalog_status_application' => ['Анкета подана', 'Application submitted'],
        'af_character_catalog_status_archived' => ['Закрыто', 'Closed'],
        'af_character_catalog_status_open' => ['Свободно', 'Available'],
        'af_character_catalog_status_reserved' => ['Придержано', 'Reserved'],
        'af_character_catalog_unavailable' => ['Каталог персонажей недоступен.', 'The character catalog is unavailable.'],
        'af_character_catalog_unnamed' => ['Персонаж без имени', 'Unnamed character'],
        'af_character_catalog_variant' => ['Подтип происхождения', 'Origin variant'],
        'af_character_catalog_views' => ['Просмотры', 'Views'],
        'af_character_catalog_wanted' => ['Нужные персонажи', 'Wanted characters'],
        'af_character_catalog_yes' => ['Да', 'Yes'],
    ];
    return array_map(static fn(array $pair): string => $pair[$column], $labels);
}
