# AFE-2.01 — Rust Foundation

База реализации — `main` на ревизии `bb74732cf3f5c989b652aecd93a615783547260b`. Границы реализации определены [AFE-D01 — AFE-D16](../../afe/AFE_DESIGN_DECISIONS.md), [мастер-спецификацией](../../afe/AFE_MASTER_SPECIFICATION.md), [технической архитектурой](../../afe/AFE_TECHNICAL_ARCHITECTURE.md), [roadmap AFE](../../afe/AFE_IMPLEMENTATION_ROADMAP.md) и [утверждённым Design Baseline AFE-1.5](AFE_1_5_FINAL_DESIGN_BASELINE.md).

## Статусы

| Область | Статус | Основание |
|---|---|---|
| AFE-2.01 | **COMPLETE** | Workspace, единый бинарник, метаданные сборки и отчёт готовы. |
| Rust Foundation | **COMPLETE** | Созданы три crates с общими метаданными, закреплённым toolchain и lockfile. |
| Compilation | **COMPLETE** | Cargo успешно проверил workspace и выполнил одну dev-сборку для `x86_64-unknown-linux-gnu`. |
| Build Identity | **COMPLETE** | Все пять полей формируются при компиляции. Вывод бинарника отдельно не проверялся. |
| Installed Runtime | **NOT_IMPLEMENTED** | Размещение и проверка доверенного артефакта относятся к последующим этапам. |
| ACP Installer | **NOT_IMPLEMENTED** | Установка через ACP относится к последующим этапам. |
| Service Mode | **NOT_IMPLEMENTED** | Постоянная служба относится к AFE-2.10. |

## Cargo Workspace

```text
engine/
├── Cargo.toml
├── Cargo.lock
├── rust-toolchain.toml
└── crates/
    ├── afe-core/
    │   ├── Cargo.toml
    │   └── src/lib.rs
    ├── afe-protocol/
    │   ├── Cargo.toml
    │   └── src/lib.rs
    └── af-engine/
        ├── Cargo.toml
        ├── build.rs
        └── src/main.rs
```

| Crate | Ответственность в AFE-2.01 | Локальные зависимости |
|---|---|---|
| `afe-core` | Идентификатор продукта и версия движка. Граница для общих типов и вычислительного контекста. | Нет |
| `afe-protocol` | Общая версия протокола для Portable и Service. | Нет |
| `af-engine` | Композиция библиотек, встраивание метаданных сборки и формирование вывода. | `afe-core`, `afe-protocol` |

Обе зависимости бинарника объявлены в `workspace.dependencies` и разрешаются локально по путям. Это даёт бинарнику единый источник идентификатора продукта, версии движка и версии протокола. Сторонних зависимостей и циклов нет.

Начальная SemVer-версия AFE — **0.1.0**. Все три пакета наследуют её из `workspace.package`. Закреплён **Rust 1.85.1 stable**, первый исправляющий выпуск ветки с поддержкой Edition 2024. Resolver 3 соответствует Edition 2024 и учитывает заявленный `rust-version` при подборе зависимостей. Rustup устанавливает минимальный профиль, `rustfmt` и стандартную библиотеку для GNU target. `Cargo.lock` версии 4 сгенерирован Cargo.

Dev-профиль сохраняет отладочную информацию и отключает оптимизацию. Release-профиль использует Thin LTO и удаляет отладочные сведения. Сборки используют стандартный каталог `engine/target/`, исключённый корневым `.gitignore`. При подготовке production-дистрибутива исходники, инструменты и кэш сборки подлежат исключению из пакетов.

## Build Identity и бинарник

| Поле вывода | Источник |
|---|---|
| `product` | Константа `afe` в `afe-core`. |
| `engine_version` | Версия пакета `afe-core`, унаследованная из workspace. |
| `protocol_version` | Целое число `1` в `afe-protocol` для начальной идентичности. Публикация формата протокола относится к AFE-2.02. |
| `target` | Точный Rust target из переменной `TARGET`, которую Cargo передаёт в `build.rs`. |
| `source_revision` | Переданный доверенной средой сборки `AFE_SOURCE_REVISION`. Ожидается полный 40-символьный Git SHA в hex, который приводится к нижнему регистру. Отсутствующая переменная даёт `unknown`. Ошибка формата прерывает сборку. |

Cargo перезапускает `build.rs` при изменении `AFE_SOURCE_REVISION`. Все пять полей встраиваются в бинарник. Время запуска и случайные значения не используются. В CI переменную следует заполнять ревизией фактически собранного checkout. Проверка формата SHA не подтверждает происхождение. Сверка с GitHub Actions и подписанным manifest, а также привязка к версии AGE и диагностике ACP выполняются на последующих этапах.

`af-engine` без аргументов и с `--version` печатает одну строку Build Identity в stdout и завершает работу с кодом `0`. Остальные аргументы дают краткую подсказку в stderr и код `2`.

## Сборка и проверки

Команды для дальнейшего использования из корня репозитория с установленным Rustup:

```sh
cd engine
cargo build --workspace --locked
cargo build --workspace --locked --target x86_64-unknown-linux-gnu
# Пример для доверенного CI с чистым checkout фактически собираемой ревизии
AFE_SOURCE_REVISION="$(git rev-parse HEAD)" cargo build --workspace --locked --target x86_64-unknown-linux-gnu
```

| Проверка | Фактический результат |
|---|---|
| `cargo fmt --all -- --check` | Успешно. |
| `cargo metadata --format-version 1 --locked --offline` | Успешно. Подтверждены три пакета и только две локальные зависимости. |
| `cargo check --workspace --locked` | Успешно. |
| `cargo build --workspace --locked --target x86_64-unknown-linux-gnu` | Одна успешная dev-сборка с отсутствующей `AFE_SOURCE_REVISION`. |
| `git diff --check` | Успешно для набора изменений AFE-2.01. |

В Cloud изначально отсутствовали Rust и Cargo. Закреплённый toolchain установлен через Rustup в отдельный временный каталог workspace без системных пакетов. Среда сборки использовала GLIBC 2.41. Совместимость бинарника с Ubuntu 22.04 и GLIBC 2.35 подлежит проверке в AFE-2.06A. Тесты, запуск бинарника, benchmarks и оптимизированная release-сборка не выполнялись.

## Границы этапа и переход к AFE-2.02

Вне реализации остались PHP-аддон и ACP, runtime-дерево установки, Installer, Updater, Security Guard, Portable и Service Transports, systemd, базы данных, миграции, игровые модули и очереди, интеграция с аддонами, CI workflow, release-архивы и подписание, Shared Service и Remote Mode.

**Готовность к AFE-2.02:** библиотечный каркас готов для общего JSON-конверта, DTO, валидации, ошибок и Dispatcher. Команды `version`, `diagnostics`, `capabilities` и `execute` относятся к AFE-2.02. Команда `serve` относится к AFE-2.10.
