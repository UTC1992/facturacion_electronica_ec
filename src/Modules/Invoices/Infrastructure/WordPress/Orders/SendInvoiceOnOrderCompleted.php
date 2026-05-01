<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders;

use FacturacionEc\Modules\Invoices\App\InvoiceService;
use WC_Order;

final class SendInvoiceOnOrderCompleted
{
    private InvoiceService $invoiceService;

    public function __construct(InvoiceService $invoiceService)
    {
        $this->invoiceService = $invoiceService;
    }

    public function register(): void
    {
        add_action('woocommerce_order_status_completed', [$this, 'handle'], 20, 1);
    }

    public function handle(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        $order = wc_get_order($orderId);
        if (!$order instanceof WC_Order) {
            return;
        }

        $this->invoiceService->registerManualSriSendAttemptDetailed($order);
    }
}
