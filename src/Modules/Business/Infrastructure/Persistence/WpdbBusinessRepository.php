<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\Persistence;

use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Domain\BusinessRepository;

final class WpdbBusinessRepository implements BusinessRepository
{
    public function create(BusinessData $businessData): int
    {
        global $wpdb;

        $result = $wpdb->insert(
            $this->tableName(),
            $this->toRow($businessData),
            [
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
            ]
        );

        if ($result === false) {
            return 0;
        }

        return (int) $wpdb->insert_id;
    }

    public function read(): ?BusinessData
    {
        global $wpdb;

        $row = $wpdb->get_row(
            "SELECT id, tradeName, businessName, ruc, iconUrl, signature, secretKey, environment, apiBaseUrl, taxTypeCode, taxCatalogId, branch, emissionPoint, sequential
            FROM {$this->tableName()}
            ORDER BY id DESC
            LIMIT 1",
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        return $this->fromRow($row);
    }

    public function update(int $id, BusinessData $businessData): bool
    {
        global $wpdb;

        $result = $wpdb->update(
            $this->tableName(),
            $this->toRow($businessData),
            ['id' => $id],
            [
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%s',
                '%s',
            ],
            ['%d']
        );

        return $result !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(BusinessData $businessData): array
    {
        return [
            'tradeName' => $businessData->tradeName,
            'businessName' => $businessData->businessName,
            'ruc' => $businessData->ruc,
            'iconUrl' => $businessData->iconUrl,
            'signature' => $businessData->signature,
            'secretKey' => $businessData->secretKey,
            'environment' => $businessData->environment,
            'apiBaseUrl' => $businessData->apiBaseUrl,
            'taxTypeCode' => $businessData->taxTypeCode,
            'taxCatalogId' => $businessData->taxCatalogId,
            'branch' => $businessData->branch,
            'emissionPoint' => $businessData->emissionPoint,
            'sequential' => $businessData->sequential,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function fromRow(array $row): BusinessData
    {
        $sequential = $row['sequential'] ?? null;
        if ($sequential === '') {
            $sequential = null;
        }

        return new BusinessData(
            isset($row['id']) ? (int) $row['id'] : null,
            (string) ($row['tradeName'] ?? ''),
            (string) ($row['businessName'] ?? ''),
            (string) ($row['ruc'] ?? ''),
            (string) ($row['iconUrl'] ?? ''),
            (string) ($row['signature'] ?? ''),
            (string) ($row['secretKey'] ?? ''),
            (string) ($row['environment'] ?? ''),
            (string) ($row['apiBaseUrl'] ?? ''),
            (string) ($row['taxTypeCode'] ?? ''),
            isset($row['taxCatalogId']) ? (int) $row['taxCatalogId'] : 0,
            (string) ($row['branch'] ?? ''),
            (string) ($row['emissionPoint'] ?? ''),
            $sequential !== null ? (string) $sequential : null
        );
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcBusiness';
    }
}
