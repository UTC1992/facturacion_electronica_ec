<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\WordPress;

use FacturacionEc\Modules\Business\App\BusinessService;
use FacturacionEc\Modules\Business\Domain\BusinessRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbBusinessRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbPaymentMethodCatalogRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use FacturacionEc\Modules\Business\Infrastructure\WordPress\Admin\BusinessSettingsPage;

final class BusinessModuleServiceProvider
{
    private BusinessRepository $businessRepository;
    private BusinessService $businessService;
    private WpdbTaxCatalogRepository $taxCatalogRepository;
    private WpdbPaymentMethodCatalogRepository $paymentMethodCatalogRepository;

    public function __construct()
    {
        $this->businessRepository = new WpdbBusinessRepository();
        $this->taxCatalogRepository = new WpdbTaxCatalogRepository();
        $this->paymentMethodCatalogRepository = new WpdbPaymentMethodCatalogRepository();
        $this->businessService = new BusinessService($this->businessRepository);
    }

    public function register(): void
    {
        if (!is_admin()) {
            return;
        }

        (new BusinessSettingsPage(
            $this->businessService,
            $this->taxCatalogRepository,
            $this->paymentMethodCatalogRepository
        ))->register();
    }

    public function businessRepository(): BusinessRepository
    {
        return $this->businessRepository;
    }

    public function businessService(): BusinessService
    {
        return $this->businessService;
    }
}
