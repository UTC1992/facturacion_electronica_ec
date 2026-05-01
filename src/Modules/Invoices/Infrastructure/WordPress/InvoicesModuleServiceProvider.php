<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\WordPress;

use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbBusinessRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use FacturacionEc\Modules\Invoices\App\InvoiceService;
use FacturacionEc\Modules\Invoices\Infrastructure\Persistence\WpdbInvoiceAttemptRepository;
use FacturacionEc\Modules\Invoices\Infrastructure\Persistence\WpdbInvoiceRepository;
use FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Checkout\CheckoutFiscalFields;
use FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders\CreateInvoiceOnOrderCreated;
use FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders\OrdersListColumns;
use FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders\SendInvoiceOnOrderCompleted;

final class InvoicesModuleServiceProvider
{
    public function register(): void
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        $businessRepository = new WpdbBusinessRepository();
        $taxCatalogRepository = new WpdbTaxCatalogRepository();
        $invoiceRepository = new WpdbInvoiceRepository();
        $invoiceAttemptRepository = new WpdbInvoiceAttemptRepository();
        $invoiceService = new InvoiceService(
            $invoiceRepository,
            $businessRepository,
            $taxCatalogRepository,
            $invoiceAttemptRepository
        );

        (new CheckoutFiscalFields())->register();
        (new CreateInvoiceOnOrderCreated($invoiceService))->register();
        (new SendInvoiceOnOrderCompleted($invoiceService))->register();
        (new OrdersListColumns($invoiceRepository, $invoiceService))->register();
    }
}
