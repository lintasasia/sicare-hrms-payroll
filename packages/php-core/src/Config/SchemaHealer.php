<?php
/**
 * SchemaHealer — Idempotent, version-gated database auto-healer.
 *
 * Ensures missing tables, columns, default settings, and performance indexes
 * are healed automatically once per release version on the first database
 * connection after deploy, with zero DDL queries on subsequent requests.
 */

namespace App\Config;

use PDO;
use Throwable;

class SchemaHealer {
    public const SCHEMA_VERSION = '2.0.2';

    private static bool $checkedThisProcess = false;

    public static function getFlagPath(): string {
        $safeVer = str_replace('.', '_', self::SCHEMA_VERSION);
        $base = function_exists('sicare_app_path') ? sicare_app_path() : dirname(__DIR__, 2);
        return $base . '/storage/framework/cache/schema_v' . $safeVer . '.flag';
    }

    public static function resetProcessCache(): void {
        self::$checkedThisProcess = false;
    }

    public static function ensure(PDO $db): void {
        if (self::$checkedThisProcess) {
            return;
        }
        self::$checkedThisProcess = true;

        $flagPath = self::getFlagPath();
        if (is_file($flagPath)) {
            return;
        }

        try {
            self::healTables($db);
            self::healDefaultSettings($db);
            self::healColumns($db);
            self::healIndexes($db);

            // Only mark healed once core users table exists (avoids locking out fresh empty DB bootstrap)
            if (self::tableExists($db, 'users')) {
                $dir = dirname($flagPath);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                @file_put_contents($flagPath, date('c'));
            }
        } catch (Throwable $e) {
            error_log('SchemaHealer warning: ' . $e->getMessage());
        }
    }

    private static function tableExists(PDO $db, string $table): bool {
        try {
            $stmt = $db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function ensureColumn(PDO $db, string $table, string $column, string $definition): bool {
        if (!self::tableExists($db, $table)) {
            return false;
        }
        try {
            $stmt = $db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
            $stmt->execute([$table, $column]);
            if (!$stmt->fetchColumn()) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                return true;
            }
        } catch (Throwable $e) {
            // Ignore race or unsupported column error
        }
        return false;
    }

    private static function ensureIndex(PDO $db, string $table, string $indexName, string $columnsSql): void {
        if (!self::tableExists($db, $table)) {
            return;
        }
        try {
            $stmt = $db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1");
            $stmt->execute([$table, $indexName]);
            if (!$stmt->fetchColumn()) {
                $db->exec("CREATE INDEX `{$indexName}` ON `{$table}` ({$columnsSql})");
            }
        } catch (Throwable $e) {
            // Ignore if column doesn't exist yet or index already exists
        }
    }

    private static function healTables(PDO $db): void {
        // employment_contracts (with FK fallback)
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS `employment_contracts` (
                `id` CHAR(36) NOT NULL,
                `user_id` CHAR(36) NOT NULL,
                `contract_number` VARCHAR(50) NOT NULL,
                `contract_type` VARCHAR(50) NOT NULL COMMENT 'PKWT, PKWTT, INTERN, PROBATION',
                `start_date` DATE NOT NULL,
                `end_date` DATE DEFAULT NULL COMMENT 'NULL for permanent / PKWTT',
                `status` VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' COMMENT 'ACTIVE, EXPIRED, TERMINATED',
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `contract_number` (`contract_number`),
                KEY `user_id` (`user_id`),
                CONSTRAINT `employment_contracts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS `employment_contracts` (
                    `id` CHAR(36) NOT NULL,
                    `user_id` CHAR(36) NOT NULL,
                    `contract_number` VARCHAR(50) NOT NULL,
                    `contract_type` VARCHAR(50) NOT NULL COMMENT 'PKWT, PKWTT, INTERN, PROBATION',
                    `start_date` DATE NOT NULL,
                    `end_date` DATE DEFAULT NULL COMMENT 'NULL for permanent / PKWTT',
                    `status` VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' COMMENT 'ACTIVE, EXPIRED, TERMINATED',
                    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `contract_number` (`contract_number`),
                    KEY `user_id` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Throwable $inner) {
                // Ignore
            }
        }

        $tables = [
            "CREATE TABLE IF NOT EXISTS `company_holidays` (
                `id` CHAR(36) NOT NULL,
                `holiday_date` DATE NOT NULL,
                `description` VARCHAR(255) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_holiday_date` (`holiday_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `changelogs` (
                `version` VARCHAR(50) PRIMARY KEY,
                `edition` VARCHAR(50) NOT NULL,
                `repo_type` VARCHAR(50) NOT NULL DEFAULT 'monorepo',
                `compiled_date` DATE NOT NULL,
                `migration_level` VARCHAR(100) NOT NULL,
                `summary` LONGTEXT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `global_settings` (
                `key` VARCHAR(100) NOT NULL PRIMARY KEY,
                `value` TEXT NOT NULL,
                `label` VARCHAR(255) NULL,
                `group` VARCHAR(50) DEFAULT 'general',
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `sessions` (
                `id` VARCHAR(255) PRIMARY KEY,
                `user_id` CHAR(36) NULL,
                `ip_address` VARCHAR(45) NULL,
                `user_agent` TEXT NULL,
                `payload` LONGTEXT NOT NULL,
                `last_activity` INT NOT NULL,
                KEY `sessions_user_id_index` (`user_id`),
                KEY `sessions_last_activity_index` (`last_activity`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `login_attempts` (
                `email` VARCHAR(255) NOT NULL,
                `ip_address` VARCHAR(45) NOT NULL,
                `attempts` INT DEFAULT 0,
                `last_attempt_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `locked_until` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`email`, `ip_address`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `login_logs` (
                `id` CHAR(36) PRIMARY KEY,
                `user_id` CHAR(36) NOT NULL,
                `login_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `latitude` DECIMAL(10,7) NULL,
                `longitude` DECIMAL(10,7) NULL,
                `ip_address` VARCHAR(45) NULL,
                `user_agent` TEXT NULL,
                `status` VARCHAR(50) DEFAULT 'Akses Aplikasi'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `audit_logs` (
                `id` CHAR(36) PRIMARY KEY,
                `user_id` CHAR(36) NOT NULL,
                `action` TEXT NOT NULL,
                `table_name` VARCHAR(100) NULL,
                `ip_address` VARCHAR(45) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `portal_applications` (
                `id` CHAR(36) PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `sort_order` INT DEFAULT 0,
                `description` TEXT NULL,
                `logo_url` VARCHAR(255) NULL,
                `icon_material` VARCHAR(100) DEFAULT 'apps',
                `icon_color` VARCHAR(50) DEFAULT '#3b82f6',
                `portal_url` VARCHAR(255) NULL,
                `login_url` VARCHAR(255) NULL,
                `visibility_type` VARCHAR(20) NOT NULL DEFAULT 'global',
                `allowed_roles` TEXT NULL,
                `allowed_departments` TEXT NULL,
                `is_active` TINYINT DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `user_emails` (
                `id` CHAR(36) PRIMARY KEY,
                `user_id` CHAR(36) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `label` VARCHAR(50) DEFAULT 'work',
                `is_primary` TINYINT(1) DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_user_emails_uid` (`user_id`),
                KEY `idx_user_emails_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `legal_document_templates` (
                `id` CHAR(36) PRIMARY KEY,
                `code` VARCHAR(50) NOT NULL UNIQUE,
                `name` VARCHAR(150) NOT NULL,
                `doc_category` VARCHAR(20) NOT NULL DEFAULT 'contract',
                `header_title` VARCHAR(255) NOT NULL,
                `opening_text` TEXT NOT NULL,
                `closing_text` TEXT NOT NULL,
                `numbering_prefix` VARCHAR(100) NOT NULL DEFAULT 'LAT/EmploymentAgreement',
                `is_default_master` TINYINT(1) NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `legal_document_clauses` (
                `id` CHAR(36) PRIMARY KEY,
                `template_id` CHAR(36) NOT NULL,
                `clause_order` INT NOT NULL DEFAULT 1,
                `title` VARCHAR(255) NOT NULL,
                `body` TEXT NOT NULL,
                `is_required` TINYINT(1) NOT NULL DEFAULT 1,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_tpl_order` (`template_id`, `clause_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($tables as $sql) {
            try {
                $db->exec($sql);
            } catch (Throwable $e) {
                // Ignore individual DDL errors
            }
        }

        if (class_exists('\\App\\Services\\LegalDocumentService')) {
            \App\Services\LegalDocumentService::ensureDefaultSeeds($db);
            $tplDir = function_exists('sicare_app_path')
                ? sicare_app_path('public/uploads/templates')
                : dirname(__DIR__, 2) . '/public/uploads/templates';
            if (!is_file($tplDir . '/contract_template.pdf') || !is_file($tplDir . '/mou_template.pdf')) {
                \App\Services\LegalDocumentService::regenerateMasterTemplates($db);
            }
        }
    }

    private static function healDefaultSettings(PDO $db): void {
        if (!self::tableExists($db, 'global_settings')) {
            return;
        }
        $defaults = [
            ['home_radius_m', '100', 'Radius WFH (meter)', 'attendance'],
            ['weekly_holidays', 'Sat,Sun', 'Hari Libur Mingguan', 'attendance'],
            ['checkout_grace_period_min', '30', 'Toleransi Checkout (menit)', 'attendance'],
            ['allow_public_registration', '1', 'Buka Pendaftaran Publik', 'security'],
            ['require_email_verification', '1', 'Wajib Verifikasi Email Kandidat', 'security'],
            ['unverified_purge_hours', '24', 'Batas Auto-Purge Akun Belum Aktivasi (Jam)', 'security'],
            ['turnstile_site_key', '', 'Cloudflare Turnstile Site Key', 'security'],
            ['turnstile_secret_key', '', 'Cloudflare Turnstile Secret Key', 'security'],
        ];
        try {
            $stmt = $db->prepare("INSERT IGNORE INTO `global_settings` (`key`, `value`, `label`, `group`) VALUES (?, ?, ?, ?)");
            foreach ($defaults as $row) {
                $stmt->execute($row);
            }
        } catch (Throwable $e) {
            // Ignore
        }
    }

    private static function healColumns(PDO $db): void {
        self::ensureColumn($db, 'users', 'home_latitude', 'DECIMAL(10,8) NULL');
        self::ensureColumn($db, 'users', 'home_longitude', 'DECIMAL(11,8) NULL');
        self::ensureColumn($db, 'users', 'home_radius_m', 'INT NULL');
        self::ensureColumn($db, 'users', 'onboarding_status', "VARCHAR(50) DEFAULT 'pending'");
        self::ensureColumn($db, 'users', 'is_deleted', 'TINYINT(1) NOT NULL DEFAULT 0');
        if (self::ensureColumn($db, 'users', 'email_verified_at', 'DATETIME NULL')) {
            try {
                $db->exec("UPDATE `users` SET `email_verified_at` = COALESCE(`created_at`, NOW()) WHERE `email_verified_at` IS NULL");
            } catch (Throwable $e) {
                // Ignore
            }
        }
        self::ensureColumn($db, 'users', 'email_verification_token', 'VARCHAR(128) NULL');
        self::ensureColumn($db, 'users', 'email_verification_expires_at', 'DATETIME NULL');

        self::ensureColumn($db, 'employee_attendance', 'clock_out_status', 'VARCHAR(30) NULL AFTER `status`');
        self::ensureColumn($db, 'employee_attendance', 'work_mode_out', 'VARCHAR(20) NULL');

        self::ensureColumn($db, 'job_requisitions', 'icon', "VARCHAR(50) DEFAULT 'work' AFTER `job_description`");
        self::ensureColumn($db, 'job_requisitions', 'card_color', "VARCHAR(50) DEFAULT '#0c145e' AFTER `icon`");
        self::ensureColumn($db, 'job_requisitions', 'logo_url', 'VARCHAR(255) NULL AFTER `card_color`');
    }

    private static function healIndexes(PDO $db): void {
        self::ensureIndex($db, 'users', 'idx_users_role_verified', '`role`, `email_verified_at`, `created_at`');
        self::ensureIndex($db, 'audit_logs', 'idx_audit_created_at', '`created_at`');
        self::ensureIndex($db, 'audit_logs', 'idx_audit_user_created', '`user_id`, `created_at`');
        self::ensureIndex($db, 'employee_payroll', 'idx_payroll_period_user', '`month_year`, `user_id`');
        self::ensureIndex($db, 'employee_attendance', 'idx_att_user_date', '`user_id`, `attendance_date`');
        self::ensureIndex($db, 'employee_leave_requests', 'idx_leave_user_status', '`user_id`, `status`');
        self::ensureIndex($db, 'employee_reimbursement_claims', 'idx_reimb_user_status', '`user_id`, `status`');
        self::ensureIndex($db, 'employment_contracts', 'idx_contracts_user_status', '`user_id`, `status`');
    }
}
