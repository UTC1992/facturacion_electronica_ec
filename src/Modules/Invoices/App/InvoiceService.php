<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\App;

use FacturacionEc\Modules\Business\Domain\BusinessRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use FacturacionEc\Modules\Invoices\Domain\InvoiceAttemptRepository;
use FacturacionEc\Modules\Invoices\Domain\InvoiceRepository;
use WC_Order;

final class InvoiceService
{
    private InvoiceRepository $invoiceRepository;
    private BusinessRepository $businessRepository;
    private WpdbTaxCatalogRepository $taxCatalogRepository;
    private InvoiceAttemptRepository $invoiceAttemptRepository;

    public function __construct(
        InvoiceRepository $invoiceRepository,
        BusinessRepository $businessRepository,
        WpdbTaxCatalogRepository $taxCatalogRepository,
        InvoiceAttemptRepository $invoiceAttemptRepository
    )
    {
        $this->invoiceRepository = $invoiceRepository;
        $this->businessRepository = $businessRepository;
        $this->taxCatalogRepository = $taxCatalogRepository;
        $this->invoiceAttemptRepository = $invoiceAttemptRepository;
    }

    public function createPendingInvoiceFromOrder(WC_Order $order): int
    {
        $orderId = (int) $order->get_id();
        $invoiceId = $this->invoiceRepository->createPendingForOrder($orderId);
        if ($invoiceId <= 0) {
            return 0;
        }

        $this->invoiceRepository->updateRequestData(
            $invoiceId,
            $this->buildDocumentInfo($order),
            $this->buildCustomer($order),
            $this->buildPayment($order),
            $this->buildAdditionalInfo($order),
            $this->buildTotalsWithTax($order)
        );

        return $invoiceId;
    }

    public function registerManualSriSendAttempt(WC_Order $order): bool
    {
        $result = $this->registerManualSriSendAttemptDetailed($order);

        return $result['ok'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function registerManualSriSendAttemptDetailed(WC_Order $order): array
    {
        $orderId = (int) $order->get_id();
        $invoiceId = $this->invoiceRepository->findIdByOrderId($orderId);
        if ($invoiceId === null || $invoiceId <= 0) {
            return ['ok' => false, 'message' => 'No existe invoice para esta orden.'];
        }

        // Actualiza base en invoices con informacion vigente antes del envio.
        $this->invoiceRepository->updateRequestData(
            $invoiceId,
            $this->buildDocumentInfo($order),
            $this->buildCustomer($order),
            $this->buildPayment($order),
            $this->buildAdditionalInfo($order),
            $this->buildTotalsWithTax($order)
        );

        $storedRequest = $this->invoiceRepository->getRequestDataByInvoiceId($invoiceId);
        if ($storedRequest === null) {
            return ['ok' => false, 'message' => 'No se pudo leer la data base desde invoices.'];
        }

        $payload = [
            'documentInfo' => $storedRequest['documentInfo'],
            'customer' => $storedRequest['customer'],
            'payment' => $storedRequest['payment'],
            'details' => $this->buildDetails($order),
            'additionalInfo' => $storedRequest['additionalInfo'],
            'totalsWithTax' => $storedRequest['totalsWithTax'],
        ];

        $attemptId = $this->invoiceAttemptRepository->createStarted($invoiceId, $orderId, 'manual_button', $payload);
        $this->invoiceRepository->updateStatus($invoiceId, 'enviando', true);

        $response = $this->sendInvoiceToSri($payload);
        if ($response['ok']) {
            $result = $response['result'];
            $this->invoiceRepository->updateResponse(
                $invoiceId,
                $result['accessKey'],
                $result['isReceived'],
                $result['isAuthorized'],
                $result['xmlFileSigned'],
                null,
                null,
                null,
                null,
                null,
                null,
                null
            );

            $nextStatus = $this->resolveStatusFromResult($result['isReceived'], $result['isAuthorized']);
            $updated = $this->invoiceRepository->updateStatus($invoiceId, $nextStatus, false);
            if ($updated) {
                $order->add_order_note('Facturacion EC: envio inicial al SRI ejecutado correctamente.');
            }

            if ($attemptId > 0) {
                $this->invoiceAttemptRepository->finish(
                    $attemptId,
                    'success',
                    200,
                    null,
                    null,
                    $result['accessKey'],
                    $result['isReceived'],
                    $result['isAuthorized'],
                    ['result' => $result]
                );
            }

            if (!$updated) {
                return ['ok' => false, 'message' => 'No se pudo actualizar el estado final en invoices.'];
            }

            return ['ok' => true, 'message' => 'Envio al SRI ejecutado correctamente.'];
        }

        $error = $response['error'];
        $this->invoiceRepository->updateResponse(
            $invoiceId,
            $error['accessKey'],
            $error['isReceived'],
            $error['isAuthorized'],
            $error['xmlFileSigned'],
            $error['type'],
            $error['status'],
            $error['instance'],
            $error['errorCode'],
            $error['title'],
            $error['detail'],
            $error['internalDetail']
        );
        $this->invoiceRepository->updateStatus($invoiceId, 'error', false);
        $order->add_order_note('Facturacion EC: fallo en envio inicial al SRI.');

        if ($attemptId > 0) {
            $this->invoiceAttemptRepository->finish(
                $attemptId,
                'error',
                $error['status'],
                $error['errorCode'],
                $error['detail'],
                $error['accessKey'],
                $error['isReceived'],
                $error['isAuthorized'],
                ['error' => $error]
            );
        }

        return ['ok' => false, 'message' => (string) ($error['detail'] ?? 'Error al enviar al SRI.')];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDocumentInfo(WC_Order $order): array
    {
        $business = $this->businessRepository->read();

        return [
            'accessKey' => '',
            'businessName' => $business?->businessName ?? '',
            'commercialName' => $business?->tradeName ?? '',
            'businessAddress' => '',
            'dayEmission' => $order->get_date_created() ? $order->get_date_created()->date('d') : '',
            'monthEmission' => $order->get_date_created() ? $order->get_date_created()->date('m') : '',
            'yearEmission' => $order->get_date_created() ? $order->get_date_created()->date('Y') : '',
            'codDoc' => '01',
            'rucBusiness' => $business?->ruc ?? '',
            'environment' => $business?->environment ?? '',
            'typeEmission' => '1',
            'establishment' => $business?->branch ?? '',
            'establishmentAddress' => '',
            'emissionPoint' => $business?->emissionPoint ?? '',
            'sequential' => $business?->sequential !== null && $business->sequential !== ''
                ? str_pad((string) $business->sequential, 9, '0', STR_PAD_LEFT)
                : str_pad((string) $order->get_id(), 9, '0', STR_PAD_LEFT),
            'obligatedAccounting' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCustomer(WC_Order $order): array
    {
        return [
            'identificationType' => (string) $order->get_meta('_facturacionEcDocumentType', true),
            'customerName' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            'customerDni' => (string) $order->get_meta('_facturacionEcIdentification', true),
            'customerAddress' => trim($order->get_billing_address_1() . ' ' . $order->get_billing_address_2()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayment(WC_Order $order): array
    {
        return [
            'totalWithoutTaxes' => wc_format_decimal((float) $order->get_subtotal(), 2),
            'totalDiscount' => wc_format_decimal((float) $order->get_discount_total(), 2),
            'gratuity' => wc_format_decimal(0, 2),
            'totalAmount' => wc_format_decimal((float) $order->get_total(), 2),
            'currency' => (string) $order->get_currency(),
            'paymentMethodCode' => (string) $order->get_payment_method(),
            'totalPayment' => wc_format_decimal((float) $order->get_total(), 2),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildAdditionalInfo(WC_Order $order): array
    {
        return [
            ['name' => 'email', 'value' => (string) $order->get_billing_email()],
            ['name' => 'phone', 'value' => (string) $order->get_billing_phone()],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildTotalsWithTax(WC_Order $order): array
    {
        $business = $this->businessRepository->read();
        $taxCode = $business?->taxTypeCode ?? '2';
        $taxCatalogItem = $this->resolveTaxCatalogItem($business?->taxCatalogId ?? 0);
        $percentageCode = $taxCatalogItem['code'];

        $totals = [];
        foreach ($order->get_items('tax') as $taxItem) {
            $taxAmount = (float) $taxItem->get_tax_total() + (float) $taxItem->get_shipping_tax_total();
            $taxableBase = (float) $order->get_total() - $taxAmount;

            $totals[] = [
                'taxCode' => $taxCode,
                'percentageCode' => $percentageCode,
                'taxableBase' => wc_format_decimal($taxableBase, 2),
                'taxValue' => wc_format_decimal($taxAmount, 2),
            ];
        }

        return $totals;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildDetails(WC_Order $order): array
    {
        $business = $this->businessRepository->read();
        $taxTypeCode = $business?->taxTypeCode ?? '2';
        $taxCatalogItem = $this->resolveTaxCatalogItem($business?->taxCatalogId ?? 0);
        $percentageCode = $taxCatalogItem['code'];
        $rate = $taxCatalogItem['ratePercent'];

        $details = [];

        foreach ($order->get_items() as $item) {
            $quantity = (float) $item->get_quantity();
            $unitPrice = $quantity > 0 ? ((float) $item->get_subtotal() / $quantity) : 0.0;
            $taxValue = (float) $item->get_total_tax();

            $details[] = [
                'productCode' => (string) $item->get_product_id(),
                'productName' => (string) $item->get_name(),
                'description' => (string) $item->get_name(),
                'quantity' => $quantity,
                'price' => wc_format_decimal($unitPrice, 2),
                'discount' => wc_format_decimal((float) $item->get_subtotal() - (float) $item->get_total(), 2),
                'subTotal' => wc_format_decimal((float) $item->get_total(), 2),
                'taxTypeCode' => $taxTypeCode,
                'percentageCode' => $taxValue > 0 ? $percentageCode : '0',
                'rate' => $taxValue > 0 ? $rate : '0',
                'taxableBaseTax' => wc_format_decimal((float) $item->get_total(), 2),
                'taxValue' => wc_format_decimal($taxValue, 2),
            ];
        }

        return $details;
    }

    /**
     * @return array{code:string, ratePercent:string}
     */
    private function resolveTaxCatalogItem(int $taxCatalogId): array
    {
        $catalogItem = $this->taxCatalogRepository->findById($taxCatalogId);
        if ($catalogItem === null) {
            return ['code' => '0', 'ratePercent' => '0'];
        }

        $ratePercent = (string) ((float) $catalogItem['rateDecimal'] * 100);
        if (substr($ratePercent, -2) === '.0') {
            $ratePercent = substr($ratePercent, 0, -2);
        }

        return [
            'code' => (string) $catalogItem['code'],
            'ratePercent' => $ratePercent,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:true,result:array{accessKey:?string,isReceived:?bool,isAuthorized:?bool,xmlFileSigned:?string}}|array{ok:false,error:array{accessKey:?string,isReceived:?bool,isAuthorized:?bool,xmlFileSigned:?string,type:?string,status:?int,instance:?string,errorCode:?string,title:?string,detail:?string,internalDetail:?string}}
     */
    private function sendInvoiceToSri(array $payload): array
    {
        $business = $this->businessRepository->read();
        $baseUrl = $business?->apiBaseUrl ?? '';
        $endpoint = rtrim($baseUrl, '/') . '/invoice/sign';

        if ($baseUrl === '') {
            return [
                'ok' => false,
                'error' => [
                    'accessKey' => null,
                    'isReceived' => null,
                    'isAuthorized' => null,
                    'xmlFileSigned' => null,
                    'type' => 'urn:facturacion-ec:problem:config_error',
                    'status' => 500,
                    'instance' => null,
                    'errorCode' => 'config_error',
                    'title' => 'Configuración incompleta',
                    'detail' => 'No existe API Base URL configurada en el plugin.',
                    'internalDetail' => null,
                ],
            ];
        }

        $httpResponse = wp_remote_post(
            $endpoint,
            [
                'method' => 'POST',
                'timeout' => 30,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => (string) wp_json_encode($payload),
            ]
        );

        if (is_wp_error($httpResponse)) {
            return [
                'ok' => false,
                'error' => [
                    'accessKey' => null,
                    'isReceived' => null,
                    'isAuthorized' => null,
                    'xmlFileSigned' => null,
                    'type' => 'urn:facturacion-ec:problem:network_error',
                    'status' => 500,
                    'instance' => $endpoint,
                    'errorCode' => 'network_error',
                    'title' => 'Error de red',
                    'detail' => $httpResponse->get_error_message(),
                    'internalDetail' => null,
                ],
            ];
        }

        $statusCode = (int) wp_remote_retrieve_response_code($httpResponse);
        $body = (string) wp_remote_retrieve_body($httpResponse);
        $decoded = json_decode($body, true);

        if ($statusCode >= 200 && $statusCode < 300 && is_array($decoded)) {
            $result = is_array($decoded['result'] ?? null) ? $decoded['result'] : [];

            return [
                'ok' => true,
                'result' => [
                    'accessKey' => isset($result['accessKey']) ? (string) $result['accessKey'] : null,
                    'isReceived' => isset($result['isReceived']) ? (bool) $result['isReceived'] : null,
                    'isAuthorized' => isset($result['isAuthorized']) ? (bool) $result['isAuthorized'] : null,
                    'xmlFileSigned' => isset($result['xmlFileSigned']) ? (string) $result['xmlFileSigned'] : null,
                ],
            ];
        }

        $problem = is_array($decoded) ? $decoded : [];
        $result = is_array($problem['result'] ?? null) ? $problem['result'] : [];

        return [
            'ok' => false,
            'error' => [
                'accessKey' => isset($result['accessKey']) ? (string) $result['accessKey'] : null,
                'isReceived' => isset($result['isReceived']) ? (bool) $result['isReceived'] : null,
                'isAuthorized' => isset($result['isAuthorized']) ? (bool) $result['isAuthorized'] : null,
                'xmlFileSigned' => isset($result['xmlFileSigned']) ? (string) $result['xmlFileSigned'] : null,
                'type' => isset($problem['type']) ? (string) $problem['type'] : null,
                'status' => isset($problem['status']) ? (int) $problem['status'] : $statusCode,
                'instance' => isset($problem['instance']) ? (string) $problem['instance'] : $endpoint,
                'errorCode' => isset($problem['errorCode']) ? (string) $problem['errorCode'] : 'unknown_error',
                'title' => isset($problem['title']) ? (string) $problem['title'] : 'Error al enviar SRI',
                'detail' => isset($problem['detail']) ? (string) $problem['detail'] : 'No se pudo procesar la respuesta del API.',
                'internalDetail' => isset($problem['internalDetail']) ? (string) $problem['internalDetail'] : null,
            ],
        ];
    }

    private function resolveStatusFromResult(?bool $isReceived, ?bool $isAuthorized): string
    {
        if ($isAuthorized === true) {
            return 'autorizado';
        }

        if ($isReceived === true) {
            return 'recibido';
        }

        return 'pendiente';
    }
}
