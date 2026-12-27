# ARPG Integration Contract (single Meta JSON canon)

Документ фиксирует **архитектурный integration contract** для ARPG-ветки KB и downstream-потребителей (CharacterSheets, Advanced Inventory, Advanced Shop, AdvancedThreadFields) без внедрения полного фронта.

База канона: `ARPG_KB_SCHEMA_DESIGN.md`.

---

## 1) Canonical contract

### 1.1 Knowledge Base resolver lock

Для ARPG downstream-resolver в KB закрепляется schema:

- `af_kb.arpg.sheet-normalized.v1`

Это schema-id единого нормализованного выхода для остальных плагинов.

### 1.2 Single Meta JSON input

ARPG entry нормализуется только из **single Meta JSON envelope**:

- `schema`
- `mechanic`
- `ui`
- `blocks`
- `rules`

Где:

- `blocks` = display/content-only слой;
- `rules` = единственный источник механики/математики.

### 1.3 Normalized output (downstream)

Нормализатор ARPG обязан выдавать единый слой `normalized`:

- `normalized.base_stats`
- `normalized.modifiers`
- `normalized.ability_profile`
- `normalized.item_profile`
- `normalized.costs`
- `normalized.cooldown`
- `normalized.statuses`
- `normalized.triggers`
- `normalized.conditions`
- `normalized.scaling`

`normalized` — это единственный контракт для чтения другими плагинами; прямое чтение raw `rules` допустимо только внутри KB-адаптера/нормализатора.

---

## 2) Type/mechanic model

### 2.1 Public ARPG types

- `arpg_origin`
- `arpg_archetype`
- `arpg_element`
- `arpg_faction`
- `arpg_bestiary`
- `arpg_pet`
- `arpg_ability`
- `arpg_talent`
- `arpg_item`
- `arpg_lore`

### 2.2 Hidden service layer

Используется единый hidden mechanics type:

- `arpg_mechanics`

Служебные записи различаются через `rules.service_kind`:

- `mechanic_profile`
- `resource_def`
- `status_def`
- `modifier_template`
- `formula_def`
- `trigger_template`
- `condition_template`
- `scaling_table`
- `combat_template`
- `snippet`

---

## 3) Downstream behavior contract

### 3.1 CharacterSheets

CharacterSheets должен работать только через normalized-слой:

- `origin` + `archetype` собираются в базовую stat-модель (`base_stats`);
- `item` даёт `base_stats/modifiers/effects`;
- `talent` даёт `passive_effects/modifiers/grants`;
- ability bar читает:
  - `rules.type`
  - `rules.slot`
  - `rules.cooldown`
  - `rules.resources`
  - `rules.effects`
- bestiary читается отдельным enemy-payload (не смешивается с player-build);
- `blocks` используются только как display content (не для расчётов).

### 3.2 Advanced Inventory

- поддержка `mechanic=arpg` в KB lookup;
- поддержка `kb_type/kb_key` для:
  - `arpg_item`
  - `arpg_ability`
- отдельный subtype path для ability inventory;
- ARPG abilities не смешиваются с DnD abilities.

### 3.3 Advanced Shop

- чтение/выдача слотов для:
  - `arpg_item`
  - `arpg_talent`
- закладывается расширение под unlock-покупки (контракт поля/флага, без обязательного UI в этой задаче);
- текущий provider path не ломается (backward-compatible адаптер).

### 3.4 AdvancedThreadFields

Используется тот же key/label path, что и в DnD:

- ARPG select fields хранят только `key`;
- `label` резолвится из KB по `kb_type` + `key`;
- required mapping:
  - `origin_key` -> `arpg_origin`
  - `archetype_key` -> `arpg_archetype`
  - `element_key` -> `arpg_element`
  - `faction_key` -> `arpg_faction`

---

## 4) Сопоставление исторического API с действующим контрактом

KB владеет определениями, Meta JSON, fingerprint и типизированной нормализацией. CharacterSheets владеет авторизованной проекцией и stat model, Inventory — предметами и экипировкой, CharacterWorkflow — подтверждёнными анкетами и развитием, ACS — намерениями, resolver, снимками и событиями, AFE — разрешёнными вычислительными операциями. API каталога и runtime API различаются по цели и области чтения. Для новой игровой операции ACS и CharacterSheets проверяют разрешения, доступность владельца, версии и fingerprint источника. Ранее закреплённые снимки читаются по сохранённой ревизии.

| Историческое имя | Статус и действующий путь |
|---|---|
| af_kb_resolve_entry_by_type_key_mechanic | Эквивалент для действующих потребителей: af_kb_arpg_read_definition и af_kb_arpg_acs_lookup. Тип и механика проверяются при нормализации и в KnowledgeBaseAdapter. Произвольный межмеханический поиск без ACL не требуется. |
| af_kb_arpg_assemble_meta_json | Эквивалент: af_kb_arpg_acs_source фиксирует канонический источник, конфликт проекций и fingerprint. Редактор пишет общий Meta JSON и совместимые сохранённые проекции. Повторная сборка из display-блоков не требуется. |
| af_kb_arpg_normalize_entry | Реализовано: DTO af_kb.arpg.sheet-normalized.v1, диагностика, definition_version, optional abilityIndex. |
| af_kb_arpg_compose_character_stats | Эквивалент размещён в af_kb_build_arpg_character_stats_from_sources и проекции CharacterSheets, включая af_cs_snapshot_apply. Второй reducer статистики не требуется. |
| af_kb_arpg_collect_item_modifiers | Эквивалент разделён по владельцам: Inventory экспортирует состояние экипировки, af_charactersheets_arpg_collect_equipment_rule_sources собирает авторизованные источники, ACS проверяет их через EquipmentAdapter и нормализует definitions через KB. Универсальная агрегация в KB дублировала бы расчёт. |
| af_kb_arpg_resolve_ability_rows | Эквивалент: af_kb_get_normalized_ability_profile для отображения, af_kb_arpg_normalize_entry с abilityIndex для снимков и af_advinv_export_charactersheet_abilities_state для владения. Запись анкеты использует текущий KB pipeline AdvancedThreadFields. |
| af_kb_arpg_resolve_service_kind_entries | Эквивалент: af_kb_arpg_acs_reference разрешает типизированную ссылку по kind/key, учитывает active и диагностику, возвращает версию источника. Динамический публичный список скрытых механик не требуется. |
| af_kb_arpg_resolve_bestiary_payload | Эквивалент: af_kb_arpg_read_definition с arpg_bestiary и KnowledgeBaseAdapter. Нормализатор проверяет боевые характеристики, сопротивления и ability pins. Выдача добычи остаётся в ACS и Inventory. |

Действующие потребители не вызывают семь исторических имён, заменённых текущими путями. Ручная приёмка охватывает источники с несовпадающими проекциями, скрытые записи, выключенные KB/Inventory, ARPG и DnD, чтение прежнего снимка и отсутствие изменений формул. Сценарии сверяются с ACS Mechanical Properties, KB Mechanics/Formula, Intent Event и Episode Ruleset.

---

## 5) Existing integration points (files)

### 5.1 Knowledge Base

- `inc/plugins/advancedfunctionality/addons/knowledgebase/knowledgebase.php`
  - ARPG schema constants/registry уже присутствуют;
  - сюда встраиваются: resolver lock, single-meta assembler, normalized resolver API, service_kind resolver.

- `inc/plugins/advancedfunctionality/addons/knowledgebase/assets/knowledgebase.js`
  - ARPG editor payload уже формирует `mechanic=arpg`, `rules.service_kind` и ARPG type map;
  - UI-путь остаётся display/editor-only, без переноса туда механических расчётов.

### 5.2 CharacterSheets

- `inc/plugins/advancedfunctionality/addons/charactersheets/charactersheets.php`
- `inc/plugins/advancedfunctionality/addons/charactersheets/modules/calculator.php`
- `inc/plugins/advancedfunctionality/addons/charactersheets/modules/render.php`
  - точки интеграции: сборка character base model, ability rows, bestiary payload, применение normalized.modifiers.

### 5.3 Advanced Inventory

- `inc/plugins/advancedfunctionality/addons/advancedinventory/advancedinventory.php`
  - точки интеграции: `kb_type/kb_key` resolver для `arpg_item` и `arpg_ability`, отдельный ability subtype path.

### 5.4 Advanced Shop

- `inc/plugins/advancedfunctionality/addons/advancedshop/advancedshop.php`
  - точки интеграции: KB type normalization и source payload для `arpg_item` / `arpg_talent`, future unlock contract.

### 5.5 AdvancedThreadFields

- `inc/plugins/advancedfunctionality/addons/advancedthreadfields/advancedthreadfields.php`
  - точки интеграции: key/label resolver pipeline, ARPG mapping для `origin/archetype/faction`.

---

## 6) Explicit non-goals (out of scope)

В рамках этой задачи **не делаем**:

1. Полный фронт-редизайн редакторов/витрин.
2. Новый UI combat simulator.
3. Массовую миграцию всех исторических записей с ручным ремаппингом контента.
4. Баланс-пересчёт формул и live-tuning.
5. Полную реализацию unlock UX (только подготовка contract/hooks).
6. Изменение DnD-канона и DnD downstream-путей, кроме безопасной изоляции ARPG.

---

## 7) Anti-duplication and compatibility rules

1. Никакого дублирования механических данных между плагинами: источник истины = KB + normalized layer.
2. Никаких временных костылей вида «если ARPG — читаем блоки вместо rules».
3. Механические потребители используют канонические owner-проекции для своего сценария. Публичный каталог сохраняет отдельный контракт представления.
4. Backward compatibility достигается adapter-функциями в KB-resolver слое, а не копированием структуры в каждом плагине.

## ACS-CHARACTER-DEVELOPMENT-01

- **KnowledgeBase.** `arpg_competency` сохраняет шкалу 0/25/50/75/100. `arpg_talent.rules.max_rank` — целое от 1 до 32. При отсутствии поля применяется исторический одноранговый режим. `rules.rank` сохраняет прежнее значение редкости. Ветвь и уровень продолжают использовать `tree` и `tier`.
- **AdvancedShop.** Управляющий задаёт цену в токенах способности и одну ступень развития на товар. В форме товара ранги компетенции 1–4 соответствуют `competency_rank` 25/50/75/100. Для таланта `talent_rank` равен предлагаемому рангу. Ноль в новом обычном товаре таланта сохраняет прежнюю выдачу. Ключ корзины и подтверждение проверяют цену, текущий ранг, пин KB, владельца, доступность и версию листа. При нехватке токенов или смене источника транзакция откатывается.
- **Balance.** `participateShopDebit()` использует тот же версионированный журнал токенов в транзакции владельца. Авторизация повторно читает строку оплаченного заказа. Ключ `shop:development:<order>:<line>` связывает списание с товаром, исходной суммой и квитанцией. При потере ответа Shop читает заказ по ключу корзины прежде, чем начать новую покупку. Возврат за отзыв ранга ожидает согласованных условий и операции отзыва.
- **AdvancedInventory.** Новый ранг таланта записывается в `af_advinv_grant_sources` с источником `talent_rank`, старое приобретение сохраняет исходную строку. Повышение использует один предмет и отдельную квитанцию с пинами KB и Balance. При чтении подтверждается последовательность рангов, а `qty` не служит доказательством повышения.
- **CharacterSheets.** Тип и вместимость управляются через `af_cs_talent_slot_capacity`. Формат — объект JSON вида `{"passive":2}`. Прежний ключ обозначает первую позицию, последующие позиции используют суффиксы `.2`, `.3` и далее. При уменьшении вместимости назначение остаётся в листе и приостанавливается. Снятие, замена и сброс назначений используют ACS-проверку активного боя и сохраняют приобретения. Дерево показывает текущий ранг, вместимость и состояние назначения.
- **CharacterWorkflow.** Выдача требует полномочий рассмотрения принятого персонажа, причины, предпросмотра и повторной проверки. Заявки и выдачи хранятся в существующем журнале CWF. Источники обучения, сюжета и достижений требуют отдельного подтверждённого поставщика результата.
- **Lifecycle.** Нового DDL нет. Нужны штатно подготовленные таблицы CharacterWorkflow, Inventory owner и Balance external operations. Настройки CharacterSheets и шаблоны AdvancedShop подхватываются штатным lifecycle. Установленная приёмка отложена.

[Механические свойства](ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-character-development-01) · [Отложенная приёмка](../design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md#acs-character-development-01).

## ACS-CYBERNETICS-01

### Каталог и анатомия

- KnowledgeBase хранит имплант в существующей записи `arpg_item` с `rules.item_kind=implant` и `rules.implant.schema=af-kb.implant.v1`. Ключ категории расширяемый. `category_name` задаёт необязательное имя фильтра RU/EN. Существующие поля записи задают название, описание и изображение. `slots`, `size`, `origins`, `excludes` задают совместимость. `loads` содержит целочисленные вклады `active`, `inactive` и `damaged`. `procedures` связывает операцию с ключом `action_def`. `competencies` содержит ключ компетенции, величину бонуса и её версию. `shop` и `trade` разрешают владельческие пути покупки и передачи.
- `arpg_origin.rules.anatomy` использует `af-kb.anatomy.v1`. Допустим один подтверждённый базовый Origin в `base`. `slots` задаёт позиции с ключом области, именем RU/EN, вместимостью и допустимыми категориями. Переопределение в подтипе заменяет позицию. Значение `null` удаляет её из наследуемого набора. Имплант занимает одну позицию, а вместимость позиции суммирует размеры всех её экземпляров.
- `capacity` задаёт базовую вместимость. `capacity_stats` задаёт неотрицательные коэффициенты подтверждённых характеристик до имплантов. Владелец листа получает вклад этих коэффициентов через механический resolver с округлением half-up. При неизвестном источнике или вместимости ≤0 процент отсутствует и пути установки и включения закрыты.
- `thresholds` задаёт две предупредительные границы с дефолтами 70 и 90. Критическая граница фиксирована выше 100%. Сумма использует текущий вариант каждого физически установленного изделия. `overload` перечисляет допущенные ключи действий и `maximum_percent`. Установка сверх лимита требует настроенной квалификации или требований действия, актуального предпросмотра и отдельного подтверждения. `critical_modifiers` применяет поддержанные числовые изменения только при критическом состоянии.

### Владение, проекция и публикация

AdvancedShop использует существующий слот предложения KnowledgeBase, цену, количество и валюту. Каталог ARPG фильтрует опубликованные предложения по категории импланта. Checkout сверяет предложение и версию изделия, подтверждает расход через Balance и выдаёт через ShopDelivery отдельное изделие qty=1. Вложение в сумку не занимает позицию. Продажа и передача зависят от `trade` и отсутствия установки. Обработка использует штатную идентичность заказа и квитанцию доставки.

Inventory хранит физическую установку отдельно от стандартной экипировки и отличает активность от исправности. CharacterSheets формирует авторизованную анатомию, оценку нагрузки и проекцию свойств. ACS применяет выбранное последствие подтверждённой самостоятельной проверки и закрепляет проекцию в игровом снимке. При новом снимке несовпадение закреплённого пина изделия с текущей записью закрывает его механический вклад. Прежний снимок использует ранее закреплённый DTO.

Действующая граница исполнения охватывает immediate medical/technical и цель self в разрешённом контексте. Для медицинского NPC, согласия другого пациента, боевого попадания и срочных статусов требуются соответствующие владельческие контракты. ACS-R3-COMBAT-01 добавляет путь turnless Seal/Publish для самостоятельных повреждения, отключения и ремонта с прежней квитанцией Inventory.

## APETS-COMBAT-01

KB публикует `arpg_pet` в существующем Meta JSON. Kind `pet` использует версии `1.x`, ключ `rarity`, булевы `combat_allowed` и `transfer_allowed`, допустимые `sources` и ссылку `bestiary={key,definition_version}`. Разрешимая активная запись Bestiary обязательна для боевого вида. Из уже опубликованного вида AdvancedPets закрепляет версию и fingerprint, а меняющееся состояние экземпляра остаётся у владельца коллекции.

Лакомство описано в `arpg_item.rules.pet_treat={schema,recovery_seconds,species}`. `schema` равна `af-kb.pet-treat.v1`. Целое положительное `recovery_seconds` эквивалентно дополнительному времени восстановления. `species` может ограничивать применение указанными ключами. `item_kind=consumable` обязателен. Перед списанием владелец сверяет действующий пин KB и версию Inventory. [Интеграции AdvancedPets](../addons/advancedpets/INTEGRATIONS.md)

## APETS-COMBAT-02

KnowledgeBase сохраняет опубликованные редакции `arpg_pet` и `arpg_bestiary` и разрешает точную тройку стабильного ключа, версии и fingerprint в пределах типа. Изменения публикации сохраняют уже зарегистрированную историю. Вызов и механические операции AdvancedPets используют сохранённые пины. Отсутствующая редакция закрывает зависимую операцию до получения достоверной записи владельца. AdvancedPets хранит индивидуальный экземпляр и ссылку на вид. ACS закрепляет проверенную боевую проекцию при подтверждённой публикации.
