# AdvancedCharacters — интеграции

KB владеет canon/meta JSON и visibility, каталог только разрешённая read-only проекция.

Карта исторически обнаруженных связей (не декларация hard dependencies): [knowledgebase](../knowledgebase/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [KB_CHARACTER_DESCRIPTION_PREFILL.md](../../design/characters/KB_CHARACTER_DESCRIPTION_PREFILL.md)
- [KB_META_V2_MAPPING.md](../../design/characters/KB_META_V2_MAPPING.md)
- [stage5-character-modal-form-layout.md](../../design/characters/stage5-character-modal-form-layout.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## Общий каталог AW-ACH-UI-01

Alias передаёт управление владельцу KnowledgeBase и использует его фильтры, пагинацию и ссылки. Если KB отключена, alias показывает локализованное состояние недоступности. Отключение AdvancedCharacters выводит alias из эксплуатации, а собственные маршруты KB продолжают использовать общий каталог.

`af_advancedcharacters.css` хранит стили досье и прежний идентификатор в CSS registry. На маршрутах каталога KB делегирует layout общей таблице стилей AF. В режиме Theme отмена старых CSS-правил владельца происходит обычным Update с сохранением пользовательских версий таблицы.

[Контракт представления](../knowledgebase/INTEGRATIONS.md#общий-каталог-персонажей-aw-ach-ui-01) · [Обновление и приёмка](../../ROADMAP.md#aw-ach-ui-01).
