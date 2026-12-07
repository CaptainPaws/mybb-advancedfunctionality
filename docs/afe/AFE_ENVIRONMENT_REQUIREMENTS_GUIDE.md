# AFE — требования PHP и помощь по окружению

В ACP откройте AGE → «Диагностика окружения» → «Требования PHP и помощь». «Как исправить?» рядом с проверкой открывает соответствующий компонент. На вкладке установки показаны ограничения, относящиеся к размещению, доверию к релизу и Portable. После изменения конфигурации нажмите «Повторить проверку PHP сайта». Повторная проверка читает текущее окружение и не меняет подтверждение Guard.

| Компонент | Применимость |
| --- | --- |
| Sodium, JSON, Hash | Проверка доверия к релизу. Sodium также используется для применимых подписанных доказательств хостинга. |
| POSIX и файловые функции | Подготовка и проверка размещения. |
| MySQLi | Установки MyBB с драйвером MySQLi. |
| cURL и DNS | Автоматическая проверка HTTP для встроенного размещения. |
| zlib | Проверка полного пакета с архивом, если она выполняется. |
| Функции процессов и потоков | Диагностический запуск и Portable. |
| OpenSSL | Дополнительная возможность окружения. Ed25519 в AGE выполняется через Sodium. |

Загрузка расширения, доступность функции и успех операции отображаются раздельно. В ACP AGE проверяет Ed25519 через существующий backend на открытом векторе RFC 8032, раздел 7.1, тест 1. Проверка должна принять эталонную подпись и отклонить изменение сообщения и подписи. Результат относится к PHP, обслуживающему ACP. Для конкретного релиза действуют обычные проверки доверия. [RFC 8032](https://www.rfc-editor.org/rfc/rfc8032#section-7.1)

## Панели и официальная документация

| Панель | Где искать |
| --- | --- |
| FASTPANEL | PHP → используемая версия → модули. [PHP Settings and Modules](https://fastpanel.wiki/php/) |
| cPanel / CloudLinux | Select PHP Version → Extensions, если доступен PHP Selector. [CloudLinux PHP Selector](https://docs.cloudlinux.com/cloudlinuxos/cloudlinux_os_components/#php-selector) |
| WHM | Software → EasyApache 4 → Customize → PHP Extensions. [EasyApache 4 Interface](https://docs.cpanel.net/whm/software/easyapache-4-interface/) |
| Plesk | Tools & Settings → PHP Settings → используемая версия, если панель управляет этой сборкой. [PHP Management](https://docs.plesk.com/en-US/obsidian/administrator-guide/web-hosting/php-management.75145/) |
| DirectAdmin | Select PHP Version и расширения при установленном CloudLinux PHP Selector. [DirectAdmin PHP Selector](https://docs.directadmin.com/webservices/php/multiple-php.html#cloudlinux-php-selector) |
| ISPmanager | Расширения выбранной сборки PHP в соответствии с редакцией панели. [ISPmanager PHP extensions](https://www.ispmanager.com/docs/ispmanager/php-extensions) |

AGE предоставляет ручной выбор. Проверенного источника сведений о панели в текущей установке нет. SAPI, заголовок Server и структура каталогов не используются для определения панели. На виртуальном хостинге можно скопировать один запрос с версией, SAPI и конкретными ограничениями PHP сайта.

## VPS и PHP CLI

Используйте команды из ACP в терминале, чтобы узнать версию, конфигурацию, список модулей и доступность конкретной функции. При актуальной проверке Cron ACP подставляет подтверждённый путь CLI. В остальных случаях команда использует `php` из PATH. PHP CLI и веб-обработчик могут использовать разные сборки и файлы конфигурации. Проверка сайта выполняется в ACP. Проверка CLI относится к указанному интерпретатору.

Сверьте дистрибутив и поставщика PHP. Имя пакета и способ включения зависят от сборки и обработчика. Некоторые модули встроены. AGE показывает команды только для чтения и не меняет настройки сервера. [Параметры PHP CLI](https://www.php.net/manual/en/features.commandline.options.php)
