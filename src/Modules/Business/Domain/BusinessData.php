<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Domain;

final class BusinessData
{
    public ?int $id;
    public string $tradeName;
    public string $businessName;
    public string $ruc;
    public string $iconUrl;
    public string $signature;
    public string $secretKey;
    public string $environment;
    public string $apiBaseUrl;
    public string $taxTypeCode;
    public int $taxCatalogId;
    public string $branch;
    public string $emissionPoint;
    public ?string $sequential;

    public function __construct(
        ?int $id,
        string $tradeName,
        string $businessName,
        string $ruc,
        string $iconUrl,
        string $signature,
        string $secretKey,
        string $environment,
        string $apiBaseUrl,
        string $taxTypeCode,
        int $taxCatalogId,
        string $branch,
        string $emissionPoint,
        ?string $sequential
    ) {
        $this->id = $id;
        $this->tradeName = $tradeName;
        $this->businessName = $businessName;
        $this->ruc = $ruc;
        $this->iconUrl = $iconUrl;
        $this->signature = $signature;
        $this->secretKey = $secretKey;
        $this->environment = $environment;
        $this->apiBaseUrl = $apiBaseUrl;
        $this->taxTypeCode = $taxTypeCode;
        $this->taxCatalogId = $taxCatalogId;
        $this->branch = $branch;
        $this->emissionPoint = $emissionPoint;
        $this->sequential = $sequential;
    }
}
