# KB и ATF: механические определения для ACS, B3

> Целевые игровые правила для `acs.gameplay.r3.v1` закреплены в [ACS-R3-00.2](../design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md). Потребители продолжают читать закреплённые определения по версии снимка. Описанные ниже контракты потребителей сохраняют свою версию.

## Назначение и совместимость

B3 расширяет API `af_kb_arpg_normalize_entry()` / `af_kb_arpg_read_definition()` из B1 и математические определения B2. Отдельного нормализатора способностей, Combat Resolver, обработчика статусов или очереди событий нет. Все результаты остаются `executable=false`.

KB хранит определения; ATF хранит параметры анкеты и переносит их в существующий character contract; CharacterSheets считает исходный лист и прежние previews; будущий ACS создаёт собственное состояние и исполняет утверждённые правила. HP/кулдауны/статусы сессии, транзакции ресурсов/инвентаря, владение предметами и экземпляры монстров здесь не создаются.

Сохраняются правила источников B1: целая data_json-проекция перед meta_json.rules, диагностика конфликтов, отсутствие смешивания конкурирующих полей, raw и детерминированные fingerprints. Никаких массовых миграций, новых таблиц или записей по умолчанию. Коэффициенты формул и код CharacterSheets не изменены.

## Доступ к данным

```php
$definition = af_kb_arpg_read_definition('arpg_mechanics', 'status_def');
$ability = af_kb_arpg_read_definition('arpg_ability', 'example_ability');
$personalAbility = af_kb_arpg_read_definition('character', 'example_character', 0);
$item = af_kb_arpg_read_definition('arpg_item', 'example_item');
$monster = af_kb_arpg_read_definition('arpg_bestiary', 'example_monster');
```

Индекс встроенной способности по-прежнему нулевой и не равен slot_index. Авторизация вызывающего серверного кода остаётся его обязанностью. Новый API ничего не записывает в исходный персонаж/анкету/предмет.

## Типизированные служебные определения

Общий opt-in marker строки `rules.entries[]`: **`schema=af_kb.arpg.mechanic.v1`**, обязательные key и version. Служебная KB-запись имеет `type=arpg_mechanics`, `rules.service_kind` из таблицы ниже. Существующий envelope/service.visibility остаётся прежним. Новые строки — список не более 128 элементов, ключи уникальны внутри набора.

Без marker старые entries не получают новых игровых полей. Их можно сохранять и редактировать; ACS получает `mechanic_contract_missing`, а исходное определение остаётся доступным. Присутствие текстового описания не считается исполняемым правилом. Старые description/notes/labels и неизвестные расширения не вырезаются новым JSON-редактором или новым read API.

`af_kb_arpg_mechanics_contract()` публикует виды, поля и общие структуры. `af_kb_arpg_service_mechanics_errors()` проверяет typed service entry; `af_kb_arpg_public_mechanics_errors()` проверяет только явно предоставленные новые публичные поля. Проверки подключены к существующему пути сохранения и B1 API; это валидаторы данных, не интерпретаторы.

### Общие структуры

| Структура | Поля и проверка |
|---|---|
| time | `{value,unit}`: конечное неотрицательное JSON-число и явная unit |
| counter | `{event,amount}`: явное событие уменьшения и конечная неотрицательная величина |
| condition_ref | `condition_template:<key>`; null допустим только там, где это явно разрешено схемой |
| formula_ref | `{key,version}`: ключ formula_def и точная строка версии B2 |
| effect_ref | `{type,key,effect_index}`: type arpg_ability/arpg_item/arpg_bestiary, индекс исходного корневого effects[] ≥0 |
| counts | Объект именованных неотрицательных JSON integer ограничений; имена не исполняются KB |
| scope | `{scope,key}`: явные токены области и идентификатора иммунитета |
| resistance | `{scope,unit,value}`; value конечное число любого знака; необязательные damage_type/element/status_key сохраняются отдельно |
| periodic | `{effect:effect_ref,period:time,phase:token}` |

Токены — непустые идентификаторы длиной до 64 символов, начинаются с буквы, допускают цифры/`_`/`.`/`/`/`-`. Key/version служебной строки допускают также начальную цифру и не генерируются из времени. Прикладной смысл токена phase/type/repeat_rule/limit не выбирается KB автоматически. Списки ограничены 128 строками, вложенные структурные проверки — глубиной 12; условия имеют отдельное ограничение ветвления.

### Status definition

Обязательные поля typed `status_def`:

- type — идентификатор вида статуса;
- duration — time; phase — явная фаза срабатывания;
- decrement — counter, отдельно от duration и periodic period;
- repeat_rule — явный идентификатор правила повторного наложения;
- max_stacks — положительный JSON integer;
- removal_conditions и expiry_conditions — списки condition_ref;
- immunities — список scope, resistances — список resistance;
- periodic_effects — список periodic, formula_refs — список formula_ref;
- events — объект событий со списками effect_ref.

Поддерживаемые имена событий: `on_apply`, `on_turn_start`, `on_turn_end`, `on_round_end`, `on_expire`. В events можно задать только нужные события; отсутствие конкретного события не создаёт обработчик. Counter.event использует тот же словарь. Никаких таймеров, стаков, проверок сопротивления или снятия статуса при чтении не происходит.

Пустые списки в новом typed definition вводятся автором явно. Они не подставляются в старые определения. Значение repeat_rule и порядок его применения должны быть поддержаны будущим ACS; валидный токен не доказывает, что игровой алгоритм уже утверждён.

### Trigger, condition, modifier, scaling и combat templates

| service_kind | Обязательные typed поля после schema/key/version |
|---|---|
| trigger_template | event (идентификатор), condition_ref (ссылка или null), effect_ref, priority (integer), limits (counts), formula_refs |
| condition_template | predicate по грамматике ниже |
| modifier_template | modifier — вложенный контракт `af_kb.arpg.math-modifier.v1` из B2 |
| scaling_table | input, unit, rows, interpolation, out_of_range, formula_refs |
| combat_template | phases (список токенов), limits, formula_refs |
| resource_def | resource_key, unit; min_value/max_value необязательны и проверяются как в B2 |

Для всех этих типов дополнительно можно явно задать condition_ref, effect_ref, priority, limits, formula_refs, если они не обязательны в конкретном виде. Их структура валидируется, ссылки передаются в normalized references. Notes/description остаются описанием, не кодом действия.

Predicate — JSON-объект одного из видов:

```json
{"operator":"lte","input":"actor.hp","value":0}
{"operator":"all","conditions":[{"operator":"eq","input":"actor.kind","value":"example"}]}
```

Сравнения: eq/neq/lt/lte/gt/gte, input — именованный путь-токен, value — конечное число, boolean или строка. Комбинаторы: all/any с 1–8 дочерними условиями; not ровно с одним. Посторонние поля узла и неизвестные операторы отклоняются. Код, вызовы функций и доступ к реальному actor не исполняются; разрешение контекста — задача ACS.

Scaling rows — непустой список `{at,value}` с конечными JSON-числами и строго возрастающим at. Interpolation задаётся явно как none/step/linear, out_of_range — error/clamp. KB проверяет структуру и порядок строк, но не интерполирует и не выбирает коэффициенты.

Combat template хранит именованные фазы, ограничения и зависимости формул. Сам по себе список phases не запускает бой, не задаёт автоматически универсальный порядок всех модификаторов и не создаёт участников.

Существующий B2 modifier_template с marker `af_kb.arpg.math-modifier.v1` остаётся допустимым без упаковки B3. Старые flat/percent не меняются, B2 math_modifiers не попадает в legacy modifiers/base_stats. Вложенные opt-in math_modifiers, отвергавшиеся B2, B3 автоматически не включает.

## Публичные способности KB

Поля formula_profile/effects/targeting/damage_type/range/resources/cooldown/max_charges/duration сохраняются. Новые поля необязательны:

| Поле | Содержимое |
|---|---|
| action_cost | Неотрицательное конечное число; для встроенного ATF-формата также числовая строка. Отсутствие не равно 0 |
| target_count | `{min,max}`: integer, 0≤min≤max |
| application_conditions | Список condition_ref |
| application_mode | Явный токен режима, без интерпретации |
| summon | `{bestiary_key,count}` с положительным count; необязательная duration:time |
| usage_limits | counts |
| timing | Явно заданные cooldown/recharge/period:time и decrement:counter |
| costs | Список затрат по общему контракту ниже |
| formula_refs | Версионированные зависимости B2 |

Action_cost не добавляется старым записям. Пустое поле редактора означает отсутствие, а 0 сохраняется как явно указанное значение. На этом этапе не навязывается целочисленная стоимость AP: допустимость дробных очков действий требует отдельного решения баланса. Списания AP нет.

В standalone KB editor доступны отдельные необязательные поля action_cost, formula_profile, единиц legacy cooldown/duration и JSON-поля остальных расширений. Старые параметры не заменяются новым timing. API сохраняет `legacy_timing` отдельно: он не утверждает эквивалентность старых счётчиков новым.

## ATF и исправленные round-trip пути

Исправлены только обработка и редакторы способностей. ATF по-прежнему использует af_atf_values и существующий мост character contract; схема таблиц и маршруты синхронизации не изменены.

Сохраняются `formula_profile`, `cooldown_value`, `cooldown_unit`, `cost_value`, `cost_resource`, `effects[]`, `duration_value`, **`duration_unit` и `action_cost`**. Серверная post-validation отклоняет отрицательный/нечисловой/бесконечный action_cost; отсутствие и пустое поле допустимы. Нормализация не назначает AP автоматически.

Подтверждённые аудитом потери устранены точечно:

- ATF PHP/JS и KB PHP/JS больше не заменяют каждый cooldown_unit на own_turn и каждый effect.duration_unit на target_turn;
- явно сохранённая unit, в том числе неизвестная legacy-строка, сохраняется; неизвестное значение не преобразуется в другую единицу;
- при отсутствии unit она не синтезируется даже при сохранении формы по другому поводу;
- верхнеуровневая duration_unit и action_cost проходят ATF → character_abilities → KB inline projection;
- effect formula_ref не превращается в formula_profile; value_mode/hit_count/formula_ref и дополнительные поля эффекта сохраняются;
- нормализаторы KB/ATF для эффектов больше не обрезают эти поля whitelist-проекцией; aliases kind/targeting/duration добавляются без удаления исходника;
- строка эффекта из одной unit не становится самостоятельным эффектом.

Это исправления конкретных ошибок совместимости из аудита, а не замена API B1/B2. Старые JSON в БД не переписываются при чтении. Поля общего редактора KB и ATF позволяют явно выбрать/изменить unit. Карточка ATF показывает action_cost только при наличии; CharacterSheets не изменён и его старые подписи времени могут не отражать новые единицы — его renderer нельзя считать боевым DTO.

## Время и стоимость ресурсов

Новый typed time использует только подтверждённые машинные ключи **own_turn/target_turn/round**. Секунды встречались как подписи legacy previews, но подтверждённого общего машинного ключа секунд нет. Поэтому seconds/legacy_seconds и другие старые строки сохраняются в legacy-данных, диагностируются B1 как неподдержанные и не конвертируются в ходы.

Раздельны: duration эффекта, cooldown, recharge заряда, period срабатывания и counter/decrement. Никаких эквивалентностей между этими величинами нет. При наличии старого cooldown/duration без unit API не угадывает её; author должен явно заполнить единицу или подготовить согласованное механическое определение. Max_charges остаётся определением количества, не состоянием оставшихся зарядов.

Typed cost:

```json
{"kind":"resource","resource_key":"energy","value":0,"timing":"use"}
{"kind":"resource","resource_key":"energy","value":1,"timing":"sustain","period":{"value":1,"unit":"own_turn"}}
{"kind":"item","item_key":"example_consumable","value":1,"timing":"use"}
```

Cost.kind — resource/item; timing — use/sustain. Value — конечное неотрицательное число, для item — JSON integer количества. Sustain требует явного period; use не получает период автоматически. Resource key разрешается как resource_def, item_key — как arpg_item. Списки затрат не агрегируются; несколько затрат остаются отдельными строками.

Для совместимости новый normalized.costs может содержать legacy-проекцию cost_value/cost_resource либо resources[] с op=spend. Сохраняются исходный source, raw и legacy_per, **без подстановки timing**; предупреждение legacy_cost_timing_unspecified сообщает о необходимости явного решения. Другие op из resources остаются исходными данными, а не расходами. При одновременном наличии нескольких источников costs API выдаёт cost_source_conflict и ничего не смешивает. Явный ноль не теряется. Никаких проверок доступности/оплаты/возвратов или инвентарных транзакций здесь нет.

## Предметы и бестиарий

У arpg_item сохраняются слоты, base_stats, modifiers/effects/passive_effects/grants и B2 math_modifiers. Дополнительные необязательные поля:

- equip_requirements — condition_ref[];
- slot_restrictions — `{allowed:[tokens],blocked:[tokens]}`;
- on_equip / on_unequip — списки обычных inline effects, проходящие **существующий effect adapter B1**;
- costs — общая стоимость использования; consumption_type — явный токен расходования;
- use_ability_ref — key arpg_ability; formula_refs — зависимости B2.

Проверяется структура новых полей и эффектов. Результат содержит подготовленные эффекты и ссылки, а не их применение. Операции над AdvancedInventory, глобальное владение, экипировка или её боевой снимок не меняются.

У arpg_bestiary B1 по-прежнему выдаёт combat_stats/resists/weaknesses/ability_keys/immunities; B3 дополнительно выдаёт normalized.effects через тот же B1 adapter. Объекты ability_keys сохраняют форму объектов и новые поля вроде action_cost/units. Типизированные immunity scopes не выводятся автоматически из старых строк иммунитетов или значения сопротивления; числовая семантика resists/weaknesses не придумывается. Actor factory и группы монстров отсутствуют.

## Редакторы, ссылки, диагностика и версии

Служебные редакторы затронутых видов используют компактный entries JSON editor; сведения о новых полях — в таблицах этого документа и PHP UI schema metadata. Старые текстовые entries загружаются без пересборки. Новый marker/key/version вводится автором явно. Для переключения service_kind может понадобиться сохранить вид и открыть форму снова, как в существующем редакторе B2. Общего редизайна нет.

Внешняя форма нормализованного ответа B1 не меняется. Дополнительные данные:

- normalized.mechanics_definitions — typed snapshots с исходным definition, version/fingerprint, references и executable=false;
- новые явные публичные поля, normalized.costs и legacy_timing;
- mechanic_references для условий/формул/затрат/призыва/используемой способности;
- вложенная способность персонажа/монстра имеет те же расширения внутри ability_profile/ability DTO; raw исходника остаётся доступным.

Typed ссылки читаются через lookup/source selector B1; formula links используют snapshot и pinned version B2. Effect_ref проверяет существование записи и эффекта, подготавливает эффект общим B1 adapter и сохраняет fingerprint. Прямые зависимости возвращаются отдельно; **граф не раскрывается рекурсивно**. Например, ссылка на status_def возвращает его definition, но не исполняет и не разворачивает по кругу on_apply. ACS должен собрать нужный граф, проверить поддержку правил и сохранить собственные snapshots до исполнения.

Новые коды диагностики: invalid_mechanic_contract, mechanic_contract_missing, invalid_mechanic_field, effect_reference_unresolved, cost_source_conflict; предупреждение legacy_cost_timing_unspecified. Сохраняются source_conflict, reference_unresolved, unsupported_duration_unit, duration_unit_missing и остальные ошибки B1/B2. Ошибки обязательных полей имеют path/detail. Наличие raw/definition не равно supported=true; supported=true не равно исполняемости или одобрению игровых правил.

Явная version typed entry и fingerprint содержимого позволяют ACS фиксировать точное определение. Полная история ревизий не создаётся. Старым строкам version не придумывается; изменение актуальной записи не должно менять уже рассчитанные события — ACS обязан использовать собственный снимок, а не свежий KB lookup.

## Проверки и оставшиеся решения

Выполняются lint PHP 8.5 и синтаксис JS; точечные серверные save/read/normalization проверки всех семи служебных видов, legacy-определений, новых ability/item/bestiary полей и конфликтов затрат; ATF → KB round-trip единиц/стоимости/effects. Pure JS-нормализаторы проверяются без DOM и браузера. Lookup проверяется изолированным read-only double MyBB DB, без записей на сайт. Нет полного suite, браузера, нагрузочных тестов, боёв или миграций.

До ACS остаются решения баланса: смысл repeat_rule и фаз; порядок снятия/истечения/tick; сброс/композиция лимитов и повторные триггеры; диапазоны/округление AP и ресурса; оплата отменённых действий; правила восстановления зарядов; единицы сопротивлений/иммунитетов; приоритеты и правила выбора целей; управление/время жизни призванных существ. Эти решения не подставлены автоматически. Производственный UI/DB round-trip не подтверждён браузерным прогоном; CharacterSheets не обещает отображать новую механику без будущей отдельной задачи.

### ACS-5.3.2: retained reaction protection bindings

Используется существующая `af_kb.arpg.rules.v1`, без новых effect kinds и без правок KB owner. ACS исполняет только явно заданный поддержанный компонент `trigger_template.effect_ref`:

- Перехват: `kind=control`, `control_type=intercept`, ability `targeting=single_ally`, фаза `on_targeted`/`before_hit`. `chance`, если задан, использует отдельный persisted reaction check; основной hit/crit не меняется. Выбранный союзник фиксируется регистрацией с CAS. Атака должна быть single target.
- Mass defense: `kind=shield`, `mass=true`, `targeting=multiple` либо `all_allies`, целое положительное `value`, `scope=shared_pool|per_target`, `absorbs=[physical,elemental]` (допустимо непустое подмножество), `duration_value` и `duration_unit`. Shared pool требует `scope_key`; его длительность — own_turn/round, per_target также поддерживает target_turn. Необязателен явный целый `barrier_priority`. Основные `costs` оплачиваются один раз; дополнительные `costs_per_target` — только явно заданный список обычных resource/use costs. Порядок `multiple` сохраняется; `all_allies` определяется сервером при регистрации в порядке стабильных entity ID. Новые участники не включаются автоматически.
- Пассивные дочерние причины задаются retained `passive_effects` ссылками `{kind: control, control_type: passive, effect_ref: {type: arpg_ability, key, effect_index}}`. Поддержанный узкий child: self-targeting ability с одним literal heal/damage компонентом `target=self|attacker`, без цены, crit и дополнительных overrides. Все ссылки pinned; trigger обязан явно задать `limits.max_depth` и `limits.per_cause=1`. Цикл, отсутствующая ссылка и превышение заданной KB глубины блокируют механический результат целиком. Нового глобального игрового лимита глубины нет. Дочернее исполнение не вызывает очередь активных реакций.

Это описание поддержанного ACS consumer binding, а не разрешение выводить цену, вероятность, выбор целей или глубину из декоративного текста. Неизвестные schema/overrides блокируются; произвольные формулы, chained active reactions и автоматическое исполнение неподдержанных passive kinds отсутствуют. Внешний UI KB может не иметь редактора всех этих явных полей; наличие сохранённого typed definition обязательно.

## ACS-7.2.1 consumer binding: создание существа/объекта

Это opt-in consumer существующего B1 `effects[].kind=summon`, а не изменение
KB normalizer или разрешение исполнять любой `supported` DTO. ACS принимает
только отдельную active/self способность с явным положительным целым
`action_cost` (AP), без урона, статусов, cooldown, upkeep и других механических
эффектов. `effects[].target=self`; каждый summon содержит **полный** объект
`spawn` следующей формы (fingerprint в примере нужно заменить настоящим):

```json
{
  "schema": "ic-acs.spawn.v1",
  "kind": "spawn_entity",
  "template": {
    "type": "arpg_bestiary",
    "key": "wolf",
    "version": "1.0",
    "fingerprint": "sha256:<64 lowercase hex characters>"
  },
  "count": 1,
  "scope": "encounter",
  "group": "source",
  "controller": "source",
  "side": "source",
  "zone_policy": "unplaced",
  "duration": {"value": 3, "unit": "round"},
  "limits": {"per_source": 3, "per_encounter": 5},
  "conditions": ["source_active"],
  "upkeep": [],
  "on_spawn_effect": [],
  "despawn": "lifetime_end"
}
```

Все ключи обязательны, неизвестные ключи запрещены. `count` — 1..100;
лимиты — 1..10000, не меньше count. До 16 эффектов и 128 экземпляров на commit,
с существующим ограничением сериализованного ACS payload. Лимиты считают
созданные идентичности одного type/key в encounter (включая прежние версии
шаблона); expiry не освобождает лимит автоматически. `duration.value` —
1..2147483647, unit — round/own_turn. Lifetime и его исходный turn сохраняются
как данные создания; roster admission и продвижение lifetime здесь не выполняются.

Для entity разрешены пары group/controller `source/source` и
`independent/gm_pool`; вторая пара — только для исходного npc/monster.
Первая сохраняет текущую группу источника и копирует базовое назначение
контроллеров, без предметных/административных grants и без превращения
делегата в владельца. Независимая группа помечается next_round_pending.
Ни один вариант не создаёт turn, EntityTurn, AP или seal quota в этом этапе.
Существа до ACS-7.2.2 имеют admission=pending_roster и закрытые combat operations.

Шаблон существа — точный доступный `arpg_bestiary` IC-KB.read.v1 с указанными
version/fingerprint и проверенными характеристиками/17 сопротивлениями.
HP берётся из pinned combat_stats. Непустые loot, модификаторы, equipment,
дополнительные resources, conditions, grants, passive effects, triggers и
weaknesses не исполняются и блокируют этот consumer. Ability refs шаблона
закрепляются существующим registration-time обходом графа, без автоматической
выдачи этих способностей источнику. Никакие CS/Inventory owner records не создаются.

Для `spawn_object`: template.type=arpg_mechanics, group/controller=none/none.
Это явный service_mechanics/combat_template wrapper со schema
`af_kb.arpg.rules.v1`, version и ровно одной entries-строкой:

```json
{
  "schema": "af_kb.arpg.mechanic.v1",
  "key": "banner",
  "version": "1.0",
  "phases": [],
  "limits": [],
  "formula_refs": [],
  "object_definition": {
    "schema": "ic-acs.object-template.v1",
    "name": "Знамя",
    "properties": {"description": "Пассивный объект", "tags": ["banner"]}
  }
}
```

Object name — непустая строка до 191 символа; description — до 4096 байт;
tags — до 32 токенов `[a-z][a-z0-9_-]{0,63}`. Другие свойства запрещены.
Объект не имеет state/resources/controllers/group/participant/turn и не
является запасным bestiary NPC. Он существует в общем реестре entities
как passive_object; этот этап не добавляет его в UI боевых целей.

Единственная zone policy — unplaced, zone_id=NULL. Spatial-поля, неизвестные
шаблоны, неполный legacy summon, условия появления кроме source_active,
upkeep/on_spawn_effect и иные capabilities завершаются отказом, без координат
или правил, выведенных из имени.

Шаблоны читаются и закрепляются при исходной регистрации способности.
Preview/Seal работают только с этим графом и создают intent, без SQL spawn.
Commit не читает живую KB. Порядок intent — action/effect/ordinal; плоский
spawn_index начинается с 0 внутри source_event_id существующего
combat.resolved. Durable key `spawn:<source_event_id>:<spawn_index>` защищён
существующим UNIQUE entities.spawn_once. Result/event details и terminal
receipt содержат созданные ID/snapshot hashes. Повтор commit возвращает
тот же receipt; отдельного spawn endpoint или MyBB post нет.

## ACS-7.2.2 consumer extension: roster и lifecycle

Расширение действует поверх `ic-acs.spawn.v1` выше. Старые pinned DTO не
перечитываются из KB. У `spawn_entity` теперь разрешён необязательный объект
`lifecycle` с **точным** набором полей:

```json
{
  "admission": "current_round",
  "source_inactive": "despawn",
  "disappear_on": ["self_dead", "encounter_end"]
}
```

- admission: current_round / next_round. Без поля — next_round. Current round
  возможен только у source-group с уже существующим pending turn; изменяется
  только append roster/EntityTurn с CAS и аудитом before/after. Нет нового turn,
  AP, seal quota или deadline. Обычный publish закрывает групповой turn до
  создания identity: появление в таком commit не открывает ход повторно.
- source_inactive: persist / despawn / independent; отсутствие — persist.
  Inactive означает существующий life_state != active, не уход участника из
  боя. Effects проверяет условие после каждой атомарной операции, до следующего
  лечения. Independent прекращает обычную доступность до следующего roster;
  group/GM-pool назначаются при следующем round admission, без постоянного owner.
- disappear_on: уникальный список из self_dead / encounter_end. По умолчанию
  только self_dead. Ноль HP остаётся incapacitated, а не выдуманной смертью.
  Encounter end выполняется существующим combat_reset boundary.

Duration round уменьшается на round_end соответствующего encounter, включая
раунд создания. Duration own_turn — на end **самого призыва**, после его
roster admission. Это не счётчик страниц или литературных сообщений. Stamp
последней границы и её существующий durable receipt исключают повтор.

`spawn.upkeep` принимает те же явные B3 sustain costs, что ACS-5.2.2:

```json
[
  {"kind":"resource","resource_key":"hp","value":5,"timing":"sustain","period":{"value":1,"unit":"own_turn"}},
  {"kind":"resource","resource_key":"ep","value":3,"timing":"sustain","period":{"value":1,"unit":"own_turn"}}
]
```

Плательщик — исходный source_entity, anchor — его EntityTurn start, после
mandatory ticks и существующего status upkeep. Несколько призывов платят в
стабильном entity-ID порядке. Используются только существующие integer combat
balances; `ap` — тот же остаток общей группы, HP не может упасть до нуля от
поддержания. Нет implicit AP, новых EP или Inventory/item costs. Оплата одного
призыва атомарна: недостаток любого ресурса не списывает остальные и завершает
этот призыв. Ранние успешные оплаты не возвращаются. Last payment привязан к
boundary key. Смена на independent не меняет исходного плательщика upkeep.

Active count освобождается только после зафиксированного despawn. Source/key
и история сохраняются, независимость не обходит maximum count. На objects
это расширение не распространяется: lifecycle/upkeep объекта по-прежнему
UNSUPPORTED; Stage 8 не имитируется. Recursive summoning, произвольные
условия/скрипты, пространственные правила и on_spawn_effect остаются закрыты.

### Pinned presence rule для partial withdrawal/rejoin

GM-команды `partial_withdraw` / `rejoin_encounter` работают только при явном
правиле, закреплённом в config snapshot данного столкновения. При `create`
необязательный backend-параметр `presence_template` выбирает owner-authorized
arpg_mechanics/combat_template IC-KB DTO. В нём ровно одна B3 entries-строка
с schema/key/version, пустыми phases/limits/formula_refs и полем:

```json
{
  "presence_policy": {
    "schema": "ic-acs.presence.v1",
    "partial_withdraw": true,
    "rejoin": true,
    "requires_active": true
  }
}
```

Впоследствии используется этот pinned DTO, без live KB read. Это узкое правило
того же encounter и active entity, без дистанции, побега, наград, defeat или
смены стороны. Обе команды требуют session/encounter/participant CAS, reason,
POST/CSRF, operation key и существующую GM/native авторизацию. Меняется только
participation указанной identity; питомцы/остальные призывы не удаляются.
Возвращение не добавляет отсутствующего участника в текущий frozen roster,
не открывает terminal turn и не меняет AP, seal attempts, reaction/cooldowns
или ресурсы. Неизвестное либо отсутствующее правило блокирует команду.

Terminal despawn завершает состояния на самом существе, его source-bound
upkeep/own_turn и emitter barrier pools; target_turn/round эффекты на других
целях продолжают свои закреплённые сроки. Общий shield постоянного источника
не исчезает из-за удаления одного summon-target. История и ресурсы сохраняются.

## ACS-7.3.1 consumer binding: target policy и control_effect

Три независимые проекции: encounter participant.side_id/side_relationships,
base controllers.assignment_version и временные effects instances. Ни один
control_effect не записывает owner UID, базовые controllers или CharacterSheets.

### Target policy

Необязательный `rules.target_policy` способности — строка hostile_only,
allied_only, self_only, any_entity либо объект с полем kind. Custom имеет
точно такую форму:

```json
{
  "kind": "custom",
  "relationships": ["neutral", "hostile"],
  "entity_kinds": ["npc", "monster", "summon"]
}
```

Relationships — непустой уникальный список из self/allied/neutral/hostile;
entity_kinds — из character/pet/npc/monster/summon. Не-custom объект содержит
только kind. Неизвестные условия/ключи, scripting/spatial predicates не
исполняются. Any_entity означает доступные combat identities этого consumer,
без Stage-8 object interactions и без автоматического обнаружения скрытых целей.
Allied_only включает self; исключение self выражается custom relationships.

Без поля legacy single_enemy/multiple остаётся hostile_only; self spawn
остаётся self_only. `targeting` сохраняет существующую поддерживаемую структуру
single_enemy/multiple, а отношение определяется target_policy. Self spawn
не может получить расширенную policy. Status polarity, immunity и chance
проверяются отдельно: target_policy не является bypass этих правил.

Сервер строит только видимые и допустимые selector entries. Отношения берутся
из текущих сторон/таблицы relationships, не из постоянной faction. Resolver
повторно проверяет выбранные цели и eligible redirects; не заменяет сохранённые
цели при обновлении отношений. Relation/participant/assignment generations,
status/control proof и текущие protection dependencies связаны с Seal.

Direct damage, pinned periodic damage по союзнику/self и возможный видимый
allied intercept дают friendly_fire warning до Seal. Предупреждение не содержит
скрытых identity/definition данных. Seal/confirm принимают отдельный
`friendly_fire_confirmation` — opaque текущий server hash, не bool от клиента.
Без подтверждения новые rolls/quota не выделяются. ACK хранится в существующем
draft seal metadata. При изменении риска нужны свежий ACK и обычное reconfirm
с прежней tape. Урон союзникам не получает автоматического множителя.

### Control overlay

Opt-in KB status_def `mechanical_parameters.control_effect`:

```json
{
  "schema": "ic-acs.control-effect.v1",
  "controller": "caster",
  "priority": 10,
  "permitted_actions": ["ordinary"],
  "ability_keys": ["basic-hit"]
}
```

Ключи точные. Priority — целое -2147483647..2147483647, ability_keys —
1..64 уникальных KB keys. Это ограничение уже существующих способностей цели,
а не выдача новых. Status обязан иметь scope=combat, repeat_rule=independent,
source_scope=source, положительную duration target_turn/round. Periodic,
upkeep и blocks_ordinary_actions в этом control status не допускаются;
behavior constraints/charm из ACS-7.3.2 не угадываются по названию.

Применение проходит прежние status chance/resistance/immunity и механический
commit. Runtime control_overlay содержит authenticated caster UID и
base_assignment_version на момент применения. UID нельзя передать в draft или
вывести из permanent owner UID: при делегированном cast это действующий автор.
При нескольких слоях побеждает больший priority, затем более поздний applied_order.

Authorization читает активные pinned effects поверх **текущей** базовой
assignment generation. Overlay временно исключает обычные base/delegate
боевые действия для этой identity, но не меняет ownership и не переносится
автоматически на питомцев/призывов. Expiry/cleanse/dispel снимают только слой;
нижний слой либо актуальная базовая запись становятся эффективными без записи
старого значения в controllers. Новое законное назначение остаётся на месте.

Доступ требует текущей playable session membership, native topic rights,
combat gate и visibility. Overlay не открывает GM-hidden identity игроку,
не даёт полный snapshot, Inventory consume/equip/transfer/grant, GM management,
reward/CS editing, reaction registration или upkeep ordering. Builder выдаёт
только разрешённые keys с нейтральными labels, без private ability descriptions.
Права, уже существующие независимо от overlay (например GM management),
проверяются своими прежними policy, а не приобретаются через control_effect.

## ACS-7.3.2 — behavior_constraint binding

Опциональный typed `status_def.mechanical_parameters.behavior_constraint` исполняется
как ограничение допустимых действий/целей существующего status instance. Название,
`type`, локализованный label или ключ taunt/fear/compulsion не определяют правило.
Отсутствие descriptor сохраняет прежнее поведение; неизвестный descriptor не
превращается в разрешение. Новый registry/engine/таймер не создаётся.

```json
{
  "schema": "ic-acs.behavior-constraint.v1",
  "priority": 10,
  "scope": ["ordinary", "reaction"],
  "compatibility": {"group": "attention", "mode": "exclusive"},
  "on_no_legal_target": "block",
  "rules": [{"kind": "target_priority", "target": "source"}]
}
```

Все шесть полей обязательны; лишние поля отвергаются. `priority` — int32,
`scope` — непустой unique list ordinary/reaction (максимум 64); ordinary включает
обычные способности, item_consume, equipment_change и spawn, **без выдачи прав**.
`rules` — 1..16 правил. Target selectors только `source` (source entity этого
экземпляра) и `self` (affected entity); произвольные UID, entity IDs, локализованные
имена, spatial predicates и forced_flee не поддерживаются.

| kind | Точные поля | Поведение |
|---|---|---|
| target_lock | kind, target | Допустима только указанная цель |
| target_priority | kind, target | Если указанная цель допустима, выбирать нужно её; иначе применяется объявленная fallback policy |
| target_exclusion | kind, target | Исключить указанную цель |
| action_restriction | kind, mode, actions, ability_keys | mode=allow/deny; проверка категории и точного ключа способности |

Для `action_restriction.actions` — непустой unique list из ordinary, reaction,
item_consume, equipment_change, spawn; `ability_keys` — unique list 0..64 точных
ключей (0 означает все ключи **только перечисленных категорий**). Match — категория
в actions AND (список ключей пуст OR ключ присутствует). allow запрещает всё, что
не match; deny запрещает match. Это только сужение существующих grant, не право
применить незакреплённую способность, потратить чужой предмет или передать имущество.
Например compulsion может объявить allow ordinary + конкретные ability_keys;
fear — target_exclusion source; taunt — target_priority source. Возможны другие
имена и комбинации тех же примитивов, без нового кода по имени статуса.

`compatibility.group` — точный KB key до 64 символов; mode=exclusive/combine.
Для одной группы все активные применимые экземпляры должны объявить одинаковый
mode: несовпадение даёт UNSUPPORTED, а не угаданный приоритет. В exclusive берётся
один экземпляр: **больший priority**, затем **меньший applied_order**, затем
стабильное строковое instance ID. В combine используются все экземпляры в том же
порядке. Разные группы пересекаются, также в этом порядке; внутри экземпляра
правила выполняются по индексу KB. Никаких случайных tie-break или повторной очереди.

Сначала строится полный **серверный видимый** набор целей с текущей relationship
policy способности; он не равен переданным клиентом targets. source/self должны
входить в этот набор и быть active для lock/priority. Нельзя открыть hidden source
или заменить фиксированную цель при seal/commit. `on_no_legal_target`:

- block: недоступный lock/priority или пустое пересечение блокируют действие;
- ignore_rule: только неосуществимое target-правило пропускается; exclusion,
  оставляющий пустой набор, также пропускается. Предыдущий разрешённый набор
  сохраняется, новый противник не выбирается. Action restriction не отменяется.

Если итоговых целей меньше pinned target_count.min, действие BLOCKED. Неизвестный
fallback/selector/compatibility — UNSUPPORTED. Public результат содержит только
READY/BLOCKED/UNSUPPORTED, безопасный code/reason и разрешённые **видимые** ID,
без effect/source identity, скрытых участников или definitions.

Descriptor поддержан только для combat status, source_scope=source, duration>0
в существующих own_turn/target_turn/round. Срок, decrement, refresh/stack/removal,
pins и audit принадлежат Status/Clock. Нельзя совместить descriptor в одном spec
с control_effect, periodic или upkeep; это UNSUPPORTED. Отдельные совместимые
экземпляры могут сосуществовать. Refresh сохраняет прежний pinned spec/силу по
5.1.2, а не обновляет правило из latest KB.

Проверки: Builder catalog/target IDs, prepare/preview/seal, текущий Resolver
перед каждым действием, регистрация и исполнение реакции. Redirect eligibility
также сужается, но behavior сам не исполняет intercept или перенос атаки. При
блокировке реакции costs/slot не тратятся. Status и candidate-universe dependencies
входят в существующее confirmation/fact fence; старые samples/цели сохраняются.
Prepared actions ещё не исполняются: scope=prepared и принудительный побег не
эмулируются; будущий исполнитель обязан вызвать тот же gate при срабатывании.

## ACS-8.1.1 consumer binding: environment instances

Это opt-in расширение ACS consumer, а не изменение B1 normalization или
разрешение исполнять любой прочитанный JSON. Предыдущие ограничения 7.2.1/7.2.2
на object lifecycle заменяются только перечисленным здесь subset. Wrapper
`arpg_mechanics / service_mechanics / combat_template`, spawn descriptor,
registration-time template pin, fingerprint/version и source policies сохраняются.
`ic-acs.object-template.v1` остаётся совместимым passive marker без механических
эффектов, durability или GM operations; получает object state и срок из spawn.
Неизвестные поля `properties` по-прежнему запрещены.

Новый `object_definition`:

```json
{
  "schema": "ic-acs.object-template.v2",
  "name": "Знамя",
  "properties": {"description": "Источник восстановления", "tags": ["banner"]},
  "mechanics": {
    "categories": ["passive", "triggered", "interactive", "destructible"],
    "initial_status": "active",
    "durability": {"maximum": 12, "damage_types": ["physical"]},
    "passive": [{"key": "renew", "event": "source_turn_start", "effect": {"kind": "heal", "target": "source", "amount": 2}}],
    "triggers": [{"key": "bless", "event": "source_turn_end", "once": true, "effect": {"kind": "heal", "target": "source", "amount": 7}}],
    "gm_operations": ["create", "activate", "deactivate", "damage"]
  }
}
```

Все шесть полей mechanics обязательны. Categories — непустой уникальный subset
passive/triggered/interactive/destructible, в любой комбинации. Initial status —
active/inactive. Durability — null без destructible, иначе строго maximum
(положительный integer не выше 2^53−1) и непустой уникальный damage_types из
physical/elemental/true. Это уже конечный фиксированный урон прочности: DEF/RES,
HP живого существа, crit или universal durability не подставляются.

Passive/triggers — списки до 16 записей каждый; key уникален между обоими
списками и соответствует `[a-z][a-z0-9_-]{0,63}`. Требуется соответствующая
category. Event — строго source_turn_start/source_turn_end, совпадающий с
существующим Clock entity_start/entity_end **исходного source_entity_id**.
Эффекты исполняются только пока объект active и источник существует и не dead.
Heal разрешён только на source, amount — положительный точный integer.
Дополнительный triggered effect:

```json
{"kind": "damage_object", "target": "self", "amount": 1, "damage_type": "physical"}
```

Он требует destructible и явно разрешённый damage_type, уменьшает собственную
прочность через Effects; при нуле сохраняется terminal destroyed. Последующие
эффекты объекта не запускаются. Это позволяет выразить фиксированный расход
прочности механизма при срабатывании без произвольного callback.

Triggers требуют `once=true`: один раз за жизнь экземпляра, включая запрет
повтора на том же causal event. Passive здесь — автоматический периодический
источник фиксированного эффекта на явно названной границе, один раз на boundary;
не постоянный stat modifier и не spatial aura. Отдельных rolls нет: это fixed
causal subset без вероятности/выбора цели. Random triggers и прочие эффекты —
UNSUPPORTED, без получения новых samples или обхода существующей random tape.
CausalGraph проверяет ограниченный root→effect граф глубиной 2; дочерние heal/
self-damage не являются новыми object causal events.

Срок берётся только из immutable spawn.duration: round — round_end encounter,
own_turn — entity_end исходного source. Inactive тоже расходует срок. Истечение
переводит в terminal expired, не удаляя entity/snapshot/spawn event. Нет upkeep,
переноса source clock или автоматического воскресения destroyed/expired.
Повтор boundary использует прежний parent receipt и сохранённые stamps.

GM operations — уникальный subset create/activate/deactivate/damage. Activation/
deactivation требуют interactive; damage требует destructible. Create разрешает
GM выбрать только уже retained object spawn ability зарегистрированного engaged
source в этом encounter; весь ability должен создавать только objects. Свежий
KB lookup, JSON definition из клиента и GM override шаблона запрещены. Сохраняются
обычные per_source/per_encounter limits; terminal objects не освобождают лимит.

Backend API: `EncounterService::environment()->command($operation, $input)`.
Обязательны session_id, encounter_id, expected_version (session),
expected_encounter_version, expected_object_version, operation_key, reason.
Для create: expected_object_version=0, source_entity_id, ability_key. Для других:
entity_id; для damage дополнительно amount и damage_type. Неизвестные поля
отклоняются. POST/CSRF, native thread access и текущая session GM/owner role
проверяются до операции и повторно под session lock. Общий unresolved-publication
barrier сохранён. Команда не создаёт MyBB post и не является боевым действием
игрока или бесплатной выдачей ему AP.

Ordinary object targeting/interaction checks, progress, tools, awareness, cover,
spatial/zone predicates, arbitrary on_destroy/rewards, callbacks и random object
triggers не включены в этот binding. Их определения возвращают UNSUPPORTED.

## ACS-8.1.2 consumer binding: awareness, detection и stealth

Awareness — отдельный encounter ledger, не object status и не status effect.
Ключ: encounter + subject_kind(entity|object) + subject_id(existing entity_id) +
audience_kind(actor|control_group|side|encounter) + audience_id. Для encounter
используется ID самого encounter. Отсутствие записи означает unknown;
материализованная unknown допустима для коррекции. Уровни: unknown, suspected,
detected, identified. Изменения защищены awareness_version и parent transaction.
Прямое управление собственной identity является отдельным разрешением знать её;
оно не означает знания всех объектов группы. Temporary control не наследует
приватное знание всей source group.

### Perception и разрешённое раскрытие

Optional `perception` у object-template.v2 либо pinned bestiary definition:

```json
{
  "schema": "ic-acs.perception.v1",
  "tags": ["trap"],
  "stealth": {"schema": "ic-acs.stealth.v1", "states": ["hidden"], "targeting": "forbid"},
  "disclosure": {
    "suspected": {"hint": "Есть признаки механизма"},
    "detected": {"hint": "Обнаружен механизм"},
    "identified": {"hint": "Известный механизм", "name": "Ловушка"}
  },
  "passive": null
}
```

Все пять полей perception обязательны. Tags — до 16 уникальных tokens
`[a-z][a-z0-9_-]{0,63}`. Stealth — null либо точный descriptor выше, states —
непустой unique subset invisible/hidden/concealed; targeting — forbid/identified.
Эти состояния не являются уровнями knowledge. Forbid запрещает обычный выбор
цели даже при identified/GM knowledge; identified сохраняет требования к знанию,
авторизации и общей target policy. Self-действия управляемой identity сохраняются.

Disclosure имеет ровно три уровня. Допустим только hint, а на identified ещё
name; UTF-8 strings до 191 символа без NUL. Нет description/raw snapshot, KB ref,
GM reason или произвольного JSON. Suspected/detected DTO не содержит subject_id,
subject_kind или name. Identified разрешает стабильную identity; name выдаётся
только из разрешённых details, иначе используется нейтральная подпись.

Optional фиксированный passive check:

```json
{"event": "source_turn_end", "once": true, "level": "suspected", "audience": "control_group"}
```

Audience необязателен, default control_group. Только source_turn_end исходного
source объекта (для существа — самого subject), только один раз за instance.
Фиксированный результат не требует RNG. Срабатывание связано с реальным
entity_turn:<id>:end и отдельным durable awareness.check receipt. Не исполняется
по GET. Пассивная проверка знания не зависит от active/destroyed объекта: это
явно разрешённое обнаружение subject по событию, в том числе исторического следа.
Random passive, spatial/area/zone predicates и arbitrary callbacks UNSUPPORTED.

### Активный поиск и передача сведений

Active self ability, positive action_cost, effects=[]; отдельный opt-in field:

```json
{
  "schema": "ic-acs.awareness-action.v1",
  "operation": "search",
  "subject_kind": "object",
  "tag": "trap",
  "level": "identified",
  "chance": 65,
  "audience": "control_group"
}
```

Все поля обязательны кроме audience (default control_group). Operation —
search/share. Chance — integer 0..100, у share строго 100. Subject_kind —
entity/object; tag — точный KB token. Это encounter-wide tag scope без геометрии:
участвуют только subjects с собственным pinned perception/disclosure и этим
тегом. Нет client subject IDs, скрытых entries в selector или списка найденных
целей в preview/seal. Стоимость — AP исполнителя в существующей группе.
Смешанные damage/status/spawn effects, upkeep, dynamic costs/formulas и неизвестные
механические поля этого action закрыты.

Search — **одна** проверка на весь объявленный tag scope, независимо от числа
или отсутствия subjects. Preview не выбирает success и не вызывает RNG. В Seal
существующий uniform53 hit slot этой самостоятельной search action используется
как detection sample; crit slot сохраняется неиспользованным. Это не повторное
использование hit другой атаки. Success: `100*u < chance`. Parent causal key —
sealed-action:<sealed_action_id>, существующие rolls/check_kind=hit/roll_index=0.
Commit/reconfirmation используют прежний tape. No-match и failed search имеют
тот же публичный shape. Новая попытка требует новой разрешённой sealed action,
AP и квоты; retry прежней publication возвращает receipt.

Share — самостоятельное разрешённое действие с AP cost; источник должен уже
знать subject на передаваемом уровне. Передаются только имеющиеся у источника
разрешённые details, с отсечением name ниже identified. Private KB disclosure
не дополняет сведения отправителя. Actor/group/side вычисляются сервером по
текущей identity, а не UID/маске/произвольному audience ID из клиента. Литературный
текст knowledge не меняет. Actor/side/group/awareness dependencies входят в
существующий confirmation/fact fence. Изменение knowledge требует reconfirm,
не новых samples и не автоматической подмены целей.

### Явное массовое воздействие на скрытые объекты

Отдельный self action с positive action_cost, effects=[] и полем:

```json
{"hidden_mass_effect": {"schema": "ic-acs.hidden-object-mass.v1", "tag": "trap", "amount": 2, "damage_type": "physical"}}
```

Не совмещается с awareness_action или другими effects. Это fixed final durability
pulse по всем object subjects encounter с данным perception tag, нетерминальным
состоянием и явно допускающим данный damage_type destructible definition.
Порядок — стабильный entity_id. Нет geometry/zone lookup, stat/RES fallback,
неявной прочности или выбора recipient ID в клиенте. Пустой eligible scope тоже
расходует AP и имеет тот же публичный shape. Standard sealed samples сохраняются
неиспользованными; нового causal RNG нет. Unknown recipients не попадают в
выбранные action targets, counts, summary или receipt. Изменяется durability,
но не knowledge; отдельно объявленный passive detection на parent boundary
остаётся самостоятельным причинным событием. Обычный targeting=forbid не
является запретом этой явно разрешённой KB mass policy. Creature mass selectors
и spatial area effects остаются UNSUPPORTED.

### Скрытность существ

Typed status_def.mechanical_parameters.stealth использует тот же
ic-acs.stealth.v1 descriptor. Только combat status; его наложение, срок, снятие,
версии и pinned source принадлежат существующим Status/Effects/Clock. Detection
не удаляет статус. Пересечение нескольких forbid слоёв остаётся запрещающим.
Неподписанные boolean invisible/hidden/concealed/reveal_on_action не получают
семантики по имени; unsupported. Штрафы/бонусы, reveal_on_action и пространственные
проверки в этом binding не реализованы.

### Авторизация и выдача

AudienceService применяется до селекторов, choices/legal_targets, object/knowledge
notices и HTML/JSON. Native session membership и прежний participant visibility
ceiling остаются отдельными gates: visibility=participants само по себе больше
не создаёт знание, а visibility=gm не открывается одной записью identified.
Действительные owner/base/delegate grants дают знание управляемой identity;
аудитории остальных subjects проверяются по отдельным ledger rows. Unknown не
попадает в notices/totals/disabled target choices. Draft restore с отозванным
знанием отказывает безопасно, не меняя сохранённые actions/prose/tape.

Combat cards сохраняют прежний GM-only detail gate. Public Publish/Recovery
receipts фильтруют неизвестные spawns и не выдают snapshot IDs/hashes известным
player spawns; immutable stored receipt/result/hash не переписываются. Игроку
не возвращаются hidden-state summary hash fields. Журнал/GM diagnostics остаются
под GM gate; Outbox не содержит нового knowledge/subject payload. Новых notification,
export или statistics consumers нет; будущие consumers обязаны применить эту же
policy до формирования DTO. Public request cache карточек разделён по viewer,
session/encounter, native admin flag, ролям, assignments/delegations, audience и
awareness generations; истечение прав учитывается. Общего GM/player DTO cache нет.

GM backend `EncounterService::awareness()->set()` принимает точный tuple,
expected session/encounter/awareness versions (0 для отсутствующей строки), level,
whitelisted details, reason и operation_key. POST/CSRF, native/session GM rights,
subject/audience scope проверяются сервером. Аудит и CAS атомарны, повтор ключа
идемпотентен. Смена аудитории — отдельная tuple-запись с собственным CAS; прежнее
знание не удаляется неявно. Изменения не обновляют mechanical stealth/AP/ходы.

### ACS-8.2.1: typed object interaction subset

`ic-acs.object-template.v2` категории `interactive` может содержать optional
`interactions` с schema `ic-acs.object-interactions.v1`. Это данные общего
интерпретатора ACS, не callbacks. Неизвестные поля и неподдержанные последствия
возвращают UNSUPPORTED. Старые templates сохраняют прежнюю семантику.

Обязательные поля descriptor:

| Поле | Контракт |
|---|---|
| states / initial_state | 1–32 уникальных KB-токена и один из них |
| progress | null либо `{initial, cap, decay_per_round}`; целые, cap 1–1000000, остальные 0..cap |
| actions | 1–16 явно определённых взаимодействий |

Каждое action содержит все поля:
`key`, `label`, `kind` (`disarm`, `unlock`, `activate`, `repair`, `interact`),
`actor_kinds` (character/pet/npc/monster/summon), `required_abilities` (прямые доступные
закреплённые способности), `minimum_stats` (минимумы именованных характеристик),
`allowed_states`, `costs`, `tool`, `check`, `outcomes`, `retry`.
Kind не выбирает PHP-handler и не добавляет последствий. Label — публичная
подпись для identified audience. Скрытые сведения в неё не помещаются.

Costs — один положительный `{kind:ap, amount}` и optional положительные
`{kind:resource, resource, amount}` без повторов ресурсов. Tool — null либо
`{mode:requires|consumes, kb_key, qty:1}`. В этом subset инструмент — реальный
неvisual `equipment/arpg_item` собственного character; custody/reservations
учитываются. Requires не резервирует и не расходует предмет. Consumes использует
same-writer IC-INV-1 reserve/consume только для поддержанных owner protocol
subtypes consumable/ammo; `on_use` предмета не выполняется.

Check содержит `formula` — полный fingerprint-verified snapshot
`af_kb.arpg.formula.v1` — и `bindings`. Output unit `interaction_score`, type
number, rounding none; min/max обязательны. Входы имеют тип number и связываются
с `roll` (сохранённый uniform53 u), `progress` либо `stat:<key>`. При отсутствии
roll binding никакой универсальный шанс не добавляется. Preview не вычисляет
исход; seal фиксирует существующий tape; commit использует тот же tape.

Outcomes — 1–4 непересекающихся смежных диапазона `[from,to)`, последний включает
to; вместе покрывают объявленные min/max формулы. Порядок — по from. Каждый
kind (`critical_success`, `success`, `partial_success`, `failure`) встречается
не более одного раза и существует только при явном описании. Все поля outcome
обязательны: `kind/from/to/state/activation/progress/repair/effects`. State —
один из states; activation — null/active/inactive. Progress — null либо
`{operation:add|set,value}`; add допускает отрицательный вклад, set=0 — явный
reset. Результат ограничивается 0..cap. Repair — целое 0..1000000, положительное
значение требует объявленной durability; максимум берётся только из template.
Терминальные объекты не ремонтируются и не активируются.

Effects — 0–8 `{kind:heal_actor,amount}` либо
`{kind:damage_actor,amount,damage_type:physical|true}`. Положительное целое
amount проходит существующий Damage/Effects; последствия не вызывают новый
processor. Статусы, стихийные эффекты, чужие/пространственные цели, произвольные
trigger callbacks не входят в этот subset и блокируются целиком.

Retry — `{scope:actor|object,limit:1..1000,terminal_outcomes:[...]}`. Сервер
сохраняет число подтверждённых попыток и terminal flag. Каждый вклад привязан к
`sealed-action:<id>` и combat event, actor и action key. Новая HTTP-отправка не
создаёт новый вклад. Cooldown по времени/раундам не подставляется вместо явно
описанного лимита; такой расширенный контракт пока UNSUPPORTED. Положительный
`decay_per_round` применяется только существующим round_end Clock boundary,
защищённым last_boundary, в этом subset только для duration.unit=round;
положительный round decay с own_turn lifetime — UNSUPPORTED, 0 означает отсутствие decay.

### ACS-8.2.2: sequential cooperation subset

Interactive `ic-acs.object-template.v2` может содержать `cooperation` с schema
`ic-acs.cooperation.v1`. На один object entity приходится одна задача; её KB
pin — исходный immutable object template snapshot. Неизвестные поля/условия и
неподдержанные политики блокируют контракт. Литературный текст не читается как
механическое действие.

Обязательные поля:

| Поле | Семантика |
|---|---|
| kind | `cooperative_check` или `cooperative_objective` |
| label / visibility | Подпись до 96 символов; `known` (только identified object audience) либо `gm` |
| cap | Явная целая цель 1..1000000; начальный прогресс 0 |
| object_statuses | Непустой список разрешённых active/inactive |
| object_changed | `reconfirm` — актуальное состояние и прежний tape; `block` — запрещать действие при любом отличии от creation object_version |
| contributor_inactive | Только `retain`: подтверждённый вклад/помощь сохраняются; новая попытка требует активного исполнителя |
| action | Typed action из 8.2.1 с уточнениями ниже |
| assist | null либо typed effect, описанный ниже |
| completion | Явный список 0..8 разрешённых последствий достижения cap |

Action использует actor_kinds, required_abilities, minimum_stats, AP/resource
costs, check/Formula snapshot, outcomes и retry из 8.2.1. Синтетические
allowed_states/state равны `open`; tool=null, activation=null, repair=0,
outcome effects=[]; progress=null либо `{operation:add,value:<неотрицательное
целое до cap>}`. Это состояние задачи, не подмена interaction state объекта.
Вклад ограничивается оставшимся cap. Retry scope/limit/terminal_outcomes
применяются к подтверждённым check/contribute records; assist не подменяет
попытку проверки. Условия числа/профессий участников, negative/reset/decay
общего прогресса, spatial predicates и arbitrary callbacks не поддержаны.

Check bindings дополнительно допускают `assist`: сумма действующей помощи
конкретному исполнителю этой задачи. Формула явно определяет, как использовать
её вместе с roll/progress/stat inputs. Универсального бонуса к результату,
успеху, атаке или урону нет. Если assist определён, binding должен присутствовать;
при отсутствии помощи input равен 0. Остальные исходы/пороги и проверка pin
остаются контрактом 8.2.1. Числовой score, outcome и фактический вклад сохраняются.

Assist содержит `ap_cost` (положительное целое), `value` (1..1000000),
`duration_rounds` (1..1000), `allow_self` (boolean). Optional `uses` — 1..1000,
по умолчанию 1; `stacking` — reject/replace/sum, по умолчанию reject;
`max_stacks` — 1..8, по умолчанию 1, значение больше 1 допустимо только для sum.
Идентичность помощи — один pinned effect definition задачи и recipient,
независимо от helper. Reject не складывает и не обновляет срок. Replace явно
замещает активную помощь, сохраняя её историю. Sum ограничен max_stacks.
Каждая использованная активная помощь теряет одно использование при check;
завершение задачи прекращает оставшуюся scoped помощь, сохраняя её историю.
Использованный/истёкший эффект не даёт бонуса следующей попытке.

Это отдельный effect instance со source, recipient, pinned definition, duration,
remaining uses, stacking policy и cause. Recipient — активный известный союзник,
доступный существующей target policy; контроль над ним не передаётся помощнику.
Duration уменьшается только existing Clock round_end, не GET/Builder. Source
incapacitation не отменяет подтверждённую помощь при объявленной retain policy.
Помощь за пределами этой задачи, ordinary attack modifiers, предметные расходы
и новые status handlers не добавляются.

Completion допускает `{kind:object_activation,status:active|inactive}` и
`{kind:heal_finisher,amount:<положительное целое>}`. Применение идёт через общий
Resolver/Effects, одним подтверждённым событием. Loot/Balance/EXP, произвольные
статусы и межпостовые распределённые транзакции не выводятся из завершения.

Wire: `object:<entity_id>:coop-check`, `...:coop-contribute` либо
`...:coop-assist-<recipient_entity_id>`, targets=[object entity_id], parameters=[].
Префикс coop- зарезервирован только у templates с cooperation. Прежние object
interactions без этого descriptor не меняют смысл.

Durable contribution key — `objective:<objective_id>:sealed-action:<id>`;
source_event_id — реальный `combat.resolved` journal event. Каждое sealed action
имеет отдельный tape/cause, в том числе внутри одного group post. Общая задача
CAS-защищена objective_version; contributions имеют global UNIQUE. Completion
содержит completion_cause и completed_event_id. Повтор submission/recovery
возвращает старый terminal receipt и не выполняет завершение заново. Sequence
успешных commit определяет порядок вкладов. Смена зависимостей до freeze
требует reconfirm на прежних rolls; frozen конфликт остаётся в прежнем R2
quarantine/recovery protocol. Подтверждённые чужие вклады не переписываются.

Public progress DTO содержит только разрешённые identity/label/progress/cap/
status/version. Unknown/suspected/detected и GM-only задачи отсутствуют целиком,
включая choices, disabled choices и aggregate totals. Contributors, conditions,
assist definitions и raw snapshots не входят в player DTO. Draft restore также
проверяет текущую видимость задачи и recipient; старый draft не даёт право
читать отозванные сведения. Общего публичного cache этого DTO нет.

## ACS-8.3.1 spatial subset

Опциональный `arpg_mechanics/combat_template` содержит ровно одну entry с
пустыми phases/limits/formula_refs и `spatial_definition`. Descriptor
`schema=ic-acs.spatial.v1` задаёт mode=single_zone|zones, default_zone
(единственный zone key для single_zone, null для zones), zones, connections,
legacy_range, leave_engagement=allow|block, engage_ap, leave_ap,
line_of_effect (boolean capability).

Zone: key, name, visibility=public|gm, line_of_effect boolean. Connection:
from/to zone keys, status=open|blocked, range=near|medium|far,
line_of_effect boolean, optional positive ap_cost (default 1). Максимум 64 зоны
и 512 уникальных направленных связей. Переход только по одной открытой связи;
транзитивный поиск пути отсутствует. В одной зоне distance=near, либо engaged
при явном активном контакте пары. Между зонами используется range прямой
открытой связи; отсутствие связи означает unreachable. Обратная связь не
подразумевается. Не назначенная позиция в zones блокирует пространственные
действия; single_zone допускает implicit default без записи на чтении.

Ability `spatial_range` содержит ровно schema=ic-acs.range.v1,
distances (непустой список engaged/near/medium/far), line_of_effect boolean.
При включённой карте пустой range использует явный legacy_range карты.
Legacy range=0/"0" означает незаданную дальность.
Без карты прежний пустой range сохраняет прежнее поведение; явный spatial
range без capability возвращает UNSUPPORTED. LoE требует включённой capability
и разрешения конкретной зоны/связи. Awareness проверяется отдельно до range.

Voluntary wire: spatial:move:<zone_id>, targets=[actor];
spatial:engage:<entity_id> и spatial:leave:<entity_id>, targets=[entity].
parameters=[]; AP вычисляет сервер по виртуальному состоянию. Contact требует
одной зоны и явного перехода; самостоятельной opportunity attack нет.

Зарегистрированная active single_enemy ability может содержать
`spatial_effect={schema:ic-acs.forced-movement.v1,kind:forced_move|teleport,
destination:<zone key>,break_engagements:true}` и явную target_policy.
Это deterministic on-cast effect через прежний Resolver; источник оплачивает
AP ability, цель не оплачивает AP. forced_move требует прямой открытой связи,
teleport — явного существующего destination. Произвольные направления,
условные on_hit movement, callback, координаты и эмуляция неизвестных spatial
predicates не поддерживаются. Неизвестные поля блокируются.

GM configure сохраняет полный KB pin в immutable ACS snapshot; команды
position/connection/zone/engagement требуют native/session GM, POST+CSRF,
версии session/encounter и соответствующего spatial row, reason и operation
key. Изменения пишутся в прежний ACS journal. Combat movement фиксируется
только existing atomic R2 commit. Read dependencies включают только реально
прочитанные позиции, зоны, directed edges и контакты, включая отсутствие
строки. Изменение посторонней связи не требует нового confirmation.

## ACS-8.3.2 cover and obstacle subset

Optional `cover` и `obstacle` — только в object-template.v2 с category passive.
Они используют прежний object entity/snapshot/version, не отдельный barrier HP.

`cover` содержит ровно:

```json
{"schema":"ic-acs.cover.v1","category":"partial","capacity":2,
 "occupy_ap":1,"leave_ap":1,"speed_bonus":10,"def_bonus":20,
 "res_bonuses":{},"blocks_line_of_effect":false,"same_zone":true,
 "on_move":"leave","on_destroy":"remove"}
```

Category — partial/substantial/complete, без встроенных процентов/формул.
Capacity и AP — positive integers <=1000000; bonus — nonnegative integer
<=1000000. RES keys должны существовать в retained elemental resistance
context фактической цели, иначе UNSUPPORTED. Speed добавляется после прежних
stat modifiers, DEF/RES передаются в прежний Damage; immunities, penetration,
rounding, barriers и HP не заменяются. True damage сохраняет прежние правила.
blocks_line_of_effect задаётся независимо от category и bonuses.

Один объект может иметь несколько active assignments до capacity; у существа
не больше одного действующего cover (автоматического stacking нет). Занятие
требует active object и одной явно определённой зоны. Same-zone не создаёт
assignment автоматически. Назначение хранит полный pinned cover policy,
assignment_version и existing entity IDs. Добровольные wire действия
`cover:enter:<cover entity_id>` / `cover:leave:<cover entity_id>` имеют
`targets=[actor]`, parameters=[], стоимость по KB, отдельный seal. Перемещение
защищаемого прекращает assignment; GM relocation тоже журналирует прекращение.
Укрытие с inactive/expired/destroyed object или вне текущей зоны цели не даёт
бонус. Destruction снимает active assignments один раз; history не удаляется.

`obstacle` содержит schema=ic-acs.obstacle.v1 и edges (1..64), каждый:
from/to — разные zone keys, blocks_movement и blocks_line_of_effect boolean,
on_destroy=null либо `{status:open|blocked,line_of_effect:boolean}`. Binding
направленный, только внутри encounter карты; никаких координат или поиска
пути. Active obstacle — самостоятельный gate, а не автоматически назначенное
укрытие. При отсутствии spatial capability такой контракт UNSUPPORTED.
On_destroy изменяет существующую точную connection с увеличением версии;
неизвестная зона/connection блокирует всю операцию. Другие blockers того же
edge продолжают действовать. Terminal damage повторно не запускает последствия.

Ordinary/multiple abilities и прежний hidden_mass_effect могут явно задавать:

```json
{"environment_policy":{"schema":"ic-acs.environment-target.v1",
 "ignores_cover":false,"requires_line_of_effect":true,
 "affects_zone":null,"penetrates_obstacles":false}}
```

affects_zone — null либо точный zone key. Для explicit multiple проверяет
выбранные цели, не раскрывает и не выбирает скрытых существ автоматически.
Hidden-object mass серверно выбирает tag scope прежнего perception contract,
ограничивает его заданной зоной и проверяет LoE/blockers каждого объекта.
Игнорирование cover отключает bonus, но не blocks_line_of_effect/преграды.
Penetration разрешает object blockers, но не отменяет awareness/target policy,
range, базовую capability/LoE зоны или связи. Отсутствующий descriptor означает
ignores_cover=false, requires_line_of_effect=false, affects_zone=null,
penetrates_obstacles=false; ранее заданный spatial_range.line_of_effect также
остаётся самостоятельным gate. Неизвестные поля/направления не исполняются.

Intercept использует собственные position, cover policy, defenses и barrier
pools; same hit/crit samples пересчитываются для resolved target. Недоступный
по range/obstacle/cover interceptor пропускается до расхода реакции. Cover
исходной цели не переносится. Публичный DTO не содержит hidden assignment,
policy, obstacle identity или причин отказа; GM detail gate карточки сохранён.

Dependency set включает relevant target assignments, capacity при занятии,
object versions и directed blocker set, включая отсутствие записи. Не связанные
cover/obstacle objects исключены из прежнего глобального object hash, их
реальные чтения/изменения входят в scoped cover hash и SQL fence. Прежние
non-cover object dependencies сохранены. Изменение relevant assignment/wall
требует reconfirm на прежней tape; target не переназначается. GM correction
требует native/session GM, POST/CSRF, CAS, reason, operation key и existing
encounter.cover_assignment audit; произвольный policy JSON не принимается.

## ACS-8.3.3 integration bindings

Новых KB schemas/formulas/default bonuses нет. Object interaction и cooperative
operations проходят существующий spatial range, затем тот же object obstacle/
LoE gate Resolver. Assist дополнительно проверяет actual recipient: текущего
активного известного союзника, его range/LoE/stealth. Доступность самой задачи
не разрешает помощь недоступному recipient. Публичный progress и draft restore
используют ту же awareness/position policy, что catalog/prepare.

Привязка object action хранится сервером по action index, включая уникальную
consumes-tool reservation. Повтор одного ability key не заменяет reservation
предыдущего sealed action. Клиентский action shape/parameters не расширен.

Spatial configure сохраняет новый immutable encounter config snapshot вместе
с отдельным KB map snapshot. Для уже существующего base-only config snapshot
8.3.1 readiness допускает только две spatial extension fields после полной
проверки отдельного immutable spatial pin; остальные config fields по-прежнему
должны точно совпадать. Чтение не переписывает snapshots или конфигурацию.

Spawn identity остаётся source_event_id + spawn_index / existing entity_id.
После commit и обычного admission/position/awareness checks этот же объект
доступен поддержанным interactions/objectives/cover. Не вводятся provisional
client entity IDs, ссылки на ещё неизвестный future spawn или автоматическое
раскрытие цели в той же незавершённой публикации. R2 и Inventory gates прежние.

## ACS-9.1.1B prepared item cost binding

`ic-acs.prepared.v1.additional_costs` допускает следующий явный item subset:

```json
{"kind":"item","key":"trigger-ammo","amount":1,"timing":"on_trigger",
 "selection":"explicit",
 "definition":{"type":"arpg_item","key":"iron-arrow","version":"1.0",
 "fingerprint":"sha256:<64 lowercase hex digits>"}}
```

key — логическая идентичность cost, definition — точный KB item pin. Поддержаны
только owner-normalized equipment consumable/ammo, без Appearance. Предмет
используется как стоимость; его on_use не исполняется. Неизвестные kinds,
selection, timing, поля и неполный pin — UNSUPPORTED. amount — целое 1..1000000.
Resource descriptor не получает дополнительных item fields.

Wire action сохраняет прежние actor/ability/targets и параметры
`{"prepared_items":[{"cost_index":2,"inventory_item_id":"22"}]}`.
Индекс относится ко всему additional_costs, включая resource entries. Ровно
один выбранный Inventory ID на каждый item cost; повтор cost index и лишние
поля запрещены. Один и тот же stack допустим для нескольких costs только при
достаточном суммарном свободном количестве. Автоматического выбора замены нет.

Сервер проверяет authenticated source owner, действующее управление, native/
session permission, независимый owner spending grant, scope, custody, live KB
pin, item fingerprint, owner version и глобальные reservations. В этой версии
чужие предметы, в том числе по одному лишь controller/delegation/GM праву,
не поддержаны. Каталог содержит только разрешённые собственные экземпляры.

Seal закрепляет по каждому cost index логический key, item definition pin,
конкретный item_id, owner_uid, qty, timing, fingerprint, immutable item definition
payload, inventory_version и
полный исходный reserve_receipt с reservation id/version/operation identity.
Разные costs имеют независимые reservations даже на одном stack. Весь набор
сохраняет итоговую post-reserve owner version. Нужные позиции входят в seal
confirmation dependencies. Смена owner version/KB/grant не заменяет binding;
сохраняются draft/seal/tape и безопасный конфликт.

При prepared publication on_prepare consume фиксируется existing owner
participant в той же ACS transaction; on_trigger остаётся reserved/pending.
Prepared contract содержит исходные bindings, consume receipts и owner version
после собственной оплаты. Internal preparedTriggerItems принимает только
active/paid запись, проверяет immutable contract/seal и возвращает исходные
bindings плюс prepared_inventory_version. Это handoff для ACS-9.1.2, без выбора
другого ID, нового reserve, trigger dispatch или consume.

Cancel/expiry освобождает только on_trigger остатки. Release использует прежний
owner protocol и stable `acs:prepared:release:<prepared_id>:<cost_index>`.
Нет полномочий или подтверждённого release — сохранены reservation,
prepared cost_state=recovery_required и scoped prepared.release obligation в
существующем operations journal. GET и retry terminal command не повторяют
release. Явный owner POST prepared_release сначала делает lookup того же ключа;
только доказанный not_found допускает тот же release внутри same-writer
transaction. Оплаченные AP/resources/consumed qty не возвращаются.

## ACS-9.1.2 prepared trigger execution subset

Регистрация 9.1.1/9.1.1B сохраняется. Для автоматического исполнения требуется
дополнительное pinned поле prepared_action.execution:

```json
{"schema":"ic-acs.prepared-execution.v1","event_kind":"combat.primary",
 "phase":"after_damage","priority":100,"requires_hit":true,
 "on_unavailable":"retain","emit_prepared":false,"emit_active_reactions":false,
 "limits":{"max_depth":2,"per_cause":1}}
```

Поддержан primary single-target strike с одним action в публикации, без
interleaving с EntityTurn-end work или derived reflection/lifesteal. Trigger
on_targeted/source дополнительно требует фактического hit/crit по source;
перенаправленный на другое существо удар этому условию не соответствует.
Фиксированная цель исполнения остаётся выбранной при первоначальном seal.
Priority — явное целое; prepared queue сортируется по priority, source event
registration order и стабильному prepared ID. В текущем subset при наличии
active after_damage reactions требуется строго более поздний priority: иной
порядок возвращает ACS_PREPARED_PHASE_ORDER_UNSUPPORTED. Другие фазы,
multi-action/multi-target interleaving и derived event kinds не исполняются
под видом after_damage.

on_unavailable=retain сохраняет active commitment после skipped execution;
cancel прекращает его с сохранением paid history и освобождением только unused
reservations по 9.1.1B. Unsupported capability не превращается в implicit cancel.
requires_active=true сохраняется. Неизвестные execution fields/policies и
отсутствующий execution descriptor — UNSUPPORTED. Старые pinned contracts
не переписываются и не получают новой механики по умолчанию.

emit_prepared=false и emit_active_reactions=false — явные условия поддержанного
subset, а не скрытый новый глобальный depth limit. Для root→prepared cause
используется CausalGraph с указанными KB max_depth/per_cause. Recursive child
chains, активные реакции от такого child и дополнительные emitted prepared
causes здесь UNSUPPORTED; неизвестный callback/selector не запускается.

Causal identity — prepared_action_id + trigger_event_id. При первой подтверждённой
попытке commit существующей frozen publication сервер сохраняет metadata-only
prepared.trigger_sealed event и armed execution/rolls. Event включает исходный
submission/sealed action/hash/target и mechanics_confirmed=false. Этот causal
seal существует до применения HP/AP и сохраняется при позднем rollback.
Его operation key стабилен для submission/sealed action/subject; UNIQUE таблиц
prepared_executions и rolls защищают повтор. Ни клиент, ни GET, preview,
SealService confirmation или recovery lookup не предоставляют samples.

Механический commit повторно проверяет prepared version/hash/status, originating
controller/delegation/native membership, source/group, ability pin, behavior,
awareness, range/cover/LoE и ресурсы. Read-only originating-principal context не
меняет authenticated MyBB UID и не является Inventory spending permission.
Исполнение проходит тот же Resolver/Effects без AP cost и EntityTurn-end work,
с неизменными сохранёнными hit/crit samples. В executions и parent event result
сохраняются source/trigger/parent provenance, проверка, costs/receipts, deltas,
causal trace и terminal state. Повтор committed parent читает прежний receipt.

on_trigger item consume использует только исходные 9.1.1B bindings и reservation
IDs; новый reserve не создаётся. Применяются current owner version/pin/fingerprint,
исходный reserve receipt и stable consume key по prepared/trigger/cost index.
Stage-6 same-writer owner participation сохраняется. При отличающемся runtime
owner principal item execution блокируется; read-only source principal не
выдаёт право расходовать чужое имущество. Неизвестный/orphan consume сохраняет
parent recovery barrier, без повторного consume и освобождения неизвестного
расхода. On_prepare costs и prepaid AP повторно не оплачиваются.

## ACS-9.1.2A — phase interleaving extension

Этот consumer расширяет фазовые ограничения предыдущего раздела, не переписывая
исторические contracts/seals. Schema `ic-acs.prepared-execution.v1`, event_kind
`combat.primary`, fixed sealed target, priority, on_unavailable и explicit limits
сохраняются. Поддержаны:

| execution.phase | requires_hit | Точка выполнения |
|---|---|---|
| on_targeted | false | После on_cast, до before_hit и hit |
| before_hit | false | До проверки hit с прежними samples |
| after_hit | boolean | После hit/on_hit, до damage |
| after_damage | boolean | После damage/on_damage, до reflection/lifesteal |

Для early phases requires_hit=true UNSUPPORTED: результат будущего hit не
используется как условие до своей фазы. В late phases true требует успешного
hit по текущему subject; false допускает и miss. Неизвестные phase/event kinds,
recursive emission, дополнительные selectors/callbacks остаются UNSUPPORTED.

Prepared и active reactions объединены в существующей фазовой очереди Resolver.
Фазы не переставляются priority. Внутри: меньший KB priority, immutable
registration session event sequence, decimal stable ID; при полном совпадении
из разных реестров — стабильный kind discriminator. Prepared использует свой
source registration event. Для реакции causal_order читается из существующего
encounter.reaction_register event/result, с проверкой content hash; её прежний
локальный registered_order не подменяется и не перезаписывается. Отсутствующее
доказательство cross-registry registration order блокирует causal resolution.
Приоритеты KB и ordinary reaction budget не меняются.

Несколько primary actions и multiple targets обходятся в исходном sealed order.
Каждый action/target/phase имеет отдельный durable trigger event; после первого
executed commitment последующие причины записываются skipped/unavailable.
Прежний after_damage operation key сохранён для recovery уже armed 9.1.2;
остальные фазы добавляют phase к ключу. До механики сервер сохраняет все нужные
hit/crit causal checks. Для committed parent lookup предшествует arm/RNG.

Child Resolver получает текущий общий virtual state. Следующая реакция, цель,
primary action и EntityTurn-end boundary видят его HP/resources/barriers/status
changes. Дополнительной SQL-проекции child нет: итог пишет прежний CombatCommit
writer одним CAS/transaction. Owner participation остаётся same-writer;
child savepoint не освобождает неизвестный расход. Непойманная integrity/causal
ошибка откатывает parent целиком, сохраняя ранее durable causal tape.

Existing passive effects исполняются в прежних разрешённых точках реакции;
reflection затем lifesteal — после after_damage. Они не становятся новыми
prepared trigger kinds. Prepared chains/active reactions от child по-прежнему
явно запрещены emission contract. Новые Inventory grants не выдаются. Неизвестный
runtime owner outcome сохраняет R2 recovery barrier. Если virtual control overlay
изменился относительно проверенной owner/controller projection, текущая ветка
возвращает UNSUPPORTED вместо исполнения со старыми полномочиями.

Frozen primary confirmation проверяется прежним способом до causal resolution.
В immutable результате confirmation_summary хранит исходное доказательство,
summary/plan/final описывают фактически применённое interleaving. Internal prepared
phase markers не выдаются карточкой за обычные активные реакции; hidden prepared
contracts не добавлены в player DTO.

Legacy prepared contracts без execution descriptor сохраняют diagnostic
UNSUPPORTED без механики, implicit phase, нового RNG или implicit cancellation;
это не блокирует исходный primary strike.

## ACS-9.1.2B — owner-authorized trigger item cost

Для новых owner-issued preparations с on_trigger consumable/ammo cost fixed
binding дополняется owner_obligations[cost_index] — receipt/hash существующей
owner reservation, связанный с prepared ID, original owner, cost, pins и grant
generation. Он выдаётся в confirmed registration transaction, не клиентом.
Точный internal authorization/revocation contract:
[IC-INV-1 prepared_reserved_consume.v1](ACS_INVENTORY_OWNER_PROTOCOL.md#acs-912b--prepared_reserved_consumev1-internal-same-writer).

Иной runtime author trigger не получает обычных Inventory прав. Consume проходит
OwnerProtocol::participate с прежней reservation и stable prepared/trigger/cost
operation key после live owner-policy decision. AP/on_prepare повторно не
оплачиваются. Unknown owner outcome, изменённая reservation/ownership/binding
не маскируются обычным skip; parent сохраняет rollback/recovery barrier.
Revoked generation не восстанавливается из старого reserve receipt. Known deny
использует лишь ранее pinned retain/cancel policy; release остаётся owner-only.

Subset KB не расширен: только уже разрешённые item kinds, explicit selection,
positive qty и exact pinned definition. Legacy preparations без owner binding
сохраняют прежний same-actor consume; cross-author consumption для них BLOCKED.
Generic prepared chains, другой item selection и foreign-owner issuance остаются
UNSUPPORTED. Все четыре фазы ACS-9.1.2A используют один и тот же narrow contract.

## ACS-9.2.1 — hidden prepared mode / independent action awareness

Optional prepared_action.hidden — pinned server permission, не client flag:

```json
{"schema":"ic-acs.hidden-prepared.v1","source_stealth":[],
 "perception":{"schema":"ic-acs.perception.v1","tags":["ambush"],
   "stealth":null,"passive":null,
   "disclosure":{"suspected":{"hint":"Есть признаки засады"},
                 "detected":{"hint":"Обнаружена подготовка"},
                 "identified":{"name":"Опознанная засада"}}},
 "on_detected":"retain",
 "reveal_on_trigger":{"relative_to":"source","audience":"encounter",
                      "level":"detected","reveal_source":false}}
```

source_stealth — явный список необходимых invisible/hidden/concealed состояний
на подготовке. Пустой список явно допускает скрыто подготовиться видимому
исполнителю. Проверяются retained base perception и active status stealth;
нет новой универсальной формулы/бесплатного броска. Неизвестные проверки,
random-on-prepare/формулы/автономные selectors и on_detected=cancel UNSUPPORTED.
В этом subset perception.stealth/passive должны быть null: состояние существа
не подменяется скрытым режимом действия. Условия перепроверяются до seal и
при confirmed prepared registration через прежний Builder/Resolver.

Логический subject имеет kind=prepared_action и собственный prepared ID;
entity/object knowledge не переносится на него и обратно. Сохраняются
существующие awareness levels, audience tuple и CAS. Для active self search/share
awareness_action.subject_kind может быть prepared_action; нужны прежние direct
KB grant, positive AP и pinned tag/chance. Проверка использует существующий
sealed hit sample для всего tag scope, без hidden IDs/counts в запросе;
causal attempt key включает prepared_action. Новые события получают отдельный
sealed cause; replay/GET не делают RNG. Terminal history не ищется как active
подготовка. on_detected=retain не меняет prepared version/status, costs или tape.

reveal_on_trigger=null не раскрывает действие. Иначе relative_to=source либо
trigger_actor выбирает **серверный** actor/group/side/encounter audience;
level=suspected/detected/identified. Успешно допущенное execution раскрывает
только данный prepared subject в той же combat transaction. source identity
не раскрывается: reveal_source=true пока UNSUPPORTED. Остальные скрытые actions
не раскрываются даже при общем tag. Trace сохраняет subject и actual audience.

AudienceService возвращает unknown subjects нулём entries без IDs/counts;
suspected/detected — только approved hint; identified — prepared ID/KB details,
без source entity/owner/ability/item references. Owner/creator management access
не является групповым awareness grant. Контролирующий делегат не получает
скрытую подготовку другого автора автоматически. Для share нужны фактические
actor/group knowledge rows; implicit management access их не создаёт.

GM с существующими session/native management rights может читать/cancel hidden
commitment с audit/CAS, но не получает source execution или owner item rights.
Unused item release без owner authority остаётся recovery obligation по 9.1.1B.
Обычные prepared contracts сохраняют прежние controller read/cancel gates.

UI использует существующие ability selector, prepared state и knowledge notices;
нового редактора, AmbushResolver, player raw event/export/notification consumer
нет. Prepared source/contract/rolls остаются в management-only journal; current
UID/native/role/awareness partitions существующих caches сохранены.
Литературный текст MyBB не редактируется. Pre-round ambush start — ACS-9.2.2.

## ACS-9.2.2A — pre-round preparation admission

Existing `prepared_action` may opt in through a pinned descriptor:

```json
"pre_round": {
  "schema": "ic-acs.pre-round-preparation.v1",
  "allowed": true
}
```

Absence denies pre-round admission. Unknown fields, false/null permissions and
unsupported variants are UNSUPPORTED. This authorizes the existing cost-only
prepared registration before the first round; it grants no ordinary turn, new
Inventory permission, start trigger or surprise modifier. Existing single fixed
target, trigger, concealment, duration and on_prepare/on_trigger contracts apply.
Only the existing default integer first budget of 3 and plain group/layer
contracts are supported; unimplemented AP overrides remain blocked.

Builder derives `mode=pre_round` from active session + encounter preparation,
engaged membership, current source control and the immutable ability opt-in.
There must be no first round or start intent. The existing non-null legacy
`drafts.turn_id`/`prepared_actions.source_entity_turn_id` columns use **0 as the
explicit absence sentinel** in this mode. There is no turn/EntityTurn row with
that identity, no start/end invocation, virtual clock, staging round or AP pool.
The immutable prepared payload carries `pre_round_scope` with its encounter;
ordinary turn paths continue to require a positive existing turn identity.
One source/ability/target is sealed per preparation. Deferred tape contains no
future hit/crit samples. Seal quota is scoped to encounter + source group and,
as before, cancelled sealed attempts do not restore seal quota.

Confirmed registration atomically pays allowed on_prepare resources/items,
retains on_trigger reservations/owner receipts, registers the prepared action
and creates one `pre_round_commitments` row. It binds source/group, prepared ID,
seal, paid AP, KB pin, publication operation and source event. UNIQUE identities
prevent repeated accounting; session lock serializes the group cap. Cancellation
and expiry do not refund confirmed AP commitments or paid preparation costs.

First-round projection verifies journal/seal provenance, freezes the actual sum
in ordinary roster + turns.pre_round_ap_commitment, and stamps applied_round_id
in the same ACS transaction. AP refresh sets the normal budget exactly once;
available AP is budget − commitment − spent. An exhausted group is closed as
passed by existing RoundManagement/Clock start/end processing, with durable
boundary receipts, not fabricated resolved state. Later rounds do not reapply
first-round commitments.

`ready` accepts correctly paid pre-round contracts. Until ACS-9.2.2B, every start
with active prepared actions remains BLOCKED, including the ordinary round_start
path; empty starts retain the existing behavior. Terminal/cancelled preparations
still carry their paid AP into the first round. No encounter-start execution,
rolls, item trigger consume or reveal policy is introduced by this extension.


## ACS-9.2.2B — explicit encounter-start prepared execution

Start admission is a separate pinned `prepared_action` contract. It requires the
existing `pre_round` opt-in and replaces the registration trigger with
`{"kind":"encounter_start","subject":"encounter"}`. It must not also contain
ordinary `execution`. Add the exact descriptor:

```json
"start_execution": {
  "schema": "ic-acs.prepared-start.v1",
  "event_kind": "encounter.start",
  "stage": "ambush_resolution",
  "priority": 100,
  "on_unavailable": "block",
  "emit_prepared": false,
  "emit_active_reactions": false,
  "limits": {"max_depth": 2, "per_cause": 1}
}
```

Priority is an explicit integer in [-1000000, 1000000]; max_depth is an explicit
integer >= 2. Unknown fields/variants are UNSUPPORTED. Absence does not upgrade
an existing combat.primary preparation to encounter.start. Start-only abilities
cannot register through an ordinary active-round turn. Existing single sealed
fixed target, pinned damage components, resources/items and until_next_turn
contracts apply. No direct prepared status/removal ability, retargeting, startup
active-reaction registry or recursive/derived prepared chain is admitted.

The server orders complete start actions by priority, registration event order,
then prepared ID (decimal BIGINT comparison without float conversion). Each runs
through the existing Resolver phases against the preceding action's virtual
state. This is not a new reaction phase or generic interleaving across actions.
Explicit emission flags deny child prepared/active reactions; CausalGraph checks
the root/sibling graph against the declared depth. Any unavailable mandatory
action or integrity error blocks the entire mechanical start. There is no silent
phase fallback, skip, universal surprise modifier or free reaction/AP budget.

The real start intent owns one management-only `encounter.start_sealed` event,
whose typed event_kind is encounter.start. It is a causal seal with
mechanics_confirmed=false, not confirmed damage. The manifest pins start ID,
prepared/version/contract/source seal/source event, originating principal, target,
ability definition, dependency hash, stable order and the existing server
hit/crit samples. Execution identity remains prepared_action_id + trigger_event_id.
Durable retries reuse the same manifest and rolls. Source seals/deferred tape are
never rewritten. Mechanical state, terminal executions, owner receipts, final
start event/outcome and first ordinary roster commit together after this seal.

For hidden start actions reveal_on_trigger may be null or explicitly relative_to
source with the existing approved audience/level and reveal_source=false.
trigger_actor is UNSUPPORTED at start: the GM issuer is not a creature. Reveal
changes only this prepared subject; creature identity and other preparations are
not implicitly disclosed. Existing audience filtering remains authoritative.

### Owner-authorized start consumption

On-trigger consumable/ammo costs retain the existing exact reservation and use a
separate internal owner binding schema `prepared_reserved_start_consume.v1`.
The ordinary publication capability `prepared_reserved_consume.v1` is unchanged.
Issuance requires the authenticated original owner, current spending permission,
confirmed authored pre-round source seal/draft, exact cost/item/qty/definition,
reserve receipt and typed start opt-in. The reservation stores the immutable
binding/hash and live grant generation in the existing owner ledger. It consents
only to the encounter's unique future start; the start ID does not yet exist.

Consumption additionally requires the exact durable start intent, its current
persisted GM issuer, real start-sealed event and manifest, matching armed prepared
execution, source provenance, start_operation_id, fixed cost index, payload and
operation key. Internal authorization_ref is
`acs-prepared-start:PREPARED:TRIGGER_EVENT:COST_INDEX`; operation key remains
`acs:prepared:trigger-consume:PREPARED:TRIGGER_EVENT:COST_INDEX`. Neither is a
client capability or bearer token. Owner-side policy checks these SQL proofs and
current original-owner grant generation/ownership/reservation/item versions.
Revocation blocks future consume; historical successful receipt lookup does not
restore spending rights. No GM/delegate/pet ownership grant is inferred.

OwnerProtocol::participate uses the same authoritative mysqli writer and outer
InnoDB transaction. No independent owner COMMIT, new reserve on trigger, native
UID substitution or direct quantity update from ACS is permitted. Multiple costs
of one preparation retain independent reservations/receipts; existing owner
version fencing applies. Orphan/unknown owner outcomes retain recovery_required;
lookup is required and no automatic consume retry/release/refund occurs. Legacy
or cross-owner contracts without this issuance proof remain BLOCKED.

## ACS-9.3.1 — temporary transform layer

The supported `transform` is typed `mechanical_parameters.transform` on a pinned
status definition, delivered through the existing ability status component.
It is not a new entity, an Appearance assignment or executable KB callback.
Example descriptor (all fields required; unknown fields are UNSUPPORTED):

```json
{
  "schema": "ic-acs.transform.v1",
  "key": "wolf",
  "slot": "primary_form",
  "mode": "hybrid",
  "compatible_with": ["aura", "fur"],
  "overrides": {"max_hp": 60, "accuracy": 30},
  "modifiers": {"accuracy": 2},
  "equipment": {"policy": "retain", "slots": []},
  "statuses": {"default": "persist", "rules": []},
  "abilities": {"policy": "retain", "keys": []}
}
```

Status scope is combat, repeat_rule=independent, source_scope=source, positive
duration in existing target_turn/own_turn/round units, no periodic/upkeep or other
mechanical parameters on the transform instance. The supported casting ability
has one on_cast status, self_only target policy, no damage/removal components.
Its existing KB AP cost and ordinary turn admission apply. Return uses a permitted
on_cast dispel ability with its own KB cost, or normal Clock expiry/reset. A new
primary does not automatically replace an old primary. Hit/damage-phase form
removal is blocked until its mechanical interleaving contract is supported.

Modes: modifier has only additive stat-point `modifiers`; override has only
`overrides`; hybrid sets the declared base values then adds modifiers. Supported
keys are max_hp, accuracy, speed, crit_rate, crit_dmg, def. Max HP overrides are
positive integers; max HP deltas are integers. Separate HP pools, resource maxima,
resistance templates and unknown modes/stat operations remain UNSUPPORTED.

Only one primary_form may be active. form_modifier allows additive modifiers
and cosmetic_form has no numerical changes; both retain equipment/status/ability
policies. Each coexisting pair must explicitly name the other's key in
compatible_with. No name-based priority or automatic replacement exists. Numeric
projection uses the existing Modifiers engine and stable status applied_order.
All ACS status writers use the existing session lock and effect CAS; projection
also rejects a conflicting stored primary set rather than repairing it on read.

The status instance retains immutable form_base_max_hp from the first active
form. Effective max is recalculated from this base and current compatible forms;
current HP is min(previous absolute HP, new max). No proportional heal, revival,
resource/AP/quota/reaction/cooldown reset or turn creation occurs. Conflicting
standalone set_max_hp while a form is active is blocked. Effect history and pins
remain in the existing effects table and combat/Clock journal; no CS/KB base write.

Equipment policy is a projection of the **current ACS loadout**, after existing
Stage-6 owner/provenance checks. For overridden stats the proven equipment
contribution is separated from the base and added once after the form layer.
retain leaves all permitted contributions; suppress uses slots such as
`[{"slot":"weapon_mainhand","factor":0}]`; adapt explicitly scales those current
slot contributions, e.g. factor=0.5. Unmentioned slots retain factor 1; an empty
slot contributes zero. Factors are finite [0,100]; suppress requires integer 0.
Only proven Stage-6 flat bonuses qualify. Borrowed custody kits or unprovable
non-flat provenance fail closed for affected policies. No physical equip/remove,
owner/grant change, reserve/release or quantity write is performed. Virtual
same-publication equip/swap under suppress/adapt is currently blocked; end-of-form
projection uses current rows, never an unconditional saved old kit.

Status rules name exact effect_key values, for example:
`{"effect_key":"poison","policy":"suppress","periodic_factor":1}`.
The default is persist. Suppress excludes supported action-blocking/periodic
mechanics while retaining instance identity, duration and processed boundaries.
Remove terminates the selected instance without reinstatement on return.
Recalculate requires periodic effects and an explicit finite [0,100]
periodic_factor; it scales future pinned ticks only (heal integer half_up, damage
through existing Damage rounding). It does not reapply the status or replay past
ticks. Other rules require periodic_factor=1. Non-persist rules for control,
behavior, stealth, upkeep, another form or untyped parameters are UNSUPPORTED.
Only the primary form may define non-default status/ability/equipment policies.

Abilities may use `form_requirement`:
`{"schema":"ic-acs.form-requirement.v1","primary_forms":["wolf"]}`.
Only existing server-pinned direct KB grants qualify; this requirement does not
mint a new grant. A primary may further restrict keys using abilities.policy=
restrict and an explicit keys list. Query/Resolver and prepared trigger admission
check the current form. Losing the required form does not select another ability
or reroll a saved tape; existing prepared retain/cancel policy applies. Unknown
form integrity/projection errors abort the parent rather than masquerading as a
normal skipped trigger. General granted-ability transfer is outside this subset.

### ACS-9.3.2: typed copy / transfer / dispel subset (A1.86)

An active, single_enemy KB ability may specify `effect_operation` instead of
ordinary effects. Its effects/resources/cooldown and other unsupported mechanics
must be empty; action_cost is a positive integer. Existing target_policy,
spatial_range/range and environment_policy still apply. Descriptors are server
pins, never client parameters. Unknown fields/kinds fail UNSUPPORTED.

```json
{
  "schema": "ic-acs.effect-operation.v1",
  "kind": "copy_ability",
  "ability_key": "exported-strike",
  "duration": {"value": 3, "unit": "target_turn"},
  "uses": 2,
  "stat_policy": {"mode": "source_snapshot", "values": []},
  "use_costs": [
    {"kind": "ap", "amount": 1},
    {"kind": "resource", "resource": "ep", "amount": 1}
  ]
}
```

The source must currently have that exact direct, available, pinned ability and
be identified. The source ability explicitly opts in with
`copy_policy={"schema":"ic-acs.copy-policy.v1","visibility":"identified_entity","stat_policies":["caster_stats","source_snapshot","custom"]}`.
Entity awareness alone does not export every ability. The copied subset is a
single-target ordinary damage ability, including existing supported formula/hit
policies and optional form_requirement, without status/removal/prepared/spawn/
other special operations or a grant-of-a-grant. No key-only KB lookup qualifies.
Copy preserves the original DTO/pin and captures its current resolved source stats.
If a preceding same-publication change invalidates that captured projection,
resolution fails closed; it does not silently capture different parameters.

Duration is positive target_turn or round; uses is integer 1..100. caster_stats
uses current recipient parameters, source_snapshot uses retained source parameters.
Custom supports only explicit finite nonnegative literal accuracy, speed,
crit_rate, crit_dmg and def values, with all five keys present. No expression or
callback binding is supported. Non-custom values must be an empty array.
Use costs contain exactly one positive AP entry first, plus distinct positive
integer existing resources; item/HP costs, free uses and automatic discounts are
UNSUPPORTED. Costs are KB policies of the copy, not supplied by the client.

The grant is an existing combat-scoped effect instance, with retained binding,
remaining_uses, append-only sealed-action use identities, granted_version and
origin combat event. It appears only as an authorized temporary `granted:<id>`
option. Clock expiry/combat reset removes availability while retaining history.
Use rechecks current control, form, behavior, range, target, resources and version;
form/behavior checks use the original ability key rather than its temporary alias.
There is no permanent CharacterSheets grant or extra turn/AP refresh.

```json
{
  "schema": "ic-acs.effect-operation.v1",
  "kind": "steal_effect",
  "effect_keys": ["transferable-buff"],
  "removal": {
    "kind": "dispel", "categories": ["buff"],
    "limit": 1, "remove_stacks": null, "chance": 100
  }
}
```

`dispel_effect` uses the same descriptor with a different kind. Selection reuses
Effects::removalCandidates (current scope/polarity/removability/category, FIFO
applied order, stable identity), further restricted to exact KB effect_keys.
No client instance ID, arbitrary selection order or probability formula is allowed.
The eligible status explicitly opts in through
`mechanical_parameters.transferable={"schema":"ic-acs.effect-transfer.v1","visibility":"identified_entity","sustained":"deny","max_transfers":1}`.
This v1 subset supports independent combat round effects, including existing
pinned periodic damage/healing, with no other mechanical parameters or upkeep.
Unidentified targets and unexported/hidden effects fail closed. Missing eligible
instances use the existing empty-selection outcome; an ineligible selected
instance is an integrity/unsupported failure, not a fake successful removal.

Steal closes the old row and inserts a linked child using parent_effect_id in the
same combat transaction. It retains the original definition_snapshot_id, caster,
stacks, literal remaining duration, duration unit, periodic pins and processed
boundaries, and separately pins the steal producer/cause/event. It never runs
on_apply or old ticks. Subsequent Clock boundaries use the unchanged tick engine.
Only one transfer is supported; a transferred instance may still be explicitly
dispelled. Sustained transfer/reassignment, target_turn/own_turn transfer,
control/behavior/form/granted layers, barrier transfer, recursive copying,
probabilistic/mass selection and reflect/absorb operations are UNSUPPORTED here.
Legacy cleanse/dispel behavior is unchanged.

### ACS-9.3.3: typed passive reflect_effect / absorb_effect (A1.86)

These descriptors are mechanical parameters of an ordinary pinned combat status,
not arbitrary callbacks or a second `effect_operation` dispatcher. A supported
ability applies one on_cast self_only status, without mixed damage/removal.
The status is independent/source scoped, with a positive existing Clock duration,
no periodic/upkeep or other mechanical parameters. Source and recipient must be
the same entity. Creation uses ordinary control, AP, seal and status persistence.
Ongoing responses do not grant Inventory access or another action/reaction slot.

A reflect status contains `mechanical_parameters.reflect_effect`:

```json
{
  "schema": "ic-acs.reflect-effect.v1",
  "event_kind": "combat.primary",
  "phase": "after_damage",
  "selection": "first",
  "priority": 0,
  "basis": "reflect_hp_loss",
  "factor": 0.5,
  "damage_type": "physical",
  "damage_element": null,
  "requires_active": true,
  "chance": 50,
  "target_policy": {"kind": "any_entity"},
  "range": null,
  "environment_policy": {
    "schema": "ic-acs.environment-target.v1",
    "ignores_cover": false,
    "requires_line_of_effect": false,
    "affects_zone": null,
    "penetrates_obstacles": false
  },
  "chain": null
}
```

The root event is an ordinary primary strike, including its actual resolved
intercept recipient. After the existing after_damage active/prepared queue,
reflection runs before legacy lifesteal (A1.25–A1.26). The first matching active
status is selected by explicit priority, application order and decimal ID.
Availability/target/awareness/form/control/behavior/geometry are rechecked; an
unavailable selected response stops that branch, without consuming reaction_used.
The descriptor does not turn Clock ticks, environment damage, prepared execution
or encounter-start attacks into ordinary primary events. Other issuers require
an explicit additional contract and are outside v1.

Supported bases are reflect_absorbed (actual pool + authorized resource absorption),
reflect_hp_loss and reflect_incoming (the original post-defense integer budget).
A nonnegative finite literal factor feeds the existing Damage calculation, with
ordinary DEF/RES, immunities, rounding and recipient absorption. The original ability's optional form_requirement is retained on the status,
verified against its immutable definition and rechecked with current form/control
restrictions for either response kind. The child's
physical/elemental/true type is explicit; elemental requires a canonical key.
There is no child hit/crit, original reroll, on_hit, ordinary lifesteal, AP or
attacker resource payment. Chance is an optional independent integer-percent
check, not a second hit. Zero and 100 need no sample.

Unmapped encounters require range=null and requires_line_of_effect=false; they
have no declared map geometry to bypass. In a mapped encounter the response must
have an existing typed range and requires_line_of_effect=true. Obstacle penetration
and affects_zone are UNSUPPORTED. Existing cover/LoE checks apply from reflector
to recipient; ignoring cover bonuses does not bypass complete cover or a wall.
No awareness disclosure is implicit. Unidentified/hidden recipients do not become
selectable through the incoming attacker's knowledge or GM HTTP identity.

Default chain=null neither emits another reflection nor receives reflected damage.
An explicit chain may use
`{"max_depth":3,"per_cause":1,"receive":false,"emit":true}` on its root,
and receive=true/emit=false on a leaf. max_depth includes the primary root and
is a positive typed integer >=2, not a new global game limit. Each selected
instance has one identity within that primary cause; cycles/revisits and exceeded
explicit limits fail closed through CausalGraph. A finite root→response→leaf
chain is supported; arbitrary recursive callback graphs are not.

Causal identity binds sealed action + original target + resolved target + status
instance. The explicit seal/prepare_reactions command conservatively reserves
potential chain checks with the existing RandomSource and unique rolls ledger
(check_kind=reaction). Original hit/crit are unchanged. Preview, confirmation,
commit and recovery never generate samples. Missing checks block execution;
explicit preparation may add only missing identities. New virtual reflect statuses
created earlier in the same publication have no durable instance identity and
are UNSUPPORTED until a later publication. The journal stores causal parent,
source/targets, pinned definition, policy, roll receipt, allocation and effects,
plus the actual parent combat event ID at commit. Public summaries expose hashes,
not hidden response contracts or source identities.

An absorb status contains `mechanical_parameters.absorb_effect`:

```json
{
  "schema": "ic-acs.absorb-effect.v1",
  "mode": "resource",
  "stage": "after_barriers_before_hp",
  "priority": 0,
  "absorbs": ["physical", "elemental"],
  "resource": "ep",
  "definition_hash": "sha256:<hash of the retained resource definition_json>",
  "conversion": {"resource_per_damage": 1, "rounding": "half_up"},
  "limit": 7,
  "requires_active": true
}
```

Resource mode consumes one existing integer combat resource per absorbed damage
point, capped by explicit limit, available resource and the remaining component.
It runs strictly after the existing unified BarrierPools queue and before HP.
Multiple resource policies use priority/application/ID and the same decreasing
remaining budget; already absorbed damage is never presented again. True damage
is not eligible. Payment reuses Effects::payCosts/Numeric, existing entity/resource
versions and combat CAS; no resource row or external owner grant is created.
The named row must belong to that entity, be integer, and have a retained
schema_version=1/source definition with integer current/maximum/is_integer=true,
matching the current maximum and exact KB definition_hash. Existing untyped rows
such as {schema_version:1} fail RESOURCE_UNPROVEN. This does not enable general
extra-resource registration, which retains its existing owner-contract gate.

Barrier mode uses mode=barrier, stage=existing_barrier_queue and null resource,
definition_hash, conversion and limit. It references the real existing queue and
audits its actual absorption once per component (additional_absorption=0); it
does not create a phantom pool, reorder pools or absorb the same amount again.
Pool creation/restoration still uses its approved existing protocol.
Resource creation/gain, fractional/custom conversions, HP/AP/Inventory conversion,
remote-owner spending and new barrier kinds are UNSUPPORTED. Active/passive
reactions, Clock and ordinary prepared/item pipelines otherwise retain their
existing contracts. Mixing legacy reflection rules with a typed response for the
same incoming event is unsupported rather than assigned an invented priority.

## ACS-10.1.1: typed encounter end conditions

A1.27 consumer поддерживает настройки столкновения `end_conditions` со схемой
`ic-acs.end-conditions.v1`. Это отдельный узкий encounter contract, не исполнение
произвольного KB condition_template/predicate, текста или списка combat phases.
Существующие KB записи автоматически такими правилами не становятся.

```json
{
  "schema": "ic-acs.end-conditions.v1",
  "conditions": ["last_active_side", "no_active_sides"],
  "allow_continuation": true,
  "mutual_outcomes": ["draw", "inconclusive"]
}
```

Все четыре поля обязательны; неизвестные поля/токены, дубликаты и пустые списки
отклоняются. Conditions — непустое подмножество двух указанных условий;
mutual_outcomes — непустое подмножество `draw/inconclusive`. Списки не означают
приоритет выбора победителя. Policy задаётся session owner/GM до первого старта
через `end_conditions_set`, сохраняется в полном immutable encounter-config
snapshot и не меняется во время боя. Отсутствие policy сохраняет прежнее поведение
без придуманного default end condition. Live KB при завершении не перечитывается.

Subset v1 рассматривает текущих `engaged` участников с отдельным life state.
Для обоих условий нужны хотя бы две представленные стороны и явная `hostile`
связь каждой пары. Allied/neutral/missing relationship не даёт выдуманного
alliance winner. `last_active_side` выполняется, когда ровно одна сторона имеет
хотя бы одного `active` участника. Сервер предлагает только `victory` этой
стороны. `no_active_sides` выполняется, когда active нет ни у одной стороны;
победитель всегда null, GM выбирает только один из закреплённых mutual_outcomes.
`incapacitated` не превращается в `dead`; HP totals не сравниваются.
Сдача/побег/захват и произвольные objective/round-limit правила не реализуются
этим subset и не выводятся из текстового описания.

Проверка выполняется внутри прежней механической транзакции после основного
Resolver, реакций, prepared executions, reflect/absorb/lifesteal, связанных
эффектов, boundaries и spawn projection. Preview/seal и GM GET не завершают бой.
Выполнение условия создаёт отдельное immutable `encounter.pending_resolution`
событие и versioned переход `active → pending_resolution`. Автоматического
`completed` нет. Pending блокирует ordinary action/clock/round admission.

Backend transport: `xmlhttp.php?action=af_addon_api&addon=advancedcombatsystem`.
`outcome_status` — GM-only GET с session_id/encounter_id. POST-команды:

- `end_conditions_set`: session_id, encounter_id, expected_version,
  encounter_version, reason, operation_key, end_conditions (JSON строка policy);
- `outcome_confirm`: те же базовые поля, resolution_id и outcome;
- `outcome_continue`: базовые поля и resolution_id; только при
  `allow_continuation=true`, без refill, открытия закрытого хода или повторения
  предыдущей механики.

POST требует `my_post_key`, актуальные native/session GM права, непустую reason,
обе expected версии и operation_key. Даже native admin без session owner/GM
не получает полномочия решения. Client winner/roll/HP/cost поля не принимаются.
GM не может выбрать другой winner: исход проверяется по retained candidate и
текущему авторитетному состоянию. Неподдержанный исход отклоняется.

Confirmation/continuation — отдельное immutable событие и terminal operation
receipt, связанное с resolution/pending/trigger/config snapshot. Unique completed
encounter identity предотвращает второе завершение; replay прежнего запроса
возвращает прежний receipt, изменённый payload под той же key отклоняется.
Потеря ответа требует lookup/replay исходной key. Inventory reservations,
custody и recovery obligations не освобождаются автоматически.

Будущий downstream читает только `EncounterRepository::confirmedOutcome(sid,eid)`:
null до confirmation, затем проверенные receipt/event и стабильный
`outcome_id=acs-outcome:<encounter_id>:<confirmation_event_id>`. Этот контракт
не генерирует loot, EXP, валюту, постоянный sync или outbox consumer.

## ACS-10.1.2: participation actions и возвращение

A1.28–A1.33 расширяют исполнение явной policy **настроек столкновения**.
Новый encounter contract задаётся session owner/GM через POST `participation_set`
до старта и закрепляется полным immutable config snapshot. Live KB, текстовое
описание, client costs/rolls и неподдержанные predicates не становятся правилами.
Отсутствие policy не добавляет synthetic actions в старое столкновение.

```json
{
  "schema": "ic-acs.participation.v1",
  "spatial": "unmapped",
  "obstacles": "none",
  "pursuit": "capable_hostile",
  "release_to": "surrendered",
  "rejoin_from": ["surrendered", "escaped", "withdrawn"]
}
```

Все шесть полей обязательны, unknown fields/tokens и повторные/пустые
rejoin_from отклоняются. Spatial: `unmapped` — только encounter без spatial pin,
явная абстрактная доступность внутри encounter; `same_zone` — только mapped
encounter, существующие positions, same-zone capture и прежний Spatial/LoE
contract. Ни один вариант не записывает новые coordinates/zone и не переносит
существ. Escape в mapped subset рассматривает capable pursuers в той же зоне.
Любые active environment objects блокируют escape/capture/rejoin как неподдержанную
ветку препятствий. Геометрия, эвакуация incapacitated, перенос пленника, выход
через заданное ребро карты, teleport и resisting capture не эмулируются.

Existing Builder/Draft/Seal/Publish/Resolver/Effects принимают synthetic keys:

| ability_key | Выбранные targets | AP / результат |
|---|---|---|
| participation:surrender | сам actor | 0, без RNG, engaged → surrendered |
| participation:escape | сам actor | 1, success → escaped; failure остаётся engaged |
| participation:group_withdrawal | explicit controlled members того же текущего group roster, включая actor | 1 общий AP, индивидуальные checks; successes → withdrawn |
| participation:capture | одна видимая доступная цель, кроме actor | 1, surrendered либо incapacitated/engaged → captured |

Source — active engaged actor с текущими native/session/controller grants,
обычным доступом к действию, start boundary и pending group turn. Для каждого
выбранного group member проверяются собственные control/delegation/action grants,
их версии и expiry, в том числе под writer locks перед commit. Incapacitated,
dead или заблокированный member остаётся на месте; его выбор не даёт эвакуацию.
Не выбранные питомцы/призывы сохраняют participation, identity, group и общий
остаток AP. Смешанный post может после выхода персонажа выполнить действие
оставшегося питомца; ушедший actor больше не выполняет ordinary actions.
Один post закрывает прежний group turn по существующему контракту.

Escape: самый быстрый из текущих active engaged hostile, способных выполнять
ordinary action и удовлетворяющих существующим Behavior constraints. Closed
ordinary turn сам по себе не является incapacitation преследователя. Speed —
effective stat прежнего Resolver/Form/Equipment path. Для скрытого подходящего
преследователя, которого caller не вправе видеть, ветка блокируется без выдачи
его ID/скорости. Неизвестный capability не трактуется как отсутствие преследования.

```text
P_escape = clamp(60 + 30*(Speed_runner-Speed_pursuer)/(Speed_runner+Speed_pursuer),10,90)%
Speed_runner=Speed_pursuer=0 → 60%
нет способных преследователей и препятствий → automatic
```

Используется retained uniform53 hit check как **escape check**, без hit/crit
механики удара. Для группы — отдельный tape каждого явно выбранного участника;
неиспользованный crit/sample не исполняется как дополнительный бросок.
Preview не делает RNG. Seal хранит результат и quota; failure тоже платит 1 AP.
Surrender/capture/полностью automatic escape получают `no_random` seal без rolls;
исторический prepared `deferred` marker не переопределяется. Surrender имеет
одну zero-AP seal attempt на actor/group turn, включая cancelled history;
отмена её не восстанавливает. Exact replay возвращает прежний результат.
Изменение dependencies требует проверки исходного tape, без blind reroll.

Capture не меняет HP/life state, restrained/status definitions, controller,
Inventory, equipment, custody или целевой Clock. Сопротивляющаяся engaged active
цель отклоняется: нужен отдельный ещё неподдержанный KB contract. Participation
операции не являются `combat.primary` атакой: attack-only prepared/reaction/reflect
checks не создаются для surrender/escape/capture. Обязательные group end boundaries
и связанные эффекты выполняет прежний Resolver/Clock; end conditions проверяются
после всего механического commit.

GM release/rejoin используют прежний AF transport и EncounterService:
POST `release` или `rejoin_encounter`, session_id/encounter_id, expected_version,
encounter_version, entity_id, participant_version, reason, operation_key,
my_post_key. Требуются native/session owner/GM; active/paused encounter.
Release: captured → surrendered, без автоматического rejoin. Rejoin: active life,
разрешённый rejoin_from, существующий summon lifecycle, pinned spatial policy и
obligation gates. Нет refill HP/resources/AP/seal quota/reaction_used/cooldowns,
нового turn/EntityTurn/round или автоматического admission в отсутствующий roster.
До следующего штатного roster существо без своего EntityTurn действовать не может.

Stage-7 presence.v1 snapshots не переписываются: прежние узкие GM команды
применяются по старому pin при отсутствии новой policy. При включённой новой
policy legacy partial_withdraw блокируется, чтобы не обходить paid withdrawal;
rejoin использует новый contract. Новых default правил старым encounters нет.

При наличии новой participation policy A1.27 учитывает стороны departed
(surrendered/escaped/withdrawn/captured) участников, но continuing side требует
**engaged + active**. Despawned не создаёт сторону. Это предотвращает потерю
проигравшей стороны при выходе её последнего участника. Старый end-condition
subset без participation policy сохраняет прежнюю интерпретацию pinned v1.
Pending не становится completed автоматически; GM receipt/confirmed identity
ACS-10.1.1 остаются прежними. Custody/Inventory recovery obligations сохраняются;
конфискация/возврат — только отдельный Stage 6 CustodyService.

## ACS-10.2.1 — Opt-in immutable loot source, v1

Consumer — отдельный LootService после подтверждённого outcome, не Resolver
и не AdvancedInventory. Legacy bestiary `loot[]` не определяет weighted pool,
eligibility или разрешение источника и автоматически не исполняется.

Таблица хранится в существующем `arpg_mechanics` / `combat_template`:

```json
{
  "schema": "af_kb.arpg.rules.v1",
  "type_profile": "service_mechanics",
  "version": "1",
  "service_kind": "combat_template",
  "entries": [{
    "schema": "af_kb.arpg.mechanic.v1",
    "key": "example-loot",
    "version": "1",
    "phases": [], "limits": [], "formula_refs": [],
    "loot_source": {
      "schema": "ic-acs.loot-source.v1",
      "source_kind": "encounter",
      "mode": "independent_roll",
      "draws": 0,
      "replacement": false,
      "luck_modifier": null,
      "conditions": {
        "outcomes": ["victory"],
        "source_life_states": [],
        "source_participation": [],
        "source_side": "any"
      },
      "eligibility": {
        "side": "winner",
        "life_states": ["active", "incapacitated", "dead"],
        "participation": ["engaged", "surrendered", "escaped", "withdrawn", "captured"]
      },
      "entries": [{
        "key": "example-drop",
        "item": {
          "type": "arpg_item", "key": "example-item", "version": "1",
          "fingerprint": "sha256:0000000000000000000000000000000000000000000000000000000000000000"
        },
        "qty": 1, "chance": 25, "weight": 0
      }]
    }
  }]
}
```

Fingerprint в примере — placeholder: требуется фактический fingerprint
owner-authorized IC-KB.read.v1 definition. Все поля показанной формы обязательны,
неизвестные поля запрещены. Wrapper содержит ровно одну marked entry; её key
совпадает с KB key. Непустые phases/limits/formula_refs не исполняются.

`source_kind` — monster, encounter или kb. GM связывает разрешённую таблицу
с источником в preparation, round_number=0, до sealed start intent. Для monster
требуется конкретный зарегистрированный monster entity той же сессии/encounter;
одна идентичность источника на этого monster, независимо от версии таблицы.
Encounter имеет одну идентичность `encounter`; самостоятельный разрешённый KB
source — `kb:<table-key>`. До 16 закреплённых источников на encounter. Повторное
назначение источника не заменяет прежнюю таблицу молча.

Table graph и exact arpg_item refs закрепляются существующим snapshot contract.
Item version непустая строка, fingerprint — sha256; обе величины должны совпасть
с owner-authorized definition при закреплении. Генерация и replay не читают
latest KB. Loot entry — новая добыча с pinned item definition и qty, не existing
Inventory instance, custody, сессионный трофей или сюжетная награда.

Режимы:

- guaranteed: все entries, chance=100, weight=0, draws=0, replacement=false;
  случайных проверок нет.
- independent_roll: одна отдельная uniform53-v1 проверка на entry,
  `100*u < chance`, chance=0..100, weight=0, draws=0, replacement=false.
  P=0 не проходит, P=100 проходит. Проверки сохраняются также на границах.
- weighted_pool: draws=1..128, chance=100, weight=1..1000000 на entry.
  Cumulative weighted selection в порядке KB entries, интервалы полуоткрытые.
  replacement явно задаёт возвращение выбранной строки в набор. Без возвращения
  draws не превышает число entries; после выбора веса пересчитываются по остатку.

Entries — 1..128, уникальные key, фиксированный integer qty=1..1000000.
Пустая генерация вследствие условий/неудачных independent checks также сохраняет
terminal generation identity и не перебрасывается. Случайные диапазоны qty,
вложенные таблицы, формулы, contribution rewards и custom modifiers этим consumer
не поддержаны и не угадываются. `luck_modifier` в v1 только null; ненулевой
явный Luck contract требует отдельной поддержанной версии. Глобального Luck нет.

`conditions.outcomes` — непустой уникальный список victory/draw/inconclusive.
Для monster дополнительно обязательны явные непустые source_life_states из
active/incapacitated/dead и source_participation из пяти participation states;
source_side=loser требует подтверждённого winner и hostile relationship с ним.
Incapacitated не становится dead. Для encounter/kb три source-specific поля
строго []/[]/any: они не имеют неявной интерпретации.

Eligibility side — winner либо all; life_states и participation — явные непустые
списки. Группа получает одну базовую eligibility identity при наличии хотя бы
одного подходящего зарегистрированного базового участника. Pet/summon и spawned
source-derived entities не создают дополнительную базовую долю; дополнительных
rolls по числу существ/групп нет. Действие/нанесение урона не является условием.

Факты participant registration, control_group/owner/version, side, participation,
life state и source identity сохраняются в pending-resolution candidate до GM
confirmation; поздние текущие roster/control/HP не заменяют эти факты. Для старого
outcome без такого snapshot generation блокируется, не backfill по текущему миру.
Ограничение — 1000 frozen participant facts и существующие 256 KiB/depth limits
сериализации; превышение блокирует commit целиком.

Генерация — отдельная POST/CSRF/GM/native команда `loot_generate` с CAS и
operation_key. Она требует active session и completed encounter с проверенным
confirmed outcome. Источники/таблицы после завершения не добавляются. Rolls имеют
собственные causal keys в существующем ledger, не заменяют combat tape. Один
pool на outcome/source; duplicate source/key, повтор outcome и session reopen
не создают новых rolls. Неизвестный ACK восстанавливается lookup прежнего receipt.

Pool generation хранит outcome/source/pins, eligibility, rolls, generated entries,
event refs и result hash. `loot_status` — разрешённое GM чтение также после
close/archive. Unallocated pool остаётся pending obligation; allocation/claims,
победитель, Inventory grant, валюты и EXP не входят в ACS-10.2.1.

## ACS-10.2.2 — Loot allocation policy, v1

ACS-10.2.1 source contract допускает одно новое **необязательное** поле
`loot_source.allocation`. Оно закрепляется вместе с table graph до боя; generation
result, entries.result_json и прежние item snapshots после генерации не меняются.
Отсутствие поля сохраняет default `gm_assign`, `allow_pass=false`,
`visibility=gm_only`, `winner_visibility=gm_only`. Старые pools не получают
самостоятельное распределение автоматически.

```json
{
  "schema": "ic-acs.loot-allocation.v1",
  "mode": "need_greed",
  "allow_pass": true,
  "visibility": "eligible",
  "winner_visibility": "eligible"
}
```

Все пять полей policy обязательны, неизвестные запрещены. `mode` — gm_assign,
free_claim либо need_greed. Self-service modes требуют visibility=eligible.
`allow_pass` допускается true только в need_greed. `visibility` — gm_only/eligible;
`winner_visibility` — gm_only/eligible/recipient. Recipient означает текущего
читателя с UID зарезервированного получателя. GM с native/session правами читает
полную запись. Quest использует явно закреплённую KB policy своего encounter
source; runtime client mode/visibility overrides не принимаются.

Распределяется целый generated entry с его qty, без разделения stack. Eligibility
берётся из generation snapshot, а не текущего списка участников. Получатель —
eligible control_group с известным frozen owner UID, совпадающим с текущим owner
этой же группы сессии. Неопределённый/сменившийся owner требует отдельного
урегулирования, не назначения нового человека по transient controller. Pet,
summon, delegate, overlay и новый участник не создают дополнительного claim.

Self-service claim делает только сам frozen/current owner eligible group,
имеющий актуальную session role owner/gm/assistant_gm/player и native thread
access. Наличие боевого управления группой не заменяет это право. GM assign
выбирает eligible group, а recipient_uid всегда определяет сервер.

- gm_assign: GM закрывает entry с выбранным допустимым получателем.
- free_claim: первый подтверждённый group claim атомарно закрывает entry;
  конкурирующий запрос не создаёт второго победителя.
- need_greed: пока entry generated, одна изменяемая row на entry/group; need
  выше greed, pass не участвует. GM закрывает текущий набор заявок. Если top
  claimant один, RNG нет. При нескольких — одна uniform53-v1 жеребьёвка по
  отсортированным числовым control_group IDs, `index=floor(u*count)`.

Claims требуют expected_claim_version (0 при создании), закрытие —
expected_allocation_version; команды также используют session CAS. При закрытии
allocation_version увеличивается, claims.closed_at фиксируется. Causal key roll:
`loot-allocation:<loot_entry_id>:<closed_allocation_version>`, check_kind
`loot.need_greed.tie`. Claim edits после закрытия запрещены; replay старой команды
не является новым edit. Нет Luck, нового броска после ACK loss или выдачи.

Winner, recipient UID, закрытая версия, priority contenders, roll ref/sample,
claims snapshot и event ref сохраняются в immutable command/event receipt.
Entry переходит в awaiting_issue, не issued. Пустой/all-pass набор закрывается
как allocation_closed с null recipient и остаётся outstanding obligation.
Обычный повтор close/assign не переоткрывает заявки и не меняет победителя.
Переназначение/reallocation требует отдельного разрешённого correction action;
такого действия ACS-10.2.2 не добавляет.

Close/archive не удаляют claims/reservations. Allocation остаётся отдельным
разрешённым recovery scope после закрытия/архива; completed encounter при этом
не запускается. Future issuer error не является разрешением reset winner/version.
Выдача в AdvancedInventory, claims UI этапа 11 и issue recovery executor сюда
не входят.

## ACS-10.3.2 — Opt-in non-item reward source v1

Consumer schema `ic-acs.reward-source.v1` is carried in a single
`arpg_mechanics/combat_template` entry as `reward_source` (same envelope as the
opt-in loot source, but not combined with `loot_source`). Configure it before
encounter start; the complete authorized definition/version is snapshotted.
There is no implicit monster EXP table or reward amount derived from HP/Luck.

Required fields:

- `schema`, `reward_type`: `experience`, `currency`, or blocked `permanent_sync`;
- `mode`: `each`, `split_equal`, `manual`; `amount_minor`: positive JSON integer,
  maximum 9007199254740991. EXP and credits use owner scale 100, with no second
  conversion. `each` is per recipient; the other two modes specify the total;
- `remainder_policy`: `recipient_key_order` for split_equal, otherwise null.
  Eligible keys sort lexicographically; quotient/remainder use integer arithmetic.
  The first remainder keys get one extra minor unit. Zero shares create no credit;
- `outcomes`: explicit nonempty selection of victory/draw/inconclusive;
- `eligibility`: side=`winner`/`all`, nonempty `life_states` and `participation`
  selections using the existing distinct life/participation enums;
- `subject`: `control_group` with `entity_kinds=[]` is the base participation mode.
  An explicit `subject=entity` with a nonempty `entity_kinds` selection of
  character/npc/monster/pet/summon authorizes individual entity awards;
- `permanent_sync`: null for Balance rewards. The blocked CS profile carries
  `{owner:"charactersheets", kb_definition:<key>, change:<object>}`, mode each,
  amount_minor=1 as an obligation marker, never money or an applied change.
  No target owner version or successful sync receipt is fabricated.

Eligibility uses the confirmed resolution's frozen pre-completion facts, including
control-group owner UID, group membership, side, life state and participation.
Base groups exclude pets/summons/derived entities; explicit entity awards use that
entity's frozen group owner as payout UID. Unowned groups/entities have no Balance
recipient. Neither current controllers nor a later owner/group change can redirect
an existing reward. Contribution formulas, new currencies, arbitrary event grants,
permanent effects and unsupported owner adapters are not inferred.

`reward_distribute` takes an empty `allocations` list for each/split_equal, or a
list of `{recipient_key,amount_minor}` for manual. Manual recipients must belong
to the frozen eligible set; keys are unique and positive allocations sum exactly
to the pinned total. A subset of eligible recipients may be selected manually.
An unmet outcome condition/empty eligible set can produce a durable empty plan;
it does not create a fictitious issued reward.

Source identity is encounter + confirmed outcome + pinned KB source key;
reward/recipient/type and owner operation identities are permanent. Distribution
is a separate audited GM command; repeated outcome confirmation cannot create a
second plan or change an allocation. Issuance and recovery use exact IC-BALANCE
owner credit/lookup, not message reward hooks. No CharacterSheets permanent write
is supported without a durable authorized owner API.

## ACS-10.3.3 — Confirmed-count achievements and derived correction review v1

An opt-in `achievement` object is carried by one authorized
`arpg_mechanics/combat_template` entry (empty phases/limits/formula_refs).
The whole graph and declared version are pinned before encounter start.
`ic-acs.achievement.v1` supports these exact fields:

- `achievement_key`: stable lowercase identity, independent of KB entry/version;
- `name`, `mode`: one_time/progressive/repeatable; positive integer `threshold`
  <=1000000 (one_time requires 1);
- `timing`: on_confirmed_event or on_encounter_completed;
- `subject`: actor/owner/control_group, omitted defaults to control_group;
- `visibility`: visible/hidden_until_unlocked/gm_only;
- `identity_policy`: pinned or compatible_carry;
- `condition`: `{kind:"confirmed_count", selection, entity_kinds, outcomes}`.
  Combat timing requires selection=primary_actors, outcomes=[], and counts one
  confirmed combat.resolved event per subject. Completion timing requires
  selection=registered_participants and explicit victory/draw/inconclusive outcomes;
  it accepts only the verified terminal encounter.outcome_confirm event.
  entity_kinds explicitly selects character/npc/monster/pet/summon;
- `reward`: null or `{reward_type:"experience"|"currency",amount_minor:<positive int>}`.
  Balance scale is 100, with the ACS-10.3.2 exact minor-unit owner contract.

Other predicates, formulas, secondary-child triggers, property/Inventory awards
and permanent writes have no inferred implementation. Evaluation is an explicit
idempotent server command over retained confirmed facts; no preview/seal hook
awards progress, and no outbox consumer is added here.

Frozen actor/group-owner facts come from the same combat commit. Completed-source
facts use the existing pending-resolution freeze. Actor means ACS entity identity;
owner means frozen account UID; group means existing control_group identity.
Owners/groups dedupe all qualifying actors, including several pets, within a source.
Unowned/invalid account recipients are not converted to arbitrary accounts.
A changed subject owner cannot silently redirect existing progress/rewards.

Each subject/source contributes at most once across all versions. Progressive
awards once at threshold; repeatable awards each newly reached threshold ordinal.
Historical earned ordinals never decrease, including after correction review.
Rewards use achievement+subject+ordinal+type identities, not definition version.
A different pin requires explicit `achievement_migrate`: compatible_carry,
identical normalized semantics (including threshold, visibility, subject and reward),
CAS, reason, native moderation + session GM and an audit event. Old pins/contributions
remain valid. Incompatible definitions or recipient changes require a separate
identity policy; they are blocked, never reset implicitly.

Correction profile `ic-acs.correction-review.v1` requires exactly:
`disposition=exclude|include`, `recipient_contract=acs.derived-review.v1`, and
`compensation=none|balance|advancedinventory|charactersheets`.
It appends a per-source aggregate/outcome review revision; it does not rewrite
physical combat state or the confirmed winner receipt. The review aggregate is
included_event_count plus the source plan's primary_allocated_damage (not HP loss
or reflected/absorbed damage), with the original outcome retained and an explicit
inclusion flag. Subsequent statistics consumers must apply this review explicitly.

The original event/rolls and achievement contribution rows stay immutable.
Derived review_count is recomputed; historical earned identities and issued/pending
reward obligations survive. A separate `achievement_review` acknowledges the
review without an award, deletion or owner mutation. External compensation has no
approved clawback API in the installed contracts and remains BLOCKED with a reason;
requesting it never calls debit/transfer/delete or generates a replacement loot roll.

Тип `action_def` в `arpg_mechanics` описан в [контракте ACS](ACS_CHECK_POLICY_CONTRACT.md#определения-действий). Запись обрабатывается существующим ACP KnowledgeBase.

## ACS-R3-COMBAT-01

Общий R3-статус с `source_scope=shared` и совместимым repeat policy может хранить в `mechanical_parameters.competition` строковый ключ метрики и конечную числовую силу. Метрики сопоставляются по ключу. Несопоставимое наложение отклоняется. Совместимые повторы одной версии проходят обычный refresh/stack. `source_bound=true` требует присутствия источника для сохранения эффекта в столкновении.

Способность с `application_mode=counterattack` используется закреплённым `trigger_template` на `after_damage`. Допустим один типизированный плоский компонент damage, фиксированная цена EP, совместимый range и цель single_enemy. Версионированный граф и причинный бросок сохраняют существующий контракт реакции. [Порядок исполнения](../design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md#исполнение-acs-r3-combat-01)
