<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Domain;

interface BusinessRepository
{
    public function create(BusinessData $businessData): int;

    public function read(): ?BusinessData;

    public function update(int $id, BusinessData $businessData): bool;
}
