<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

final class BusinessTableMigrator
{
    public function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $this->tableName();
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tradeName VARCHAR(150) NOT NULL DEFAULT '',
            businessName VARCHAR(150) NOT NULL DEFAULT '',
            businessAddress VARCHAR(255) NOT NULL DEFAULT '',
            ruc VARCHAR(13) NOT NULL DEFAULT '',
            iconUrl VARCHAR(255) NOT NULL DEFAULT '',
            signature TEXT NOT NULL,
            secretKey TEXT NOT NULL,
            environment VARCHAR(20) NOT NULL DEFAULT '',
            apiBaseUrl VARCHAR(255) NOT NULL DEFAULT '',
            taxTypeCode VARCHAR(10) NOT NULL DEFAULT '',
            taxCatalogId BIGINT UNSIGNED NOT NULL DEFAULT 0,
            paymentMethodCode VARCHAR(10) NOT NULL DEFAULT '01',
            taxPercentageCode VARCHAR(10) NOT NULL DEFAULT '',
            branch VARCHAR(10) NOT NULL DEFAULT '',
            emissionPoint VARCHAR(10) NOT NULL DEFAULT '',
            sequential VARCHAR(9) NULL,
            obligatedAccounting VARCHAR(2) NOT NULL DEFAULT 'NO',
            createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$charsetCollate};";

        dbDelta($sql);
        $this->syncMissingColumns($tableName);
    }

    private function syncMissingColumns(string $tableName): void
    {
        $this->addColumnIfMissing($tableName, 'tradeName', "VARCHAR(150) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'businessName', "VARCHAR(150) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'businessAddress', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'ruc', "VARCHAR(13) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'iconUrl', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'signature', 'TEXT NOT NULL');
        $this->addColumnIfMissing($tableName, 'secretKey', 'TEXT NOT NULL');
        $this->addColumnIfMissing($tableName, 'environment', "VARCHAR(20) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'apiBaseUrl', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'taxTypeCode', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'taxCatalogId', 'BIGINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addColumnIfMissing($tableName, 'paymentMethodCode', "VARCHAR(10) NOT NULL DEFAULT '01'");
        $this->addColumnIfMissing($tableName, 'taxPercentageCode', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'branch', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'emissionPoint', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'sequential', 'VARCHAR(9) NULL');
        $this->addColumnIfMissing($tableName, 'obligatedAccounting', "VARCHAR(2) NOT NULL DEFAULT 'NO'");
        $this->addColumnIfMissing($tableName, 'createdAt', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
        $this->addColumnIfMissing(
            $tableName,
            'updatedAt',
            'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
        );
    }

    private function addColumnIfMissing(string $tableName, string $columnName, string $definition): void
    {
        global $wpdb;

        $existingColumn = $wpdb->get_var(
            $wpdb->prepare("SHOW COLUMNS FROM {$tableName} LIKE %s", $columnName)
        );

        if ($existingColumn !== null) {
            return;
        }

        $wpdb->query("ALTER TABLE {$tableName} ADD COLUMN {$columnName} {$definition}");
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcBusiness';
    }
}
