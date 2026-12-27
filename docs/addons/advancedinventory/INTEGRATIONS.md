# Advanced Inventory — интеграции

Владелец экземпляров, количества, экипировки, custody/reservations и writer. KB definitions, Shop grants, CS read equipped, ACS owner receipt. R3 ring_1/ring_2/amulet/artifact, 7 armor, legacy accessory_1/2 сохранять, CAS замены, одно активное оружие, сумка не даёт бонус.

В ACP есть предпросмотр коллизий фильтров, известных подтипов и диагностика старых источников импорта. Legacy repair не меняет активные резервы и receipts ACS.

Современная квитанция Shop связывается по order ID + line; проверяются идентификаторы и хэши payload/результата. Отсутствие квитанции направляет на сверку с Shop и Balance. Повторная выдача из сверки недоступна.

Миграция подтипов и фильтров выполняется при штатном включении владельца. Сосуществующие legacy и canonical фильтры сохраняются при конфликте. CharacterSheets пишет состояние экипировки через Inventory, применение оформлений использует Appearance.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedappearance](../advancedappearance/README.md), [advancedshop](../advancedshop/README.md), [charactersheets](../charactersheets/README.md), [knowledgebase](../knowledgebase/README.md), [characterworkflow](../characterworkflow/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INVENTORY_OWNER_PROTOCOL.md](../../contracts/ACS_INVENTORY_OWNER_PROTOCOL.md)
- [ACS_INVENTORY_OWNER_REQUEST.schema.json](../../contracts/ACS_INVENTORY_OWNER_REQUEST.schema.json)
- [INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

[Ссылки ACS на существующие квитанции Inventory](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#стоимость-и-владельцы).

### Подтверждённые проверки ACS и панели талантов

Inventory может принять точную выдачу расходника или боеприпасов от подтверждённой ACS-проверки в существующей транзакции на одном соединении. Владелец повторно проверяет закреплённый KB-предмет, количество, получателя и уникальную причинность. Тот же owner-журнал обслуживает lookup и защиту от повторной выдачи. Резервы и существующие самостоятельные товарные операции сохраняют свои границы.

Явный `action=entity&entity=abilities&sub=talent` открывает доступное владение талантами без управляющих элементов. `ajax=1` возвращает только HTML панели Inventory. Полная страница и JSON-фрагмент профиля оборачивают эту панель в контейнер её же runtime. Доступ к uid проверяет Inventory. Вкладка талантов CharacterSheets использует собственный путь развития.

### Коррекция исторической связи Shop

ACP принимает UID, оплаченный order ID, номер строки и ошибочно сопоставленный Inventory ID. Коррекция доступна при точном результате CANDIDATE_MISMATCH по штатной Shop receipt. Сверка проверяет payload и result hashes, владельца, qty и состояние зависимостей. Неопределённая связь, чужой кандидат, активный резерв и незавершённая операция блокируют запись. Под проверенным owner lock в транзакции Core архивирует план, сохраняет сопоставление и читает результат. Повтор того же применения возвращает прежний архив. Отмена архивирует предыдущее состояние и отзывает исправленную связь из сверки.

Сопоставление относится к отчёту сверки. Shop replay и recovery используют исходную квитанцию, ACS использует свой owner protocol. История выдачи, сумма покупки, количество, экипировка, назначения и снимки сохраняются. Исторический импорт складывал qty без устойчивого указания строк заказа. Для слияния двух экземпляров нужен независимый источник, который фиксирует создание обеих строк одной выдачей и дальнейший расход. Совпадение предметов и текущего qty не даёт этого доказательства.
