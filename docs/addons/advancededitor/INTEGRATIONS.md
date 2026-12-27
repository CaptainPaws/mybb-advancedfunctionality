# Advanced Editor — интеграции

Единый редактор/медиа/шрифты/stickers. KB/ASB/ACS используют существующую форму, Gallery media API, Appearance font API. Не дублировать submit и не грузить тяжёлые features глобально.

Карта исторически обнаруженных связей (не декларация hard dependencies): не найдено. Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [advancededitor-feature-lazy.md](../../design/editor/advancededitor-feature-lazy.md)
- [advancededitor-lifecycle-fixes.md](../../design/editor/advancededitor-lifecycle-fixes.md)
- [advancededitor-regression-fixes.md](../../design/editor/advancededitor-regression-fixes.md)
- [advancededitor-stage1-summary.md](../../design/editor/advancededitor-stage1-summary.md)
- [editor-external-stickers.md](../../design/editor/editor-external-stickers.md)
- [editor-gallery-media-picker.md](../../design/editor/editor-gallery-media-picker.md)
- [editor-sticker-quotas.md](../../design/editor/editor-sticker-quotas.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Языковой контракт Core использует секции `russian` и `english` в манифесте. Существующие ключи сохранены.

AF-POST-SYNC-01. Локальный черновик Quick Reply реагирует на подтверждение MyBB, сохраняя af:editor-ready и прежнее событие af:post-published. При обычном reset MyBB повторная очистка пустой поверхности не требуется. [Контракт Post Sync](../../contracts/AF_POST_SYNC_CONTRACT.md)
