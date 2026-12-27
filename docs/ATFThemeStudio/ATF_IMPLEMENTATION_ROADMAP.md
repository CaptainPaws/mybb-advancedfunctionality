# ATF Theme Studio — Implementation Roadmap

**Действующая очередь — Studio Completion.** База после RECOVERY-08 — `454aae5d` (PR #1332). Ниже сохранены исходные этапы Design Baseline 1.0 Rev. 6, их идентификаторы и матрица из 192 решений. Они задают объём и историю, а текущие работы назначаются только по §5. Общий roadmap AF остаётся в `docs/ROADMAP.md`. [Master Specification](ATF_THEME_STUDIO_MASTER_SPEC.md) · [Прогресс](ATF_IMPLEMENTATION_PROGRESS.md).

## 1. Правила исполнения

Для каждой задачи сверять актуальный main, AGENTS.md, профильные контракты, предыдущие результаты и исходники. Использовать существующие ATF/AF, контракты владельцев данных и жизненный цикл MyBB. Проверять полный сценарий от действия в ACP до сохранения, повторной загрузки, Preview и Runtime, где применимо. Проверять EN/RU, ошибки и сохранность прежних данных. В Studio Completion применяются явно запрошенные адресные автоматические, интеграционные и браузерные проверки. Фиксировать их среду, результаты и непроверенные условия. Ручная приёмка владельцем проводится в COMPLETE-16. Отсутствие доступа к production фиксируется как OWNER_ACCEPTANCE_PENDING и не тормозит независимую разработку.

ACP-код и публичный форум ориентированы на PHP 8.5, исполнение фоновых операций совместимо с PHP 8.1. Целевые условия MyBB 1.8.x, MySQL 8.0, nginx + Apache. Штатная работа через ACP и Task Manager, без обязательных SSH, Node.js на production или AFE/Rust. Запросы форума используют принятые артефакты и лёгкие lookup/cache. Безопасность, права MyBB, диагностика и возврат к действующему состоянию входят в каждую задачу. Статусы реализации, проверок и итоговой приёмки вести в журнале с файлами, коммитами, ограничениями и зависимостями.

## 2. Исторические этапы и задачи Design Baseline

**Решение владельца.** Промежуточная ручная приёмка перенесена на комплексную проверку ATF-TS-12.1. SOURCE_COMPLETE фиксирует состояние исходников. Работоспособность на WARP отмечается отдельно после проверки владельцем на 12.1. Промежуточное развёртывание на сервере не требуется для продолжения разработки.

RECOVERY-05 на WARP завершился статусом OWNER_ACCEPTANCE_FAILED. Решение владельца ATF-TS-D10 действует с RECOVERY-06. Базовый конструктор, библиотека и управляемый Preview входят в штатную установку. D-05 по умолчанию использует закрытое хранилище БД, D-08 использует штатную задачу MyBB, D-09 относится к Trusted Code Preview. Ручная настройка сервера остаётся частью только отдельно согласованных расширенных конфигураций. [Архитектурное решение D10](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d10--штатная-установка) · [Прогресс](ATF_IMPLEMENTATION_PROGRESS.md).

RECOVERY-07 восстанавливает путь управляемого Preview и общие пресеты существующей архитектуры. Локальные проверки покрывают HTML/AJAX, интерактивный канал, масштаб, карточки исходных пресетов и ревизии на MariaDB. Окончательная проверка остаётся в ACP WARP. [Отчёт](reports/RECOVERY-UI.md#atf-ts-recovery-07) · [План приёмки](ATF_MANUAL_ACCEPTANCE_PLAN.md#22-повторная-приёмка-recovery-07-на-warp).

RECOVERY-08 продолжает исправления после частичной приёмки RECOVERY-07 на WARP. Блокирующие решения для полного жизненного цикла включают публикацию совместно с D10 и доступность отдельных опубликованных семейств. Индивидуальные форумные переопределения требуют утверждённого отображения локальных объектов на переносимый пакет. [Результаты RECOVERY-08](reports/RECOVERY-UI.md#atf-ts-recovery-08).

### Этап 00. Audit & Contracts

#### ATF-TS-00.1 — Инвентаризация актуального ATF и интеграций

- Зависимости: нет.
- Требования: [TS-A07](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a07), [TS-A126](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a126), [TS-A127](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a127), [TS-A125](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a125), [TS-A144](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a144).
- Scope: Обновить карту компонентов, storage, ownership, dynamic contexts и текущий ATF-VF; использовать существующие отчёты, не менять код.
- Ручной критерий: Подтверждённые source map/пробелы, no fake coverage.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-00.2 — Фиксация физических контрактов и ADR

- Зависимости: ATF-TS-00.1.
- Требования: [TS-A149](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a149), [TS-A150](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a150), [TS-A151](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a151), [TS-A155](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a155), [TS-A187](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a187), [TS-A189](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a189).
- Scope: Разрешить D-01–D-09 с владельцем, определить DDL/schema/API без реализации; зависимости, origin и worker capability проверить отдельно.
- Ручной критерий: Подписанные решения; при блокере не начинать соответствующую задачу.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 01. Core Architecture

#### ATF-TS-01.1 — Модель семейств и schema registry

- Зависимости: ATF-TS-00.2.
- Требования: [TS-A01](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a01), [TS-A06](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a06), [TS-A08](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a08), [TS-A09](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a09), [TS-A10](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a10), [TS-A17](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a17), [TS-A147](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a147), [TS-A148](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a148), [TS-A152](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a152), [TS-A153](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a153), [TS-A154](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a154).
- Scope: Реализовать domain/config/version identity, single-parent pinned revision; immutable System, draft Custom; lifecycle migration только после DDL approval.
- Ручной критерий: Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-01.2 — Публичные фасады и ACP capability foundation

- Зависимости: ATF-TS-01.1.
- Требования: [TS-A94](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a94), [TS-A95](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a95), [TS-A96](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a96), [TS-A170](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a170), [TS-A172](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a172), [TS-A188](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a188), [TS-A190](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a190).
- Scope: Совместимая registry/API façade, ACP permissions/CSRF, flags, locale, install/upgrade/deactivate preserve data.
- Ручной критерий: Unauthorized mutation denied; disable Studio не выключает existing Runtime.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-01.3 — Операции, хранилище, диагностика

- Зависимости: ATF-TS-01.1, ATF-TS-01.2.
- Требования: [TS-A105](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a105), [TS-A106](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a106), [TS-A107](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a107), [TS-A175](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a175), [TS-A176](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a176), [TS-A177](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a177), [TS-A178](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a178), [TS-A181](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a181), [TS-A182](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a182), [TS-A191](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a191).
- Scope: Журнал, CAS, queue through AF MyBB tasks, storage separation, diagnostics/fallback, limits.
- Ручной критерий: Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 02. Design System

#### ATF-TS-02.1 — Typed Token Resolver и слои

- Зависимости: ATF-TS-01.1.
- Требования: [TS-A11](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a11), [TS-A12](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a12), [TS-A13](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a13), [TS-A156](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a156), [TS-A157](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a157), [TS-A159](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a159).
- Scope: Сопоставить текущие токены; наследование, типы, provenance, ограниченные scopes; plan legacy CSS layers.
- Ручной критерий: Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-02.2 — Component registry, primitives and renderer

- Зависимости: ATF-TS-02.1.
- Требования: [TS-A32](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a32), [TS-A33](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a33), [TS-A34](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a34), [TS-A35](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a35), [TS-A36](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a36), [TS-A37](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a37), [TS-A160](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a160), [TS-A161](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a161).
- Scope: Расширить существующий slot registry versioned visual contracts, variants/states and layout slots; shared render and permission boundaries.
- Ручной критерий: Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-02.3 — Frame engine and visual geometry

- Зависимости: ATF-TS-02.2.
- Требования: [TS-A38](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a38), [TS-A39](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a39), [TS-A91](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a91), [TS-A162](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a162).
- Scope: Mapping contract roles/sprite, intrinsic geometry/anchors/safe/layer; no art redesign.
- Ручной критерий: Ровные стыки, no overlay controls, manual zoom/DPR and multiple sizes.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-02.4 — Runtime asset delivery, lifecycle and visual API

- Зависимости: ATF-TS-02.2, ATF-TS-02.3.
- Требования: [TS-A40](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a40), [TS-A163](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a163), [TS-A171](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a171), [TS-A173](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a173), [TS-A174](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a174), [TS-A183](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a183), [TS-A184](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a184), [TS-A185](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a185), [TS-A186](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a186).
- Scope: Context-aware AF asset permission/dedup, mount/update/unmount, events, responsive and accessibility/localization.
- Ручной критерий: Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 03. Asset Infrastructure

#### ATF-TS-03.1 — Asset catalog, storage, revisions

- Зависимости: ATF-TS-01.3, ATF-TS-02.3.
- Требования: [TS-A78](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a78), [TS-A79](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a79), [TS-A80](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a80), [TS-A82](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a82), [TS-A84](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a84), [TS-A85](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a85), [TS-A86](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a86), [TS-A87](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a87), [TS-A90](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a90), [TS-A93](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a93).
- Scope: Logical resources, collections, graph/inverse refs, hashes, immutable revisions, archive/quarantine/cleanup.
- Ручной критерий: Same blob reused, immutable ref remains, system original protected, delete with reference denied.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-03.2 — Secure upload, media derivatives and inspectors

- Зависимости: ATF-TS-03.1.
- Требования: [TS-A88](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a88), [TS-A89](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a89), [TS-A92](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a92), [TS-A97](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a97), [TS-A98](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a98).
- Scope: Quarantine, MIME/parse/sanitize, optimized derivatives, localized font coverage, geometry inspector.
- Ручной критерий: Invalid upload denied, only verified public derivative; no expensive public request.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-03.3 — Compatibility and resource defaults

- Зависимости: ATF-TS-03.1, ATF-TS-03.2.
- Требования: [TS-A02](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a02), [TS-A20](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a20), [TS-A21](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a21), [TS-A22](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a22), [TS-A23](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a23), [TS-A24](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a24), [TS-A25](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a25), [TS-A26](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a26), [TS-A83](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a83).
- Scope: Technical/artistic matrix with strict filters and verified default tuple; family overrides, AFN appearance link.
- Ручной критерий: Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 04. Build & Revision Engine

#### ATF-TS-04.1 — Schema + deterministic compiler

- Зависимости: ATF-TS-02.1, ATF-TS-02.2, ATF-TS-02.3, ATF-TS-03.3.
- Требования: [TS-A18](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a18), [TS-A158](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a158), [TS-A164](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a164).
- Scope: Freeze definitions/resource versions, resolve config, CSS layers, manifest/hashes; validate security, no runtime compile.
- Ручной критерий: Same inputs deterministic behavior/manifest (manual review), invalid graph leaves public unchanged.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-04.2 — Publication and rollback

- Зависимости: ATF-TS-04.1, ATF-TS-01.3.
- Требования: [TS-A19](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a19), [TS-A77](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a77), [TS-A108](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a108), [TS-A165](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a165), [TS-A166](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a166), [TS-A167](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a167), [TS-A168](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a168).
- Scope: CAS active pointer, manual acceptance bound to build hash, targeted caches, Safe Mode, journal recovery.
- Ручной критерий: Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 05. Migration

#### ATF-TS-05.1 — Dry-run and reversible migration engine

- Зависимости: ATF-TS-04.2.
- Требования: [TS-A124](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a124), [TS-A138](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a138), [TS-A139](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a139), [TS-A140](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a140), [TS-A141](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a141), [TS-A142](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a142), [TS-A143](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a143).
- Scope: Versioned idempotent migrations, snapshot/digests, separate config rollback/recovery, single shell, legacy adapter map.
- Ручной критерий: Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-05.2 — Transfer six families and resource libraries

- Зависимости: ATF-TS-05.1, ATF-TS-03.3.
- Требования: [TS-A128](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a128), [TS-A129](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a129), [TS-A130](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a130).
- Scope: Seed identity/artwork, exact resource refs and parameters, reviewed compatibility/default; retain source until accept.
- Ручной критерий: All six IDs, styles/assets and old library values retained; no blanket art redraw.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-05.3 — Migration preferences

- Зависимости: ATF-TS-05.2, ATF-TS-01.1.
- Требования: [TS-A131](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a131), [TS-A132](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a132).
- Scope: Migrate saved global and per-family preferences/guest version, preserve raw and fallback; no login overwrite.
- Ручной критерий: Return to prior family restores choices; incompatible fallback preserves originals.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 06. User Appearance

#### ATF-TS-06.1 — Resolver and unified panel

- Зависимости: ATF-TS-05.3, ATF-TS-03.3.
- Требования: [TS-A27](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a27), [TS-A28](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a28), [TS-A29](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a29), [TS-A30](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a30), [TS-A31](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a31), [TS-A136](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a136), [TS-A169](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a169).
- Scope: ATF saved/effective resolver, dependent choice, apply/cancel/reset current+all, guest/account precedence, motion; connect Menu.
- Ручной критерий: Preview cancel persists nothing, account wins, layout unchanged, reduced motion.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-06.2 — Personal and element scoped policies

- Зависимости: ATF-TS-06.1, ATF-TS-02.2.
- Требования: [TS-A03](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a03), [TS-A04](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a04), [TS-A14](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a14), [TS-A15](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a15), [TS-A16](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a16), [TS-A62](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a62), [TS-A63](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a63), [TS-A133](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a133), [TS-A134](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a134).
- Scope: Preserve Appearance rights/presets, viewer override and two modes; AET local/full recipe policy, no game changes.
- Ручной критерий: Purchased cosmetics intact, personal opt-out, local element and full sheet behavior.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-06.3 — Header visual ownership

- Зависимости: ATF-TS-06.1, ATF-TS-05.2.
- Требования: [TS-A05](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a05), [TS-A61](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a61), [TS-A135](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a135).
- Scope: Versioned AFN adapter + Header Appearance Preset; content/publish owned by AFN, ATF registry visual slots.
- Ручной критерий: Common content across families, approved responsive placement, draft/published history survives.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 07. Easy Mode

#### ATF-TS-07.1 — Shared workspace, creation and history

- Зависимости: ATF-TS-04.2, ATF-TS-06.1.
- Требования: [TS-A43](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a43), [TS-A44](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a44), [TS-A45](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a45), [TS-A52](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a52).
- Scope: Shared draft state and Easy mode controls, wizard three modes, undo/redo/coalesced operation, autosave draft only.
- Ручной критерий: Mode switching preserves edits; inherited origin; invalid or stale save feedback.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-07.2 — Material/frame/recipes and catalog selection

- Зависимости: ATF-TS-07.1, ATF-TS-03.1, ATF-TS-02.3.
- Требования: [TS-A46](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a46), [TS-A47](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a47), [TS-A48](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a48), [TS-A49](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a49), [TS-A81](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a81).
- Scope: Repeatable editors, Asset Manager cards/table filters, choose registered component on page.
- Ручной критерий: Reuse shared resource, valid safe geometries, selected actual component.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-07.3 — Playground & Forum Preview

- Зависимости: ATF-TS-07.1, ATF-TS-07.2.
- Требования: [TS-A42](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a42), [TS-A50](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a50), [TS-A51](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a51), [TS-A101](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a101), [TS-A179](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a179), [TS-A180](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a180).
- Scope: Real registered renderer + safe data, responsive/variant/state scenarios, preview isolation, no Trusted JS until configured.
- Ручной критерий: No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 08. Advanced Mode

#### ATF-TS-08.1 — Tokens and inheritance inspector

- Зависимости: ATF-TS-07.3.
- Требования: [TS-A53](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a53), [TS-A54](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a54).
- Scope: Typed Token Manager with dependency/origin, reset; conflict/invalid references.
- Ручной критерий: Origin shown, reset restores parent, cycles block.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-08.2 — Component/Layout/State editors

- Зависимости: ATF-TS-08.1.
- Требования: [TS-A55](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a55), [TS-A56](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a56), [TS-A57](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a57), [TS-A58](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a58), [TS-A59](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a59).
- Scope: Composite slot tree, allowed layout primitives, states and responsive overrides; protected functional markup.
- Ручной критерий: Required state/slot unchanged, grid/full remains, responsive no overlap.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-08.3 — Animation, header/personal policy and diagnostics UI

- Зависимости: ATF-TS-08.2, ATF-TS-06.2, ATF-TS-06.3.
- Требования: [TS-A60](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a60), [TS-A64](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a64).
- Scope: Animation Studio, policy interfaces for existing runtime, Inspector rule diagnosis/accessibility.
- Ручной критерий: Motion honored, missing mandatory resource blocks, contrast/geometry diagnostics.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 09. Expert Mode

#### ATF-TS-09.1 — CSS, SVG and template tools

- Зависимости: ATF-TS-08.3.
- Требования: [TS-A65](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a65), [TS-A66](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a66), [TS-A67](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a67), [TS-A68](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a68), [TS-A72](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a72), [TS-A73](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a73), [TS-A99](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a99), [TS-A103](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a103), [TS-A104](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a104).
- Scope: Local editor, immutable generated vs manual modules, CSS parser/scoping, sanitized SVG and declarative protected templates.
- Ручной критерий: Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-09.2 — Visual extensions and Trusted JS

- Зависимости: ATF-TS-09.1, ATF-TS-07.3.
- Требования: [TS-A69](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a69), [TS-A70](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a70), [TS-A71](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a71), [TS-A100](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a100), [TS-A102](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a102).
- Scope: Managed Effects + explicit Trusted JS digest authorization, separate isolated preview, CSP, revoke/kill switch; fail closed.
- Ручной критерий D-09.1 охватывает отдельное решение о доверии, изоляцию Preview, отзыв и остановку кадра.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-09.3 — Schema editor and conflict inspector

- Зависимости: ATF-TS-09.1, ATF-TS-09.2.
- Требования: [TS-A74](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a74), [TS-A75](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a75), [TS-A76](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a76).
- Scope: Canonical JSON structured editor, bidirectional modes plus manual modules, computed-style conflicts.
- Ручной критерий: Round-trip no loss, invalid schema denied, clear override provenance.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 10. Package Engine

#### ATF-TS-10.1 — Export + manifest/dependency formats

- Зависимости: ATF-TS-04.2, ATF-TS-03.1, ATF-TS-09.1.
- Требования: [TS-A109](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a109), [TS-A110](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a110), [TS-A111](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a111), [TS-A112](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a112), [TS-A113](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a113), [TS-A118](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a118), [TS-A120](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a120).
- Scope: Versioned ZIP package types, standalone/linked, portable IDs/checksums and optional signature; safe exports.
- Ручной критерий: Package with no user/server secrets; integrity and relationship graph verified.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-10.2 — Import wizard and conflict resolver

- Зависимости: ATF-TS-10.1, ATF-TS-09.2.
- Требования: [TS-A114](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a114), [TS-A115](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a115), [TS-A116](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a116), [TS-A117](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a117), [TS-A121](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a121).
- Scope: Quarantine/extract limits, compatible/optional owners, immutable revision mapping, atomic draft registration with recovery.
- Ручной критерий: Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-10.3 — Update, backup and local catalog

- Зависимости: ATF-TS-10.2.
- Требования: [TS-A119](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a119), [TS-A122](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a122), [TS-A123](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a123).
- Scope: Three-way merge, manual CSS/JS conflicts, Studio Backup, local catalog provenance; no marketplace.
- Ручной критерий: Preserve local changes, backup restore staged as approved, no permissions or secret import.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 11. Final Integration

#### ATF-TS-11.1 — Coverage and addon-by-addon rollout

- Зависимости: ATF-TS-05.2, ATF-TS-06.2, ATF-TS-06.3, ATF-TS-08.3.
- Требования: [TS-A41](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a41), [TS-A137](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a137).
- Scope: Apply common role adapters to real pages/modal/AJAX, record coverage and source links, protect specialized/game functions.
- Ручной критерий: Owner manual acceptance per surface; no false percentages.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

#### ATF-TS-11.2 — Retire Legacy only after gates

- Зависимости: ATF-TS-11.1, ATF-TS-10.3.
- Требования: [TS-A146](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a146).
- Scope: Review all consumers/references and approved migration acceptance; targeted remove obsolete paths after owner signoff.
- Ручной критерий: No duplicate visual engine; fallback intact; legacy removal explicitly authorized.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

### Этап 12. Release Acceptance

#### ATF-TS-12.1 — Ручная итоговая приёмка и готовность 1.0

- Зависимости: ATF-TS-11.2.
- Требования: [TS-A145](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a145), [TS-A192](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a192).
- Scope: Owner runs full 15-case migration matrix and 18 release criteria; document limitations, dependency/security prerequisites and actual manual evidence.
- Ручной критерий: All applicable owner checks signed, unresolved blockers prevent READY.
- Результат: целевая реализация/contract + краткий отчёт с затронутыми путями, статусом и ограничениями. Проверка на WARP входит в ATF-TS-12.1.

## 3. Матрица трассируемости (192 решения)

Каждый ID привязан к первичной задаче, специализированным контрактам и ручному критерию. Одна задача может иметь несколько решений, смежные контракты могут дополнять друг друга. Требования не сокращены до этой матрицы: подробный текст каждого ID в Master. Первичные идентификаторы сохранены. Актуальные состояния см. в журнале и §5.

| Design Baseline | Утверждено | Контракт | Задача | Ручная приёмка (группа) |
|---|---|---|---|---|
| [TS-A01](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a01) | Создание семейств: Только администрация | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A02](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a02) | Совместимость пресетов: Строгая фильтрация | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A03](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a03) | Персональное оформление постбитов и профилей: Разрешить оба режима | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A04](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a04) | AdvancedElementTheme: Ограничить постбиты и профили | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A05](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a05) | Содержимое шапки: Общее содержимое, разное оформление | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.3 | Common content across families, approved responsive placement, draft/published history survives. |
| [TS-A06](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a06) | Встроенные семейства: Редактировать только через создание копии | [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A07](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a07) | Владение визуальной системой: ATF — единый владелец общих визуальных компонентов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-00.1 | Подтверждённые source map/пробелы, no fake coverage. |
| [TS-A08](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a08) | Структура семейства: Полноценная конфигурационная сущность | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A09](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a09) | Типы семейств: System Family и Custom Family | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A10](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a10) | Создание новых семейств: С нуля, наследование и полное клонирование | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A11](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a11) | Дизайн-токены: Четырёхуровневая система токенов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A12](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a12) | Материалы и палитры: Разделить материалы, акценты, поверхности и семантические цвета | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A13](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a13) | Приоритеты оформления: Утвердить предложенную иерархию с ограниченными областями | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A14](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a14) | Просмотр персонального оформления: Пользователь может отключить чужое оформление | [Components](ATF_COMPONENT_CONTRACTS.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A15](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a15) | Персональные шаблоны: Шаблоны в ATF, пользовательские настройки в AdvancedAppearance | [Components](ATF_COMPONENT_CONTRACTS.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A16](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a16) | AdvancedElementTheme: Локальные акценты в постбитах и профилях, полное оформление игровых листов | [Components](ATF_COMPONENT_CONTRACTS.md), [Migration](ATF_MIGRATION_PLAN.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A17](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a17) | Хранение: Гибридная модель: файлы и БД | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A18](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a18) | Подготовка ресурсов: Предварительная компиляция и кеширование | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-04.1 | Same inputs deterministic behavior/manifest (manual review), invalid graph leaves public unchanged. |
| [TS-A19](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a19) | Публикация: Версионирование, черновики, предпросмотр и откат | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A20](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a20) | Библиотека ресурсов: Общая библиотека с отношениями многие-ко-многим | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A21](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a21) | Совместимость: Compatible / Incompatible / Unreviewed | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A22](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a22) | Палитры: Общие пресеты с переопределениями по семействам | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A23](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a23) | Фоны: Совместимость с семейством, рекомендации по палитре | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A24](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a24) | Шапки: Header Appearance Preset в ATF, контент в AFN | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A25](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a25) | Настройки по умолчанию: Обязательный совместимый комплект | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A26](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a26) | Fallback: Безопасный fallback с сохранением первоначального выбора | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A27](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a27) | Пользовательские настройки: Запоминать параметры каждого семейства | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A28](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a28) | Панель оформления: Единая панель с зависимым выбором ресурсов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A29](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a29) | Предпросмотр: Предпросмотр, применение и отмена | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A30](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a30) | Гостевые настройки: Локальное хранение, синхронизация аккаунта через БД | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A31](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a31) | Анимации: Полный, умеренный и минимальный режимы | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A32](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a32) | Реестр компонентов: Единый ATF Component Registry | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A33](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a33) | Каталог: Единый расширяемый каталог компонентов | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A34](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a34) | Переиспользование: Один компонент для множества интерфейсов | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A35](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a35) | Варианты компонентов: Стандартизированные варианты и размеры | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A36](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a36) | Состояния: Обязательный контракт состояний с наследованием | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A37](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a37) | Шаблоны: Primitive / Composite / Layout | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A38](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a38) | Рамки: Обязательный контракт геометрии и безопасной области | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.3 | Ровные стыки, no overlay controls, manual zoom/DPR and multiple sizes. |
| [TS-A39](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a39) | Визуальные слои: Единая локальная иерархия слоёв | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.3 | Ровные стыки, no overlay controls, manual zoom/DPR and multiple sizes. |
| [TS-A40](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a40) | Интеграция аддонов: Общие компоненты, расширения и временные адаптеры | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A41](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a41) | Диагностика: Component Coverage и диагностика контрактов | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-11.1 | Owner manual acceptance per surface; no false percentages. |
| [TS-A42](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a42) | Демонстрационная площадка: Встроенный Component Playground | [Components](ATF_COMPONENT_CONTRACTS.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A43](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a43) | Рабочее пространство: Единый редактор с тремя режимами | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.1 | Mode switching preserves edits; inherited origin; invalid or stale save feedback. |
| [TS-A44](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a44) | Создание семейства: Три способа создания, наследование фиксированной ревизии | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.1 | Mode switching preserves edits; inherited origin; invalid or stale save feedback. |
| [TS-A45](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a45) | Глобальные настройки: Полноценный визуальный редактор глобальных параметров | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.1 | Mode switching preserves edits; inherited origin; invalid or stale save feedback. |
| [TS-A46](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a46) | Материалы: Переиспользуемый Material Editor | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.2 | Reuse shared resource, valid safe geometries, selected actual component. |
| [TS-A47](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a47) | Рамки: Модульный Frame Builder с независимыми элементами | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.2 | Reuse shared resource, valid safe geometries, selected actual component. |
| [TS-A48](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a48) | Визуальные рецепты: Переиспользуемые Visual Recipes | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.2 | Reuse shared resource, valid safe geometries, selected actual component. |
| [TS-A49](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a49) | Инспектор: Выбор зарегистрированных компонентов на странице | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.2 | Reuse shared resource, valid safe geometries, selected actual component. |
| [TS-A50](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a50) | Предпросмотр: Playground и изолированный Forum Preview | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A51](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a51) | Адаптивность: Контрольные размеры и произвольный viewport | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A52](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a52) | История: Undo / Redo, автосохранение черновиков и ревизии | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.1 | Mode switching preserves edits; inherited origin; invalid or stale save feedback. |
| [TS-A53](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a53) | Токены: Типизированный Token Manager с зависимостями | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.1 | Origin shown, reset restores parent, cycles block. |
| [TS-A54](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a54) | Наследование: Инспектор происхождения и восстановление наследования | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.1 | Origin shown, reset restores parent, cycles block. |
| [TS-A55](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a55) | Компоненты: Редактор параметров по контракту компонента | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.2 | Required state/slot unchanged, grid/full remains, responsive no overlap. |
| [TS-A56](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a56) | Составные компоненты: Дерево зарегистрированных слотов | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.2 | Required state/slot unchanged, grid/full remains, responsive no overlap. |
| [TS-A57](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a57) | Компоновка: Ограниченные layout-примитивы | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.2 | Required state/slot unchanged, grid/full remains, responsive no overlap. |
| [TS-A58](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a58) | Состояния: Независимое редактирование допустимых состояний | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.2 | Required state/slot unchanged, grid/full remains, responsive no overlap. |
| [TS-A59](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a59) | Адаптивные правила: Viewport, container queries и частичные переопределения | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.2 | Required state/slot unchanged, grid/full remains, responsive no overlap. |
| [TS-A60](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a60) | Анимации: Animation Studio с контролем производительности | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.3 | Motion honored, missing mandatory resource blocks, contrast/geometry diagnostics. |
| [TS-A61](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a61) | Шапка: Визуальные шаблоны ATF с общим контентом AFN | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.3 | Common content across families, approved responsive placement, draft/published history survives. |
| [TS-A62](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a62) | Персональные шаблоны: Adaptive и Personal с разрешёнными настройками | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A63](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a63) | Стихии: Политики стихий по семействам и областям | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A64](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a64) | Диагностика: Visual Inspector с проверкой контрактов и доступности | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-08.3 | Motion honored, missing mandatory resource blocks, contrast/geometry diagnostics. |
| [TS-A65](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a65) | Expert Mode: CSS, JS, SVG, шаблоны, токены и manifest | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A66](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a66) | Стили: Разделение генерируемых стилей и ручных расширений | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A67](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a67) | CSS Editor: Локальный редактор кода и CSS-модули | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A68](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a68) | CSS Scope: Ограничение области семейства и анализ CSS | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A69](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a69) | JavaScript API: ATF Visual API для расширений | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.2, D-09.1 | Проверяемые вызовы Visual API на тестовой разметке. |
| [TS-A70](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a70) | Политика JavaScript: Managed Effects и отдельно разрешаемый Trusted JS | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.2, D-09.1 | Изолированный Preview, явный допуск Runtime, отзыв доверия и очистка при остановке. |
| [TS-A71](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a71) | Жизненный цикл: Управляемый lifecycle визуальных расширений | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.2, D-09.1 | Остановка, повторный запуск и удаление временного кадра. |
| [TS-A72](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a72) | SVG: Редактор, загрузка, метаданные и обязательная очистка | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A73](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a73) | Шаблоны: Декларативные шаблоны и безопасная декоративная разметка | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A74](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a74) | Конфигурация: Редактор исходной конфигурации с проверкой схемы | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.3 | Round-trip no loss, invalid schema denied, clear override provenance. |
| [TS-A75](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a75) | Синхронизация: Общая структурированная конфигурация и отдельные CSS/JS | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.3 | Round-trip no loss, invalid schema denied, clear override provenance. |
| [TS-A76](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a76) | Конфликты: Диагностика ручных переопределений и computed styles | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.3 | Round-trip no loss, invalid schema denied, clear override provenance. |
| [TS-A77](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a77) | Публикация: Валидация, компиляция, ручная приёмка и Safe Mode | [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A78](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a78) | Библиотека: Единая ATF Asset Library с разграничением владения | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A79](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a79) | Классификация: Атомарные и составные ресурсы | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A80](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a80) | Метаданные: Обязательный паспорт ресурса | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A81](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a81) | Asset Manager: Единый каталог с карточками, таблицей и фильтрами | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-07.2 | Reuse shared resource, valid safe geometries, selected actual component. |
| [TS-A82](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a82) | Коллекции: Логические коллекции многие-ко-многим | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A83](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a83) | Совместимость: Техническая и художественная совместимость | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.3 | Unreviewed hidden; shared palette and scoped overrides; default/fallback preserve preference. |
| [TS-A84](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a84) | Зависимости: Граф зависимостей и обратные ссылки | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A85](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a85) | Ревизии ресурсов: Фиксированные ревизии в опубликованных темах | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A86](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a86) | Жизненный цикл: Статусы ресурсов и защита системных оригиналов | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A87](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a87) | Хранилище: Дедупликация по SHA-256 | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A88](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a88) | Изображения: Оригиналы и оптимизированные производные | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.2 | Invalid upload denied, only verified public derivative; no expensive public request. |
| [TS-A89](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a89) | Шрифты: Локальная библиотека шрифтов с языковыми проверками | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.2 | Invalid upload denied, only verified public derivative; no expensive public request. |
| [TS-A90](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a90) | Иконки: Семантические роли и тематические варианты | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A91](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a91) | Геометрия: Обязательный контракт геометрии и стыковки | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.3 | Ровные стыки, no overlay controls, manual zoom/DPR and multiple sizes. |
| [TS-A92](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a92) | Инспектор ресурсов: Специализированные просмотрщики и ручная проверка | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.2 | Invalid upload denied, only verified public derivative; no expensive public request. |
| [TS-A93](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a93) | Очистка: Безопасное удаление с учётом зависимостей | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-03.1 | Same blob reused, immutable ref remains, system original protected, delete with reference denied. |
| [TS-A94](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a94) | Разрешения: Детализированные административные разрешения | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A95](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a95) | Профили доступа: Настраиваемые наборы административных разрешений | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A96](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a96) | Серверная защита: Обязательная серверная проверка всех операций | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A97](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a97) | Загрузка файлов: Изолированная загрузка, проверка и очистка | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-03.2 | Invalid upload denied, only verified public derivative; no expensive public request. |
| [TS-A98](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a98) | SVG Security: Разрешительный список и уникализация ID | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-03.2 | Invalid upload denied, only verified public derivative; no expensive public request. |
| [TS-A99](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a99) | CSS Security: Анализ CSS, локальные ресурсы и ограничение области | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A100](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a100) | Trusted JS: Доверие к конкретной ревизии и контрольной сумме | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.2, D-09.1 | Явное доверие точной сборке и отказ в выдаче после отзыва. |
| [TS-A101](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a101) | Предпросмотр: Три уровня с изоляцией Trusted JS | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A102](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a102) | CSP: Поэтапная интеграция без ослабления политики | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.2, D-09.1 | CSP разрешает кадру скрипты поставки по хешам и ограничивает загрузку ресурсов. |
| [TS-A103](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a103) | Шаблоны: Безопасные декларативные шаблоны | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A104](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a104) | Компоненты: Классификация критичности и защищённые контракты | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-09.1 | Unsafe CSS/SVG/template denied, generated source read-only, no hidden critical control. |
| [TS-A105](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a105) | Бюджеты: Конфигурируемые лимиты ресурсов и обработки | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A106](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a106) | Аудит: Отдельный журнал административных действий | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A107](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a107) | Конкурентность: Оптимистическая блокировка черновиков | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A108](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a108) | Восстановление: Три уровня Safe Mode и аварийный флаг | [Security](ATF_SECURITY_ARCHITECTURE.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A109](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a109) | Формат пакета: ZIP-контейнер .atftheme с манифестом | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A110](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a110) | Типы пакетов: Единый формат для семейств и наборов ресурсов | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A111](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a111) | Манифест: Версионированный манифест требований и возможностей | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A112](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a112) | Экспорт: Standalone и Linked | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A113](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a113) | Мастер экспорта: Выбор состава и автоматический анализ зависимостей | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A114](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a114) | Мастер импорта: Проверка, план, черновик и отдельная публикация | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.2 | Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched. |
| [TS-A115](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a115) | Совместимость пакетов: Многоуровневая проверка и опциональные зависимости | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.2 | Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched. |
| [TS-A116](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a116) | Конфликты: Управляемое разрешение конфликтов без перезаписи системных ресурсов | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.2 | Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched. |
| [TS-A117](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a117) | Архивы: Строгая проверка безопасной распаковки | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.2 | Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched. |
| [TS-A118](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a118) | Подписи: Контрольные суммы и необязательные подписи | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A119](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a119) | Обновления: Three-way Merge структурированных конфигураций | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.3 | Preserve local changes, backup restore staged as approved, no permissions or secret import. |
| [TS-A120](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a120) | Переносимость: Независимые идентификаторы без данных установки | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.1 | Package with no user/server secrets; integrity and relationship graph verified. |
| [TS-A121](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a121) | Атомарность: Журнал импорта и восстановление после сбоев | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.2 | Conflicts/system clone, missing optional inactive, Trusted JS disabled, interruption leaves active untouched. |
| [TS-A122](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a122) | Резервное копирование: Отдельный Studio Backup | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.3 | Preserve local changes, backup restore staged as approved, no permissions or secret import. |
| [TS-A123](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a123) | Каталог пакетов: Локальный каталог с возможностью расширения | [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-10.3 | Preserve local changes, backup restore staged as approved, no permissions or secret import. |
| [TS-A124](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a124) | Стратегия перехода: Постепенная миграция Strangler Fig | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A125](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a125) | Ответственность аддонов: ATF владеет визуальной системой, аддоны — функциональностью | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-00.1 | Подтверждённые source map/пробелы, no fake coverage. |
| [TS-A126](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a126) | Инвентаризация: Полная карта компонентов на основе существующих аудитов | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-00.1 | Подтверждённые source map/пробелы, no fake coverage. |
| [TS-A127](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a127) | Классификация стилей: Разделение визуальных, специализированных, функциональных и устаревших стилей | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-00.1 | Подтверждённые source map/пробелы, no fake coverage. |
| [TS-A128](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a128) | Семейства: Миграция шести существующих System Family | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.2 | All six IDs, styles/assets and old library values retained; no blanket art redraw. |
| [TS-A129](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a129) | Палитры: Сохранение пресетов и утверждение совместимости | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.2 | All six IDs, styles/assets and old library values retained; no blanket art redraw. |
| [TS-A130](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a130) | Фоны и шапки: Перенос ресурсов и параметров без дублирования | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.2 | All six IDs, styles/assets and old library values retained; no blanket art redraw. |
| [TS-A131](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a131) | Настройки пользователей: Сохранение предпочтений и безопасный fallback | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.3 | Return to prior family restores choices; incompatible fallback preserves originals. |
| [TS-A132](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a132) | Гости: Версионированная миграция локальных настроек | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.3 | Return to prior family restores choices; incompatible fallback preserves originals. |
| [TS-A133](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a133) | AdvancedAppearance: Сохранение косметики и перенос шаблонов в ATF | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A134](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a134) | AdvancedElementTheme: Локальные политики и визуальные рецепты ATF | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.2 | Purchased cosmetics intact, personal opt-out, local element and full sheet behavior. |
| [TS-A135](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a135) | AdvancedFastNews: Единый контент AFN и визуальный рендерер ATF | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.3 | Common content across families, approved responsive placement, draft/published history survives. |
| [TS-A136](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a136) | AdvancedMenu: Панель управления едиными ATF Preferences | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A137](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a137) | Игровые аддоны: Миграция по переиспользуемым компонентам | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-11.1 | Owner manual acceptance per surface; no false percentages. |
| [TS-A138](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a138) | MyBB: Одна функциональная оболочка и множество семейств ATF | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A139](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a139) | Адаптеры: Временные адаптеры без независимого рендеринга | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A140](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a140) | Миграции: Версионированные повторно безопасные миграции | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A141](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a141) | Dry Run: Предварительный анализ без изменения данных | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A142](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a142) | Резервирование: Снимок затрагиваемых данных и ресурсов | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A143](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a143) | Откат миграции: Configuration Rollback и Migration Recovery | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-05.1 | Dry run no changes; repeated lifecycle no dupes; interrupted migration recoverable. |
| [TS-A144](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a144) | Покрытие: Component Coverage со статусами интеграции | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-00.1 | Подтверждённые source map/пробелы, no fake coverage. |
| [TS-A145](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a145) | Приёмка: Ручная функциональная и визуальная приёмка | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-12.1 | All applicable owner checks signed, unresolved blockers prevent READY. |
| [TS-A146](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a146) | Legacy: Удаление после завершения миграции и приёмки | [Migration](ATF_MIGRATION_PLAN.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-11.2 | No duplicate visual engine; fallback intact; legacy removal explicitly authorized. |
| [TS-A147](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a147) | Архитектура: Модульный монолит внутри ATF | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A148](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a148) | Studio / Runtime: Независимые контуры редактора и исполнения | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A149](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a149) | Стек: PHP, MySQL, модульный JS и локальные ресурсы | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A150](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a150) | Файлы: Модульная структура исходников и отдельное хранилище | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A151](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a151) | PHP: Presentation / Application / Domain / Infrastructure | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A152](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a152) | База данных: Связанные сущности и переиспользование существующих таблиц | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A153](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a153) | Идентификаторы: Internal ID, Portable ID и Slug | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A154](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a154) | Конфигурация: Декларативная JSON-конфигурация семейства | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.1 | Создать draft/clone/inherit, переименовать без потери ID; System edit denied; отсутствует влияние на public. |
| [TS-A155](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a155) | Схемы: Независимое версионирование контрактов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A156](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a156) | Наследование: Предварительное разрешение при компиляции | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A157](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a157) | Token Resolver: Типизированные токены с ограниченными переопределениями | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A158](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a158) | CSS Compiler: Детерминированная компиляция | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.1 | Same inputs deterministic behavior/manifest (manual review), invalid graph leaves public unchanged. |
| [TS-A159](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a159) | Cascade Layers: Управляемые слои с миграцией Legacy CSS | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.1 | Палитра изменяет акцент, не материалы/HP; cycle invalid, origin/resets correct. |
| [TS-A160](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a160) | Component Registry: Декларативные версионированные контракты | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A161](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a161) | Renderer: Единый контракт серверного и клиентского представления | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.2 | Primitive и composite на full/AJAX; mandatory slots protected, disabled addon inactive. |
| [TS-A162](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a162) | Frame Renderer: Геометрия, материалы, декорации и безопасные области | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.3 | Ровные стыки, no overlay controls, manual zoom/DPR and multiple sizes. |
| [TS-A163](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a163) | Asset Loader: Загрузка только необходимых ресурсов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A164](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a164) | Сборки: Неизменяемые сборки семейств | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.1 | Same inputs deterministic behavior/manifest (manual review), invalid graph leaves public unchanged. |
| [TS-A165](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a165) | Публикация: Валидация, компиляция, приёмка и активация | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A166](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a166) | Ревизии: Атомарное переключение подготовленных сборок | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A167](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a167) | Кеширование: Многоуровневый кеш без обязательного Redis | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A168](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a168) | Инвалидация: Точечное обновление кеша | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-04.2 | Failed/stale build never activates; rollback previous immutable build; extensions off/base independent of studio. |
| [TS-A169](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a169) | Preferences: Раздельные сохранённые и эффективные настройки | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-06.1 | Preview cancel persists nothing, account wins, layout unchanged, reduced motion. |
| [TS-A170](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a170) | PHP API: Стабильные публичные контракты ATF | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A171](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a171) | Visual API: Управляемый клиентский API | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A172](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a172) | Studio API: Версионированные административные обработчики | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A173](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a173) | События: Типизированные события подсистем | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A174](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a174) | Lifecycle: Управляемый жизненный цикл компонентов | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A175](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a175) | Фоновые операции: Штатные задачи MyBB и AdvancedFunctionality | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A176](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a176) | Очередь: Управляемая очередь с ограничением параллельности | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A177](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a177) | Хранилище: Раздельные private, public и temporary области | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A178](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a178) | Согласованность: Журналируемые операции БД и файловой системы | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A179](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a179) | Изоляция JavaScript Preview по D-09.1 | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A180](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a180) | Forum Preview: Реальные компоненты с безопасными данными | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-07.3 | No production writes; viewports/context and dynamic examples; opaque sandbox and bounded operations under D-09.1. |
| [TS-A181](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a181) | Диагностика: Единый диагностический центр и коды ошибок | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A182](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a182) | Мониторинг: Лёгкие метрики по запросу | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A183](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a183) | Runtime: Запрет тяжёлой подготовки ресурсов на запросах форума | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A184](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a184) | Адаптивность: Viewport и container queries | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A185](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a185) | Доступность: Ориентация на WCAG 2.2 AA | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A186](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a186) | Локализация: Штатная языковая инфраструктура | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-02.4 | Only active family resources, modal closes effects, no duplicate listeners, keyboard/focus, RU/EN. |
| [TS-A187](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a187) | Зависимости: Минимальные локальные зависимости | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A188](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a188) | Lifecycle аддона: Штатная установка, обновление и сохранение данных | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A189](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a189) | AFE: Независимость от Rust-ядра с возможностью расширения | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | ATF-TS-00.2 | Подписанные решения; при блокере не начинать соответствующую задачу. |
| [TS-A190](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a190) | Feature Flags: Управляемое включение подсистем | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-01.2 | Unauthorized mutation denied; disable Studio не выключает existing Runtime. |
| [TS-A191](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a191) | Fallback: Многоуровневое локальное восстановление с диагностикой | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Security](ATF_SECURITY_ARCHITECTURE.md) | ATF-TS-01.3 | Прерванная операция восстанавливается, non-executable dirs, diagnostic ID, old config survives. |
| [TS-A192](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a192) | Готовность 1.0: Полноценная визуальная система с тремя режимами и миграцией | [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [Migration](ATF_MIGRATION_PLAN.md) | ATF-TS-12.1 | All applicable owner checks signed, unresolved blockers prevent READY. |

## 4. Release gates — 18 обязательных критериев TS-A192

- [ ] Шесть System Family переведены на новую архитектуру.
- [ ] Custom Family создаётся с нуля, клонированием и наследованием.
- [ ] Единая Asset Library и матрица совместимости.
- [ ] Зависимый выбор family/palette/background/header.
- [ ] Easy Mode.
- [ ] Advanced Mode.
- [ ] Безопасный Expert Mode. Trusted JavaScript имеет отдельный допуск D-09 и собственный статус.
- [ ] Frame Builder и Material Editor.
- [ ] Token Manager и Component Registry.
- [ ] Adaptive / Personal оформление.
- [ ] AFN, AdvancedAppearance, AdvancedElementTheme интегрированы без потерь ownership/данных.
- [ ] Общие компоненты игровых аддонов мигрированы.
- [ ] Component Playground и Forum Preview.
- [ ] Версионирование, публикация и откат.
- [ ] Импорт/экспорт .atftheme.
- [ ] ACP permissions и secure storage.
- [ ] Safe Mode и восстановление.
- [ ] Ручная приёмка в production-compatible окружении.

Не обязательны 1.0: marketplace, cloud sync, real-time collaboration, automatic generation of themes. При не закрытом security gate Trusted JS не активируется; нельзя называть весь 1.0 READY, если утвержденные release criteria не закрыты. Протокол итоговой приёмки: commit/build hash, scope, environment, permissions, семейство/viewport/context, actual outcomes, owner decision, blockers and next action.

Решение владельца по 03.2. SVG-санитайзер согласован, расширенная диагностика WOFF2 опциональна. Источник шрифтов AF_LocalFonts, права через ACP MyBB. Актуальные ограничения и реализация описаны в [отчёте](reports/03.2-svg.md).


## 5. Studio Completion

[Сверка базы main](ATF_IMPLEMENTATION_PROGRESS.md#atf-ts-complete-00--сверка-main-и-утверждённой-спецификации) · [D11](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d11--хранение-ресурсов-и-выдача) · [Итоговая приёмка](ATF_MANUAL_ACCEPTANCE_PLAN.md#24-итоговая-приёмка-studio-completion).

В таблице номера зависимостей обозначают задачи с префиксом `ATF-TS-COMPLETE-`. Колонка «Этапы» ссылается на исторические номера §2 и через матрицу §3 сохраняет трассировку каждого TS-A. Если прежний этап указан в нескольких строках, их границы определяются результатами и критериями в соответствующих строках. Входная база для реализации — COMPLETE-00. Номера и границы 01–16 закреплены этой программой.

| Задача | Зависимости | Этапы §2 | Результат и проверка завершения |
|---|---|---|---|
| ATF-TS-COMPLETE-00 · Синхронизация | main после RECOVERY-08 | 00.1–00.2 | Сверка действующих путей с Master, Architecture, UI и всеми Release Gates. D11, границы состояний, перенос остатков и единая очередь. |
| ATF-TS-COMPLETE-01 · D11 и файловый менеджер ACP | 00 | 01.2–01.3, 03.1–03.2, 07.2 | Storage, закрытая БД и физические папки настроенного uploads. Вход из библиотеки, загрузка через Media, ревизии Catalog, операции с файлами и сверка, ACL и восстановление. Исправление SC00-01. Штатная публичная активация артефактов остаётся в 02. |
| ATF-TS-COMPLETE-02 · Сборка, публикация и Runtime | 01 | 01.1–01.3, 02.4, 04.1–04.2 | Из ACP собрать, осмотреть точный артефакт, подтвердить hash, опубликовать, переключить Runtime и откатить. Проверить CAS указателя, отзыв/недоступность, прежнюю проверенную сборку и Safe Mode. Опубликовать семейство скрытым для выбора. Отдельное разрешённое действие меняет доступность без повторной сборки. Повреждение, гонка и прерванное переключение сохраняют рабочий Runtime. Закрывает 08.8. |
| ATF-TS-COMPLETE-03 · Семейства, миграция и версии | 02 | 01.1, 03.3, 05.1–05.3, 06.1, 07.1 | Аддитивно подготовить, проверить и опубликовать шесть системных семейств через Studio. Сохранить оригиналы, черновики, предпочтения и восстановление Legacy. Каталог с визуальным превью, отдельной историей, созданием с нуля, копированием, наследованием, архивом и удалением пользовательских семейств. Назначать семейство по умолчанию среди опубликованных и доступных. Совместимость проверяется по семейству и точной ревизии. |
| ATF-TS-COMPLETE-04 · Семейства, зависимые ресурсы и пользовательское оформление | 01–03 | 03.1–03.3, 05.3, 07.2 | Назначения точных ревизий из библиотеки и обратное управление семействами из пресета или фона. Отдельные техническая и художественная совместимость, разрешение выбора, порядок и defaults. Панель AdvancedMenu сначала выбирает опубликованное доступное семейство, затем его варианты. Проверить применение, гостя, аккаунт, смену доступности, возврат и хранение предпочтений. Общие паспорт, роли, история и использование остаются в Asset Library и уточняются в профильных задачах. |
| ATF-TS-COMPLETE-05 · Единая Asset Library | 01, 04 | 03.1–03.3, 07.2 | Единый каталог по реестру типов, совместимые ревизии, варианты карт и таблиц, поиск и сортировка, коллекции, теги и карточка ресурса. Ссылки на владельцев пресетов, фонов и шрифтов. Выбор из семейства и компонента с возвратом, интеграция с File Manager и проверка удаления с учётом зависимостей. |
| ATF-TS-COMPLETE-06 · SVG Studio и библиотека декоративных элементов | 03–05 | 02.1–02.2, 03.2, 07.2, 08.1–08.2, 09.1 | Загрузка и вставка SVG через Media и SvgInspector, отчёт о проверке, безопасная производная, замена ревизии, роли и сохраняемые параметры размещения. Проверить границы, выступ и пересечение с содержимым в реальном компоненте. Использовать точную ревизию в нескольких рамках и опубликовать проверенные ссылки через Runtime. |
| ATF-TS-COMPLETE-07 · Модульный Frame Builder | 06 | 02.3, 07.2, 08.2 | Собирать рамку из модульных углов, кромок, стыков, декора и слоёв через Geometry/Renderer. Визуальные поля геометрии, материалов, масштабирования и safe area и живой предпросмотр, измерения нескольких размеров, сохранение рецепта, откат, назначение по роли и конкретному разрешённому экземпляру через 10. Проверить стыки, размер, кликабельность и Runtime для категории, карточки, шапки, навигации и постбита. Закрывает геометрию 08.5. |
| ATF-TS-COMPLETE-08 · Material Editor | 06, 07 | 02.1, 02.3, 07.2 | Визуально редактировать материал, слои, заливки, градиенты, текстуры, контраст, наследование и токены. Использовать общий контракт материала при создании рецепта, назначении семейству/компоненту и компиляции. Проверить предпросмотр разных фонов и размеров, сохранение/переоткрытие, замену/возврат, отсутствие изменений других потребителей закреплённой ревизии. Материал поставлен в 0.49.34. Проверки и открытая приёмка отражены в журнале. |
| ATF-TS-COMPLETE-09 · Animation Studio | 06 | 02.4, 08.3, 09.2 | Управляемые эффекты с совместимыми целями, параметрами, триггерами, бюджетом, start/pause/replay, сохранением и повторным открытием. Проверить нативный компонент и Playground, смену сценария, cleanup AJAX/unmount, Full/Moderate/Minimal и reduced motion. Сценарий замены или отключения эффекта доступен в Preview и Runtime. Закрывает 08.6. Результат 0.49.35 и проверки зафиксированы в журнале. |
| ATF-TS-COMPLETE-10 · Редакторы политик и оформление форумов | 03, 06, 07, 08, 09 | 06.2–06.3, 08.3 | Визуальные семейные политики Adaptive/Personal, Elements, Header Appearance, motion и разрешённых ограничений. Редактировать категорию и конкретный форум с явным наследованием и сбросом, сохраняя данные владельцев. Локальные назначаемые ID остаются в ATF текущей установки. Для пакета действует явное сопоставление на импорте в 13-PACKAGES. Проверить приоритеты Preview/Runtime и fallback интеграций. Закрывает 08.7 и назначение экземплярам из 08.5. Результат 0.49.36 и проверки зафиксированы в журнале. |
| ATF-TS-COMPLETE-11 · Оформление категорий и отдельных форумов | 03, 05–10 | 06.3, 08.5, 10.2 | Семейные правила категорий и форумов поверх базовых стилей компонентов. Разрешить перенос прежних фонов через D11, копирование, восстановление наследования и сравнение плиточного, полноширинного, мобильного вида и страницы форума. При импорте сопоставлять области по выбору администратора. |
| ATF-TS-COMPLETE-12 · Workspace и Preview | 03, 05–11 | 07.1–07.3, 08.1–08.3 | Общий черновик, интерактивный выбор и совокупный кандидат, undo/redo, сохранение, переоткрытие и видимый CAS. Подтвердить 08.1–08.2: паритет штатной геометрии, живой zoom, клавиатура, фокус/нативный color picker, RU/EN, положения инспектора/прокрутки, поздние ответы, разные режимы и реальные контракты поверхностей. Подключить профильные редакторы и штатные сценарии. Исправить переполнение плиток с модульными рамками и изолировать сбой загрузки старой ревизии с корреляцией по диагностическому ID. Подтвердить ограничения отключённых провайдеров. |
| ATF-TS-COMPLETE-13 · Три режима редактирования | 05–12 | 07.1–07.3, 08.1–08.3, 09.1–09.3 | Общий Workspace и черновик. Easy показывает ресурсы, варианты, цвет, типографику, материалы, рамки, эффекты и основные размеры. Advanced добавляет профильные визуальные редакторы, адаптивные правила и политики. Expert открывает управляемый CSS, исходники и Decor Markup, техническую геометрию, контракты и каскад. Trusted JavaScript имеет отдельные разрешения и допуск D-09. Здесь проверяются безопасные инструменты из прежней строки COMPLETE-12-EXPERT. |
| ATF-TS-COMPLETE-13-PACKAGES · Пакеты и backup | 02, 04, 05, 10, 11, 12, 13 | 10.1–10.3 | Перенести Standalone/Linked, закреплённые зависимости, лицензии/доступные шрифты и поставщиков, аудит подписи, конфликты и merge, черновик после импорта, backup/restore и откат. Проверить конфликты обновления уже установленного пакета с форумными назначениями. Первый импорт с явным сопоставлением входит в COMPLETE-11. Проверить отказ без зависимостей, частичный сбой, повтор, неизменность публикации и запрет автоматического доверия импортированному коду. Неизвестные потребители блокируют разрушительную очистку. |
| ATF-TS-COMPLETE-14 · Нормализация интерфейса ACP (UI) | 05–13 | 07.1–09.3, 11.1 | Общие элементы AF ACP, локализованные состояния и отдельные технические сведения. Проверить ширину, фокус, сохранение и ошибки, пустую и большую библиотеку. Проверки 0.49.40 отражены в журнале. |
| ATF-TS-COMPLETE-14 · Миграция и интеграции | 02, 03, 10, 11, 13-PACKAGES | 05.1–05.3, 06.1–06.3, 11.1–11.2 | Итоговая проверка Dry Run, переноса системных семейств из 03, Legacy-вариантов, пользовательских предпочтений и связей. Проверить реальные AFN, Menu, AdvancedAppearance, AET, Editor и игровые поверхности по Coverage, включая Ajax и отсутствие владельца. Сопоставить исключения, подтвердить обратимость и сохранность Legacy. Удаление Legacy требует отдельного решения по прежнему 11.2. |
| ATF-TS-COMPLETE-15 · Интеграции, пакеты и переносимость | 01–14, 13-PACKAGES | 02.4, 04.2, 10.1–10.3, 11.1, 12.1 | Сверить точки входа ACP, очереди и форума, перенос полного семейства, безопасный импорт, обновление и восстановление. Проверить условия gates 1–17, ограниченные ресурсы VPS и отсутствие тяжёлой работы в публичном запросе. Исправления 0.49.41, выполненные проверки и открытые проверки целевого стека зафиксированы в журнале. |
| ATF-TS-COMPLETE-16 · D11, регрессия и выпуск | 15, AFM-MENU-FIX-01 | D11, 11.2, 12.1 | Подтвердить перенос файлов, восстановление и режимы выдачи. Прогнать Studio и AdvancedMenu на установленном MyBB, устранить обнаруженные дефекты и заполнить матрицу. Владелец принимает поставку на production-совместимой среде с точным commit/build и отдельно фиксирует допуск Runtime, Legacy, Trusted JS и результаты отката. Статус OWNER_ACCEPTANCE_PENDING применяется после завершения реализации и доступных проверок. |

SVG Studio поставлен в COMPLETE-06. В COMPLETE-07 добавлены визуальная сборка, сохранение композиции в Asset Library и применение проверенной адаптивной геометрии в Runtime. Назначения конкретным экземплярам относятся к COMPLETE-10. Совместимость и ограничения проверки зафиксированы в журнале.

### Связь Release Gates с очередью

Нумерация соответствует 18 строкам §4. Сценарии и критерии PASS/FAIL хранятся в существующем [плане приёмки](ATF_MANUAL_ACCEPTANCE_PLAN.md#18-трассировка-к-ts-a145-и-ts-a192).

| Gate | Доказательство готовит COMPLETE |
|---|---|
| 1 | 14 |
| 2 | 03, 11 |
| 3 | 03–06 |
| 4 | 03, 10 |
| 5 | 07–08, 11 |
| 6 | 06, 09–11 |
| 7 | 12–13 |
| 8 | 07–08 |
| 9 | 06, 11 |
| 10 | 03, 10, 14 |
| 11 | 10, 14 |
| 12 | 14 |
| 13 | 09, 11, 14 |
| 14 | 01–02 |
| 15 | 13-PACKAGES |
| 16 | 01, 04–05, 12, 15 |
| 17 | 02, 13-PACKAGES, 14–15 |
| 18 | 16 |

COMPLETE-15 сводит доказательства по gates 1–17. Для ATF 0.49.42 с AdvancedMenu 1.0.5 и Advanced Alerts and Mentions 1.1.4 результаты D11 и COMPLETE-16 приведены в [журнале реализации](ATF_IMPLEMENTATION_PROGRESS.md#complete-16--матрица-итоговой-поставки). Статус поставки — `OWNER_ACCEPTANCE_PENDING`. Порядок итоговой проверки на WARP приведён в [плане приёмки](ATF_MANUAL_ACCEPTANCE_PLAN.md#24-итоговая-приёмка-studio-completion). Для Trusted JavaScript используются доказательства D-09 и отдельное решение владельца.

## ATF-TS-D09-COMPLETE-01

D-09.1 заменяет обязательный выделенный origin встроенным ограниченным Preview. Публикация остаётся отдельным разрешением. [Архитектура безопасности](ATF_SECURITY_ARCHITECTURE.md#d-091--изоляция-javascript-preview).
