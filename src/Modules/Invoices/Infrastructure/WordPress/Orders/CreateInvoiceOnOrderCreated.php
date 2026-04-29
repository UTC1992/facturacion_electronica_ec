<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders;

use FacturacionEc\Modules\Invoices\App\InvoiceService;

final class CreateInvoiceOnOrderCreated
{
    private InvoiceService $invoiceService;

    public function __construct(InvoiceService $invoiceService)
    {
        $this->invoiceService = $invoiceService;
    }

    public function register(): void
    {
        add_action('woocommerce_checkout_order_processed', [$this, 'handle'], 20, 1);
        add_action('woocommerce_new_order', [$this, 'handle'], 20, 1);
    }

    public function handle(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if ($order === false) {
            return;
        }

        $this->invoiceService->createPendingInvoiceFromOrder($order);
    }
}
