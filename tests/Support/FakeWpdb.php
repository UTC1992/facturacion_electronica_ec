<?php

declare(strict_types=1);

namespace Tests\Support;

final class FakeWpdb
{
    public string $prefix = 'wp_';

    /**
     * @var array<int, array{id:int, code:string, label:string, rateDecimal:string}>
     */
    public array $catalogRows = [
        ['id' => 1, 'code' => '2', 'label' => 'IVA 15', 'rateDecimal' => '0.1500'],
        ['id' => 2, 'code' => '0', 'label' => 'IVA 0', 'rateDecimal' => '0.0000'],
    ];

    public function prepare(string $query, int $id): string
    {
        return str_replace('%d', (string) $id, $query);
    }

    /**
     * @return array<int, array{id:int, code:string, label:string, rateDecimal:string}>
     */
    public function get_results(string $query, string $outputType = 'ARRAY_A'): array
    {
        if (stripos($query, 'facturacionEcTaxCatalog') !== false) {
            return $this->catalogRows;
        }

        return [];
    }

    /**
     * @return array{id:int, code:string, label:string, rateDecimal:string}|null
     */
    public function get_row(string $query, string $outputType = 'ARRAY_A'): ?array
    {
        if (preg_match('/WHERE id = (\d+)/i', $query, $matches) !== 1) {
            return null;
        }

        $id = (int) $matches[1];
        foreach ($this->catalogRows as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }
}
