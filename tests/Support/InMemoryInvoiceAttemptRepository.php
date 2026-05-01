<?php

declare(strict_types=1);

namespace Tests\Support;

use FacturacionEc\Modules\Invoices\Domain\InvoiceAttemptRepository;

final class InMemoryInvoiceAttemptRepository implements InvoiceAttemptRepository
{
    /** @var array<string, mixed>|null */
    public ?array $started = null;

    /** @var array<string, mixed>|null */
    public ?array $finished = null;

    public function createStarted(
        int $invoiceId,
        int $orderId,
        string $triggerType,
        string $endpointUsed,
        ?string $retryMode,
        array $requestPayload
    ): int
    {
        $this->started = [
            'invoiceId' => $invoiceId,
            'orderId' => $orderId,
            'triggerType' => $triggerType,
            'endpointUsed' => $endpointUsed,
            'retryMode' => $retryMode,
            'requestPayload' => $requestPayload,
        ];

        return 99;
    }

    public function finish(
        int $attemptId,
        string $status,
        ?int $httpStatus,
        ?string $errorCode,
        ?string $errorDetail,
        ?string $responseAccessKey,
        ?bool $isReceived,
        ?bool $isAuthorized,
        ?array $responsePayload
    ): bool {
        $this->finished = [
            'attemptId' => $attemptId,
            'status' => $status,
            'httpStatus' => $httpStatus,
            'errorCode' => $errorCode,
            'errorDetail' => $errorDetail,
            'responseAccessKey' => $responseAccessKey,
            'isReceived' => $isReceived,
            'isAuthorized' => $isAuthorized,
            'responsePayload' => $responsePayload,
        ];

        return true;
    }
}
