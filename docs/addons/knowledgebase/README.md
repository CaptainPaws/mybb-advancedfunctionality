# База знаний (`knowledgebase`)

База знаний и источник канона Meta JSON.

Владелец canonical Meta JSON, ARPG definitions/versions/fingerprints, B1/B2, base_ep и typed math_modifiers. CS/ACS pinned snapshots; Inventory/Shop item defs, Characters canon, AET identity, ATF/AE/ThreadFields/Workflow UI. KB не исполняет AST и не владеет боевыми ресурсами.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/knowledgebase/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/knowledgebase/knowledgebase.php). Доставка frontend: `contextual`; явно найденные routes: `characters.php`, `kb.php`, `misc.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

ACS-CMP-01 добавляет тип `arpg_competency` с обычной таксономией KB и входом через ACP → Knowledge Base → Компетенции. Штатная активация KnowledgeBase регистрирует тип. Определения и категории добавляет администратор. [Контракт компетенций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-01--каталог-и-авторизованное-чтение-компетенций).

ACS-SPEC-01 регистрирует тип arpg_specialization и использует поле specialization_limit в существующем архетипе. Список, поиск и фильтры размещены в ACP KnowledgeBase. Определения редактируются штатными формами KB. [Контракт специализаций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-01--каталог-и-проверка-специализаций).

Каталог `character` доступен через `kb.php?type=character`, legacy `misc.php?action=kb&type=character` и alias AdvancedCharacters. [Модель карточки, CSS и маршруты](INTEGRATIONS.md#общий-каталог-персонажей-aw-ach-ui-01).
