<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Domain;

interface InvoiceRepository
{
    public function createPendingForOrder(int $orderId): int;

    /**
     * @param array<string, mixed> $documentInfo
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $payment
     * @param array<int, array<string, mixed>> $additionalInfo
     * @param array<int, array<string, mixed>> $totalsWithTax
     */
    public function updateRequestData(
        int $invoiceId,
        array $documentInfo,
        array $customer,
        array $payment,
        array $additionalInfo,
        array $totalsWithTax
    ): bool;

    public function findIdByOrderId(int $orderId): ?int;

    /**
     * @return array{isReceived: ?bool, isAuthorized: ?bool}
     */
    public function getSriStatusByOrderId(int $orderId): array;
    public function getSriAccessKeyByOrderId(int $orderId): ?string;

    public function getInvoiceNumberByOrderId(int $orderId): ?string;

    /**
     * @return array{
     *   documentInfo: array<string, mixed>,
     *   customer: array<string, mixed>,
     *   payment: array<string, mixed>,
     *   additionalInfo: array<int, array<string, string>>,
     *   totalsWithTax: array<int, array<string, mixed>>
     * }|null
     */
    public function getRequestDataByInvoiceId(int $invoiceId): ?array;

    public function updateStatus(int $invoiceId, string $status, bool $increaseRetries = false): bool;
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
    ): bool;
}
