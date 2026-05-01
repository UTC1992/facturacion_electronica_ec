<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\Persistence;

use FacturacionEc\Modules\Invoices\Domain\InvoiceAttemptRepository;

final class WpdbInvoiceAttemptRepository implements InvoiceAttemptRepository
{
    public function createStarted(
        int $invoiceId,
        int $orderId,
        string $triggerType,
        string $endpointUsed,
        ?string $retryMode,
        array $requestPayload
    ): int {
        global $wpdb;

        $result = $wpdb->insert(
            $this->tableName(),
            [
                'invoiceId' => $invoiceId,
                'orderId' => $orderId,
                'triggerType' => sanitize_text_field($triggerType),
                'endpointUsed' => sanitize_text_field($endpointUsed),
                'retryMode' => $retryMode === null ? null : sanitize_text_field($retryMode),
                'status' => 'started',
                'requestJson' => (string) wp_json_encode($requestPayload),
                'startedAt' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        if ($result === false) {
            return 0;
        }

        return (int) $wpdb->insert_id;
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
        global $wpdb;

        $startedAt = $wpdb->get_var(
            $wpdb->prepare("SELECT startedAt FROM {$this->tableName()} WHERE id = %d LIMIT 1", $attemptId)
        );

        $finishedAt = current_time('mysql');
        $durationMs = null;
        if (is_string($startedAt) && $startedAt !== '') {
            $startedTs = strtotime($startedAt);
            $finishedTs = strtotime($finishedAt);
            if ($startedTs !== false && $finishedTs !== false) {
                $durationMs = max(0, ($finishedTs - $startedTs) * 1000);
            }
        }

        $result = $wpdb->update(
            $this->tableName(),
            [
                'status' => sanitize_text_field($status),
                'httpStatus' => $httpStatus,
                'errorCode' => $errorCode,
                'errorDetail' => $errorDetail,
                'responseAccessKey' => $responseAccessKey,
                'isReceived' => $isReceived === null ? null : ($isReceived ? 1 : 0),
                'isAuthorized' => $isAuthorized === null ? null : ($isAuthorized ? 1 : 0),
                'responseJson' => $responsePayload === null ? null : (string) wp_json_encode($responsePayload),
                'finishedAt' => $finishedAt,
                'durationMs' => $durationMs,
            ],
            ['id' => $attemptId],
            ['%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%d'],
            ['%d']
        );

        return $result !== false;
    }

    private function tableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'facturacionEcInvoiceAttempts';
    }
}
