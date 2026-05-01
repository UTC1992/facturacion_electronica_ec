<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Domain;

interface InvoiceAttemptRepository
{
    /**
     * @param array<string, mixed> $requestPayload
     */
    public function createStarted(
        int $invoiceId,
        int $orderId,
        string $triggerType,
        string $endpointUsed,
        ?string $retryMode,
        array $requestPayload
    ): int;

    /**
     * @param array<string, mixed>|null $responsePayload
     */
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
    ): bool;
}
