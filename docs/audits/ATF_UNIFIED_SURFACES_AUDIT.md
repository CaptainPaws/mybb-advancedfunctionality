# ATF unified surfaces — аудит и реализация

Task: единое оформление ATF на всех страницах форума + автоматический мобильный
адаптив. Дата среза: 2026-12-08, ветка `afe/atf-unified-surfaces` (от `f3d9bc90`,
tag v0.1.0). Эталонные контракты: [ATF_PAGE_SHELL_CONTRACT.md](../contracts/ATF_PAGE_SHELL_CONTRACT.md),
[ATF_ORNATE_FRAME.md](../design/atf/ATF_ORNATE_FRAME.md).

## 0. Метод и границы

Аудит выполнен по исходникам репозитория. Установленная БД/ACP production-форума
из этой среды недоступны (как и в задаче 0.29.7), поэтому пункты «установленная
версия», «lease-строки» и «фактические theme-стили» закрыты SQL-запросами для
владельца (раздел 2). Стоковые контракты MyBB 1.8.40 (шаблоны, search.php,
misc.php, functions.php, member.php, inline_moderation.js, general.js) сверены с
официальным тегом `mybb_1840`; ядро не изменялось. Функциональная приёмка —
на установленном форуме владельцем (раздел 8).

## 1. Версии и компоненты

- Репозиторий до изменений: ATF `0.32.13` (константа и manifest согласованы).
- После реализации: ATF `0.33.0`, advancedrules `1.1.0`, advancedgallery `1.4.0`.
- Поверхности в manifest `theme_stylesheets`: design_system (global), navigation
  (global), tooltips/ornaments/section_separator/presentation_ui (global),
  knowledgebase, gallery, forum, showthread, postbit, signature, compose, profile,
  memberlist, usercp, private, modcp, moderation, modals (conditional).
- Добавлены: `surface_search` (search.php), `surface_help` (misc.php?action=help,
  do_helpsearch), `surface_rules` (misc.php?action=advancedrules), `surface_error`
  (global). `surface_compose` дополнительно прикреплён к search.php и misc.php,
  чтобы общие form-компоненты (atf-form-row и т.п.) работали на новых поверхностях.
- Правила пилюль-навигации `.atf-ucp-navigation` (+ алиас `.atf-modcp-navigation`,
  модификаторы --global/--local, мобильные tap-размеры 44px) перенесены из
  usercp.css в surfaces/navigation.css (global) — без дублей.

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

-- Кастомизированные шаблоны error/rules/gallery/search/help в наборах темы:
SELECT sid, title, version, dateline FROM mybb_templates
WHERE title IN ('error','error_nopermission','error_nopermission_loggedin','error_inline','redirect',
 'rules_index','rules_category','rules_paragraph',
 'advancedgallery_page','advancedgallery_index','advancedgallery_album_view','advancedgallery_album_tile','advancedgallery_tile',
 'search','search_results_threads','search_results_posts','misc_help','misc_help_section')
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
login/register; формы входа в нём нет. Источник — кастомный шаблон
`error`/`error_nopermission` или языковые строки установленной темы (запрос выше).
Реализовано: дружелюбная карточка `atf-error-card` (иконка, заголовок, сообщение,
кнопка возврата на главную с именем форума); гостевая форма входа использует
нативный контракт `member.php do_login`: `username`, `password`,
`remember=yes` (именно `remember`, не «rememberme» — так читает ядро),
`url={$redirect_url}`, `my_post_key`, `action=do_login`. Переменные
`$redirect_url` и `$lang_username` уже вычисляет `error_no_permission()`.
Если установленный шаблон кастомизирован, lease даст `manual_override` —
мержить вручную, не форсировать (раздел 8).

## 5. Таблица маршрутов (итог)

Легенда: shell — канонический `<main class="pun atf-page-shell atf-page atf-<surface>">`;
«сток» — шаблон MyBB без ATF-владения.

| Маршрут | Владелец шаблона | Shell | CSS | Статус |
|---|---|---|---|---|
| index.php | ATF `index` | canonical `atf-index` | surface_forum | без изменений |
| forumdisplay.php | ATF `forumdisplay` + threadlist/thread | canonical `atf-forumdisplay` | surface_forum | без изменений |
| showthread.php | ATF `showthread` | canonical `atf-thread` | surface_showthread | без изменений |
| newthread/newreply/editpost | ATF compose-seeds | canonical `atf-compose` | surface_compose | без изменений |
| member.php?action=profile | ATF `member_profile` | canonical `atf-profile` | surface_profile | без изменений |
| memberlist.php / userlist.php | ATF memberlist-seeds | canonical `atf-userlist` | surface_memberlist | без изменений |
| usercp.php (все action) | ATF usercp-seeds | canonical `atf-ucp` | surface_usercp + navigation | навигация теперь в global navigation.css |
| private.php (все action) | ATF private-seeds | canonical `atf-pm` | surface_private | без изменений |
| modcp.php (все action) | ATF modcp-seeds | canonical `atf-modcp` | surface_modcp + navigation | пилюли навигации стилизованы (фаза 7); старый установленный modcp.html → ресинк/мерж |
| moderation.php | ATF moderation-seeds | canonical `atf-moderation` | surface_moderation | без изменений |
| polls.php | сток (seed отсутствует) | нет | surface_compose attach есть | вторичный бэклог; расхождение с контрактом (раздел 6) |
| reputation.php | ATF reputation-seeds | canonical `atf-reputation` | postbit/signature | без изменений |
| search.php (form/results/getnew/getdaily) | ATF search-seeds (19 шаблонов) | canonical `atf-search` | surface_search + compose | реализовано (фаза 2); getnew/getdaily используют те же results |
| misc.php?action=help / helpdoc / do_helpsearch | ATF misc_help*-seeds (8 шаблонов) | canonical `atf-help` | surface_help + compose | реализовано (фаза 3); collapse сохранён |
| misc.php?action=advancedrules | advancedrules master sid=-2 | `pun atf-page-shell atf-page atf-rules rules` | surface_rules | реализовано (фаза 5); нормализация классов в памяти + a11y спойлера |
| misc.php smilies/whoposted/syndication | сток | нет | postbit (misc.php) | вторичный бэклог |
| gallery.php (index/album/view/upload) | advancedgallery master sid=-1 | `pun atf-page-shell atf-page af-advancedgallery` | surface_gallery | реализовано (фаза 6): atf-page + checksum-guarded per-set ресинк |
| error() / redirect() из любого скрипта | ATF error/redirect-seeds (5 шаблонов) | canonical `atf-error` / `atf-redirect` | surface_error (global) | реализовано (фаза 4) |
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
  остаётся стоковым до отдельной задачи.
- Стоковый `headerinclude` MyBB 1.8.40 НЕ содержит `<meta name="viewport">`.
  Реализовано: серверная инъекция meta при отсутствии в `inject_page_settings()`
  (только при активном ATF, без правки ядра, без JS-детекта viewport).
- Поле «запомнить» в нативном login — `remember` со значением `yes`
  (member.php do_login), а не «rememberme» из формулировки задачи.
- `make_searchable_forums()` использует шаблоны `search_forumlist` /
  `search_forumlist_forum` (`<select name="forums[]" size="20" multiple>`).
  Они остаются core-owned; стилизация — CSS поверхности search (max-height
  24rem, на mobile 14rem).
- Inline-модерация (`inline_moderation.js`) опирается на: id `inlinemod_<id>`,
  `name="allbox"`, `#selectAllrow`/`#allSelectedrow` (класс `hiddenrow`),
  `#inline_go`, класс `.inline_row` для подсветки `trow_selected`, JS-переменные
  `go_text/all_text/inlineType/inlineId`. Карточки результатов поиска сохраняют
  класс `inline_row` и все перечисленные узлы; selectall-строки остаются в
  служебной таблице (паттерн `forumdisplay_threadlist`), чекбоксы обёрнуты в
  span вместо td. Все переменные стоковых шаблонов сохранены (статическая сверка).
- Collapse (`general.js` `expandables`) опирается на `.expcolimage .expander`
  с id `X_img`, контент `X_e` и подмену `collapse.`/`collapse_collapsed.` в src.
  Секции помощи сохраняют `<img>`-expander (паттерн `forumbit_depth1_cat`).
- `error_no_permission()` оборачивает `error_nopermission[_loggedin]` в шаблон
  `error`; `error_inline` оставлен alert-компонентом БЕЗ shell.
- Gallery: `af_ag_templates_install_or_update()` пишет master sid=-1; добавлен
  `af_ag_resync_per_set_templates()` — per-set копии (sid>0) обновляются только
  при совпадении с известным историческим checksum (raw и trimmed варианты,
  11 шаблонов, история из 10 коммитов); кастомные копии не затираются, а
  логируются (`[advancedgallery] ...` в error_log) и возвращаются списком.
- Lifecycle ATF: acquisition требует существующий master sid=-2 для каждого seed;
  все новые имена — стоковые шаблоны MyBB, master присутствует. Конфликт
  checksum → `manual_override`, активация fail-closed.

## 7. Changelog (коммиты ветки)

1. `ATF: Phase 0 unified-surfaces audit` — этот отчёт, SQL для владельца.
2. `ATF: Phase 1 surfaces infrastructure` — search/help/rules/error CSS,
   surface_search/help/rules/error в manifest, compose attach на search/misc,
   перенос навигации в navigation.css, ATF 0.33.0.
3. `ATF: Phase 2 search surface templates` — 19 search-seeds + регистрация.
4. `ATF: Phase 3 help surface templates` — 8 misc_help*-seeds + регистрация.
5. `ATF: Phase 4 error/redirect surfaces` — 5 seeds + регистрация.
6. `ATF: Phase 5 rules surface` — canonical root, нормализация в памяти,
   a11y спойлера (role=button, tabindex, aria-expanded/controls, Enter/Space),
   advancedrules 1.1.0.
7. `ATF: Phase 6 gallery` — atf-page в advancedgallery_page, checksum-guarded
   per-set ресинк, исправлено обрезанное `min-` → `min-width: 0` в gallery.css,
   advancedgallery 1.4.0.
8. `ATF: Phase 8 cross-cutting mobile` — viewport-инъекция, tap-targets 44px,
   горизонтальный скролл хлебных крошек на mobile, компонент .atf-table-scroll,
   сворачивание atf-stat-grid и form-actions в generated settings-CSS.

Фаза 7 (навигация modcp) закрыта переносом CSS в фазе 1: рендер
`render_modcp_navigation()` уже выдаёт классы
`atf-ucp-navigation atf-ucp-navigation--{level} atf-modcp-navigation
atf-modcp-navigation--{level}`, modcp.html содержит
`{$atf_modcp_global_navigation}/{$atf_modcp_local_navigation}`; дублей CSS нет.

## 8. Деплой и ручной мерж (инструкция владельцу)

Порядок на установленном форуме (после доставки файлов ветки):

1. Резервная копия БД (обязательно: lifecycle пишет в templates и lease-таблицу).
2. ACP → Расширенный функционал: обновить/активировать ATF (0.33.0). Activation
   захватит новые seeds во все наборы шаблонов и синхронизирует theme-стили
   (новые поверхности search/help/rules/error). При конфликте checksum активация
   остановится (fail-closed) с указанием шаблона и sid — это ожидаемо для
   кастомизированных шаблонов.
3. Разобрать `manual_override` (запрос в разделе 2): для каждого конфликтного
   шаблона сравнить установленную версию с новым seed и смержить вручную
   (сохранить кастомные правки, добавить классы/разметку ATF). НЕ форсировать
   перезапись. Типичные кандидаты: error/error_nopermission («Упс!»-дизайн),
   modcp.html (старая версия без nav-переменных), search-шаблоны с кастомизацией.
4. ACP → Расширенный функционал → Theme stylesheets: «Синхронизировать всё»
   (или «Синхронизировать аддон» для ATF). Кастомизированные theme-стили
   мержить вручную через редактор AF — синхронизация их не затирает.
5. Обновить advancedrules (1.1.0) и advancedgallery (1.4.0) через ACP. Gallery
   ресинк обновит per-set копии, совпадающие с известными старыми seed;
   кастомные копии останутся и будут залогированы (`[advancedgallery]`).
6. ACP → Реконструировать настройки (rebuild_settings); сбросить кэши темы.
7. Проверить страницы по списку раздела 9. Если lease-строки остались в
   `restore_conflict`/`migration_review` — разобрать по отчёту активации.

Откат: деактивация ATF восстанавливает `previous_content` всех owned-шаблонов
(release_templates); страницы чисто возвращаются к прежнему виду.

## 9. Приёмка (на установленном форуме)

- Все URL из таблицы показывают рамку и консистентные карточки; стоковых
  tborder-таблиц на мигрированных страницах нет.
- Формы работают: поиск (все фильтры, сортировка, пагинация, inline-модерация
  тем/сообщений, getnew/getdaily), collapse помощи, поиск по помощи, спойлеры
  правил (мышь + Enter/Space), вход на nopermission, redirect.
- Mobile (360/390/480/768/1024/1200): нет горизонтального переполнения страницы;
  сетки в 1 колонку; кнопки на всю ширину на narrow; tap-target ≥44px; крошки и
  пилюли скроллируются горизонтально; селект форумов ограничен по высоте.
- ATF выключен → страницы чисто откатываются.
- Ядро не правлено; один shell на страницу; нет конкурирующей геометрии.

## 10. Вторичный бэклог (статус)

Не мигрировано (требует решения владельца о фактическом использовании на форуме):
misc smilies/whoposted/syndication, member activate/emailuser/contact, report.php,
sendthread/printthread, публичные announcements, portal/calendar/stats/online,
polls.php, usercp2.php, оставшиеся forumdisplay_thread_multipage-фрагменты.
Все они получают `body.atf-active` и settings-CSS автоматически; shell и
поверхностный CSS подключаются по той же схеме (seeds + manifest) отдельной
задачей после подтверждения использования.

## 11. Ограничения

- Функциональная проверка на живом форуме не выполнялась (среда без БД/ACP);
  выполнены только статические проверки: php -l, сверка переменных со стоком,
  «один shell на документ», harness генератора settings-CSS/viewport,
  sanity-проверки нормализации rules и checksum-каталога gallery.
- Production-ready не заявляется до приёмки владельцем (раздел 9).