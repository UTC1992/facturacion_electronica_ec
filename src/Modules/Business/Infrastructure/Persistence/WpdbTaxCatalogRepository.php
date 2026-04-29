<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

final class WpdbTaxCatalogRepository
{
    /**
     * @return array<int, array{id:int, code:string, label:string, rateDecimal:string}>
     */
    public function all(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT id, code, label, rateDecimal FROM {$this->tableName()} ORDER BY id ASC",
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
                'rateDecimal' => (string) ($row['rateDecimal'] ?? '0.0000'),
            ],
            $rows
        );
    }

    /**
     * @return array{id:int, code:string, label:string, rateDecimal:string}|null
     */
    public function findById(int $id): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT id, code, label, rateDecimal FROM {$this->tableName()} WHERE id = %d LIMIT 1", $id),
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'code' => (string) ($row['code'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
            'rateDecimal' => (string) ($row['rateDecimal'] ?? '0.0000'),
        ];
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcTaxCatalog';
    }
}
