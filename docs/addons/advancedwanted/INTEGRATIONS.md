# AdvancedWanted — интеграции

AdvancedWanted владеет заявками и маршрутом `wanted.php`. KnowledgeBase, AdvancedThreadFields, CharacterWorkflow и ATF предоставляют свои контракты.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [knowledgebase](../knowledgebase/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ARPG_INTEGRATION_CONTRACT.md](../../contracts/ARPG_INTEGRATION_CONTRACT.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## Общий каталог AW-ACH-UI-01

`af_wanted_catalog()` обслуживает обычную выдачу и существующий `ajax=1` на `wanted.php`. В запросах сохраняются `tab`, `status`, `search`, настраиваемые `filterable` поля, `sort` и `page`. `af_wanted_catalog_card_model()` передаёт карточке портрет, статус заявки, поля с `show_card`, разрешённые сведения об авторе и принятом игроке, дату и просмотры. Зависимые значения KB используют существующий resolver Wanted. Сведения и действия детальной страницы используют действующий маршрут `wanted.php?action=view&id=…`.

Общий CSS доставляется при рендеринге каталога. Идентификаторы `af_advancedwanted.css` и `af_advancedwanted_decoration.css` сохранены для режима Theme/File и пользовательских настроек. Встроенные правила прежней внешней рамки вынесены из baseline. Wanted chips используют существующую условную доставку.

[Контракт представления](../knowledgebase/INTEGRATIONS.md#общий-каталог-персонажей-aw-ach-ui-01) · [Обновление и приёмка](../../ROADMAP.md#aw-ach-ui-01).
