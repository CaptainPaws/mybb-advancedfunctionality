# AdvancedPostCounter (`advancedpostcounter`)

Счётчик сообщений.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedpostcounter/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedpostcounter/advancedpostcounter.php). Доставка frontend: `contextual`; явно найденные routes: `postsactivity.php`, `postsbyuser.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

В AF-POST-SYNC-01 штатный AJAX Quick Reply рендерит игровой счётчик до JSON. В видимых постбитах автора обновляются итог и подсказка с недельным и месячным показателями. [Контракт](../../contracts/AF_POST_SYNC_CONTRACT.md)
