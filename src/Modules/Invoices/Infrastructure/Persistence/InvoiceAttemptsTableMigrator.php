<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\Persistence;

final class InvoiceAttemptsTableMigrator
{
    public function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $this->tableName();
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoiceId BIGINT UNSIGNED NOT NULL,
            orderId BIGINT UNSIGNED NOT NULL,
            triggerType VARCHAR(30) NOT NULL DEFAULT 'manual',
            endpointUsed VARCHAR(40) NOT NULL DEFAULT '/invoice/sign',
            retryMode VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'started',
            requestJson LONGTEXT NULL,
            responseJson LONGTEXT NULL,
            httpStatus INT NULL,
            errorCode VARCHAR(80) NULL,
            errorDetail TEXT NULL,
            responseAccessKey VARCHAR(64) NULL,
            isReceived TINYINT(1) NULL,
            isAuthorized TINYINT(1) NULL,
            startedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            finishedAt DATETIME NULL,
            durationMs INT UNSIGNED NULL,
            PRIMARY KEY (id),
            KEY idxInvoiceId (invoiceId),
            KEY idxOrderId (orderId),
            KEY idxStatus (status)
        ) {$charsetCollate};";

        dbDelta($sql);
        $this->syncMissingColumns($tableName);
    }

    private function syncMissingColumns(string $tableName): void
    {
        $this->addColumnIfMissing($tableName, 'endpointUsed', "VARCHAR(40) NOT NULL DEFAULT '/invoice/sign'");
        $this->addColumnIfMissing($tableName, 'retryMode', 'VARCHAR(30) NULL');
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

        return $wpdb->prefix . 'facturacionEcInvoiceAttempts';
    }
}
