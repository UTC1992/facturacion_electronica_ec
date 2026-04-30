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
                '%s',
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
            "SELECT id, tradeName, businessName, businessAddress, ruc, iconUrl, signature, secretKey, environment, apiBaseUrl, taxTypeCode, taxCatalogId, paymentMethodCode, branch, emissionPoint, sequential, obligatedAccounting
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
                '%s',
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
            'businessAddress' => $businessData->businessAddress,
            'ruc' => $businessData->ruc,
            'iconUrl' => $businessData->iconUrl,
            'signature' => $businessData->signature,
            'secretKey' => $businessData->secretKey,
            'environment' => $businessData->environment,
            'apiBaseUrl' => $businessData->apiBaseUrl,
            'taxTypeCode' => $businessData->taxTypeCode,
            'taxCatalogId' => $businessData->taxCatalogId,
            'paymentMethodCode' => $businessData->paymentMethodCode,
            'branch' => $this->normalizeThreeDigits($businessData->branch),
            'emissionPoint' => $this->normalizeThreeDigits($businessData->emissionPoint),
            'sequential' => $businessData->sequential,
            'obligatedAccounting' => $businessData->obligatedAccounting,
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
            (string) ($row['businessAddress'] ?? ''),
            (string) ($row['ruc'] ?? ''),
            (string) ($row['iconUrl'] ?? ''),
            (string) ($row['signature'] ?? ''),
            (string) ($row['secretKey'] ?? ''),
            (string) ($row['environment'] ?? ''),
            (string) ($row['apiBaseUrl'] ?? ''),
            (string) ($row['taxTypeCode'] ?? ''),
            isset($row['taxCatalogId']) ? (int) $row['taxCatalogId'] : 0,
            (string) ($row['paymentMethodCode'] ?? '01'),
            (string) ($row['branch'] ?? ''),
            (string) ($row['emissionPoint'] ?? ''),
            $sequential !== null ? (string) $sequential : null,
            (string) ($row['obligatedAccounting'] ?? 'NO')
        );
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcBusiness';
    }

    private function normalizeThreeDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 3) {
            $digits = substr($digits, -3);
        }

        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }
}
