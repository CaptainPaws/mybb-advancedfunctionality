# AFE — выпуск production-релиза

Выпуск Rust и автономное подтверждение актуальности имеют отдельные workflows. [Однократная настройка канала политики](AFE_AUTOMATIC_PRODUCTION_TRUST_RENEWAL.md).

Автоматическое обновление установленного AGE использует отдельные ключи и workflow. Для новой сборочной подписи этот release pipeline по-прежнему проверяет политику из доверенного checkout. [Обновление production-доверия](AFE_AUTOMATIC_PRODUCTION_TRUST_RENEWAL.md)

Workflow создаёт черновик GitHub Release из защищённого тега, который вручную выбирает CaptainPaws. Первая версия ядра в workspace — 0.1.0. Версии PHP-аддона, Protocol v1, Release Manifest v1 и ревизия production-политики имеют собственные контракты. Приёмка запуска на WarpRift ожидает AFE-2.07.3.

## 1. Production-ключ и резервная копия

Текущему владельцу повторно создавать ключ не требуется. Перед первым выпуском сверьте опубликованный Key ID с доверенной поставкой AGE. Будущий владелец или оператор ротации может создать новую отдельную пару в Windows PowerShell с установленным доверенным OpenSSL 3.x. Работайте в приватном локальном каталоге вне рабочего дерева и облачной синхронизации. Защитите каталог средствами Windows и используйте только свой аккаунт.

```powershell
openssl genpkey -algorithm ED25519 -out afe-production-private.pem
openssl pkey -in afe-production-private.pem -pubout -out afe-production-public.pem
py -3 .github/scripts/afe-release-artifact.py public-info C:\path\to\afe-production-public.pem
```

Последнюю команду запускайте из доверенного checkout, подставив фактический путь публичного PEM. Храните зашифрованную резервную копию приватного PEM в офлайн-хранилище владельца и проверьте возможность восстановления. В GitHub добавляйте приватный PEM только как секрет Environment. Не сохраняйте его на сервере MyBB, в Git или в артефактах. При ротации сначала обновите закреплённую PHP-политику, затем назначьте новый ключ в GitHub. Подтвердите снимок отзывов и согласуйте интервалы политики перед публичным выпуском. [Production Trust Policy](AFE_PRODUCTION_TRUST_POLICY.md)

## 2. Защита тегов и Environment

1. В GitHub откройте **Settings → Rules → Rulesets → New tag ruleset**. Назовите ruleset точно `AFE production tags`, установите **Active** и включите шаблон `v*` для тегов. В API это должно соответствовать единственному include `refs/tags/v*` и пустому exclude. Включите **Restrict updates** и **Restrict deletions** с пустым bypass list. Workflow сверяет активный ruleset, защищённый ref, точный SHA тега и его принадлежность истории `main`.
2. Для контроля создания тегов настройте отдельный активный ruleset на `v*` с **Restrict creations** и разрешите исключение только доверенному субъекту выпуска. Раздельные rulesets позволяют создать тег, сохранив запрет на последующее перемещение и удаление. Убедитесь, что CaptainPaws может создать новый тег и что исключения первого ruleset пусты.
3. Откройте **Settings → Environments → afe-production-signing**. Сохраните **Required reviewers** с CaptainPaws. Для текущего единственного оператора GitHub должен разрешать одобрение собственного запуска. Отключите возможность обхода правил администраторами, если доступно. В **Deployment branches and tags → Selected branches and tags** добавьте правило типа **Tag** с шаблоном `v*`. После проверки нового правила удалите разрешение `main`, если оно использовалось только для этого релиза. Одноимённое правило типа Branch теги не разрешает.
4. В Environment проверьте secret `AFE_PRODUCTION_SIGNING_PRIVATE_KEY` и variable `AFE_PRODUCTION_SIGNING_KEY_ID`. Текущий ID начинается с `ed25519-86490b3c`. Стадия подписи сверяет полный ID и публичные байты, полученные из secret, с политикой из доверенного checkout.
5. Откройте **Settings → Secrets and variables → Actions → Variables** и создайте repository variable `AFE_PRODUCTION_SIGNING_CONFIGURED` со значением `true`, когда готовы допустить защищённое подписание. Для остановки выпуска выключите переключатель и отмените незавершённые запуски. Включите **immutable releases** в настройках репозитория до решения о публичной публикации, если функция доступна. Workflow отказывается создавать релиз поверх существующего черновика или опубликованной записи.

## 3. Первый запуск и проверка перед одобрением

Обновите локальный `main` после слияния workflow. В PowerShell создайте тег на проверенном SHA. Убедитесь заранее, что версия свободна и совпадает с `engine/Cargo.toml`.

```powershell
git switch main
git pull --ff-only origin main
git rev-parse HEAD
git tag -a v0.1.0 -m "AFE 0.1.0 candidate"
git push origin refs/tags/v0.1.0
gh workflow run afe-production-release.yml --ref v0.1.0
```

В GitHub Actions откройте именно этот запуск. Перед **Review deployments → Approve and deploy** сверьте действующий ruleset тега, SHA на `main`, версию, pinned images, SHA-256 payload и результат двух Ubuntu 22.04 smoke-команд. Manifest кандидата выводится в логе ABI-стадии. Сверьте `channel: production`, `build.ref: refs/tags/v0.1.0`, номера запуска и попытки, GLIBC ≤ 2.35 и требуемую платформу. При несоответствии отклоните deployment. Незавершённый запуск не даёт доверенного релиза. Для повторной попытки запускайте workflow заново целиком, чтобы все артефакты относились к одной попытке.

После одобрения скачайте три файла из подписанного артефакта этого запуска или из черновика. Файлы из internal unsigned артефактов предназначены только для сверки. В один локальный каталог положите ровно `manifest.json`, `manifest.sig` и `payload.tar.gz`, а доверенный production public PEM возьмите отдельно из архива владельца. Проверка в PowerShell использует Python 3 и OpenSSL из PATH:

```powershell
py -3 .github/scripts/afe-release-artifact.py public-info C:\path\to\afe-production-public.pem
py -3 .github/scripts/afe-release-artifact.py verify-production C:\path\to\bundle C:\path\to\afe-production-public.pem
Get-FileHash C:\path\to\bundle\payload.tar.gz -Algorithm SHA256
```

Сверьте полный Key ID с независимо полученным закреплённым ключом. Проверка по PEM удостоверяет подпись, закрытую схему, хэши и содержимое. Проверку текущих отзывов и допуска выполняет AGE по локальной политике. В черновике также есть отдельный `afe-age-php-vX.Y.Z.zip`. Его дерево следует размещать штатным способом поверх совместимой установки AF, сверяя источник PHP с защищённым тегом. Production trust anchor входит в архив. Пользователю для бинарной поставки Cargo, rustc и Docker не нужны.

## 4. Контракт для AFE-2.07

Единственный официальный репозиторий — `CaptainPaws/mybb-advancedfunctionality`. Для онлайн-установки AFE-2.07 использует опубликованные, не черновые, production-выпуски с тегом `vMAJOR.MINOR.PATCH`. Черновики и prerelease исключаются из штатного канала. Выберите ровно по одному asset с именами `manifest.json`, `manifest.sig` и `payload.tar.gz`. Платформа, Release ID, версия, исходный ref и Protocol v1 проверяются по подписанному manifest. Тег должен совпасть с подписанной версией и `build.ref`. PHP ZIP отдельный и не импортируется как бинарный комплект. Offline-импорт получает те же три бинарных файла. Метаданные GitHub используются для поиска, а криптографическое доверие определяется политикой AGE.

## 5. Новая версия, отзыв и публикация

До ручной приёмки AFE-2.07.3 и решения владельца оставьте релиз черновиком. При исправлении уже созданной версии поднимите SemVer ядра, обновите workspace и lockfile по правилам проекта и создайте новый защищённый тег. Не заменяйте файлы в существующем релизе. При компрометации остановите новые запуски, отмените ожидающие и выполняющиеся deployment, удалите скомпрометированный secret, выпустите доверённое PHP-обновление с отзывом ключа и новой ревизией политики. Затем активируйте новый проверенный production-ключ. Ранее опубликованные бинарники с отозванным ключом должны блокироваться актуальной политикой.

Штатное обновление PHP-плагина использует [полный пакет AF](AFE_DISTRIBUTION_READINESS.md). Подписанный бинарный комплект GitHub применяется в первом Installer и в Updater.
