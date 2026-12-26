# ATF Theme Studio — UI Specification

Статус: функциональный UX, не финальный Figma/визуальный макет. TS-A01–A06, A20–A31, A42–A77, A81–A93, A94–A108, A113–A123, A141–A145, A172, A179–A186. Все три режима работают над одной конфигурацией. [Master](ATF_THEME_STUDIO_MASTER_SPEC.md) хранит полное обсуждение интерфейсов и концептуальные примеры. Применять существующую инфраструктуру AF ACP и язык RU/EN; не проектировать отдельную админку или пользовательский editor standalone.

## 1. Информационная архитектура

ACP Adaptive Theme Framework:
- Overview: активные семейства/revisions, readiness, diagnostics, Safe Mode, feature capabilities.
- Families: System (read-only/clone) и Custom (draft/published/archive); поиск, preview, compatibility, creation wizard.
- Theme Studio: shared workspace; Easy, Advanced, Expert tabs depending permission; family, draft identity & status, change history, preview, validation, publish controls.
- Presets / Backgrounds / Header Appearance: one catalog and compatibility matrix; no unrelated replacement of existing working libraries.
- Component Library / Templates / Personal & Elements / Effects: registry and policies.
- Asset Manager: gallery/table, filters, details, dependency usage, quarantine/archive.
- Revisions & builds: active, draft, accepted, failed, historic, rollback, operation progress.
- Packages / backups: local catalog, import/export wizards, conflict resolver.
- Diagnostics / migration: coverage, runtime status/codes, preview capability, storage/queue, migration dry run, owner acceptance, emergency fallback.

Permissions hide or disable inaccessible tabs with meaningful reason where appropriate; server denies regardless. ACP remains operational if theme breaks. User appearance lives in AdvancedMenu/presentation widget, not ACP.

## 2. Shared workspace (A43–A44, A49–A52, A75–A77)

Top bar: family name, type, current draft revision, saved/dirty/conflict/validation and last save; mode selector; undo/redo/reset selected parameter; preview, save draft, build/validate, publish only after acceptance; rollback via revision history. Left catalog/search/tree (family/global, materials, frames, components, templates, effects, assets); center real preview (Playground or Forum Preview); right typed inspector with effective value, inheritance origin/badges, dependent impact, variant/state/device controls. Panel arrangement responsive in ACP; no finalized pixel design. Shared draft source between Easy/Advanced/Expert; save/publish separate; mode switch never silently drops structured values, hand CSS/JS, unknown inactive extension metadata. Invalid source remains in its editor across mode switches. Preview and save validate it and the administrator can correct it or use the shared undo history. Offline/failed save show last confirmed version and diagnostic ID; do not claim saved until server confirms, retry read when outcome uncertain. Auto-save draft only, debounce candidate, optimistic CAS; undo/redo scoped editor history, not production rollback. Conflict panel shows current vs local, choose reload/merge validated changes; unsaved edit not automatically published.

Creation wizard:
1. Name/slug/description/preview (stable portable ID generated).
2. Start from ATF Base, inherit fixed parent revision, or full clone; System copy leaves original unchanged.
3. Defaults (palette/background/header compatible), allowed resources/extension policies; choose parent pinned with clear origin.
4. Initial validation, create draft; preview; publish separately. Exit preserves saved draft only; cancel no writes before create. System changes through versioned developer update or copy, not editor overwrite.

### Сравнение трёх режимов

| Возможность | Easy | Advanced | Expert |
| --- | --- | --- | --- |
| Создание семейства | Да | Да | Да |
| Цветовые настройки | Да | Да | Да |
| Материалы | Да | Да | Да |
| Рамки | Выбор готовой рамки | Frame Builder | Техническая геометрия |
| Визуальные рецепты | Да | Да | Да |
| Живой предпросмотр | Да | Да | Да |
| Дерево компонентов | Базовое | Полное | Полное |
| Дизайн-токены | Основные | Все | Исходники |
| Компоновка | Базовая | Расширенная | Расширенная |
| Состояния компонентов | Основные | Все | Все |
| Адаптивные правила | Базовые | Полные | Полные |
| Политики стихий | Готовые | Настраиваемые | Настраиваемые |
| Анимации | Готовые | Конструктор | Расширения |
| CSS | — | — | Да |
| Доверенный JavaScript | Самостоятельный инструмент с отдельным допуском | Самостоятельный инструмент с отдельным допуском | Самостоятельный инструмент с отдельным допуском |
| Исходники SVG | — | — | Да |
| Исходники шаблонов | — | — | Да |
| Схема черновика | — | — | Доступные для редактирования разделы |
| История и откат | Да | Да | Да |

При смене режима Workspace сохраняет сценарий, выбранный компонент, общую историю и незаписанные поля. Общий раздел остаётся на экране. Если инструмент доступен только в прежнем режиме, Studio возвращает к Preview или первому доступному разделу. Обратное переключение восстанавливает инструмент, если администратор не выбрал другой раздел. Визуальная карточка ресурса и выпадающий список редактируют одно назначение в общем черновике.

## 3. Easy Mode (A45–A52)

| Editor | UI and behavior |
|---|---|
| Family/global | name, description, thumbnail/accessibility, type, inherited values; typography, surface/accents, spacing, sizes, border radius, base contrast; type-safe controls with bounds |
| Material Editor | Pick a starting material or edit the fill, color source, gradient stops and center, texture position, repetition and blending. Adjust opacity, shadows, gloss, glow and noise. Preview the finish on a surface, frame or ornament against transparent, light and dark backgrounds. Save a library revision and assign it to a family surface, frame or supported component. |
| Frame Builder (Advanced) | Start from an approved SVG or assemble compatible library elements. Open a saved frame for editing. Use the canvas, arrow keys or numeric placement fields. Set cross-axis thickness, anchors, symmetric placement, safe area and overhang. Switch width compositions and preview eight forum components at 1440, 834, 390 or 320 px. Save the draft and create a frame revision in Asset Library. |
| Visual Recipes | select or author reusable combinations of material/ornament/effects; inspect dependencies, fixed version, apply to compatible role |
| Components | catalog and click-to-select registered component on live preview; inspector editable contract params only; never arbitrary CSS selector |
| Preview | immediate managed preview for local lightweight param, validated saved snapshot for full preview; draft distinct from public |
| History | undo/redo, autosave status, compare revisions and restore into draft |

Sliders show units and precise text input where needed; reset restores inherited value, not default unrelated value. Color picker preview displays material vs accent vs semantic role; no arbitrary palette recolor errors. Upload through Asset Manager security/permission and validation. Preview controls: scenario, 320/390/834/1440 and arbitrary widths, Grid/Full-width, variants/states; actual container queries; zoom/DPR manual inspection. Preview cannot mutate real forum data and is visibly marked draft.

## 4. Advanced Mode (A53–A64)

Token Manager: tree Primitive/Semantic/Component/Context, type, value/reference, default/source, dependencies, override/reset, invalid cycle/unknown token diagnostic. Inspector explains current vs inherited vs manual CSS override. Filter by component/token usage/changed values.
Component Editor: known role/variants/sizes/allowed states, typed fields, protected slots, material/frame/recipe assignment. Composite tree supports reorder only allowed slots, required preserved; structural preview. Layout Editor limited Grid, Flex, Stack, Inline, Container, Overlay with controlled gaps/columns/alignment/size and responsive rules; does not erase user Grid/Full-width or change business behavior. State Editor preview normal/hover/pressed/focus/disabled/loading/selected/invalid as applicable; inherit missing valid states; focus and errors protected. Responsive editor viewport/container, partial override per breakpoint, clear inheritance and preview overlap.
Animation Studio has localized effect cards, a sandboxed live sample with play, pause, stop and replay, and a Playground preview on the selected component. Duration and intensity are available up front. Delay, repeat count, easing and direction are in Advanced settings. A component can inherit an effect, override it with a compatible library revision or disable it. Header visual templates: choose compatible appearance, media/frame/colors/style/layout permitted by existing AFN blocks and slots, no copied news/announcements; do not edit AFN content. Personal templates Adaptive/Personal, permissions/slots, viewer opt-out and safe scope; AET policy editor local postbit/profile icon/color, full sheet gameplay scope, motion constraints. Visual Inspector: bad contrast/focus, overflow, missing resource/role, CSS override/conflict, dependency/unsupported addon and layer diagnostics, linked to relevant control; warnings vs blockers, no fake readiness.

The Visual policies area opens one surface at a time. Each card describes its scope and shows effective values, inherited values and their source. The administrator can set a local value or restore inheritance for the entire rule, stage the result beside the saved draft, and publish through the normal build workflow. Category and forum styling use one selected instance at a time. The selector shows the real MyBB hierarchy. Compare the saved draft with current edits in grid, full-width, mobile, or the forum page. The rule editor can copy resolved values from another instance. A legacy image can be copied into the selected family after the existing media job validates it. Viewer motion and preference data remain the responsibility of their existing providers.

## 5. Expert Mode (A65–A77)

Permissions independent for Custom CSS, templates/SVG, Trusted JavaScript, publication/trust. Local code editor (CodeMirror candidate); syntax highlighting, search, undo/history, read-only generated styles, editable manual modules scoped by family/component, syntax/semantic diagnostics and preview; no global arbitrary CSS. JS panels separate Managed Effects configuration from Trusted JS source; author and publish rights distinct, status disabled/untrusted/trusted exact digest and warnings; explicit grant, revoke; import remains untrusted; block if preview origin unavailable. SVG editor accepts source/upload in private store, sanitized preview, metadata/geometry, warnings with rejected nodes/refs, not raw executable content in ACP.
Template editor: schema-aware registered slot tree + limited declarative visual markup, protected function controls visible and immutable. Config editor: canonical JSON, validate schema, show field path/provenance, diff and apply model atomically; expert changes reflect in Easy/Advanced supported fields; unsupported extension preserved separately and visible, not reparsed from arbitrary CSS/JS. Generated source inspect only; conflicts list selectors/tokens/component/effective computed rules with origin, not silent cascade overrides.
Publication panel: validate schema/dependencies/security; compile operation (progress/cancel before commit); preview exact build digest, acceptance checklist, explicit publish rights; changed hash invalidates acceptance; any error leaves existing active build. History compare config/dependencies/digests and rollback old verified eligible version. Safe Mode independent ACP.

## 6. User appearance (A20–A31)

One widget/panel in AdvancedMenu consuming ATF preferences:
1. Choose enabled/selectable family, cards with preview and localized label.
2. Compatible color presets only.
3. Compatible backgrounds (recommendations relative to palette), effects sliders and allowed no-background.
4. Compatible Header Appearance presets; AFN content unchanged.
5. Motion Full/Moderate/Minimal, viewer personal appearance opt-out, accessibility, global Grid/Full-width.
Preview, Apply, Cancel restore last effective settings; два отдельно подтверждаемых сброса: текущего семейства и всех настроек оформления. Explain fallback reason and retained original preference. Family switch restores prior per-family values; first use valid defaults. Guest versioned local storage, account server persistence and account wins on login; migrate local only if account has no existing preference after validation. Error/no compatible default show safe base and diagnostic, no destructive write. No user access to family author/editor or raw code.

## 7. Library / packages / diagnostics screens

SVG Studio открывается из Asset Library и карточки SVG. Экран показывает состояние очереди, удалённые метаданные или причину отказа. Проверенная производная отображается отдельно и в карточке форума. Можно менять фон, ширину и состояние компонента. Размеры контура измеряются в браузере. Геометрические границы, выход за viewBox и пересечение с безопасной зоной отображаются отдельно от оценки фильтров, читаемости и контраста. Настройки сохраняются с новой ревизией и предлагаются в качестве начальной позиции при добавлении элемента в рамку.

Asset Manager: table or card view, type/origin/status/tag/compatibility filters, search, collections many-to-many, usage/dependents, passport, preview by type, revisions and comparison, geometry inspector; upload stage/status, validation before availability; system copy not editable; delete blocked with dependents; archive/deprecate vs cleanup. Compatibility editor two independent statuses (technical/artistic), batch review with family/resource version, reason and strict user filter. Asset warnings include exact object/diagnostic, estimated bytes and resource budget (illustrative numbers not measured).
Export wizard: package type/selection, standalone vs linked, dependency review, size/manifest/checksum, include allowed history/draft, generate. Import wizard: private upload → manifest/security checks → requirements → conflict resolution choices/rewrite → plan/confirmation → draft → preview → separate publish. Operation status id, progress/diagnostic, cancel before commit. Update 3-way compare base/current/incoming with field conflicts, manual CSS/JS diff. Studio Backup distinct and admin-only.
Diagnostics: overall capability not synonymous with installed readiness; registry, active revision, storage, schema, queue, errors/codes, coverage per surface with denominator/status, source path and manual acceptance, isolate Preview indicators, optional runtime metrics. Migration Dry Run shows source counts/target mappings/conflicts/digests/dependencies and recoverability, no live changes. Safe Mode / last good revision controls independent of custom UI.

## 8. Preview scenarios and owner acceptance

Use real ATF component/template contracts and safe view models: Index Grid, Index Full-width, Forum Display, Thread and postbits, Post Editor, Profile, Application, Character Sheet, Inventory, Shop, Combat, Modal, Navigation, Header and Statistics; dynamic Ajax and content-only responses, disabled owner components inactive. Select registered component, variants/states, widths and container context. Readonly simulated actions, keyboard navigation, focus visibility, contrast, loading/error feedback, meaningful names, RU/EN, reduced-motion. Preview trusted code only separately isolated as [Security](ATF_SECURITY_ARCHITECTURE.md). Адресные автоматические, интеграционные и браузерные проверки выполняются в Studio Completion. Итоговую ручную приёмку на реальных страницах проводит владелец. Record decision IDs and open statuses per [Roadmap](ATF_IMPLEMENTATION_ROADMAP.md).

## RECOVERY-08 · Рабочая область и редакторы

Вверху Workspace находятся действия с черновиком и входы в сборки, публикацию и историю. Слева находятся сценарии и компоненты текущей страницы. Справа сохраняется инспектор выбранного компонента при обновлении того же документа. Inspector показывает источник заданного значения, переходы к родителю и вложенным компонентам, профильные редакторы и объяснение защищённых свойств. Технические сведения о токенах доступны в раскрываемых разделах Advanced. На узких экранах панели переходят в обычный поток.

В Forum Preview доступны «Вписать», 100%, ручной масштаб 25–200% с шагом 5%, процент и расширение Preview. В режиме вписывания допускается меньший визуальный масштаб. Внутренняя ширина остаётся заданной шириной viewport. При обновлении того же сценария используются последние координаты прокрутки подтверждённого канала и адрес выбранного компонента.

Если ревизию нельзя открыть, Workspace сохраняет навигацию и доступ к истории. Несовместимое локальное правило блокирует свою форму, а Inspector предлагает восстановить наследование для компонента. Preview применяет базовое представление для проблемного компонента. Код диагностики связывает сбой с этапом загрузки или запроса в журнале PHP.

Библиотека использует горизонтальный ряд категорий. Загрузка из редактора медиа сохраняет идентичность ресурса или тип новой записи. После проверки производная доступна для просмотра и привязки при сохранении новой ревизии. Исходник SVG редактируется через существующий Expert с отдельными правами. Предпросмотр проверенных изображений и SVG имеет светлый, тёмный и прозрачный фон и масштаб.

Публикация показывает состояние семейства, активный снимок, конфигурацию Runtime и фактические блокеры действия. Общая геометрия и доступность пользовательского выбора зависят от действующего контракта Runtime. Решение D10 для закрытого хранения действует независимо от опубликованных производных.


## Studio Completion · Проверяемые пользовательские сценарии

Обязательный цикл каждого инструмента — найти по понятному имени, изменить визуально, увидеть результат, сохранить, открыть повторно, исправить ошибку и вернуться или отменить изменение. Черновик и история общие для режимов. В обычных формах используются локализованные имена и сообщения RU/EN, а коды, сырые параметры и JSON доступны только в профильных экспертных или технических сведениях. Общая доступность включает клавиатуру, устойчивый фокус и reduced motion.

| Область | Поведение |
|---|---|
| Каталог и публикация | Карточка отображает активный снимок, доступность в пользовательской панели, глобальное состояние Runtime и причины блокировки раздельно. Публикация применяется к принятому hash. Видимость переключается отдельным действием с ACL и подтверждением. |
| Выбор ресурсов | Сначала семейство, затем совместимые ревизии пресетов, фонов, шапок, материалов, рамок и других применимых ресурсов. Отключение совместимости объясняет fallback и сохраняет прежний выбор. |
| Файлы, SVG, элементы | Файловый менеджер показывает реально управляемые файлы, использование, стадию обработки и безопасные миниатюры. SVG Studio показывает проверенную производную, роли и размеры. Библиотека элементов позволяет выбрать и назначить ревизию в нужный слот с возвратом в семейство. |
| Рамки и материалы | Слои и геометрия редактируются визуальными полями, включая модульные части, материалы, текстуры и безопасные зоны. Замеры нескольких ширин и Preview выбранного экземпляра отражают сохранённый результат. |
| Эффекты и политики | Animation Studio показывает фактическое выполнение с паузой и повтором. Редакторы политик показывают источники наследования и сброс для семейства, категории и форума. Пропавший внешний провайдер объясняется в связанном инструменте. |
| Безопасный Expert | Доступные CSS/SVG/декларативные шаблоны и схема работают в том же черновике с отдельными правами. Статус Trusted JavaScript отображается и проверяется отдельно от доступности безопасного Expert. |

### Оформление ACP и состояния доступности

Семейства, библиотека и управление используют одни и те же панели, кнопки, иконки и цвета AF ACP. Текущий раздел отмечается текстом и состоянием ссылки. В Workspace название и состояние ревизии, режимы редактирования и команды публикации занимают отдельные группы. Подписи и кнопки переносятся по ширине области ACP. Таблицы библиотеки и файлов прокручиваются в собственной области, доступной с клавиатуры. Пустая папка и пустой результат поиска имеют отдельные подписи. Панель сохранения показывает локальные правки, ожидание подтверждения сервера, подтверждённое сохранение или ошибку.

Готовность Studio показывает обычные состояния редактора, хранилища, фоновой задачи, медиа, доверенного предпросмотра и публичного применения. Для ограничения выводятся причина, доступные функции и действие по фактическому допуску. Сведения об окружении, компонентах, бюджете, причинах ошибок и аудите раскрываются отдельно. Исходники принятой сборки остаются доступны с правом CSS. Технические сведения о файлах и сравнение структур пакетов раскрываются по запросу.

Задачи, зависимости и критерии проверки закреплены в [roadmap Studio Completion](ATF_IMPLEMENTATION_ROADMAP.md#5-studio-completion).
