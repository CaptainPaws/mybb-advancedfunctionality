# ATF Asset & Package Specification

Статус: целевые контракты TS-A20–A26, A46–A48, A72, A78–A93, A97–A98, A105, A109–A123, A130, A163–A164, A177–A178; полный текст решений в [Master](ATF_THEME_STUDIO_MASTER_SPEC.md). Названия schema/полей и структура контейнера — проектные; точные versioned JSON Schemas утверждаются отдельной задачей.

## 1. Library and ownership

Типы, навигация и фильтры Asset Library опираются на общий реестр Catalog. Для пресетов и фонов запись источника отображается в выдаче, пока у неё нет связи с каталогом. После появления связи карточка ревизии даёт доступ к исходному редактору. AF_LocalFonts остаётся живым источником файлов, а версия типографического ресурса хранит проверенную ссылку. Удаление пользовательского ресурса после архива снимает его с выдачи и сохраняет журнал и данные для проверки исторических ссылок. При обнаружении использования удаление отклоняется.

Одна логическая ATF Asset Library, не копия данных каждого семейства. Системные оригиналы read-only, пользовательские и импортированные independent identities/revisions. Владельцы функциональных медиа (AFN content, Appearance-owned cosmetics/entitlements, KB/игровые данные) сохраняют ownership; библиотека использует ссылки/адаптеры, а не забирает права. Existing AF_Config_Store palettes/backgrounds с именованными records остаются canonical до versioned migration (D-03). Форумный card image остаётся у forum. Разграничить атомарный ресурс (SVG piece, image, texture, font, icon, CSS/managed effect, JS) и составной (material, palette, background/header preset, frame composition, template, visual recipe, animation, collection/family references). Тип определяет schema.

SVG Studio сохраняет роль и настройки размещения в поле `decoration` неизменяемой ревизии. Проверенная SVG-производная и исходник по-прежнему разделены. Импорт удаляет заголовок, описание, метаданные и комментарии до строгой проверки и применяет действующий санитайзер. Для запрещённого элемента, атрибута или ссылки сохраняется диагностика без предпросмотра исходника. Цветовой вариант «Сплошная заливка» применяется через альфа-маску проверенного силуэта. Ссылки рамок закреплены за точной ревизией; замена не изменяет ранее опубликованный артефакт.

Паспорт (A80): internal and portable ID, slug, type, name/description, revision, origin, author/source/license, tags, compatibility, dependencies, SHA-256/size/MIME, lifecycle, dimensions, created/updated; type-specific orientation, anchors, viewBox, face/weight/language/texture origin. Логическая identity не file hash. Проектный model:
```json
{"schemaVersion":1,"portableId":"uuid-placeholder","slug":"elven-corner","type":"svg-corner","revision":1,"origin":"custom","name":"Elven corner","description":"","author":"","license":"","tags":[],"blob":{"sha256":"<64-hex>","mime":"image/svg+xml","bytes":0},"geometry":{},"dependencies":[],"status":"draft"}
```
Placeholder values not valid upload. Validate license metadata, URLs as source information only, not remote runtime fetch. Collections many-to-many, virtual organization; no renaming/moving physical file by collection. Catalog card/table/filter type/origin/tags/status/compatibility/owner/dependency/usage; resource inspector shows revisions, dependents, preview and diagnostics.

## 2. Compatibility & defaults

Combine technical validation (format, schema, geometry, component constraints, dependencies, security) and artistic compatibility (Compatible / Incompatible / Unreviewed). User sees only enabled/published technically eligible + administratively compatible resources. Unreviewed = not available to user, may preview in ACP. Admin can explicitly mark compatibility per family; global compatibility mode is explicit, not accidental. A22 one palette shared; per-family overrides only permitted keys, preserving semantic colors/material. Background compatibility strictly family; palette is recommendation not mandatory link. Header appearance preset in ATF independent of AFN content (A24); source migration preserves current AFN per-family patches; common publication and content untouched. All enabled selectable families must have complete valid default palette/background/header tuple (explicit no background if allowed). Failure selects compatible default and records why without overwriting saved choice. Compatibility matrix can show technical cause separately from art decision. A resource may be Available yet incompatible.

## 3. Immutable revisions and physical storage

[D11](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d11--хранение-ресурсов-и-выдача) задаёт закрытое хранение оригиналов, пакетов и резервных копий в БД и физическое размещение обработанных ресурсов в существующем uploads. Каталог остаётся владельцем ревизий, зависимостей и выдачи безопасных производных. Переносимые назначения категорий и форумов применяются только после явного сопоставления на стороне получателя. Ссылка пакета не включает путь хранилища или локальный ID MyBB.

Draft → Validated → Available; Deprecated maintained for references; Archived hidden from new selections; Quarantined denied runtime; protected system resource copy for modification. Technical validate not manual art approval. Published builds pin exact revision/digest and dependency graph; update creates new resource revision, not mutates historical content. Dependency graph includes required/optional edges and reverse references from resource, draft, published/historical build, collection/package/snapshot. Cycle Block. Reuse immutable blob by SHA-256, verify same bytes and type; same hash does not merge logical identities, entitlement or license. Store original in private, sanitized/optimized derivatives public only; use generated paths. No executable files. Atomic file staging, operation journal, DB registration, discrepancy reconciliation. Source images remain recoverable; derive correct quality/resolution/crop/thumbnail, metadata strip, WebP/AVIF where capability available, PNG fallback as appropriate; no CPU-heavy processing in public request. Font local woff/woff2 where available, source/license, families/weight/style/subsets and Cyrillic/Latin coverage, fallback. Icon semantic role maps to family variant + shared fallback; SVG IDs unique. Geometry per [Component Contracts](ATF_COMPONENT_CONTRACTS.md#5-геометрия-рамок-a38a39-a47-a91a92-a162). Inspector detects invalid viewbox/layer, joints, bounds, external refs, previews zoom/responsive.

Safe cleanup: dry-run dependency query (including historical/backup/import leases), display impact and replacement options, permission and explicit confirmation. Deprecate/archive referenced versions, never remove System; unlink only unreferenced logical resources, then reclaim orphan physical blob only after retention/lease/ref check; race-safe lock in operation. No deletion because a DB write returns unconfirmed. Quarantine blocks content and fallbacks, logs root cause. Retention number not agreed; D-08. Security rules [Security Architecture](ATF_SECURITY_ARCHITECTURE.md).

## 4. .atftheme portable package

Approved: ZIP container extension `.atftheme`, versioned manifest, hashes, optional signature. Supports family, palette/background/header set, frame/material/recipe, component/template/effects library, resource collection; see A110 for complete type list. Standalone bundles all required revision dependencies; Linked references compatible installed resources by portable ID + revision/digest/version requirements and includes selected resources. No local uid/admin permission/session/token, DB table IDs, installation paths, user preferences, secrets, gameplay data or AFN news/content; only visual header configuration. Package identities independent of slug/name/storage key. Import does not install PHP, plugins, tasks or server scripts.

Logical layout (candidate A109):
```
theme.atftheme
  manifest.json
  family.json
  checksums.json
  tokens/
  components/
  templates/
  materials/
  frames/
  palettes/
  backgrounds/
  headers/
  recipes/
  assets/
    images/
    textures/
    svg/
    fonts/
    icons/
  extensions/
    css/
    javascript/
  previews/
  LICENSE
  README.md
  signature/              # optional, проектное размещение
```
Exact entry names follow approved manifest schema, no arbitrary file writes. Manifest minimum: packageFormat/version, package type, portable ID, name/version, author/license, required ATF capabilities/version and schema/contract versions, mandatory/optional addons and dependencies, security capabilities (CSS/Trusted JS), artifact entries with sizes and hashes, signature metadata if provided. Example:
```json
{"formatVersion":1,"type":"family","id":"custom-elven","name":"Elven Sanctuary","version":"1.0.0","author":"WARP","license":"custom","requirements":{"atf":{"minVersion":"1.0.0"},"componentContract":1},"dependencies":[],"capabilities":{"customCss":true,"trustedJavaScript":false}}
```
Illustrative A111 values only; final manifest must add concrete integrity list and required/optional dependency structure. Reject unsupported versions, incomplete manifest, undeclared entries, duplicate normalized paths. Optional signature verifies checksum manifest canonical bytes/author key; distinguish Unsigned, Valid Signature, Trusted Publisher, Unknown Publisher, Invalid Signature. A signature is never a bypass for sanitization or local trust. Key/policy/algorithm decisions D-09; no automatic remote keys/network fetch.

## 5. Export/import lifecycle

Export wizard: choose type/scope, version and dependencies, standalone/linked, include approved exact resources, optional draft/history within package rules, manifest/report, estimated size, permission, heavy export via queue. Export excludes prohibited data, only relative normalized paths. Sign optionally if approved. Checksums deterministic. Local package catalog stores origin/version/base revision/usage and allows updates; marketplace or cloud sync not required.

Import wizard:
1. Authorize import; quarantine/upload only, size/ZIP header bounds; inspect manifest before full extraction.
2. Validate entry names/types/count/compressed & expanded bytes/ratio, traversal, symlinks/duplicate/case collision, checksums/signature, and safe extraction into private temp. Validate all declarations; never execute.
3. Analyze format, ATF/schema/components/owner addon, resources/dependencies, capabilities/security. Missing required base → blocked; missing optional addon → inactive config retained. Report reasons + plan without writing live data.
4. Resolve conflicts: same portable ID and same digest → reuse if eligible; different digest legitimate update → new immutable revision or copy; unrelated same ID → map new portable ID and rewrite all internal references; system conflict creates Custom copy, never overwrite; duplicate blob dedup; CSS validation, Trusted JS always disabled/untrusted even signed.
5. Confirm plan/hash with expected target versions; stage validated files. Journal; transaction registers coherent dependency set, preserves existing resources, creates draft. If failure, compensate only own newly staged unreferenced blobs; on uncertain commit reread. No public publication.
6. Preview/accept separately using build hash, publish only rights/flags, no untrusted code activation. Re-run safety if target state changed.

Update imported family three-way merge: base imported structured config vs local modifications vs incoming author version. Non-conflicting paths merge by stable ID; both changed different value/manual selection; deletions treated explicitly; CSS/JS diff/manual, no behavioral auto merge. Produce new draft/diagnostics, pin base provenance, no replacing active build. Preserve current preferences and revisions.
Studio Backup distinct from theme package: chosen/full library, families, draft/history, compatibility policies, settings, optional editor history; exclude user data, rights, secrets/sessions. Restore with same validation, preview, recovery; backup not full database/server backup; protect private storage.

## 6. Manual acceptance

Use module-specific authorized manual operation only: reuse shared resource across 2 families, clone/disable/archive while old build pins revision, same blob different logical rights, incorrect geometry, incompatible/unreviewed resource hidden; verify fallback preserves preference. Export standalone/linked, import missing required/optional, ID conflict/system clone, interrupted import no live changes, update 3-way conflict, manual Trusted JS disabled. Security validation is product behavior, not automated test suite. Record revision, digest, diagnostic ID, owner decision; no claim of installed readiness.

## Реализованный профиль контейнера v2

Корень содержит manifest.json, checksums.json и payload.json. Записи blobs/<sha256>.bin хранят одни и те же байты единожды. В manifest.entries указаны точные размер и SHA-256 каждой записи данных. Импорт сверяет каноническое представление и читает только перечисленные записи из закрытого ZIP. Необязательная подпись Ed25519 v1 хранится отдельно в signature/signature.bin как 64 байта. Подписываются доменный префикс ATF-THEME-PACKAGE-ED25519-V1 с LF, канонический JSON манифеста с открытым ключом, LF и канонический JSON контрольных сумм. Список контрольных сумм охватывает все файлы данных. Служебные записи проверяются канонизацией, а отдельная подпись проверяется Sodium. Неподписанный пакет работает без расширения Sodium.

Payload связывает семейства и ресурсы через переносимые идентификаторы и номера ревизий, выделяет корневые ресурсы, матрицу и коллекции. Linked сверяет каталог и поставщиков по точным идентификаторам и контрольным суммам. Standalone переносит только допустимые к распространению байты. Поддержанные эксплуатационные ограничения перечислены в отчётах [10.1](reports/10.1.md), [10.2](reports/10.2.md) и [10.3](reports/10.3.md).


### Перенос семейства и оформления форумов

Экспорт семейства включает выбранную ревизию, её закреплённых родителей, явные ссылки из конфигурации и технически допустимые совместимые назначения. Для вошедших в граф ресурсов сохраняются матрица и порядок выбора. Параметр истории добавляет сохранённые серверные ревизии выбранного семейства до экспортируемой включительно. Подготовка пакета показывает состав и повторно проверяет его перед сборкой. Standalone включает допустимые к распространению файлы по правилам владельцев. Linked разрешает точные ссылки по установленным ревизиям. Пакеты с прежним полем матрицы без порядка используют значение 1000.

В новом пакете правила категорий и форумов используют идентификаторы внутри архива и подписи с исходным путём в дереве. На импорте каждому правилу назначают отдельную область того же типа или выбирают пропуск. При обновлении пакета база получает прежнее подтверждённое сопоставление, входящая версия получает новое сопоставление, а локальный черновик сравнивается с ними по целевым областям. Подтверждённое сопоставление входит в контрольную сумму сравнения. При изменении дерева или выбранных областей требуется повторная проверка. Существующие архивы v2 с исходными ключами читаются прежним способом. Для поддерживаемых пакетов v1 в разделе импорта доступна прежняя проверка с подтверждением контрольной суммы. Она работает с выбранным хранилищем Studio. Резервные копии Studio сохраняют локальные идентификаторы для восстановления.

Шрифты проверяются в закрытом временном файле при хранении как в БД, так и на диске. Конфликт имени обнаруживается при проверке пакета. При подтверждённом откате новые файлы удаляет AF_LocalFonts с проверкой зависимостей. При неопределённом результате COMMIT файлы сохраняются для сверки. Прошедший проверку архив скачивается из ACP как ZIP-вложение с проверкой владельца операции и прав.

История семейства подчиняется обычным ограничениям допустимости ресурсов. Резервные копии сохраняют разрешённый исторический каталог, включая ссылки и записи карантина по правилам D11. Пакет остаётся ограничен лицензиями, точными зависимостями, лимитами очереди и подтверждением администратора.
