# AdvancedThreadFields — интеграции

Владеет полями тем/значениями/фильтрами; ATF UI, KB/CS/Workflow/AET данные, Wanted consumer. Не обходить Disable.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [charactersheets](../charactersheets/README.md), [knowledgebase](../knowledgebase/README.md), [characterworkflow](../characterworkflow/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ARPG_INTEGRATION_CONTRACT.md](../../contracts/ARPG_INTEGRATION_CONTRACT.md)
- [ATF_PIN_FIRST_POST_IMPLEMENTATION.md](../../design/atf/ATF_PIN_FIRST_POST_IMPLEMENTATION.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Для ACS-SPEC-02 доступны список специализаций KB, типизированный серверный валидатор и авторизованный предпросмотр CS. Поля обычной анкеты и мастера относятся к ACS-SPEC-02. [Контракт специализаций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-01--каталог-и-проверка-специализаций).

## ACS-SPEC-02 — Специализации персонажа

В существующей группе полей форума подачи анкет добавьте необязательное поле типа `character_specializations` с одноимённым стабильным именем. Группа должна использовать ARPG и штатные поля класса/архетипа, происхождения и варианта. Форум подачи должен быть разрешён в CharacterWorkflow. Для работы также нужны включённые KnowledgeBase, CharacterSheets и ACS. Провайдер доступен в подходящих обычной форме и мастере, включая штатный черновик MyBB. Установка поля вручную сохраняет прежние формы и анкеты. Для снятия поля с формы используйте отключение, которое сохраняет записанные ссылки.

`POST misc.php?action=af_atf_specializations` использует маршрутизацию ATF, проверяет сессию, CSRF, форум, разрешения и право на конкретную анкету. Предпросмотр в защищённых паролем форумах недоступен. Запрос использует значения штатных полей, а сохранение проходит отдельную проверку в DataHandler. Формат, границы авторизации и отложенная приёмка описаны в [контракте ACS](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-02--анкета-черновик-и-принятие). Ресурсы подключаются к формам с виджетом.

## ACS-CMP-02 — Стартовые компетенции

Подключите `character_starting_competencies` в разрешённой группе ARPG через ACP. Форму, мастер, сохранение и предпросмотр обслуживает существующая инфраструктура SPEC-02. Скрывайте поле отключением для сохранения принятых источников. [Контракт и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-02--стартовые-компетенции).

Языковой контракт Core использует секции `russian` и `english` в манифесте. Существующие ключи сохранены.

## AdvancedChronology

Группа игровых форумов может объявить `episode_start`, `episode_end`, `episode_location`, `episode_type` и `episode_summary`. Chronology валидирует календарные значения и строит проекцию из подтверждённого сохранения. [Поля, владельцы и форматы](../advancedchronology/INTEGRATIONS.md#advancedthreadfields)
