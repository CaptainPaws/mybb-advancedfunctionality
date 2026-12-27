# AdvancedPostCounter — интеграции

Владелец счётчика постов выбранных форумов; Statistic/AFN читают допустимые агрегаты, ATF рендерит. Не вводить небезопасный stored HTML.

В настройках и публичном выводе метка допускает текст, Font Awesome и ограниченные декоративные inline-теги. Атрибуты ограничены class, title, aria-label и aria-hidden. Старые сохранённые метки фильтруются при отображении и в AJAX.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

AF-POST-SYNC-01 использует общий пакетный reader для полной страницы, нового фрагмента и провайдера `apc`. Обновление не вызывает hooks начисления или rebuild. ATF и APUI рендерят материал владельца в существующих слотах. [Контракт Post Sync](../../contracts/AF_POST_SYNC_CONTRACT.md)
