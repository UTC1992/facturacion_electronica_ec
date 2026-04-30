<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Domain;

final class BusinessData
{
    public ?int $id;
    public string $tradeName;
    public string $businessName;
    public string $businessAddress;
    public string $ruc;
    public string $iconUrl;
    public string $signature;
    public string $secretKey;
    public string $environment;
    public string $apiBaseUrl;
    public string $taxTypeCode;
    public int $taxCatalogId;
    public string $paymentMethodCode;
    public string $branch;
    public string $emissionPoint;
    public ?string $sequential;
    public string $obligatedAccounting;

    public function __construct(
        ?int $id,
        string $tradeName,
        string $businessName,
        string $businessAddress,
        string $ruc,
        string $iconUrl,
        string $signature,
        string $secretKey,
        string $environment,
        string $apiBaseUrl,
        string $taxTypeCode,
        int $taxCatalogId,
        string $paymentMethodCode,
        string $branch,
        string $emissionPoint,
        ?string $sequential,
        string $obligatedAccounting
    ) {
        $this->id = $id;
        $this->tradeName = $tradeName;
        $this->businessName = $businessName;
        $this->businessAddress = $businessAddress;
        $this->ruc = $ruc;
        $this->iconUrl = $iconUrl;
        $this->signature = $signature;
        $this->secretKey = $secretKey;
        $this->environment = $environment;
        $this->apiBaseUrl = $apiBaseUrl;
        $this->taxTypeCode = $taxTypeCode;
        $this->taxCatalogId = $taxCatalogId;
        $this->paymentMethodCode = $paymentMethodCode;
        $this->branch = $branch;
        $this->emissionPoint = $emissionPoint;
        $this->sequential = $sequential;
        $this->obligatedAccounting = $obligatedAccounting;
    }
}
