<?php

declare(strict_types=1);

namespace FacturacionEc\Shared\Infrastructure\WordPress;

use FacturacionEc\Modules\Business\Infrastructure\WordPress\BusinessModuleServiceProvider;
use FacturacionEc\Modules\Invoices\Infrastructure\WordPress\InvoicesModuleServiceProvider;

final class Plugin
{
    public function boot(): void
    {
        add_action('plugins_loaded', [$this, 'registerModules']);
    }

    public function registerModules(): void
    {
        (new BusinessModuleServiceProvider())->register();
        (new InvoicesModuleServiceProvider())->register();
    }
}
