# Smart URL Titles — интеграции

MyBB parsing, bounded network/title cache; SSRF/DNS pin, redirect/TLS fail closed, no insecure fallback.

Заголовки запрашиваются по HTTP(S) у проверенного публичного адреса. Для HTTPS проверяются имя и сертификат. При недоступности безопасного соединения остаётся обычная ссылка.

Карта исторически обнаруженных связей (не декларация hard dependencies): не найдено. Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Языковой контракт Core использует секции `russian` и `english` в манифесте. Существующие ключи сохранены.
