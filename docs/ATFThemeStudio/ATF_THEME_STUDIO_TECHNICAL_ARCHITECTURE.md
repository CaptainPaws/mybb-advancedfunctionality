# ATF Theme Studio — Technical Architecture

Статус: проектная спецификация к Design Baseline 1.0 Rev. 6. Нормативные требования: [Master Specification](ATF_THEME_STUDIO_MASTER_SPEC.md). Контракты ниже конкретизируют реализацию; названия новых типов, таблиц, полей, маршрутов и версий — **проектные**, не существующие API и не разрешение менять действующие форматы без отдельной задачи. Основание аудита: [main 4a53095e](audits/MAIN_BASELINE_AUDIT.md).

## ATF-TS-D11 · Хранение ресурсов и выдача

Решение Studio Completion. Штатный режим объединяет закрытую БД D10 с физическим файловым хранилищем ресурсов в существующем настроенном MyBB `uploads`. Защищённое размещение и файловый менеджер реализуются в COMPLETE-01. Публичная выдача по принятой сборке реализована в COMPLETE-02. Остальные назначения и проверки входят в [COMPLETE-03–05](ATF_IMPLEMENTATION_ROADMAP.md#5-studio-completion).

| Контур | Владелец и контракт |
|---|---|
| Закрытый | Существующий `Storage` с записью через writer хранит оригиналы, карантин, исходники, закрытые снимки, манифесты, пакеты и резервные копии. Реестр, права, ревизии и ссылки остаются в БД. Браузер получает разрешённое закрытое представление только через авторизованное действие ACP. Файловые операции ZIP используют проверенное закрытое временное размещение и уборку. |
| Физические ресурсы | ATF хранит обработанные файлы в собственной управляемой области настроенного `uploads`, включая отдельный том. Путь генерирует Storage. Файловый менеджер оперирует управляемыми файлами, их ревизиями и назначениями через существующий каталог. Legacy, MyBB и Gallery сохраняют владение своими файлами и квотами. Выбор файла или коллекции не перемещает физический файл и не меняет его владельца. |
| Публичный | Выдаются только разрешённые проверенные неизменяемые CSS и производные медиа с известными MIME, digest и расширением. Выдача сверяет опубликованное разрешение и не раскрывает исходники, карантин, закрытые файлы или метаданные. Публичные URL не принимают файловые пути от пользователя. Для SVG нужен безопасный режим изображения; если условия безопасной выдачи не подтверждены, используется разрешённая растровая производная или выдача блокируется. |

Штатное создание и проверка назначения выполняются из ACP и существующего жизненного цикла AF с серверной проверкой прав. Штатная выдача ресурсами управляет через Storage и AF Asset Delivery. Прямой HTTP-доступ допускается только для проверенной выделенной зоны опубликованных производных, с запретом листинга и исполнения и корректным MIME/`nosniff`. Для остальных управляемых файлов подтверждается отсутствие прямой выдачи. Если это нельзя гарантировать за nginx и Apache, операция не пишет в неподтверждённую зону. Не полагаться на наличие `.htaccess` как доказательство. Если проверка размещения не проходит, закрытый редактор, прежняя сборка и Legacy продолжают работу. Диагностика в ACP показывает точный отказ.

D-05 сохраняет проверку путей, ACL, границ выдачи, прав записи и целостности. В штатном D11 закрытая БД и файловое назначение дополняют друг друга. D-08 оставляет обработку, проверку, промоцию, повторы, квоты и уборку в существующей задаче MyBB. D-09.1 сохраняет изоляцию Preview и отдельный допуск публичного исполнения. Активные доверенные модули выдаются отдельной веткой контролируемого маршрута MyBB. D10 сохраняет аддитивную установку, heartbeat, явные выключатели, отдельный управляемый Preview и обратную совместимость с ранее проверенным файловым режимом. Обновление не перемещает Legacy-файлы и не меняет ранее записанные ссылки без управляемого перехода.

Сначала готовится проверенный файл в целевом файловом контуре, затем фиксируются публичный маршрут и указатель принятых артефактов. Переход DB → FS не предполагает общей транзакции или hard links между томами. Требуются проверка digest, атомарный файловый шаг внутри назначения, CAS актуального указателя и восстановление по журналу ATF. Повтор проверяет уже записанный файл. Очистка учитывает опубликованные, исторические, пакетные ссылки и резервные копии. Разрешение на публикацию привязано к точному принятому hash.

### Файловый менеджер COMPLETE-01

`Storage` автоматически готовит `atf-studio` и область установки под настроенным `uploadspath` при установке и обновлении. Путь может быть относительным, абсолютным или ссылкой владельца на действующий каталог. Storage проверяет канонический корень и каждый управляемый сегмент. Имена физических объектов генерирует ATF. Метки папок и файлов хранятся в `af_atf_files`. Перемещение затрагивает физическую копию и указатель, а переименование меняет метку. Идентификаторы каталога, ссылки и опубликованные ревизии сохраняются. Копия файла получает отдельный ресурс с общей неизменяемой производной. Gallery и AF_LocalFonts хранят свои файлы отдельно.

По умолчанию физическая копия шифруется OpenSSL AES-GCM с ключом в закрытой БД. ACP выдаёт проверенное изображение. При отсутствии или повреждении копии используется неизменяемая производная из закрытого Storage. «Восстановить копию» проверяет целостность и возвращает байты на том. При отсутствии оригинала ACP сообщает о необходимости восстановления из резерва или повторной загрузки. Если ранее подготовленный каталог исчез, автоматическая запись приостанавливается. После переноса только БД администратор с правом управления безопасностью подтверждает текущий том в разделе «Готовность Studio». ACP сверяет подтверждение с наблюдавшимся каталогом и выполняет пробную запись, чтение и уборку. Идентификаторы и ключи сохраняются.

Управляемая выдача MyBB остаётся доступной через закрытую копию при недоступности тома. Для совместимого файлового режима сохраняется проверенная выделенная область прямой выдачи. Подготовка при установке и обновлении аддитивна. Деактивация и удаление сохраняют данные. Перед полным удалением отдельное подтверждение в ACP с правами безопасности и удаления позволяет пакетно убрать физические копии текущей установки. Эта операция сохраняет каталог, закрытые объекты и файлы других владельцев.

Вложения сначала идут через закрытый карантин и очередь Media. После проверки Catalog фиксирует ревизию и регистрацию файла в одной транзакции. Физическая копия записывается и синхронизируется до этой транзакции. При отказе записи исходное состояние остаётся доступным. После неопределённого результата транзакции сохранённые незарегистрированные копии выявляются сверкой. Очистка применяется внутри области текущей установки к устаревшим незарегистрированным производным и пустым управляемым папкам. Она сохраняет незнакомые имена, ссылки, объекты Gallery, DB-оригиналы, историю и публичные артефакты. Определение D11 корня действует для обычного DB-режима. Явный прежний файловый режим продолжает использовать прежний контракт.

### Публикация и доставка COMPLETE-02

Компилятор фиксирует режим доставки в неизменяемом манифесте. Студия проверяет сохранённый черновик, собирает снимок в существующей задаче MyBB и показывает в изолированном предпросмотре CSS проверяемой сборки. Подтверждение привязано к точному хешу сборки. Компилятор 19 допускает к публикации узкий набор цветовых правил CSS Parser. Проверка сборки сохраняет прежние ограничения для старых версий компилятора и Trusted JavaScript. Привязка публикаций из прежнего файлового режима сохраняется. Для перехода между режимами обычную непубликованную версию следует пересобрать.

В режиме D11 точные байты CSS и проверенных производных получают маршрут `misc.php?action=atf_studio_asset&file=<digest>.<ext>`. До переключения проверяются манифест, MIME, размеры, хеши, зависимости и закрытая копия артефакта. При возможности производная физически размещается в защищённой области D11, а при недоступности диска разрешённый маршрут выдаёт те же байты из закрытого Storage. Служебные объекты, черновики, оригиналы и JavaScript маршрут не обслуживает. Действуют GET/HEAD, ETag, неизменяемое кеширование, `nosniff`, CSP и SRI для CSS. AF не применяет HTML-фильтры к этому ответу.

Разрешённые файлы, проекция Runtime, указатель сборки и запись журнала коммитятся одной транзакцией с CAS поколения. Несостоявшаяся публикация оставляет предыдущий указатель и закрывает доступ к новым объектам. Проверка отката использует те же условия безопасности. Очередь очищает просроченные незарегистрированные физические копии после прерванных операций. Каждый доступный для отката опубликованный снимок удерживает все свои производные независимо от возраста. Адреса и содержимое принятых снимков при очистке сохраняются.

Состояния Runtime и доступности имеют отдельные версии и права изменения. Первичная публикация скрыта. В ACP владелец может независимо открыть выбор семейства, включить Runtime после проверки штатной очереди и принятой сборки или вернуть режим Legacy. Явные доверенные ограничения и Safe Mode имеют приоритет. При недоступной активной сборке применяется предыдущая подходящая публикация или поставляемое оформление. Публичный запрос выполняет ограниченные проверки проекции и адресов, а компиляция и обработка медиа выполняются вне этого пути.

### Семейство, публикация и пользовательская доступность

- Публикация хранит активную принятую сборку и поколение указателя. Новая сборка сама не даёт доступ пользователям. Откат меняет указатель на допустимую сборку, не меняя установленную политику выбора.
- Доступность пользователям хранится отдельно от указателя публикации. Опубликованное семейство может быть скрыто. Изменение видимости отдельно проверяется, журналируется и обновляет индекс выбора без пересборки. Настройка Runtime глобальна и используется отдельно. В панели и на сервере выбор требует одновременно включённого Runtime, действительной публикации и разрешения выбора. Недоступный сохранённый выбор временно разрешается в безопасный действующий default с сохранением оригинала. Legacy остаётся fallback при выключенном Runtime. Обновление сохраняет фактическую прежнюю доступность, а новые публикации начинают со скрытого состояния.
- Сначала определяется действующее семейство, затем совместимое меню ревизий пресетов, фонов, шапки и прочих назначаемых ресурсов. Совместимость техническая и художественная относится к выбранному семейству, роли и точной ревизии. Закреплённые значения и запрет прямого назначения неподходящей ревизии применяются на сервере в ACP и Runtime. Фильтры UI показывают те же допустимые значения. Смена семейства восстанавливает его предпочтения или использует проверенные defaults. Совместимость и разрешение выбора хранятся раздельно в существующей записи семейства и ревизии. Порядок и имена закрепляются в принятой сборке. Runtime пересекает её список с текущими разрешениями, поэтому исключение и архивирование действуют при следующем запросе. Для отсутствующей обязательной зависимости сохраняется fallback сборки. Гостевая запись для выбранных ресурсов проходит ту же серверную проверку, что и запись аккаунта, и сохраняется в отдельном cookie. Файлы сборок выдаются по неизменяемому адресу.
- Форум и категория адресуются локальными назначениями ATF с проверкой существующего объекта MyBB и с унаследованным fallback. Пакет передаёт переносимое намерение с явным сопоставлением при импорте. Числовой ID установки не используется как межсерверная идентичность.

## ATF-TS-D10 · Штатная установка

Историческое решение владельца для RECOVERY-06. Штатное назначение публичных файлов актуализировано D11. Оно уточняет D-05, D-08 и D-09 для штатной установки. Существующие схемы ACL, ACL публикации, SANDBOX, CSP и CAS остаются обязательными.

| Область | Штатное поведение | Условия расширенного режима |
| --- | --- | --- |
| D-05 и D10.1 | `Storage` хранит временные записи и неизменяемые закрытые объекты в `{prefix}af_atf_storage_objects` на writer-подключении. Инициализация проверяет InnoDB, тип LONGBLOB, предел пакета и пробную запись с чтением. Объекты адресуются по digest, браузер получает допустимые производные через существующие ACL. Публичного файлового пути к таблице нет. | Сохраняются явно настроенные корни и выключатели. ACP и task используют одну конфигурацию. Корни канонизируются. Для закрытых корней требуется отсутствие HTTP aliases, для публичного корня запрещено выполнение. Временная копия синхронизируется и проверяется в каталоге назначения перед атомарным переименованием. Временное, закрытое и публичное хранилища могут находиться на разных устройствах. `ATF_STORAGE_VERIFIED` остаётся подтверждением совместимого файлового режима. |
| D-08 и D10.2–3 | AF Task Manager обновляет файл и регистрацию `af_atf_operations` с проверкой происхождения и без дубликатов. При обработке MyBB записывает время запуска, ATF отдельно подтверждает доступ к хранилищу и чтение очереди. Явное отключение обработчика или существующей записи задачи сохраняется. | Закрытая сборка доступна после первого штатного чтения очереди. Диагностика показывает задержку планировщика и проблемы записи файла или таблиц. Настройки ACP фоновой работы и медиа сохраняются при обновлении. |
| D-09 и D10.4–5 | Для управляемого `srcdoc` используется origin фактически открытого ACP, вычисленный браузером. Родитель проверяет непрозрачный origin, `event.source`, версию и случайный идентификатор кадра. Внутри кадра проверяются origin и источник родителя. В кадре работают только скрипты поставки с разрешёнными CSP-хешами. | D-09.1 использует встроенный Playground для ограниченного Visual API. Запись исходника требует разрешения ACP, публичное исполнение требует отдельного opt-in и доверия к сборке. В RECOVERY-08 публикация ещё требовала явных серверных функций. Штатный путь определяет D11. |
| D10.6 | Вход владельца в Studio может инициировать аддитивную настройку через существующий транспорт, ACL безопасности и CSRF. Штатная активация также подготавливает схему. В ACP доступны повторная проверка, восстановление файла задачи и проверка очереди. | Каталог и конструктор отделены от очереди и медиа. ZIP и проверки, которым нужен физический файл, сохраняют требование проверенного временного корня и раскрывают это ограничение. |

Для закрытых объектов выбран режим БД. PHP не может надёжно доказать отсутствие Apache/nginx alias или других способов выдачи произвольного каталога. Канонический путь вне `MYBB_ROOT`, права 0700 и `.htaccess` сами по себе такой гарантии не дают. На WARP дополнительный диск `uploads` продолжает обслуживать Legacy. Новая схема добавляется без переноса существующих файлов или очистки пользовательских записей. Для ранее настроенного файлового режима остаются прежние пути.

[Порядок установки](README.md#установка-и-обновление-по-atf-ts-d10) · [Ручная проверка](ATF_MANUAL_ACCEPTANCE_PLAN.md#21-повторная-приёмка-recovery-06-и-d10-на-warp).

## 1. Границы и архитектура (TS-A07–A19, A147–A151, A188–A191)

Внутри `adaptivethemeframework` один модульный монолит с двумя контурами:

```mermaid
flowchart TD
  ACP[MyBB ACP: Theme Studio] --> App[Application services]
  App --> Domain[Family / Registry / Tokens / Assets / Policies]
  App --> Validate[Schema + Security + Dependency validation]
  Validate --> Build[Compiler / Revision manager]
  Build --> Storage[(Immutable builds + metadata)]
  Runtime[ATF Runtime] --> Storage
  Runtime --> Pref[Preference resolver]
  Runtime --> Render[Component / Frame renderer + Asset loader]
  Render --> Forum[MyBB + enabled AF addons]
  App --> Infra[AF lifecycle / MyBB DB, cache, tasks]
  Runtime --> Infra
```

Presentation принимает запрос, проверяет права, CSRF, входной контракт и форматирует ответ. Application координирует сценарий без бизнес-логики в контроллере. Domain владеет правилами, не зависит от ACP. Infrastructure адаптирует MyBB DB, файловое хранилище, cache и задачи. Bootstrap и manifest остаются совместимыми с текущим AF loader. Предложенные каталоги из [A150](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a150) — направления модульности: существующие `adaptivethemeframework.php`, `manifest.php`, `admin.php`, функциональные PHP-модули и assets сохраняются до контролируемого переноса. Новые Studio assets не попадают на публичный frontend.

Стек: MyBB 1.8.41, PHP 8.5.12 для forum runtime, MySQL 8.0.46; PHP 8.1 для фонового процесса только если реально используется (AGENTS.md). JS ES modules, CSS custom properties, layers, container queries; JSON, локальные SVG/WebP/PNG/AVIF; ZipArchive, GD/Imagick по доступности. CodeMirror 6 — кандидат для Expert Mode, не подключать CDN и не добавлять зависимость без разрешения; зафиксировать лицензии и версии. Node.js только при сборке в development; Rust AFE необязателен. Выбор валидатора, CSS parser и SVG sanitizer требует ADR. Отсутствующий модуль/расширение → capability unavailable, понятная диагностика, не авария публичного запроса.

## 2. Логическая схема данных (TS-A17, A19–A27, A80–A87, A106–A107, A152–A155)

Существующие хранилища не заменять молча:
- AF Config Store (контракт [AF_CONFIG](../contracts/AF_STRUCTURED_CONFIGURATION.md)): `af_atf_presets`, `af_atf_backgrounds`, `af_atf_config`, `af_config_legacy_archive`, schema version, opaque revision/CAS, previous value, archive digest. Фон/палитра не создаются повторно при подключении новой Asset Library; стабильный ID отображается в новый логический каталог, политика/метаданные остаются у владельца или переносятся специальной миграцией. Транзакция policy + records сохраняется.
- `af_presentation_preferences`: PRIMARY(uid, preference_key), значение varchar(255). Не помещать произвольно большие JSON в существующее поле; A27 требует явной схемы расширения либо дочерней таблицы (решение D-02). Общая таблица также используется AET.
- `af_fastnews_config`: целостные draft/published snapshots AFN, не таблица Theme Studio.
- `forums.af_atf_card_image`: принадлежит форуму, не дублировать как новое пользовательское поле.

### 2.1. ERD (логическая модель)

```mermaid
erDiagram
 FAMILY ||--o{ FAMILY_REVISION : owns
 FAMILY_REVISION ||--o{ BUILD : compiles
 FAMILY_REVISION ||--o{ REVISION_RESOURCE : pins
 RESOURCE ||--o{ RESOURCE_REVISION : versions
 RESOURCE_REVISION ||--o{ REVISION_RESOURCE : used_by
 BLOB ||--o{ RESOURCE_REVISION : stores
 RESOURCE_REVISION ||--o{ RESOURCE_DEPENDENCY : requires
 RESOURCE ||--o{ COLLECTION_ITEM : member
 COLLECTION ||--o{ COLLECTION_ITEM : contains
 FAMILY ||--o{ COMPATIBILITY : approves
 RESOURCE ||--o{ COMPATIBILITY : evaluated
 FAMILY ||--o{ USER_FAMILY_PREFERENCE : remembers
 PACKAGE ||--o{ OPERATION : imports
 OPERATION ||--o{ AUDIT_EVENT : records
```

### 2.2. Кандидаты физической схемы (никакого DDL на этом этапе)

Все имена без TABLE_PREFIX, PK internal ID или составной ключ; InnoDB, collation MyBB, стабильные уникальные portable IDs. Индексировать по путям чтения, не по произвольному JSON. Для системных идентификаторов сохранить slug; mutable name не ключ. Существующий AF_Config_Store пригоден для самостоятельных records до 256 KiB/64 уровней; сложные связи, история и атомарные указатели требуют отдельной миграции. Точные DDL/размеры/индексы утвердить в ATF-TS-01 после схемного инвентаря.

| Проектная таблица / сущность | Поля и обязательные инварианты | Основные индексы/связи |
|---|---|---|
| af_atf_families | id, portable_id, slug, origin(system/custom), name, active_revision_id nullable, status, timestamps | UNIQUE portable_id, slug; active revision той же family |
| af_atf_family_revisions | id, family_id, revision_no, schema_version, config_json, digest, parent_revision_id nullable, state, edit_version, author, timestamps | UNIQUE(family_id,revision_no); parent фиксирован; CAS для draft |
| af_atf_resources | id, portable_id, slug, type, origin, owner, state | UNIQUE portable_id; type/status; стабильный logical identity |
| af_atf_resource_revisions | id, resource_id, revision_no, schema_version, passport_json, blob hash nullable, digest, status | UNIQUE(resource_id,revision_no); blob FK/логическая ссылка |
| af_atf_asset_blobs | sha256, storage_key, bytes, MIME, validated status, created | PK hash; физическая дедупликация |
| af_atf_resource_dependencies | resource_revision_id, target_revision_id, required, role | UNIQUE composite; обратный индекс target; без циклов |
| af_atf_revision_resources | family_revision_id, resource_revision_id, role | составной PK; обратный индекс resource |
| af_atf_collections / af_atf_collection_items | collection id, portable id, name, member resource IDs | UNIQUE portable; PK(collection,resource) |
| af_atf_compatibility | family_id, resource_id/ревизия, technical status, artistic status, reason, override, actor | unique scope; обе оси независимы; не копировать ресурс |
| af_atf_builds | id, family_revision_id, compiler_version, build_hash, manifest_digest, path_key, state, accepted_hash, accepted_by/time | UNIQUE build_hash в family; только verified + accepted допускается активировать |
| af_atf_packages | package portable id, version, source digest, origin/base config reference | unique package+version; общий предок для merge |
| af_atf_operations | operation ID/type/state, actor, targets, input digest, attempts, lease/heartbeat, progress, diagnostic ID, journal JSON | индекс queue state/time, UNIQUE idempotency key, CAS lease |
| af_atf_audit_log | actor, action, target, before/after digest, outcome, correlation ID, timestamp | target/time, actor/time; append-only |
| user_family_preferences (проектная сущность) | uid, family_id, preference schema version, palette/background/header IDs, effects/overrides | UNIQUE(uid,family_id); не удалять исходные значения при fallback |

Размеры и FK/логические связи согласовываются с AF migrations; удаление ресурса RESTRICT при ссылках, не cascade на пользовательские данные. Внешние ID валидируются. Конфигурация сериализуется в канонический JSON. Закрытые бинарные объекты размещаются в Storage по D10/D11. Не изменять MyBB core.

## 3. Схемы и разрешение (TS-A08–A13, A153–A159)

Независимые версии family, component, resource, template, package, preferences, runtime API, compiler (см. [A155](ATF_THEME_STUDIO_MASTER_SPEC.md#ts-a155)). Входная schema validation: обязательные поля, известные типы/версии, допустимые ссылки/операции, bounds, глубина; неизвестный несовместимый контракт блокирует запись, не silently lossy normalize. Explicit converters version N→N+1; сохранение оригинала/архива при conversion.

Кандидат структуры family v1 (поля концептуальны, не готовая JSON Schema):
```json
{
  "schemaVersion": 1,
  "id": "custom-elven",
  "type": "custom",
  "name": "Elven Sanctuary",
  "extends": {"family": "fantasy", "revision": 3},
  "tokens": {"foundation": {}, "semantic": {}, "family": {}, "components": {}},
  "materials": {}, "frames": {}, "components": {}, "templates": {},
  "animations": {}, "responsive": {},
  "policies": {"personalAppearance": {}, "elementTheme": {}},
  "compatibility": {},
  "defaults": {"palette": "forest", "background": "elven-forest", "header": "elven-sanctuary"},
  "extensions": {"css": [], "javascript": []}
}
```
Это представление A154, оно ещё не определяет точные типы всех полей или окончательную схему. Семантическая четырёхуровневая система A11 (Primitive, Semantic, Component, Context) не заменяется названиями секций примера: family/material — слой происхождения Primitive/Semantic, context — локальный override. D-01 фиксирует необходимость согласования ключей.

Resolver вне hot path: ATF Base → конкретная immutable parent revision → family overrides; single parent, cycle detection DFS; merge by stable IDs, inherit/override/reset/disable/replace; mandatory roles cannot disable. Token reference graph typed and acyclic; only declared override scopes; palette modifies allowed accents/surfaces, not material/domain state. Output resolved config + origin map + diagnostics. Inherit pins parent, clone copies structure into independent identity; shared resources remain referenced immutable revisions, not duplicated binary. Unknown optional addon component preserved inactive.

Схема D-01 для Studio находится в `src/Tokens/Resolver.php`. Сохранённые секции `foundation/semantic/family/components/context` остаются совместимыми с прежними черновиками. Расширенные ключи необязательны для прежнего семейного пакета. Размер хранится объектом `{value, unit}`, ссылка — `{ref}`, режим материала выбирается из существующего списка Recipe. Необязательный контекст поддерживает `disable`; отсутствующее переопределение использует базу. Редактор, проверка пакета и компиляция используют одну схему. Эффективные типизированные значения и их происхождение сохраняются в закрытом манифесте v7.

### 3.1. CSS compiler and layer contract

Build inputs = canonical resolved config, fixed dependency digests, compiler/schema versions, component-contract registry/version snapshot, security policy version; no time/random/environment-specific path in hashed output. Emit custom properties, component/state styles, responsive rules, safe scoping, asset manifest and diagnostics. Deterministic stable ordering and digest; identical inputs → identical bytes. Reject cycles, missing mandatory resource, invalid token, unauthorized extension. Layer sequence candidate: reset → base → family → palette → components → personal → extensions → protected (A159). Protected criticality cannot be made safe solely via CSS layers; reject unsafe selectors/rules before compilation. Unlayered MyBB CSS outranks normal layered declarations; migrate incrementally with inventory, no arbitrary !important escalation. Context A13 restricts background/header/personal/element to allowed scopes, regardless of specificity.

Текущий вывод D-01 изолирован селектором сборки: геометрия и материал в `family`, изменения выбранной палитры в `palette`, семантические статусы в `protected`. Начальные соответствия CSS-имён перечислены в [отчёте 02.1](reports/02.1.md#rec-02--завершение-контракта-токенов). Перед переносом конкретной публичной поверхности сверить её unlayered декларации MyBB, ATF и владельца компонента, затем переносить вместе основу, варианты и состояния. Вручную сверить каскад в полном документе, AJAX и Reduced Motion, прежде чем выводить прежние декларации. Локальные селекторы персонального и игрового акцента требуют явного допуска на стороне владельца поверхности. Этот шаг не меняет публичный каскад.

## 4. Build & publication (TS-A18–A19, A77, A164–A168, A178)

```mermaid
stateDiagram-v2
 [*] --> Draft
 Draft --> Frozen: snapshot + CAS
 Frozen --> Validating
 Validating --> Compiling: legal graph + security
 Compiling --> Ready: immutable verified build
 Ready --> Accepted: manual acceptance for hash
 Accepted --> Active: CAS active pointer
 Active --> Historical: another revision activated
 Historical --> Active: rollback of verified eligible build
 Validating --> Failed
 Compiling --> Failed
 Ready --> Failed: missing blob/security change
 Failed --> Draft: correct new snapshot
```

Save draft has no public effect. Snapshot immutable, records expected draft version, parent pointer, assets and policy revision. Build temp area → validate schema/dependencies/security → compile → verify manifest/file hashes → move atomically (same filesystem or verified copy + atomic rename) → mark ready → manual acceptance binds build hash → separate permission checks and CAS active pointer in DB transaction. If current draft changes or policy/dependency trust revoked, acceptance becomes invalid; no activation until new verification. Old active build retained if any failure, rollback does not recompile. On uncertain commit, reread DB writer; reconcile operation journal and directory, never delete active/referenced files. No global flush after draft saves.

Manifest contains build hash, family/revision identity, compiler and contract versions, artifact list with integrity/size/MIME, resource dependency hashes, permission/capability metadata. Public only allowed files; raw drafts/resolved config containing private metadata remain private or sanitized for runtime. No per-user full build. Runtime reads current active+validated pointer, resolves effective preferences, applies deltas via tokens and renders. User request never compiles, extracts archive, creates schema, optimizes media or scans graph.

Cache scope: request-local resolve, MyBB cache for registry/pointers, file cache for builds, browser immutable hash URLs; Redis/Memcached optional. Draft invalidates only preview cache; publish/rollback only affected family pointer/cache; resource revision does not mutate old builds; addon enable/disable invalidates registered contracts; preference changes per account; security change invalidates impacted capabilities/trust. Recheck publication integrity on activation/rollback and maintenance; Runtime bounded lookup + fallback, not full graph scan.

## 5. Public integration and request contracts (TS-A160–A174)

Existing entry points (evidence in audit) remain compatibility façade: `af_atf_resolve_visual_family`, `af_atf_active_visual_family`, `af_adaptivethemeframework_register_component`, `af_adaptivethemeframework_render_slot`, `af_atf_component_frame`, `af_adaptivethemeframework_presentation_preferences`. Do not make addons call new SQL tables. Target contracts (names conceptual):

| Provider | Inputs | Result / failure |
|---|---|---|
| FamilyProvider | optional validated family/context | effective family + active revision + fallback reason |
| TokenProvider | family/build, component role, variant/state, context | typed effective token map + origin; missing optional → base |
| ComponentRegistry | owner/key, version, schema, variants/states/slots, permission-aware renderer | stable identity; reject conflicting/invalid registration |
| ComponentRenderer | component identity, view model, state/variant/context | escaped HTML, assets, diagnostics; safe base renderer when possible |
| FrameRenderer | role, family, variant/context | decorative markup + geometry contract; fallback none/base |
| IconProvider | semantic role, family | safe SVG/icon |
| AssetProvider | build, page/response/context, component requirements | permitted dedup asset refs; missing optional logged |
| PreferenceProvider | authenticated uid/context or validated guest record | saved + effective preferences + reason; CAS writes |
| CompatibilityProvider | family/resource versions | technical + artistic status, reason |
| VisualPolicyProvider | family, personal/style/element context | allowed overrides and animation limits |

Use current slot contract owner::key (owner enabled, visibility and context filtering) and extend metadata; caller remains responsible for data permissions and business actions. Both server/AJAX render same contract; no raw arbitrary HTML from configuration. Client API candidate A171: family/token/motion reads, mount/update/unmount/dispose, managed effect and asset helpers, event subscribe/unsubscribe. API not sandbox for Trusted JS, not gameplay or ACP interface. Idempotent mount; teardown animation, listeners, timers and observers on Ajax removal/modal close or family change.

Опубликованный индекс внешнего вида содержит ограниченную декларативную проекцию Managed Effects. Поздняя доставка ATF отбирает только правила компонентов текущего ответа и применяет политику семейства, совпадающую с опубликованной сборкой. Код lifecycle входит в штатный ATF Visual API и доступен гостям на тех же условиях. Канал ACP используется только для управления предпросмотром. Safe Mode приостанавливает декоративное движение, сохраняя lifecycle и функциональные скрипты. Шлюз Trusted JS независим и остаётся закрыт на WARP.

Admin handlers live in current AF ACP routing, not a REST server. Operations families, revisions, resources, components, preview, build, publication, package, diagnostics, queue. Proposed common logical envelope:
```json
{"ok": true, "data": {}, "revision": "opaque", "diagnosticId": null}
```
On failure `ok:false`, stable code/message key, diagnostic ID, field paths and current revision if authorized. Never expose paths, raw SQL, secrets. Every mutation verifies ACP capability, CSRF, method and schema; optimistic draft form revision and expected active pointer, retry only after fresh read. GET/read no changes. A schema validation error vs conflict vs operation pending vs unconfirmed write must be distinguishable. Async operation returns operation ID/status, bounded polling/cancel before irreversible phase. Retain existing AF_Config_Store statuses and map losslessly. Exact routing/HTTP shape is pending D-04, not hardcoded endpoint spec.

Events candidate A173: family.created, draft.saved, resource.validated, build.completed, family.published, family.rolled_back, preferences.changed, component.registered, safe_mode.changed; payload type/version, stable target ID, revision, correlation ID; post-commit notification not atomic business action; subscriber failure diagnostic, not retroactive activation failure.

## 6. Preferences and runtime (TS-A20–A31, A169, A183–A186)

Resolve known selected enabled family, else admin default/base. Filter palette/background/header by technical and artistic compatibility; default complete compatible tuple; recommend but don't require palette-specific background. Explicit none only if policy allows. Keep global active family, Grid/Full-width, viewer personal override, motion/accessibility; per-family presets/effects. Saved and effective values separate, explain fallback, never write default during read. Guest local versioned record, validated before use, account wins at login; transfer only if absent account settings after validation. User/theme editor must not be able to mutate shared records.

Lazy asset delivery through `af_frontend_asset_allowed()` and AF dedup helpers, manifest context (page, response, owner enabled); only active family; modal/AJAX assets on demand; no Editor/Studio on public. Keep content-only iframe response behavior. Responsive: viewport 320,390,834,1440 and intermediate container widths/DPR/zoom, Grid and Full-width preserved. Keyboard/focus/contrast/error labels/reduced motion; WCAG 2.2 AA target, no decorative pointer capture. All visible ACP strings/messages RU/EN language infrastructure; stable nonlocalized IDs.

## 7. Operations, storage & resilience (TS-A175–A192)

Queue via [AF MyBB Tasks Contract](../contracts/AF_MYBB_TASKS_CONTRACT.md): one heavy operation initially proposed, no separate mandatory worker. Heavy compile/optimization/import/export/cleanup/integrity off public path. Journal state, lease expiry, resumable steps, bounded retries, timeout, cancellation before irreversible commit; recover after interrupted file/DB stages. Exact memory/concurrency/time limits measured/configured, 256 MiB source example not verified. Tasks declared in addon, install/upgrade via existing lifecycle. Private originals/drafts/quarantine/imports/backups, public verified blobs/derivatives/builds, temporary processing; server non-executable; physical placement and delivery follow D-05, D10 and D11. Paths generated by storage service, no user path. Public build integrity metadata does not expose private content.

Feature flags discussed in A190: studio_enabled, runtime_v2_enabled, custom_families_enabled, expert_mode_enabled, trusted_js_enabled (off default), package_import_enabled, preview_enabled, legacy_adapters_enabled. Flags do not replace permissions; disabling Studio preserves Runtime builds. Fatal family/build → last-good/base; resource → compatible default; component → base; effect → disable; diagnostics and quarantine. Safe Mode ACP independent of theme. Install/activate/upgrade/reactivate preserve data; deactivate disables runtime+studio without deleting user resources; uninstall explicit owner confirmation and export affordance.

Diagnostics: registry/schema/storage/builds/queue/migrations/preview backend/capabilities, stable A181 codes included in Master; operator correlation ID and scoped redacted logs. Metrics on request (resolve time/cache hit/assets/CSS size/effects/components/build/storage/queue), no permanent heavy telemetry.

## 8. ADR gates и уточнения

D-04 использует штатные ACP Permissions MyBB. Ключи `atf_studio_*` регистрируются в модуле AdvancedFunctionality. Подробные проверки описаны в [модели угроз](ATF_SECURITY_ARCHITECTURE.md#2-permission-matrix-a94a96-a104).

По D-03, D-06 и D-09 для шрифтов и SVG действует [уточнение ATF-TS-03.2](reports/03.2-fonts.md). Единственный файловый каталог шрифтов принадлежит Advanced Editor и доступен через общий AF_LocalFonts. Для чтения, назначения и ограниченной проверки cmap дополнительные пакеты не нужны. SVG-санитайзер согласован, расширенная диагностика WOFF2 опциональна. Остальные технические решения см. в [отчёте 00.2](reports/00.2.md).


| ID | Issue + TS-A | Resolution required before |
|---|---|---|
| D-01 | A11 four semantic levels vs A154 example field taxonomy: map existing tokens, define exact schema and layer order incl unlayered CSS | compiler contract |
| D-02 | A27/A152 existing 255-byte preference values and AET shared table; choose additive normalized per-family storage vs extension | DB change |
| D-03 | A152/AF Config Store existing palette/background records + new Asset Library: one canonical writer per data type, verified stable ID map, no duplicate authority | resource migration |
| D-04 | A170–172 existing functional PHP registry and AF ACP: choose exact names, response codes, versioning and adapter coverage; no breaking API | implementation of APIs |
| D-05 | A177–179. Проверка размещения, границ доступа и атомарности. Закрытая БД D10 и файловое назначение D11. | COMPLETE-01 и итоговые проверки среды |
| D-06 | A149/A187 dependency choice, licenses, capability fallback for PHP extensions; explicit approval | installing dependencies |
| D-07 | A24/A61/A135 AFN currently owns persisted visual fields and composition overrides; approved boundaries require versioned mapping, preserving behavior & snapshot provenance | AFN cutover |
| D-08 | A105/A176. Реальные бюджеты, lease и retention очереди D10; обработка D11 общей задачей MyBB. | COMPLETE-01, 15–16 |
| D-09 | A98–103. Санитайзеры и allowlist безопасного Expert. Отдельно изоляция и допуск Trusted JS. | COMPLETE-05, 12 для безопасного Expert; Trusted JS по отдельному разрешению |

See [Security](ATF_SECURITY_ARCHITECTURE.md), [Components](ATF_COMPONENT_CONTRACTS.md), [Assets](ATF_ASSET_PACKAGE_SPECIFICATION.md), [Migration](ATF_MIGRATION_PLAN.md), [Roadmap](ATF_IMPLEMENTATION_ROADMAP.md).

Решение владельца по 03.2. SVG-санитайзер согласован, расширенная диагностика WOFF2 опциональна. Источник шрифтов AF_LocalFonts, права через ACP MyBB. Актуальные ограничения и реализация описаны в [отчёте](reports/03.2-svg.md).

### Политика принятия медиа и закрепление локальных шрифтов

ATF 0.49.43 использует существующую очередь Media. Загрузка из каталога или SVG Studio фиксирует намерение автоматического принятия вместе с версией целевого ресурса, если она есть. После обычной технической проверки worker сверяет актуальную настройку и права инициатора в MyBB. Catalog фиксирует ревизию и отметку принятия в одной транзакции. При изменении прав или версии ресурса проверенная производная остаётся на ручной проверке. Повтор фоновой операции использует уже сохранённый результат. Загруженные оригиналы остаются в закрытом хранилище.

Компилятор 20 сохраняет точные байты назначенных лиц AF LocalFonts для текста и заголовков в закрытом хранилище. Размер, формат, начертание и digest закреплены в манифесте. Publication продвигает эти же байты через действующий реестр публичных объектов или в настроенный каталог файлового режима. CSS дедуплицирует одинаковые объявления `@font-face`. Публикуемые CSS и файлы шрифтов привязаны к сборке. Ограничение AF LocalFonts на удаление используемого исходного файла сохраняется.

## D-09.1 · Встроенный JavaScript Preview

ACP принимает POST с CSRF, проверяет разрешения редактирования, JavaScript и Preview, затем сверяет версию черновика. D-05 возвращает исходник по проверяемому SHA-256. PHP распознаёт конечный набор вызовов Visual API и передаёт только данные операций в существующий изолированный Playground. Прямой ответ ACP создаёт временный `srcdoc` с непрозрачным origin. Повторный запуск требует нового запроса с актуальной версией. Доставка исходника в кадр, отдельный origin и внешний transport не требуются.

Компилятор включает дескрипторы модулей в неизменяемый манифест. Существующий журнал доверия использует идентификатор снимка, версию модуля, digest и хэш сборки. Пустая версия в старой записи сохраняет прежнюю область записи. Runtime получает список из индекса активной публикации. Обработчик MyBB проверяет активную сборку выбранного семейства и последнее решение о доверии перед выдачей файла с `private, no-store`. Значения старых флагов явного отключения сохраняют действие. Старые константы подтверждения изоляции не управляют D-09.1.
