<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

final class TaxCatalogTableMigrator
{
    public function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $tableName = $this->tableName();
        $charsetCollate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(10) NOT NULL,
            label VARCHAR(80) NOT NULL,
            rateDecimal DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
            createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uqCode (code)
        ) {$charsetCollate};";

        dbDelta($sql);
        $this->seedCatalog();
    }

    private function seedCatalog(): void
    {
        global $wpdb;

        $rows = [
            ['code' => '0', 'label' => '0%', 'rateDecimal' => 0.0000],
            ['code' => '2', 'label' => '12%', 'rateDecimal' => 0.1200],
            ['code' => '3', 'label' => '14%', 'rateDecimal' => 0.1400],
            ['code' => '4', 'label' => '15%', 'rateDecimal' => 0.1500],
            ['code' => '5', 'label' => '5%', 'rateDecimal' => 0.0500],
            ['code' => '6', 'label' => 'No objeto de impuesto', 'rateDecimal' => 0.0000],
            ['code' => '7', 'label' => 'Exento de IVA', 'rateDecimal' => 0.0000],
            ['code' => '8', 'label' => 'IVA diferenciado', 'rateDecimal' => 0.0000],
            ['code' => '10', 'label' => '13%', 'rateDecimal' => 0.1300],
        ];

        foreach ($rows as $row) {
            $exists = $wpdb->get_var(
                $wpdb->prepare("SELECT id FROM {$this->tableName()} WHERE code = %s LIMIT 1", $row['code'])
            );
            if ($exists !== null) {
                continue;
            }

            $wpdb->insert(
                $this->tableName(),
                $row,
                ['%s', '%s', '%f']
            );
        }
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcTaxCatalog';
    }
}
