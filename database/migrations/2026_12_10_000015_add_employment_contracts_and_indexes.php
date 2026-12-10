<?php

use App\Config\Migration;
use App\Config\SchemaHealer;

class AddEmploymentContractsAndIndexes extends Migration {
    public function up() {
        SchemaHealer::resetProcessCache();
        $flag = SchemaHealer::getFlagPath();
        if (is_file($flag)) {
            @unlink($flag);
        }
        SchemaHealer::ensure($this->db);
        echo "SchemaHealer v" . SchemaHealer::SCHEMA_VERSION . " applied (employment_contracts, missing columns, performance indexes).\n";
    }

    public function down() {
        // Non-destructive: keep operational contract data and indexes intact on rollback
        echo "AddEmploymentContractsAndIndexes rollback is a no-op to preserve operational data.\n";
    }
}
