# AdvancedProfileUI — интеграции

Владелец legacy member_profile/postbit_classic override/restore; ATF shell, APF/Appearance/AET/CS/KB/Inventory/Balance/Workflow/ThreadFields поставляют свои данные.

Uninstall сохраняет настройки и копии исходных шаблонов. Restore возвращает исходные байты, если текущая запись точно совпадает с принадлежащим APUI шаблоном.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [advancedprofilefields](../advancedprofilefields/README.md), [advancedappearance](../advancedappearance/README.md), [charactersheets](../charactersheets/README.md), [balance](../balance/README.md), [knowledgebase](../knowledgebase/README.md), [advancedinventory](../advancedinventory/README.md), [characterworkflow](../characterworkflow/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ADVANCED_APPEARANCE_SURFACES.md](../../contracts/ADVANCED_APPEARANCE_SURFACES.md)
- [ATF_PAGE_SHELL_CONTRACT.md](../../contracts/ATF_PAGE_SHELL_CONTRACT.md)
- [CONTEXTUAL_PROFILE_ADDONS_MIGRATION.md](../../design/frontend/CONTEXTUAL_PROFILE_ADDONS_MIGRATION.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Purge проверяет текущий MyBB шаблон по tid, sid и title и блокирует неподтверждённый ATF lease. Для конфликтного шаблона сохраните исходный архив и используйте диагностику восстановления владельца.

AF-POST-SYNC-01. Rail размечает MyBB postnum и получает APC HTML из owner renderer и в полном, и в AJAX-постбите. Привязки анкеты и маски остаются в существующих слотах. [Контракт Post Sync](../../contracts/AF_POST_SYNC_CONTRACT.md)
