<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Orders;

use FacturacionEc\Modules\Invoices\App\InvoiceService;
use FacturacionEc\Modules\Invoices\Domain\InvoiceRepository;
use WC_Order;

final class OrdersListColumns
{
    private const ACTION_SEND = 'facturacionEcSendInvoiceToSri';
    private const NONCE_ACTION = 'facturacionEcSendInvoiceToSriNonce';
    private const ACTION_SEND_AJAX = 'facturacionEcSendInvoiceToSriAjax';

    private InvoiceRepository $invoiceRepository;
    private InvoiceService $invoiceService;

    public function __construct(InvoiceRepository $invoiceRepository, InvoiceService $invoiceService)
    {
        $this->invoiceRepository = $invoiceRepository;
        $this->invoiceService = $invoiceService;
    }

    public function register(): void
    {
        add_filter('manage_edit-shop_order_columns', [$this, 'addColumnsLegacy'], 30);
        add_action('manage_shop_order_posts_custom_column', [$this, 'renderColumnsLegacy'], 10, 2);

        add_filter('woocommerce_shop_order_list_table_columns', [$this, 'addColumnsHpos'], 30);
        add_action('woocommerce_shop_order_list_table_custom_column', [$this, 'renderColumnsHpos'], 10, 2);

        add_action('admin_post_' . self::ACTION_SEND, [$this, 'handleSend']);
        add_action('wp_ajax_' . self::ACTION_SEND_AJAX, [$this, 'handleSendAjax']);
        add_action('admin_footer', [$this, 'renderAjaxScript']);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addColumnsLegacy(array $columns): array
    {
        return $this->injectColumns($columns);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addColumnsHpos(array $columns): array
    {
        return $this->injectColumns($columns);
    }

    public function renderColumnsLegacy(string $column, int $postId): void
    {
        $this->renderColumnValue($column, $postId);
    }

    /**
     * @param WC_Order|mixed $order
     */
    public function renderColumnsHpos(string $column, $order): void
    {
        if (!$order instanceof WC_Order) {
            return;
        }

        $this->renderColumnValue($column, (int) $order->get_id());
    }

    public function handleSend(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('No tienes permisos para realizar esta accion.');
        }

        check_admin_referer(self::NONCE_ACTION, '_wpnonceFacturacionEcSendInvoiceToSri');

        $orderId = isset($_GET['orderId']) ? (int) $_GET['orderId'] : 0;
        if ($orderId <= 0) {
            $this->redirectWithResult('invalidOrderId', 0);
        }

        $order = wc_get_order($orderId);
        if (!$order instanceof WC_Order) {
            $this->redirectWithResult('orderNotFound', $orderId);
        }

        $status = $this->invoiceRepository->getSriStatusByOrderId($orderId);
        if ($this->isAlreadySentAndAuthorized($status)) {
            $this->redirectWithResult('alreadyAuthorized', $orderId);
        }

        $wasRegistered = $this->invoiceService->registerManualSriSendAttempt($order);
        if (!$wasRegistered) {
            $this->redirectWithResult('attemptError', $orderId);
        }

        $this->redirectWithResult('attemptRegistered', $orderId);
    }

    public function handleSendAjax(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'No tienes permisos para realizar esta accion.'], 403);
        }

        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        $orderId = isset($_POST['orderId']) ? (int) $_POST['orderId'] : 0;
        if ($orderId <= 0) {
            wp_send_json_error(['message' => 'order_id invalido.'], 400);
        }

        $order = wc_get_order($orderId);
        if (!$order instanceof WC_Order) {
            wp_send_json_error(['message' => 'No existe la orden indicada.'], 404);
        }

        $status = $this->invoiceRepository->getSriStatusByOrderId($orderId);
        if ($this->isAlreadySentAndAuthorized($status)) {
            wp_send_json_success([
                'message' => 'Ya enviado y autorizado por el SRI.',
                'status' => [
                    'isReceived' => $status['isReceived'],
                    'isAuthorized' => $status['isAuthorized'],
                ],
            ]);
        }

        $sendResult = $this->invoiceService->registerManualSriSendAttemptDetailed($order);
        if (!$sendResult['ok']) {
            wp_send_json_error(
                [
                    'message' => $sendResult['message'],
                    'debug' => $sendResult['debug'] ?? null,
                ],
                500
            );
        }

        $status = $this->invoiceRepository->getSriStatusByOrderId($orderId);
        wp_send_json_success([
            'message' => $sendResult['message'],
            'status' => [
                'isReceived' => $status['isReceived'],
                'isAuthorized' => $status['isAuthorized'],
            ],
            'debug' => $sendResult['debug'] ?? null,
        ]);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    private function injectColumns(array $columns): array
    {
        if (isset($columns['facturacionEcReceived'])) {
            return $columns;
        }

        $result = [];
        foreach ($columns as $key => $value) {
            $result[$key] = $value;

            if ($key === 'order_total') {
                $result['facturacionEcInvoiceNumber'] = 'Numero de factura';
                $result['facturacionEcReceived'] = 'Recibido';
                $result['facturacionEcAuthorized'] = 'Autorizado';
                $result['facturacionEcSendSRI'] = 'Envio al SRI';
            }
        }

        if (!isset($result['facturacionEcReceived'])) {
            $result['facturacionEcInvoiceNumber'] = 'Numero de factura';
            $result['facturacionEcReceived'] = 'Recibido';
            $result['facturacionEcAuthorized'] = 'Autorizado';
            $result['facturacionEcSendSRI'] = 'Envio al SRI';
        }

        return $result;
    }

    private function renderColumnValue(string $column, int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        $status = $this->invoiceRepository->getSriStatusByOrderId($orderId);

        if ($column === 'facturacionEcInvoiceNumber') {
            $invoiceNumber = $this->invoiceRepository->getInvoiceNumberByOrderId($orderId);
            echo esc_html($invoiceNumber ?? '-');
            return;
        }

        if ($column === 'facturacionEcReceived') {
            echo wp_kses_post($this->renderStatusBadge($status['isReceived'], 'Recibido', 'received', $orderId));
            return;
        }

        if ($column === 'facturacionEcAuthorized') {
            echo wp_kses_post($this->renderStatusBadge($status['isAuthorized'], 'Autorizado', 'authorized', $orderId));
            return;
        }

        if ($column === 'facturacionEcSendSRI') {
            if ($this->isAlreadySentAndAuthorized($status)) {
                echo '<span title="' . esc_attr('Ya enviado y autorizado por el SRI.') . '">✓</span>';
                return;
            }

            $nonce = wp_create_nonce(self::NONCE_ACTION);
            echo '<button type="button" class="button button-small facturacion-ec-send-sri" data-order-id="' . esc_attr((string) $orderId) . '" data-nonce="' . esc_attr($nonce) . '">Enviar SRI</button>';
        }
    }

    private function renderStatusBadge(?bool $value, string $label, string $statusKey, int $orderId): string
    {
        $attrs = ' data-facturacion-ec-order-id="' . esc_attr((string) $orderId) . '" data-facturacion-ec-status="' . esc_attr($statusKey) . '"';

        if ($value === true) {
            return '<span' . $attrs . ' title="' . esc_attr($label . ': Si') . '">✅</span>';
        }

        if ($value === false) {
            return '<span' . $attrs . ' title="' . esc_attr($label . ': No') . '">❌</span>';
        }

        return '<span' . $attrs . ' title="' . esc_attr($label . ': Pendiente') . '">⏳</span>';
    }

    /**
     * @param array{isReceived:?bool,isAuthorized:?bool} $status
     */
    private function isAlreadySentAndAuthorized(array $status): bool
    {
        return ($status['isReceived'] ?? null) === true && ($status['isAuthorized'] ?? null) === true;
    }

    private function redirectWithResult(string $result, int $orderId): void
    {
        $params = [
            'post_type' => 'shop_order',
            'facturacionEcSendResult' => $result,
        ];

        if ($orderId > 0) {
            $params['orderId'] = (string) $orderId;
        }

        wp_safe_redirect(add_query_arg($params, admin_url('edit.php')));
        exit;
    }

    public function renderAjaxScript(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen === null) {
            return;
        }

        $isOrdersScreen = in_array($screen->id, ['edit-shop_order', 'woocommerce_page_wc-orders'], true);
        if (!$isOrdersScreen) {
            return;
        }
        ?>
        <script>
            (function () {
                function getBadgeView(value, label) {
                    if (value === true) {
                        return { icon: '✅', title: label + ': Si' };
                    }
                    if (value === false) {
                        return { icon: '❌', title: label + ': No' };
                    }
                    return { icon: '⏳', title: label + ': Pendiente' };
                }

                function refreshStatusColumns(orderId, status) {
                    const received = getBadgeView(status ? status.isReceived : null, 'Recibido');
                    const authorized = getBadgeView(status ? status.isAuthorized : null, 'Autorizado');

                    document.querySelectorAll('[data-facturacion-ec-order-id="' + orderId + '"][data-facturacion-ec-status="received"]').forEach(function (el) {
                        el.textContent = received.icon;
                        el.setAttribute('title', received.title);
                    });

                    document.querySelectorAll('[data-facturacion-ec-order-id="' + orderId + '"][data-facturacion-ec-status="authorized"]').forEach(function (el) {
                        el.textContent = authorized.icon;
                        el.setAttribute('title', authorized.title);
                    });
                }

                function onClickSendSri(event) {
                    const button = event.target.closest('.facturacion-ec-send-sri');
                    if (!button) return;

                    event.preventDefault();
                    event.stopPropagation();
                    if (typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    }

                    if (button.dataset.loading === '1') return;
                    button.dataset.loading = '1';
                    const originalText = button.textContent;
                    button.textContent = 'Enviando...';
                    button.disabled = true;

                    const formData = new FormData();
                    formData.append('action', '<?php echo esc_js(self::ACTION_SEND_AJAX); ?>');
                    formData.append('orderId', button.getAttribute('data-order-id') || '');
                    formData.append('nonce', button.getAttribute('data-nonce') || '');

                    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: formData })
                        .then((res) => res.json())
                        .then((data) => {
                            if (!data || !data.success) {
                                const message = data && data.data && data.data.message ? data.data.message : 'No se pudo ejecutar Enviar SRI.';
                                throw new Error(message);
                            }
                            const orderId = button.getAttribute('data-order-id');
                            refreshStatusColumns(orderId, data.data && data.data.status ? data.data.status : null);
                            button.textContent = 'Enviado';
                        })
                        .catch((error) => {
                            window.alert(error.message || 'Error inesperado al enviar SRI.');
                            button.textContent = originalText;
                            button.disabled = false;
                        })
                        .finally(() => {
                            button.dataset.loading = '0';
                        });
                }

                document.addEventListener('click', onClickSendSri, true);
                document.addEventListener('mousedown', function (event) {
                    if (event.target.closest('.facturacion-ec-send-sri')) {
                        event.stopPropagation();
                    }
                }, true);
            })();
        </script>
        <?php
    }
}
