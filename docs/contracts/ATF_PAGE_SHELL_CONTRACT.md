# ATF page shell contract

Adaptive Theme Framework is the sole owner of the exterior frame, width,
padding and common responsive thresholds of standalone frontend pages.

```html
<div class="pun atf-page-shell">
    <!-- addon content -->
</div>
```

An existing semantic `main` with these classes is equally valid and must be
reused. Exactly one shell belongs to a document. Never insert a shell inside
another shell, or put one on AJAX fragments, iframe/modal content, dropdowns,
tabs, embedded CharacterSheets or postbit. A standalone CharacterSheets view
receives a shell; `embed`, `ajax` and `af_apui_surface=sheet` responses do not.
Appearance previews extracted from full ATF templates remove the shell classes.

The selector `body.atf-active .pun.atf-page-shell` owns geometry. Addons must
not introduce competing outer width/max-width, margin, padding, background,
border, radius or shadow. Semantic wrappers may remain as content. Inner
cards, sections, controls and component-specific responsive layouts retain
their own styles. When ATF is disabled, existing addon fallback styles remain.

An existing `pun.atf-page-shell` receives the shared SVG `pun` variant
during public rendering. For the standard internal MyBB routes covered by ATF,
the native `#content` can supply the shell when the theme has no ATF root.
The index keeps its separate forum section, statistics frame and hero.

The frame decorates the existing root. Its background is painted below the
content and only that paint is clipped to the corner geometry. The SVG sprite
is emitted once per document and shared by the shell, navigation and modals.
An existing sprite does not determine whether the shell already has its frame.
Do not emit a second exterior frame or introduce a new sprite for an addon.

## ACP configuration

The existing AF settings group is `af_adaptivethemeframework`. A validated editor
is available at Advanced functionality → Adaptive Theme Framework. It rejects invalid
ranges and ordering without updating settings. The normal MyBB settings group
also exposes the six keys. Values saved through that generic editor or directly
in the database are validated again before producing CSS: dimensions are bounded,
non-integer strings use defaults, and invalid breakpoint ordering uses the entire
480/768/1024 default triple.

| Setting | Default | Range / invariant | CSS variable |
| --- | --- | --- | --- |
| `af_atf_page_max_width` | 1200px | 800–1920 | `--atf-page-max-width` |
| `af_atf_page_padding` | 20px | 8–48 | `--atf-page-padding` |
| `af_atf_page_mobile_gutter` | 12px | 4–32 | `--atf-page-mobile-gutter` |
| `af_atf_breakpoint_tablet` | 1024px | 242–2560 | `--atf-breakpoint-tablet` |
| `af_atf_breakpoint_mobile` | 768px | 241–2559 | `--atf-breakpoint-mobile` |
| `af_atf_breakpoint_narrow` | 480px | 240–2558 | `--atf-breakpoint-narrow` |

Server invariant: `narrow < mobile < tablet`. No prior ATF width setting exists
in this checkout; 1200px retains its former 75rem design default at 16px.
Lifecycle registration preserves existing saved values and the enabled switch.
The desktop maximum includes padding (`border-box`): a 1200px setting yields
1200px exterior width when the available parent space permits it. At mobile
widths the shell reserves the configured gutter on both sides of its available
parent. Inner roots use their parent's content width.

A small server-generated style emits validated numeric `@media` conditions.
Tablet/narrow change shared component spacing; mobile switches shared grids and
page gutter; narrow switches shared buttons. Specific addon/component breakpoints
are intentionally retained. `@media (... var(...))` and viewport-detection JS
are not used.

## Delivery and ownership

The manifest attaches the base design system, ornaments, separators, scrollbars,
background layer and shared navigation globally to public ATF pages.
`forum-style.php` resolves the active preset and global background from the
current ATF configuration. Shared components should use the published design
tokens. For ordinary links, an explicit preset link color takes precedence over
the preset's light accent, which falls back to the general ATF accent. Local
character accents, group-name markup and semantic status colors can override
the shared foreground at their component boundaries.

Surface styles belong in `assets/surfaces/` and declare only the relevant
routes and actions in the manifest. `index.css` is attached to `index.php` and
owns the hero, categories, forum grid and statistics. Shared modal decoration
is loaded when its host detects a modal or trigger. AdvancedMenu owns the
navigation markup, access checks and actions. ATF supplies the frame, responsive
geometry and preset tokens. New addons should reuse these public contracts,
keep their own internal layouts and load their scripts on the routes that
actually use them.

Generated settings CSS is delivered by ATF's existing page-output hook in both
Theme and File modes.
It neither creates a bundle nor writes any Theme stylesheet. Normal AF source
sync preserves custom Theme styles; administrators must merge updated shell rules
into a customized old stylesheet when normal sync reports a manual override.
Update ATF through its normal lifecycle to register the settings and sync sources.
Addon page templates continue to use their existing owners and synchronization.
AdvancedRules 2.0 uses the same `rules_document` master template for Rules and
FAQ. The native `main.pun.atf-page-shell` supplies the existing page frame.
Legacy `rules_*` templates are retained; changes specific to those templates
can be ported to a theme override of `rules_document` during the upgrade.
MyBB core, AF core and permission decisions are unchanged.

New AF addons must declare frontend permissions in their manifest using
[FRONTEND_ASSET_MANIFEST_CONTRACT.md](FRONTEND_ASSET_MANIFEST_CONTRACT.md).
Do not add plugin-specific frontend rules to AF core. Use the existing template
or page renderer to establish the shell; reuse a shell supplied by the host.

## Page inventory

- Existing MyBB ATF roots: index, forumdisplay, showthread, member/profile and
  supported member forms, usercp, private, memberlist/userlist, newthread,
  newreply, editpost, modcp, moderation, polls, reputation and other already
  owned full-page seeds. Their HTML shells are reused.
- Appearance: apstudio/studio/workshop and fittingroom.
- KB and AdvancedCharacters: the shared KB full-page and edit renderers,
  including `kb.php`, `characters.php` and manifest-declared misc routes.
- Wanted: catalog, dossier and forms through its full-page renderer.
- Shop: hub, shop and management views using its existing full-page template.
- Inventory: inventory, abilities and inventories listing; entity iframes remain
  content-only.
- CharacterSheets: catalog and standalone sheet, excluding embedded responses.
- Gallery and Buddy: existing standalone template/renderer.
- Rules and FAQ: `misc.php?action=advancedrules` and `misc.php?action=advancedrules&document=faq`.
- Balance: standalone balance management shell only; mechanics unchanged.
- PostCounter: standalone activity and posts-by-user page templates only.
- Statistic remains an index component. AccountSwitcher and Alerts UCP already
  have canonical shells, which are reused.

Visual and functional acceptance belongs to the forum owner on installed MyBB.
This contract does not claim browser verification.

## Интеграция с композицией шапки AFN

Главная ATF сохраняет маркер `<!--atf-index-hero-->` и, в старых шаблонах, отдельные маркеры арта и рамки. Полный маркер получает готовую шапку. Раздельные маркеры используются при отсутствии полного. FastNews отвечает за опубликованный агрегат и права на контент, ATF — за размещение, локальные уровни наложения и ресурсы рамки. В зональном выводе отдельный слот FastNews замещается при наличии доступного блока новостей в композиции. Штатный вывод на других маршрутах принадлежит FastNews.

Реестр визуальных семейств принадлежит ATF. В этой поставке Gothic использует ресурсы WARP. Акцент меняет цветовые токены независимо от семейства. Сезонный декор, переключение семейства пользователем и оформление остальных компонентов не входят в этот контракт. Задняя и передняя области композиции зарезервированы внутри локального контекста шапки, где декор пропускает события указателя.

Адаптив зональной шапки использует измеренную ширину после геометрии page shell и навигационного поля. Изолированное окно ACP использует тот же рендерер, публичные стили ATF и правила геометрии страницы. При обновлении через штатную синхронизацию отдельно проверить пользовательские стили и шаблоны. Модель, инструкция обновления и ручная приёмка описаны в [контракте AFN](AFN_HEADER_COMPOSITION_CONTRACT.md#интеграционная-ревизия-afn-069).

Темы и разделы предоставляют слот `<!--atf-before-page-shell-->` между общим заголовком WARP и открывающим тегом PUN. Зоны опубликованной композиции входят в самостоятельный блок перед PUN. Хлебные крошки и содержимое остаются внутри PUN. Для ранее установленных шаблонов ATF удаляет старый внутренний маркер и вставляет композицию перед открывающим тегом уже разрешённой оболочки. Главная сохраняет свой HERO-слот перед декоративной секцией форумов. Видимость по-прежнему определяет FastNews, включая внутреннее действие MyBB `showthread.php?action=thread`.

## AdvancedChronology

The two standalone routes `chronology.php` and `episodechecker.php` use one
`main.pun.atf-page-shell` each. The embedded episode information uses the
existing MyBB thread and ATF `thread.before_posts` slot without an additional
shell. The addon delivers the shared structure stylesheet only for its rendered
standalone or threaded surface.
