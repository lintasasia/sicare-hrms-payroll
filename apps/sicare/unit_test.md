# Laporan Suite Unit Test & Quality Gates — siCare Monorepo

> **Arsitektur:** Multi-Project PHP 8.3+ Monorepo (`packages/php-core`, `apps/sicare`, `apps/api`, `apps/cli`)
> **Test Runner:** PHPUnit 11.x (`pnpm run test:core`, `pnpm run test:api`, `pnpm run test:cli`, `pnpm run test:sicare`)

---

## Ringkasan Suite Multi-Project

| No  | Project Monorepo    | Lokasi Konfigurasi PHPUnit                                             | Cakupan Pengujian                                                                                   | Perintah Eksekusi      |
| --- | ------------------- | ---------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ---------------------- |
| 1   | `packages/php-core` | [`packages/php-core/phpunit.xml`](../../packages/php-core/phpunit.xml) | Resolusi `sicare_app_path()`, autoload `App\`, JWT HS256, `SchemaHealer`, `PayrollService`          | `pnpm run test:core`   |
| 2   | `apps/api`          | [`apps/api/phpunit.xml`](../api/phpunit.xml)                           | `/api/v1/health`, auth `X-API-Key`, validasi JSON payload, sync absensi & webhook Finance ERP       | `pnpm run test:api`    |
| 3   | `apps/cli`          | [`apps/cli/phpunit.xml`](../cli/phpunit.xml)                           | `list`, `health`, invalid command handling, eksekusi biner [`bin/sicare`](../cli/bin/sicare)        | `pnpm run test:cli`    |
| 4   | `apps/sicare`       | [`apps/sicare/phpunit.xml`](./phpunit.xml)                             | Domain HRMS (Auth, Attendance, Leave, Payroll, Helpers, User Model, Clean Code) + 6 Workspace Suite | `pnpm run test:sicare` |

---

## Daftar Test Class di `apps/sicare/tests/Unit/`

| No  | Test Class                           | File Test                                                                                                                      | Target Utama                                                                                                     |
| --- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------- |
| 1   | `AuthServiceTest`                    | [`tests/Unit/Services/AuthServiceTest.php`](./tests/Unit/Services/AuthServiceTest.php)                                         | [`AuthService.php`](../../packages/php-core/src/Services/AuthService.php)                                        |
| 2   | `AttendanceServiceTest`              | [`tests/Unit/Services/AttendanceServiceTest.php`](./tests/Unit/Services/AttendanceServiceTest.php)                             | [`AttendanceService.php`](../../packages/php-core/src/Services/AttendanceService.php)                            |
| 3   | `LeaveServiceTest`                   | [`tests/Unit/Services/LeaveServiceTest.php`](./tests/Unit/Services/LeaveServiceTest.php)                                       | [`LeaveService.php`](../../packages/php-core/src/Services/LeaveService.php)                                      |
| 4   | `PayrollServiceTest`                 | [`tests/Unit/Services/PayrollServiceTest.php`](./tests/Unit/Services/PayrollServiceTest.php)                                   | [`PayrollService.php`](../../packages/php-core/src/Services/PayrollService.php)                                  |
| 5   | `PerformanceAndQueryEfficiencyTest`  | [`tests/Unit/Services/PerformanceAndQueryEfficiencyTest.php`](./tests/Unit/Services/PerformanceAndQueryEfficiencyTest.php)     | SLA performa menu < 1 detik & prepared statements terindeks                                                      |
| 6   | `HelpersTest`                        | [`tests/Unit/Helpers/HelpersTest.php`](./tests/Unit/Helpers/HelpersTest.php)                                                   | [`helpers.php`](../../packages/php-core/src/helpers.php)                                                         |
| 7   | `UserModelTest`                      | [`tests/Unit/Models/UserModelTest.php`](./tests/Unit/Models/UserModelTest.php)                                                 | [`User.php`](../../packages/php-core/src/Models/User.php)                                                        |
| 8   | `CleanCodeComplianceTest`            | [`tests/Unit/Quality/CleanCodeComplianceTest.php`](./tests/Unit/Quality/CleanCodeComplianceTest.php)                           | Kepatuhan PSR-4, PHPDoc, type hints, SRP, & nol sisa debug di `apps/sicare/app` & `packages/php-core/src`        |
| 9   | `MonorepoWorkspaceStandardsTest`     | [`tests/Unit/Workspace/MonorepoWorkspaceStandardsTest.php`](./tests/Unit/Workspace/MonorepoWorkspaceStandardsTest.php)         | `.moon/*`, `package.json`, `pnpm-workspace.yaml`, Oxc, EditorConfig, VS Code, `.gitignore`, Conventional Commits |
| 10  | `MonorepoTopologyTest`               | [`tests/Unit/Workspace/MonorepoTopologyTest.php`](./tests/Unit/Workspace/MonorepoTopologyTest.php)                             | Topologi multi-project, dependencies `php-core`, Nginx multi-service, Root Compatibility Bridge, & `README.md`   |
| 11  | `DockerInfrastructureTest`           | [`tests/Unit/Workspace/DockerInfrastructureTest.php`](./tests/Unit/Workspace/DockerInfrastructureTest.php)                     | Modular `compose.yaml` (`include:`), 8 service stacks di `docker/_stacks_/`, Dockerfiles & `.dockerignore`       |
| 12  | `GitHubGovernanceTest`               | [`tests/Unit/Workspace/GitHubGovernanceTest.php`](./tests/Unit/Workspace/GitHubGovernanceTest.php)                             | Template PR/Issue, `setup-sdk/action.yml`, `cleanup.yml`, `ci.yml` matrix & preservasi workflow deploy           |
| 13  | `WorkspaceToolchainVerificationTest` | [`tests/Unit/Workspace/WorkspaceToolchainVerificationTest.php`](./tests/Unit/Workspace/WorkspaceToolchainVerificationTest.php) | Eksekusi live `pnpm format:check`, `pnpm lint:js`, `cleanup:apps`, CLI `sicare`, & API `/api/v1/health`          |
| 14  | `DocsConsistencyTest`                | [`tests/Unit/Workspace/DocsConsistencyTest.php`](./tests/Unit/Workspace/DocsConsistencyTest.php)                               | Validitas seluruh tautan relatif & akurasi path arsitektur di `apps/sicare/docs/` serta dokumen teknis utama     |

---

## Panduan Menjalankan Seluruh Pengujian

```bash
# Workspace linting & formatting (Oxc)
pnpm format:check
pnpm lint:js

# Unit test lintas seluruh project PHP (membutuhkan PHP >= 8.3)
pnpm run test:core
pnpm run test:api
pnpm run test:cli
pnpm run test:sicare
```
