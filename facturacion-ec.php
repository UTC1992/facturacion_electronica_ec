<?php
/**
 * Plugin Name: Facturacion EC
 * Description: Facturacion electronica para WooCommerce.
 * Version: 0.1.0
 * Author: Facturacion EC
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/src/bootstrap.php';
register_activation_hook(__FILE__, 'facturacionEcActivatePlugin');
