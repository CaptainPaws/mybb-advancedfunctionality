# ATF unified surfaces — Phase 0 audit

Task: единое оформление ATF на всех страницах форума + автоматический мобильный
адаптив. Дата среза: 2026-12-08, ветка `afe/atf-unified-surfaces` (от `f3d9bc90`,
tag v0.1.0). Эталонные контракты: [ATF_PAGE_SHELL_CONTRACT.md](../contracts/ATF_PAGE_SHELL_CONTRACT.md),
[ATF_ORNATE_FRAME.md](../design/atf/ATF_ORNATE_FRAME.md).

## 0. Метод и границы

Аудит выполнен по исходникам репозитория. Установленная БД/ACP production-форума
из этой среды недоступны (как и в задаче 0.29.7), поэтому пункты «установленная
версия», «lease-строки» и «фактические theme-стили» закрыты SQL-запросами для
владельца (раздел 2). Стоковые контракты MyBB 1.8.40 (шаблоны, search.php,
misc.php, functions.php, inline_moderation.js, general.js) сверены с официальным
тегом `mybb_1840`; ядро не изменялось.

## 1. Версии и компоненты

- Репозиторий: `AF_ADAPTIVETHEMEFRAMEWORK_VERSION = 0.32.13`, manifest `version = 0.32.13` — согласованы.
- Поверхности в manifest `theme_stylesheets`: design_system (global), navigation (global),
  tooltips (global), ornaments/section_separator/presentation_ui (global), knowledgebase,
  gallery (`gallery.php`), forum (`index.php`, `forumdisplay.php`), showthread, postbit,
  signature, compose, profile, memberlist, usercp (`usercp.php`, `usercp2.php`), private,
  modcp (`modcp.php`), moderation, modals (conditional).
- Поверхностей `search`, `help`, `rules`, `error` в manifest нет — это пробел Фазы 1.
- `surface_navigation` (global) содержит хлебные крошки, пагинацию, tabs и popup
  перехода по страницам, но НЕ содержит правил `.atf-ucp-navigation` — они только
  в `usercp.css` (attach usercp.php/usercp2.php). Поэтому навигация modcp.php
  (классы рендерятся, см. ниже) не стилизована — пробел Фазы 7.

## 2. Проверки установленного форума (выполняет владелец)

DB/ACP из среды разработки недоступны. Запросы (префикс таблиц подставить свой):

```sql
-- Установленная версия ATF и состояние lease-таблицы:
SELECT atf_version, ownership_state, COUNT(*) AS cnt
FROM mybb_af_adaptivethemeframework_template_ownership
GROUP BY atf_version, ownership_state;

-- Все проблемные lease-строки (объясняют «старые» страницы):
SELECT template_sid, template_name, ownership_state, atf_version, updated_at
FROM mybb_af_adaptivethemeframework_template_ownership
WHERE ownership_state <> 'owned'
ORDER BY template_sid, template_name;

-- Какие theme-стили ATF реально присутствуют и прикреплены (tid активной темы):
SELECT tid, title, attachedto, version, dateline
FROM mybb_themestylesheets
WHERE name LIKE 'af_%' OR title LIKE '%adaptivethemeframework%' OR title LIKE 'surface_%';

-- Кастомизированные шаблоны error/rules/gallery в наборах темы:
SELECT sid, title, version, dateline FROM mybb_templates
WHERE title IN ('error','error_nopermission','error_nopermission_loggedin','error_inline','redirect',
 'rules_index','rules_category','rules_paragraph',
 'advancedgallery_page','advancedgallery_index','advancedgallery_album_view','advancedgallery_album_tile','advancedgallery_tile')
ORDER BY title, sid;

-- Источник «Упс! Нет доступа» (кастомный шаблон или языковая строка):
SELECT sid, title FROM mybb_templates WHERE template LIKE '%Упс%';
```

## 3. Покрытие `body.atf-active`

`af_adaptivethemeframework_init()` безусловно регистрирует
`pre_output_page → af_adaptivethemeframework_mark_page` (приоритет 100).
`mark_page()` вызывает `inject_page_settings()` и добавляет `atf-active` к `<body>`
любой полной страницы (fallback для не-owned шаблонов), включая search.php,
misc.php и страницы ошибок; AJAX-фрагменты без `<body>` не затрагиваются.
Покрытие подтверждено по коду; пробелов по маршрутам нет.

## 4. «Упс! Нет доступа»

В репозитории дизайн не найден (единственные упоминания — диагностика 0.29.7).
Стоковый `error_nopermission` MyBB 1.8.40 содержит только список причин и ссылки
login/register; формы входа в нём нет. Следовательно источник — кастомный
шаблон `error`/`error_nopermission` или языковые строки установленной темы
(запрос в разделе 2). Решение Фазы 4: дружелюбная карточка в стиле `atf-card`
(иконка, сообщение, кнопка «На главную»); гостевая форма входа
(username/password/rememberme, `member.php`, `action=do_login`, `url={$redirect_url}`)
использует переменные, которые уже вычисляет `error_no_permission()`.
Если установленный шаблон кастомизирован, lease даст `manual_override` —
владельцу мержить вручную, не форсировать.

## 5. Таблица маршрутов

Легенда: shell — канонический `<main class="pun atf-page-shell atf-page atf-<surface>">`;
«сток» — шаблон MyBB без ATF-владения. CSS — поверхность manifest, реально
прикрепленная к маршруту (по manifest; фактическое наличие в теме — раздел 2).

| Маршрут | Владелец шаблона | Shell | CSS | Пробел / фаза |
|---|---|---|---|---|
| index.php | ATF `index` | canonical `atf-index` | surface_forum | — |
| forumdisplay.php | ATF `forumdisplay` + threadlist/thread | canonical `atf-forumdisplay` | surface_forum | — |
| showthread.php | ATF `showthread` | canonical `atf-thread` | surface_showthread | — |
| newthread/newreply/editpost | ATF compose-seeds | canonical `atf-compose` | surface_compose | — |
| member.php?action=profile | ATF `member_profile` | canonical `atf-profile` | surface_profile | — |
| memberlist.php / userlist.php | ATF memberlist-seeds | canonical `atf-userlist` | surface_memberlist | — |
| usercp.php (все action) | ATF usercp-seeds | canonical `atf-ucp` | surface_usercp | — |
| private.php (все action) | ATF private-seeds | canonical `atf-pm` | surface_private | — |
| modcp.php (все action) | ATF modcp-seeds | canonical `atf-modcp` | surface_modcp | nav-пилюли без CSS (фаза 7); старый установленный modcp.html → ресинк/мерж |
| moderation.php | ATF moderation-seeds | canonical `atf-moderation` | surface_moderation | — |
| polls.php | сток (seed отсутствует) | нет | surface_compose attach есть | вторичный бэклог; расхождение с контрактом (раздел 6) |
| reputation.php | ATF reputation-seeds | canonical `atf-reputation` | postbit/signature | — |
| search.php (form/results/getnew/getdaily) | сток | нет | нет | фаза 2 |
| misc.php?action=help / helpdoc / do_helpsearch | сток | нет | нет | фаза 3 |
| misc.php?action=advancedrules | advancedrules master sid=-2 | `pun atf-page-shell rules` (без `atf-page`/`atf-rules`) | нет | фаза 5; `wrap_page_content` пропускает (shell уже есть) |
| misc.php smilies/whoposted/syndication | сток | нет | postbit (misc.php) | вторичный бэклог |
| gallery.php (index/album/view/upload) | advancedgallery master sid=-1 | `pun atf-page-shell af-advancedgallery` (без `atf-page`) | surface_gallery | фаза 6: per-set копии могут быть старыми; install перезаписывает master безусловно |
| error() / redirect() из любого скрипта | сток | нет | нет | фаза 4 |
| printthread.php / sendthread.php | сток | нет | нет | вторичный бэклог |
| report.php | сток | нет | нет | вторичный бэклог |
| announcements.php (публичная) | сток | нет | postbit | вторичный бэклог |
| contact.php | сток | нет | нет | вторичный бэклог |
| member.php activate/emailuser | сток member-шаблоны | нет | profile/postbit | вторичный бэклог |
| portal/calendar/stats/online | сток | нет | нет | вторичный бэклог (если используются) |
| usercp2.php | attach объявлен; файла маршрута в репо нет | — | surface_usercp | проверить на установленном форуме |

## 6. Расхождения и ключевые контракты

- Контракт ATF_PAGE_SHELL_CONTRACT перечисляет `polls` среди owned roots, но в
  `ownership.php` seed'ов polls нет. Реализация авторитетнее документа; polls
  остаётся стоковым до отдельной задачи (вторичный бэклог).
- Стоковый `headerinclude` MyBB 1.8.40 НЕ содержит `<meta name="viewport">`.
  Фаза 8 добавляет meta серверной инъекцией при отсутствии (только при активном
  ATF), без правки ядра и без JS-детекта viewport.
- `make_searchable_forums()` использует шаблоны `search_forumlist` /
  `search_forumlist_forum` (мультиселект `<select name="forums[]" size="20" multiple>`).
  Они остаются core-owned; стилизация — CSS поверхности search (max-height на mobile).
- Inline-модерация (`inline_moderation.js`) опирается на: id `inlinemod_<id>`,
  `name="allbox"`, `#selectAllrow`/`#allSelectedrow` (класс `hiddenrow`),
  `#inline_go`, класс `.inline_row` для подсветки `trow_selected`, JS-переменные
  `go_text/all_text/inlineType/inlineId`. Карточки результатов поиска сохраняют
  класс `inline_row` и все перечисленные узлы; selectall-строки остаются в
  служебной таблице (паттерн `forumdisplay_threadlist`).
- Collapse (`general.js` `expandables`) опирается на `.expcolimage .expander`
  с id `X_img`, контент `X_e` и подмену `collapse.`/`collapse_collapsed.` в src.
  Секции помощи сохраняют `<img>`-expander (паттерн `forumbit_depth1_cat`).
- `error_no_permission()` оборачивает `error_nopermission[_loggedin]` в шаблон
  `error`; гостевая ветка вычисляет `$redirect_url` и `$lang_username`.
- Gallery: `af_ag_templates_install_or_update()` пишет master sid=-1 безусловно;
  per-set копии (sid>0) не обновляются — причина старого альбома на форуме.
  Фаза 6 добавляет checksum-guarded ресинк per-set копий.
- Lifecycle ATF: acquisition требует существующий master sid=-2 для каждого seed;
  все новые имена (search*, misc_help*, error*, redirect) — стоковые шаблоны
  MyBB, master присутствует. Конфликт checksum → `manual_override`, fail-closed.

## 7. План закрытия пробелов

Фазы 1–9 задачи: инфраструктура поверхностей → search → help → errors → rules →
gallery → modcp nav → сквозной mobile → lifecycle/деплой. Отчёт обновляется
по мере реализации; итоговая приёмка — на установленном форуме владельцем.