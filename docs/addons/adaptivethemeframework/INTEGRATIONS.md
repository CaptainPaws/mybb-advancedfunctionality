# Adaptive Theme Framework — интеграции

ATF владеет page shell, slots, modal, template lease/restore и визуальными семействами. AFN владеет header content, Menu — навигацией, APUI/APF/Appearance/AET — своими данными. Theme Studio активен; production/runtime и Trusted JS выключены; не удалять legacy без разрешения.

Изменение legacy ownership и MyBB template выполняется в одной транзакции на шаблон на поддерживаемой схеме. Проверка отличает конфликт identity от успешного release. Штатные действия ACP подготавливают только три участвующие таблицы, переводя MyISAM в InnoDB перед транзакцией.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedelementtheme](../advancedelementtheme/README.md), [advancedprofilefields](../advancedprofilefields/README.md), [advancedappearance](../advancedappearance/README.md), [advancedprofileui](../advancedprofileui/README.md), [characterworkflow](../characterworkflow/README.md), [advancedthreadfields](../advancedthreadfields/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ATF_IMPLEMENTATION_PROGRESS.md](../../ATFThemeStudio/ATF_IMPLEMENTATION_PROGRESS.md)
- [README.md](../../ATFThemeStudio/README.md)
- [ATF_FRAME_GEOMETRY_CONTRACT.md](../../contracts/ATF_FRAME_GEOMETRY_CONTRACT.md)
- [ATF_GLOBAL_MODAL_CONTRACT.md](../../contracts/ATF_GLOBAL_MODAL_CONTRACT.md)
- [ATF_MODCP_ARCHITECTURE_NAVIGATION_CONTRACT.md](../../contracts/ATF_MODCP_ARCHITECTURE_NAVIGATION_CONTRACT.md)
- [ATF_PAGE_SHELL_CONTRACT.md](../../contracts/ATF_PAGE_SHELL_CONTRACT.md)
- [ATF_PRIVATE_MESSAGING_MIGRATION_CONTRACT.md](../../contracts/ATF_PRIVATE_MESSAGING_MIGRATION_CONTRACT.md)
- [ATF_TEMPLATE_COMPATIBILITY_CONTRACT.md](../../contracts/ATF_TEMPLATE_COMPATIBILITY_CONTRACT.md)
- [ATF_UCP_ARCHITECTURE_NAVIGATION_CONTRACT.md](../../contracts/ATF_UCP_ARCHITECTURE_NAVIGATION_CONTRACT.md)
- [ATF_USERLIST_MIGRATION_CONTRACT.md](../../contracts/ATF_USERLIST_MIGRATION_CONTRACT.md)
- [ATF_VISUAL_FAMILY_CONTRACT.md](../../contracts/ATF_VISUAL_FAMILY_CONTRACT.md)
- [ADAPTIVE_THEME_FRAMEWORK.md](../../design/atf/ADAPTIVE_THEME_FRAMEWORK.md)
- [ATF_ACS_UI_01_THREAD_DISPLAY.md](../../design/atf/ATF_ACS_UI_01_THREAD_DISPLAY.md)
- [ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md](../../design/atf/ATF_CHARACTERSHEETS_WORKFLOW_FRONTEND_CONTEXT_MATRIX.md)
- [ATF_KB_ABILITIES_PICKER_02.md](../../design/atf/ATF_KB_ABILITIES_PICKER_02.md)
- [ATF_ORNATE_FRAME.md](../../design/atf/ATF_ORNATE_FRAME.md)
- [ATF_PAGE_SHELL_IMPLEMENTATION_SUMMARY.md](../../design/atf/ATF_PAGE_SHELL_IMPLEMENTATION_SUMMARY.md)
- [ATF_PIN_FIRST_POST_IMPLEMENTATION.md](../../design/atf/ATF_PIN_FIRST_POST_IMPLEMENTATION.md)
- [ATF_VF_01_1_GOTHIC_DESIGN.md](../../design/atf/ATF_VF_01_1_GOTHIC_DESIGN.md)
- [ATF_VF_01_2_GOTHIC_INTEGRATION.md](../../design/atf/ATF_VF_01_2_GOTHIC_INTEGRATION.md)
- [ATF_VF_01_R1_GOTHIC_CORRECTION.md](../../design/atf/ATF_VF_01_R1_GOTHIC_CORRECTION.md)
- [ATF_VF_02_1_GRIMDARK_DESIGN.md](../../design/atf/ATF_VF_02_1_GRIMDARK_DESIGN.md)
- [ATF_VF_02_R1_GRIMDARK_CORRECTION.md](../../design/atf/ATF_VF_02_R1_GRIMDARK_CORRECTION.md)
- [ATF_VF_03_1_FANTASY_DESIGN.md](../../design/atf/ATF_VF_03_1_FANTASY_DESIGN.md)
- [ATF_VF_03_R1_FANTASY_REWORK.md](../../design/atf/ATF_VF_03_R1_FANTASY_REWORK.md)
- [ATF_VF_04_1_CYBERPUNK_DESIGN.md](../../design/atf/ATF_VF_04_1_CYBERPUNK_DESIGN.md)
- [ATF_VF_04_R1_CYBERPUNK_GEOMETRY.md](../../design/atf/ATF_VF_04_R1_CYBERPUNK_GEOMETRY.md)
- [ATF_VF_05_1_ASTRAL_DESIGN.md](../../design/atf/ATF_VF_05_1_ASTRAL_DESIGN.md)
- [ATF_VF_06_1_MINIMAL_DESIGN.md](../../design/atf/ATF_VF_06_1_MINIMAL_DESIGN.md)
- [stage6-atf-surfaces-hot-path.md](../../design/atf/stage6-atf-surfaces-hot-path.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## ACP Theme Studio

Маршрут `atf_tab=studio` показывает каталог семейств. `snapshot` выбирает рабочую ревизию, `studio_area=library` открывает ресурсы, `studio_area=manage` — административные операции. Допустимые ссылки на прежние результаты и ресурсы открывают соответствующие разделы. Каталог использует реестр Legacy и существующие ревизии Studio. Создание и копирование остаются операциями `studio_v1`. Карта точек расширения Appearance и ATF находится в [отчёте RECOVERY-UI](../../ATFThemeStudio/reports/RECOVERY-UI.md#8-atf-ts-recovery-02--каталог-семейств-и-карта-advancedappearance).

Файловый менеджер Studio использует настроенный MyBB uploads и штатные Media, Storage и Catalog. Разрешение assets управляет редактированием, delete требуется для удаления и очистки. Оригиналы и карантин остаются закрыты. Gallery и AF_LocalFonts сохраняют собственные области и жизненный цикл. После штатного обновления схемы отдельной команды установки не требуется. [Контракт D11](../../ATFThemeStudio/ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d11--хранение-ресурсов-и-выдача).

Для обычной публикации Studio использует D11 и существующую задачу AF/MyBB. MyBB выдаёт только принятые публичные CSS и производные. AdvancedMenu получает только разрешённые опубликованные семейства. AFN сохраняет своё исходное содержимое и применяет допустимую визуальную проекцию принятой сборки. Точная выдача не проходит через HTML-фильтры вывода AF. Trusted JavaScript по-прежнему имеет отдельный контур. [Публикация и доставка](../../ATFThemeStudio/ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#публикация-и-доставка-complete-02).


Готовность Studio использует текущие проверки схемы, частного хранилища, очереди MyBB, доступа к Preview и публичной доставки. Карточки предоставляют переходы к исправлению в доступных разделах ACP. Технические подробности раскрываются на месте. Общий интерфейс использует компоненты AF ACP и существующий черновик. [Спецификация интерфейса](../../ATFThemeStudio/ATF_STUDIO_UI_SPECIFICATION.md#оформление-acp-и-состояния-доступности).

### Перенос семейства и проверки COMPLETE-15

Пакет сохраняет визуальную проекцию и её зависимости. Содержимое AFN, навигация AdvancedMenu, профили Appearance, стили ElementTheme и игровые данные остаются у штатных владельцев. Зависимости зарегистрированных компонентных правил включаются в список необязательных аддонов. При отсутствии провайдера правила остаются в проверенном архиве для последующего восстановления через существующий сценарий Studio. Gallery обслуживает медиатеку и выдаёт свой CSS и JavaScript при наличии точки входа, в том числе редактора аватара ATF. Шрифты остаются в AF_LocalFonts. Очередь использует штатную задачу AF/MyBB. [Контракт пакетов](../../ATFThemeStudio/ATF_ASSET_PACKAGE_SPECIFICATION.md#перенос-семейства-и-оформления-форумов).

Локально проверены нативные поверхности Preview, общая модалка, условная доставка Gallery и Visual API, кэш ElementTheme в пределах запроса и обработка пакета задачей MyBB. Матрица установленных интеграций на WARP остаётся открытой. [Результаты COMPLETE-15](../../ATFThemeStudio/ATF_IMPLEMENTATION_PROGRESS.md#atf-ts-complete-15--интеграции-пакеты-и-переносимость).

С ATF 0.49.46 незавершённые операции видны в общей диагностике Core. План подготовки использует реальные имена таблиц из ATF helper. Если нужны преобразования, ACP показывает план, требования к копии и последствия, затем проверяет CSRF, права, владельца и ревизию под блокировкой. Сценарий возобновления использует текущие движки. [Обновление и восстановление](../../ARCHITECTURE.md#обновление-mybb-и-восстановление).
