# AF Post Sync v1

AF Core синхронизирует уже отображаемые данные темы после подтверждённых AJAX-операций. MyBB публикует и редактирует обычные сообщения. Транзакционные аддоны владеют своими операциями и квитанциями. AF Post Sync выполняет только чтение и локально обновляет помеченные поля.

## Подтверждение и события

| Источник | Признак подтверждения |
|---|---|
| Quick Reply MyBB 1.8.41 | Штатный JSON `data`, серверный маркер pid/tid внутри тела сообщения, новый узел в `#posts`, обновлённый штатным обработчиком `lastpid`. Обёртка передаёт исходной `Thread.quickReplyDone` прежние `this`, аргументы и возвращаемое значение. |
| Quick Edit MyBB | Точный POST `xmlhttp.php?action=edit_post&do=update_post` из jEditable, штатный JSON с `message` и `editedmsg` без ошибок или модерационного ответа, затем удаление временного узла штатным callback. |
| Quick Delete / Restore MyBB | Точный POST штатного действия из темы и штатное подтверждение. Чтение привязано к оставшемуся видимому сообщению того же автора. При его отсутствии обновляются только области темы через другой видимый пост. |
| ACS | `acs:publication-confirmed` после `COMMITTED` с подтверждённой механикой и pid. `submissionId` берётся из квитанции. Панель ACS использует действующий read-only fragment и watcher версий Builder. Статусы модерации, recovery и неизвестного исхода остаются у ACS. |

Перенаправления, ошибки, неизвестные payload и полное редактирование остаются в штатном жизненном цикле MyBB. Маркер вне ожидаемого postbit и совпадение части текста ответа не подтверждают событие. При замене шаблоном штатных идентификаторов адаптер пропускает операцию.

События публикуются на `document`. Общие поля `detail` — `version` (1), `operation` (`reply`, `edit`, `visibility`), `source`, `tid`, `pid`, `operationId`. `uid` необязателен, означает автора поста. Для quick moderation `affectedPid` — изменённый пост, `pid` — видимый пост для чтения. `threadOnly` исключает чтение автора, если эти посты принадлежат разным авторам. Событие информирует интерфейс и не авторизует операции.

| Событие | Дополнительные данные |
|---|---|
| `af:post-sync-confirmed` | `areas` — области, которые видны и применимы |
| `af:post-sync-postbit` | `root` — существующий узел нового или изменённого постбита |
| `af:post-sync-updated` | `areas` — полученные области, `uid` — автор из серверного контекста |
| `af:post-sync-complete` | `areas` — применённые области, возможно пустые |
| `af:post-sync-partial` | `codes` — результаты отдельных областей или ошибка DOM-инициализации |

Загруженный скрипт владельца может зарегистрировать идемпотентную инициализацию через `AFPostSync.register(owner, initialize)`. Обработчик получает `root, context`. Действующие делегированные слушатели и наблюдатели аддонов сохраняют свой жизненный цикл. AdvancedEditor принимает подтверждение native reply по новому событию и сохраняет `af:post-published` и `af:editor-ready` для существующих интеграций.

## Серверные провайдеры

Манифест включённого аддона может объявить `post_sync` с уникальным ключом области, `scope` (`uid`, `pid` или `tid`), `operations`, `available` и `read`. Ядро получает owner и bootstrap из discovery, а не из запроса. `available(context)` проверяет установленную capability и применимость. `read(context)` проверяет оставшиеся owner ACL и возвращает именованные строки для видимого представления. Пустой массив означает отсутствие применимых данных. Исключение изолируется с кодом `PROVIDER_UNAVAILABLE`. Owner bootstrap для чтения не вызывает init, install, repair, migrate или повторную механику.

`POST xmlhttp.php?action=af_post_sync` принимает `version=1`, `pid`, `tid`, `viewer`, `operation`, `areas` и `my_post_key`. Допускается одна пара pid/tid и до восьми ключей. `viewer` связывает ответ с текущим аккаунтом, включая гостя. Автор определяется из MyBB. Ядро проверяет сессию и CSRF, доступ к доске, ACL форума и темы, пароли предков и видимость поста. Контекст с удалённым или немодерированным постом отклоняется даже для модератора. Провайдер не получает произвольный UID, ID персонажа, боя или предмета от клиента.

Ответ с `Cache-Control: private, no-store` содержит `version`, `context`, `areas` и `failures`. Область содержит `scope` и `values` (до 12 строк, до 256 байт в строке). Ответ ограничен 32 КиБ. Файловые корзины в стандартном cache MyBB ограничивают нагрузку по IP на одном узле. В ответах ошибок передаются стабильные коды вместо исключений. Многоузловой rollout требует отдельной проверки общего ограничения на входе.

## Доставка и DOM

Core использует frontend permission resolver, очередь JS и контекст полноценной HTML-страницы `showthread.php` с `#posts`. Для аддонов действуют их собственные frontend manifests. Удалённые или пользовательские шаблоны без маркеров продолжают обычную работу MyBB. ACP показывает версию адаптера, настроенных владельцев и диагностические коды.

Владелец помечает поверхность `data-af-sync-area`, `data-af-sync-uid`, `data-af-sync-pid` или `data-af-sync-tid` и `data-af-sync-field`. Данные из ответа применяются через текстовые узлы и ограниченные атрибуты для подсказок, прогресса и текущего шага. Ядро не исполняет доставленные скрипты и не заменяет `#posts`, формы или редакторы. Сериализация чтения исключает применение поздних ответов поверх уже применённых новых. Связанные данные читаются одним запросом. При ошибке повтор доступен для чтения и не отправляет публикацию. Уход со страницы отменяет запрос.

Новый постбит получает данные при штатной серверной отрисовке. APC использует один пакетный reader для полной страницы, фрагмента и Post Sync. ATF и APUI продолжают владеть местом вывода. Balance использует форматирование владельца с read-only режимом, в котором отсутствие строки не приводит к её созданию. ACHRON читает свою проекцию темы и актуализирует видимый статус, очередность и параметры разрешённого пропуска. Персональные приложения, исторические маски и снимки персонажей остаются привязанными к опубликованному посту.

## Аудит старого механизма

Force Refresh слушал global `ajaxComplete` и оборачивал `fetch`. Успех определялся по URL и эвристике ответа. Затем скрипт очищал textarea и SCEditor, запускал `location.reload()` или `location.replace()`. `sessionStorage` и `af_fr=1` обслуживали историческую попытку синхронизации полного editpost. Активный манифест и PHP доставляли скрипт в HTML темы с Quick Reply, поэтому запись pending на `editpost.php` недостижима из штатной доставки. Штатный MyBB уже завершает публикации на другой странице, модерацию и полное редактирование переходом. [Переход и удаление](../addons/forcerefresh/INTEGRATIONS.md)

В MyBB 1.8.41 `newreply.php` проверяет форму и CSRF, публикует через datahandler, вызывает `newreply_do_newreply_end`, проверяет конкурирующий пост и границу страницы, собирает `build_postbit()` и возвращает JSON. `thread.js` вставляет пост, запускает штатные обработчики, обновляет posthash и lastpid и сбрасывает форму. `xmlhttp.php?action=edit_post` отдаёт jEditable данные редактирования без полного постбита. Core пропускает HTML pre-output на AJAX/JSON, поэтому APC-маркеры требовали отдельной отрисовки, а APUI ранее пропускал APC в AJAX-фрагменте. Глобальные перехваты транспорта не требуются.

## Матрица аддонов

В таблице перечислены все 38 верхнеуровневых manifest из `0832931d`. Проверка по исходникам подтверждает границу интеграции, а для installed runtime нужна указанная UAT. Указание существующего контракта не означает installed PASS.

| Установленный ID | Категория | Владелец и проверенная по исходникам связь | Проверка / статус |
|---|---|---|---|
| adaptivethemeframework | EXISTING_CONTRACT, DOM_INIT | ATF slots и observers sticky/modal | UAT 10–14, 43–44 |
| advancedaccountswitcher | REGRESSION_ONLY | MyBB session после перехода, AAS владеет переключением | UAT 16, 41 |
| advancedalertsandmentions | EXISTING_CONTRACT | AAM уведомления и badge, исходные hooks/polling | UAT 20 |
| advancedappearance | EXISTING_CONTRACT, DOM_INIT | Preset post masks и делегирование | UAT 12, 17 |
| advancedbuddylist | NOT_APPLICABLE | MyBB buddy list, независимая выдача | UAT 54 |
| advancedcharacters | EXISTING_CONTRACT | Owner персонажа и identity при рендере | UAT 17 |
| advancedchronology | DATA_SYNC | ACHRON read model и thread panel | UAT 19, 52 |
| advancedcombatsystem | DATA_SYNC, EXISTING_CONTRACT | Durable receipt → существующий fragment; runtime watcher Builder | Installed publication gate, UAT 21–24 |
| advancededitor | DOM_INIT, EXISTING_CONTRACT | SCEditor lifecycle, content observer, native confirmation для черновика | UAT 02–04, 29, 42 |
| advancedelementtheme | DOM_INIT | Действующий observer inline effects | UAT 54 |
| advancedfontawesome | DOM_INIT, EXISTING_CONTRACT | Поставка иконок и совместимые DOM-обработчики | UAT 54 |
| advancedgallery | REGRESSION_ONLY | Gallery owner inline media и lazy-loading | UAT 54 |
| advancedgameengine | EXISTING_CONTRACT | AGE вызывается транзакционным owner только по его правилам | UAT 22, 54 |
| advancedinventory | EXISTING_CONTRACT | Inventory receipts, отображение через владельца боя/инвентаря | UAT 22, 26 |
| advancedjsbandle | DOM_INIT | Post controls, quote avatars и scoped observers | UAT 44, 54 |
| advancedmenu | REGRESSION_ONLY | Навигация и существующие badge integrations | UAT 54 |
| advancedmessenger | NOT_APPLICABLE | Private routes и собственный composer | UAT 51, 54 |
| advancedpets | EXISTING_CONTRACT | Питомцы и интеграция с ACS, состояние только owner | Installed path, UAT 25 |
| advancedpostcounter | DATA_SYNC | Пакет APC totals/периоды, общий renderer и санитайзер | UAT 06–09, 15 |
| advancedposteravatar | DOM_INIT, REGRESSION_ONLY | Аватар поста, штатный postbit | UAT 12, 54 |
| advancedprofilefields | EXISTING_CONTRACT | APF postbit fields и secondary avatar | UAT 12, 17 |
| advancedprofileui | DATA_SYNC, EXISTING_CONTRACT | APUI postbit rail, native счётчик, отображение owner APC | UAT 05, 09–15 |
| advancedrules | NOT_APPLICABLE | Публичные правила и конфигурация | UAT 54 |
| advancedshop | EXISTING_CONTRACT | Shop заказы и Balance receipts, покупка остаётся в Shop | UAT 26 |
| advancedsignaturebuilder | EXISTING_CONTRACT | Signature renderer и editor lifecycle | UAT 12, 54 |
| advancedstatistic | REGRESSION_ONLY | Собственные агрегаты по APC и MyBB для своих страниц | UAT 54 |
| advancedthreadfields | EXISTING_CONTRACT | Поля темы и структурированный первый пост | UAT 12, 27 |
| advancedwanted | NOT_APPLICABLE | Отдельный каталог и действия | UAT 54 |
| balance | DATA_SYNC | Read-only форматирование Balance в помеченных postbit-представлениях | UAT 18, 27 |
| charactersheets | EXISTING_CONTRACT | Lazy sheet и доступ владельца, оверлей не переоткрывается | UAT 17, 43 |
| characterworkflow | EXISTING_CONTRACT | Одобренная анкета и привязка к персонажу при рендере | UAT 17 |
| fakeonline | NOT_APPLICABLE | Имитация присутствия, своя область | UAT 54 |
| fastnews | NOT_APPLICABLE | Новостной блок, собственный lifecycle | UAT 54 |
| forcerefresh | REGRESSION_ONLY | Сохранённая настройка прежнего состояния, прежняя доставка отключена | DEPRECATED / RETIREMENT_PENDING, UAT 45–49 |
| headerwelcomeavatar | REGRESSION_ONLY | Шапка с авторизованным пользователем | UAT 54 |
| indexredirect | NOT_APPLICABLE | Маршрут главной страницы | UAT 51, 54 |
| knowledgebase | EXISTING_CONTRACT | KB принадлежит справочный контент, modal/chip остаются у KB | UAT 17, 54 |
| smarturltitles | EXISTING_CONTRACT | Подстановка при парсинге MyBB | UAT 54 |

Независимые PluginLoaderHub, Plugin Settings Shortcuts, PluginLibrary и совместимые расширения MyBB не требуются для Post Sync. Проверка UAT 54 проводится на копии с установленными расширениями владельца.

## Ручная приёмка владельца (AF-POST-SYNC-UAT)

На тестовой копии запишите версии, режимы шаблонов, владельцев данных и исходные значения; проверяйте фактическую публикацию и изменение счётчиков по серверному состоянию. Каждый номер фиксируется отдельно. Для установленных игровых ограничений укажите причину BLOCKED.

| № | Сценарий и ожидаемый результат |
|---|---|
| 01–04 | 01 штатная тема, все add-ons off; 02 стандартный редактор; 03 AdvancedEditor WYSIWYG; 04 AdvancedEditor source. Один пост, штатное обновление формы и posthash. |
| 05–09 | 05 MyBB postnum во всех постбитах автора; 06 игровой форум APC; 07 исключённый форум; 08 недельные/месячные значения; 09 JSON без APC-маркеров. Сверить с полной страницей. |
| 10–15 | 10 ATF classic; 11 horizontal; 12 structured first post и пользовательские слоты; 13 ATF off; 14 пользовательский шаблон без маркеров; 15 несколько постбитов одного автора. |
| 16–20 | 16 связанный аккаунт; 17 два персонажа одного аккаунта и исторические маски; 18 подтверждённое начисление Balance; 19 единственное продвижение ACHRON; 20 единственное уведомление AAM. |
| 21–26 | 21 ACS narrative; 22 разрешённый production/test-only путь; 23 stale/blocked; 24 lost ACK и recovery/replay; 25 APETS по действующей доступной capability; 26 Inventory/Shop без повторных операций. |
| 27–32 | 27 quick edit; 28 полное редактирование; 29 validation error; 30 flood; 31 CSRF; 32 CAPTCHA; ошибки сохраняют текст и состояние редактора. |
| 33–38 | 33 закрытая тема/ACL; 34 модерация; 35 конец страницы; 36 конкурирующий ответ; 37 двойной клик/повтор события; 38 потеря соединения после publish. Проверить отсутствие повторного POST. |
| 39–44 | 39 ошибка provider; 40 задержка предыдущего чтения; 41 смена аккаунта; 42 новый черновик во время чтения; 43 scroll/focus/выделение/модальные окна; 44 несколько последовательных постов и отсутствие дубликатов listeners. |
| 45–50 | 45 off switch; 46 upgrade с Force Refresh on; 47 upgrade с Force Refresh off; 48 взаимоисключение; 49 отсутствие reload/replace при AJAX success; 50 RU/EN, desktop/tablet/mobile. |
| 51–55 | 51 scope ассетов; 52 ACL, пароль родительского форума, скрытые/удалённые сообщения и закрытые игровые данные; 53 замер одинаковых сценариев; 54 все строки матрицы и сторонние плагины; 55 проверенный план retirement после owner acceptance. |

Воспроизводимые проверки — `php tests/af-post-sync-contract.php` и `node tests/af-post-sync-browser.cjs` с URL тестовой темы, браузерным storage state, при необходимости Chromium и включённым APC. Тест браузера создаёт и редактирует сообщения. Выбранная тема должна принадлежать тестовому пользователю и оставаться на той же странице после одного ответа.

## Локальные измерения

MyBB 1.8.41, PHP 8.5.12, MySQL 8.0.46, Chromium, стандартная тема, APC в учитываемом форуме. Один набор данных восстановлен между сериями. Пять последовательных ответов в каждой серии. Значения — медианы. Считаются запросы самой операции и её последующего обновления. Запросы к статическим ресурсам и первичная загрузка темы исключены.

| Показатель | main `0832931d`, Force Refresh on | Post Sync v1, прежний флаг Force Refresh on |
|---|---:|---:|
| HTTP после начала публикации | 2 (POST + тема) | 2 (POST + XMLHTTP) |
| SQL на двух запросах | 133 | 52 |
| Тела HTTP в браузере, байт после декодирования | 73 902 | 7 564 |
| Сумма PHP-времени, мс | 127,19 | 53,54 |
| До обновлённой страницы/представления, мс | 542 | 154 |
| От получения тела до готовности DOM, мс | 79,30 | 1,90 |
| Максимальная память PHP запроса, МиБ | 2,13 | 1,20 |

Измерение DOM слева включает разбор и инициализацию всей страницы до DOMContentLoaded, справа — разбор ответа и применение полей до события updated. Результаты относятся к этой локальной конфигурации и не заменяют UAT 53 на данных владельца.

Ограничения приёмки. Публичная ACS публикация остаётся за установленными gates. Post Sync способен прочитать уже подтверждённый ACS receipt и обновить существующие области, а текущий ACS transport по-прежнему показывает ссылку на опубликованное сообщение. Самостоятельная live-гидратация видимых APETS/Inventory ресурсов за пределами существующих owner-представлений остаётся частичной. На пользовательских неподдерживаемых postbit в ACP проверяется наличие адаптера, а совместимость разметки подтверждается отдельно в браузере.

### Пройденные проверки на локальной MyBB

- Core без необязательных аддонов, затем отдельно APC со стандартной темой.
- ATF horizontal с AdvancedEditor source и ATF classic с AdvancedEditor WYSIWYG. Quick Reply/Edit, новый черновик, retry, счётчики, ограничение доставки, отказ CSRF и закрытых контекстов, стандартные delete/restore и чтение Balance/ACHRON.
- ACHRON установлен на MySQL 8.0.46 после кавычек для существующих имён индексов `year_month` и `character`. Проверена авторизованная выдача проекции тестового эпизода. Очерёдность для нескольких принятых игровых персонажей остаётся в UAT.
- PHP lint изменённых файлов, проверки синтаксиса JS, PHP контракт/ACL и `tests/atf-studio-recovery-07.php`.
