# ACS Stage 11 — чеклист ручной приёмки ACS 1.0

## Статус и порядок работы

**Все сценарии ниже НЕ ВЫПОЛНЕНЫ.** Это рабочий бланк владельца, не протокол PASS Codex. Source review описан в [ACS-11.4.1](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_11_4_1_IMPLEMENTATION.md). Проверять на изолированной установленной копии форума с отдельными БД, аккаунтами, owner-хранилищами и очередями; не проводить fault injection/пробные выдачи на production. Production `publication_enabled=false` сохраняется во всех сценариях. После приёмки требуется отдельное решение администратора; этот документ ничего не включает.

PASS означает выполненные шаги и совпадение видимого результата **и** сохранённого механического состояния. FAIL — расхождение, утечка, лишний эффект или небезопасное продолжение. BLOCKED — отсутствует prerequisite, owner contract, разрешённый UI либо подтверждённое installed binding. Отсутствие данных не означает PASS и не подменяется нулевой статистикой. Без отметки сценарий не проверен. Ожидаемый безопасный отказ можно отметить PASS проверки отказа, одновременно оставив положительную функцию BLOCKED.

Порядок: A → B → подготовка C → проверки с seal без публикации → **A-R2** → разрешённая test-only публикация C → D–J. Если R2 заблокирована, все сценарии, которым нужны новые committed combat events, получают BLOCKED; допускается read-only проверка уже подтверждённых данных. Не обходить gate для демонстрации UI. Ветки с неизвестным результатом сначала проверять по прежнему ключу/ID; не создавать новый пост, key или roll.

## Паспорт прогона

| Поле | Заполнить |
| --- | --- |
| Дата, проверяющий, deployed commit / PR | ___ |
| Staging URL / тема / desktop и mobile браузеры, viewport | ___ |
| MyBB / PHP / MySQL / AF / ATF / AdvancedEditor / ACS версии | ___ |
| KB / CS / Inventory / Balance / Statistic / AAM owner версии | ___ |
| ACS ledger / integrity / отдельные owner upgrades | ___ |
| Роли и UID: G, O, P, D, V, X, ACP | ___ |
| TID / SID / EID / группы / начальные версии | ___ |
| Начальные HP/AP/resources, owner balances/qty, obligations | ___ |
| Ссылка на закрытое хранилище evidence / журнал дефектов | ___ |
| R2: ответственный / решение / ссылка на доказательства | ___ |

Сокращения ролей: **G** — текущий persisted session GM; **O** — владелец персонажа/группы (отдельно отметить, является ли он owner сессии); **P** — другой игрок; **D** — действующий делегированный контроллер с перечисленными полномочиями; **V** — observer; **X** — outsider без session role; **ACP** — администратор AF, не назначенный GM автоматически. Подготовить отдельные учётные записи; не использовать декоративную маску как смену authenticated actor.

Нужны две разрешённые сессии разных TID, бой с двумя сторонами, собственный CS-лист, разрешённый KB NPC, скрытый участник/объект, pinned поддержанные способности, предметы и источники наград. Для optional multiple/prepared/spawn/transform/cover требуются реальные валидные KB definitions. Отсутствующий контракт не заменять ручным SQL, callback, прямым Inventory INSERT или произвольным JSON. Постоянный pet source по умолчанию не подключён; его положительный сценарий допустим только с подтверждённым owner adapter.

Для механических ожиданий использовать существующие разрешённые GM/ACP inspect, журнал, receipts и read-only инструменты владельца. В каждом evidence сохранить до/после версии, статусы, известные submission/PID/operation key, число effects/receipts и hashes, где доступны. Скриншоты без секретов/CSRF/tape чужого scope/персональных данных; hidden data и сырые payloads — только в закрытом авторизованном evidence. Сам браузерный экран не доказывает rollback или exactly-once.

Маршруты (ID заменять своими, ACP directory может отличаться):

- **T**: `showthread.php?tid=TID`; **G**: `T&acs_session=SID&acs_encounter=EID&acs_tab=overview|participants|rounds|events|management` (T уже содержит `?`).
- **W**: `showthread.php?tid=TID&acs_setup=1`, затем ссылки шести шагов мастера.
- **B**: `showthread.php?tid=TID&acs_builder=SID` → выбрать разрешённое столкновение/группу; использовать сгенерированные UI ссылки, не придумывать turn IDs.
- **L**: `misc.php?action=acs_loot&session_id=SID&encounter_id=EID&completion_tab=outcome|loot|rewards|achievements|recovery`.
- **H**: `misc.php?action=acs_archive&session_id=SID&encounter_id=EID`; **R**: `misc.php?action=acs_recovery&session_id=SID` либо G → Управление → recovery.
- **A**: `admin/index.php?module=advancedfunctionality&af_view=advancedcombatsystem&acs_section=main|permissions|sessions|diagnostics|integrations|publication`.
- **F**: существующий `xmlhttp.php?action=af_addon_api&addon=advancedcombatsystem&op=...`; через Network можно сверить реальные UI-запросы. Mutation вручную повторять только в обозначенных отрицательных сценариях на staging.
- **P**: `member.php?action=profile&uid=UID`, вкладка «Боевая статистика», lazy URL с `af_profile_tab=combat`.


## A. Установка и capability readiness


### A-01 — Baseline и read-only ACP

- Страница / роль: A: Основные → Диагностика · **ACP**.
- Предусловия: Развёрнут согласованный commit PHP/JS/CSS; сохранён baseline.
- Действия: Открыть Основные; затем Диагностику; обновить обе страницы; записать версию и весь ledger.
- Видимый результат: Версия аддона, актуальная схема 029_statistics, completed 001–029 и ошибки различимы; публикация закрыта.
- Механическое состояние: GET не запускает migrations/DDL/Clock/выдачу; целостность проверяется, ошибки ledger сохраняют BLOCKED.
- Признаки сбоя: READY при failed/checksum/schema mismatch; изменение ledger или игровых ресурсов от просмотра.
- Связь: A1.67, A1.89–A1.93; 11.0.1, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-02 — Настройки, права и реестр

- Страница / роль: A: main → native config-settings → permissions → sessions · **ACP, затем G**.
- Предусловия: Есть старая сессия и разрешённое право MyBB config-settings.
- Действия: Изменить default role observer/player штатным редактором; создать новую сессию W; сравнить старую. В реестре применить TID/status/UID фильтры и следующую страницу; открыть GM ссылку.
- Видимый результат: Только поддерживаемые настройки; read-only matrix с RESERVED_DENY; реестр и понятные фильтры. GM ссылка только текущему GM.
- Механическое состояние: Новый default копируется только в новую сессию; старые encounter configs неизменны; реестр не выполняет команды.
- Признаки сбоя: Перезапись старых configs, выдача GM по ACP, игровые формы в глобальном реестре, изменение состояния при пагинации.
- Связь: A1.41, A1.67–A1.68, A1.93; 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-03 — Owner readiness и адресная проверка источника

- Страница / роль: A: integrations/publication · **ACP**.
- Предусловия: Известны валидные sheet ID/KB key и заведомо невалидная versioned reference на тестовой копии.
- Действия: Открыть без source; нажать проверку; выбрать по одному источнику; повторить для невалидного элемента; сверить Inventory/Balance/Statistic/AAM rows.
- Видимый результат: Пустой источник NOT_CHECKED/SOURCE_NOT_SELECTED; реализация, lazy runtime, источник и installed acceptance раздельны. element_version_invalid указывает canonical key/type/reference и безопасное действие.
- Механическое состояние: Никакие KB/CS данные, grants, версии и fingerprint не исправляются; класс/файл не делает installed READY.
- Признаки сбоя: Raw JSON/SQL; весь каталог загружен/изменён; source READY выдан за publication acceptance.
- Связь: A1.67, A1.89–A1.92; 11.0.1, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## A-R2. Обязательная installed acceptance Revision 2


Отдельный обязательный gate по [ACS-4.5-R2](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_4_5_R2_INTEGRATION_ACCEPTANCE.md), IC-MYBB-1/IC-ACCEPTANCE-1. Исторические формулировки «consumers не реализованы» уточняются текущими Stage 6/10/11 owner contracts; native side effects всё равно проверяются отдельно. A-R2-01 разрешает только изолированный test-only прогон. Даже PASS всех пунктов не включает production capability автоматически. Неизвестный native PID нельзя искать/привязывать по времени, uid/tid, MAX(pid) или тексту.


### A-R2-01 — Installed source, hooks и staging binding

- Страница / роль: A: publication; native newreply/Quick Reply/moderation · **ACP + администратор runtime**.
- Предусловия: Изолированная копия, отдельные owners/очереди; сохранён baseline A-01.
- Действия: Снять фактические source SHA, engines, writer routing и исполняемые frontend/moderation callbacks. Сравнить с R2 audit; отдельно сохранить ACP snapshot. Настроить существующий test gate только на staging: AF_ACS_ENVIRONMENT=test, test UID allowlist и точный AF_ACS_PUBLICATION_TEST_ORIGIN.
- Видимый результат: Несовпадения видны как blockers; подготовка может работать без publish. Test gate ограничен UID/origin; production false.
- Механическое состояние: Native MyISAM не конвертируется; ACS/owner требования InnoDB проверены отдельно; ACP registry не считается frontend execution proof.
- Признаки сбоя: Разрешение по версии/классу/ACP snapshot; смешанные базы или production test opt-in; отключение сторонних hooks.
- Связь: A1.50, A1.60, A1.90–A1.94; 4.5-R2, 11.1.3, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-R2-02 — Native lifecycle и один пост

- Страница / роль: newreply.php?tid=TID и Quick Reply из T · **O, разрешённый test UID**.
- Предусловия: A-R2-01 пройден для изолированного прогона; свежий confirmed draft для каждой поверхности.
- Действия: На каждой форме отправить narrative; затем отдельный combat. Повторить double click/две вкладки одного combat intent; сравнить native counters/Balance→CS/AAM с baseline обычного reply.
- Видимый результат: Реальные processing/moderation/committed стадии; один известный PID на intent, карточка только по proof.
- Механическое состояние: Один post_link/result/terminal receipt и один расход; narrative не закрывает ход. Native side effects не дублируются ACS consumer.
- Признаки сбоя: Два INSERT/расхода/уведомления, пропуск flood/permissions/captcha/moderation/Appearance hooks, фиктивный success.
- Связь: A1.49–A1.52, A1.60, A1.89; 4.5-R2, 11.1.3–11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-R2-03 — Отказы до и после INSERT, ACS rollback

- Страница / роль: Native combat submit → R · **O + G + администратор staging**.
- Предусловия: A-R2-01; согласованный безопасный способ прерывания только тестовой копии.
- Действия: Отдельно вызвать native отказ до INSERT; поздний hook failure/прерывание после INSERT; отказ перед ACS COMMIT/outbox. Зафиксировать фазу и известный PID через разрешённый inspect; открыть R без нового submit.
- Видимый результат: REJECTED только при доказанном pre-insert отказе; unknown — RECOVERY_REQUIRED; нет сообщения об applied damage без receipt.
- Механическое состояние: При ACS rollback все HP/AP/events/turn/results откатились; native MyISAM пост может сохраниться. Tape/prose сохранены; неизвестный PID не присваивается автоматически.
- Признаки сбоя: Blind INSERT retry, частичный ACS commit, утеря claim/tape, выдуманный PID или автооткат native side effects.
- Связь: A1.14–A1.16, A1.60, A1.89–A1.90; 4.5-R2, 6.3.2, 11.1.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-R2-04 — Потеря ACK и конкуренция

- Страница / роль: combat form → status/compose lookup → R · **O, второй контроллер при разрешённом shared scope**.
- Предусловия: Известный intent; доступен безопасный контроль ответа в staging.
- Действия: Скрыть ответ после prepare; восстановить lookup. Отдельно скрыть ответ после native/ACS COMMIT; повторить прежний request, перезагрузить; в другой вкладке отправить stale version.
- Видимый результат: Прежние submission/operation key; UNKNOWN отделён от отказа; stale CAS объяснён; отдельный lookup.
- Механическое состояние: Один confirmed effect/receipt/post; rolls/hash/quota неизменны; no new operation identity после lost ACK.
- Признаки сбоя: Новый roll/key/PID, автоматическое повторное списание, успех при неподтверждённом COMMIT.
- Связь: A1.14–A1.16, A1.42–A1.43, A1.59–A1.60; 4.5-R2, 11.1.3, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-R2-05 — Moderation, edit, move и маски

- Страница / роль: native moderation / Quick Edit / full edit; T и R · **O + native moderator + G**.
- Предусловия: Test-only binding подтверждён; есть pending и отдельный committed post.
- Действия: Pending approve: затем author revalidation; отдельно hide/delete/move до и после commit. Проверить поддержанные move/merge/split branches, прочие оставить blocked. Изменить прозу Quick Edit/full edit и маску.
- Видимый результат: Pending не показывает applied mechanics; карточка committed сохраняет историю; редактируется проза, оформление не меняет механический итог.
- Механическое состояние: Approve не исполняет бой за автора; stale/перенесённый post — quarantine. Committed events/tape/receipt не пересчитываются, HP/AP не возвращаются.
- Признаки сбоя: Механика от approve/edit, GM impersonation, повтор native lifecycle, изменение истории после удаления/маски.
- Связь: A1.50–A1.52, A1.60, A1.62; 4.5-R2, 11.1.3–11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### A-R2-06 — Решение по installed publication

- Страница / роль: A: publication + закрытый протокол приёмки · **ответственный администратор**.
- Предусловия: Evidence A-R2-01–05 и owner side effects собраны; нет открытых blocking conflicts.
- Действия: Сопоставить hashes/посты/receipts/owner effects до→после; записать каждый PASS/FAIL/BLOCKED и ответственное решение. Повторно проверить production gate.
- Видимый результат: Есть подписанный протокол фактических installed результатов и оставшихся ограничений.
- Механическое состояние: Production publication остаётся false; отдельное последующее разрешение не входит в этот PR. При любом блокере публикация запрещена.
- Признаки сбоя: Объявление READY по локальному синтаксису/старым fixtures или автоматическое включение флага.
- Связь: A1.60, A1.89–A1.95; 4.5-R2, 10.4.3, 11.3.3, 11.4.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## B. Интерфейс desktop/mobile


### B-01 — Обычная тема и contextual assets

- Страница / роль: T без ACS; T с чужими acs_* query args · **X, затем O**.
- Предусловия: Обычный TID без сессии; Network/cache disabled для наблюдения.
- Действия: Открыть тему; затем добавить неавторизованные acs_builder/acs_session; сравнить PHP trace владельца и Network.
- Видимый результат: Нет пустой ACS-панели/каталога/GM; creator может иметь только разрешённую лёгкую ссылку.
- Механическое состояние: Нет Resolver/Builder/GM execution, полного KB/equipment/journal preload; нет ACS heavy assets.
- Признаки сбоя: Тяжёлые stacks по одним query args, лишние JS/CSS или скрытые IDs в ответе.
- Связь: A1.54, A1.91–A1.92; 11.1.1B, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### B-02 — Discovery и сессия без encounter

- Страница / роль: T обычный URL, без acs_session · **O/G/V**.
- Предусловия: Одна доступная сессия без encounter; затем две разрешённые сессии TID.
- Действия: Открыть T без параметров; проверить минимальную панель. При двух сессиях выбрать одну и вернуться; проверить последующие страницы выбора.
- Видимый результат: «Сессия ACS активна / Столкновение ещё не создано»; GM видит управление; несколько сессий требуют понятного выбора без подмены.
- Механическое состояние: GET не создаёт encounter; TID/session binding и выбранный scope сохраняются.
- Признаки сбоя: Пустота при существующей сессии, автосоздание encounter, выбор другой сессии из-за наличия боя.
- Связь: A1.53–A1.54, A1.68; 11.1.1B, 11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### B-03 — Одна панель desktop/mobile и sticky

- Страница / роль: T с активным боем · **O, G, V раздельно**.
- Предусловия: ATF установленный showthread обновлён штатно; длинные имена и несколько разрешённых групп.
- Действия: Прокрутить под навигацию; открыть compact; свернуть; поменять side/group filter; сменить viewport portrait/landscape и открыть снова.
- Видимый результат: Один DOM/body и сохранённые фильтры; sticky ниже текущей навигации; mobile без горизонтального переполнения.
- Механическое состояние: Нет повторных API commands, новой панели или потери draft. Countdown только отображает время, не делает deadline_process.
- Признаки сбоя: Перекрытие ATF postbit/meta-line, второй экземпляр, сброс состояния, GET изменение боя.
- Связь: A1.53–A1.54, A1.87; 11.1.1, 11.1.1B, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### B-04 — Клавиатура, карточка и lazy детали

- Страница / роль: T, B, G, P · **O/G/V**.
- Предусловия: Есть committed post; профиль с разрешённой историей.
- Действия: Tab/Enter/Space открыть summary и вложенные детали, Escape закрыть mobile panel; пройти Builder Назад/Далее; открыть combat profile tab.
- Видимый результат: Фокус виден и возвращается; длинные значения переносятся; пустые секции отсутствуют; профиль грузится только при открытии.
- Механическое состояние: Раскрытие не пересчитывает бой и не инициализирует новый editor; отдельные вкладки не грузят весь архив.
- Признаки сбоя: Недоступные клавиатуре controls, потеря текста/фокуса, eager запросы всех вкладок.
- Связь: A1.52, A1.55, A1.65, A1.87, A1.92; 11.1.2–11.1.4, 11.2.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## C. Создание и проведение обычного боя


### C-01 — Шесть шагов мастера

- Страница / роль: W → шаги 1–6 · **G с canCreate**.
- Предусловия: Подготовлен собственный CS-лист и разрешённый NPC; нет начатого боя.
- Действия: Создать сессию с reason; создать encounter и pre-start end policy; зарегистрировать источник; отдельно включить сущность в состав; выполнить readiness, preview; явно подтвердить запуск.
- Видимый результат: Каждый шаг показывает сохранённый scope; регистрация не выдаётся за участие; preview не выдаётся за старт; ошибки источника адресны.
- Механическое состояние: Session/encounter/entity commands имеют CSRF/CAS/key/audit; round/roster/AP создаются только запуском.
- Признаки сбоя: GET запускает бой, чужой CS регистрируется по роли GM, preview выдаёт AP/EntityTurn.
- Связь: A1.41, A1.47, A1.67–A1.70; 11.1.5, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-02 — Стороны, контроллеры и readiness

- Страница / роль: G: Участники → Обзор · **G; затем P/D**.
- Предусловия: Состав зарегистрирован, round ещё не запущен.
- Действия: Назначить стороны и hostile/allied relation; NPC exclusive/shared/gm_pool; выбрать разрешённого контроллера. Из второй вкладки повторить stale assignment; выполнить readiness.
- Видимый результат: Понятные стороны/controller modes, текущие версии и отказы; не-управляемые исполнители не появляются у игрока.
- Механическое состояние: Side, ownership, base assignment и overlay различны; controller change не восстанавливает AP/quota. Stale CAS не применён.
- Признаки сбоя: Двойной бюджет, контроль чужого character по GM-флагу или silent overwrite назначения.
- Связь: A1.41–A1.43, A1.69, A1.78–A1.79; 7.3.3, 11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-03 — Раунды, пауза и сроки

- Страница / роль: G: Раунды; T · **G + O**.
- Предусловия: Активный бой, pending roster; отдельный encounter с deadlines disabled.
- Действия: Проверить roster; поставить паузу/возобновить с подтверждением; задать/продлить срок; разрешённо пропустить ход; перейти в следующий раунд.
- Видимый результат: Свободный порядок ходов, общий AP, причины BLOCKED и замороженное время на паузе; пропуск/новый раунд явны.
- Механическое состояние: Ticks/upkeep/boundaries ровно один раз; skip не создаёт атаку; пауза не продвигает cooldown/AP. Закрытый ход лечением не открывается.
- Признаки сбоя: Auto publication sealed draft, boundary от refresh, двойной tick/AP refill либо обход незавершённых obligations.
- Связь: A1.1, A1.4–A1.5, A1.44–A1.49; 11.1.5, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-04 — Каталог, цели и последовательность

- Страница / роль: B: Исполнитель → Действие → Цели → Последовательность · **O или D**.
- Предусловия: Разрешённые self/single/multiple KB actions, два исполнителя одной группы при наличии provider.
- Действия: Выбрать исполнителя; поиск/категорию/Только доступные; изучить cost/cooldown/reason. Выбрать multiple в порядке B→A; добавить, редактировать, удалить, переставить два действия; дождаться server validation.
- Видимый результат: Только серверные targets; multiple порядок B→A сохранён; queue показывает actor/action/all targets/AP/resources и причину отказа.
- Механическое состояние: Validation проверяет virtual state без durable effects/RNG/quota; add/reorder не seal. Unsupported area/all_* без контракта не имитируются.
- Признаки сбоя: Hidden disabled option, JS рассчитывает range/awareness, reorder обходит нехватку ресурсов, выбор карточки бросает roll.
- Связь: A1.13, A1.55–A1.58, A1.87; 11.1.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-05 — Preview → seal → отдельное confirm

- Страница / роль: B · **O/D**.
- Предусловия: Сохранён допустимый plan с prose, доступна seal quota.
- Действия: Открыть conditional preview; записать вероятности/costs. Нажать Seal; открыть results/rolls; отдельно подтвердить; изменить только прозу. Затем изменить dependency в другой вкладке и попытаться продолжить.
- Видимый результат: До seal нет rolls; после — retained rolls/итоги/расходы/warnings; confirmation явное; конфликт требует повторной проверки.
- Механическое состояние: Seal сохраняет tape/quota, не списывает окончательные HP/AP и не закрывает ход; prose-only save сохраняет механику; stale conflict не roll заново.
- Признаки сбоя: Новый roll при retry/конфликте, расход от preview, silent retarget или автоматическое confirm.
- Связь: A1.14–A1.16, A1.55, A1.58–A1.59; 11.1.2–11.1.3, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-06 — Autosave, локальная копия и один AdvancedEditor

- Страница / роль: B + native newreply/Quick Reply · **O**.
- Предусловия: Свой draft; storage доступен; две вкладки и source/WYSIWYG редактор.
- Действия: Ввести прозу/actions, дождаться debounce; вводить во время медленного save; переключить literary/combat, скрыть Builder, resize. Во второй вкладке сохранить другую версию; проверить conflict. Reload: отдельно восстановить серверный draft и явно local prose; проверить истёкшую 24h копию/запрещённый storage.
- Видимый результат: Dirty → saving → saved либо error/conflict, новый ввод не теряется. Один редактор; локальный restore только явно и с подтверждением.
- Механическое состояние: CAS не перезаписан; pending save повторяет тот же envelope/key; local tape не источник истины. Отсутствие storage не отменяет server draft.
- Признаки сбоя: Второй SCEditor, auto-overwrite новой версии, автоматическая подстановка локального текста/rolls, потеря ввода после ACK.
- Связь: A1.50–A1.51, A1.55, A1.59, A1.87; 11.1.3, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### C-07 — Publication UX и immutable card

- Страница / роль: native combat form → T · **O; G/V сравнить**.
- Предусловия: Для отправки — A-R2-01 разрешает test-only прогон; confirmed draft. Без gate проверить только отказ.
- Действия: С выключенным gate нажать переход к публикации; затем в разрешённом staging scope подготовить, явно подтвердить и отправить один combat. Открыть/свернуть карточку и вложенные детали; Quick Edit прозу.
- Видимый результат: Закрытый gate объяснён; стадии честны. Committed card перед прозой, свёрнута: actor/round/AP/подтверждённый итог; секции только непустые и разрешённые viewer.
- Механическое состояние: Один групповой post закрывает ход даже с остатком AP; карточка читает saved events/receipts без Resolver/live KB/CS; edit меняет только прозу.
- Признаки сбоя: Fake COMMITTED, повтор расхода при раскрытии/edit, дублирование литературного текста, чужие формулы/rolls в JSON.
- Связь: A1.49–A1.52, A1.60, A1.62; 11.1.3–11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## D. Статусы, реакции, предметы


### D-01 — Статусы и общие барьеры

- Страница / роль: B → T; G: Раунды · **O + G**.
- Предусловия: Валидные KB status/barrier abilities; разрешённый test-only commit.
- Действия: Применить статус/барьер, выполнить следующий допустимый ход/границу; осмотреть HP, ticks, stacks, cooldown, barrier details в карточке.
- Видимый результат: Стоимость HP, budget damage, actual HP loss, healing и барьер различимы; индивидуальные состояния видимы только по правам.
- Механическое состояние: Обязательные ticks/upkeep не удваиваются при refresh/replay; shared_pool расходуется в sealed target порядке.
- Признаки сбоя: Повторный tick/RNG, отрицательный/сброшенный бюджет или скрытые numeric details.
- Связь: A1.4–A1.5, A1.11–A1.12, A1.22–A1.26, A1.48; 11.1.2, 11.1.4–11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### D-02 — Реакции и перехват

- Страница / роль: T: сохранённая реакция; F reaction_view/register/cancel — API, не готовая UI-точка · **O/P, разрешённый контроллер**.
- Предусловия: Положительный UI setup сейчас BLOCKED: в Builder/GM отсутствуют controls регистрации/отмены. Для read-only ветки нужна уже сохранённая разрешённая реакция; при её отсутствии тоже BLOCKED.
- Действия: Зафиксировать отсутствие UI controls как отдельный blocker; не заменять пользовательскую приёмку ручным mutation API/SQL. При наличии прежней реакции выполнить разрешённый trigger, раскрыть original/resolved target/costs и повторить read-only просмотр. Создание/отмену через UI отложить до отдельного исправления.
- Видимый результат: Сохранённые реакции/перехват и causal link видны только разрешённо. Отсутствие setup UI не объявляется successful registration или отсутствием backend.
- Механическое состояние: Reaction expense и redirect один раз в том же confirmed результате; не дополнительный post/AP/roll на refresh.
- Признаки сбоя: Реакция за не-контролируемое существо, повторный расход, client-selected resolved_target.
- Связь: A1.17–A1.21, A1.57, A1.62; 6.3.2, 9.3.4, 11.1.2, 11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### D-03 — Предметы, экипировка и custody

- Страница / роль: B: Предметы/Экипировка; R: Inventory/custody · **O + G; D без spending grant**.
- Предусловия: Поддержанный pinned Inventory предмет и owner authorization; qty baseline.
- Действия: Проверить доступность; выбрать equip/consume action; без spending grant получить отказ. С отдельным разрешением выполнить допустимый intent; проверить reserve/consume receipt; пройти разрешённый custody return.
- Видимый результат: Состояния reserve/issue/recovery отличимы; нет универсального Inventory editor; return не обещает auto-restore loadout.
- Механическое состояние: Owner UID/qty меняет только owner API; global reservations соблюдены; actor grant не даёт transfer/grant; duplicate lookup без второго consume.
- Признаки сбоя: Прямой INSERT/remove_item, consume чужого предмета по GM-роли, освобождение hold от GET/деактивации.
- Связь: A1.2–A1.3, A1.32–A1.33, A1.43, A1.60; 6.3.2, 11.1.2, 11.1.5–11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### D-04 — Отказ Inventory и независимые действия

- Страница / роль: B и R · **O + G**.
- Предусловия: На staging можно отдельно отключить Inventory; есть обычная непредметная способность.
- Действия: Отключить owner; обновить контекст, попробовать зависимый item action и независимую способность. Вернуть owner; выполнить lookup прежней pending операции.
- Видимый результат: Item reason безопасен; неподтверждённый reserve не назван доступным; независимая способность не глобально заблокирована без зависимости.
- Механическое состояние: Бой не откатывается из-за optional delivery; retained item key/qty/hold сохраняются; retry не создаёт расход.
- Признаки сбоя: Все действия блокируются без причины либо item проходит без owner proof; silent auto-release/reissue.
- Связь: A1.32–A1.33, A1.60, A1.89; 6.3.2, 11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## E. Питомцы, призывы, NPC


### E-01 — Постоянный питомец: provider и группа

- Страница / роль: G: Участники; B · **O/G**.
- Предусловия: Для положительного пути нужен реальный подтверждённый PermanentPetSource; без него функция BLOCKED.
- Действия: Без provider проверить безопасный отказ регистрации. При наличии provider зарегистрировать собственного pet штатно, включить в бой, добавить character+pet actions в один plan.
- Видимый результат: Понятный blocked source; при успехе pet внутри группы и отдельные HP/status/cooldown.
- Механическое состояние: Одна identity и общий AP/quota/turn/post; pet не отдельный аккаунт/AAM recipient. GM не присваивает чужого питомца.
- Признаки сбоя: Произвольный pet ID принят без owner proof, новый AP или фиктивный provider.
- Связь: A1.1, A1.9, A1.43, A1.47–A1.49; 7.3.3, 11.1.2, 11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### E-02 — Spawn, lifetime и самостоятельный NPC

- Страница / роль: B → G: Раунды → T · **O + G**.
- Предусловия: Валидный source-group summon и отдельный independent NPC spawn KB subset.
- Действия: Выполнить spawn; обновить страницу/lookup. Проверить оставшийся AP source-group, следующий roster independent NPC, duration/upkeep/despawn.
- Видимый результат: Summon grouped с владельцем бюджета; NPC имеет свой разрешённый ход; метаданные lifetime актуальны.
- Механическое состояние: UNIQUE source event/index не даёт второго spawn; independent обычный ход со следующего раунда; expiry не открывает closed turn.
- Признаки сбоя: Дубликат entity, дополнительный бюджет текущего раунда, отдельные account alerts питомцу.
- Связь: A1.30, A1.47–A1.49, A1.69, A1.84; 7.3.3, 9.3.4, 11.1.2, 11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### E-03 — Делегирование, shared NPC и отзыв

- Страница / роль: G: Участники/Делегирование → B · **O + D + два G**.
- Предусловия: Явные grant categories/expiry; NPC shared/exclusive по контракту.
- Действия: Дать D обычные действия без item rights; подготовить seal. Отозвать grant/дождаться expiry; попытаться confirm/publish. Два GM подготовить один NPC turn параллельно.
- Видимый результат: D видит только разрешённых actors/actions; отзыв сообщён без потери прозы; конфликт общего NPC понятен.
- Механическое состояние: Новая публикация повторно проверяет grants; один turn/AP/quota, нет reroll/GM impersonation; ownership не меняется.
- Признаки сбоя: Прежний grant работает после revoke, shared удваивает post/AP, делегат повторно делегирует/меняет CS.
- Связь: A1.41–A1.43, A1.49, A1.78; 7.3.3, 11.1.2–11.1.3, 11.1.5, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## F. Окружение, зоны, укрытия


### F-01 — Зоны, движение и cover

- Страница / роль: G: Управление spatial/cover → B: Тактика · **G + O**.
- Предусловия: Подтверждённая optional map с direct connections, pinned move/cover actions.
- Действия: Настроить карту до разрешённой границы; назначить позиции/укрытие; собрать move→attack; проверить preview и сохранённый итог; изменить cover после seal.
- Видимый результат: Только разрешённые зоны/цели; costs/range/LoE причины с сервера; stale cover требует reconfirm.
- Механическое состояние: Sequential virtual state использует новую позицию; forced move не расходует AP цели без контракта; сохранённый tape не меняется.
- Признаки сбоя: JS считает дистанцию или обходит LoE, новые rolls при cover change, карта ломает readiness следующего раунда.
- Связь: A1.57, A1.70, A1.82–A1.83; 8.3.3, 9.3.4, 11.1.2, 11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### F-02 — Объект, инструмент и совместный progress

- Страница / роль: B: Тактика/объект → T/архив · **O/P + G**.
- Предусловия: Известный supported object action, pinned tool requires/consumes; cooperative objective.
- Действия: Выполнить search/interaction разрешённым actor; затем move→interaction→attack; другой участник добавляет отдельный вклад. Повторить тот же confirmed lookup.
- Видимый результат: Разрешённые object/progress/contribution сведения; unknown object не раскрывается агрегатом.
- Механическое состояние: Инструмент/reservation привязан к индексу действия; поздний отказ не оставляет частичный progress/HP; contribution считается один раз.
- Признаки сбоя: Второе одинаковое действие использует чужой pin, дублирование вклада, неизвестная цель выбрана автоматически после search.
- Связь: A1.71–A1.74, A1.81; 8.3.3, 11.1.2, 11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### F-03 — Hidden окружение и неподдержанная геометрия

- Страница / роль: T/B/H · **O/V/X отдельно**.
- Предусловия: Есть unknown trap/entity, known hint и unsupported KB spatial/area вариант.
- Действия: Сравнить DOM/JSON/selectors/errors для ролей; попробовать unsupported action только разрешённым UI.
- Видимый результат: Нет hidden IDs, counts, пустых карточек, disabled hidden targets; понятный blocked для неподдержанного контракта.
- Механическое состояние: Awareness не выдаётся простым открытием панели; нет guessed area/grid/pathfinding.
- Признаки сбоя: Утечка через подсказку/счётчик/экспорт, client geometry выдаёт действие как executable.
- Связь: A1.57, A1.72, A1.81–A1.83, A1.89; 8.3.3, 11.1.2, 11.2.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## G. Подготовленные действия, засады, превращения


### G-01 — Оплаченная подготовка и causal trigger

- Страница / роль: B: Особые/prepared → T → R · **O + другой actor trigger**.
- Предусловия: Валидный fixed-target prepared contract и при необходимости разрешённые item reservations.
- Действия: Подготовить, отдельно опубликовать разрешённую подготовку; выполнить trigger другим actor. Проверить costs, causal child и разрешённый release неиспользованного резерва. Отмена active prepared через UI — BLOCKED: prepared_cancel есть в API, control не найден.
- Видимый результат: Prepared status/стоимость и причинная связь видны; скрытые targets/source остаются закрыты.
- Механическое состояние: Подготовка оплачена один раз, trigger без второго post/AP preparation; owner расход по сохранённому intent; retry не второй roll.
- Признаки сбоя: Двойной AP/item consume, произвольный prepared callback или автоматическая подмена fixed target.
- Связь: A1.60, A1.75, A1.84; 9.3.4, 11.1.2, 11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### G-02 — Засада и запуск с прежним intent

- Страница / роль: G: Раунды → Ambush · **G + O**.
- Предусловия: Preparation encounter, утверждённые pre-round contracts; записан budget/commitment.
- Действия: Подготовить разрешённые pre-round actions, подтвердить ready/start; скрыть ACK; открыть status и продолжить прежний intent. Сравнить первый обычный roster.
- Видимый результат: Pending start/recovery чётко видны; нет альтернативной кнопки нового start вместо прежнего.
- Механическое состояние: Paid commitment вычтен из первого общего AP один раз; pre-round не создаёт лишний turn; скрытая засада не раскрыта.
- Признаки сбоя: Double start, второй key/RNG после lost ACK, двойной вычет commitment или новый бюджет питомцу.
- Связь: A1.1, A1.47, A1.75–A1.77; 9.3.4, 11.1.5.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### G-03 — Превращение, temporary grants, reflect/absorb

- Страница / роль: B: разрешённые advanced actions → T · **O/D + G**.
- Предусловия: Валидные transform/copy/transfer/reflect/absorb KB subset; unsupported сочетания отдельно.
- Действия: Применить форму, затем разрешённое использование temporary grant/transfer; пройти expiry/обратное превращение. Открыть advanced metadata и карточку.
- Видимый результат: Только текущая доступная форма/grant/uses/duration; нет исходных hidden definitions; неподдержанное сочетание blocked.
- Механическое состояние: Та же entity, absolute HP clamp, cooldown/resources не сбрасываются; linked transfer/ticks не повторяются; primary form уникальна.
- Признаки сбоя: Heal/AP refill от смены формы, expired grant executable, новый Resolver/roll при чтении истории.
- Связь: A1.25–A1.26, A1.78–A1.80, A1.85–A1.86; 9.3.4, 11.1.2, 11.1.4.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## H. Завершение, loot и награды


### H-01 — Pending resolution → подтверждение

- Страница / роль: L: Результат; G: Управление · **G**.
- Предусловия: Закреплены end conditions; возник server candidate.
- Действия: Открыть pending_resolution; изучить допустимые outcomes; явно подтвердить либо разрешённо продолжить; повторить прежнюю команду/stale версию.
- Видимый результат: Предполагаемый итог отделён от confirmed outcome; winner берётся из candidate, не произвольного ввода.
- Механическое состояние: Нет повторного Resolver; один outcome/CAS/audit. Completion не означает session close или issued rewards.
- Признаки сбоя: GM может произвольно назначить winner, pending выдан за confirmed, повтор применяет бой.
- Связь: A1.27–A1.31, A1.68; 10.4.3, 11.1.5–11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### H-02 — Отступление, захват и возврат

- Страница / роль: B: participation actions; G: Управление · **O + G**.
- Предусловия: Подтверждённые participation policy/escape/capture contracts.
- Действия: Исполнить разрешённое surrender/escape; проверить остальных питомцев/группу; выполнить допустимый release/rejoin.
- Видимый результат: Life state, участие и закрытие хода различимы; неподдержанное изменение blocked.
- Механическое состояние: Rejoin не refill AP/quota и не открывает resolved turn; custody/обязательные эффекты сохраняются.
- Признаки сбоя: Побег создаёт новый бюджет или снимает owner obligations, captured сменяет owner без Inventory contract.
- Связь: A1.27–A1.33, A1.48; 10.4.3, 11.1.2, 11.1.5–11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### H-03 — Generation и три режима allocation

- Страница / роль: L: Добыча · **G, затем eligible O/P**.
- Предусловия: Confirmed outcome; pinned loot sources; отдельные entries gm_assign/free_claim/need_greed и allow_pass.
- Действия: G явно генерирует pool один раз; назначить gm entry; P заявляет free claim; O/P выбирают need/greed/pass; G закрывает allocation с подтверждением.
- Видимый результат: Generated → распределяется → winner/awaiting_issue; видны только разрешённые entries/свои заявки; закрытие/победитель закреплены.
- Механическое состояние: Повтор generation не новый pool; need/greed не reroll при refresh/recovery; all-pass/без winner не выдаёт предмет.
- Признаки сбоя: Скрытые contenders/rolls/counts, новый победитель при повторе, generation на GET.
- Связь: A1.34–A1.36, A1.38; 10.4.3, 11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### H-04 — Owner issue, outage и lost ACK

- Страница / роль: L: Добыча → Восстановление · **исходный разрешённый issuer/G**.
- Предусловия: Awaiting issue consumable/ammo; Inventory installed grant contract; отдельный prepared intent.
- Действия: Подтвердить issue; отдельно вызвать outage/потерю ACK. Lookup прежней операции; prepared до dispatch продолжить только сохранённой исходной командой; повторить после close/archive где контракт разрешает.
- Видимый результат: Awaiting_issue/pending_issue/issued/issue_rejected различимы; winner сохранён; новая выдача после unknown не предлагается.
- Механическое состояние: Один owner grant/receipt, прежний operation_key/hash; lookup не first dispatch; issuer guards сохранены.
- Признаки сбоя: Повторный предмет, удалённый winner/reroll, обход unsupported kind прямым INSERT.
- Связь: A1.34–A1.36, A1.60, A1.89; 6.3.2, 10.4.3, 11.1.6.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### H-05 — EXP, валюта и отдельные recipient states

- Страница / роль: L: Награды / Восстановление · **G; затем O/P/V**.
- Предусловия: Pinned each/split_equal/manual sources, eligible recipients, Balance owner schema.
- Действия: Распределить каждый разрешённый режим; для manual проверить неверную сумму/recipient. Подтвердить issue; вызвать owner version conflict/потерю ACK одного получателя; lookup прежнего key.
- Видимый результат: Minor units/scale корректны; pending/prepared/recovery_required/issued на каждого получателя. Не-GM видит ограничение без сумм/чужих IDs.
- Механическое состояние: Один exact credit/receipt на recipient; partial успехи сохранены; CS permanent sync и compensation blocked, не положительный fake credit.
- Признаки сбоя: Pending назван начислением, float округление, credit повторён, owner version/recipient подменены recovery.
- Связь: A1.37–A1.40, A1.60; 10.4.3, 11.1.6, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### H-06 — Achievement earning и связанные награды

- Страница / роль: L: Достижения; P: достижения · **G + O**.
- Предусловия: Разрешённый source в durable achievement queue, definition pin; часть hidden_until_unlocked.
- Действия: Открыть страницу без команд; G явно обработать один source; повторить его; проверить progress/unlock; отдельно проверить состояние связанной награды.
- Видимый результат: Разрешённый progress и unlock; GM review_required; unlock не означает issued reward.
- Механическое состояние: Earning один раз на source; cross-session/foreign event отказ; history/award receipts не удаляются при correction.
- Признаки сбоя: Прогресс от GET, два earning, скрытое achievement раскрыто заранее, auto-clawback.
- Связь: A1.40, A1.66; 10.4.3, 11.1.6, 11.2.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## I. Архив, профиль и статистика


### I-01 — Закрытие, reopen и archive

- Страница / роль: G: Управление; L: Recovery; A: реестр · **G**.
- Предусловия: Completed encounter и отдельно pending/held obligations.
- Действия: Запросить close, изучить blocker/debt summary; допустимо закрыть, reopen, archive отдельными подтверждёнными командами; открыть retained recovery.
- Видимый результат: Lifecycle status и категории долгов видны; пустой частичный список не означает «всё исполнено».
- Механическое состояние: Reopen не открывает completed encounter/turn и не refill ресурсы; pending issue/statistics/custody/receipts сохранены; recovery только контрактный.
- Признаки сбоя: Автовыдача/компенсация/сброс истории от close/reopen; универсальная «починить всё».
- Связь: A1.39–A1.40, A1.60, A1.68; 10.4.3, 11.1.5–11.1.6, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### I-02 — Журнал, corrections и chunk exports

- Страница / роль: H · **G, O/P/V/X раздельно**.
- Предусловия: Есть несколько страниц confirmed events, correction и reveal policy; extended allowlist отдельно.
- Действия: Фильтровать round/participant/type/category, искать разрешённый ability key; следующая страница/сброс фильтра; открыть source post и correction. Скачать JSON/CSV chunk; продолжить по X-ACS-Next-Cursor существующим API.
- Видимый результат: Пагинированная разрешённая история, source post link только при доступности; approximate помечен; current overlays отделены от immutable history.
- Механическое состояние: GET без Resolver; correction не переписывает source event. Ordinary export даже GM не становится extended; нет hidden aggregated sums.
- Признаки сбоя: Весь журнал preload, hidden IDs в filters/CSV, пустая sparse страница названа концом, UI cursor неверно переиспользован export.
- Связь: A1.62–A1.63, A1.89, A1.92; 10.4.3, 11.2.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### I-03 — Statistics sync и профиль после обновления шаблона

- Страница / роль: L: Recovery → P combat tab · **G + O + V/X**.
- Предусловия: Штатно обновлены owner-managed ATF/APUI templates/cache; completed reveal_all source и active/hidden контрольные источники.
- Действия: G выполнить explicit first statistics_sync с visibility; при ошибке — retained statistics_recover. Открыть профиль, combat tab, категории/историю/achievements, пагинацию и архивы.
- Видимый результат: Вкладка существует в установленном шаблоне; lazy/filter responses остаются внутри неё; exact totals только из разрешённых completed reveal_all источников. Нет данных — понятный текст, не придуманный ноль.
- Механическое состояние: Не второй store; один aggregate version/receipt; active/hidden source исключён целиком; GM не получает профильный secret sum автоматически.
- Признаки сбоя: Вкладка есть только в seed, eager история, двойной pet+group total, новые visibility/key при recover, pending consumer назван synced.
- Связь: A1.64–A1.66, A1.87, A1.92; 10.4.3, 11.2.1.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## J. Права, секретность, ошибки и восстановление


### J-01 — Ролевая матрица и DTO до HTML

- Страница / роль: T/B/G/L/H/P/F · **G, O, P, D, V, X по очереди**.
- Предусловия: Одинаковые SID/EID, hidden entity/ability/resource и отдельный чужой session/TID.
- Действия: Для каждой роли открыть все поверхности и Network DTO; проверить targets/disabled options/counts/errors/exports/alerts. X отдельно без native доступа. D сравнить с owner без расширения numeric rights.
- Видимый результат: Только разрешённые имена/суммы/действия; V read-only, X без session data; чужой scope недоступен даже по известному ID.
- Механическое состояние: Server policy фильтрует до HTML/JSON/CSV/AAM; роли актуальны на каждом запросе/commit; masks не меняют actor.
- Признаки сбоя: Hidden IDs/HP/AP/formulas/количество через CSS/JSON/errors; GM роль действует за чужого персонажа; delegated control даёт лишний numeric reveal.
- Связь: A1.41–A1.43, A1.53, A1.57, A1.61–A1.68, A1.72, A1.81; 11.1.1–11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-02 — GET mutation, CSRF и session scope

- Страница / роль: G/F/R/A · **G/O, затем X**.
- Предусловия: Только staging; baseline версии/ресурсов записан; сохранён легальный исходный request.
- Действия: Вручную повторить одну mutation как GET, затем POST без/с неверным CSRF; в копии формы подменить SID/TID/EID/actor чужим. Проверить native password/закрытую тему.
- Видимый результат: Безопасный отказ, никакого raw SQL; обычный permitted read по GET работает.
- Механическое состояние: Нет игровых изменений/owner side effects, commands требуют authenticated native/session scope и CSRF; диагностика может отдельно сохранить error_id.
- Признаки сбоя: Изменение состояния от URL, bypass native permissions, client role/uid/pid принят как authorization.
- Связь: A1.41, A1.60, A1.67–A1.68, A1.89–A1.90; 11.1.5–11.1.6, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-03 — Version fallback без polling

- Страница / роль: T/B/native publication · **O + G во второй вкладке**.
- Предусловия: Разрешённая сессия, own draft; Network открыт.
- Действия: Оставить вкладку без действий; затем G изменить бой/управление/цель; вернуться focus/visibility, открыть panel/Builder, preview/seal/pre-publish. Серия быстрых focus/open отдельно.
- Видимый результат: Нет постоянных запросов каждые несколько секунд; изменения помечены, confirmation снимается; цель не подменена; свежий read требуется перед новой командой.
- Механическое состояние: Tokens viewer-bound, write CAS остаётся серверным; own draft conflict не auto-restore/overwrite; один inflight на watcher, текст/actions сохраняются.
- Признаки сбоя: Бесконечный retry/poll, silent retarget или новый roll; ответ прежнего scope применён к новому. Разные panel/Builder watchers записать как отдельный performance finding, не принять за одну гарантию всей страницы.
- Связь: A1.59, A1.88–A1.89, A1.91–A1.92; 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-04 — Безопасные ошибки и error_id lookup

- Страница / роль: B/F → A: Diagnostics; G → R · **O + ACP/G**.
- Предусловия: Валидные baseline; можно вызвать validation/state/permission/dependency и контролируемый internal/recovery fault на staging.
- Действия: Вызвать каждый класс отдельно: invalid input, stale CAS, revoked control, owner unavailable, internal failure, unknown operation. Скопировать только error_id в ACP поиск; проверить scope GM recovery.
- Видимый результат: VALIDATION_ERROR/STATE_CONFLICT/PERMISSION_DENIED/DEPENDENCY_ERROR/INTERNAL_ERROR/RECOVERY_REQUIRED с понятным текстом; технические детали только authorized inspect.
- Механическое состояние: Rollback/receipt не меняются error formatting; максимум одна server diagnostic на error request best effort. При сети без ответа нет выдуманного server error_id.
- Признаки сбоя: SQL/stack/секрет/hidden target в ответе, error_id выдан за confirmed receipt, автоисправление данных.
- Связь: A1.59–A1.60, A1.67–A1.68, A1.89; 11.1.1B, 11.3.2–11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-05 — GM Recovery и границы inspect

- Страница / роль: G: Управление → recovery; R; A: inspect · **G, автор O, ACP без GM**.
- Предусловия: Есть известный незавершённый submission, retained Inventory/Balance intent и held custody.
- Действия: Открыть inspect, lookup старого результата; отдельно выполнить разрешённое решение с reason/confirmation/current version. Повторить stale CAS и не-GM. Проверить unknown PID.
- Видимый результат: Inspect и изменяющие commands разделены; pending obligations по категориям; unknown identity удерживается; ACP-only не получает GM command.
- Механическое состояние: Recovery использует прежний key/envelope; terminal receipt без повторной механики; GM не публикует за автора; нет универсального admin.recover.
- Признаки сбоя: Новый ключ/получатель/amount/PID, повтор owner effect, операция без reason/version/audit там, где контракт требует критическое решение.
- Связь: A1.32–A1.33, A1.60, A1.67–A1.68, A1.89; 4.5-R2, 10.4.3, 11.1.5–11.1.6, 11.3.3.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-06 — AAM: получатели, aggregation и durable retry

- Страница / роль: G/R: alerts_status/retry; обычная панель AAM · **O + D + G + V/X**.
- Предусловия: Controlled AAM receipt schema/types установлены; ACS notification task зарегистрирован/работает; изолированные recipients.
- Действия: Создать turn/deadline/missed/round/combat/outcome/reward/publication/GM events в разрешённых сценариях. Отозвать delegation до delivery; отключить AAM, затем восстановить; скрыть ACK после owner commit и повторить прежний outbox delivery.
- Видимый результат: Turn идёт действующему контроллеру; критические сведения владельцу по policy; summary по post/account, не pet/trace row. Outage pending/recovery, не failed combat.
- Механическое состояние: Stable key/hash/event/recipient и durable receipt/lookup: один alert либо подтверждённый skipped preference; task не запускает Clock. Delete/read alert не разрешает redelivery.
- Признаки сбоя: Дубликат при lost ACK/replay/cleanup, hidden source/target в extra/тексте, forced preference bypass, откат боя из-за AAM.
- Связь: A1.43–A1.44, A1.61, A1.88–A1.89; 11.3.1, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


### J-07 — Performance и совместимость без полного benchmark

- Страница / роль: T ordinary / panel / B / G / H / P; F versions · **G + O + администратор staging**.
- Предусловия: Один согласованный dataset; штатное read-only профилирование владельца; никаких production fault checks.
- Действия: Снять SQL count/TTFB/memory/payload для перечисленных поверхностей; versions&profile=1 только GM. Сравнить два размера разрешённого состава, повторное раскрытие/resize и Network initiators; проверить один AdvancedEditor и соседние ATF providers.
- Видимый результат: Contextual assets без дублей, нет eager всех вкладок/KB/equipment/history; изолированные CSS; существующие nav/postbit/meta-line работают.
- Механическое состояние: VersionQuery максимум 6 собственных SELECT, native helpers считаются отдельно; panel resources batch. Фиксировать реальные дополнительные audience/interactive reads и duplicate preflights, не объявлять всю систему constant-query.
- Признаки сбоя: Линейный SQL без объяснения, дубль mutation, повтор editor init, asset denied/404; превышение не маскируется synthetic PASS.
- Связь: A1.54–A1.55, A1.87–A1.88, A1.91–A1.92; 11.1.1B, 11.2.1, 11.3.2.
- Итог: [ ] PASS · [ ] FAIL · [ ] BLOCKED. Проверяющий / дата: ___
- Фактическое состояние / замечания / defect ID: ___
- Evidence / скриншоты / до→после: ___


## K. Версия политики, намерения и события

Сценарии ожидают установленной приёмки владельцем. Применяются существующие предусловия публикации и ограничения на production.

| Сценарий | Действие и ожидаемое доказательство |
|---|---|
| K-01 Политика | Сопоставить новую сессию с активным историческим боем и HP-only снимком. Проверить явный legacy pin, Draft, Seal, итоговую квитанцию, сохранение групповых AP и действие прежнего конфигурационного снимка после изменения глобальных defaults. В контексте с неизвестной явной версией проверить отказ записи и доступность подтверждённой истории по ACL. |
| K-02 Подготовка и цена | Сравнить виртуальный предпросмотр, устаревшую ревизию, недопустимое действие и допустимую неудачу. Проверить, что ресурсы и подтверждённые события изменяются только на действующей границе. При наличии инструмента проверка наличия не расходует экземпляр. |
| K-03 Повтор и конкуренция | Дважды и конкурентно подтвердить прежний Seal, повторить HTTP при потере ACK, затем предъявить несовместимое тело с прежним ключом. Проверить один PID, одно подтверждение и один расход владельца, отсутствие нового броска. |
| K-04 Восстановление | Проверить сбой до записи, потерю ответа после владельческого подтверждения, неизвестную квитанцию и неизвестный PID. Сверить исходную операцию, lookup, CAS и quarantine. Действующие Inventory receipts и замороженная история сохраняются. |
| K-05 Аудитория | Проверить выдачу GM-only метаданных в архиве как GM, участник и чужой пользователь. Проверить запрос к недоступному нативному посту, отозванный доступ и отсутствие закрытых DTO в HTTP. Public, personal/group и закрытые проверки проверяются с их потребителями CHK-03 и ACT-02. |
| K-06 Регрессии | Пройти существующий Builder, обычный и отложенный Seal, Inventory, Recovery и исторический бой. Сверить прежние расчёты, пороги и publication gate. Проверка EP зависит от R3-02.4. |

## L. Ревизии правил эпизода

Ожидают установленной приёмки владельцем в разрешённом контуре.

| Сценарий | Действие и ожидаемое доказательство |
|---|---|
| L-01 Создание и закрепление | Создать новый encounter; одновременно начать подготовку. Сверить единый снимок политики/конфигурации и исходные акты. Изменить глобальные defaults и редакционное поле KB. Активное правило и действующий Seal сохраняются. |
| L-02 Внешние и игровые источники | Сравнить изменённую внешнюю сборку с действующим эпизодом. Изменить экипировку через действующую операцию и затем отозвать доступ к предмету. Проверить текущий owner proof, поздний новый допуск и возврат прежнего участника. CMP-02/SPEC-03 нужны для дополнительных источников развития. |
| L-03 ACL и границы | Запросить сравнение как владелец, GM, обычный игрок и GM другой сессии. Проверить подготовку, незавершённый ход и терминальные границы. Проверить отказ при Seal, неизвестном PID или владельческой операции в recovery. Предпросмотр не меняет HP/AP/EP. |
| L-04 Идемпотентность миграции | Утвердить совместимый источник после границы ходов, дважды отправить тот же запрос, изменить payload прежнего ключа и подтвердить две конкурирующие заявки. Проверить одну новую ревизию и одно событие, сохранённые снимки предыдущей ревизии. |
| L-05 Draft, Seal и Recovery | Проверить чужой и собственный Draft, сохранённую прозу и явную повторную проверку устаревших действий. Сравнить байты исторического Seal, хеш и результат Recovery по исходному снимку. Скрыть требуемый пин и проверить диагностику и отсутствие повторного броска. |
| L-06 Регрессии | Проверить активный legacy-бой, старый HP-only снимок, неизвестную политику, заблокированную R3, публикационный gate, архив и прежние квитанции. |

## M. Небоевые проверки

Сценарии ожидают установленной приёмки и разрешённого потребителя предпросмотра.

| Сценарий | Действие и ожидаемое доказательство |
|---|---|
| M-01 Типы и допуск | Сверить допустимое и заблокированное гарантированное действие, проверку требований, вероятностную проверку и неизвестный тип. Невыполненное требование, состояние или отсутствие инструмента не дают вероятности. |
| M-02 Компетенции | Сверить разрешённый нулевой ранг, неизученное профессиональное действие, недостаточный и допустимый ранг. Сравнить несколько источников и эффективный бонус без повышения изученного ранга. Проверить доступную проекцию CMP-02 и отсутствующий пин. |
| M-03 Формула | Сверить все ячейки нормативной матрицы 5×6, равенство, разницу в 25, минимальные 5%, максимальные 95%, дробные и некорректные входы. |
| M-04 Диапазоны | Сверить 5, 19.5, 20, 39.5, 40, 59.5, 60, 79.5, 80 и 95. Проверить корректную пользовательскую конфигурацию, пропуск, пересечение, нестрогий порядок и отсутствующую локализацию. |
| M-05 Степени | Сверить базовые степени и дополнительные пороги каждой ветви, точную границу успеха, конфликт ключей и порогов. Убедиться, что все степени классифицируют один квантиль. Установленная попытка с одним броском зависит от CHK-02. |
| M-06 Источники и ACL | Сравнить закреплённый эпизод с внешним листом после изменения компетенции. Проверить неизвестную политику, устаревший пин, обычную и GM-проекции, недоступность чужой проверки и скрытых параметров. Сравнить игровое состояние до и после чтения. Сверить действующие боевые формулы и publication gate. |

## Сводка и передача дефектов

| Раздел | PASS | FAIL | BLOCKED | Не выполнено | Evidence / ответственный |
| --- | --- | --- | --- | --- | --- |
| A / A-R2 (отдельный обязательный gate) | ___ | ___ | ___ | ___ | ___ |
| B / C | ___ | ___ | ___ | ___ | ___ |
| D / E / F / G | ___ | ___ | ___ | ___ | ___ |
| H / I / J | ___ | ___ | ___ | ___ | ___ |

Для каждого FAIL/BLOCKED: scenario ID, deployed SHA, роль и страница, шаг воспроизведения, ожидаемое/фактическое, error_id/прежний operation key (в закрытом evidence), версии до→после, ссылка на безопасный скриншот, блокирует ли публикацию, отдельная задача исправления. Не удалять pending intents/receipts ради повторного прогона; новый независимый тестовый бой создавать только после установления результата прежнего.

Решение владельца: ___; ограничения owner contracts/KB subset: ___; R2 publication acceptance: ___; production capability **остаётся false**: ___. Следующий шаг — ручная проверка и отдельные исправления/стилизация по утверждённому макету. Этап 12 этим документом не начинается.

## ACS-GAMEPLAY-CORE-01

Установленная приёмка отложена. Для сценариев с неподключённой возможностью проверить диагностируемый отказ. Поддерживаемые пути описаны в [дорожной карте расширения](ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-01).

| Область | Сценарии |
| --- | --- |
| AP | Два персонажа одной группы, базовая настройка GM, одна выдача на раунд. Подтвердить расход одного, затем паузу, повторный вход, пропуск и дубль команды. На новом раунде остаток не переносится. Проверить прежний групповой бюджет в legacy. |
| EP | Проверить подтверждённый ноль, исторический HP-only снимок и недоступный источник. Израсходовать часть пула и подтвердить остаток в следующем столкновении. Проверить недостаток EP, промах, повтор и recovery. |
| Экипировка | Подтвердить один активный слот оружия, раздельные кольца и отсутствие вклада из сумки. Снизить максимум 150 до 80 при остатке 100, затем вернуть максимум 150. Проверить, что остаток остаётся 80 и история Seal сохраняется. |
| Действия и проверки | Проверить все категории KB, локальный и глобальный источник, ревизию шаблона, посторонний эпизод и неизвестный тип. Сопоставить гарантированную, обязательную и вероятностную проверку. Дубль POST возвращает тот же результат. Для новой попытки проверить изменившиеся условия, подтверждение GM и явный лимит определения. |
| Аудитория | Просмотреть проверку от четырёх ролей. Сравнить личную, групповую, публичную и мастерскую истории. Проверить HTTP, общий журнал и подсказки на утечку цели и результата скрытого поиска. |
| Последствия | Проверить упорядоченные эффекты выбранной степени, лечение, восстановление EP, расход предмета с квитанцией, обязательный инструмент без расхода и раскрытие в своей области. Проверить отказ до броска для недоступного Balance debit/refund и иных неподключённых возможностей. |
| Совместимость | Проверить незавершённый legacy-бой, старый Seal, архив и установку миграций с имеющимся префиксом. Убедиться, что автоматическая активация R3 и допуск к публикации по-прежнему закрыты. |

## ACS-GAMEPLAY-CORE-02

| Новый сценарий | Установленная проверка | Статус |
| --- | --- | --- |
| Обязательства до первого раунда | Подготовить действия двух участников одной группы, проверить отдельные остатки AP, отмену до фиксации и перенос в первый раунд после повторной попытки. | NOT_VERIFIED |
| Квота расходников | Применить пять предметов двумя участниками одной группы, включая применение при полном HP. Проверить отказ шестого, отдельный бюджет другой группы, следующий раунд и тот же ключ после потери ответа. | NOT_VERIFIED |
| Общий EP призыва и AP питомца | Сверить подготовленный и причинный расход EP зависимого призыва с остатком владельца. При наличии capability питомца проверить 1 AP в первом доступном раунде, повторный вход и отказ без подтверждённого резерва. | NOT_VERIFIED |
| Экипировка и потеря доступа | Сменить оружие в бою и свободно, затем проверить передачу, возврат и потерю доступа. Сверить источник и версию комплекта, уменьшение остатка при снижении максимума, сохранение остатка при росте и отказ при неподтверждённом custody. | NOT_VERIFIED |
| Balance и несколько владельцев | Списать по закреплённому намерению, провести параллельное списание, частичный возврат и повтор возврата, проверить lookup с верным и неверным proof. Совместить расход Inventory, локальный эффект и Balance. При потере ответа повторить с тем же ключом и проверить единый результат. | NOT_VERIFIED |
| Небоевой Seal | Проверить один неизменный бросок при повторе и отсутствие расхода, игрового времени и публикации на этапе Seal. | NOT_VERIFIED |
| Небоевая публикация, редактирование и Recovery | После подключения Gateway проверить точное соответствие Seal и текста, однократные стоимость/Clock/эффекты, отсутствие новой механики при редактировании поста и восстановление по авторитетному pid. До подключения проверить отказ публикации. | NOT_VERIFIED |
| Проверка вне сессии | Проверить свой и чужой лист, разрешённую тему, закрытый форум, наличие сессии, отдельные немедленное и GM-подтверждение, повтор ключа и попытку расхода. | NOT_VERIFIED |
| Групповая проверка | После изменения состава и утраты допуска проверить отказ бывшему участнику, исключение временного overlay и отсутствие скрытых деталей в общей истории. | NOT_VERIFIED |
| Выдача, объект, прогресс и статус | После подключения владельцев проверить допустимый KB-предмет, версию объекта, закреплённый переход прогресса и поддерживаемый статус. При недоступной capability проверить отказ до случайной выборки. | NOT_VERIFIED |

## ACS-GAMEPLAY-CORE-03

Повтор запроса во всех сценариях выполняется с исходным ключом. Все строки имеют статус NOT_VERIFIED.

| ID | Роль и условия | Действие и ожидаемый результат | Статус |
| --- | --- | --- | --- |
| GC03-UAT-01 | Игрок, действующий персонаж в подготовке | Создать Seal вероятностного действия и повторить запрос. Текст, пин и выборка сохраняются, ресурсы остаются прежними. | NOT_VERIFIED |
| GC03-UAT-02 | Автор Seal внутри сессии, доступ к нативному ответу | Подготовить и отправить ответ. Один подтверждённый PID, одна квитанция и одно событие в журнале. | NOT_VERIFIED |
| GC03-UAT-03 | Владелец листа, разрешённая тема без сессии | Провести Preview, Seal и публикацию. Проверить запись результата и квитанцию по PID при пустом session_id. | NOT_VERIFIED |
| GC03-UAT-04 | Автор зарегистрированной отправки | Отправить ту же форму дважды. Обе проверки статуса возвращают исходную квитанцию; PID и расходы единственные. | NOT_VERIFIED |
| GC03-UAT-05 | Автор и модератор, подтверждённый результат | Исправить текст, скрыть, восстановить и удалить пост по доступным нативным маршрутам. Исходная квитанция сохраняется без повторных расходов или автоматического возврата. | NOT_VERIFIED |
| GC03-UAT-06 | Автор и GM, пост подтверждён, ответ потерян | Восстановить по прежнему submission и доказанному PID. Для неподтверждённого PID оставить блокировку. | NOT_VERIFIED |
| GC03-UAT-07 | Автор, изменён закреплённый ресурс, разрешение или версия | Подтверждение устаревшего Seal отклоняется. При уже созданном посте операция уходит в Recovery без повторного броска. | NOT_VERIFIED |
| GC03-UAT-08 | Владельцы разных листов, разрешённая тема | Подставить чужой лист, исполнителя или PID. Доступ отклонён; состояние и видимые данные владельца сохраняются. | NOT_VERIFIED |
| GC03-UAT-09 | Игрок, собственный лист вне сессии | Выполнить немедленную проверку в каждом из трёх классов. Только вероятностная проверка сохраняет выборку. | NOT_VERIFIED |
| GC03-UAT-10 | Настроенный GM с подтверждённой нативной модерацией | Подтвердить внешний GM-запрос, повторить обычным игроком. GM получает разрешённый результат, игрок — отказ. | NOT_VERIFIED |
| GC03-UAT-11 | Игрок, недостаток Inventory или Balance | Проверка недоступна, без расхода и игрового эффекта. Повторить после законного изменения условий. | NOT_VERIFIED |
| GC03-UAT-12 | Владелец листа, разрешённый KB-грант | Подтвердить степень с выдачей расходника или боеприпасов. Сверить причину, количество, журнал владельца и квитанцию. | NOT_VERIFIED |
| GC03-UAT-13 | Автор выдачи, потерян ответ | Повторить исходный ключ и сверить результат с владельческой квитанцией. Количество увеличилось один раз. | NOT_VERIFIED |
| GC03-UAT-14 | Игрок, предмет и токены принадлежат ему | Подтвердить совместный расход, затем повторить при отказе одного владельца. Зафиксирован либо весь набор, либо ни один расход. | NOT_VERIFIED |
| GC03-UAT-15 | GM, видимый объект и разрешённый переход в подготовке | Активировать или деактивировать объект. Проверить CAS версии, причинное событие и отказ по устаревшей версии. | NOT_VERIFIED |
| GC03-UAT-16 | Игрок, закреплённый поддерживаемый положительный статус | Применить статус к себе, сверить закреплённые параметры и длительность Clock. Повтор ответа сохраняет тот же экземпляр. | NOT_VERIFIED |
| GC03-UAT-17 | GM, существующая цель | Путь прогресса ожидает утверждённого соответствия степени проверки переходу цели. Текущее ожидаемое поведение — отказ до Seal. | NOT_VERIFIED |
| GC03-UAT-18 | Игрок и GM, подготовка | Выбрать себя, разрешённого участника и объект. Повторить с недоступной и устаревшей целью. Форсированная подмена отклоняется. | NOT_VERIFIED |
| GC03-UAT-19 | GM, опубликованный шаблон KB | Просмотреть шаблон, подтвердить отдельно, затем повторить после смены версии. Устаревший fingerprint отклоняется. | NOT_VERIFIED |
| GC03-UAT-20 | GM, два участника R3 с обязательствами | Запустить засаду и повторить итоговый ключ. Первый раунд создаётся один раз с отдельным остатком AP каждого участника. | NOT_VERIFIED |
| GC03-UAT-21 | GM, несколько подготовок на одном пуле EP | Проверить on_prepare/on_trigger, промах, совокупный недостаток и повтор. Списания происходят на заданных границах без дублей. | NOT_VERIFIED |
| GC03-UAT-22 | GM custody и владелец оружия | Конфисковать, назначить, разрешить использование, отозвать и вернуть. Независимая потеря владельческого доступа закрывает устаревший комплект. | NOT_VERIFIED |
| GC03-UAT-23 | Игрок с EP, подтверждённый комплект | Снизить и поднять максимум сменой экипировки или custody. При росте текущий EP сохраняется, при снижении ограничивается новым максимумом. | NOT_VERIFIED |
| GC03-UAT-24 | Участники одной и разных групп | Использовать пять расходников за раунд и попытаться применить шестой. Сверить отдельный лимит второй группы и обновление в новом раунде. | NOT_VERIFIED |
| GC03-UAT-25 | Игрок, закреплённый R3-эликсир и общий пул | Использовать эликсир у максимума и при достаточном дефиците. Один предмет расходуется, пул восстанавливается максимум на 30, оплаты AP нет. | NOT_VERIFIED |
| GC03-UAT-26 | Автор, сторонний игрок, группа и GM | Пройти скрытую проверку. Сравнить Builder, историю, пост, ошибки и Recovery. Видна только разрешённая информация аудитории. | NOT_VERIFIED |
| GC03-UAT-27 | GM, группа с назначенным исполнителем | Изменить состав и отозвать контроль после Seal. Новый состав не получает закрытую историю по устаревшему разрешению. | NOT_VERIFIED |
| GC03-UAT-28 | Владелец профиля с талантами | Открыть Таланты в профиле. Показаны названия, описания и доступные эффекты владельца. | NOT_VERIFIED |
| GC03-UAT-29 | Другой пользователь, публичный и закрытый профиль | Открыть разрешённый раздел и повторить при закрытом Inventory. Закрытые записи отсутствуют. | NOT_VERIFIED |
| GC03-UAT-30 | Владелец Inventory, форум в подкаталоге | Открыть Способности → Владение талантами и выбрать запись. Фильтрация, поиск и пагинация сохраняют владельца и тип фрагмента. | NOT_VERIFIED |
| GC03-UAT-31 | Другой пользователь без права Inventory | Открыть прямую ссылку и подменить uid в запросе. Данные и управляющие операции недоступны. | NOT_VERIFIED |
| GC03-UAT-32 | Владелец CharacterSheets | Открыть вкладку Таланты, проверить подробности и действующие условия установки. Модальные маршруты Inventory не меняют вкладку. | NOT_VERIFIED |
| GC03-UAT-33 | Игрок, запись удалена или аддон выключен | Открыть маршрут и получить локализованное состояние недоступности. Ответ неправильного типа не подставляется содержимым. | NOT_VERIFIED |
| GC03-UAT-34 | Игрок, узкое окно | Открыть, закрыть и повторно открыть модальное окно. Повторная загрузка не дублирует обработчики, фокус возвращается. | NOT_VERIFIED |
| GC03-UAT-35 | Администратор изолированной копии с 032 | Штатно обновить схему 033 с текущим префиксом, возобновить прерванный ALTER и сверить старые идентификаторы, индексы, Seal и очереди. | NOT_VERIFIED |
| GC03-UAT-36 | Автор legacy-хода и модератор | Опубликовать старый боевой Seal и выполнить Recovery. Уникальность turn и все предыдущие квитанции сохраняются. | NOT_VERIFIED |
| GC03-UAT-37 | Администратор, конфигурация production | Проверить, что R3 runtime и публикация остаются закрыты действующими условиями допуска. Никакого изменения production данных. | NOT_VERIFIED |

## ACS-CHARACTER-DEVELOPMENT-01

Установленная приёмка выполняется владельцем. После мутации повторить тот же ключ запроса и сверить количество операций и итоговое состояние. Для отклоняемых запросов проверить отсутствие новой записи владельца, списания и побочного эффекта. [Контракты и ограничения](ACS_EXTENSION_ROADMAP.md#acs-character-development-01--развитие-персонажей).


Игрок и сотрудник, принятый ARPG-лист с действующими пинами. Сверить историю CWF, первоначальную дату и сохранённый снимок.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-SPEC-01 | Создание заявки на допустимую смену специализации. | NOT_VERIFIED |
| CD-UAT-SPEC-02 | Предпросмотр приобретаемых и теряемых преимуществ. | NOT_VERIFIED |
| CD-UAT-SPEC-03 | Отклонение заявки без изменения персонажа. | NOT_VERIFIED |
| CD-UAT-SPEC-04 | Принятие заявки с сохранением исходной анкеты. | NOT_VERIFIED |
| CD-UAT-SPEC-05 | Повторное подтверждение без дублирования ревизии. | NOT_VERIFIED |
| CD-UAT-SPEC-06 | Устаревший предпросмотр и конкурирующее изменение. | NOT_VERIFIED |
| CD-UAT-SPEC-07 | Потеря источника компетенции и сохранение независимых источников. | NOT_VERIFIED |
| CD-UAT-SPEC-08 | Проверка нового и уже закреплённого игрового эпизода. | NOT_VERIFIED |

Игрок и сотрудник, настроенные цены и владельческое хранилище. Сверить текущий ранг, строку заказа, квитанцию Balance и исходную квоту.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-CMP-01 | Приобретение неизученной компетенции. | NOT_VERIFIED |
| CD-UAT-CMP-02 | Последовательное повышение ранг за рангом. | NOT_VERIFIED |
| CD-UAT-CMP-03 | Отказ при недостаточном количестве токенов. | NOT_VERIFIED |
| CD-UAT-CMP-04 | Отказ при превышении максимального ранга. | NOT_VERIFIED |
| CD-UAT-CMP-05 | Повтор покупки без повторного списания. | NOT_VERIFIED |
| CD-UAT-CMP-06 | Конкурирующая покупка одного повышения. | NOT_VERIFIED |
| CD-UAT-CMP-07 | Подтверждённое обучение. Нет поставщика подтверждённого результата обучения. | BLOCKED |
| CD-UAT-CMP-08 | Подтверждённое сюжетное развитие. Нет владельческого события сюжетной выдачи компетенции. | BLOCKED |
| CD-UAT-CMP-09 | Награда за достижение через соответствующего владельца. ACS Achievement и Reward не выдают изученный ранг через подтверждённую операцию. | BLOCKED |
| CD-UAT-CMP-10 | Авторизованная GM-выдача. | NOT_VERIFIED |
| CD-UAT-CMP-11 | Отказ при отсутствии необходимых полномочий. | NOT_VERIFIED |
| CD-UAT-CMP-12 | Максимальный ранг из нескольких источников. | NOT_VERIFIED |
| CD-UAT-CMP-13 | Потеря одного рангового источника. | NOT_VERIFIED |
| CD-UAT-CMP-14 | Различие learned_rank и effective competence. | NOT_VERIFIED |
| CD-UAT-CMP-15 | Сохранение использованной стартовой квоты. | NOT_VERIFIED |
| CD-UAT-CMP-16 | Legacy-персонаж без повторного создания анкеты. | NOT_VERIFIED |

Игрок, тестовые определения KB и Inventory. Сверить приобретённый и допустимый ранг, запись Inventory и результат выбора.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-TLN-01 | Покупка одноразового таланта. | NOT_VERIFIED |
| CD-UAT-TLN-02 | Покупка многорангового таланта. | NOT_VERIFIED |
| CD-UAT-TLN-03 | Последовательное повышение ранга. | NOT_VERIFIED |
| CD-UAT-TLN-04 | Отказ при превышении максимального ранга. | NOT_VERIFIED |
| CD-UAT-TLN-05 | Требования расы, класса и уровня. | NOT_VERIFIED |
| CD-UAT-TLN-06 | Требование изученного ранга компетенции. | NOT_VERIFIED |
| CD-UAT-TLN-07 | Prerequisite на владение. | NOT_VERIFIED |
| CD-UAT-TLN-08 | Prerequisite на активное использование. | NOT_VERIFIED |
| CD-UAT-TLN-09 | Взаимоисключающие таланты. | NOT_VERIFIED |
| CD-UAT-TLN-10 | Некорректная циклическая зависимость. | NOT_VERIFIED |
| CD-UAT-TLN-11 | Ветви дерева и состояния доступности. | NOT_VERIFIED |
| CD-UAT-TLN-12 | Сохранение legacy-приобретения. | NOT_VERIFIED |

Владелец листа, пустые и занятые слоты, участник активного столкновения. Сверить назначения по результату запроса и контрольный отказ.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-SLOT-01 | Активация приобретённого таланта. | NOT_VERIFIED |
| CD-UAT-SLOT-02 | Отказ при отсутствии свободного слота. | NOT_VERIFIED |
| CD-UAT-SLOT-03 | Разрешённая замена таланта. | NOT_VERIFIED |
| CD-UAT-SLOT-04 | Отказ при попытке замены в активном бою. | NOT_VERIFIED |
| CD-UAT-SLOT-05 | Обход ограничения прямым HTTP-запросом. | NOT_VERIFIED |
| CD-UAT-SLOT-06 | Разрешённый сброс. | NOT_VERIFIED |
| CD-UAT-SLOT-07 | Возврат согласно подтверждённой политике. Требуются утверждённая политика возврата и подтверждённый отзыв приобретения. | BLOCKED |
| CD-UAT-SLOT-08 | Повтор возврата. Требуется владелец отзыва и возврата по исходному дебету. | BLOCKED |
| CD-UAT-SLOT-09 | Отказ в возврате за бесплатный источник. Проверка источника относится к операции возврата, которая пока недоступна. | BLOCKED |
| CD-UAT-SLOT-10 | Неудачная замена с сохранением старого состояния. | NOT_VERIFIED |

Игрок и GM, версии KB и отдельный новый эпизод. Сверить происхождение эффекта в снимке, Builder, применении и истории.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-MECH-01 | Пассивный модификатор. | NOT_VERIFIED |
| CD-UAT-MECH-02 | Условный бонус. Нет доказанного адаптера фактов для контекстных условий таланта. | BLOCKED |
| CD-UAT-MECH-03 | Активная способность. | NOT_VERIFIED |
| CD-UAT-MECH-04 | Поддерживаемое право реакции. Не подключено правило выдачи талантом права ReactionService. | BLOCKED |
| CD-UAT-MECH-05 | Изменение разрешённой стоимости. Не подключён типизированный талантный модификатор стоимости действия. | BLOCKED |
| CD-UAT-MECH-06 | Поддерживаемый иммунитет. | NOT_VERIFIED |
| CD-UAT-MECH-07 | Сопротивление. | NOT_VERIFIED |
| CD-UAT-MECH-08 | Сюжетное или социальное право. Нет потребителя индивидуального сюжетного права из таланта. | BLOCKED |
| CD-UAT-MECH-09 | Недоступный будущий пространственный механизм. | NOT_VERIFIED |
| CD-UAT-MECH-10 | Применение существующих правил накопления. | NOT_VERIFIED |
| CD-UAT-MECH-11 | Отсутствие эффекта неактивного таланта. | NOT_VERIFIED |
| CD-UAT-MECH-12 | Неизменность исторического Seal. | NOT_VERIFIED |

Игрок, назначенный талант и подтверждённый prerequisite. Сверить слот, квитанцию владения и повторную проекцию при потере и восстановлении.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-REQ-01 | Потеря требования после смены специализации. | NOT_VERIFIED |
| CD-UAT-REQ-02 | Потеря необходимого ранга компетенции. | NOT_VERIFIED |
| CD-UAT-REQ-03 | Деактивация требуемого предшественника. | NOT_VERIFIED |
| CD-UAT-REQ-04 | Сохранение приобретённого таланта. | NOT_VERIFIED |
| CD-UAT-REQ-05 | Сохранение занятого слота. | NOT_VERIFIED |
| CD-UAT-REQ-06 | Блокировка механических эффектов и действий. | NOT_VERIFIED |
| CD-UAT-REQ-07 | Восстановление требования. | NOT_VERIFIED |
| CD-UAT-REQ-08 | Восстановление функциональности. | NOT_VERIFIED |
| CD-UAT-REQ-09 | Попытка обхода лимита слотов через потерю требований. | NOT_VERIFIED |
| CD-UAT-REQ-10 | Недоступность владельца требования. | NOT_VERIFIED |

Игрок, посторонний пользователь, сотрудник и администратор на установленной копии. Сверить ACL, версии схем и прежние данные.

| Сценарий | Проверка и ожидаемый результат | Статус |
|---|---|---|
| CD-UAT-INT-01 | Сохранение исходных анкет и исторических ревизий. | NOT_VERIFIED |
| CD-UAT-INT-02 | Корректность отображения CharacterSheets. | NOT_VERIFIED |
| CD-UAT-INT-03 | Работа модального окна сведений о таланте. | NOT_VERIFIED |
| CD-UAT-INT-04 | Отображение приобретения в Inventory. | NOT_VERIFIED |
| CD-UAT-INT-05 | Корректный доступ собственного и чужого персонажа. | NOT_VERIFIED |
| CD-UAT-INT-06 | Повторное включение аддона. | NOT_VERIFIED |
| CD-UAT-INT-07 | Штатное обновление существующей схемы. | NOT_VERIFIED |
| CD-UAT-INT-08 | Сохранение production gates ACS/R3. | NOT_VERIFIED |
| CD-UAT-INT-09 | Регрессия существующего дерева талантов. | NOT_VERIFIED |
| CD-UAT-INT-10 | Регрессия обычной и пошаговой анкеты. | NOT_VERIFIED |

## ACS-CYBERNETICS-01

Установленная приёмка NOT_VERIFIED. Статусы BLOCKED указывают отсутствующие технические зависимости. Цены, определения и права для этих сценариев вводит владелец в рамках отложенной приёмки.

### Каталог и покупка · IMP-01

Владелец каталога (К), игрок-владелец (И), покупатель или получатель (П). Подготовить доступный Shop, токены, разные определения и опубликованные предложения. Для покупки сверить ключ заказа, цену, журнал Balance и `shop_delivery`; повтор той же команды должен вернуть первоначальный результат.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-01 | К · Право редактировать `arpg_item` | Сохранить `rules.implant`, затем открыть карточку | Доступно валидное определение с версией и стабильным ключом. Повторное чтение сохраняет версию. | NOT_VERIFIED |
| CYB-UAT-02 | К · Восемь разрешённых ключей | Добавить нейронное, сенсорное, орган, подкожное, конечность, энергетическое, интерфейсное и биомодификацию, открыть каждый фильтр Shop | Все категории проходят одну схему, фильтры показывают соответствующие предложения. Каждое сохранение относится к своему ключу. | NOT_VERIFIED |
| CYB-UAT-03 | И · Разрешённое предложение и достаточный баланс | Подтвердить покупку | Один предмет qty=1, одна квитанция Inventory и фактическое списание. | NOT_VERIFIED |
| CYB-UAT-04 | И · Цена выше баланса | Подтвердить заказ и повторить после ошибки | Заказ отклонён, баланс, предметы и квитанции доставки без изменений. | NOT_VERIFIED |
| CYB-UAT-05 | И · Успешная покупка | Повторить checkout с тем же ключом | Переиспользуется завершённый заказ. Повторных списания, доставки и decrement stock нет. | NOT_VERIFIED |
| CYB-UAT-06 | И · Предмет в сумке | Обновить лист и ACS до установки | Нет записи установки и её квитанции, вкладов свойств, способностей и нагрузки. | NOT_VERIFIED |
| CYB-UAT-07 | И и П · `trade=true`, экземпляр отсоединён | Отдельно передать и продать изделие штатными путями | Штатная Inventory-операция и оплата по её контракту. Повтор команды не создаёт копию. | NOT_VERIFIED |
| CYB-UAT-08 | И · Установленный доступный предмет | Попытаться продать и передать из Inventory | Отказ владельца. Состояние, предмет, токены и квитанции без изменений. | NOT_VERIFIED |

### Анатомия и процедуры · IMP-02

К — редактор KB, И — игрок-владелец. Для операций подготовить соответствующий медицинский или технический `action_def`, принятый лист и владельческий предмет. Успех сверять с ACS command и `grant_sources` (`source_system=implant`), отказ сверять с неизменной установкой и расходами. Повторять исходный operation key.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-09 | К и И · Базовое определение Origin | Открыть принятый лист с шаблоном | Показаны области и емкости, чтение не меняет Origin или Inventory. | NOT_VERIFIED |
| CYB-UAT-10 | К и И · Наследник с новой и удалённой позицией | Сравнить оба принятых листа | Унаследованные позиции и исключения соответствуют закреплённым версиям. | NOT_VERIFIED |
| CYB-UAT-11 | И · Race-исключение | Запросить установку в запрещённой анатомии | Сервер исключает позицию; подтверждение и квитанция недоступны. | NOT_VERIFIED |
| CYB-UAT-12 | И · Категория не подходит позиции | Подменить параметр позиции | Отклонение при предпросмотре и исполнении, слот неизменен. | NOT_VERIFIED |
| CYB-UAT-13 | И · Частично занятая позиция | Подтвердить изделие больше свободной вместимости | Отказ, текущие изделия и расходы сохранены. | NOT_VERIFIED |
| CYB-UAT-14 | И · Квалификация, инструмент и доступный слот | Выбрать экземпляр, подтвердить успех | Одна установка, активность и исправность зафиксированы, расходы подтверждены один раз. | NOT_VERIFIED |
| CYB-UAT-15 | К и И · NPC-исполнитель | Выполнить медицинскую процедуру NPC | Контракт action_def допускает проверку персонажа; авторизованного NPC-исполнителя для процедуры нет. | BLOCKED |
| CYB-UAT-16 | И · learned_rank ниже квалификации | Попытаться подтвердить действие с высоким эффективным значением | Не выполнено требование ранга. Нет записи установки или расхода. | NOT_VERIFIED |
| CYB-UAT-17 | И · Инструмента нет | Подтвердить действие с обязательным инструментом | Проверка отвергнута согласно action_def, без выдачи или изменения установки. | NOT_VERIFIED |
| CYB-UAT-18 | Исполнитель · Другой игрок владеет листом | Подставить чужой лист без согласия | Сервер отклоняет цель. Положительный межпользовательский сценарий требует долговечного согласия пациента. | NOT_VERIFIED |
| CYB-UAT-19 | И · Допустимое действие с неудачной степенью | Подтвердить проверку | Нет квитанции установки. Обычная квитанция проверки и расходы следуют определениям outcome. | NOT_VERIFIED |
| CYB-UAT-20 | И · Процедура подтверждена | Повторить исходную команду | Одна квитанция процедуры и одна запись состояния, исходный outcome сохранён. | NOT_VERIFIED |
| CYB-UAT-21 | И · Два допустимых намерения и один остаток слота | Подтвердить одновременно | Одна процедура занимает оставшийся объём, вторая отклоняется как устаревшая или несовместимая. | NOT_VERIFIED |
| CYB-UAT-22 | И · Активный установленный экземпляр | Подтвердить отключение | Сохраняются позиция и исправность, меняются активность и вклады. | NOT_VERIFIED |
| CYB-UAT-23 | И · Отключённый исправный экземпляр | Подтвердить включение | Восстанавливаются активные вклады согласно размеру нагрузки. | NOT_VERIFIED |
| CYB-UAT-24 | И · Установленный экземпляр | Подтвердить удаление | Установка исчезает, прежний Inventory ID остаётся у владельца. | NOT_VERIFIED |
| CYB-UAT-25 | И · Удаление завершено | Повторить его operation key | Сохранена первая квитанция, предмет не дублирован. | NOT_VERIFIED |
| CYB-UAT-26 | И · Активная боевая сцена с защищённым листом | Попытаться подтвердить процедуру | Ограничитель смены состава не допускает изменение; старый snapshot сохранён. | NOT_VERIFIED |

### Компетенции и свойства · IMP-03

И — владелец листа, Г — уполномоченный GM. Открыть один принятый лист с известной компетенцией и соответствующими закреплёнными определениями. Операции просмотра сверять с неизменным Inventory, без квитанций изменения. Для переключения использовать квитанцию процедуры.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-27 | И и Г · Изученная компетенция | Сравнить закреплённую проверку до и после установки | Эффективное значение увеличивается один раз с источником импланта. | NOT_VERIFIED |
| CYB-UAT-28 | И · Неизученная компетенция | Установить изделие с соответствующим бонусом | Имплант не выдаёт компетенцию; повтор расчёта сохраняет её отсутствие. | NOT_VERIFIED |
| CYB-UAT-29 | И и Г · Исходный ранг известен | Сверить learned_rank после установки | Ранг и владельческий источник прежние; меняется эффективное значение. | NOT_VERIFIED |
| CYB-UAT-30 | И · Эффективное значение достигает порога без ранга | Запросить развитие с rank prerequisite | Требование не выполнено, без приобретения или нового ранга. | NOT_VERIFIED |
| CYB-UAT-31 | И · Имплант с типизированным модификатором | Сравнить два снимка для одного и того же листа | У активного исправного изделия виден одноразовый вклад и его provenance. | NOT_VERIFIED |
| CYB-UAT-32 | И · Закреплённый `grants` способности | Зарегистрировать лист с активным изделием | Поддерживаемая способность доступна по существующему resolver с версией. | NOT_VERIFIED |
| CYB-UAT-33 | И и Г · Поддерживаемое сопротивление либо иммунитет к статусу | Сверить эпизод с активным источником и без него | Числовое сопротивление или фильтр статуса соответствует проверенному DTO. | NOT_VERIFIED |
| CYB-UAT-34 | И · Активное изделие с вкладом | Подтвердить отключение и восстановить снимок | Вклад исключён, владение и позиция сохранены. Повтор команд не дублирует изменение. | NOT_VERIFIED |

### Повреждение и восстановление · IMP-04

И — владелец листа, Г — ведущий. Использовать активный исправный экземпляр, установленный подходящей процедурой. Сравнить флаги и ID, квитанции ACS и Inventory, повторять ту же команду.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-35 | И и Г · Обычное последствие урона HP | Применить и повторить исходное действие | HP меняется один раз штатным путём. Квитанции повреждения импланта нет. | NOT_VERIFIED |
| CYB-UAT-36 | И · Самостоятельное действие с `implant_damage` | Подтвердить разрешённую степень | Одна квитанция, изделие отключено, повреждено и остаётся установленным. Отдельный боевой потребитель открыт. | NOT_VERIFIED |
| CYB-UAT-37 | И и Г · Эффект временного отключения | Наложить срок, дождаться завершения | Отсутствует Clock-потребитель временного состояния импланта и автоматического восстановления. | BLOCKED |
| CYB-UAT-38 | И · Чужой экземпляр или несоответствие пину | Подменить экземпляр или версию | Сервер отклоняет изменение, без квитанции и дополнительного ущерба. | NOT_VERIFIED |
| CYB-UAT-39 | И · Подтверждено повреждение | Повторить operation key | Получена первая квитанция, флаги и расход повторно не меняются. | NOT_VERIFIED |
| CYB-UAT-40 | И · Повреждённое изделие и допущенный ремонт | Подтвердить успешный ремонт | Исправность восстановлена; включение остаётся отдельной процедурой. | NOT_VERIFIED |
| CYB-UAT-41 | И · Завершённый ремонт | Повторить ту же команду и отдельно запросить новый ремонт | Возвращается прежняя квитанция, новый ремонт исправного изделия отклонён. | NOT_VERIFIED |

### Кибернетическая нагрузка · IMP-05

И — владелец листа, К — редактор KB. Задать тестовую анатомию и видимые определения с известной нагрузкой. Для границ использовать пороги 70/90/100. Чтение и повторный расчёт не создают квитанцию. Переходы состояния требуют исходной квитанции Inventory и единственного исполнения.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-42 | И · Несколько установок | Сравнить сумму с вкладами их текущих состояний | Нагрузка равна сумме закреплённых источников; предмет в сумке исключён. | NOT_VERIFIED |
| CYB-UAT-43 | К и И · Разные шаблоны или базовые характеристики | Сверить вместимость двух принятых листов | Учтены базовое значение и разрешённые термы предымплантных статов. | NOT_VERIFIED |
| CYB-UAT-44 | И · Имплант меняет характеристику терма | Получить снимок с ним и без него | Собственный эффект изделия не повышает его допустимую вместимость. | NOT_VERIFIED |
| CYB-UAT-45 | И · Ровно 70% | Открыть нагрузку и механические свойства | Стабильное состояние; штрафа нет. | NOT_VERIFIED |
| CYB-UAT-46 | И · Выше 70%, до 90% | Открыть нагрузку и механические свойства | Повышенное состояние; штрафа нет. | NOT_VERIFIED |
| CYB-UAT-47 | И · Ровно 90% | Открыть нагрузку и механические свойства | Повышенное состояние; штрафа нет. | NOT_VERIFIED |
| CYB-UAT-48 | И · Выше 90%, до 100% | Открыть нагрузку и механические свойства | Предельное состояние; штрафа нет. | NOT_VERIFIED |
| CYB-UAT-49 | И · Ровно 100% | Открыть нагрузку и механические свойства | Предельное состояние; штрафа нет. | NOT_VERIFIED |
| CYB-UAT-50 | К и И · Выше 100%, настроен штраф | Подтвердить разрешённую установку и обновить снимок | Критическое состояние; применён настроенный числовой модификатор. | NOT_VERIFIED |
| CYB-UAT-51 | И · Набор контрольных листов не выше 100% | Сравнить разрешённые источники свойств | Критический модификатор отсутствует у всех листов. | NOT_VERIFIED |
| CYB-UAT-52 | И · Процедура выводит выше 100%, допуска нет | Запросить и подтвердить процедуру | Сервер отказывает, расходы, позиция и квитанции прежние. | NOT_VERIFIED |
| CYB-UAT-53 | И · Есть действие с квалификацией и разрешённый предел | Получить предупреждение, затем явно подтвердить | Сервер отвергает команду без отдельного признака. Подтверждённая операция создаёт одну квитанцию. | NOT_VERIFIED |
| CYB-UAT-54 | И · Одинаковый вклад active и inactive | Подтвердить отключение | Изделие остаётся на позиции и вносит прежнюю нагрузку. | NOT_VERIFIED |
| CYB-UAT-55 | И · Меньший inactive вклад | Подтвердить отключение, сверить новую сумму | Нагрузка уменьшается на указанную разницу. Позиция сохранена. | NOT_VERIFIED |
| CYB-UAT-56 | И · Критическая нагрузка | Удалить изделие или снизить вклад отключением | Сумма пересчитывается, после выхода из критического состояния прекращаются динамические модификаторы. | NOT_VERIFIED |
| CYB-UAT-57 | И и Г · Сохраняющееся последствие перегрузки | Снизить нагрузку, затем лечить последствие | Постоянное последствие и отдельная процедура лечения требуют владельца статуса и контракта Clock. | BLOCKED |
| CYB-UAT-58 | И · Критическая нагрузка | Открыть доступные действия и запустить разрешённое | Владелец сохраняет полномочия и управление персонажем. | NOT_VERIFIED |
| CYB-UAT-59 | И · Вместимость нулевая или не задана | Открыть лист и запросить установку | Процент неизвестен, сервер не допускает установку или активацию, без расхода. | NOT_VERIFIED |

### Интерфейс и интеграция · IMP-06 и CYB-H

И — владелец, Ч — другой игрок, А — администратор. Использовать старый и новый принятые листы, активный и повреждённый экземпляр, прежний эпизод и настроенные gates. При чтении и повторной активации сравнивать состояние, ID и журналы до/после.

| Сценарий | Роль и предусловия | Действие | Результат, состояние владельца и повтор | Статус |
|---|---|---|---|---|
| CYB-UAT-60 | И · Две разные анатомии | Открыть графическую схему тела | Доступна группировка позиций. Графическая схема тела отсутствует. | BLOCKED |
| CYB-UAT-61 | И · Несколько разных экземпляров | Переключиться на компактный список в листе | Видны состояния, названия и нагрузки предметов, чтение не меняет данные. | NOT_VERIFIED |
| CYB-UAT-62 | И · Узкая ширина экрана | Открыть панель и пройти элементы клавиатурой | Существующий контейнер позволяет прочитать список и раскрыть области; записи не меняются. | NOT_VERIFIED |
| CYB-UAT-63 | И · Имплант с доступным KB-описанием | Открыть ссылку в листе | Существующая KB-карточка показывает описание. Самостоятельная модалка экземпляра остаётся открытой. | NOT_VERIFIED |
| CYB-UAT-64 | И · Предметы в сумке и в анатомии | Открыть Inventory и сверить состояния | Состояния соответствуют владельческой записи. Чтение не создаёт квитанцию. | NOT_VERIFIED |
| CYB-UAT-65 | А · Права существующего редактора KB | Настроить все поля через специализированные ACP-элементы | Typed JSON валидируется, специализированные формы для анатомии и процедур отсутствуют. | BLOCKED |
| CYB-UAT-66 | Ч · Нет права владельца | Открыть чужой лист и запросить чужой экземпляр | В частной панели и ответах проверки нет закрытого состояния или процедур. | NOT_VERIFIED |
| CYB-UAT-67 | И · Legacy-лист без анатомии | Открыть лист и зарегистрировать по прежнему пути | Лист доступен, установка отсутствует, существующие свойства сохранены. | NOT_VERIFIED |
| CYB-UAT-68 | И и Г · Исторический эпизод с закреплённым снимком | Открыть историю после изменения KB и Inventory | Исторический снимок и Seal содержат прежние свойства; повтор чтения ничего не меняет. | NOT_VERIFIED |
| CYB-UAT-69 | А · Затронутые аддоны уже включались | Повторно активировать штатным путём | Состояния, расход и прежние ID сохранены; повтор не добавляет установок или квитанций. | NOT_VERIFIED |
| CYB-UAT-70 | А · Установленная версия без таблицы Inventory | Выполнить штатное обновление и повторить активацию | Доступна одна таблица InnoDB, данные существующих таблиц сохранены. | NOT_VERIFIED |
| CYB-UAT-71 | А и Г · Исходные production gates известны | Проверить прежний доступ после обновления | Настройки остаются прежними, публикация и R3 имеют прежний допуск. | NOT_VERIFIED |
| CYB-UAT-72 | И · Развитый персонаж с талантами и компетенциями | Сверить назначение талантов и выдачу компетенции после установки | Владельческие записи развития, prerequisites и learned_rank следуют прежним контрактам. | NOT_VERIFIED |

## ACS-R3-COMBAT-01

Установленная приёмка NOT_VERIFIED. Сценарии R3 выполняются владельцем в допущенном контексте с явно закреплённой политикой и разрешённой конфигурацией. Текущий глобальный допуск R3 закрыт. Статус BLOCKED указывает дополнительную недоступную техническую зависимость.

### Отдых · R3-03.2

GM, активная сессия и группа с известными HP/EP. Подготовить зависимый призыв и отдельные столкновения. Сверить квитанцию session.rest_short или session.rest_full, CAS пулов и повтор исходного operation key.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-01 | короткий отдых с восстановлением 25% HP/EP. | NOT_VERIFIED |
| R3C-UAT-02 | округление 150 * 25% = 38 EP. | NOT_VERIFIED |
| R3C-UAT-03 | два отдыха и отказ третьего. | NOT_VERIFIED |
| R3C-UAT-04 | общая квота между столкновениями. | NOT_VERIFIED |
| R3C-UAT-05 | однократное восстановление общего EP. | NOT_VERIFIED |
| R3C-UAT-06 | полный отдых по разрешению GM. | NOT_VERIFIED |
| R3C-UAT-07 | полный отдых не сбрасывает квоту. | NOT_VERIFIED |
| R3C-UAT-08 | отказ отдыха в active/paused/preparing. | NOT_VERIFIED |
| R3C-UAT-09 | отсутствие воскрешения dead. | NOT_VERIFIED |
| R3C-UAT-10 | повтор подтверждённого отдыха. | NOT_VERIFIED |

### Статусы · R3-04.1/04.2

Игрок и GM, закреплённые определения статуса, два допустимых источника и сохранённый Seal. Подтвердить действие или границу Clock, сверить стаки, срок, HP, версии, квитанцию или тик и повтор.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-11 | одинаковый статус от разных источников. | NOT_VERIFIED |
| R3C-UAT-12 | накопление стаков. | NOT_VERIFIED |
| R3C-UAT-13 | достижение stack_max. | NOT_VERIFIED |
| R3C-UAT-14 | обновление длительности на cap. | NOT_VERIFIED |
| R3C-UAT-15 | частичное снятие стаков. | NOT_VERIFIED |
| R3C-UAT-16 | удаление последнего стака. | NOT_VERIFIED |
| R3C-UAT-17 | слабая версия не заменяет сильную. | NOT_VERIFIED |
| R3C-UAT-18 | равная сила сохраняет действующую версию. | NOT_VERIFIED |
| R3C-UAT-19 | замещение более сильной версией. | NOT_VERIFIED |
| R3C-UAT-20 | собственные стаки и срок новой версии. | NOT_VERIFIED |
| R3C-UAT-21 | совместимое обновление той же версии. | NOT_VERIFIED |
| R3C-UAT-22 | независимые эффекты. | NOT_VERIFIED |
| R3C-UAT-23 | own_turn, target_turn и round. | NOT_VERIFIED |
| R3C-UAT-24 | последний допустимый тик. | NOT_VERIFIED |
| R3C-UAT-25 | повтор тика и Recovery без дубля. | NOT_VERIFIED |
| R3C-UAT-26 | контроль до конца затронутого хода. | NOT_VERIFIED |
| R3C-UAT-27 | on_hit/on_damage/on_cast. | NOT_VERIFIED |
| R3C-UAT-28 | иммунитет. | NOT_VERIFIED |
| R3C-UAT-29 | cleanse. | NOT_VERIFIED |
| R3C-UAT-30 | dispel. | NOT_VERIFIED |

### Барьеры и cleanup · R3-04.3/04.4

GM и контролирующие игроки, закреплённый барьер и несколько целей. Сверить Effects, один пул и общий порядок. Повторить публикацию или терминальную команду, сравнить прочность и квитанции.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-31 | индивидуальная защита. | NOT_VERIFIED |
| R3C-UAT-32 | общий запас нескольких целей. | NOT_VERIFIED |
| R3C-UAT-33 | порядок целей общего барьера. | NOT_VERIFIED |
| R3C-UAT-34 | поглощение после DEF/RES. | NOT_VERIFIED |
| R3C-UAT-35 | true bypass. | NOT_VERIFIED |
| R3C-UAT-36 | компонентный absorbs. | NOT_VERIFIED |
| R3C-UAT-37 | priority/FIFO/ID. | NOT_VERIFIED |
| R3C-UAT-38 | замена одноимённого барьера. | NOT_VERIFIED |
| R3C-UAT-39 | восстановление без изменения срока. | NOT_VERIFIED |
| R3C-UAT-40 | исчерпание общего запаса. | NOT_VERIFIED |
| R3C-UAT-41 | прекращение combat-эффектов. | NOT_VERIFIED |
| R3C-UAT-42 | сохранение session-эффектов. | NOT_VERIFIED |
| R3C-UAT-43 | выход источника. | NOT_VERIFIED |
| R3C-UAT-44 | автономный эффект. | NOT_VERIFIED |
| R3C-UAT-45 | прекращение upkeep при 0 HP. | NOT_VERIFIED |
| R3C-UAT-46 | возврат без восстановления эффектов. | NOT_VERIFIED |

### Реакции · R3-05.1/05.2

Два игрока и GM, прямое попадание, реакционный триггер в KB и известные роли. Сверить causal roll, CAS права EntityTurn, расходы EP/AP и повтор исходного Seal.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-47 | одно право реакции за раунд. | NOT_VERIFIED |
| R3C-UAT-48 | порядок фаз. | NOT_VERIFIED |
| R3C-UAT-49 | первый подходящий триггер. | NOT_VERIFIED |
| R3C-UAT-50 | пропуск без расхода права. | NOT_VERIFIED |
| R3C-UAT-51 | оплата выполненной неудачной реакции. | NOT_VERIFIED |
| R3C-UAT-52 | реакция без расхода обычных AP. | NOT_VERIFIED |
| R3C-UAT-53 | изменение контроля внутри resolver. | NOT_VERIFIED |
| R3C-UAT-54 | incapacitated не реагирует. | NOT_VERIFIED |
| R3C-UAT-55 | контратака без подтверждённого права. | NOT_VERIFIED |
| R3C-UAT-56 | разрешённая контратака таланта. | NOT_VERIFIED |
| R3C-UAT-57 | недостаток EP. | NOT_VERIFIED |
| R3C-UAT-58 | отдельный закреплённый результат. | NOT_VERIFIED |
| R3C-UAT-59 | отсутствие реакционных цепочек. | NOT_VERIFIED |
| R3C-UAT-60 | отсутствие повторного права при rejoin. | NOT_VERIFIED |

### Перехват и пространство · R3-05.3

Игроки и GM, карта зон, связи, видимость и закреплённая реакция. Сверить те же броски, исходную и фактическую цели, расходы и отсутствие дубля при повторной публикации.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-61 | разрешённый перехват одиночной атаки. | NOT_VERIFIED |
| R3C-UAT-62 | отказ недоступному защитнику. | NOT_VERIFIED |
| R3C-UAT-63 | только одно перенаправление. | NOT_VERIFIED |
| R3C-UAT-64 | пересчёт фактической цели с теми же бросками. | NOT_VERIFIED |
| R3C-UAT-65 | укрытие исходной цели не переносится. | NOT_VERIFIED |
| R3C-UAT-66 | обычный перехват не меняет массовую атаку. | NOT_VERIFIED |
| R3C-UAT-67 | перемещение за 1 AP. | NOT_VERIFIED |
| R3C-UAT-68 | недоступная связь зон. | NOT_VERIFIED |
| R3C-UAT-69 | Speed не увеличивает AP. | NOT_VERIFIED |
| R3C-UAT-70 | раздельные проверки видимости и LoE. | NOT_VERIFIED |
| R3C-UAT-71 | отсутствие раскрытия скрытой цели. | NOT_VERIFIED |

### Участие и исход · R3-06.1/06.2

Игроки и GM, экземпляры разных сторон и закреплённая политика участия. Сравнить HP, AP, участие, условие исхода и квитанции владельца. Повторить исходную команду или публикацию.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-72 | 0 HP и incapacitated без dead. | NOT_VERIFIED |
| R3C-UAT-73 | восстановление выше 0 HP. | NOT_VERIFIED |
| R3C-UAT-74 | сдача за 0 AP без броска. | NOT_VERIFIED |
| R3C-UAT-75 | автоматический побег без преследователя. | NOT_VERIFIED |
| R3C-UAT-76 | побег по утверждённой формуле. | NOT_VERIFIED |
| R3C-UAT-77 | два нулевых Speed. | NOT_VERIFIED |
| R3C-UAT-78 | неудачный побег расходует AP. | NOT_VERIFIED |
| R3C-UAT-79 | групповое отступление. | NOT_VERIFIED |
| R3C-UAT-80 | частичный результат отступления. | NOT_VERIFIED |
| R3C-UAT-81 | отсутствие автоматической эвакуации недееспособного участника. | NOT_VERIFIED |
| R3C-UAT-82 | пленение допустимой цели за 1 AP. | NOT_VERIFIED |
| R3C-UAT-83 | captured не изменяет собственность. | NOT_VERIFIED |
| R3C-UAT-84 | возврат без пополнения ресурсов. | NOT_VERIFIED |
| R3C-UAT-85 | добивание допустимой цели за 1 AP. | NOT_VERIFIED |
| R3C-UAT-86 | отказ добивания без контакта. | NOT_VERIFIED |
| R3C-UAT-87 | сюжетное подтверждение dead. | NOT_VERIFIED |
| R3C-UAT-88 | pending_resolution. | NOT_VERIFIED |
| R3C-UAT-89 | одновременное поражение сторон. | NOT_VERIFIED |
| R3C-UAT-90 | GM подтверждает исход. | NOT_VERIFIED |
| R3C-UAT-91 | однократная выдача награды. | NOT_VERIFIED |
| R3C-UAT-92 | terminated без награды. | NOT_VERIFIED |

### Таланты и импланты · TLN-03, IMP-04/05, ACT-02

Владелец листа и GM, закреплённый активный или приостановленный талант, установленный имплант и разрешённое действие. Сверить проекцию CharacterSheets, состояние Inventory и причинную квитанцию. Повтор не дублирует расход или состояние.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-93 | условный бонус таланта. Условия талантов требуют авторитетного поставщика условия для выбранного свойства. | BLOCKED |
| R3C-UAT-94 | изменение разрешённой стоимости действия. Нет типизированной политики модификации AP/EP действия талантом. | BLOCKED |
| R3C-UAT-95 | отсутствие права от неактивного таланта. | NOT_VERIFIED |
| R3C-UAT-96 | специализированное боевое повреждение импланта. Боевой Resolver не передаёт владельцу Inventory закреплённую цель и переход импланта. | BLOCKED |
| R3C-UAT-97 | обычный урон не повреждает имплант. | NOT_VERIFIED |
| R3C-UAT-98 | опубликованное повреждение и receipt. | NOT_VERIFIED |
| R3C-UAT-99 | временное отключение через Clock. Нет владельческого перехода временного отключения на границе Clock. | BLOCKED |
| R3C-UAT-100 | восстановление по утверждённому правилу. Для временного отключения нет расходуемого Clock-перехода восстановления. Самостоятельный ремонт остаётся доступным по прежнему контракту. | BLOCKED |
| R3C-UAT-101 | критический статус перегрузки. Критическая нагрузка имеет числовые модификаторы. Привязка к отдельному статусу не реализована. | BLOCKED |
| R3C-UAT-102 | отсутствие штрафа при нагрузке ровно 100%. | NOT_VERIFIED |
| R3C-UAT-103 | отдельное устранение причины перегрузки. | NOT_VERIFIED |
| R3C-UAT-104 | отдельное лечение последствий. Отдельное лечение требует владельческого контракта сохранённого последствия перегрузки. | BLOCKED |
| R3C-UAT-105 | сохранение контроля игроком. | NOT_VERIFIED |
| R3C-UAT-106 | повторная публикация без дубля эффекта. | NOT_VERIFIED |

### Интеграция

Игрок, GM и администратор, действующие права, старый и новый snapshots, зафиксированные допуски и исходный запрос. Сверить владельческие версии и журнал существующей публикации. Контроль повторов проводится вручную.

| Сценарий | Проверяемое действие и ожидаемый результат | Статус |
|---|---|---|
| R3C-UAT-107 | Preview без записи ресурсов. | NOT_VERIFIED |
| R3C-UAT-108 | повтор публикации. | NOT_VERIFIED |
| R3C-UAT-109 | Recovery при потере ответа. | NOT_VERIFIED |
| R3C-UAT-110 | редактирование опубликованного поста. | NOT_VERIFIED |
| R3C-UAT-111 | concurrent state и version conflict. | NOT_VERIFIED |
| R3C-UAT-112 | неизвестная версия игровой политики. | NOT_VERIFIED |
| R3C-UAT-113 | сохранение legacy-столкновения. | NOT_VERIFIED |
| R3C-UAT-114 | неизменность старого Seal. | NOT_VERIFIED |
| R3C-UAT-115 | сохранность исторических snapshots. | NOT_VERIFIED |
| R3C-UAT-116 | обновление существующей схемы. | NOT_VERIFIED |
| R3C-UAT-117 | повторное включение ACS. | NOT_VERIFIED |
| R3C-UAT-118 | сохранение production gates. | NOT_VERIFIED |

## APETS-COMBAT-01

Установленная приёмка `NOT_VERIFIED`. Проверяющий фиксирует сборку, тему, UID актёров, версии питомца и Inventory, исходные ключи операций и результат чтения квитанций. Боевые случаи с отсутствующим runtime имеют статус `BLOCKED`. Изменения production gates и обход боевого Writer в приёмку не входят.

| ID | Предусловие и зависимость | Действие | Ожидаемый результат | Статус |
|---|---|---|---|---|
| UAT-A.01 | Чистый MyBB, AF, KB 1.0.8 | Установить и активировать AdvancedPets. Повторить активацию. | Схема v1 и её уникальные ключи доступны, повтор ничего не удаляет. | NOT_VERIFIED |
| UAT-A.02 | Коллекция с выдачами и квитанциями | Отключить, повторно включить, удалить и переустановить аддон через lifecycle. | Операции закрыты пока аддон выключен, данные сохраняются и читаются после установки. | NOT_VERIFIED |
| UAT-A.03 | Частичная установка на приёмочной копии | Повторить штатный upgrade и сверить список ACS migrations. | Отсутствующие таблицы появляются, несовместимая схема отвергается, история ACS migrations сохраняется. | NOT_VERIFIED |
| UAT-A.04 | Обычная сессия ACS, AdvancedPets выключен | Открыть и продолжить обычный бой и зависимый призыв. | Путь обычного боя доступен. | NOT_VERIFIED |
| UAT-B.01 | Опубликованная Bestiary и право редактирования KB | Опубликовать вид с пригодным Bestiary, затем попробовать несогласованный пин. | Первый вид содержит пин, второй запрос отклоняется. | NOT_VERIFIED |
| UAT-B.02 | Вид с источником admin, два пользователя | Дважды выдать вид новыми ключами и повторить один исходный ключ после переименования. | Два разных ID, повтор возвращает исходный ID, изменение входа при повторе конфликтует. | NOT_VERIFIED |
| UAT-B.03 | Уже выданный питомец и новая версия KB | Изменить вид и Bestiary, открыть карточку и боевую проекцию. | Экземпляр сохраняет закреплённые данные. Недоступная версия Bestiary блокирует проекцию. | NOT_VERIFIED |
| UAT-B.04 | Разрешённый вид, настройка передачи, два UID | Передать согласованному адресату, повторить принятие, параллельно принять конкурирующее предложение. | ID сохраняется, одно изменение версии, старый владелец теряет запись и права изменения. | NOT_VERIFIED |
| UAT-B.05 | Запрещённый или изменившийся вид/экземпляр | Принять устаревшее предложение или предложить передачу при выключенной политике. | Передача отклоняется, владелец и история сохраняются. | NOT_VERIFIED |
| UAT-C.01 | Экземпляр с повреждённым HP и известным временем начала | Сверить HP между чтениями и материализациями на границах дробных значений, затем по истечении 28 800 с от нуля. | Одинаковый итог при одинаковом серверном времени, полный максимум и накопленная дробь. | NOT_VERIFIED |
| UAT-C.02 | Новый максимум из опубликованной версии, экземпляр без прогресса | Подтвердить новую версию из ACP. | Сначала применён старый темп, значение ограничено новым максимумом и не заполняется автоматически. | NOT_VERIFIED |
| UAT-C.03 | Активный питомец или сюжетная смерть, APETS-06/07 | Сравнить два чтения, провести подтверждённый выход или лечение при смерти. | Во время занятости регенерации нет, смерть не отменяется, HP питомника восстанавливается от границы подтверждённого выхода. | BLOCKED |
| UAT-D.01 | Настроенный Shop, баланс и опубликованный разрешённый вид | Купить питомца, повторить после потери ответа на списание / выдачу, проверить расход и коллекцию. | Один заказ и списание, экземпляры только в коллекции. Повтор ключа возвращает заказ. | NOT_VERIFIED |
| UAT-D.02 | Недостаток токенов либо изменённые цена, вид или товар | Подтвердить старую корзину. | Нет заказа, снятия остатка или экземпляра. | NOT_VERIFIED |
| UAT-D.03 | Уже завершённая покупка, политика refund/отзыва | Попробовать возврат с проверкой исходной квитанции и действующих обязательств. | Возврат возможен только по утверждённой политике и подтверждённому основанию. | BLOCKED |
| UAT-D.04 | Владелец, подходящее лакомство и неполные HP | Проверить предмет, подтвердить расход, повторить тот же POST после потери ACK. | Один расход и одно лечение с ограничением максимумом, сохранены квитанции Inventory и AdvancedPets. | NOT_VERIFIED |
| UAT-D.05 | Нехватка предметов или новая версия KB/Inventory | Применить старое подтверждение. | HP, количество и история расхода остаются без изменений. | NOT_VERIFIED |
| UAT-D.06 | Активная боевая занятость, APETS-06 | Запросить лечение вне питомника с корректным предметом. | Отказ до расхода Inventory, HP не меняются. | BLOCKED |
| UAT-E.01 | Владелец, точно 50% HP, ниже 50%, нулевой максимум, небоевой вид и чужой питомец | Запросить read/choices по каждому случаю. | Ровно половина проходит предварительный порог. Остальные случаи закрыты по состоянию или ACL. | NOT_VERIFIED |
| UAT-E.02 | Активный R3, два столкновения, два персонажа, APETS-06 и ACS-R3-07.2 | Попробовать чужого персонажа, один ID в разных боях и два вызова на один слот, в том числе конкурентно. | Авторизация и версии сверены. Сохраняется только допустимый резерв по обоим ключам. | BLOCKED |
| UAT-E.03 | Созданный резерв, авторитетный Seal/Publish/Recovery | Потерять ответ на резерв, отказ и подтверждение. Повторить исходный ключ и дождаться тайм-аута. | Подтверждённое событие завершается один раз, отказ освобождает слот, неизвестный результат удерживает оба резерва. | BLOCKED |
| UAT-F.01 | APETS-06, ACS-R3-02.2, открытый ход хозяина | Вызвать в N, повторить admission, проверить N+1, атаку, паузу и следующий раунд. | Хозяин платит 1 AP, питомец получает 1 AP с допустимой границы, атака тратит его AP без второго начисления или refill. | BLOCKED |
| UAT-F.02 | ACS-R3-02.3/02.4 и пин общего пула | Провести способность, промах, нехватку EP, конфликт версии, повтор вызова и повтор публикации. | Списывает только общий EP, промах оплачивается, устаревшее и избыточное списание отклоняется, повтор не пополняет и не списывает EP. | BLOCKED |
| UAT-F.03 | Подготовленная способность с EP, хозяин недееспособен | Выполнить подготовленную способность и базовое действие питомца. | Расход EP и выполнение способности заблокированы, разрешённое базовое действие сохраняется. | BLOCKED |
| UAT-F.04 | Закреплённая реакция и боевой расходник | Проверить отдельную реакцию и контратаку, израсходовать пять общих применений и попробовать шестое. | Реакция собственная, расходники используют одну квоту группы за 0 AP. | BLOCKED |
| UAT-F.05 | Зависимый призыв и установленный допуск R3 | Выполнить ручную обычную атаку. | Оплата из AP хозяина, без собственного AP питомца или слота коллекции. | BLOCKED |
| UAT-G.01 | APETS-07 и ACS-R3-07.3 | Проверить отзыв, выход, частичный отход, штатный исход и досрочное прекращение GM. | Каждый поддерживаемый выход фиксирует подтверждённое HP и освобождает слот ровно один раз. | BLOCKED |
| UAT-G.02 | Травма, 0 HP, сюжетная смерть, временные расширения максимума и эффекты | Подтвердить исход с каждым состоянием. | HP ограничено долгосрочным максимумом, временные права и эффекты завершаются, переносятся только разрешённые состояния. | BLOCKED |
| UAT-G.03 | Потерянная квитанция возврата | Сверить результат, повторить запрос, сравнить время начала восстановления. | Один итог и неизменный серверный якорь восстановления. | BLOCKED |
| UAT-G.04 | Выход в N, два столкновения, разрешённая передача | Попробовать вызов в N+1 и N+2 в старом бою, в другом бою после release и после передачи. | Кулдаун локальный, повтор не сдвигает N+2, вступление после нового допуска следует правилу N+1. | BLOCKED |
| UAT-H.01 | Владелец, посетитель и другой пользователь | Открыть каталог, список, мобильную карточку, фильтры и ссылки в RU/EN с ATF и без него. | Доступная карточка и адаптивный список, приватные данные видит владелец. | NOT_VERIFIED |
| UAT-H.02 | Авторизованный и неавторизованный UID | Подменить ID, владельца, версии, ключ операции и CSRF. | Подмена не даёт доступа, причинная коллизия не меняет данные. | NOT_VERIFIED |
| UAT-H.03 | Собственный и чужой лист, ACS registration | Проверить переход в коллекцию и получение питомцев текущего актёра. | Собственный переход и проекция доступны, чужая коллекция закрыта. | NOT_VERIFIED |
| UAT-H.04 | APETS-06/07, ACS-R3-07.2/07.3 | Проверить боевой Builder, AP/EP и подтверждение отзыва. | Видна стоимость, ближайший раунд, состояние ресурса и причина отказа. | BLOCKED |
| UAT-H.05 | Superadmin и обычный администратор, страницы форума | Сверить права ACP и загрузку ресурсов поверхностей. | Выдача и история доступны только разрешённому ACP, обычные страницы не загружают отдельный runtime питомцев. | NOT_VERIFIED |
| UAT-I.01 | Исторический ACS и обычная сессия | Открыть старые снимки, повторить подтверждённый запрос, выключить AdvancedPets и открыть обычный бой. | История читается, обычные пути и ключи прошлого цикла сохраняются, повтор успешного действия однократен. | NOT_VERIFIED |
| UAT-I.02 | Возможности APETS-08–11 или Spatial | Проверить будущую экспедицию одновременно с боем и согласованные ловлю/развитие. | Экспедиция независима от слота и HP боя. | BLOCKED |

## APETS-COMBAT-02

**Installed acceptance NOT_VERIFIED.** Прежние 37 сценариев APETS-COMBAT-01 сохраняются. Ниже собраны проверки, которые требуют новой возможности ACS или отдельного доказательства. Использовать MyBB 1.8.41 и зафиксировать фактические PHP и MySQL. Подготовить как минимум одного GM и двух разных владельцев, включая второго владельца с совпадающим видом питомца.

| ID | Сценарий | Ожидаемое свидетельство | Статус |
|---|---|---|---|
| PC2-A01 | Выдать несколько экземпляров одного вида. Отредактировать и снять с публикации вид и Bestiary. | Все экземпляры читают один каталог KB. Архив разрешает точные пины. Существующий экземпляр, активный снимок и Seal сохраняют свою редакцию. | NOT_VERIFIED |
| PC2-A02 | Сделать сохранённый исторический пин недоступным. Передать экземпляр обычным владельческим путём и проверить доступ посетителя к KB и карточке. | Зависимая механика возвращает отказ по версии. Передача сохраняет пин. У посетителя действуют права KB и коллекции. | NOT_VERIFIED |
| PC2-B01 | Создать обычную сессию и сессию R3 Classic через штатную форму. Отключить тестовый допуск и проверить неизвестный policy, отсутствующую capability и несовместимый pin. | Обычная сессия сохраняет Legacy. Для R3 Classic требуется явно выбранная capability и тестовый gate. Ошибочные версии отклоняются. Закрытые публикационные пути остаются недоступны, архивные квитанции читаются по ACL. | NOT_VERIFIED |
| PC2-C01 | Сравнить ровно 50%, дробное значение ниже 50%, неположительный максимум, небоевой вид и отсутствующий Bestiary. | Половина разрешена по авторитетным единицам HP. Остальные недопустимые варианты отклоняются без AP и боевой записи. | NOT_VERIFIED |
| PC2-C02 | Проверить чужого питомца и чужой лист. Сменить владельца или версию между preview, Seal и публикацией. | Сработают проверка полномочий и CAS. Отказ не создаёт roster entry и не расходует AP. | NOT_VERIFIED |
| PC2-C03 | Два питомца для одного листа, один питомец в двух столкновениях, конкурентный запрос с теми же данными. | Единственный допустимый резерв по экземпляру и стабильному листу. Незавершённый допуск удерживает обе уникальности. | NOT_VERIFIED |
| PC2-D01 | Сравнить preview, Seal и Publish вызова с 0 и 1 доступным AP хозяина. Повторить Seal, подтверждённую публикацию и lookup. | До commit AP и резерв прежние. Успех подтверждает ровно 1 AP, одну квитанцию, событие и будущий admission. | NOT_VERIFIED |
| PC2-D02 | Подтвердить вызов в N. Проверить текущий ход, паузу, последующий N+1 и повтор команды границы. | В N нет активного питомца. В N+1 один roster member, одна начальная запись AP. Пауза, пропуск и повтор не пополняют AP. | NOT_VERIFIED |
| PC2-E01 | Выполнить закреплённую атаку питомца, затем повторить с исчерпанным AP. Выполнить обычную атаку зависимого призыва. | Питомец расходует свой 1 AP. Зависимый призыв использует бюджет хозяина, собственное пополнение у него отсутствует. | NOT_VERIFIED |
| PC2-E02 | Сравнить действия двух исполнителей на общем EP. Подтвердить промах и конкурентный расход. Проверить нулевой EP, недееспособного и погибшего хозяина. | Единственный сессионный пул, расход по версии и без возмещения за промах. Базовое действие питомца доступно при достаточном AP, затраты EP заблокированы при утрате живого хозяина. | NOT_VERIFIED |
| PC2-E03 | Закрепить способность с `on_prepare` и `on_trigger`. Между фазами изменить EP или вывести хозяина из участия. | Оплата подготовки однократна. Срабатывание сверяет доступность пула, стоимость и исходную привязку. | NOT_VERIFIED |
| PC2-E04 | Зарегистрировать разрешённую реакцию и контратаку питомца. Повторить с отсутствующей способностью и в повторной реакции того же раунда. | Право реакции принадлежит питомцу. Запрещённая или исчерпанная реакция отклоняется. | NOT_VERIFIED |
| PC2-E05 | Выбрать типизированный боевой расходник питомца, проверить совместный лимит пять и отказ шестого. | Нужны утверждённая типизированная применимость KB и Inventory grant для питомца. Питомник использует свой протокол лечения. | BLOCKED · источник разрешения |
| PC2-F01 | Отозвать питомца с ненулевым HP. Проверить частичное отступление и доступный подтверждённый выход. | Квитанция с событием, взыскание HP и освобождение слотов единожды. Локальное ограничение связано с подтверждённым раундом. | NOT_VERIFIED |
| PC2-F02 | Закончить бой штатно и досрочно GM. Повторить для активного и ожидающего питомца. | Подтверждённый результат завершения возвращает питомца. Pending admission не становится активной записью при завершении. | NOT_VERIFIED |
| PC2-F03 | Сравнить обычное поражение с 0 HP и отдельно подтверждённую сюжетную смерть. | Обычное поражение допускает восстановление. При сюжетной смерти лечение и новый допуск отклонены. | NOT_VERIFIED |
| PC2-F04 | Выход с временным максимумом, статусом, барьером и реакцией. | Возвращённый HP ограничен долгосрочным максимумом. Боевые эффекты, AP и реакции завершаются. | NOT_VERIFIED |
| PC2-F05 | Перенести долговременный эффект и проверить неизвестную политику. Повторить специальный побег и сопротивляющееся пленение. | Зависимые сценарии ждут ACS-R3-04.4 и ACS-R3-06.1. | BLOCKED · правила переноса и участия |
| PC2-G01 | Вернуть питомца в N, попытаться вызвать в N+1 и N+2. Проверить другой бой после подтверждения и повтор после передачи. | Тот же бой доступен с N+2, admission не раньше N+3. Другой бой доступен сразу после снятия резерва при соблюдении условий. Передача и повтор квитанции сохраняют границу. | NOT_VERIFIED |
| PC2-H01 | Подождать во время боя. Затем задержать чтение квитанции и повторить восстановление от границы выхода. | В бою часы питомника остановлены. Вне боя используется время подтверждённого выхода, дробный остаток сохранён. | NOT_VERIFIED |
| PC2-H02 | Попытаться лечить и передавать pending, active и экземпляр с открытым обязательством. Повторить расход разрешённого лакомства. | Питомник применяет лечение только к свободному экземпляру. Повтор исходного ключа возвращает прежний расход. | NOT_VERIFIED |
| PC2-H03 | Оборвать checkout до commit и после подтверждённой оплаты. Повторить тот же checkout при потере ответа о выдаче. | Общий rollback или одна подтверждённая оплата с одной выдачей. Refund завершённой покупки ждёт решения владельца. | NOT_VERIFIED |
| PC2-I01 | Потерять ответ при создании резерва, списании AP, admission, подтверждённом выходе и владельческом возврате. | Исходная ACS/AdvancedPets квитанция и Clock boundary восстанавливают соответствующий результат единожды. При неизвестном результате резерв удерживается. | NOT_VERIFIED |
| PC2-I02 | Повторить тот же ключ с изменённым payload. Проверить попытку создать другой ключ после неизвестного ответа, истечение времени и доступ в ACP. | Конфликт ключа и fingerprint, отсутствие автоматического снятия резерва, доступ к исходной квитанции только по соответствующей роли. | NOT_VERIFIED |
| PC2-J01 | Открыть карточку и Builder владельцем на форуме в подкаталоге, в RU/EN, на мобильном экране, с ATF и без ATF. Проверить переход в KB и вкладку CharacterSheets. | Разрешённые HP, причины отказа и активный питомец показаны по своим контрактам. Ссылки ведут на исходные карточки и затронутый бой. | NOT_VERIFIED |
| PC2-J02 | Чистая установка, реактивация, upgrade, отключение AdvancedPets и повторное включение. Проверить старую коллекцию, обязательство, обычный бой, существующий временный призыв и исторический снимок. | Коллекция и обязательства сохранены. Независимые пути ACS и KB продолжают работать. Зависимые действия fail closed при отключении владельца. | NOT_VERIFIED |
