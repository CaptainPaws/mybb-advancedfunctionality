# AFE-2.06A — Early Trusted Dev Artifact Build

База реализации — `main` на ревизии `96d57e4d6e85083fb41c6a42cba979ddf8ef78bc`. Реализация следует AFE-D04, AFE-D05, AFE-D06 и AFE-D16. [Утверждённые решения](../../afe/AFE_DESIGN_DECISIONS.md)

## Статусы

| Область | Статус | Основание |
|---|---|---|
| AFE-2.06A | **PARTIAL** | Контур подготовлен. Доверенный выпуск ещё не подтверждён. |
| Workflow Implementation | **COMPLETE** | Ручной запуск, сборка, ABI, упаковка, защищённое подписание и выдача описаны в workflow. |
| CI Build | **COMPLETE** | Stage A выполнила release-сборку по Cargo.lock в GitHub Actions. |
| Build Identity | **COMPLETE** | Stage B сверила Build Identity с checkout SHA, версией Cargo, target и Protocol v1. |
| ABI Compatibility | **COMPLETE** | Проверены ELF и запуск в закреплённом Ubuntu 22.04 с GLIBC 2.35. Требование бинарника — GLIBC 2.28. |
| Manifest v1 | **COMPLETE** | Формат, генератор и валидация кандидата реализованы. |
| Signing Infrastructure | **COMPLETE** | Реализованы проверка исходных байтов, привязка к ключу, подпись и проверка Ed25519 перед выдачей. |
| Trusted Key Configuration | **BLOCKED** | На момент проверки в репозитории отсутствовал Environment и `main` не была защищена. Требуется конфигурация владельца. |
| Ed25519 Signature | **NOT_VERIFIED** | Подпись доверенным ключом не получена. |
| SHA-256 Verification | **PARTIAL** | Stage B сверила SHA-256 бинарника и кандидата. Повторная проверка в C и проверка подписанного комплекта не выполнялись. |
| Dev Artifact | **BLOCKED** | Доверенный подписанный комплект отсутствует. |
| Installed Runtime | **NOT_IMPLEMENTED** | Вне текущего этапа. |
| ACP Installer | **NOT_IMPLEMENTED** | Вне текущего этапа. |
| Service Mode | **NOT_IMPLEMENTED** | Вне текущего этапа. |

## Файлы

| Файл | Назначение |
|---|---|
| `.github/workflows/afe-dev-build.yml` | Ручной pipeline для `main` с закреплёнными SHA Actions и OCI digest образов. |
| `.github/scripts/afe-dev-artifact.py` | ELF, минимальный запуск, упаковка, сверка кандидата, Ed25519, отчёт CI и ручная проверка. |
| `docs/afe/AFE_RELEASE_MANIFEST_V1.md` | Схема manifest, ключи, подпись, ограничения, keyring и порядок проверки. |
| `docs/afe/AFE_DEV_BUILD_GUIDE.md` | Настройка, запуск, получение и проверка без Rust/Cargo. |
| `docs/afe/AFE_DEPLOYMENT_SPECIFICATION.md`, `docs/afe/AFE_SECURITY_SPECIFICATION.md` | Ссылки на контракты ранней dev-поставки. |
| `docs/design/afe/AFE_2_06A_EARLY_DEV_ARTIFACT_IMPLEMENTATION.md` | Этот отчёт. |

## Границы workflow

Запуск выполняется вручную через `workflow_dispatch` на `main` без входных параметров. Checkout фиксируется значением `github.sha`, в A/B/C оно сверяется с локальным Git. Build передаёт его как `AFE_SOURCE_REVISION`. Release ID формируется как `dev-<commit>-<run_id>.<run_attempt>`.

- **A — Build.** Release-сборка по `Cargo.lock` для `x86_64-unknown-linux-gnu` в закреплённом Debian Bullseye с Rust 1.85.1 и GLIBC 2.31. Сборка использует существующий release-профиль без оптимизации CPU runner. Stage A передаёт один бинарник, его SHA-256 и версию из Cargo.
- **B — ABI и упаковка.** `readelf` проверяет ELF64, архитектуру, загрузчик, динамические зависимости и версии символов. Предельная GLIBC — 2.35. Контейнер Ubuntu 22.04 закреплён по digest и используется без Rust, сети и прав root для `version` и `capabilities`. Выходы сверяются с версией, SHA и протоколом. Стадия создаёт USTAR/gzip с единственным `bin/af-engine`, черновой manifest и отдельный SHA-256 черновика.
- **C — Protected Signing.** Использует ID внутреннего артефакта, SHA-256 manifest и бинарника, сверяет исходную ревизию, версию, run ID, attempt, ABI и состав архива. Бинарник не запускается. После закрепления ID ключа OpenSSL подписывает точные байты финального manifest, проверяет Ed25519 и удаляет временный приватный файл.
- **D — Delivery.** После C публикует три файла `manifest.json`, `manifest.sig`, `payload.tar.gz` через Actions Artifacts на 7 дней. Summary показывает commit, release ID, платформу, payload SHA-256, key ID и результат ABI. Внутренние unsigned артефакты хранятся один день.

Workflow использует `contents: read`. Environment `afe-dev-signing` предоставляет secret `AFE_DEV_SIGNING_PRIVATE_KEY` только шагу подписи и variable `AFE_DEV_SIGNING_KEY_ID` для сверки публичного fingerprint. A и B не используют Environment. Репозиторный переключатель `AFE_DEV_SIGNING_CONFIGURED=true` и защита ref являются условиями входа в C/D. Владелец должен ограничить Environment веткой `main`, включить доступные правила одобрения и независимо доставить доверенный dev-keyring. Комплект использует сырую подпись Ed25519 и SHA-256 внутри подписанного manifest. [Контракт и политика keyring](../../afe/AFE_RELEASE_MANIFEST_V1.md)

## Фактические проверки и следующий рубеж

`actionlint`, разбор YAML, `bash -n` для workflow-команд, разбор синтаксиса Python, проверка Cargo.lock через `cargo metadata --locked --offline` и `git diff --check` успешны. Локальная release-сборка, проверки ABI бинарника, подпись, smoke-команды и тесты в Codex не запускались.

В [GitHub Actions run 47686415036](https://github.com/CaptainPaws/mybb-advancedfunctionality/actions/runs/47686415036) успешно выполнены A и B для `4d5a1db91cb954a5cb514aa2af00f896393fa296`. Проверены ELF64 x86-64, загрузчик `/lib64/ld-linux-x86-64.so.2`, зависимости `libc.so.6`, `libgcc_s.so.1`, `libpthread.so.0`, максимум GLIBC 2.28 и успешное завершение `version` и `capabilities` в Ubuntu 22.04 без Rust. SHA-256 бинарника равен `4bf2ee97117ca4e3dc4c58f97f187d42ff35e3cdd2901a82752790eb914087be`. Первая попытка отклонила набор DT_NEEDED. Список дополнили штатными библиотеками совместимости GLIBC, после чего повторная проверка прошла. [Первый запуск](https://github.com/CaptainPaws/mybb-advancedfunctionality/actions/runs/47686285291)

GitHub показал `SIGNING_BLOCKED`. C/D пропущена, поскольку `main` не защищена и Environment не настроен. В run сохранились только два внутренних unsigned артефакта. Доверенный комплект отсутствует.

Настройка защиты `main` и подписания описана в [инструкции владельцу](../../afe/AFE_DEV_BUILD_GUIDE.md). После успешного run скачать конечный ZIP из Summary или Artifacts и сверить его с независимым keyring по инструкции. Ограничения этапа сохраняются для production ABI конкретного сайта, прав PHP, HTTP-защиты и runtime. Rust-код, PHP-код и production-поставка не изменены.

Переход к **AFE-2.03** по утверждённой последовательности ожидает подтверждённого доверенного dev-артефакта. Контролируемая установка и сквозная проверка **AFE-2.05** дополнительно требуют AFE-2.03 и AFE-2.04. [Порядок этапов](../../afe/AFE_IMPLEMENTATION_ROADMAP.md)

## Последующая ручная приёмка владельцем

Первоначальный статус `SIGNING_BLOCKED` выше относится к историческому запуску. Владелец настроил защиту `main`, Environment `afe-dev-signing`, Ed25519-ключ и параметры допуска, затем вручную подтвердил подписание. По итогам этой приёмки **AFE-2.06A — COMPLETE**.

| Свидетельство | Результат |
|---|---|
| GitHub Actions | Стадии A, B и C/D завершились успешно. [Run 47691274371](https://github.com/CaptainPaws/mybb-advancedfunctionality/actions/runs/47691274371) |
| Release ID | `dev-edc97a162e226183dc025bc1fb2a6401882e84a9-47691274371.1` |
| Source commit | `edc97a162e226183dc025bc1fb2a6401882e84a9` |
| CI ABI | `linux-x86_64-gnu`. Ubuntu 22.04 smoke — PASS. Максимальная требуемая GLIBC 2.28 укладывается в целевой предел 2.35. |
| Независимая проверка владельцем | На Windows 11 с Python 3.13.17 и OpenSSL 3.5.10 подтверждены Ed25519, SHA-256 payload, состав пакета и соответствие доверенному dev-keyring. |

CI произвёл сборку, проверил ABI и Build Identity, подписал manifest, проверил подпись и выдал доверенный комплект. Владелец подтвердил подлинность и целостность скачанного комплекта независимо. Для AFE-2.06A конфигурация ключа, подпись, контроль SHA-256 и доставка dev-артефакта имеют статус **COMPLETE**. Installed Runtime и PHP Integration не выполнялись в рамках AFE-2.06A. Установка и запуск на VPS не проверялись.
