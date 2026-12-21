# AdvancedGameEngine — интеграции

AGE PHP-координатор AFE Rust workspace engine/. Владеет Guard/ACL, trust, signed releases, installer, management, updater, Portable stdin/stdout; Service планируется. Installed runtime inc/plugins/advancedfunctionality/engine/ сохраняется при PHP deploy. Один site UID, без root/new users, HTTP fail closed. PHP авторизует, Rust вычисляет; будущие KB/CS/Inventory/Balance adapters только по owner contracts, ACS самостоятельный. 2.08 принята 12/12, 2.09 код есть; Infrastructure Ready NOT_VERIFIED, нужен второй signed release.

Карта исторически обнаруженных связей (не декларация hard dependencies): AFE (engine/), AF core; будущие KB/CS/Inventory/Balance. Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [AFE_ACP_UX_GUIDELINES.md](../../afe/AFE_ACP_UX_GUIDELINES.md)
- [AFE_AUTOMATIC_PRODUCTION_TRUST_RENEWAL.md](../../afe/AFE_AUTOMATIC_PRODUCTION_TRUST_RENEWAL.md)
- [AFE_AUTOMATIC_RUNTIME_PROTECTION.md](../../afe/AFE_AUTOMATIC_RUNTIME_PROTECTION.md)
- [AFE_AUTOMATIC_SECURITY_MAINTENANCE.md](../../afe/AFE_AUTOMATIC_SECURITY_MAINTENANCE.md)
- [AFE_DATABASE_ARCHITECTURE.md](../../afe/AFE_DATABASE_ARCHITECTURE.md)
- [AFE_DEPLOYMENT_SPECIFICATION.md](../../afe/AFE_DEPLOYMENT_SPECIFICATION.md)
- [AFE_DESIGN_DECISIONS.md](../../afe/AFE_DESIGN_DECISIONS.md)
- [AFE_DEV_BUILD_GUIDE.md](../../afe/AFE_DEV_BUILD_GUIDE.md)
- [AFE_DISTRIBUTION_READINESS.md](../../afe/AFE_DISTRIBUTION_READINESS.md)
- [AFE_ENGINE_MANAGEMENT.md](../../afe/AFE_ENGINE_MANAGEMENT.md)
- [AFE_ENGINE_SECURITY_GUARD.md](../../afe/AFE_ENGINE_SECURITY_GUARD.md)
- [AFE_ENVIRONMENT_REQUIREMENTS_GUIDE.md](../../afe/AFE_ENVIRONMENT_REQUIREMENTS_GUIDE.md)
- [AFE_FIRST_RUN_GUIDE.md](../../afe/AFE_FIRST_RUN_GUIDE.md)
- [AFE_GUARD_REATTESTATION.md](../../afe/AFE_GUARD_REATTESTATION.md)
- [AFE_HOSTING_INDEPENDENT_SECURITY_ADMISSION.md](../../afe/AFE_HOSTING_INDEPENDENT_SECURITY_ADMISSION.md)
- [AFE_HTTP_PROTECTION_GUIDE.md](../../afe/AFE_HTTP_PROTECTION_GUIDE.md)
- [AFE_INSTALLER_BACKEND.md](../../afe/AFE_INSTALLER_BACKEND.md)
- [AFE_INSTALLER_UI.md](../../afe/AFE_INSTALLER_UI.md)
- [AFE_INTEGRATION_CONTRACTS.md](../../afe/AFE_INTEGRATION_CONTRACTS.md)
- [AFE_MASTER_SPECIFICATION.md](../../afe/AFE_MASTER_SPECIFICATION.md)
- [AFE_PERSISTENT_PRIVATE_BOUNDARY_TRUST.md](../../afe/AFE_PERSISTENT_PRIVATE_BOUNDARY_TRUST.md)
- [AFE_PHP_RELEASE_VERIFICATION.md](../../afe/AFE_PHP_RELEASE_VERIFICATION.md)
- [AFE_PORTABLE_PROCESS_TRANSPORT.md](../../afe/AFE_PORTABLE_PROCESS_TRANSPORT.md)
- [AFE_PRODUCTION_RELEASE_GUIDE.md](../../afe/AFE_PRODUCTION_RELEASE_GUIDE.md)
- [AFE_PRODUCTION_TRUST_POLICY.md](../../afe/AFE_PRODUCTION_TRUST_POLICY.md)
- [AFE_PROTOCOL_V1.md](../../afe/AFE_PROTOCOL_V1.md)
- [AFE_RELEASE_MANIFEST_V1.md](../../afe/AFE_RELEASE_MANIFEST_V1.md)
- [AFE_RUNTIME_PLACEMENT.md](../../afe/AFE_RUNTIME_PLACEMENT.md)
- [AFE_SECURITY_EVIDENCE_DISCOVERY.md](../../afe/AFE_SECURITY_EVIDENCE_DISCOVERY.md)
- [AFE_SECURITY_SPECIFICATION.md](../../afe/AFE_SECURITY_SPECIFICATION.md)
- [AFE_SYSTEM_CRON_INTEGRATION.md](../../afe/AFE_SYSTEM_CRON_INTEGRATION.md)
- [AFE_TECHNICAL_ARCHITECTURE.md](../../afe/AFE_TECHNICAL_ARCHITECTURE.md)
- [AFE_UPDATER_AND_ROLLBACK.md](../../afe/AFE_UPDATER_AND_ROLLBACK.md)
- [AFE_2_07_3_ACCEPTANCE.md](../../design/afe/AFE_2_07_3_ACCEPTANCE.md)
- [AFE_2_08_ACCEPTANCE.md](../../design/afe/AFE_2_08_ACCEPTANCE.md)
- [AFE_2_09_IMPLEMENTATION.md](../../design/afe/AFE_2_09_IMPLEMENTATION.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

[Пространственный контракт ACS Tactical](../../design/acs/ACS_TACTICAL_SPECIFICATION.md#граница-пространственных-вычислений) — утверждённое направление. Rust выполняет пространственные вычисления через версионированную capability. PHP ACS владеет игровым состоянием и транзакциями. [AdvancedPets](../advancedpets/INTEGRATIONS.md) может использовать вычисления AFE по доказанной потребности.

[ACS Spatial Engine](../../afe/AFE_SPATIAL_ARCHITECTURE.md) — первый утверждённый вычислительный модуль. AGE владеет admission и обоими транспортами. Portable используется первым для изолированной проверки, Service — целевой режим интерактивного Tactical. [Очереди Foundation, Spatial и Game Runtime](../../ROADMAP.md#afe--advancedgameengine--rust) разделяют разработку и установленную приёмку.
