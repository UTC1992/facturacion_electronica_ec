<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\Persistence;

final class InvoicesTableMigrator
{
    public function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $this->tableName();
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            orderId BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pendiente',
            documentInfoAccessKey VARCHAR(64) NULL,
            documentInfoBusinessName VARCHAR(255) NOT NULL DEFAULT '',
            documentInfoCommercialName VARCHAR(255) NOT NULL DEFAULT '',
            documentInfoBusinessAddress VARCHAR(255) NOT NULL DEFAULT '',
            documentInfoDayEmission VARCHAR(2) NOT NULL DEFAULT '',
            documentInfoMonthEmission VARCHAR(2) NOT NULL DEFAULT '',
            documentInfoYearEmission VARCHAR(4) NOT NULL DEFAULT '',
            documentInfoCodDoc VARCHAR(8) NOT NULL DEFAULT '',
            documentInfoRucBusiness VARCHAR(13) NOT NULL DEFAULT '',
            documentInfoEnvironment VARCHAR(10) NOT NULL DEFAULT '',
            documentInfoTypeEmission VARCHAR(4) NOT NULL DEFAULT '',
            documentInfoEstablishment VARCHAR(10) NOT NULL DEFAULT '',
            documentInfoEstablishmentAddress VARCHAR(255) NOT NULL DEFAULT '',
            documentInfoEmissionPoint VARCHAR(10) NOT NULL DEFAULT '',
            documentInfoSequential VARCHAR(9) NOT NULL DEFAULT '',
            documentInfoObligatedAccounting VARCHAR(10) NOT NULL DEFAULT '',
            customerIdentificationType VARCHAR(8) NOT NULL DEFAULT '',
            customerName VARCHAR(255) NOT NULL DEFAULT '',
            customerDni VARCHAR(20) NOT NULL DEFAULT '',
            customerAddress VARCHAR(255) NOT NULL DEFAULT '',
            paymentTotalWithoutTaxes DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            paymentTotalDiscount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            paymentGratuity DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            paymentTotalAmount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            paymentCurrency VARCHAR(8) NOT NULL DEFAULT '',
            paymentMethodCode VARCHAR(30) NOT NULL DEFAULT '',
            paymentTotalPayment DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            additionalInfoEmail VARCHAR(255) NULL,
            additionalInfoPhone VARCHAR(30) NULL,
            totalsWithTaxTaxCode VARCHAR(10) NULL,
            totalsWithTaxPercentageCode VARCHAR(10) NULL,
            totalsWithTaxTaxableBase DECIMAL(14,2) NULL,
            totalsWithTaxTaxValue DECIMAL(14,2) NULL,
            responseAccessKey VARCHAR(64) NULL,
            responseIsReceived TINYINT(1) NULL,
            responseIsAuthorized TINYINT(1) NULL,
            responseXmlFileSigned LONGTEXT NULL,
            responseErrorType VARCHAR(120) NULL,
            responseErrorStatus INT NULL,
            responseErrorInstance VARCHAR(255) NULL,
            responseErrorCode VARCHAR(80) NULL,
            responseErrorTitle VARCHAR(255) NULL,
            responseErrorDetail TEXT NULL,
            responseErrorInternalDetail TEXT NULL,
            retriesCount INT UNSIGNED NOT NULL DEFAULT 0,
            lastAttemptAt DATETIME NULL,
            createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idxOrderId (orderId),
            KEY idxStatus (status),
            KEY idxResponseAccessKey (responseAccessKey)
        ) {$charsetCollate};";

        dbDelta($sql);
        $this->syncMissingColumns($tableName);
    }

    private function syncMissingColumns(string $tableName): void
    {
        $this->addColumnIfMissing($tableName, 'orderId', 'BIGINT UNSIGNED NOT NULL');
        $this->addColumnIfMissing($tableName, 'status', "VARCHAR(30) NOT NULL DEFAULT 'pendiente'");
        $this->addColumnIfMissing($tableName, 'documentInfoAccessKey', 'VARCHAR(64) NULL');
        $this->addColumnIfMissing($tableName, 'documentInfoBusinessName', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoCommercialName', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoBusinessAddress', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoDayEmission', "VARCHAR(2) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoMonthEmission', "VARCHAR(2) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoYearEmission', "VARCHAR(4) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoCodDoc', "VARCHAR(8) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoRucBusiness', "VARCHAR(13) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoEnvironment', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoTypeEmission', "VARCHAR(4) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoEstablishment', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoEstablishmentAddress', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoEmissionPoint', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoSequential', "VARCHAR(9) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'documentInfoObligatedAccounting', "VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'customerIdentificationType', "VARCHAR(8) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'customerName', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'customerDni', "VARCHAR(20) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'customerAddress', "VARCHAR(255) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'paymentTotalWithoutTaxes', 'DECIMAL(14,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfMissing($tableName, 'paymentTotalDiscount', 'DECIMAL(14,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfMissing($tableName, 'paymentGratuity', 'DECIMAL(14,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfMissing($tableName, 'paymentTotalAmount', 'DECIMAL(14,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfMissing($tableName, 'paymentCurrency', "VARCHAR(8) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'paymentMethodCode', "VARCHAR(30) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing($tableName, 'paymentTotalPayment', 'DECIMAL(14,2) NOT NULL DEFAULT 0.00');
        $this->addColumnIfMissing($tableName, 'additionalInfoEmail', 'VARCHAR(255) NULL');
        $this->addColumnIfMissing($tableName, 'additionalInfoPhone', 'VARCHAR(30) NULL');
        $this->addColumnIfMissing($tableName, 'totalsWithTaxTaxCode', 'VARCHAR(10) NULL');
        $this->addColumnIfMissing($tableName, 'totalsWithTaxPercentageCode', 'VARCHAR(10) NULL');
        $this->addColumnIfMissing($tableName, 'totalsWithTaxTaxableBase', 'DECIMAL(14,2) NULL');
        $this->addColumnIfMissing($tableName, 'totalsWithTaxTaxValue', 'DECIMAL(14,2) NULL');
        $this->addColumnIfMissing($tableName, 'responseAccessKey', 'VARCHAR(64) NULL');
        $this->addColumnIfMissing($tableName, 'responseIsReceived', 'TINYINT(1) NULL');
        $this->addColumnIfMissing($tableName, 'responseIsAuthorized', 'TINYINT(1) NULL');
        $this->addColumnIfMissing($tableName, 'responseXmlFileSigned', 'LONGTEXT NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorType', 'VARCHAR(120) NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorStatus', 'INT NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorInstance', 'VARCHAR(255) NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorCode', 'VARCHAR(80) NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorTitle', 'VARCHAR(255) NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorDetail', 'TEXT NULL');
        $this->addColumnIfMissing($tableName, 'responseErrorInternalDetail', 'TEXT NULL');
        $this->addColumnIfMissing($tableName, 'retriesCount', 'INT UNSIGNED NOT NULL DEFAULT 0');
        $this->addColumnIfMissing($tableName, 'lastAttemptAt', 'DATETIME NULL');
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

        return $wpdb->prefix . 'facturacionEcInvoices';
    }
}
