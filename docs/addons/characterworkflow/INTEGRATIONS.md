# CharacterWorkflow — интеграции

Оркестратор workflow, CS UI/лист, KB canon, Wanted, ThreadFields; не создавать второй lifecycle.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedwanted](../advancedwanted/README.md), [charactersheets](../charactersheets/README.md), [knowledgebase](../knowledgebase/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md](../../design/atf/ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md)
- [KB_CHARACTER_DESCRIPTION_PREFILL.md](../../design/characters/KB_CHARACTER_DESCRIPTION_PREFILL.md)
- [KB_META_V2_MAPPING.md](../../design/characters/KB_META_V2_MAPPING.md)
- [stage5-character-modal-form-layout.md](../../design/characters/stage5-character-modal-form-layout.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## ACS-SPEC-02 — Граница принятия

CharacterWorkflow сохраняет штатный жизненный цикл анкеты. Проверка сохранённого выбора специализаций выполняется обработчиком CharacterSheets перед первой записью принятия. При отсутствии выбора используется прежний путь. При ручном переносе проверка предшествует записи принятия, а перемещение темы выполняет штатный механизм MyBB. См. [механический контракт](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-02--анкета-черновик-и-принятие).

[Граница CharacterWorkflow в ACS-FOUND-02](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#стоимость-и-владельцы).

[Правила эпизода и управляемая миграция](../../contracts/ACS_EPISODE_RULESET_CONTRACT.md#механические-источники).

## ACS-CMP-02 — Стартовые компетенции

CharacterWorkflow владеет постоянным дополнением и журналом ревизий ACS-CMP-02. Для старых персонажей автоматическое подтверждение и ручное рассмотрение используют ключ исходного TID. Очередь доступна из существующих действий модерации анкеты. Сотрудник может отклонить заявку либо скорректировать завершённое дополнение с причиной и сохранением истории. [Контракт и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-02--стартовые-компетенции).

С версии 0.2.1 штатные Enable и Update готовят столбцы source_fid и wanted_id с существующим индексом. Runtime сверяет готовность перед зависимым действием. Для старой схемы ACP показывает AF_CWF_SCHEMA_NOT_READY. После обновления проверьте приём и перенос анкеты, привязку листа и освобождение Wanted-заявки. [Проверка окружения](../../ARCHITECTURE.md#обновление-mybb-и-восстановление).

## Развитие принятого персонажа

Смена специализации и выдача компетенций используют существующие таблицы операций и истории. Игрок начинает заявку из листа, сотрудник открывает рассмотрение из принятых действий анкеты. Выдача, покупка и утверждённый набор имеют независимое происхождение. [Контракт](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-character-development-01).
