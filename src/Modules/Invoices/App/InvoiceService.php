<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\App;

use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Domain\BusinessRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use FacturacionEc\Modules\Invoices\Domain\InvoiceAttemptRepository;
use FacturacionEc\Modules\Invoices\Domain\InvoiceRepository;
use RuntimeException;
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

        $sequential = $this->resolveSequentialForInvoice($order, $invoiceId);

        $this->invoiceRepository->updateRequestData(
            $invoiceId,
            $this->buildDocumentInfo($order, $sequential),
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
     * @return array{ok:bool,message:string,debug?:array<string,mixed>}
     */
    public function registerManualSriSendAttemptDetailed(WC_Order $order): array
    {
        $orderId = (int) $order->get_id();
        $invoiceId = $this->invoiceRepository->findIdByOrderId($orderId);
        if ($invoiceId === null || $invoiceId <= 0) {
            return ['ok' => false, 'message' => 'No existe invoice para esta orden.'];
        }

        $details = $this->buildDetails($order);
        $sriStatus = $this->invoiceRepository->getSriStatusByOrderId($orderId);
        $storedRequest = $this->invoiceRepository->getRequestDataByInvoiceId($invoiceId);
        $storedRequestMissing = $storedRequest === null;
        if ($storedRequestMissing) {
            $storedRequest = $this->emptyStoredRequestData();
        }
        $invoicePayload = $this->buildInvoicePayloadFromStoredRequest($storedRequest, $details);
        $sendPlan = $this->resolveSendPlan(
            $sriStatus,
            $invoicePayload,
            $storedRequest,
            $this->invoiceRepository->getSriAccessKeyByOrderId($orderId)
        );

        if (!$sendPlan['shouldSend']) {
            return ['ok' => true, 'message' => $sendPlan['message']];
        }
        if ($storedRequestMissing && $sendPlan['endpointPath'] === '/invoice/retry') {
            return ['ok' => false, 'message' => 'No existe data persistida en invoices para ejecutar reintento.'];
        }

        if ($sendPlan['endpointPath'] === '/invoice/sign') {
            $totalsWithTax = $this->buildTotalsWithTax($order);
            $sequential = $this->resolveSequentialForInvoice($order, $invoiceId);
            $persistedAccessKey = trim((string) ($storedRequest['documentInfo']['accessKey'] ?? ''));

            $this->invoiceRepository->updateRequestData(
                $invoiceId,
                $this->buildDocumentInfo($order, $sequential, $persistedAccessKey),
                $this->buildCustomer($order),
                $this->buildPayment($order),
                $this->buildAdditionalInfo($order),
                $totalsWithTax
            );

            $storedRequest = $this->invoiceRepository->getRequestDataByInvoiceId($invoiceId);
            if ($storedRequest === null) {
                return ['ok' => false, 'message' => 'No se pudo leer la data base desde invoices.'];
            }

            $sendPlan['payload'] = $this->buildInvoicePayloadFromStoredRequest($storedRequest, $details, $totalsWithTax);
        }

        $debug = null;
        if ($this->isDebugEnabled()) {
            $debug = [
                'endpoint' => $this->resolveApiEndpoint($sendPlan['endpointPath']),
                'payload' => $sendPlan['payload'],
            ];
        }

        $attemptPayload = $sendPlan['payload'];
        $attemptPayload['endpointUsed'] = $sendPlan['endpointPath'];
        if ($sendPlan['retryMode'] !== null) {
            $attemptPayload['retryMode'] = $sendPlan['retryMode'];
        }

        $attemptId = $this->invoiceAttemptRepository->createStarted(
            $invoiceId,
            $orderId,
            'manual_button',
            $sendPlan['endpointPath'],
            $sendPlan['retryMode'],
            $attemptPayload
        );
        $this->invoiceRepository->updateStatus($invoiceId, 'enviando', true);

        $response = $this->sendInvoiceToSri($sendPlan['payload'], $sendPlan['endpointPath']);
        if ($debug !== null) {
            $debug['apiResponse'] = $response;
        }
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

            if (($result['isAuthorized'] ?? null) === true) {
                $this->advanceBusinessSequentialAfterAuthorization($invoiceId);
            }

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
                $errorResult = ['ok' => false, 'message' => 'No se pudo actualizar el estado final en invoices.'];
                if ($debug !== null) {
                    $errorResult['debug'] = $debug;
                }

                return $errorResult;
            }

            $successResult = ['ok' => true, 'message' => 'Envio al SRI ejecutado correctamente.'];
            if ($debug !== null) {
                $successResult['debug'] = $debug;
            }

            return $successResult;
        }

        $error = $response['error'];
        $this->invoiceRepository->updateResponse(
            $invoiceId,
            $error['accessKey'],
            $error['isReceived'],
            $error['isAuthorized'],
            $error['xmlFileSigned'],
            null,
            null,
            null,
            null,
            null,
            null,
            null
        );
        $nextStatus = $this->resolveStatusForError($error['isReceived'], $error['isAuthorized']);
        $this->invoiceRepository->updateStatus($invoiceId, $nextStatus, false);
        $order->add_order_note('Facturacion EC: fallo en envio manual al SRI.');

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

        $failedResult = ['ok' => false, 'message' => (string) ($error['detail'] ?? 'Error al enviar al SRI.')];
        if ($debug !== null) {
            $failedResult['debug'] = $debug;
        }

        return $failedResult;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDocumentInfo(WC_Order $order, string $sequential, string $accessKey = ''): array
    {
        $business = $this->businessRepository->read();

        return [
            'accessKey' => $accessKey,
            'businessName' => $business?->businessName ?? '',
            'commercialName' => $business?->tradeName ?? '',
            'businessAddress' => $business?->businessAddress ?? '',
            'dayEmission' => $order->get_date_created() ? $order->get_date_created()->date('d') : '',
            'monthEmission' => $order->get_date_created() ? $order->get_date_created()->date('m') : '',
            'yearEmission' => $order->get_date_created() ? $order->get_date_created()->date('Y') : '',
            'codDoc' => '01',
            'rucBusiness' => $business?->ruc ?? '',
            'environment' => $business?->environment ?? '',
            'typeEmission' => '1',
            'establishment' => $this->normalizeThreeDigits((string) ($business?->branch ?? '')),
            'establishmentAddress' => '',
            'emissionPoint' => $this->normalizeThreeDigits((string) ($business?->emissionPoint ?? '')),
            'sequential' => $sequential,
            'obligatedAccounting' => strtoupper((string) ($business?->obligatedAccounting ?? 'NO')) === 'SI' ? 'SI' : 'NO',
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
        $business = $this->businessRepository->read();
        $paymentMethodCode = trim((string) ($business?->paymentMethodCode ?? ''));
        $resolvedPaymentMethodCode = $paymentMethodCode !== '' ? $paymentMethodCode : (string) $order->get_payment_method();
        $totalAmount = wc_format_decimal((float) $order->get_total(), 2);

        return [
            'totalWithoutTaxes' => wc_format_decimal((float) $order->get_subtotal(), 2),
            'totalDiscount' => wc_format_decimal((float) $order->get_discount_total(), 2),
            'gratuity' => wc_format_decimal(0, 2),
            'totalAmount' => $totalAmount,
            'currency' => (string) $order->get_currency(),
            // Legacy keys are kept to avoid breaking current storage mapping.
            'paymentMethodCode' => $resolvedPaymentMethodCode,
            'totalPayment' => $totalAmount,
            'payments' => [
                [
                    'paymentMethodCode' => $resolvedPaymentMethodCode,
                    'total' => $totalAmount,
                ],
            ],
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
        $taxTypeCode = $business?->taxTypeCode ?? '2';
        $ratesById = $this->resolveOrderTaxRatePercents($order);
        $catalogIndex = $this->resolveTaxCatalogIndex();
        $fallbackTaxProfile = $this->resolveFallbackTaxProfile($business?->taxCatalogId ?? 0);

        $accumulator = [];

        foreach ($order->get_items() as $item) {
            $taxProfile = $this->resolveItemTaxProfile($item, $ratesById, $catalogIndex, $fallbackTaxProfile);
            $key = $taxTypeCode . '|' . $taxProfile['percentageCode'];

            if (!isset($accumulator[$key])) {
                $accumulator[$key] = [
                    'taxCode' => $taxTypeCode,
                    'percentageCode' => $taxProfile['percentageCode'],
                    'taxableBase' => 0.0,
                    'taxValue' => 0.0,
                ];
            }

            $accumulator[$key]['taxableBase'] += (float) $item->get_total();
            $accumulator[$key]['taxValue'] += $taxProfile['taxValue'];
        }

        $totals = [];
        foreach ($accumulator as $row) {
            $totals[] = [
                'taxCode' => $row['taxCode'],
                'percentageCode' => $row['percentageCode'],
                'taxableBase' => wc_format_decimal($row['taxableBase'], 2),
                'taxValue' => wc_format_decimal($row['taxValue'], 2),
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
        $ratesById = $this->resolveOrderTaxRatePercents($order);
        $catalogIndex = $this->resolveTaxCatalogIndex();
        $fallbackTaxProfile = $this->resolveFallbackTaxProfile($business?->taxCatalogId ?? 0);

        $details = [];

        foreach ($order->get_items() as $item) {
            $quantity = (float) $item->get_quantity();
            $unitPrice = $quantity > 0 ? ((float) $item->get_subtotal() / $quantity) : 0.0;
            $taxProfile = $this->resolveItemTaxProfile($item, $ratesById, $catalogIndex, $fallbackTaxProfile);

            $details[] = [
                'productCode' => (string) $item->get_product_id(),
                'productName' => (string) $item->get_name(),
                'description' => (string) $item->get_name(),
                'quantity' => $quantity,
                'price' => wc_format_decimal($unitPrice, 2),
                'discount' => wc_format_decimal((float) $item->get_subtotal() - (float) $item->get_total(), 2),
                'subTotal' => wc_format_decimal((float) $item->get_total(), 2),
                'taxTypeCode' => $taxTypeCode,
                'percentageCode' => $taxProfile['percentageCode'],
                'rate' => $taxProfile['ratePercent'],
                'taxableBaseTax' => wc_format_decimal((float) $item->get_total(), 2),
                'taxValue' => wc_format_decimal($taxProfile['taxValue'], 2),
            ];
        }

        return $details;
    }

    /**
     * @return array<int, float>
     */
    private function resolveOrderTaxRatePercents(WC_Order $order): array
    {
        $ratesById = [];

        foreach ($order->get_items('tax') as $taxItem) {
            if (!method_exists($taxItem, 'get_rate_id') || !method_exists($taxItem, 'get_rate_percent')) {
                continue;
            }

            $rateId = (int) $taxItem->get_rate_id();
            if ($rateId <= 0) {
                continue;
            }

            $ratesById[$rateId] = (float) $taxItem->get_rate_percent();
        }

        return $ratesById;
    }

    /**
     * @return array{byRatePercent:array<string, array{code:string, ratePercent:string}>, zeroCode:string}
     */
    private function resolveTaxCatalogIndex(): array
    {
        $catalog = $this->taxCatalogRepository->all();

        $byRatePercent = [];
        $zeroCode = '0';

        foreach ($catalog as $item) {
            $ratePercentFloat = (float) $item['rateDecimal'] * 100;
            $ratePercent = $this->formatRatePercent($ratePercentFloat);
            $key = number_format($ratePercentFloat, 4, '.', '');

            $byRatePercent[$key] = [
                'code' => (string) $item['code'],
                'ratePercent' => $ratePercent,
            ];

            if ((string) $item['code'] === '0') {
                $zeroCode = '0';
            }
        }

        return [
            'byRatePercent' => $byRatePercent,
            'zeroCode' => $zeroCode,
        ];
    }

    /**
     * @return array{code:string, ratePercent:string}
     */
    private function resolveFallbackTaxProfile(int $taxCatalogId): array
    {
        $catalogItem = $this->taxCatalogRepository->findById($taxCatalogId);
        if ($catalogItem === null) {
            return ['code' => '0', 'ratePercent' => '0'];
        }

        $ratePercent = $this->formatRatePercent((float) $catalogItem['rateDecimal'] * 100);

        return [
            'code' => (string) $catalogItem['code'],
            'ratePercent' => $ratePercent,
        ];
    }

    /**
     * @param object $item
     * @param array<int, float> $ratesById
     * @param array{byRatePercent:array<string, array{code:string, ratePercent:string}>, zeroCode:string} $catalogIndex
     * @param array{code:string, ratePercent:string} $fallbackTaxProfile
     * @return array{percentageCode:string, ratePercent:string, taxValue:float}
     */
    private function resolveItemTaxProfile(object $item, array $ratesById, array $catalogIndex, array $fallbackTaxProfile): array
    {
        $lineTotal = (float) $item->get_total();
        $taxValue = (float) $item->get_total_tax();
        $hasAssignedTaxes = $this->itemHasAssignedTaxes($item);
        if (!$hasAssignedTaxes && $lineTotal > 0.0) {
            $fallbackRatePercent = (float) $fallbackTaxProfile['ratePercent'];
            $fallbackTaxValue = ($lineTotal * $fallbackRatePercent) / 100;

            return [
                'percentageCode' => $fallbackTaxProfile['code'],
                'ratePercent' => $fallbackTaxProfile['ratePercent'],
                'taxValue' => (float) wc_format_decimal($fallbackTaxValue, 2),
            ];
        }

        $ratePercentFloat = $this->resolveItemRatePercent($item, $ratesById, $taxValue);

        if ($ratePercentFloat <= 0.0) {
            return [
                'percentageCode' => $catalogIndex['zeroCode'],
                'ratePercent' => '0',
                'taxValue' => $taxValue,
            ];
        }

        $rateKey = number_format($ratePercentFloat, 4, '.', '');
        $catalogEntry = $catalogIndex['byRatePercent'][$rateKey] ?? null;
        if ($catalogEntry === null) {
            throw new RuntimeException(
                'No existe en el catalogo una tasa IVA para el porcentaje real de WooCommerce: '
                . $this->formatRatePercent($ratePercentFloat) . '%.'
            );
        }

        return [
            'percentageCode' => $catalogEntry['code'],
            'ratePercent' => $catalogEntry['ratePercent'],
            'taxValue' => $taxValue,
        ];
    }

    /**
     * @param object $item
     */
    private function itemHasAssignedTaxes(object $item): bool
    {
        $taxes = $item->get_taxes();
        if (!is_array($taxes) || !isset($taxes['total']) || !is_array($taxes['total'])) {
            return false;
        }

        return $taxes['total'] !== [];
    }

    /**
     * @param object $item
     * @param array<int, float> $ratesById
     */
    private function resolveItemRatePercent(object $item, array $ratesById, float $taxValue): float
    {
        $taxes = $item->get_taxes();
        $taxTotals = is_array($taxes) && isset($taxes['total']) && is_array($taxes['total']) ? $taxes['total'] : [];

        foreach ($taxTotals as $rateId => $lineTaxValue) {
            if ((float) $lineTaxValue <= 0.0) {
                continue;
            }

            $rateIdInt = (int) $rateId;
            if (isset($ratesById[$rateIdInt])) {
                return (float) $ratesById[$rateIdInt];
            }
        }

        if ($taxValue <= 0.0) {
            return 0.0;
        }

        $lineTotal = (float) $item->get_total();
        if ($lineTotal <= 0.0) {
            return 0.0;
        }

        return ($taxValue / $lineTotal) * 100;
    }

    private function formatRatePercent(float $ratePercent): string
    {
        $formatted = number_format($ratePercent, 4, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    /**
     * @return array{
     *   documentInfo: array<string, mixed>,
     *   customer: array<string, mixed>,
     *   payment: array<string, mixed>,
     *   additionalInfo: array<int, array<string, string>>,
     *   totalsWithTax: array<int, array<string, mixed>>
     * }
     */
    private function emptyStoredRequestData(): array
    {
        return [
            'documentInfo' => [],
            'customer' => [],
            'payment' => [],
            'additionalInfo' => [],
            'totalsWithTax' => [],
        ];
    }

    /**
     * @param array{
     *   documentInfo: array<string, mixed>,
     *   customer: array<string, mixed>,
     *   payment: array<string, mixed>,
     *   details?: array<int, array<string, mixed>>,
     *   additionalInfo: array<int, array<string, string>>,
     *   totalsWithTax: array<int, array<string, mixed>>
     * } $storedRequest
     * @param array<int, array<string, mixed>> $details
     * @param array<int, array<string, mixed>>|null $totalsWithTaxOverride
     * @return array<string, mixed>
     */
    private function buildInvoicePayloadFromStoredRequest(
        array $storedRequest,
        array $details,
        ?array $totalsWithTaxOverride = null
    ): array {
        $storedDetails = $storedRequest['details'] ?? null;
        $resolvedDetails = is_array($storedDetails) ? $storedDetails : $details;

        return [
            'documentInfo' => $storedRequest['documentInfo'],
            'customer' => $storedRequest['customer'],
            'payment' => $this->normalizePaymentForApi($storedRequest['payment']),
            'details' => $resolvedDetails,
            'additionalInfo' => $storedRequest['additionalInfo'],
            'totalsWithTax' => $totalsWithTaxOverride ?? $storedRequest['totalsWithTax'],
        ];
    }

    /**
     * @param array<string, mixed> $payment
     * @return array<string, mixed>
     */
    private function normalizePaymentForApi(array $payment): array
    {
        $totalAmount = (string) ($payment['totalAmount'] ?? '0.00');
        $payments = $payment['payments'] ?? null;

        if (!is_array($payments) || $payments === []) {
            $payments = [
                [
                    'paymentMethodCode' => (string) ($payment['paymentMethodCode'] ?? ''),
                    'total' => (string) ($payment['totalPayment'] ?? $totalAmount),
                ],
            ];
        }

        return [
            'totalWithoutTaxes' => (string) ($payment['totalWithoutTaxes'] ?? '0.00'),
            'totalDiscount' => (string) ($payment['totalDiscount'] ?? '0.00'),
            'gratuity' => (string) ($payment['gratuity'] ?? '0.00'),
            'totalAmount' => $totalAmount,
            'currency' => (string) ($payment['currency'] ?? ''),
            'payments' => $payments,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{shouldSend:bool,endpointPath:string,payload:array<string,mixed>,retryMode:?string,message:string}
     */
    private function resolveSendPlan(
        array $sriStatus,
        array $invoicePayload,
        array $storedRequest,
        ?string $storedResponseAccessKey
    ): array
    {
        $isReceived = $sriStatus['isReceived'] ?? null;
        $isAuthorized = $sriStatus['isAuthorized'] ?? null;

        if ($isAuthorized === true) {
            return [
                'shouldSend' => false,
                'endpointPath' => '/invoice/retry',
                'payload' => [],
                'retryMode' => null,
                'message' => 'La factura ya se encuentra autorizada; no se envia nuevamente.',
            ];
        }

        if ($isReceived === true) {
            $accessKey = trim((string) ($storedResponseAccessKey ?? ''));
            if ($accessKey === '') {
                $accessKey = trim((string) ($storedRequest['documentInfo']['accessKey'] ?? ''));
            }

            return [
                'shouldSend' => true,
                'endpointPath' => '/invoice/retry',
                'payload' => [
                    'retryMode' => 'authorization_only',
                    'accessKey' => $accessKey,
                ],
                'retryMode' => 'authorization_only',
                'message' => '',
            ];
        }

        if ($isReceived === false) {
            return [
                'shouldSend' => true,
                'endpointPath' => '/invoice/retry',
                'payload' => [
                    'retryMode' => 'full',
                    'invoice' => $invoicePayload,
                ],
                'retryMode' => 'full',
                'message' => '',
            ];
        }

        return [
            'shouldSend' => true,
            'endpointPath' => '/invoice/sign',
            'payload' => $invoicePayload,
            'retryMode' => null,
            'message' => '',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:true,result:array{accessKey:?string,isReceived:?bool,isAuthorized:?bool,xmlFileSigned:?string}}|array{ok:false,error:array{accessKey:?string,isReceived:?bool,isAuthorized:?bool,xmlFileSigned:?string,type:?string,status:?int,instance:?string,errorCode:?string,title:?string,detail:?string,internalDetail:?string}}
     */
    private function sendInvoiceToSri(array $payload, string $endpointPath): array
    {
        $baseUrl = $this->resolveApiBaseUrl();
        $endpoint = $this->resolveApiEndpoint($endpointPath);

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

    private function resolveApiBaseUrl(): string
    {
        $business = $this->businessRepository->read();

        return trim((string) ($business?->apiBaseUrl ?? ''));
    }

    private function resolveSequentialForInvoice(WC_Order $order, int $invoiceId): string
    {
        $storedRequest = $this->invoiceRepository->getRequestDataByInvoiceId($invoiceId);
        $storedSequential = trim((string) ($storedRequest['documentInfo']['sequential'] ?? ''));
        if ($storedSequential !== '') {
            return $this->formatSequentialToNineDigits($storedSequential);
        }

        $business = $this->businessRepository->read();
        $businessSequential = trim((string) ($business?->sequential ?? ''));
        if ($business !== null && $businessSequential !== '') {
            return $this->formatSequentialToNineDigits($businessSequential);
        }

        return $this->resolveOrderNumberSequential($order);
    }

    private function resolveOrderNumberSequential(WC_Order $order): string
    {
        $orderNumber = preg_replace('/\D+/', '', (string) $order->get_order_number()) ?? '';
        if ($orderNumber === '') {
            $orderNumber = (string) $order->get_id();
        }

        return $this->formatSequentialToNineDigits($orderNumber);
    }

    private function formatSequentialToNineDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return str_pad('0', 9, '0', STR_PAD_LEFT);
        }

        if (strlen($digits) > 9) {
            $digits = substr($digits, -9);
        }

        return str_pad($digits, 9, '0', STR_PAD_LEFT);
    }

    private function advanceBusinessSequential(BusinessData $business, string $currentSequential): void
    {
        if ($business->id === null || $business->id <= 0) {
            return;
        }

        $current = (int) (preg_replace('/\D+/', '', $currentSequential) ?? '0');
        if ($current <= 0) {
            return;
        }

        if ($current >= 999999999) {
            throw new RuntimeException('El secuencial de negocio supero el limite maximo permitido (999999999).');
        }

        $nextSequential = (string) ($current + 1);
        $updated = $this->businessRepository->update(
            $business->id,
            new BusinessData(
                $business->id,
                $business->tradeName,
                $business->businessName,
                $business->businessAddress,
                $business->ruc,
                $business->iconUrl,
                $business->signature,
                $business->secretKey,
                $business->environment,
                $business->apiBaseUrl,
                $business->taxTypeCode,
                $business->taxCatalogId,
                $business->paymentMethodCode,
                $business->branch,
                $business->emissionPoint,
                $nextSequential,
                $business->obligatedAccounting
            )
        );

        if (!$updated) {
            throw new RuntimeException('No se pudo actualizar el secuencial de negocio.');
        }
    }

    private function advanceBusinessSequentialAfterAuthorization(int $invoiceId): void
    {
        $business = $this->businessRepository->read();
        if ($business === null) {
            return;
        }

        $businessSequential = trim((string) ($business->sequential ?? ''));
        if ($businessSequential === '') {
            return;
        }

        $storedRequest = $this->invoiceRepository->getRequestDataByInvoiceId($invoiceId);
        $storedSequential = trim((string) ($storedRequest['documentInfo']['sequential'] ?? ''));
        if ($storedSequential === '') {
            return;
        }

        $normalizedBusinessSequential = $this->formatSequentialToNineDigits($businessSequential);
        $normalizedStoredSequential = $this->formatSequentialToNineDigits($storedSequential);
        if ($normalizedBusinessSequential !== $normalizedStoredSequential) {
            return;
        }

        $this->advanceBusinessSequential($business, $businessSequential);
    }

    private function resolveApiEndpoint(string $endpointPath = '/invoice/sign'): string
    {
        return rtrim($this->resolveApiBaseUrl(), '/') . '/' . ltrim($endpointPath, '/');
    }

    private function isDebugEnabled(): bool
    {
        return defined('WP_DEBUG') && WP_DEBUG;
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

    private function resolveStatusForError(?bool $isReceived, ?bool $isAuthorized): string
    {
        if ($isReceived === null && $isAuthorized === null) {
            return 'error';
        }

        return $this->resolveStatusFromResult($isReceived, $isAuthorized);
    }

    private function normalizeThreeDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 3) {
            $digits = substr($digits, -3);
        }

        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }
}
