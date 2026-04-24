<?php

declare(strict_types=1);

namespace FacturacionEc\Shared\Infrastructure\WordPress\Activation;

use FacturacionEc\Modules\Business\Infrastructure\Persistence\BusinessTableMigrator;

final class ActivatePlugin
{
    private const DB_VERSION_OPTION = 'facturacionEcDbVersion';
    private const DB_VERSION = '1.0.0';

    public function run(): void
    {
        (new BusinessTableMigrator())->migrate();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }
}
