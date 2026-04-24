<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\App;

use RuntimeException;

final class ValidationException extends RuntimeException
{
    /**
     * @var array<string, string>
     */
    private array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(array $errors)
    {
        parent::__construct('Validation failed for business data.');
        $this->errors = $errors;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
