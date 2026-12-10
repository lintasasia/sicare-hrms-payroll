<?php

use App\Config\Migration;
use App\Services\LegalDocumentService;

class CreateLegalDocumentTemplates extends Migration {
    public function up() {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `legal_document_templates` (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->execute("
            CREATE TABLE IF NOT EXISTS `legal_document_clauses` (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        LegalDocumentService::ensureDefaultSeeds($this->db);
        echo "Created legal_document_templates and legal_document_clauses with default seeds.\n";
    }

    public function down() {
        echo "CreateLegalDocumentTemplates rollback is a no-op to preserve HR template data.\n";
    }
}
