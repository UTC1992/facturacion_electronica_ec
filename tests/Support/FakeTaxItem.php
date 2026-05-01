<?php

declare(strict_types=1);

namespace Tests\Support;

final class FakeTaxItem
{
    private int $rateId;
    private float $ratePercent;

    public function __construct(int $rateId, float $ratePercent)
    {
        $this->rateId = $rateId;
        $this->ratePercent = $ratePercent;
    }

    public function get_rate_id(): int
    {
        return $this->rateId;
    }

    public function get_rate_percent(): float
    {
        return $this->ratePercent;
    }
}
