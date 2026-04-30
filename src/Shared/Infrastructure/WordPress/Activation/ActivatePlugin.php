<?php

declare(strict_types=1);

namespace FacturacionEc\Shared\Infrastructure\WordPress\Activation;

use FacturacionEc\Modules\Business\Infrastructure\Persistence\BusinessTableMigrator;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\PaymentMethodCatalogTableMigrator;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\TaxCatalogTableMigrator;
use FacturacionEc\Modules\Invoices\Infrastructure\Persistence\InvoiceAttemptsTableMigrator;
use FacturacionEc\Modules\Invoices\Infrastructure\Persistence\InvoicesTableMigrator;

final class ActivatePlugin
{
    private const DB_VERSION_OPTION = 'facturacionEcDbVersion';
    private const DB_VERSION = '1.0.0';

    public function run(): void
    {
        (new TaxCatalogTableMigrator())->migrate();
        (new PaymentMethodCatalogTableMigrator())->migrate();
        (new BusinessTableMigrator())->migrate();
        (new InvoicesTableMigrator())->migrate();
        (new InvoiceAttemptsTableMigrator())->migrate();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }
}
