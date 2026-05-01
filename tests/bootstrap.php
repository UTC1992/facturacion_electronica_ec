<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

if (!defined('ARRAY_N')) {
    define('ARRAY_N', 'ARRAY_N');
}

if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}

spl_autoload_register(static function (string $className): void {
    $projectRoot = dirname(__DIR__);

    $facturacionPrefix = 'FacturacionEc\\';
    if (strpos($className, $facturacionPrefix) === 0) {
        $relativeClass = substr($className, strlen($facturacionPrefix));
        $filePath = $projectRoot . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (file_exists($filePath)) {
            require_once $filePath;
        }

        return;
    }

    $testsPrefix = 'Tests\\';
    if (strpos($className, $testsPrefix) === 0) {
        $relativeClass = substr($className, strlen($testsPrefix));
        $filePath = $projectRoot . '/tests/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (file_exists($filePath)) {
            require_once $filePath;
        }
    }
});

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('current_time')) {
    function current_time(string $type): string
    {
        if ($type === 'mysql') {
            return '2026-01-01 10:00:00';
        }

        return '0';
    }
}

if (!function_exists('wc_format_decimal')) {
    /**
     * @param mixed $number
     */
    function wc_format_decimal($number, int $decimals = 2): string
    {
        return number_format((float) $number, $decimals, '.', '');
    }
}

if (!function_exists('wp_json_encode')) {
    /**
     * @param mixed $value
     */
    function wp_json_encode($value): string
    {
        return (string) json_encode($value);
    }
}

if (!function_exists('wp_remote_post')) {
    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|WP_Error
     */
    function wp_remote_post(string $url, array $args = [])
    {
        $handler = $GLOBALS['facturacion_ec_test_http_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($url, $args);
        }

        return [
            'response' => ['code' => 200],
            'body' => '{"result":{"accessKey":"DEFAULT","isReceived":true,"isAuthorized":true,"xmlFileSigned":"xml"}}',
        ];
    }
}

if (!function_exists('wp_remote_retrieve_response_code')) {
    /**
     * @param array<string, mixed> $response
     */
    function wp_remote_retrieve_response_code($response): int
    {
        return (int) ($response['response']['code'] ?? 0);
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    /**
     * @param array<string, mixed> $response
     */
    function wp_remote_retrieve_body($response): string
    {
        return (string) ($response['body'] ?? '');
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        private string $message;

        public function __construct(string $code = 'error', string $message = '')
        {
            $this->message = $message;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }
    }
}

if (!function_exists('is_wp_error')) {
    /**
     * @param mixed $value
     */
    function is_wp_error($value): bool
    {
        return $value instanceof WP_Error;
    }
}

if (!class_exists('WC_Order')) {
    class FakeWcDateTime
    {
        private \DateTimeImmutable $dateTime;

        public function __construct(string $dateTime)
        {
            $this->dateTime = new \DateTimeImmutable($dateTime);
        }

        public function date(string $format): string
        {
            return $this->dateTime->format($format);
        }
    }

    class WC_Order
    {
        /** @var array<int, object> */
        private array $items;

        /** @var array<int, object> */
        private array $taxItems;

        private int $orderId;
        private FakeWcDateTime $createdAt;

        /**
         * @param array<int, object> $items
         * @param array<int, object> $taxItems
         */
        public function __construct(int $orderId, array $items, array $taxItems = [])
        {
            $this->orderId = $orderId;
            $this->items = $items;
            $this->taxItems = $taxItems;
            $this->createdAt = new FakeWcDateTime('2026-01-15 11:00:00');
        }

        public function get_id(): int
        {
            return $this->orderId;
        }

        /**
         * @return array<int, object>
         */
        public function get_items(string $type = ''): array
        {
            if ($type === 'tax') {
                return $this->taxItems;
            }

            return $this->items;
        }

        public function get_date_created(): FakeWcDateTime
        {
            return $this->createdAt;
        }

        /**
         * @param mixed $single
         */
        public function get_meta(string $key, $single = true): string
        {
            if ($key === '_facturacionEcDocumentType') {
                return '05';
            }

            if ($key === '_facturacionEcIdentification') {
                return '0102030405';
            }

            return '';
        }

        public function get_billing_first_name(): string
        {
            return 'Ada';
        }

        public function get_billing_last_name(): string
        {
            return 'Lovelace';
        }

        public function get_billing_address_1(): string
        {
            return 'Street 1';
        }

        public function get_billing_address_2(): string
        {
            return 'Apt 2';
        }

        public function get_subtotal(): float
        {
            return 100.00;
        }

        public function get_discount_total(): float
        {
            return 0.00;
        }

        public function get_total(): float
        {
            return 115.00;
        }

        public function get_currency(): string
        {
            return 'USD';
        }

        public function get_payment_method(): string
        {
            return '01';
        }

        public function get_billing_email(): string
        {
            return 'ada@example.com';
        }

        public function get_billing_phone(): string
        {
            return '0999999999';
        }

        public function get_order_number(): string
        {
            return (string) $this->orderId;
        }

        public function add_order_note(string $note): void
        {
            $GLOBALS['facturacion_ec_test_notes'][] = $note;
        }
    }
}
