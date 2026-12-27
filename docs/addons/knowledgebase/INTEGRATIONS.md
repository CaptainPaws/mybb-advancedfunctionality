# База знаний — интеграции

Владелец canonical Meta JSON, ARPG definitions/versions/fingerprints, B1/B2, base_ep и typed math_modifiers. CS/ACS pinned snapshots; Inventory/Shop item defs, Characters canon, AET identity, ATF/AE/ThreadFields/Workflow UI. KB не исполняет AST и не владеет боевыми ресурсами.

Обычное сохранение Origin Variant допускает новые flat. ACP записывает явную корректировку legacy percent после preview с историей исходного определения.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [advancededitor](../advancededitor/README.md), [charactersheets](../charactersheets/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_KB_FORMULA_CONTRACT.md](../../contracts/ACS_KB_FORMULA_CONTRACT.md)
- [ACS_KB_MECHANICS_CONTRACT.md](../../contracts/ACS_KB_MECHANICS_CONTRACT.md)
- [ACS_KB_NORMALIZATION_CONTRACT.md](../../contracts/ACS_KB_NORMALIZATION_CONTRACT.md)
- [ARPG_INTEGRATION_CONTRACT.md](../../contracts/ARPG_INTEGRATION_CONTRACT.md)
- [ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md](../../contracts/ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md)
- [CHARACTER_ABILITY_EFFECTS_CONTRACT.md](../../contracts/CHARACTER_ABILITY_EFFECTS_CONTRACT.md)
- [ARPG_KB_SCHEMA_DESIGN.md](../../design/knowledgebase/ARPG_KB_SCHEMA_DESIGN.md)
- [KB_ABILITIES_CATALOG_01.md](../../design/knowledgebase/KB_ABILITIES_CATALOG_01.md)
- [KB_TYPES_CATALOG_VISIBILITY.md](../../design/knowledgebase/KB_TYPES_CATALOG_VISIBILITY.md)
- [knowledgebase_frontend_integration_matrix.md](../../design/knowledgebase/knowledgebase_frontend_integration_matrix.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

ACS-FOUND-01 использует действующие ARPG определения, версии, нормализацию сопротивлений и схему типизированных math_modifiers. Новые каталоги подключаются через отдельные задачи. [Механические свойства персонажа](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md).

ACS-CMP-01 добавляет тип `arpg_competency` с обычной таксономией KB и входом через ACP → Knowledge Base → Компетенции. Штатная активация KnowledgeBase регистрирует тип. Определения и категории добавляет администратор. [Контракт компетенций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-01--каталог-и-авторизованное-чтение-компетенций).

ACS-SPEC-01 регистрирует тип arpg_specialization и использует поле specialization_limit в существующем архетипе. Список, поиск и фильтры размещены в ACP KnowledgeBase. Определения редактируются штатными формами KB. [Контракт специализаций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-01--каталог-и-проверка-специализаций).

## ACS-SPEC-02 — Каталог в анкете

Провайдер ATF запрашивает `af_kb_read_specializations($classKey)` и лимит архетипа. Ко всем ссылкам применяются существующие проверки видимости, доступности и версий KnowledgeBase и ACS. Анкета хранит ссылки в ATF. Изменения определений не перезаписывают выбор в анкетах. См. [механический контракт](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-02--анкета-черновик-и-принятие).

## ACS-CMP-02 — Стартовые компетенции

Для ACS-CMP-02 архетип может предоставить `rules.starting_competencies` с отдельным лимитом, автоматическими выдачами и доступными вариантами. Ссылки проверяются и пинуются штатным редактором KB. [Контракт и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-02--стартовые-компетенции).

## ACS-CYBERNETICS-01

В существующих `arpg_item` и `arpg_origin` валидируются типизированные `rules.implant` и `rules.anatomy`. Категории представлены расширяемыми ключами. [Схемы и значения](../../contracts/ARPG_INTEGRATION_CONTRACT.md#каталог-и-анатомия)

## Общий каталог персонажей AW-ACH-UI-01

KnowledgeBase владеет видимостью, каноном, Meta JSON и переходами к профилю и карточке персонажа. `af_kb_character_catalog_model()` готовит GET-навигацию, наборы допустимых полей и зависимые варианты происхождения. `af_kb_character_card_model()` передаёт разрешённые данные карточки. При обычном запросе рендерится весь каталог, а существующий `ajax=1` отдаёт область результатов с количеством, пустым состоянием и пагинацией. Ссылки списка и пагинации строятся относительно маршрута текущего каталога.

Общие PHP-представления находятся в `inc/plugins/advancedfunctionality/presentation/character-catalog/`. `view.php` отвечает за каркас и фильтры, `results.php` за результаты и пагинацию, `card.php` за карточку. Адаптеры передают скалярные значения, массив вкладок и фильтров и заранее безопасную разметку владельческих действий через слоты с суффиксом `Html`. Права и запросы проверяются до вызова представления. Стили структуры лежат в `inc/plugins/advancedfunctionality/assets/character-catalog.css` и добавляются общей очередью ресурсов AF при рендеринге документа.

`knowledgebase_list_character` и `knowledgebase_list_character_entry` выведены из штатного рендеринга. Update сохраняет эти записи MyBB и пользовательские правки в базе. Внешний документ продолжают формировать действующие MyBB-шаблоны. Семейный декоратор ATF оформляет этот внешний документ и компоненты каталога. [ATF](../../contracts/ATF_VISUAL_FAMILY_CONTRACT.md#каталоги-персонажей-и-wanted) · [Обновление и приёмка](../../ROADMAP.md#aw-ach-ui-01).

## AdvancedChronology

`af_kb_episode_characters()` читает пакет канонических ID и проецирует имя, TID исходной анкеты и подтверждённый UID из метаданных KB. Хронология сверяет явную связь CharacterWorkflow, автора анкеты и применимый ACL. [Интеграция](../advancedchronology/INTEGRATIONS.md)
