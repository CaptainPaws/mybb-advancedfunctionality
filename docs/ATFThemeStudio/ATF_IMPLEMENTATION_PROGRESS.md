# ATF Theme Studio · main 2a0dc52f

35 задач по [плану](ATF_IMPLEMENTATION_ROADMAP.md). Неперечисленные задачи PENDING с зависимостями плана. Все строки ATF-TS, изменены журнал, связанный отчёт и указанные файлы. Проверка каждой записи — git diff --cached --check. Installed и ручная приёмка не подтверждены.

| ID | Статус | Результат и файлы | Зависимость / ограничение | Коммит |
|---|---|---|---|---|
| [00.1](reports/00.1.md) | AWAITING_MANUAL_ACCEPTANCE | Карта VF, git diff --stat от аудита | Нет, DB overrides неизвестны | ef63a4e6 |
| [00.2](reports/00.2.md) | AWAITING_MANUAL_ACCEPTANCE | D-01–09, схема и API | 00.1, активация по условиям ADR | d720dcbc |
| [01.1](reports/01.1.md) | IMPLEMENTED | ATF src/Contracts/SchemaRegistry.php, src/Families/Family.php | 00.2, без DDL, lookup и resolver внедряются вызывающим кодом, php -l недоступен | HEAD-01.1 |
