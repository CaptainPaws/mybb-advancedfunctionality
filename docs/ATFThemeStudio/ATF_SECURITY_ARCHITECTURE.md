# ATF Theme Studio — Security Architecture

Design Baseline Rev. 6, проектная техническая конкретизация TS-A01, A06, A19, A65–A77, A94–A108, A114–A118, A121–A123, A165–A166, A172, A177–A181, A188–A191. См. [Master](ATF_THEME_STUDIO_MASTER_SPEC.md). Реальные имена ACP permissions, allowlist и значения лимитов требуют D-04/D-05/D-08/D-09; не считаются реализованными.

## Уточнение D10 для RECOVERY-06

Обычный управляемый предпросмотр использует `iframe sandbox="allow-scripts"` с непрозрачным origin и CSP-хешами скриптов поставки. ACP подставляет свой фактический origin из браузера. Сопоставляются origin, окно-источник, версия протокола и случайный идентификатор кадра. Набор разрешений sandbox сохраняется при работе ACP за reverse proxy.

Закрытое хранилище D-05 по умолчанию размещается в БД. Файловые корни сохраняют требования к каноническим путям, запрету веб-доступа к оригиналам и безопасной публикации производных. Загрузка Studio проходит проверку MIME, кодеков, размера, изоляцию оригинала и проверку производной. [Решение D10](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d10--штатная-установка).

## 1. Trust boundaries

| Boundary | Threat | Required control |
|---|---|---|
| Public forum/user → Runtime | ID manipulation, hidden family or untrusted preference | Validate against published compatible registry; owner permissions, no mutation on read |
| ACP → Studio | CSRF, privilege escalation, stale draft | Existing MyBB ACP identity, server capability per operation, CSRF, method, optimistic CAS |
| Upload/import → private | executable/polyglot, archive traversal, SVG/CSS exfiltration, resource exhaustion | private quarantine, strict parser, local resource allowlist, budgets, safe extraction, no execution |
| Ordinary user or ACP account without the operation grant → Studio | Direct request, forged form or AJAX action | Native AF and operation permission checks, enforced in the server handler, POST and CSRF for changes |
| Studio → public build | malicious configuration, stale acceptance, incomplete dependency | immutable snapshot, validator, security gate, hash acceptance, publish permission, atomic activation |
| Preview → ACP/production | access to cookies, DOM, APIs, live mutations | isolated preview modes; D-09.1 opaque sandbox, bounded operation data, no credentials or live writes |
| Runtime → components | cosmetic override hides essential action/feedback | protected template/criticality contracts, DOM/ownership preservation, fallback |
| DB ↔ FS | interrupted process, inconsistent references, stale cache | operation journal/digest/CAS, old active build survives, recovery |
| Trusted JS → main domain | full DOM and requests as logged-in visitor | explicit high-trust controlled exception; default disabled, never auto trust import; kill switch/revoke/rollback |

Do not claim same-origin arbitrary JS is sandboxed because it uses ATF API. Code executed in main document has host privileges. Security first; if prerequisites unmet, disable specific feature instead of weaken CSP or preview isolation.

## 2. Permission matrix (A94–A96, A104)

Studio требует действующий ACP-сеанс, право `advancedfunctionality/index`, право `atf_studio_view` и разрешение конкретной операции. Идентификатор `studio.<operation>` в таблице соответствует `advancedfunctionality/atf_studio_<operation>`. MyBB рассчитывает индивидуальные, групповые и стандартные права. Проверка через `check_admin_permissions()` сохраняет штатное исключение для технического Super Administrator. Членство в Administrators само по себе не даёт доступ к операциям Studio. Конфигурация `ATF_STUDIO_ACCESS` больше не применяется.

UI, AJAX и прямые вызовы ACP используют одни серверные проверки. Изменения требуют POST и действительного CSRF-ключа. Загрузка из Studio требует `studio.assets`. Назначение и сброс шрифта требуют также `studio.edit`. Импорт, удаление и публикация требуют своих разрешений при добавлении обработчиков. Флаги, проверки ресурсов и подтверждения применяются после проверки прав. Разрешения редактора и правила пользовательской галереи действуют по своим существующим контрактам.

| Permission | Scope | Extra checks |
|---|---|---|
| studio.view | dashboard, inspect permitted records | ACP/module access |
| studio.create | new/clone family | system immutable |
| studio.edit | edit draft/config | CAS, schema, editable target |
| studio.assets | catalog, safe resource validation/upload | type/security limits; no delete |
| studio.css | custom CSS | parser/scoping, protected roles |
| studio.templates | declarative templates/SVG editing (granular mapping TBD) | schema, sanitization, criticality |
| studio.javascript | author Trusted JS | flag, privileged actor, store private disabled; no publish right |
| studio.publish | publish accepted build | same hash, no changed deps/policy |
| studio.publish_trusted | allow a publication containing trusted JavaScript | explicit opt-in, accepted build, exact module approval from an authorized security reviewer |
| studio.rollback | previous verified compatible build | verify security policy, not reactivate revoked JS |
| studio.import / studio.export | validated package/backup | plan/confirmation and data scope |
| studio.delete | archive/delete eligible resources | dependency check/confirmation, block System |
| studio.security | policies, revoke/kill switch/Safe Mode | independent ACP access, audit |

Suggested profile Designer: view/create/edit/assets/preview no publish/code; Advanced designer scoped CSS/templates as granted; Developer trusted author not automatically trusted publisher; Reviewer/publisher can accept/publish only authorized build; Security admin holds trust/revoke/restore rights as granted. One admin may have roles, but mutations still gated. Version mismatch yields conflict with authorized current revision, never silently overwrite.

## 3. Upload, SVG, CSS, templates (A97–A99, A103–A105, A117)

Upload: authenticate/capability/CSRF; normalized MIME/extension actual bytes mismatch reject; system-generated physical names and private temporary area; type allowlist, max byte/dimension/pixel/node/depth/filter/font and processing time; parse safely; image re-encode/strip metadata; sanitize before hash/publish; no HTML/server scripts/double ext; no user-supplied path, no execute in public/private/temp. Rejected/quarantined item no public URL. Serving private originals via bounded authorized download only if needed. Use immutable digest paths for derivative; no direct raw uploads.

SVG is active content: parse without DTD/external entities, allowlist geometry/path, local gradients/masks/clip-path/verified symbol refs, controlled filter complexity and optional embedded images by policy. Reject scripts, foreignObject, on* handlers, external URL by default, unsafe data, external fonts/resources and animation outside allowed policy. Namespace IDs and rewrite all internal ref sites incl url(#id), href/gradient/mask/filter; verify graph no malicious external or dangling refs. Limit recursive use and XML/cost complexity. Sanitized derivative validated with geometry passport; no regex-only cleaning.

CSS parser must reject @import, uncontrolled URLs/network/exfiltration, unsafe selector/at-rules/functions and content that escapes family root, hides/proxies login/controls/errors, changes protected states, loads external assets or malicious resource. Limit rule count/selectors complexity/effects/bytes. Resolve url to approved same-origin versioned asset reference, not arbitrary path. Scope family + optional component/context. Parse nested media/container/layers, normalize and analyze specific effects. Generated CSS read-only, manual module separate, report overridden token and provenance; cannot solve CSS security solely by prefix/selector or !important. Disallow scripts/backend templates. Namespace @keyframes and custom resource names as well as selectors; no ACP/other families/service pages. Arbitrary CSS cannot be proven absolutely safe by static analysis; privileges, manual acceptance, emergency recovery are mandatory.
Declarative visual templates: allow registered slot tree, layout primitives, escaped typed params, limited decorative allowlist. No PHP/eval/SQL/shell, arbitrary JS attributes or event injection, raw server execution. Prevent changing forms, names/CSRF/permissions, critical controls, hiding states. Renderer must preserve native semantic/accessibility and provider ownership. Критичность A104: Decorative — полное оформление; Presentation — по контракту; Functional — без потери функции; Protected — ограниченные изменения (ошибки, подтверждения, игровые состояния); Security-critical — вне пользовательских тем. Для произвольного JS/CSS абсолютная техническая гарантия невозможна.

ZIP: reject traversal (relative canonical names, absolute, backslash variants, drive letters, dot segments), symlinks/hardlinks/device nodes, duplicate/case collisions, undeclared entries, oversized/over-ratio archive, executable files, nested archives outside policy. Check expanded bytes as stream, file count/time; verify actual content/hash, signature optional not sufficient. Revalidation on imported draft and publication.

## 4. Trusted JavaScript and preview (A69–A71, A100–A102, A179–A180)

Управление расширениями в ACP требует раздельных прав на создание, редактирование, проверку, доверие и публикацию. Получателем опубликованных Managed Effects и штатного ATF Visual API является любой посетитель соответствующей страницы, включая гостя. На фронтенде применяются активная проверенная сборка, доступность компонента и владельца, контекст, настройки движения, prefers-reduced-motion и Safe Mode. У авторизованного отдельно Trusted JS та же аудитория после разрешённого включения. Проверка доверия относится к конкретной сборке, ревизии и SHA-256. Отключение Trusted JS управляет только произвольными модулями. Штатный JS ATF и функциональный JS аддонов используют независимую доставку. Включение Production Runtime и Trusted JS на WARP требует отдельного решения владельца.

Managed Effects are declarative and whitelisted; use controlled visual API lifecycle and respect motion/budget, on unmount stop. Trusted JS separate from managed config. Draft stores private and never executes in ACP. Flag defaults off; separately permission author, preview and publish; require explicit confirmation binding exact resource revision + SHA-256, actor/time, family/build/policy context, audit. Changing byte, cloning family, importing package, modifying revision or policy invalidates trust; package signature does not grant trust, restore never implicitly trusts. Author's code is not inherently secure. Addon/public extension cannot call administrative APIs under ATF contract; actual same-origin JS can invoke browser capabilities, reason for high trust. No server code execution through Studio.

| Preview level | Execution | Isolation |
|---|---|---|
| Component Playground | registered components/safe data, managed render | no Trusted JS, no account mutations |
| Forum Preview | real render contracts, prepared safe scenarios and simulated controls | limited isolated read-only context; no live actions |
| Trusted JS Preview | explicit admin-triggered review of exact bytes | D-09.1 validates source on the server and renders bounded operations in the opaque Playground sandbox |

Сессия Preview создаётся прямым авторизованным ответом ACP. Действуют CSRF и CAS черновика. Кадр существует до остановки или истечения срока.
Runtime kill switch independent of broken custom CSS/JS; revoke trust at affected resource and build scopes, disable cached extension loads and fall back previous eligible build. In-flight browser pages may require reload; do not guarantee already executing code undone.

## 5. Operational budgets and incident recovery (A105–A108, A165–A166, A175–A178, A190–A191)

Предварительные ориентиры из A105 (не утверждённые серверные лимиты): фон 15 MB, header 10 MB, SVG 512 KB, font 2 MB, CSS 256 KB, Trusted JS 128 KB, архив 100 MB, expanded 300 MB. Числа не считать измеренными.
Configurable limits include upload size, decoded image pixels, ZIP entries/expanded size/ratio, SVG nodes/filters/references, font sizes, CSS rules/bytes, effects concurrent, number of dependency nodes/depth, compilation duration, memory/disk, queue concurrency and retries; budget estimates in Master not measured. Heavy jobs queued and isolated, no runtime heavy processing. Quota/timeout stops before publication, safe temporary cleanup and logs. Assess VPS 2 CPU/4 GB RAM with measured existing PHP worker settings, 1 heavy runner initially candidate.

Audit event: actor UID, action, object/revision, before/after digest, result, timestamp, correlation ID, reason; append-only separate from history. Record create/edit/upload, validate/quarantine/trust grant/revoke, publish/rollback, import/export/delete, permission/security changes, conflict/failure/Safe Mode. Don't log raw JS/credentials/secret data; admin-only views; define retention with operator. Optimistic draft lock: read edit version, write if matches; on conflict show changes/reload, no force overwrite by default. Accept build hash snapshot only; concurrent new edit cannot implicitly approve. Publish CAS prior active revision, transaction, immutable previous pointer.

Safe Mode (A108) progressively disable manual extensions/animations, revert to last verified eligible revision, fall back ATF Base (exact source levels in Master). Emergency server-side flag independent from Studio/JS/front. Recovery diagnostic ID, reason and current/effective revision; no silent loss of preference. If private storage/database missing use safe base, notify admin; no public DDL/compile. Restore only eligible revisions, not revoked trusted code; verify previous hash; log action. Incident: revoke affected capability, disable extension/isolated resource, preserve evidence individually, recover pointer/base, revalidate before reactivation.

## 6. Manual security acceptance (owner)

К защищённым границам относятся [закрытая БД, управляемое размещение и выдача D11](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d11--хранение-ресурсов-и-выдача). Отдельно зафиксировать допуск безопасного Expert и результат отказа Trusted JS при неподтверждённом D-09. Проверить изоляцию сохранённых файлов, безопасный тип выдачи производных, независимые права публикации и управления доступностью семейства.

Use authorized admin and non-authorized account; denied direct mutations, expired CSRF, stale revision, system overwrite, wrong build hash, import flagged JS, capability disabled, malformed SVG/CSS/archive, missing mandatory dependency, preview origin missing, no production mutation, rollback with revoked JS, storage interrupted. В Studio Completion адресные автоматические проверки дополняют приёмку владельца. Использовать безопасные тестовые данные в изолированной среде. Record results, code, diagnostic ID and version; do not mark verified by documentation.

Решение владельца по 03.2. SVG-санитайзер согласован, расширенная диагностика WOFF2 опциональна. Источник шрифтов AF_LocalFonts, права через ACP MyBB. Актуальные ограничения и реализация описаны в [отчёте](reports/03.2-svg.md).

## D-09.1 · Изоляция JavaScript Preview

Решение владельца для ATF-TS-D09-COMPLETE-01 заменяет обязательный выделенный HTTPS origin. Встроенный кадр имеет `sandbox="allow-scripts"` без доступа к origin ACP, запрет сетевых источников через CSP и скрипты поставки, разрешённые по хэшу. Авторский код остаётся на сервере. В кадр попадают только ограниченные визуальные операции и короткий текст console. Функции, циклы, DOM API, сеть и навигация отсутствуют в грамматике предпросмотра. Кадр уничтожается при остановке, перезапуске или по истечении двух минут. Существующий управляемый канал Playground проверяет источник и версию. Новые операции исполняются локально и не добавляют доступных кадру команд ACP.

Публичное исполнение требует отдельного включения в ACP, принятия сборки, подтверждения SHA-256 каждого модуля и действия публикации. Авторский код исполняется с браузерными полномочиями документа форума, поэтому предупреждение о доверии показывается до выдачи разрешения. Отзыв, отключение владельцем и Safe Mode блокируют новые выдачи. Вкладку с уже загруженным кодом следует перезагрузить.
