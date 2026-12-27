# CharacterSheets — интеграции

Владелец листа/ARPG calculator/read-only combat snapshot. KB canon and definitions, Inventory writer, ThreadFields/Workflow sources, Balance/ATF/APUI/AET/Appearance. EP max: (base origin+archetype+flat) × (1+sum(percent)/100), half_up/clamp; B2 заменяет base; no double count, energy DTO read-only. ACS текущие HP/EP не записывает обратно.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [advancedappearance](../advancedappearance/README.md), [balance](../balance/README.md), [knowledgebase](../knowledgebase/README.md), [advancedinventory](../advancedinventory/README.md), [characterworkflow](../characterworkflow/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INTEGRATION_CONTRACTS.md](../../contracts/ACS_INTEGRATION_CONTRACTS.md)
- [ARPG_INTEGRATION_CONTRACT.md](../../contracts/ARPG_INTEGRATION_CONTRACT.md)
- [ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md](../../contracts/ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md)
- [CHARACTER_ABILITY_EFFECTS_CONTRACT.md](../../contracts/CHARACTER_ABILITY_EFFECTS_CONTRACT.md)
- [ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md](../../design/atf/ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md)
- [CS_LIFECYCLE_01_SHEET_RECREATION.md](../../design/charactersheets/CS_LIFECYCLE_01_SHEET_RECREATION.md)
- [CS_UI_01_COMPACT_STATS.md](../../design/charactersheets/CS_UI_01_COMPACT_STATS.md)
- [INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

ACS-FOUND-01 читает существующий IC-CS snapshot с отдельной проверкой допущенных талантов для механической проекции. Владение, слоты, арифметика CS и записи листов остаются у владельцев. [Механические свойства персонажа](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md).

ACS-CMP-01 предоставляет `af_charactersheets_read_competencies()` для авторизованного чтения компетенций и типизированных источников. Публичная проекция использует локализованные ранги. Эффективные значения и происхождение доступны через серверный контракт. [Контракт компетенций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-01--каталог-и-авторизованное-чтение-компетенций).

ACS-SPEC-01 добавляет серверный af_charactersheets_preview_specializations(). Проекция использует проверенный снимок CS, сначала определяет исходные ранги и передаёт допущенные специализации существующему resolver. [Контракт специализаций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-01--каталог-и-проверка-специализаций).

## ACS-SPEC-02 — Черновой и принятый выбор

Для предпросмотра новой анкеты ATF вызывает серверный контекст CharacterSheets после проверки доступа. База использует штатный расчёт CharacterSheets. При первом принятии обработчик CharacterSheets проверяет сохранённые ссылки ATF до записи статуса и действий принятия. После принятия серверные потребители могут запросить сохранённую проекцию через `af_charactersheets_preview_specializations($sheetId, $actorUid)`. Явный набор в третьем аргументе поддерживает прежний сценарный вызов. См. [механический контракт](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-02--анкета-черновик-и-принятие).

[Правила эпизода и управляемая миграция](../../contracts/ACS_EPISODE_RULESET_CONTRACT.md#механические-источники).

## ACS-CMP-02 — Стартовые компетенции

Авторизованные механические API объединяют источники принятой анкеты с актуальной подтверждённой ревизией CharacterWorkflow и специализациями. Лист старого персонажа показывает статус, предпросмотр и действие подтверждения либо отправки заявки. Дополнение сохраняется при пересоздании листа через привязку к исходному TID. [Контракт и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-02--стартовые-компетенции).

При подтверждённой боевой смене оружия ACS может использовать финализатор максимума EP CharacterSheets с закреплённым базисом и проверенным новым набором модификаторов. Остаток EP принадлежит ACS.

### AA-COMPLETE-02 · экипировка

`modules/equipment_presentation.php` предоставляет общую разметку DnD-редактора, ARPG-панели и её карточки. Живой renderer подготавливает данные и полномочия существующим способом; мастерская оформляет только изолированный образец этой разметки. CSS доставляется через прежний `af_aa_surface_fragment()` после проверки доступа к листу. У Inventory сохраняется свой диалог и writer; его вариант во встроенном арсенале наследует локальное оформление листа. [Граница компонентов и состояния](../advancedappearance/INTEGRATIONS.md#остаток-aa-05-в-aa-complete-02).

## ACS-CYBERNETICS-01

Принятый лист формирует авторизованную проекцию `cybernetics` для ACS. Частный интерфейс использует группировку позиций и список. Источники имплантов дают вклад только в эффективную компетенцию с сохранением изученного ранга. [Свойства](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cybernetics-01)
