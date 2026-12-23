# ATF Theme Studio — Migration Plan

Статус: проектный план, не выполненная миграция. Нормативные решения [Master](ATF_THEME_STUDIO_MASTER_SPEC.md) TS-A124–A146; cross-cutting A07, A17–A19, A20–A31, A40–A41, A148–A152, A165–A169, A188–A192. Исходный статический срез [main audit](audits/MAIN_BASELINE_AUDIT.md). Никаких изменений боевых данных или схем в задаче документации.

## 1. Стратегия Strangler Fig

Новый Runtime управляет той же ATF-дизайн-системой, не вторым стилевым движком поверх MyBB. Сначала существующий ATF-VF и контракты как основа; затем новый registry/compiler/storage за флагами. Переход per-surface, per-role и per-family с временными адаптерами, не big bang. Не создавать 6 MyBB тем. Не править MyBB core, игровые расчёты, шаблоны/действия вне разрешённого scope. Каждая задача проверяет актуальный main, direct consumers, установленное окружение только вручную владельцем. Ведётся матрица ownership/coverage; новая система не считается принятой по наличию CSS-класса. Исправление художественных недостатков Fantasy/Cyberpunk — отдельная задача ATF-VF, формат миграции сам по себе не меняет геометрию.

## 2. Inventory and source → target

Переиспользовать [ATF global inventory](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/audits/ATF_GLOBAL_COMPONENT_INVENTORY.md), [unification](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/audits/ATF_VISUAL_UNIFICATION_AUDIT.md), [Visual Family contract](../contracts/ATF_VISUAL_FAMILY_CONTRACT.md), [AF Config cutovers](../contracts/AF_STRUCTURED_CONFIGURATION.md). Уточнить срез перед каждой миграцией: CSS, inline rules, PHP templates, JS markup/AJAX, SVG, images, ACP settings, SQL records, ownership and registrations. Источники в репозитории не равны данным установленной БД. Не выдавать фиктивные проценты. Для каждого component instance record: stable ID, owner, route/context, target contract, source path, current colors/layers/states/permissions, migration strategy, adapter ID, status, manual evidence.

| Источник | Цель/сохранение | Cutover guard |
|---|---|---|
| visual-families.php, manifest, existing family assets/sprites | System Families gothic/grimdark/fantasy/cyberpunk/astral/minimal; exact stable IDs, geometry/compositions, resources, material/typography; separate resource revisions, no re-art | parity of resolved config, public readiness and default flags, no surprise activation |
| af_atf_presets + af_atf_config, preset-library.php | palette records referenced by stable ID; family compatibility matrix technical+artistic; migrate approved choices; Unreviewed otherwise | every selectable family has approved valid default; keep original prefs; AF_Config_Store CAS preserved |
| af_atf_backgrounds + stock policy, background-library/import upload | register existing originals/derivatives and effects/position/darkening/noise/scale/repeat; no unnecessary binary copy; safe path/digest | no deleted file, preserve exact effects; verify configured and actual file links |
| AFN header composition + image refs | ATF Header Appearance Presets for visual fields; AFN current draft/published/previous content, block/announcement IDs and visibility untouched | D-07 field-level mapping from snapshot, verify HERO/PANEL/BELOW and responsive/family patches, reuse upload, rollback compatible |
| af_presentation_preferences / guest atf_visual_family cookie, existing style prefs | global family/layout/sidebar/personal/motion/accessibility and per-family preferred palette/bg/header/effects; preserve old preference value even incompatible | schema/version migration (D-02), no varchar truncation, AET shared keys preserved, account wins at login |
| AdvancedAppearance cosmetics/presets/entitlement/slot/post-mask | shared ATF component template + Adaptive/Personal renderer | owner rights and acquired assets unchanged, viewer opt-out, personal frame/crop preserved |
| AdvancedElementTheme CSS/effects/preferences | localized semantic/permitted decorative recipes; full sheet/game effects bounded; no global theme override | element definitions and game mechanics unchanged, motion handling, existing shared prefs |
| AdvancedMenu | existing style widget → ATF Preference API and compatibility filters; navigation/control logic remains menu owner | guest auth, drawer/mobile, logout/CSP and fallback preserved |
| MyBB native theme/page-shell/template ownership | one functional shell, visual family layers and registered components | current owned template checksums/compatibility normalizers; no core edit, preserve forms/action IDs |
| ACS, AGE, Knowledgebase, Characters/CharacterSheets, Inventory/Shop/Balance, Wanted | shared frame/card/button/input/modal/table/control roles; additive specialized registered components | business data/HP/rarity/transaction and action/permission states preserved, lazy delivery |
| Messenger, Gallery, UCP/ModCP, userlist, editor/alerts & providers | shared neutral surfaces, functional layout/operations remain owners | full/AJAX/modal/content-only, disabled owner and custom template fallback |

Adapters map old function/CSS token/slot identity to new renderer without independent visuals, list source call sites, owner, migration target, flag and sunset condition. `af_atf_component_frame` façade preserves old caller; `af_adaptivethemeframework_register_component` and slot identities preserved; no wholesale rename. Coverage statuses Legacy, Adapter, Registered, Migrated, Verified, Blocked. Record reference to existing reports rather than duplicate inventories; missing data marked unknown until owner supplies.

## 3. Versioned migration sequence

Each migration receives stable unique ID, version, prerequisites, source/target schemas, cursor, operation journal, source digest and snapshot ID. State Pending → Running → Completed / Failed / Recovery Required / Skipped. Idempotent rerun by source stable ID and digest; if existing matching mapped target, reuse; differing target conflicts never overwrite. DDL only in authorized lifecycle, no public requests. Non-destructive additive storage preferred; do not remove old code until gate. Installation may be behind runtime_v2_enabled / legacy_adapters_enabled etc. No migration of forum core tables without explicit requirement/authorization.

| Step | Dependencies | Mutation and gate |
|---|---|---|
| M0 | approved audit/contracts, owner authorization | inventory + dry run, no writes |
| M1 | schema decisions D-01–D-03, safety/storage | additive infrastructure via lifecycle; mark migration IDs, snapshot affected source & dependencies |
| M2 | resource validation/schema, compiler + build | seed six stable System records/asset revision refs; validate default tuples and preserve public ready state |
| M3 | compatibility review | associate palette/background/AFN visual resources; maintain AF_Config_Store origin and migration markers; approved compatible defaults |
| M4 | preferences resolver, D-02 | map current user/guest prefs, preserve raw source and stable IDs, verify any ineligible choice fallback non-destructive |
| M5 | component/renderer registry | move common native MyBB chrome and addon provider surfaces incrementally; wrap callers, verify actual runtime asset contexts |
| M6 | AFN D-07, Appearance/AET policy | versioned adapters/passes for each owner, explicit snapshots/private resource rights; manual acceptance each |
| M7 | broad integration + runtime stable | enable v2 by approved features, coverage gates and rollback; legacy readonly fallback only as necessary |
| M8 | all dependencies migrated/verified | owner approves removal of obsolete paths/aliases, no outstanding refs or pending restore; retain required snapshots/history |

## 4. Dry Run and cutover/recovery

Read-only plan: verify target capability, source records count/version/digest (including AF_Config_Store archive/marker, per-family data and shared preferences), ownership/IDs, map source→target, missing files/contract/sanitization conflicts, compatibility review counts, defaults per enabled family, number of adapters and affected surfaces, projected storage and prerequisites. Redact personal content from diagnostics; counts only as measured, no example numbers presented as actual. Report blockers and nonapplicable items. Before mutation confirm exact current source/destination checksums and owner approval; if changed plan stale, recompute. Snapshot only affected data and resources + links and manifest digest; separate full MyBB backup recommended by authorized owner; migration snapshot not substitute. Suspend legacy writes during cutover, preserve archive values including empty; no reimport overwriting new edits; honor AF Config control `unconfirmed` re-read before retries/cleanup.

File work stage temp check digest then promote, DB transactions for related links/record/state; journal operation state, no delete source while unresolved. New renderer behind flag and old active pointer; switch after owner validation. If failure before activation, retain old working mode, recover only own staged entries. If failure after activation, read confirmed DB state, verify manifest, choose finish or Configuration Rollback to verified previous pointer and reader/writer pair; Migration Recovery resumes or safely compensates incomplete steps and restores validated snapshot under expected digest. Preserve post-cutover edits (explicit merge decision), no destructive inverse SQL/DB reset. Safe Mode disables extensions, last good revision, ATF Base without removing preferences. Record diagnostic codes and recovery events.
AGENTS.md forbids modifying server/runtime settings without authorization; D-05 origin/storage worker deployment separately agreed.

## 5. Acceptance matrix (A144–A146)

Owner performs manual function + visual acceptance on production-compatible environment, no automated tests. Each case records surface/route, family, palette/bg/header, viewport/container, guest/user/role, revision/build hash, expected/actual & evidence, issue ID and status. All rows pending at documentation time.

| Case | Expected outcome |
|---|---|
| Six families (each) / two accents same family and two families same accent | original stable IDs and approved visual geometry; palette not recolor material/domain states |
| Palette, background, headers | only approved compatible selectable; missing/unreviewed fallback and prior choice restored |
| Grid & Full-width / Index + Forum Display | user global mode unchanged; vertical mobile cards, no duplicate shells |
| Thread and postbits / profiles | correct shared roles/states, author rail, avatars, required actions/fields, personal opt-out |
| Personal cosmetics/post masks | purchased slots/presets and entitlements intact; Adaptive & Personal only permitted scopes |
| Application / character sheet / combat / inventory/shop | semantic colors and gameplay/transactions unchanged; modal/AJAX and content-only context correct |
| Editor / UCP / ModCP / navigation / comments / PM | native required form fields, permissions, focus/errors, guest login/register intact |
| AFN header | identical content across families; placement HERO/PANEL/BELOW and snapshot history unchanged; visuals vary |
| Guests, registered and login switch | remembered individual families; validated local data; account precedence; previous raw preference retained |
| 320/390/834/1440/intermediate DPR/zoom | readable/usable, no clipped controls or frame gaps, reduced-motion honored |
| Save draft/preview/publish/rollback and failed compile | current public build untouched until accepted hash activation; recovery Safe Mode |
| Retry interrupted migration, disabled addon/reactivate | unchanged source/target records, no duplicates; no schema mutation during ordinary request |

Coverage status Verified only with owner evidence. Retirement checklist: all actual consumers migrated, no old resource queries/references, manual acceptance complete, verified fallback backup + restoration path, owner sign-off, no conflicting ongoing ATF-VF work. Delete legacy only in targeted authorized task; historical reports preserved; no parallel renderer indefinite.


## Переход системных семейств в Studio

Dry Run, сохранение входного снимка и журнал M1–M4 остаются точкой входа из **Управление → Миграция**. M2 регистрирует только одну неизменяемую исходную версию каждого из шести семейств и подготавливает редактируемый преемник. Повтор использует уже записанную базу и существующие черновики. M3 сохраняет исходные записи библиотек при добавлении проекций, M4 переносит применимые предпочтения без перезаписи уже сохранённых настроек Studio.

Системный черновик собирается штатной задачей MyBB. При необходимости он применяет проверенный пакетный профиль как базу и сохраняет прежний фон, палитру и геометрию. Одобренные изменения Studio добавляются к этой базе. Исходный CSS и геометрия фигур остаются ресурсами текущего ATF. Опубликованную сборку нужно отдельно сделать доступной пользователям. Пока системная семья ещё не опубликована, действующее сохранённое оформление продолжает разрешаться прежним путём. Восстановление и Legacy fallback остаются в существующем контуре безопасности.

Выберите исходный или опубликованный снимок в отдельной истории, чтобы сравнить его с текущим черновиком. Восстановление меняет черновик, откат активирует ранее принятую сборку. Если нужна рабочая версия системной семьи, откройте из карточки черновик. Архивация и удаление применимы к пользовательским семействам. Архив скрывает семейство из выбора, удаление убирает его из каталога и сохраняет идентификатор, версии и ссылки для целостности. Семейство, на версии которого ссылаются наследники, остаётся в архиве.

Семейство по умолчанию настраивается в каталоге для опубликованной и доступной версии. Действительный сохранённый выбор пользователя имеет приоритет. Отключение доступности не удаляет исходное предпочтение. [Архитектура публикации](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#семейство-публикация-и-пользовательская-доступность).
