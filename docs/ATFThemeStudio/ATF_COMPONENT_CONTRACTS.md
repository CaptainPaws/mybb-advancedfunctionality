# ATF Component Contracts

Статус: целевой контракт 1.0, конкретизация [Master](ATF_THEME_STUDIO_MASTER_SPEC.md) (TS-A07–A16, A32–A42, A46–A49, A53–A64, A90–A92, A103–A104, A137–A139, A157–A163, A174, A184–A185). Существующие [Visual Family](../contracts/ATF_VISUAL_FAMILY_CONTRACT.md), [Frame Geometry](../contracts/ATF_FRAME_GEOMETRY_CONTRACT.md), [Page Shell](../contracts/ATF_PAGE_SHELL_CONTRACT.md), [Template Compatibility](../contracts/ATF_TEMPLATE_COMPATIBILITY_CONTRACT.md) и [Global Modal](../contracts/ATF_GLOBAL_MODAL_CONTRACT.md) действуют до согласованной миграции. Примеры ID/полей ниже — проектные.

## 1. Владелец, модель и композиция

ATF владеет presentation, общими UI-ролями, материалами, токенами, геометрией, визуальными шаблонами, иконками и адаптивными правилами. MyBB/addon владеет данными, функциональным markup, авторизацией, состояниями бизнес-процессов и обработчиками. Компонент — стабильное определение; экземпляр — конкретные данные/контекст. Нельзя оформлять каждый экземпляр произвольным конкурирующим CSS. Перерисовка из AJAX использует те же контракты. Декларация компонента описывает ID и версию, owner, тип, параметры и schema, роли токенов, варианты/размеры, состояния, обязательные/опциональные слоты, допустимые layout-параметры, ресурсы, criticality, native semantics и asset context. Данные не пересекают границу владения.

Пример:
```json
{
  "id": "atf.card.character",
  "version": 1,
  "owner": "advancedcharacters",
  "type": "composite",
  "variants": ["standard", "compact", "featured"],
  "states": ["default", "hover", "selected", "disabled"],
  "slots": {"avatar":{"required":true},"title":{"required":true},"metadata":{"required":false},"actions":{"required":false}},
  "frameRole": "card",
  "criticality": "presentation"
}
```
A160 пример, не новый существующий API. Связать с текущей registry owner::key, slot, renderer/html, sortorder, visibility, context, assets, legacy. Не регистрировать повторно одну identity; несовместимая версия — diagnostics; disabled owner inactive, сохраняет настройки. Различать каталог visual-role и текущий функциональный slot provider (расширить метаданные или связать одно определение, не запускать два renderer). Подготовленный view model экранируется по контексту; HTML владельца проходит действующий безопасный контракт, не принимается из JSON. Registry читают Studio, Runtime, Playground и Coverage.

### Действующий контракт Studio V2

`VisualContract::register()` хранит метаданные в существующей записи AF `owner::key`. Версии 1 и 2 принимаются явно. В V2 `tokens` связывает разрешённое визуальное свойство с совместимым типом 02.1. `frameRole` передаёт роль потребителю геометрии. В слотах `kind` ограничивает форму данных, а `protected` фиксирует положение защищённых действий. Ссылки в типизированной модели допускают относительный маршрут MyBB. Нативные формы и бизнес-действия остаются у владельца.

`RuntimeV1::component(id, context)` вызывает тот же renderer, что и `slot()`, через фильтр владельца, контекста и видимости AF. Контекст `response` устанавливает вызывающая сторона. Целевой AJAX-рендер получает те же подготовленные данные и шаблон. Записи нативных адаптеров добавляют в реестр сведения о существующем рендерере. Замену нативной разметки через эти записи контракт не разрешает.

### Visual API и границы событий

`ATF.visual` читает эффективное семейство, разрешённые CSS-токены и визуальные предпочтения. `ATF.components` управляет экземплярами и их scoped cleanup. `ATF.assets.ensure('modal')` использует только предварительно разрешённую AF-декларацию, без произвольных URL. `ATF.effects` выполняет зарегистрированные визуальные эффекты только в пределах активного компонента. `ATF.events` и `ATF.diagnostics` сообщают о жизненном цикле и проблемах доставки. Данные и допустимость действий остаются у владельца компонента.

Серверные хуки `af_atf_<entity>_<operation>` получают `{version: 1, name, facts}` после подтверждённого изменения. Клиентские события используют отдельный словарь с двоеточиями. Ошибка слушателя не является ошибкой выполненной операции. Полный набор подключённых событий и сценарии проверки указаны в [отчёте 02.4](reports/02.4.md#rec-02--доставка-lifecycle-и-события).

## 2. Токены, материалы, рецепты (A11–A13, A45–A48, A53–A54, A157)

| Уровень | Назначение | Ограничение |
|---|---|---|
| Primitive | Цвет, длина, число, шрифт, ресурс, материал | Тип/единицы/границы заданы схемой |
| Semantic | Accent, surface, text, border, focus, success/warning/error | Семантика стабильна при смене темы |
| Component | button-bg, frame-material, input-error | Ссылки только на разрешённые токены и состояние |
| Context | postbit, sheet, modal, adaptive override | Только разрешённые локальные значения |

Существующие CSS variables ATF переиспользуются/сопоставляются, не переименовываются массово. Типизированное значение либо literal, либо typed reference; циклы и несовместимый тип блокируют compile. Token Manager: Color, Dimension, Typography, Border, Shadow, Gradient, Motion, Asset, Boolean, Composite; искать/фильтровать/группировать, переименовывать только с обновлением всех ссылок. Inspector показывает effective value, источник (base/parent/family/palette/variant/state/context), dependents, reset restores inheritance, не копирует текущий literal. Palette не меняет дерево/металл/камень, кроме явно разрешённого оттенка поверхности; color semantics HP/MP, rarity, success/error, element принадлежат назначению. Материал повторно используемая сущность: base color, highlight/shadow, gradient/texture, opacity/noise/repeat, edge/depth, ресурсные ссылки, ограничения; recipe — именованная комбинация токенов, material, effects, decorative components; reuse revision-pinned references. Редактор изменяет config, не сгенерированный CSS.

## 3. Каталог состояний и вариантов (A33–A37)

Каталог расширяемый, не исчерпывается примерами. Каждое семейство наследует ATF Base до собственного override, поддерживает все состояния контракта.

| Роль | Варианты (пример A35) | Состояния/защита |
|---|---|---|
| Button | Primary, Secondary, Ghost, Danger, Icon | default/hover/active/focus/disabled/loading; недоступность и focus очевидны |
| Input, select, textarea, checkbox, radio | Standard/Search/Compact, типы native | focus, invalid, disabled, readonly, required; ошибка не только цвет |
| Card | Standard, Interactive, Selected, Featured | hover/selected/disabled; интерактивность только если разрешена владельцем |
| Panel | Standard, Ornate, Compact | раскрытие/закрытие, empty/loading/error где применимо |
| Frame | Page, Section, Card, Avatar, Modal | safe geometry by role; no interception |
| Badge/chip, tooltip, status | Neutral, Accent, Success, Warning, Danger | доменные семантики не override палитрой |
| Separator | Plain, Ornamental, Section | geometry/layer order |
| Avatar | Square, Rounded, Circle | корректное кадрирование и fallback |
| Modal | Small, Medium, Large, Fullscreen | focus trap/return, close, blocking states и semantic roles |
| Navigation, tabs, pagination | Desktop/mobile/drawer | selected/current, focus, disabled; не заменять ссылку div |
| Table, form, list, forum/thread tiles | grid/full/compact where defined | headers, row grouping, empty/error, keyboard |
| Progress/resources, game cards | HP/MP, rarity, item slots | игровой смысл, locked/selected; ATF только neutral envelope |

State composition: base → variant → state → allowed contextual overrides → protected functional state; combined selectors explicit (disabled defeats hover/action, focus visible). При отсутствии необязательной custom state — base; отсутствие обязательного base — блок publish. Размеры/варианты не меняют функциональное назначение.

## 4. Layout & templates

Primitive: button, icon, input, badge. Composite: forum tile, character card, postbit, profile header, modal. Layout: index grid/full, header, thread, profile. Registered named slots with mandatory flag, order/rules, min/max, data scope. Composite editor changes placement/presentation, not raw application markup. Grid/Flex/Stack/Inline/Container and restricted Overlay (A57); no deletion/auth reordering of required controls, hidden errors, duplicate IDs, or arbitrary HTML. Preserve semantic DOM ordering, native forms field names/method/action/CSRF and permission providers. Functional controls (login/register/logout, moderation, CSRF, publish, inventory/ACS) protected; layout rules cannot mask or alter IDs/classes relied by owner. Grid and full-width remain global user choices; family sets styles of both. Responsive partial overrides viewport and container; do not fork whole template for each viewport. Visual scope context restricted to registered component, no page-global personal style.

## 5. Геометрия рамок (A38–A39, A47, A91–A92, A162)

Current code: `frames.php`, `af_atf_component_frame(role, family)`, `af_atf_frame_symbol`, sprite/role composition declared in `visual-families.php`. Keep existing sprite and `.atf-frame` contract; symbolic roles page/category/forum/card/statistics/metric/navigation/drawer/modal/separator/forum-status. See existing Frame Geometry contract for exact custom properties, anchors, orientation and allowed pieces.

Geometry passport: role, SVG viewBox, intrinsic bounds, render size (typed dimension min/max), anchors and joint/tangent orientations, edge thickness, safeInsets, visual/overflow bounds, stretch mode, repeat mode and texture origin/phase, mirror, responsive rules, layer. Frame Builder independently selects compatible corners, rails, central nodes, overlay, background, texture and material. Coordinates are local, not % inherited from whole page. Distinct corner size/edge thickness; stretch/repeat only declared edges, no forced stretching corner or central ornament. Corners/rails must match anchors, material and texture, not arbitrary per-page negative offsets. Safe content area derived from contract, never overlay interactive elements. Preserve approved artistic resources during migration.

Frame Builder stores authored coordinates relative to a nominal component size. A width rule can replace geometry, safe insets and overhang. The build checks both axes at each interval boundary and freezes placement for the Runtime. Fixed pieces retain proportions, attached pieces follow the selected edge, and a repeated rail keeps its tile period while its length changes. A complete approved SVG can be fitted as a single rear layer. The Runtime measures the component, selects the verified interval and interpolates its geometry. Rear artwork and the material are drawn below the component content. Foreground artwork is inert and clipped at the approved overflow boundary. A component outside its validated dimensions uses the packaged frame. Existing fixed-size decoration builds retain their Runtime projection.

A composed resource uses Catalog type `frame`. Its revision contains the composition, material, effect and references to the exact media, texture and accent revisions. A family can open a compatible revision, adapt it to a role and save the resulting role in its draft. The draft and published build pin their resource dependencies through the existing reference graph.

Local layering: surface/background → rear decor → edge/rail → content → foreground ornamental node → protected interactive/focus. Sprites decorative aria-hidden, pointer-events:none, stable SVG ID namespace; global overlay/modals governed by existing modal contract. Clip only according to role; do not cut intended foreground stone. Test manual at 320/390/834/1440 and fractional zoom/DPR; compare edge joints/line thickness, avatar/frame and modal safe zones. Inspector previews sizes/orientations, mismatch diagnostics, highlighted bounds; technical geometry validation is not artistic acceptance.


### Паспорт рамки v2

Если поле `version` отсутствует, действуют координаты и направления паспорта v1. В v2 `minSize` и `maxSize` ограничивают фактический размер компонента. Без них используется заданный размер рецепта. `responsive` задаётся объектом с числовыми ключами максимальной ширины. Первая подходящая точка переопределяет только `safeInsets`, `overflow` и/или `pieces`.

`Geometry::resources()` возвращает ViewBox, intrinsic size, роль и режимы детали из доверенного упакованного спрайта. `bounds` задаются в осях компонента, `viewBox` и якорь — в исходных осях детали. Разрешены повороты на четверть оборота и отражения `none/x/y/both` с учётом ограничений ресурса. `attach` задаёт поведение по двум осям: `start/center/end/fill`. Заполнение доступно только на оси растягиваемой или повторяемой грани после поворота. `scaleLimits` ограничивает фактический масштаб относительно исходного размера. `visualBounds` ограничивает видимую область внутри ViewBox. У периодической грани используются полный ViewBox и собственный период при заданном поперечном масштабе.

Якорь в v2 задаётся как `[x, y, dx, dy]` в координатах ресурса. Движок переводит точку и касательную в координаты компонента, затем сверяет совпадение точек, противоположные касательные, материал, толщину и фазу. Фаза вычисляется по координате на рейке относительно `textureOrigin`, заданной в локальных CSS-пикселях, с учётом `phase` и периода. Некорректный конкретный размер отклоняется и после успешной проверки контрольных размеров при компиляции.

`Renderer::frame()` использует тот же план в инспекторе, Playground и специализированном входе Visual API. Декорации ограничены заявленным overflow. Содержимое в отдельном слое сохраняет обычное течение и клавиатурный фокус. Ориентация проверяется до вывода SVG. `Compiler v9` закрепляет паспорт, проверенный план, материал и дайджест упакованного спрайта. Старые артефакты сохраняют проверяемость. Штатные композиции шести семейств остаются в своём реестре и выводятся прежним SVG/CSS-путём.

### Материалы (COMPLETE-08)

Recipe хранит необязательный паспорт поверхности `finish`. Он задаёт сплошную заливку или градиент с 2–8 остановками, центр радиального градиента, положение текстуры, смешивание и параметры теней. Повторение, масштаб, прозрачность, блик, шероховатость и шум используют существующие поля материала. Цвет канала или остановки может быть задан явно, взят из цветов семейства до применения пресета или разрешён из текущего пресета. Token Manager формирует переменные обеих областей. Старые материалы без `finish` интерпретируются по исходному контракту.

Материал сохраняется как ревизия Catalog `material` и закрепляет точную ревизию текстуры. Редактор семейства может подключить материал к палитре компонентов или назначить поверхность по умолчанию. Frame Builder использует тот же материал для подложки и допускает нанесение на выбранные детали по маске исходной формы. Компонентные правила сохраняют область применения и проверяют совместимость до записи. Редактор и Preview используют Recipe для формирования тех же CSS-свойств, что и Compiler. Опубликованный CSS обращается к проверенной производной D11 по неизменяемому имени. Новая ревизия ресурса доступна для явного назначения, а существующая публикация сохраняет закреплённую ревизию.

### Управляемые эффекты (COMPLETE-09)

Animation Studio использует `animations.atf.managed` для назначений компонентов. Тип, триггер, состояние, направление, интерполяция и числовые пределы проверяются штатным VisualPolicy. Семейство может сохранить своё правило, наследовать родительское или явно отключить его. Замена обновляет правило целиком. Отключённое правило исключается из опубликованной проекции.

В Asset Library настройки эффекта хранятся в неизменяемой ревизии типа `animation` или `effect`. Коллекции Asset Library объединяют несколько таких настроек. Назначение закрепляет совместимую ревизию, а локальная копия параметров доступна для дальнейшей правки. Существующие записи используют прежний набор параметров и могут быть открыты в редакторе.

Playground, изолированный образец ACP и публичный форум используют один каталог Managed Effects Runtime. Шесть одновременных декоративных эффектов доступны в полном режиме и три в умеренном. Минимальный режим и `prefers-reduced-motion` подавляют эффекты. Циклы и мерцание имеют минимальную длительность 800 мс. За пределами видимой области и при удалении компонента работа завершается, временные слои убираются. Декоративные слои игнорируют события указателя.

## 6. Personal & element policies (A03–A04, A14–A16, A62–A63, A133–A134)

Adaptive: owner cosmetics translated into current viewer family within allowed token/slot assignments. Personal: independently selected personal preset rendered inside authorized component scope, subject to viewer opt-out, access, entitlement and criticality. Viewer opt-out always uses own family base; no revoking cosmetics or changing stored owner preference. AdvancedAppearance owns assignments, presets, images/crop, entitlements/slot grants, post masks and editing rights; ATF owns visual template, composition/frame, tokens, fallback. Existing [Appearance surfaces](../contracts/ADVANCED_APPEARANCE_SURFACES.md) and [personal presets](../contracts/ADVANCED_APPEARANCE_PERSONAL_PRESETS.md) respected.

AET owns canonical game element/palette/icon/effects semantics; ATF policy determines scope:
| Context | Allowed |
|---|---|
| Forum outer shell, navigation, general buttons | None |
| Postbit/profile | Element icon/chip, local color; no material/common background replacement; default no animation |
| Personal avatar/decor | Only permitted scoped recipes |
| Application, character sheet | Full thematic visuals within bounded sheet and motion policy |
| ACS/abilities/items | Domain effect/semantic color, general chrome ATF |
Motion preference Full/Moderate/Minimal, OS reduced-motion and safety priority; stop animations offscreen/removed, with low-performance fallback. No effect changes stat/HP/action eligibility.

The active family build carries resolved personal, element and forum policies. Publishing records them with the existing appearance projection and immutable D11 resource references. Runtime attaches rules to the native surface after its owner resolves identity and permissions. The viewer’s UI theme, a thread author’s thread pack and a post or profile owner’s preset have independent scopes. An explicit Personal rule permits an approved preset in the allowed aspects. Adaptive uses the family’s presentation on the surface. The visitor’s opt-out bypasses the owner preset. Partial aspect permissions use structured settings. Owner CSS that spans several aspects requires all permissions and Full motion. The tightest viewer and policy motion limits apply, including the local ElementTheme ceiling.

Forum appearance resolves in this order: family tokens and recipe, registered component styles, the nearest applicable category rules, then the specific forum rule. Each level overrides only the properties it defines. A child family first resolves fields from its pinned parent snapshot. The native index and forum heading consume those values on MyBB’s permission-checked markup. Frame and material use existing renderers. A local animation takes precedence over the registered component’s animation and shares the existing motion budgets. Local media can explicitly suppress an inherited image or ornament. Legacy forum art remains a fallback until a family rule replaces or suppresses it.

Import a previous MyBB card image through the media queue. The validated derivative, not the old filename, becomes the revision pinned to the family draft. Legacy image controls and the original MyBB field remain available. Studio backups keep local instance IDs. A portable family archive uses an explicit destination mapping for each source category or forum.

## 7. Integration and coverage

Re-use [global inventory](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/audits/ATF_GLOBAL_COMPONENT_INVENTORY.md) and [unification audit](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/audits/ATF_VISUAL_UNIFICATION_AUDIT.md). Register common primitives, composite and specialized roles under owner; adapter wraps old call (e.g. frame) while resolves single new renderer. No two frame/shell owners; no duplicate sprites/assets. Disabled addon retains visual config inactive. Each coverage record: route/context, surface ID, owner, contract version, source reference, render mode (full/AJAX/modal/content-only), status Legacy/Adapter/Registered/Migrated/Verified/Blocked, reason, last manual acceptance reference. Status per integration, not percentage of CSS; show denominator and exclusions. Existing unification in source not installed verified.

В Workspace адаптивная композиция рамки вставляется в штатный слот компонента. Preview использует Geometry/Renderer и те же треки, что опубликованная сборка. Карточка сохраняет положение в сетке и получает рамку по фактическим размерам. Редактор сообщения и статистика используют презентации ATF, анкета использует шаблон и разметку AdvancedThreadFields в контейнере CharacterSheets, результат боя использует AF_ACS_CombatCard. Данные для сценариев подготовлены отдельно от данных форума. Доступность анкеты зависит от включённых CharacterSheets и AdvancedThreadFields.

Playground uses real registered renderer + safe mock view models and state controls. Forum Preview uses same contracts in isolated context. No separate decorative demo HTML or live mutations. Required scenarios are defined in [UI](ATF_STUDIO_UI_SPECIFICATION.md) and [Master A180](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a180). Manual acceptance compare two accents same family, two families same accent, both layouts, focus and functional control behavior, AJAX rebuild, modal, personal opt-out/element policies, language. Record evidence per TS-A and surface; only owner can mark Verified.
