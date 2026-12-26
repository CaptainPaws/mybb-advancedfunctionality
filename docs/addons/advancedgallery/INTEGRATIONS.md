# Галерея — интеграции

Владелец media/альбомов/квот/модерации/storage. AE, APF, ASB через Gallery Media API; не дублировать файлы и квоты.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedprofilefields](../advancedprofilefields/README.md), [advancededitor](../advancededitor/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ADVANCED_GALLERY_MEDIA_API.md](../../contracts/ADVANCED_GALLERY_MEDIA_API.md)
- [avatar-save-formats-fix.md](../../design/gallery/avatar-save-formats-fix.md)
- [gallery-acp-user-media.md](../../design/gallery/gallery-acp-user-media.md)
- [gallery-album-owners.md](../../design/gallery/gallery-album-owners.md)
- [gallery-imgbb-providers.md](../../design/gallery/gallery-imgbb-providers.md)
- [gallery-postimages-research.md](../../design/gallery/gallery-postimages-research.md)
- [gallery-storage-filesystem.md](../../design/gallery/gallery-storage-filesystem.md)
- [gallery-storage-quotas.md](../../design/gallery/gallery-storage-quotas.md)
- [gallery-unified-sources.md](../../design/gallery/gallery-unified-sources.md)
- [usercp-avatar-editor.md](../../design/gallery/usercp-avatar-editor.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Purge применяет проверку штатного upload root, владельца, ссылок, путей, аудита и идентичности файлов. Перед операцией подтвердите восстановление копии для точного fingerprint, закройте форум и остановите внешние и фоновые writers. См. [контракт Media API](../../contracts/ADVANCED_GALLERY_MEDIA_API.md#owner-purge).
