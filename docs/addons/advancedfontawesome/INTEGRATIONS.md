# Advanced Font Awesome — интеграции

Владелец icon provider и [fa]; AFN/Menu/Rules/Messenger потребители, fallback без дублирования библиотеки.

Карта исторически обнаруженных связей (не декларация hard dependencies): не найдено. Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Purge очищает принадлежащее владельцу поле иконки и обновляет кэш форумов. ID и строки форумов сохраняются.

С версии 1.0.1 ACP bridge ждёт доступного Core и проверяет enabled владельца перед загрузкой. При активном нативном плагине bridge деинсталляция из списка AF заблокирована. Отключение аддона сохраняет иконки форумов. [Жизненный цикл Core](../../ARCHITECTURE.md#33-lifecycle).
