# Advanced Statistic — интеграции

Read-only статистика, AdvancedPostCounter source, AFN отдельный ranking cache; не смешивать метрики.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedpostcounter](../advancedpostcounter/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [AFN_ACTIVITY_STATISTICS_CONTRACT.md](../../contracts/AFN_ACTIVITY_STATISTICS_CONTRACT.md)
- [STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).
