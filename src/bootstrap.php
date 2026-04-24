<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

function facturacionEcRegisterAutoload(): void
{
    spl_autoload_register(static function (string $className): void {
        $prefix = 'FacturacionEc\\';
        $baseDir = __DIR__ . '/';

        if (strpos($className, $prefix) !== 0) {
            return;
        }

        $relativeClass = substr($className, strlen($prefix));
        $relativePath = str_replace('\\', '/', $relativeClass) . '.php';
        $filePath = $baseDir . $relativePath;

        if (file_exists($filePath)) {
            require_once $filePath;
        }
    });
}

function facturacionEcBootPlugin(): void
{
    facturacionEcRegisterAutoload();
    (new FacturacionEc\Shared\Infrastructure\WordPress\Plugin())->boot();
}

function facturacionEcActivatePlugin(): void
{
    facturacionEcRegisterAutoload();
    (new FacturacionEc\Shared\Infrastructure\WordPress\Activation\ActivatePlugin())->run();
}

facturacionEcBootPlugin();
