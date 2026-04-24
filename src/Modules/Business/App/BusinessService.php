<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\App;

use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Domain\BusinessRepository;
use RuntimeException;

final class BusinessService
{
    private BusinessRepository $businessRepository;

    public function __construct(BusinessRepository $businessRepository)
    {
        $this->businessRepository = $businessRepository;
    }

    public function create(BusinessData $businessData): int
    {
        $normalized = $this->normalize($businessData);
        $this->validate($normalized);

        $id = $this->businessRepository->create($normalized);
        if ($id <= 0) {
            throw new RuntimeException('Could not create business record.');
        }

        return $id;
    }

    public function read(): ?BusinessData
    {
        return $this->businessRepository->read();
    }

    public function update(int $id, BusinessData $businessData): bool
    {
        if ($id <= 0) {
            throw new ValidationException(['id' => 'Id must be greater than zero.']);
        }

        $normalized = $this->normalize($businessData);
        $this->validate($normalized);

        return $this->businessRepository->update($id, $normalized);
    }

    private function normalize(BusinessData $businessData): BusinessData
    {
        return new BusinessData(
            $businessData->id,
            trim($businessData->tradeName),
            trim($businessData->businessName),
            preg_replace('/\D+/', '', $businessData->ruc) ?? '',
            trim($businessData->iconUrl),
            trim($businessData->signature),
            trim($businessData->secretKey),
            strtolower(trim($businessData->environment)),
            trim($businessData->branch),
            trim($businessData->emissionPoint),
            $businessData->sequential !== null ? trim($businessData->sequential) : null
        );
    }

    private function validate(BusinessData $businessData): void
    {
        $errors = [];

        if ($businessData->tradeName === '') {
            $errors['tradeName'] = 'Trade name is required.';
        }

        if ($businessData->businessName === '') {
            $errors['businessName'] = 'Business name is required.';
        }

        if (!preg_match('/^\d{13}$/', $businessData->ruc)) {
            $errors['ruc'] = 'RUC must contain exactly 13 digits.';
        }

        if (!in_array($businessData->environment, ['test', 'production'], true)) {
            $errors['environment'] = 'Environment must be test or production.';
        }

        if (!preg_match('/^\d{3}$/', $businessData->branch)) {
            $errors['branch'] = 'Branch must contain exactly 3 digits.';
        }

        if (!preg_match('/^\d{3}$/', $businessData->emissionPoint)) {
            $errors['emissionPoint'] = 'Emission point must contain exactly 3 digits.';
        }

        if ($businessData->sequential !== null && $businessData->sequential !== '' && !preg_match('/^\d{1,9}$/', $businessData->sequential)) {
            $errors['sequential'] = 'Sequential must contain between 1 and 9 digits.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
