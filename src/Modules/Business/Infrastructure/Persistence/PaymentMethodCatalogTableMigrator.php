<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

final class PaymentMethodCatalogTableMigrator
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
            label VARCHAR(150) NOT NULL,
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
            ['code' => '01', 'label' => 'SIN UTILIZACION DEL SISTEMA FINANCIERO'],
            ['code' => '15', 'label' => 'COMPENSACIÓN DE DEUDAS'],
            ['code' => '16', 'label' => 'TARJETA DE DÉBITO'],
            ['code' => '17', 'label' => 'DINERO ELECTRÓNICO'],
            ['code' => '18', 'label' => 'TARJETA PREPAGO'],
            ['code' => '19', 'label' => 'TARJETA DE CRÉDITO'],
            ['code' => '20', 'label' => 'OTROS CON UTILIZACIÓN DEL SISTEMA FINANCIERO'],
            ['code' => '21', 'label' => 'ENDOSO DE TÍTULOS'],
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
                ['%s', '%s']
            );
        }
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcPaymentMethodCatalog';
    }
}
