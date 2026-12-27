# AdvancedSignatureBuilder — интеграции

Владелец содержимого подписи/черновиков; Appearance фон, AE editor/fonts, Gallery media, ATF presentation.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancededitor](../advancededitor/README.md), [advancedappearance](../advancedappearance/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [advanced-signature-builder.md](../../design/signature/advanced-signature-builder.md)
- [signature-appearance-only-background.md](../../design/signature/signature-appearance-only-background.md)
- [signature-builder-css-delivery-fix.md](../../design/signature/signature-builder-css-delivery-fix.md)
- [signature-editor-fields.md](../../design/signature/signature-editor-fields.md)
- [signature-gallery-profile-fix.md](../../design/signature/signature-gallery-profile-fix.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## ASB-COMPLETE-01

- Общий `af_asb_render()` формирует подпись UserCP и публичных поверхностей. ASB использует нативные postbit-хуки и профильный адаптер после проверки видимости MyBB. Гостевой `guestimages` и пользовательский `showimages` учитываются для изображений содержимого. Для объявлений применяется готовая композиция, если MyBB уже сформировал видимую подпись.
- ATF выбирает семейство и рамки `post-signature` и `signature-divider`. В UserCP применяется активный пресет владельца, в APStudio — выбранный предпросмотр Appearance, в постбите действуют контекстные настройки и маски Appearance. ASB не регистрирует отдельное семейство. Для изолированного предпросмотра и публичной подписи используется один `signature-view.css` через Theme/File.
- AdvancedEditor сохраняет владение полем BBCode. Gallery сохраняет права, исходные GIF, лимиты, проверку одобренных изображений и закрепление при публикации. Остальные ассеты зависят от маршрута и факта рендеринга ASB. На публичных страницах конструктор и Gallery Picker не нужны.
- Штатная проверка MyBB остаётся в цепочке. После неё ASB выполняет условную запись нативной подписи и опубликованной модели и проверяет результат. При несовпадающем `published_hash` срабатывает нативный вывод. [Модель и публикация](../../design/signature/advanced-signature-builder.md#asb-complete-01--модель-и-публикация)

## ASB-UAT-01–22

Все строки ожидают установленной ручной приёмки владельцем. Матрица относится к MyBB 1.8.40 / PHP 8.5.x и применимым версиям зависимых аддонов.

| ID | Проверка | Статус |
| --- | --- | --- |
| ASB-UAT-01 | Штатный Update, прежние подписи, черновики и четыре старые композиции. | Ожидает |
| ASB-UAT-02 | Изображения слева, справа, сверху и снизу в карточке и галерее. | Ожидает |
| ASB-UAT-03 | Выравнивание текста, кнопок и обычных ссылок. | Ожидает |
| ASB-UAT-04 | Viewport 1440, 1024, 834, 390 и 320 px. Дополнительно узкий постбит на широком экране. | Ожидает |
| ASB-UAT-05 | Пропорции изображений, сохранение GIF, длинные слова и URL. | Ожидает |
| ASB-UAT-06 | Шесть ссылок и три изображения в пределах настроек MyBB. | Ожидает |
| ASB-UAT-07 | Все эффекты на допустимых целях, отсутствие эффекта по умолчанию. | Ожидает |
| ASB-UAT-08 | Фокус клавиатуры, touch и reduced motion. | Ожидает |
| ASB-UAT-09 | Gothic, Grimdark, Fantasy, Cyberpunk, Astral и Minimal в разрешённых контекстах. | Ожидает |
| ASB-UAT-10 | Фон, маска и стили владельца, акцент и цветовая схема Appearance. | Ожидает |
| ASB-UAT-11 | UserCP, тема, предпросмотр сообщения, профиль, PM, объявления, APStudio и ATF Studio. | Ожидает |
| ASB-UAT-12 | Разрешённый HTML/CSS с проверкой собственных классов и нативного BBCode. | Ожидает |
| ASB-UAT-13 | Отклонение активных тегов, атрибутов событий и недопустимых URL. | Ожидает |
| ASB-UAT-14 | Отклонение глобальных селекторов, CSS-экранирования, сетевых директив и свойств вне списка. | Ожидает |
| ASB-UAT-15 | Несколько разных блоков с одинаковыми именами классов на странице. | Ожидает |
| ASB-UAT-16 | Геометрия ATF и постбита, навигация, формы и декоративные рамки. | Ожидает |
| ASB-UAT-17 | Лимиты исходников, дерева, текста, правил, деклараций, ссылок и изображений. | Ожидает |
| ASB-UAT-18 | Валидный и невалидный черновик, отключение блока без удаления исходника, повторное открытие. | Ожидает |
| ASB-UAT-19 | Нативный лимит MyBB, контроль хеша, внешний edit, одновременная публикация и fallback. | Ожидает |
| ASB-UAT-20 | ACP-переключатель, Disable/Enable ASB, работоспособность без AA/ATF/AE. | Ожидает |
| ASB-UAT-21 | Скрытые подписи, настройки просмотра изображений пользователя и гостя. | Ожидает |
| ASB-UAT-22 | Theme/File, контекстные ассеты и вывод повторных подписей без запросов на эффект или CSS-правило. | Ожидает |
