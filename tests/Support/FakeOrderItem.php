<?php

declare(strict_types=1);

namespace Tests\Support;

final class FakeOrderItem
{
    private float $total;
    private float $totalTax;

    public function __construct(float $total, float $totalTax)
    {
        $this->total = $total;
        $this->totalTax = $totalTax;
    }

    public function get_total(): float
    {
        return $this->total;
    }

    public function get_total_tax(): float
    {
        return $this->totalTax;
    }

    public function get_taxes(): array
    {
        return ['total' => [1 => $this->totalTax]];
    }

    public function get_quantity(): int
    {
        return 1;
    }

    public function get_subtotal(): float
    {
        return $this->total;
    }

    public function get_product_id(): int
    {
        return 501;
    }

    public function get_name(): string
    {
        return 'Producto Test';
    }
}
