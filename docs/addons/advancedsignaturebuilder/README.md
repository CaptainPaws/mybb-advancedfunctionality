# AdvancedSignatureBuilder (`advancedsignaturebuilder`)

Конструктор подписей; префикс `af_asb_`.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedsignaturebuilder/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedsignaturebuilder/advancedsignaturebuilder.php). Доставка frontend: `contextual`; явно найденные routes: `usercp.php`, `apstudio.php`, `studio.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

## ASB-COMPLETE-01 · AdvancedSignatureBuilder 1.1.0

В UserCP в секции «Композиция и эффекты» настройте расположение изображений, выравнивание, вид ссылок и эффекты. «Карточка» и «Галерея» поддерживают изображения слева, справа, сверху и снизу. На узком контейнере боковая раскладка складывается в одну колонку. Переключатель ширины предпросмотра ограничивает реальную ширину области при доступном месте. Цвета, рамки, фон, маска и типографика следуют применимым настройкам ATF и AdvancedAppearance.

### Обновление через ACP

1. Загрузите файлы пакета и выполните штатный Update для AdvancedSignatureBuilder 1.1.0 в ACP → AdvancedFunctionality. Если аддон отключён, используйте штатный Enable после обновления.
2. В диагностике CSS проверьте источники `signature_builder_ui` и `signature_view` для активной темы. Update вызывает штатную синхронизацию Theme/File.
3. Чтобы включить пользовательский код, откройте группу настроек AdvancedSignatureBuilder и включите «Разрешить ограниченный HTML/CSS в подписях». Значение по умолчанию — «Нет». После включения применяется действующее право редактирования подписи. Для HTML требуется расширение PHP DOM. Существующая настройка CSP форума определяет применение скомпилированных inline-стилей.
4. Выполните [ASB-UAT-01–22](INTEGRATIONS.md#asb-uat-0122). До установленной приёмки оставьте пользовательский код выключенным.

### Пользовательский код

Используйте закрытые теги в нижнем регистре. Для переноса используйте `<br />`, для символа `&` — `&amp;`. Разрешены `div span p strong em b i u s br blockquote ul ol li a`. Класс начинается с `sig-user-`, за ним следует строчная латинская буква и до 31 строчной буквы, цифры или дефиса. До четырёх классов на элемент. Для `a` нужен корректный HTTP(S) `href` и текстовая подпись ссылки. Изображения добавляются через обычные поля ASB.

```html
<p class="sig-user-note"><strong>Гильдия картографов</strong> · Архив открыт</p>
```

```css
.sig-user-note { color: accent; text-align: center; padding: 0.5rem; }
```

В каждом CSS-правиле один селектор класса. Допустимые свойства и значения:

| Свойства | Значения |
| --- | --- |
| `text-align` | `left`, `center`, `right`, `start`, `end` |
| `font-weight`, `font-style`, `text-decoration` | `normal`, `bold`, веса 100–900 с шагом 100. Наклон `normal` или `italic`. Декорации `none`, `underline`, `line-through`. |
| `font-size`, `line-height` | 0.75–1.5 `rem` и безразмерный интервал от 1 до 2.99. Для дробей до двух знаков. |
| `color`, `border-color` | RGB в виде `#abc` или `#aabbcc`, `currentColor` или `accent` из действующей темы. |
| `margin-block`, `padding`, `gap`, `border-radius` | Одно значение `0` или от 0 до 2 `rem`. Внутренний отступ также ограничен 5% ширины. |
| `border-width`, `border-style` | `0` или 1–3 `px`. Стиль `none`, `solid`, `dashed`, `dotted`. |
| `display`, `flex-direction`, `justify-content`, `align-items` | `block`, `inline`, `inline-block`, `flex`. Направление `row` или `column`. Выравнивание `start`, `center`, `end`; также `space-between` для `justify-content` и `stretch` для `align-items`. |

Исходники ограничены 8 КиБ HTML, 4 КиБ CSS, 64 элементами, восемью уровнями вложенности, 32 правилами и 128 декларациями. Содержимое блока учитывается в лимитах текста, ссылок и нативной подписи. Свойства вне таблицы, селекторы чужих элементов и JavaScript запрещены. Снимите «Использовать блок в подписи», чтобы оставить исходники в черновике или опубликованной модели. Недопустимый исходник можно сохранить как черновик в пределах технических лимитов. При ошибке опубликовать блок нельзя.
