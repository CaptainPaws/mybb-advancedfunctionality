# AdvancedGameEngine (`advancedgameengine`)

AGE — интеграция с Rust AFE; Guard, installer, transport, management.

AGE PHP-координатор AFE Rust workspace engine/. Владеет Guard/ACL, trust, signed releases, installer, management, updater, Portable stdin/stdout; Service планируется. Installed runtime inc/plugins/advancedfunctionality/engine/ сохраняется при PHP deploy. Один site UID, без root/new users, HTTP fail closed. PHP авторизует, Rust вычисляет; будущие KB/CS/Inventory/Balance adapters только по owner contracts, ACS самостоятельный. 2.08 принята 12/12, 2.09 код есть; Infrastructure Ready NOT_VERIFIED, нужен второй signed release.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedgameengine/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedgameengine/advancedgameengine.php). Доставка frontend: `contextual`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

2.09 updater/rollback уже реализованы; второй подходящей подписанной версии в GitHub Releases/Actions на 20.12.2026 не найдено (единственный artifact соответствует draft v0.1.0). Не повторять реализацию; сначала получить/подтвердить кандидат и пройти ручной update/rollback.

[ACS Spatial Engine](../../afe/AFE_SPATIAL_ARCHITECTURE.md) — первый утверждённый вычислительный модуль. AGE владеет admission и обоими транспортами. Portable используется первым для изолированной проверки, Service — целевой режим интерактивного Tactical. [Очереди Foundation, Spatial и Game Runtime](../../ROADMAP.md#afe--advancedgameengine--rust) разделяют разработку и установленную приёмку.
