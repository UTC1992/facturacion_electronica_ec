<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

final class WpdbPaymentMethodCatalogRepository
{
    /**
     * @return array<int, array{id:int, code:string, label:string}>
     */
    public function all(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT id, code, label FROM {$this->tableName()} ORDER BY id ASC",
            ARRAY_A
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map(
            static fn(array $row): array => [
                'id' => (int) ($row['id'] ?? 0),
                'code' => (string) ($row['code'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
            ],
            $rows
        );
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcPaymentMethodCatalog';
    }
}
