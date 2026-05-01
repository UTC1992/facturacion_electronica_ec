<?php

declare(strict_types=1);

namespace Tests\Support;

use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Domain\BusinessRepository;

final class FakeBusinessRepository implements BusinessRepository
{
    public ?BusinessData $business;

    public function __construct(?BusinessData $business = null)
    {
        $this->business = $business;
    }

    public function create(BusinessData $businessData): int
    {
        $this->business = $businessData;

        return 1;
    }

    public function read(): ?BusinessData
    {
        return $this->business;
    }

    public function update(int $id, BusinessData $businessData): bool
    {
        $this->business = $businessData;

        return true;
    }
}
