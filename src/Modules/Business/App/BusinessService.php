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
            trim($businessData->businessAddress),
            preg_replace('/\D+/', '', $businessData->ruc) ?? '',
            trim($businessData->iconUrl),
            trim($businessData->signature),
            trim($businessData->secretKey),
            trim($businessData->environment),
            trim($businessData->apiBaseUrl),
            trim($businessData->taxTypeCode),
            $businessData->taxCatalogId,
            trim($businessData->paymentMethodCode),
            $this->normalizeThreeDigitCode($businessData->branch),
            $this->normalizeThreeDigitCode($businessData->emissionPoint),
            $businessData->sequential !== null ? trim($businessData->sequential) : null,
            $this->normalizeObligatedAccounting($businessData->obligatedAccounting)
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

        if ($businessData->businessAddress === '') {
            $errors['businessAddress'] = 'Business address is required.';
        }

        if (!preg_match('/^\d{13}$/', $businessData->ruc)) {
            $errors['ruc'] = 'RUC must contain exactly 13 digits.';
        }

        if (!in_array($businessData->environment, ['1', '2'], true)) {
            $errors['environment'] = 'Environment is required and must be 1 (pruebas) or 2 (produccion).';
        }

        if ($businessData->apiBaseUrl === '' || filter_var($businessData->apiBaseUrl, FILTER_VALIDATE_URL) === false) {
            $errors['apiBaseUrl'] = 'API Base URL is required and must be a valid URL.';
        }

        if (!in_array($businessData->taxTypeCode, ['2'], true)) {
            $errors['taxTypeCode'] = 'Tax type is required and must be IVA (2).';
        }

        if ($businessData->taxCatalogId <= 0) {
            $errors['taxCatalogId'] = 'Tax percentage is required.';
        }

        if ($businessData->paymentMethodCode === '') {
            $errors['paymentMethodCode'] = 'Payment method code is required.';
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

    private function normalizeThreeDigitCode(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 3) {
            return $digits;
        }

        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }

    private function normalizeObligatedAccounting(string $value): string
    {
        return strtoupper(trim($value)) === 'SI' ? 'SI' : 'NO';
    }
}
