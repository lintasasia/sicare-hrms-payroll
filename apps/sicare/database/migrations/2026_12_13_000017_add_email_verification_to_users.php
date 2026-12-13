<?php

use App\Config\Migration;

class AddEmailVerificationToUsers extends Migration {
    public function up() {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `user_emails` (
                `id` CHAR(36) PRIMARY KEY,
                `user_id` CHAR(36) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `label` VARCHAR(50) DEFAULT 'work',
                `is_primary` TINYINT(1) DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_user_emails_uid` (`user_id`),
                KEY `idx_user_emails_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        if (!$this->tableExists('users')) {
            return;
        }

        if (!$this->columnExists('users', 'email_verified_at')) {
            $this->execute("ALTER TABLE `users` ADD COLUMN `email_verified_at` DATETIME NULL");
            $this->execute("UPDATE `users` SET `email_verified_at` = COALESCE(`created_at`, NOW()) WHERE `email_verified_at` IS NULL");
            echo "Added column and backfilled: users.email_verified_at\n";
        }

        if (!$this->columnExists('users', 'email_verification_token')) {
            $this->execute("ALTER TABLE `users` ADD COLUMN `email_verification_token` VARCHAR(128) NULL");
            echo "Added column: users.email_verification_token\n";
        }

        if (!$this->columnExists('users', 'email_verification_expires_at')) {
            $this->execute("ALTER TABLE `users` ADD COLUMN `email_verification_expires_at` DATETIME NULL");
            echo "Added column: users.email_verification_expires_at\n";
        }

        try {
            $stmtIdx = $this->db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_role_verified' LIMIT 1");
            $stmtIdx->execute();
            if (!$stmtIdx->fetchColumn()) {
                $this->execute("CREATE INDEX `idx_users_role_verified` ON `users` (`role`, `email_verified_at`, `created_at`)");
                echo "Created index: idx_users_role_verified\n";
            }
        } catch (\Throwable $e) {
            // Ignore if index already exists
        }
    }

    public function down() {
        echo "AddEmailVerificationToUsers rollback is a no-op to preserve verification state.\n";
    }
}
