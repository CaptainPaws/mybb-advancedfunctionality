# AdvancedAppearance — интеграции

Владелец визуальных пресетов, назначений, масок, slot grants и af_aa_active. ATF/APUI/AET рендерят, APF даёт avatar, AE — font API, ASB — содержимое подписи, Shop — выдача через согласованный owner API.

Legacy-коллизии назначений исправляются в ACP владельцем с сохранением исходных строк в закрытом архиве. Обычное назначение при коллизии возвращает диагностический отказ.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [advancedprofilefields](../advancedprofilefields/README.md), [advancededitor](../advancededitor/README.md), [advancedshop](../advancedshop/README.md), [advancedsignaturebuilder](../advancedsignaturebuilder/README.md), [advancedprofileui](../advancedprofileui/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ADVANCED_APPEARANCE_PERSONAL_PRESETS.md](../../contracts/ADVANCED_APPEARANCE_PERSONAL_PRESETS.md)
- [ADVANCED_APPEARANCE_POST_MASKS.md](../../contracts/ADVANCED_APPEARANCE_POST_MASKS.md)
- [ADVANCED_APPEARANCE_SHOP_SLOTS.md](../../contracts/ADVANCED_APPEARANCE_SHOP_SLOTS.md)
- [ADVANCED_APPEARANCE_STUDIO_CONTRACT.md](../../contracts/ADVANCED_APPEARANCE_STUDIO_CONTRACT.md)
- [ADVANCED_APPEARANCE_SURFACES.md](../../contracts/ADVANCED_APPEARANCE_SURFACES.md)
- [ADVANCED_APPEARANCE_WORKSHOP.md](../../contracts/ADVANCED_APPEARANCE_WORKSHOP.md)
- [advancedappearance-background-layers.md](../../design/appearance/advancedappearance-background-layers.md)
- [advancedappearance-postbit-studio.md](../../design/appearance/advancedappearance-postbit-studio.md)
- [apstudio-avatar-scaling.md](../../design/appearance/apstudio-avatar-scaling.md)
- [apstudio-mask-quick-edit-avatar.md](../../design/appearance/apstudio-mask-quick-edit-avatar.md)
- [apstudio-postbit-overlay.md](../../design/appearance/apstudio-postbit-overlay.md)
- [apstudio-postbit-preview-fields.md](../../design/appearance/apstudio-postbit-preview-fields.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Восстановление legacy-назначений использует owner advisory lock Shop/Inventory/Appearance, прежние ID и сверку сохранённого назначения, предметов, резервов, операций и slot grants. Снимок с изменившимися зависимостями отклоняется.

## Матрица поверхностей AA-COMPLETE-01

Все строки используют sparse JSON V2, `af_aa_studio_validate_components()`, общий список пресетов, `draft_json`, публикацию и отдельное назначение. `surfaces.php` задаёт поля UI, серверный allow-list и доверенный DOM selector. Схема допускает прежние поля существующих областей. Для новых областей разрешены конкретные параметры, перечисленные в реестре.

| Target и зона | DOM / владелец | Настройки и контролы | Preview → runtime | Назначение, права и состояние |
| --- | --- | --- | --- | --- |
| Postbit — акценты, верхняя и боковая панели, фон сообщения | ATF `.atf-post`, `__topbar`, `__sidebar-inner`, `__layout` | Цвет, прозрачность, изображение Gallery или допустимый URL, градиент, насыщенность, повторение, затенение и дымка. CSS variables ATF | `postbit_classic.html` → компилятор постбита и фоновые узлы ATF | `apui_postbit_pack`, автор или PID snapshot, Appearance/APUI/ATF, V2 без миграции |
| Postbit — оба аватара, имя, кнопки, сообщение, метаданные, статистика, поля APF и плашка | ATF слоты автора, реальные поля APF и APUI | Аватар/кадрирование, цвет, типографика и акценты по зоне. Две декоративные подписи плашки | Те же шаблон и адаптеры. Нативные данные и механика остаются у владельцев | Автор или PID snapshot, Gallery ownership и ATF policy; функциональная приёмка ожидается |
| Postbit — подпись, заголовок, подзаголовок, цитата, кнопки | `.atf-post__signature`, `.af-asb-signature__*` | Фон, типографика, цвета, свечение и hover/focus | Владелец ASB или нативная подпись → ATF disclosure и компилятор | Канонические настройки MyBB/ASB, пользовательский Canvas для постбита отсутствует |
| Profile — фон, hero, баннер, рамка аватара, имя, метаданные и статистика | `.atf-profile`, `.atf-profile-hero*`, `.af-apui-profile-stat*` | Слои фона, рамки, свечение, типографика, локальный акцент по зоне | `member_profile.html` и APUI hero → scope UID открытого профиля | `apui_profile_pack`, ATF/APUI, Gallery и AET по доступности |
| Profile — карточки, вкладки, инфобокс, данные, подпись | `.atf-profile__panel`, `.atf-profile-nav__item`, APUI character rows, ATF native и signature body | Панели, текст, ссылки и состояния. Подпись использует существующее содержимое | Собственный безопасный DTO у адаптеров ATF/APUI → реальные providers/visibility | Вложенный лист имеет свой scope. Для смены поведения вкладок действуют APUI ACL |
| Sheet — лист, summary, портрет, заголовки, характеристики и ресурсы | DnD `.af-cs-summary`/`.af-cs-attrs`; ARPG `.af-cs-arpg-top__right`/`.af-cs-arpg-panel--stats` | Фон, рамки, свечение и типографика по зоне. Семантические цвета ресурсов контролирует CharacterSheets | `charactersheet_inner*.html` и их блоки → `af_aa_surface_fragment()` | `apui_sheet_pack`, UID владельца после CS permissions |
| Sheet — вкладки, способности, таланты, экипировка и её слоты, карточки инвентаря, кнопки summary и ссылки описания | `.af-cs-tabs__nav`, `.af-cs-abilities`, `.af-cs-feats`, `.af-cs-equipment-wrap`, штатные ARPG-контейнеры, `.af-cs-equipment-item-card`, `.af-cs-slot--equipment`, `.af-cs-header-actions` | Декоративные панели и интерактивные состояния разрешённых вкладок и ссылок | В предпросмотре переключаются DnD/ARPG; живые блоки запрашивает CharacterSheets | В отдельном игровом инвентаре действует его собственный визуальный контракт. Приёмка lazy/AJAX/modal/iframe ожидается |
| Theme — фон, категории, карточки форума, строки тем и заголовки | ATF body, `.atf-background-layer--page`, `.atf-forum-card`, `.atf-topic-card` | Слои фона, рамки, свечение, типографика заголовков | Index/forumbit/topic templates → body class посетителя после сборки ATF | `appearance_ui_theme`, ATF, изоляция от TID, PID и canonical surfaces |
| Theme — панели навигации, breadcrumbs, пагинация, ссылки, кнопки списка тем | `.atf-breadcrumbs`, `.pagination`, `.atf-topic-list__actions` и toolbar | Панели, типографика и состояния фиксированных компонентов | ATF nav/threadlist templates → текущий посетитель | Политика ATF имеет приоритет; карта AdvancedMenu и содержимое AFN принадлежат своим провайдерам |

### Подтверждённые исходные дефекты

| Дефект | Подтверждение в исходниках и изменение |
| --- | --- |
| Миниатюра постбита у всех целей | Бывшая `mini()` читала только `topbar/sidebar/message`. Используются четыре схемы карточек. |
| Подготовка БД и шаблонов на фронтенде | Удалены вызовы подготовки из обоих frontend-рендеров. Предусмотрен отказ при неполной схеме. |
| Несовпадение политики в preview и на форуме | `af_aa_studio_preview()` теперь использует `af_aa_policy_settings()` и бюджет эффекта из общего адаптера. |
| Сохранение из двух открытых редакторов | Клиент передаёт ревизию, сервер проверяет её под блокировкой владельца. При конфликте доступна локальная копия. |
| Доступ к административному каталогу по одному факту строки в `adminoptions` | Маршрут использует выданное MyBB право `advancedfunctionality/index` либо super admin. При запросе ID в UI показывается каталоговая запись с `owner_uid=0`. |

## AA-UAT-01-18

Все сценарии требуют отдельного разрешения и изолированной копии MyBB. Столбец evidence указывает исходник для сверки. Фактических скриншотов, SQL-снимков и журналов выполнения этих сценариев пока нет.

| Сценарий | Предусловия | Действия | Ожидаемый результат | Фактический результат и evidence | Статус |
| --- | --- | --- | --- | --- | --- |
| AA-UAT-01 Мастерская и ACL | Два аккаунта, гость, бан, администратор с правом AF и без него | Открыть четыре target; проверить карточки, чужой ID, CSRF и права каталога | Доступные поверхности редактируются владельцем; чужие IDs, запреты и каталог обрабатываются по разрешениям | Функциональный результат ожидается. `studio.php`, `personal.php`, `af_aa_is_admin_user()` | NOT_RUN |
| AA-UAT-02 CRUD и черновики | Свободный и заполненный лимит, две вкладки одного аккаунта | Создать, переименовать, сохранить черновик, прервать сеть, открыть снова; сохранить разные ревизии; применить, скопировать, удалить, сбросить | Черновики изолированы; локальная копия восстанавливается; устаревшая запись отклоняется; публикация и применение различимы | Ожидается. `af_aa_personal_revision()`, `assets/studio.js` | NOT_RUN |
| AA-UAT-03 Постбит | Старый пресет, оба аватара, APF, плашки и ASB | Проверить слои, два аватара, состояние наследования и удаления, фокус подписи, длинное сообщение и sticky sidebar | Декоративные значения отображаются; аватары APF/MyBB и композиция форума сохраняются | Ожидается. `postbit_studio.php`, ATF postbit | NOT_RUN |
| AA-UAT-04 Профиль | Два владельца, вкладки, подпись и вложенный лист | Применить конфликтующие стили и открыть профиль с листом, modal и lazy tabs | Оформление профиля соответствует владельцу, разрешения и лист сохраняют свои параметры | Ожидается. `surfaces.php`, APUI profile providers | NOT_RUN |
| AA-UAT-05 Листы DnD/ARPG | Принятые анкеты обоих типов, лист доступный и закрытый | Сравнить настройки панелей и состояние ресурсов на странице, в профиле, AJAX, модали, iframe и после partial update | Живые данные и системные состояния сохраняются; scope применён к разрешённому листу | Ожидается. `af_aa_surface_fragment()`, CS `modules/render.php` | NOT_RUN |
| AA-UAT-06 Тема посетителя | Два разных посетителя, thread pack и постбиты | Настроить фон, форумы, темы, страницы и навигацию; открыть профиль и игровую тему | Оформление зависит от посетителя; TID, PID, AdvancedMenu и профили используют свои назначения | Ожидается. `af_aa_theme_pre_output()`, ATF background layer | NOT_RUN |
| AA-UAT-07 Parity | Одинаковые настройки в runtime и мастерской | Сопоставить computed CSS цвета, шрифта, фона, наследования, рамок и состояний для каждой области | Изменения одинаково интерпретируются общим pipeline при одинаковых policies; preview не запускает игровые операции | Ожидается. `af_aa_personal_compile_css()`, registry и preview helpers | NOT_RUN |
| AA-UAT-08 Gallery | Approved GIF, pending, чужой asset, quota limit, blacklist | Выбрать через все purposes, проверить GIF и варианты URL, удалить привязку и попытаться опубликовать pending | GIF сохраняет оригинал; чужая ссылка и pending publication отклоняются; открытие/preview не создают альбом | Ожидается. Gallery Media API, `af_aa_personal_decode()` | NOT_RUN |
| AA-UAT-09 Шрифты AE | Установленный и затем выключенный пользовательский шрифт | Сравнить предпросмотр, профиль, лист/фрагмент, постбит и тему, проверить fallback | Используется font CSS AE, при недоступном семействе наследуется системный шрифт | Ожидается. `af_aa_personal_fonts()`, `af_aa_studio_fonts_link()` | NOT_RUN |
| AA-UAT-10 ASB | Опубликованная подпись ASB, native fallback, скрытая подпись | Проверить постбит, профиль, preview и разрешённые фрагменты; сохранить внешний вид | Содержимое/видимость остаются у MyBB и ASB, стили затрагивают декоративную поверхность | Ожидается. ASB integrations и ATF signature surface | NOT_RUN |
| AA-UAT-11 PID-маски | Автор, модератор, AdvancedEditor, нативный черновик | New Thread/Reply, Edit, Quick Reply/Edit в SOURCE/WYSIWYG, AJAX, отмена, reset, ошибка маски после записи | Маска фиксирует snapshot; чужие записи защищены; ошибка маски не уничтожает опубликованный текст; доступна повторная попытка | Ожидается. `post_masks.php`, `post_mask_uow.php` | NOT_RUN |
| AA-UAT-12 Shop и слоты | Четыре товара, старые заказы, ограниченный Balance | Купить разные категории; повторить checkout/recovery; отключить провайдера; проверить возврат, нехватку средств и историю | Квитанции и история сохранены, выдача идемпотентна, ёмкости раздельны, частичных списаний нет | Ожидается. Appearance slot provider и Shop receipts | NOT_RUN |
| AA-UAT-13 Legacy | Каталоговые и купленные пресеты, форум в подкаталоге | Проверить `mode=catalog`, `do`, fittingroom и studio alias; открыть чужой ID, примерить товар | Маршруты сохраняются, CRUD только в административном каталоге; примерка доступна без выдачи | Ожидается. `advancedappearance.php`, alias templates | NOT_RUN |
| AA-UAT-14 ATF/AET | Установленные визуальные семейства, активная/отклонённая анкета, политики | Сменить доступные семейства, запреты аспектов, motion и reduced motion; проверить удаление/скрытие effect hosts | Системная политика и стихия приоритетны; Canvas только на разрешённых profile/sheet; освобождаются ресурсы | Ожидается. ATF RuntimeV1 и ElementTheme renderer | NOT_RUN |
| AA-UAT-15 Провайдеры | Копия форума с отключаемыми ATF/APUI/CS/Gallery/AET/AE/Shop | Поочерёдно отключить поставщика и открыть список, preview, reset, Sheet и процедуру покупки | Доступные операции остаются рабочими; зависимые операции отклоняются с диагностикой; данные сохранены | Ожидается. `af_aa_workshop_status()`, Gallery и Shop guards | NOT_RUN |
| AA-UAT-16 Lifecycle | Копия старой установки и копия с покупками | GET каталога/примерочной до Update; Update/Disable/Enable; проверить Uninstall/Purge policy штатными инструментами | GET не записывает схему; обновление штатное; защищённые записи и настройки сохраняются | Ожидается. Appearance lifecycle и AF Core retention | NOT_RUN |
| AA-UAT-17 Адаптивность и локализация | RU/EN в изолированной установке | Проверить 1440/834/390 px, клавиатуру, фокус, preview/settings switch, Gallery и длинный текст | Управление доступно без прокрутки всего документа по горизонтали; работа с draft сохраняется | Ожидается. `workshop_strings.php`, `studio.css` | NOT_RUN |
| AA-UAT-18 Безопасность и бюджет сервера | Изолированная копия с длинной темой, профилем, листом и PID-масками | Проверить отклонение raw CSS/HTML/опасных URL; снять запросы и waterfall по маршрутам; проверить разграничение CSS | Typed schema, отсутствие лишних обработчиков и фронтенд DDL; нет запросов на каждый повтор медиа, чужое оформление изолировано | Ожидается. `af_aa_prime_runtime_cache()`, Gallery cache, contextual delivery. Замеры отсутствуют | NOT_RUN |
