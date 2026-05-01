<?php

declare(strict_types=1);

namespace Tests\Support;

use FacturacionEc\Modules\Invoices\Domain\InvoiceRepository;

final class InMemoryInvoiceRepository implements InvoiceRepository
{
    public int $invoiceId = 10;
    public int $orderId = 1001;

    /** @var array<int, array{status:string,increaseRetries:bool}> */
    public array $statusUpdates = [];

    /** @var array<string, mixed>|null */
    public ?array $lastResponseUpdate = null;

    /** @var array<string, mixed>|null */
    public ?array $storedRequestData = null;

    /** @var array{isReceived:?bool,isAuthorized:?bool} */
    public array $sriStatus = ['isReceived' => null, 'isAuthorized' => null];
    public ?string $sriAccessKey = null;

    public function createPendingForOrder(int $orderId): int
    {
        $this->orderId = $orderId;

        return $this->invoiceId;
    }

    public function updateRequestData(
        int $invoiceId,
        array $documentInfo,
        array $customer,
        array $payment,
        array $additionalInfo,
        array $totalsWithTax
    ): bool {
        $this->storedRequestData = [
            'documentInfo' => $documentInfo,
            'customer' => $customer,
            'payment' => $payment,
            'additionalInfo' => $additionalInfo,
            'totalsWithTax' => $totalsWithTax,
        ];

        return true;
    }

    public function findIdByOrderId(int $orderId): ?int
    {
        if ($orderId !== $this->orderId) {
            return null;
        }

        return $this->invoiceId;
    }

    public function getSriStatusByOrderId(int $orderId): array
    {
        return $this->sriStatus;
    }

    public function getSriAccessKeyByOrderId(int $orderId): ?string
    {
        return $this->sriAccessKey;
    }

    public function getInvoiceNumberByOrderId(int $orderId): ?string
    {
        return null;
    }

    public function getRequestDataByInvoiceId(int $invoiceId): ?array
    {
        return $this->storedRequestData;
    }

    public function updateStatus(int $invoiceId, string $status, bool $increaseRetries = false): bool
    {
        $this->statusUpdates[] = ['status' => $status, 'increaseRetries' => $increaseRetries];

        return true;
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
        $this->lastResponseUpdate = [
            'accessKey' => $accessKey,
            'isReceived' => $isReceived,
            'isAuthorized' => $isAuthorized,
            'xmlFileSigned' => $xmlFileSigned,
            'errorType' => $errorType,
            'errorStatus' => $errorStatus,
            'errorInstance' => $errorInstance,
            'errorCode' => $errorCode,
            'errorTitle' => $errorTitle,
            'errorDetail' => $errorDetail,
            'errorInternalDetail' => $errorInternalDetail,
        ];
        $this->sriStatus = [
            'isReceived' => $isReceived,
            'isAuthorized' => $isAuthorized,
        ];
        $this->sriAccessKey = $accessKey;

        return true;
    }
}
