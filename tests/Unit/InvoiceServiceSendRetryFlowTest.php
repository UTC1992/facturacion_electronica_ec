<?php

declare(strict_types=1);

namespace Tests\Unit;

use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use FacturacionEc\Modules\Invoices\App\InvoiceService;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeBusinessRepository;
use Tests\Support\FakeOrderItem;
use Tests\Support\FakeTaxItem;
use Tests\Support\FakeWpdb;
use Tests\Support\InMemoryInvoiceAttemptRepository;
use Tests\Support\InMemoryInvoiceRepository;
use WC_Order;

final class InvoiceServiceSendRetryFlowTest extends TestCase
{
    /** @var array<int, array{url:string,args:array<string,mixed>}> */
    private array $httpCalls = [];

    private InMemoryInvoiceRepository $invoiceRepository;
    private InMemoryInvoiceAttemptRepository $attemptRepository;
    private FakeBusinessRepository $businessRepository;
    private InvoiceService $service;
    private WC_Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['wpdb'] = new FakeWpdb();
        $GLOBALS['facturacion_ec_test_notes'] = [];
        $this->httpCalls = [];

        $this->invoiceRepository = new InMemoryInvoiceRepository();
        $this->attemptRepository = new InMemoryInvoiceAttemptRepository();
        $this->businessRepository = new FakeBusinessRepository(
            new BusinessData(
                1,
                'Comercial',
                'Negocio',
                'Av Principal',
                '1799999999001',
                '',
                '',
                '',
                '1',
                'https://api.facturacion.test',
                '2',
                1,
                '01',
                '001',
                '001',
                '000000123',
                'NO'
            )
        );

        $this->service = new InvoiceService(
            $this->invoiceRepository,
            $this->businessRepository,
            new WpdbTaxCatalogRepository(),
            $this->attemptRepository
        );

        $this->order = new WC_Order(
            1001,
            [new FakeOrderItem(100.00, 15.00)],
            [new FakeTaxItem(1, 15.0)]
        );
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['facturacion_ec_test_http_handler'], $GLOBALS['wpdb'], $GLOBALS['facturacion_ec_test_notes']);
        parent::tearDown();
    }

    public function testProbarEnvioSuccess(): void
    {
        $this->mockHttpResult(true, true, 'AK-SUCCESS');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);
        $payload = $this->decodeRequestPayload($this->httpCalls[0]['args']);

        $this->assertTrue($result['ok']);
        $this->assertStringEndsWith('/invoice/sign', $this->httpCalls[0]['url']);
        $this->assertSame('01', $payload['payment']['payments'][0]['paymentMethodCode'] ?? null);
        $this->assertSame('115.00', $payload['payment']['payments'][0]['total'] ?? null);
        $this->assertSame('autorizado', $this->invoiceRepository->statusUpdates[1]['status']);
    }

    public function testProbarEnvioConResultadoIsReceivedFalseIsAuthorizedFalse(): void
    {
        $this->mockHttpResult(false, false, 'AK-PENDIENTE');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);

        $this->assertTrue($result['ok']);
        $this->assertStringEndsWith('/invoice/sign', $this->httpCalls[0]['url']);
        $this->assertSame('pendiente', $this->invoiceRepository->statusUpdates[1]['status']);
    }

    public function testProbarEnvioConResultadoIsReceivedTrueIsAuthorizedFalse(): void
    {
        $this->mockHttpResult(true, false, 'AK-RECIBIDA');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);

        $this->assertTrue($result['ok']);
        $this->assertStringEndsWith('/invoice/sign', $this->httpCalls[0]['url']);
        $this->assertSame('recibido', $this->invoiceRepository->statusUpdates[1]['status']);
    }

    public function testProbarReenvioConResultadoIsReceivedFalseIsAuthorizedFalse(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => false, 'isAuthorized' => false];
        $this->mockHttpResult(false, false, 'AK-RETRY-FULL');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);
        $payload = $this->decodeRequestPayload($this->httpCalls[0]['args']);

        $this->assertTrue($result['ok']);
        $this->assertStringEndsWith('/invoice/retry', $this->httpCalls[0]['url']);
        $this->assertSame('full', $payload['retryMode'] ?? null);
        $this->assertArrayHasKey('invoice', $payload);
    }

    public function testProbarReenvioConResultadosIsReceivedTrueIsAuthorizedFalse(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => true, 'isAuthorized' => false];
        $this->mockHttpResult(true, false, 'AK-RETRY-AUTH');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);
        $payload = $this->decodeRequestPayload($this->httpCalls[0]['args']);

        $this->assertTrue($result['ok']);
        $this->assertStringEndsWith('/invoice/retry', $this->httpCalls[0]['url']);
        $this->assertSame('authorization_only', $payload['retryMode'] ?? null);
        $this->assertSame('AK-RETRY-AUTH', $payload['accessKey'] ?? null);
    }

    public function testProbarReenvioConResultadosIsReceivedTrueIsAuthorizedTrue(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => true, 'isAuthorized' => true];
        $this->mockHttpResult(true, true, 'AK-RETRY-DONE');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);

        $this->assertTrue($result['ok']);
        $this->assertCount(0, $this->httpCalls);
    }

    public function testRetryAuthorizationOnlyDebeEnviarSoloAccessKeySinInvoiceCompleta(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => true, 'isAuthorized' => false];
        $this->invoiceRepository->sriAccessKey = 'AK-RESPUESTA';
        $this->invoiceRepository->storedRequestData = [
            'documentInfo' => ['sequential' => '000000123', 'accessKey' => 'AK-PREVIA-REQUEST'],
            'customer' => ['customerName' => 'Cliente Test'],
            'payment' => ['totalAmount' => '115.00'],
            'additionalInfo' => [],
            'totalsWithTax' => [['taxCode' => '2', 'percentageCode' => '2', 'taxableBase' => '100.00', 'taxValue' => '15.00']],
        ];
        $this->mockHttpResult(true, false, 'AK-RESPUESTA');

        $this->service->registerManualSriSendAttemptDetailed($this->order);
        $payload = $this->decodeRequestPayload($this->httpCalls[0]['args']);

        $this->assertStringEndsWith('/invoice/retry', $this->httpCalls[0]['url']);
        $this->assertSame('authorization_only', $payload['retryMode'] ?? null);
        $this->assertSame('AK-RESPUESTA', $payload['accessKey'] ?? null);
        $this->assertArrayNotHasKey('invoice', $payload);
    }

    public function testRetryFullDebeEnviarInvoiceCompletaPersistida(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => false, 'isAuthorized' => false];
        $this->invoiceRepository->storedRequestData = [
            'documentInfo' => ['sequential' => '000000888', 'accessKey' => 'AK-FULL'],
            'customer' => ['customerName' => 'Cliente Full'],
            'payment' => ['totalAmount' => '230.00', 'paymentMethodCode' => '20', 'totalPayment' => '230.00'],
            'details' => [['productCode' => 'SKU-PERSIST', 'productName' => 'Persisted Product']],
            'additionalInfo' => [['name' => 'email', 'value' => 'full@example.com']],
            'totalsWithTax' => [['taxCode' => '2', 'percentageCode' => '2', 'taxableBase' => '200.00', 'taxValue' => '30.00']],
        ];
        $this->mockHttpResult(false, false, 'AK-FULL');

        $this->service->registerManualSriSendAttemptDetailed($this->order);
        $payload = $this->decodeRequestPayload($this->httpCalls[0]['args']);

        $this->assertStringEndsWith('/invoice/retry', $this->httpCalls[0]['url']);
        $this->assertSame('full', $payload['retryMode'] ?? null);
        $this->assertSame('000000888', $payload['invoice']['documentInfo']['sequential'] ?? null);
        $this->assertSame('Cliente Full', $payload['invoice']['customer']['customerName'] ?? null);
        $this->assertSame('SKU-PERSIST', $payload['invoice']['details'][0]['productCode'] ?? null);
        $this->assertSame('20', $payload['invoice']['payment']['payments'][0]['paymentMethodCode'] ?? null);
        $this->assertSame('230.00', $payload['invoice']['payment']['payments'][0]['total'] ?? null);
    }

    public function testNoDebePersistirErroresDetalladosCuandoApiRespondeRfc7807(): void
    {
        $this->mockHttpProblemResponse(
            409,
            [
                'type' => 'urn:problem:already_received',
                'title' => 'Conflict',
                'status' => 409,
                'detail' => 'Detalle tecnico del API',
                'errorCode' => 'already_received',
                'internalDetail' => 'Stacktrace sensible',
                'result' => [
                    'accessKey' => 'AK-ERROR',
                    'isReceived' => true,
                    'isAuthorized' => false,
                    'xmlFileSigned' => null,
                ],
            ]
        );

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);

        $this->assertFalse($result['ok']);
        $this->assertSame('AK-ERROR', $this->invoiceRepository->lastResponseUpdate['accessKey'] ?? null);
        $this->assertTrue($this->invoiceRepository->lastResponseUpdate['isReceived'] ?? false);
        $this->assertFalse($this->invoiceRepository->lastResponseUpdate['isAuthorized'] ?? true);
        $this->assertArrayHasKey('xmlFileSigned', $this->invoiceRepository->lastResponseUpdate ?? []);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['xmlFileSigned']);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorType'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorStatus'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorInstance'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorCode'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorTitle'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorDetail'] ?? null);
        $this->assertNull($this->invoiceRepository->lastResponseUpdate['errorInternalDetail'] ?? null);
        $this->assertSame('recibido', $this->invoiceRepository->statusUpdates[1]['status'] ?? null);
    }

    public function testInvoiceAttemptsDebeRegistrarEndpointYModoDelIntento(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => true, 'isAuthorized' => false];
        $this->mockHttpResult(true, false, 'AK-ATTEMPT');

        $this->service->registerManualSriSendAttemptDetailed($this->order);

        $requestPayload = $this->attemptRepository->started['requestPayload'] ?? [];
        $this->assertSame('/invoice/retry', $this->attemptRepository->started['endpointUsed'] ?? null);
        $this->assertSame('authorization_only', $this->attemptRepository->started['retryMode'] ?? null);
        $this->assertSame('/invoice/retry', $requestPayload['endpointUsed'] ?? null);
        $this->assertSame('authorization_only', $requestPayload['retryMode'] ?? null);
    }

    public function testNoDebeReenviarCuandoInvoiceYaEstaAutorizada(): void
    {
        $this->invoiceRepository->sriStatus = ['isReceived' => true, 'isAuthorized' => true];
        $this->mockHttpResult(true, true, 'AK-AUTH');

        $result = $this->service->registerManualSriSendAttemptDetailed($this->order);

        $this->assertTrue($result['ok']);
        $this->assertCount(0, $this->httpCalls);
    }

    private function mockHttpResult(bool $isReceived, bool $isAuthorized, string $accessKey): void
    {
        $this->httpCalls = [];
        $this->invoiceRepository->statusUpdates = [];

        $storedRequestData = $this->invoiceRepository->storedRequestData ?? [];
        $documentInfo = is_array($storedRequestData['documentInfo'] ?? null) ? $storedRequestData['documentInfo'] : [];
        $storedRequestData['documentInfo'] = array_merge(
            ['sequential' => '000000123', 'accessKey' => $accessKey],
            $documentInfo
        );
        $storedRequestData['customer'] = is_array($storedRequestData['customer'] ?? null) ? $storedRequestData['customer'] : [];
        $storedRequestData['payment'] = is_array($storedRequestData['payment'] ?? null) ? $storedRequestData['payment'] : [];
        $storedRequestData['additionalInfo'] = is_array($storedRequestData['additionalInfo'] ?? null)
            ? $storedRequestData['additionalInfo']
            : [];
        $storedRequestData['totalsWithTax'] = is_array($storedRequestData['totalsWithTax'] ?? null)
            ? $storedRequestData['totalsWithTax']
            : [];
        $this->invoiceRepository->storedRequestData = $storedRequestData;

        $this->httpCalls = [];
        $thisRef = $this;
        $GLOBALS['facturacion_ec_test_http_handler'] = static function (string $url, array $args) use (
            &$thisRef,
            $isReceived,
            $isAuthorized,
            $accessKey
        ): array {
            $thisRef->httpCalls[] = ['url' => $url, 'args' => $args];

            return [
                'response' => ['code' => 200],
                'body' => (string) json_encode([
                    'result' => [
                        'accessKey' => $accessKey,
                        'isReceived' => $isReceived,
                        'isAuthorized' => $isAuthorized,
                        'xmlFileSigned' => 'base64xml',
                    ],
                ]),
            ];
        };
    }

    /**
     * @param array<string, mixed> $problemBody
     */
    private function mockHttpProblemResponse(int $statusCode, array $problemBody): void
    {
        $this->httpCalls = [];
        $this->invoiceRepository->statusUpdates = [];

        $thisRef = $this;
        $GLOBALS['facturacion_ec_test_http_handler'] = static function (string $url, array $args) use (
            &$thisRef,
            $statusCode,
            $problemBody
        ): array {
            $thisRef->httpCalls[] = ['url' => $url, 'args' => $args];

            return [
                'response' => ['code' => $statusCode],
                'body' => (string) json_encode($problemBody),
            ];
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function decodeRequestPayload(array $args): array
    {
        $body = (string) ($args['body'] ?? '{}');
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
