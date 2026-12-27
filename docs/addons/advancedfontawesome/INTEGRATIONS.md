# Advanced Font Awesome — интеграции

Владелец icon provider и [fa]; AFN/Menu/Rules/Messenger потребители, fallback без дублирования библиотеки.

Карта исторически обнаруженных связей (не декларация hard dependencies): не найдено. Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Purge очищает принадлежащее владельцу поле иконки и обновляет кэш форумов. ID и строки форумов сохраняются.

Ядро AF через `admin_load` проверяет активность AF, включение AFO и фактическую страницу `forum-management`. Bootstrap AFO регистрирует обработчики только для `add` и `edit`. Штатная форма add сохраняет `forums.af_fa_icon` через `admin_forum_management_add_start`; после edit commit AFO обновляет поле и кеш форумов. Пустое переданное значение очищает иконку. При активном legacy-мосте действует существующая блокировка деинсталляции AFO из списка AF. [Миграция моста](README.md#переход-со-старого-acp-моста) · [Жизненный цикл Core](../../ARCHITECTURE.md#33-lifecycle).
