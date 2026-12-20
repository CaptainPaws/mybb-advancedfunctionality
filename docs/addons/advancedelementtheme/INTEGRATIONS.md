# AdvancedElementTheme — интеграции

Владеет visual palette KB arpg_element; KB владеет identity и механиками, ATF/APUI/Workflow рендерят. Не менять RES и не обходить Canvas/RAF contract.

Карта исторически обнаруженных связей (не декларация hard dependencies): [knowledgebase](../knowledgebase/README.md), [advancedprofileui](../advancedprofileui/README.md), [characterworkflow](../characterworkflow/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ELEMENT_THEME_CONTRACT.md](../../contracts/ELEMENT_THEME_CONTRACT.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).
