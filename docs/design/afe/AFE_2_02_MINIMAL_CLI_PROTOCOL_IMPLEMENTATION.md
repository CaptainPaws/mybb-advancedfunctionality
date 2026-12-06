# AFE-2.02 — Minimal CLI & Protocol

База реализации — `main` на ревизии `b92029be21a1402fb315bcc947cf0a6a3f5976ef`. Прикладной контракт, форматы ответов и семантика ошибок закреплены в [AFE Protocol v1](../../afe/AFE_PROTOCOL_V1.md).

## Статусы

| Область | Статус | Основание |
|---|---|---|
| AFE-2.02 | **COMPLETE** | Реализация, документация и разрешённые проверки завершены. |
| CLI | **COMPLETE** | Реализованы `version`, `diagnostics`, `capabilities` и `execute`. |
| Protocol v1 | **COMPLETE** | Типизированные конверты, DTO, валидация и стабильные коды ошибок. |
| Command Dispatcher | **COMPLETE** | Общий вызов зарегистрированных обработчиков. |
| Module Registry | **COMPLETE** | Встроенный источник обработчика, метаданных, версий и лимитов операции. |
| Diagnostic Operation | **COMPLETE** | Реализована чистая `diagnostics.echo`. |
| Compilation | **COMPLETE** | Успешен `cargo check --workspace --locked`. |
| Functional Verification | **NOT_VERIFIED** | Ручная приёмка владельцем после получения доверенного dev-артефакта. |
| Installed Runtime | **NOT_IMPLEMENTED** | Относится к последующим этапам. |
| ACP Installer | **NOT_IMPLEMENTED** | Относится к последующим этапам. |
| Service Mode | **NOT_IMPLEMENTED** | Относится к AFE-2.10. |

## Изменённые файлы

| Файлы | Изменение |
|---|---|
| `engine/Cargo.toml`, `engine/Cargo.lock` | Общие зависимости Serde и закреплённое разрешение. |
| `engine/crates/afe-protocol/Cargo.toml`, `src/lib.rs`, `src/request.rs` | JSON-контракты, типы, ошибки, валидация и ограничения. |
| `engine/crates/afe-core/Cargo.toml`, `src/lib.rs`, `src/dispatch.rs` | Диспетчер, реестр и чистый диагностический обработчик. |
| `engine/crates/af-engine/Cargo.toml`, `src/main.rs` | CLI, ограниченный ввод, сериализация ответов и вывод Build Identity. |
| `docs/afe/AFE_PROTOCOL_V1.md`, `docs/afe/AFE_TECHNICAL_ARCHITECTURE.md` | Контракт v1 и ссылка из технической архитектуры. |
| `docs/design/afe/AFE_2_02_MINIMAL_CLI_PROTOCOL_IMPLEMENTATION.md` | Отчёт реализации. |

## Библиотечные границы и зависимости

`afe-protocol` определяет версии, ограничения, разбор общего конверта, DTO и ответ с взаимоисключающими `result` и `error`. `afe-core` зависит от `afe-protocol` и принимает валидированный `Request`. Диспетчер выбирает зарегистрированный обработчик по точному имени, проверяет требования операции, лимит payload и версию DTO. Реестр содержит один обработчик со встроенными метаданными. `af-engine` использует обе библиотеки, добавляет Build Identity, формирует JSON для информационных команд и обслуживает stdin, stdout, stderr и завершение процесса. Граф crates ацикличен.

Прямые внешние зависимости в workspace — `serde` 1.0.229 с `derive` для типизированных контрактов и `serde_json` 1.0.154 с `raw_value` для JSON и проверки размера исходного payload. `Cargo.lock` фиксирует также их транзитивные зависимости. Toolchain остался Rust 1.85.1 stable с Edition 2024 и resolver 3. Версия AFE — 0.1.0.

## CLI и протокол

- `version` публикует пять полей Build Identity и поддерживаемые версии протокола. `--version` и запуск без аргументов сохраняют человекочитаемую строку.
- `diagnostics` сообщает идентичность, возможности, лимиты, доступность диспетчера и локальную готовность ядра. Установленная система имеет статус `not_verified`.
- `capabilities` сообщает `standalone_cli`, поддерживаемый протокол и содержимое встроенного реестра с версиями входного и выходного DTO, классификацией, требованиями и лимитами.
- `execute` читает один ограниченный документ и возвращает один Response Envelope. Схема запроса включает `protocol_version`, `request_id`, `operation`, необязательный для echo `operation_id` и версионированный `payload`. Ошибка содержит фиксированные `code` и `message`. Ответ возвращает валидный корреляционный ID или `null`.

UTF-8 и один JSON-документ проверяются до использования DTO. Закрытые схемы отклоняют неизвестные и повторяющиеся поля. Ограничены полный запрос и ответ (по 16 384 байта), каждый идентификатор и имя операции (по 64 байта), raw payload (8 192 байта), декодированное сообщение (1 024 байта) и глубина (32 контейнера). `diagnostics.echo` с DTO v1 детерминированно возвращает строку и пустые `intents`. Подробности и стабильные коды приведены в [контракте](../../afe/AFE_PROTOCOL_V1.md#ответ-execute).

Exit code `0` означает доставку вывода, включая структурированную прикладную ошибку. `2` означает неверный вызов CLI, `1` — сбой формирования или доставки ответа. Код завершения сам по себе не доказывает исход обработки. Машинный stdout отведён одному JSON-документу с завершающим LF. Техническая диагностика пишется в stderr.

## Проверки и ограничения

| Проверка | Факт |
|---|---|
| `cargo fmt --all -- --check` | Успешно. |
| `cargo check --workspace --locked` | Успешно на Rust 1.85.1. |
| `cargo metadata --format-version 1 --locked --offline` | Успешно. Проверены lockfile и направления зависимостей трёх crates. |
| `git diff --check` | Успешно для файлов реализации и документации. |

Использован изолированный toolchain AFE-2.01. Тесты, запуск CLI, benchmarks и release-сборка не выполнялись. ABI Ubuntu 22.04 и GLIBC 2.35 требует подтверждения в AFE-2.06A. Подпись, публикация, PHP/ACP, транспорт, установленный runtime, Service, постоянный журнал и игровые эффекты находятся за границами этапа.

## Ручная приёмка после AFE-2.06A

Запустить команды с проверенным dev-артефактом из доверенной поставки.

```sh
./af-engine --version
./af-engine version
./af-engine diagnostics
./af-engine capabilities

printf '%s\n' '{"protocol_version":1,"request_id":"req-001","operation":"diagnostics.echo","payload":{"schema_version":1,"input":{"message":"AFE diagnostic"}}}' |
  ./af-engine execute
echo "$?"

printf '%s\n' '{"protocol_version":2,"request_id":"req-002","operation":"diagnostics.echo","payload":{"schema_version":1,"input":{"message":"AFE diagnostic"}}}' |
  ./af-engine execute
echo "$?"

printf '%s' '{' | ./af-engine execute
echo "$?"

./af-engine unknown
echo "$?"
```

Ожидается один JSON-документ для каждой машинной команды. Три вызова `execute` должны завершиться с `0` и вернуть соответственно echo с `req-001`, `UNSUPPORTED_PROTOCOL_VERSION` с `req-002` и `INVALID_JSON` с `request_id: null`. Неверная команда должна завершиться с `2`, пустым stdout и подсказкой в stderr. Для корректного вызова stderr должен остаться пустым. Ревизию из `version` следует сверить с manifest.

**Готовность к AFE-2.06A.** Исходники, lockfile, Build Identity и Protocol v1 готовы для сборки доверенного dev-артефакта. На следующем этапе требуются согласованные метаданные релиза и ключи доверия, проверка подписи, происхождения и ABI согласно [roadmap](../../afe/AFE_IMPLEMENTATION_ROADMAP.md).
