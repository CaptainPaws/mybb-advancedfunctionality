# Баланс — интеграции

Владелец EXP/credits/transaction log; Shop/CS/APUI потребители, ACS reward owner receipt при capability. Никаких прямых writes.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [charactersheets](../charactersheets/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INTEGRATION_CONTRACTS.md](../../contracts/ACS_INTEGRATION_CONTRACTS.md)
- [STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/STATISTIC_POSTCOUNTER_BALANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

[ACS границы начисления, списания и возврата](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#стоимость-и-владельцы).

## Подтверждённые операции с токенами ACS

Balance принимает `debit`, `refund` и `lookupToken` для `ability_tokens` через тот же SQL writer и журнал `af_balance_external_operations`, что и существующий подтверждённый credit. Старые reward-квитанции сохраняют прежний формат. Новый вызов требует кодового провайдера `AF_BALANCE_TokenAuthority`, читающего устойчивое подтверждение инициатора, владельца, суммы, валюты и версии из авторитетного источника. HTTP-параметры сами по себе этого права не дают.

Дебет фиксирует только доступную сумму. Возврат ссылается на подтверждённый дебет той же валюты и того же владельца. Суммарный возврат ограничен размером исходного дебета под блокировкой строки владельца. Повтор совпадающего ключа возвращает квитанцию. Коллизия ключа или подтверждённого источника с другими параметрами отклоняется. После неизвестного commit вызывающая сторона делает lookup по исходному запросу и сохраняет карантин до проверки.

Миграция не нужна при установленном контракте Balance external operations. Новые игровые потребители должны подключить авторитетный источник подтверждения и восстановление для своей операции. Проценты возврата покупок, уровни и цены каталогов определяются соответствующими механиками.

### ACS check costs and consequences

An authorized in-session ACS check can spend `ability_tokens` and apply a pinned `balance_debit` or `balance_refund` consequence. Amounts are in Balance minor units. A refund with `key=check_cost` refers to that check's debit, with cumulative refunds capped at the original amount. Token operations participate in the existing ACS transaction on the same authoritative connection. Balance locks the recipient's row, validates its version, and returns an immutable ledger receipt. The check retains the receipt and its operation identity in the gameplay event. Standalone integrations use the owner proof and lookup contract above.

## ACS-CYBERNETICS-01

Приобретение импланта проводит расход по существующей валюте Shop. Расходы самостоятельной процедуры используют `CheckOwnerCosts` и существующие debit/lookup. Транзакция подтверждения связывает квитанцию расхода с результатом ACS. [Граница исполнения](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#acs-cybernetics-01)

AF-POST-SYNC-01. Provider балансных полей использует owner formatter в режиме чтения без создания отсутствующей строки. Помеченные компоненты в теме используют агрегированный read вместо совместимого legacy-обработчика quick edit. [Контракт Post Sync](../../contracts/AF_POST_SYNC_CONTRACT.md)
