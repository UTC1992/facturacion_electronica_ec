<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\Persistence;

use FacturacionEc\Modules\Invoices\Domain\InvoiceRepository;

final class WpdbInvoiceRepository implements InvoiceRepository
{
    public function createPendingForOrder(int $orderId): int
    {
        global $wpdb;

        if ($orderId <= 0) {
            return 0;
        }

        $existingId = $this->findIdByOrderId($orderId);
        if ($existingId !== null) {
            return $existingId;
        }

        $result = $wpdb->insert(
            $this->tableName(),
            [
                'orderId' => $orderId,
                'status' => 'pendiente',
            ],
            ['%d', '%s']
        );

        if ($result === false) {
            return 0;
        }

        return (int) $wpdb->insert_id;
    }

    public function findIdByOrderId(int $orderId): ?int
    {
        global $wpdb;

        $value = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$this->tableName()} WHERE orderId = %d ORDER BY id DESC LIMIT 1", $orderId)
        );

        if ($value === null) {
            return null;
        }

        return (int) $value;
    }

    public function getSriStatusByOrderId(int $orderId): array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT responseIsReceived, responseIsAuthorized
                FROM {$this->tableName()}
                WHERE orderId = %d
                ORDER BY id DESC
                LIMIT 1",
                $orderId
            ),
            ARRAY_A
        );

        if (!is_array($row)) {
            return ['isReceived' => null, 'isAuthorized' => null];
        }

        return [
            'isReceived' => $row['responseIsReceived'] === null ? null : ((int) $row['responseIsReceived'] === 1),
            'isAuthorized' => $row['responseIsAuthorized'] === null ? null : ((int) $row['responseIsAuthorized'] === 1),
        ];
    }

    public function getSriAccessKeyByOrderId(int $orderId): ?string
    {
        global $wpdb;

        $value = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT responseAccessKey
                FROM {$this->tableName()}
                WHERE orderId = %d
                ORDER BY id DESC
                LIMIT 1",
                $orderId
            )
        );

        if ($value === null) {
            return null;
        }

        $accessKey = trim((string) $value);

        return $accessKey === '' ? null : $accessKey;
    }

    public function getInvoiceNumberByOrderId(int $orderId): ?string
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT documentInfoEstablishment, documentInfoEmissionPoint, documentInfoSequential
                FROM {$this->tableName()}
                WHERE orderId = %d
                ORDER BY id DESC
                LIMIT 1",
                $orderId
            ),
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        $establishment = $this->normalizeThreeDigits((string) ($row['documentInfoEstablishment'] ?? ''));
        $emissionPoint = $this->normalizeThreeDigits((string) ($row['documentInfoEmissionPoint'] ?? ''));
        $sequential = $this->normalizeSequential((string) ($row['documentInfoSequential'] ?? ''));

        if ($establishment === '' || $emissionPoint === '' || $sequential === '') {
            return null;
        }

        return $establishment . '-' . $emissionPoint . '-' . $sequential;
    }

    public function getRequestDataByInvoiceId(int $invoiceId): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    documentInfoAccessKey, documentInfoBusinessName, documentInfoCommercialName, documentInfoBusinessAddress,
                    documentInfoDayEmission, documentInfoMonthEmission, documentInfoYearEmission, documentInfoCodDoc,
                    documentInfoRucBusiness, documentInfoEnvironment, documentInfoTypeEmission, documentInfoEstablishment,
                    documentInfoEstablishmentAddress, documentInfoEmissionPoint, documentInfoSequential, documentInfoObligatedAccounting,
                    customerIdentificationType, customerName, customerDni, customerAddress,
                    paymentTotalWithoutTaxes, paymentTotalDiscount, paymentGratuity, paymentTotalAmount,
                    paymentCurrency, paymentMethodCode, paymentTotalPayment,
                    additionalInfoEmail, additionalInfoPhone,
                    totalsWithTaxTaxCode, totalsWithTaxPercentageCode, totalsWithTaxTaxableBase, totalsWithTaxTaxValue
                FROM {$this->tableName()}
                WHERE id = %d
                LIMIT 1",
                $invoiceId
            ),
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        $additionalInfo = [];
        if ((string) ($row['additionalInfoEmail'] ?? '') !== '') {
            $additionalInfo[] = ['name' => 'email', 'value' => (string) $row['additionalInfoEmail']];
        }
        if ((string) ($row['additionalInfoPhone'] ?? '') !== '') {
            $additionalInfo[] = ['name' => 'phone', 'value' => (string) $row['additionalInfoPhone']];
        }

        $totalsWithTax = [];
        if ((string) ($row['totalsWithTaxTaxCode'] ?? '') !== '') {
            $totalsWithTax[] = [
                'taxCode' => (string) ($row['totalsWithTaxTaxCode'] ?? ''),
                'percentageCode' => (string) ($row['totalsWithTaxPercentageCode'] ?? ''),
                'taxableBase' => (string) ($row['totalsWithTaxTaxableBase'] ?? ''),
                'taxValue' => (string) ($row['totalsWithTaxTaxValue'] ?? ''),
            ];
        }

        return [
            'documentInfo' => [
                'accessKey' => (string) ($row['documentInfoAccessKey'] ?? ''),
                'businessName' => (string) ($row['documentInfoBusinessName'] ?? ''),
                'commercialName' => (string) ($row['documentInfoCommercialName'] ?? ''),
                'businessAddress' => (string) ($row['documentInfoBusinessAddress'] ?? ''),
                'dayEmission' => (string) ($row['documentInfoDayEmission'] ?? ''),
                'monthEmission' => (string) ($row['documentInfoMonthEmission'] ?? ''),
                'yearEmission' => (string) ($row['documentInfoYearEmission'] ?? ''),
                'codDoc' => (string) ($row['documentInfoCodDoc'] ?? ''),
                'rucBusiness' => (string) ($row['documentInfoRucBusiness'] ?? ''),
                'environment' => (string) ($row['documentInfoEnvironment'] ?? ''),
                'typeEmission' => (string) ($row['documentInfoTypeEmission'] ?? ''),
                'establishment' => (string) ($row['documentInfoEstablishment'] ?? ''),
                'establishmentAddress' => (string) ($row['documentInfoEstablishmentAddress'] ?? ''),
                'emissionPoint' => (string) ($row['documentInfoEmissionPoint'] ?? ''),
                'sequential' => (string) ($row['documentInfoSequential'] ?? ''),
                'obligatedAccounting' => (string) ($row['documentInfoObligatedAccounting'] ?? ''),
            ],
            'customer' => [
                'identificationType' => (string) ($row['customerIdentificationType'] ?? ''),
                'customerName' => (string) ($row['customerName'] ?? ''),
                'customerDni' => (string) ($row['customerDni'] ?? ''),
                'customerAddress' => (string) ($row['customerAddress'] ?? ''),
            ],
            'payment' => [
                'totalWithoutTaxes' => (string) ($row['paymentTotalWithoutTaxes'] ?? '0.00'),
                'totalDiscount' => (string) ($row['paymentTotalDiscount'] ?? '0.00'),
                'gratuity' => (string) ($row['paymentGratuity'] ?? '0.00'),
                'totalAmount' => (string) ($row['paymentTotalAmount'] ?? '0.00'),
                'currency' => (string) ($row['paymentCurrency'] ?? ''),
                'paymentMethodCode' => (string) ($row['paymentMethodCode'] ?? ''),
                'totalPayment' => (string) ($row['paymentTotalPayment'] ?? '0.00'),
            ],
            'additionalInfo' => $additionalInfo,
            'totalsWithTax' => $totalsWithTax,
        ];
    }

    public function updateRequestData(
        int $invoiceId,
        array $documentInfo,
        array $customer,
        array $payment,
        array $additionalInfo,
        array $totalsWithTax
    ): bool {
        global $wpdb;

        $email = $this->findAdditionalInfoValue($additionalInfo, 'email');
        $phone = $this->findAdditionalInfoValue($additionalInfo, 'phone');
        $firstTaxTotal = $totalsWithTax[0] ?? [];

        $result = $wpdb->update(
            $this->tableName(),
            [
                'documentInfoAccessKey' => $this->nullableString($documentInfo['accessKey'] ?? ''),
                'documentInfoBusinessName' => sanitize_text_field((string) ($documentInfo['businessName'] ?? '')),
                'documentInfoCommercialName' => sanitize_text_field((string) ($documentInfo['commercialName'] ?? '')),
                'documentInfoBusinessAddress' => sanitize_text_field((string) ($documentInfo['businessAddress'] ?? '')),
                'documentInfoDayEmission' => sanitize_text_field((string) ($documentInfo['dayEmission'] ?? '')),
                'documentInfoMonthEmission' => sanitize_text_field((string) ($documentInfo['monthEmission'] ?? '')),
                'documentInfoYearEmission' => sanitize_text_field((string) ($documentInfo['yearEmission'] ?? '')),
                'documentInfoCodDoc' => sanitize_text_field((string) ($documentInfo['codDoc'] ?? '')),
                'documentInfoRucBusiness' => sanitize_text_field((string) ($documentInfo['rucBusiness'] ?? '')),
                'documentInfoEnvironment' => sanitize_text_field((string) ($documentInfo['environment'] ?? '')),
                'documentInfoTypeEmission' => sanitize_text_field((string) ($documentInfo['typeEmission'] ?? '')),
                'documentInfoEstablishment' => $this->normalizeThreeDigits((string) ($documentInfo['establishment'] ?? '')),
                'documentInfoEstablishmentAddress' => sanitize_text_field((string) ($documentInfo['establishmentAddress'] ?? '')),
                'documentInfoEmissionPoint' => $this->normalizeThreeDigits((string) ($documentInfo['emissionPoint'] ?? '')),
                'documentInfoSequential' => sanitize_text_field((string) ($documentInfo['sequential'] ?? '')),
                'documentInfoObligatedAccounting' => sanitize_text_field((string) ($documentInfo['obligatedAccounting'] ?? '')),
                'customerIdentificationType' => sanitize_text_field((string) ($customer['identificationType'] ?? '')),
                'customerName' => sanitize_text_field((string) ($customer['customerName'] ?? '')),
                'customerDni' => sanitize_text_field((string) ($customer['customerDni'] ?? '')),
                'customerAddress' => sanitize_text_field((string) ($customer['customerAddress'] ?? '')),
                'paymentTotalWithoutTaxes' => $this->normalizeDecimal($payment['totalWithoutTaxes'] ?? 0),
                'paymentTotalDiscount' => $this->normalizeDecimal($payment['totalDiscount'] ?? 0),
                'paymentGratuity' => $this->normalizeDecimal($payment['gratuity'] ?? 0),
                'paymentTotalAmount' => $this->normalizeDecimal($payment['totalAmount'] ?? 0),
                'paymentCurrency' => sanitize_text_field((string) ($payment['currency'] ?? '')),
                'paymentMethodCode' => sanitize_text_field((string) ($payment['paymentMethodCode'] ?? '')),
                'paymentTotalPayment' => $this->normalizeDecimal($payment['totalPayment'] ?? 0),
                'additionalInfoEmail' => $this->nullableString($email),
                'additionalInfoPhone' => $this->nullableString($phone),
                'totalsWithTaxTaxCode' => $this->nullableString((string) ($firstTaxTotal['taxCode'] ?? '')),
                'totalsWithTaxPercentageCode' => $this->nullableString((string) ($firstTaxTotal['percentageCode'] ?? '')),
                'totalsWithTaxTaxableBase' => $this->normalizeNullableDecimal($firstTaxTotal['taxableBase'] ?? null),
                'totalsWithTaxTaxValue' => $this->normalizeNullableDecimal($firstTaxTotal['taxValue'] ?? null),
            ],
            ['id' => $invoiceId],
            [
                '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
                '%s', '%s', '%s', '%s',
                '%f', '%f', '%f', '%f', '%s', '%s', '%f',
                '%s', '%s',
                '%s', '%s', '%f', '%f',
            ],
            ['%d']
        );

        return $result !== false;
    }

    public function updateStatus(int $invoiceId, string $status, bool $increaseRetries = false): bool
    {
        global $wpdb;

        $data = [
            'status' => sanitize_text_field($status),
            'lastAttemptAt' => current_time('mysql'),
        ];
        $formats = ['%s', '%s'];

        if ($increaseRetries) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$this->tableName()} SET retriesCount = retriesCount + 1 WHERE id = %d",
                    $invoiceId
                )
            );
        }

        $result = $wpdb->update(
            $this->tableName(),
            $data,
            ['id' => $invoiceId],
            $formats,
            ['%d']
        );

        return $result !== false;
    }

    public function updateResponse(
        int $invoiceId,
        ?string $accessKey,
        ?bool $isReceived,
        ?bool $isAuthorized,
        ?string $xmlFileSigned,
        ?string $errorType,
        ?int $errorStatus,
        ?string $errorInstance,
        ?string $errorCode,
        ?string $errorTitle,
        ?string $errorDetail,
        ?string $errorInternalDetail
    ): bool {
        global $wpdb;

        $result = $wpdb->update(
            $this->tableName(),
            [
                'responseAccessKey' => $accessKey,
                'responseIsReceived' => $isReceived === null ? null : ($isReceived ? 1 : 0),
                'responseIsAuthorized' => $isAuthorized === null ? null : ($isAuthorized ? 1 : 0),
                'responseXmlFileSigned' => $xmlFileSigned,
                'responseErrorType' => $errorType,
                'responseErrorStatus' => $errorStatus,
                'responseErrorInstance' => $errorInstance,
                'responseErrorCode' => $errorCode,
                'responseErrorTitle' => $errorTitle,
                'responseErrorDetail' => $errorDetail,
                'responseErrorInternalDetail' => $errorInternalDetail,
                'lastAttemptAt' => current_time('mysql'),
            ],
            ['id' => $invoiceId],
            ['%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'],
            ['%d']
        );

        return $result !== false;
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcInvoices';
    }

    /**
     * @param array<int, array<string, mixed>> $additionalInfo
     */
    private function findAdditionalInfoValue(array $additionalInfo, string $name): string
    {
        foreach ($additionalInfo as $row) {
            if (($row['name'] ?? '') === $name) {
                return sanitize_text_field((string) ($row['value'] ?? ''));
            }
        }

        return '';
    }

    /**
     * @param mixed $value
     */
    private function normalizeDecimal($value): float
    {
        return (float) wc_format_decimal((float) $value, 2);
    }

    /**
     * @param mixed $value
     */
    private function normalizeNullableDecimal($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) wc_format_decimal((float) $value, 2);
    }

    private function nullableString(string $value): ?string
    {
        $clean = sanitize_text_field($value);

        return $clean === '' ? null : $clean;
    }

    private function normalizeThreeDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 3) {
            return substr($digits, -3);
        }

        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }

    private function normalizeSequential(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 9) {
            return substr($digits, -9);
        }

        return str_pad($digits, 9, '0', STR_PAD_LEFT);
    }
}
