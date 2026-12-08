# AFE — ручная dev-сборка и проверка пакета

GitHub Actions собирает `af-engine`. Для настройки ключа и проверки скачанного комплекта на доверенной рабочей машине нужны OpenSSL 3.x и Python 3.10 или новее. Команды ниже используют POSIX shell. На Linux используйте пакеты своего дистрибутива, на macOS при необходимости установите OpenSSL 3 и Python через Homebrew и добавьте OpenSSL 3 в PATH. На Windows можно использовать Ubuntu в WSL. Проверьте инструменты командами `openssl version` и `python3 --version`. Rust, Cargo и доступ к VPS не требуются.

## 1. Создайте dev-ключ

В приватном каталоге вне Git checkout выполните:

```sh
umask 077
mkdir afe-dev-keys
cd afe-dev-keys
openssl genpkey -algorithm ED25519 -out afe-dev-private.pem
openssl pkey -in afe-dev-private.pem -pubout -out afe-dev-public.pem
```

Сохраните приватный PEM в защищённом хранилище владельца с защищённой резервной копией. Передайте его только в GitHub Environment secret. Удалите обычную рабочую копию после загрузки и переноса в хранилище. Публичный PEM можно передавать, а его fingerprint следует сверять по отдельному удостоверенному каналу. Для будущего production нужен отдельный ключ.

Получите ID и Base64 открытого ключа из публичного PEM проверенной копией скрипта из рассмотренной ревизии `main`. Копируйте скрипт из репозитория отдельно от артефакта.

```sh
python3 /path/to/afe-release-artifact.py public-info afe-dev-public.pem
```

## 2. Закрепите независимый dev-keyring

Создайте вне скачанного комплекта `afe-dev-keyring.json`. Вставьте оба значения из `public-info`, замените временные заполнители действительными отметками UTC вида `YYYY-MM-DDTHH:MM:SSZ`.

```json
{
  "keyring_version": 1,
  "channel": "dev",
  "issued_at": "<UTC начала действия политики>",
  "expires_at": "<UTC окончания, не позднее чем через 7 суток>",
  "minimum_engine_version": "0.1.0",
  "revoked_key_ids": [],
  "keys": [
    {
      "key_id": "<поле key_id из public-info>",
      "public_key_base64": "<поле public_key_base64 из public-info>",
      "not_before": "<UTC начала доверия ключу до запуска CI>",
      "not_after": "<UTC окончания доверия ключу>"
    }
  ]
}
```

Удерживайте последнюю подтверждённую копию политики и передавайте её получателям по удостоверенному административному каналу независимо от ZIP. Сверяйте ID ключа по второму доверенному каналу. Обновляйте политику до истечения срока. [Сроки, ротация и отзыв](AFE_RELEASE_MANIFEST_V1.md#ed25519-и-модель-доверия)

## 3. Настройте защищённое подписание на GitHub

1. Защитите `main` правилами ветки или ruleset. Предусмотрите проверку изменений workflow и скрипта, запрет force-push и удалений. Ограничьте обход защит.
2. Откройте **Settings → Environments → New environment**, создайте `afe-dev-signing`. В правилах deployment branches установите **Selected branches and tags** и разрешите только ветку `main`. Укажите **Required reviewers** и запрет самостоятельного одобрения, если это доступно для репозитория. Проверяющий перед одобрением сверяет SHA `main`, успешную ABI-стадию и ожидаемый запуск.
3. В том же Environment создайте secret `AFE_DEV_SIGNING_PRIVATE_KEY` со всем многострочным содержимым `afe-dev-private.pem`, включая строки BEGIN и END. Не помещайте PEM в repository variables или repository secrets.
4. В том же Environment создайте variable `AFE_DEV_SIGNING_KEY_ID` с точным `key_id` из `public-info`. Сверьте его с доверенной копией keyring.
5. После настройки защит добавьте **Settings → Secrets and variables → Actions → Variables → New repository variable** с именем `AFE_DEV_SIGNING_CONFIGURED` и значением `true`. Этот переключатель позволяет безопасно выполнить build/ABI до готовности Environment. Workflow также требует, чтобы GitHub помечал ref как защищённый. Отключите переключатель при отзыве или сбое политики.

## 4. Запустите workflow и скачайте пакет

1. Когда файл workflow появится в `main`, откройте **Actions → AFE Early Trusted Dev Build → Run workflow**, выберите `main` и подтвердите запуск. У workflow нет пользовательских параметров.
2. Проверьте **A — Build** и **B — ABI Verification and Packaging**. Обязательные команды `version` и `capabilities` запускаются в CI после статической проверки ELF. Если для Environment настроено одобрение, проверьте исходный SHA и подтвердите **C/D — Protected Signing and Artifact Delivery**.
3. После успешной C/D возьмите ссылку из **Summary** либо скачайте в разделе **Artifacts** пакет `afe-<версия>-dev-<commit>-<run_id>.<attempt>-linux-x86_64-gnu`. Хранение итогового ZIP — 7 дней. Summary содержит release ID, commit, платформу, payload SHA-256, key ID и GLIBC.
4. Для повторной попытки запустите workflow заново или выберите **Re-run all jobs**. Подписание кандидата из предыдущей попытки того же run блокируется.

`internal-unsigned-afe-*` — промежуточные CI-артефакты со сроком хранения 1 день. Они не предназначены для проверки на сервере. `SIGNING_BLOCKED` либо отсутствие успешной C/D означает, что доверенный пакет не выдан, даже если сборка и ABI уже прошли.

## 5. Проверьте скачанный результат

Скачайте ZIP в закрытый каталог вне сайта. Для внешнего ZIP ожидается не более 17 МиБ и ровно три файла верхнего уровня без ссылок и вложенных путей. Извлеките в новый закрытый каталог только `manifest.json`, `manifest.sig` и `payload.tar.gz`. Подпись и payload сохраняйте без преобразований. Для проверки используйте независимо полученные скрипт и политику.

```sh
python3 /path/to/afe-release-artifact.py verify /path/to/bundle /path/to/afe-dev-keyring.json
```

Скрипт сверяет подпись Ed25519, срок действия и отзыв ключа, SHA-256, размер архива и точный состав USTAR с хэшем бинарника. Успех выводится как `Verified <release-id>`. Сверьте release ID и payload SHA-256 с GitHub Actions Summary, а `source_commit` и `build` из manifest — с выбранным запуском. При ошибке или устаревшей политике остановитесь. Эта процедура не запускает бинарник. Размещение и запуск в контуре форума относятся к этапу после Engine Security Guard.
