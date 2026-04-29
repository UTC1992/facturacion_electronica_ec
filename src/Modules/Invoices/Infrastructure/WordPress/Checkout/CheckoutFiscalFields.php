<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Invoices\Infrastructure\WordPress\Checkout;

use WC_Order;
use WP_Error;

final class CheckoutFiscalFields
{
    private const FIELD_DOCUMENT_TYPE = 'facturacion-ec/document-type';
    private const FIELD_IDENTIFICATION = 'facturacion-ec/identification';

    public function register(): void
    {
        add_action('woocommerce_init', [$this, 'registerAdditionalFields']);
        add_action('woocommerce_validate_additional_field', [$this, 'validateAdditionalField'], 10, 3);
        add_action('woocommerce_blocks_validate_location_address_fields', [$this, 'validateAddressFields'], 10, 3);
        add_action('woocommerce_set_additional_field_value', [$this, 'mapAdditionalFieldsToOrderMeta'], 10, 4);
    }

    public function registerAdditionalFields(): void
    {
        if (!function_exists('woocommerce_register_additional_checkout_field')) {
            return;
        }

        woocommerce_register_additional_checkout_field(
            [
                'id' => self::FIELD_DOCUMENT_TYPE,
                'label' => 'Tipo de documento',
                'location' => 'address',
                'type' => 'select',
                'required' => true,
                'options' => [
                    ['value' => '04', 'label' => 'RUC'],
                    ['value' => '05', 'label' => 'Cedula'],
                ],
            ]
        );

        woocommerce_register_additional_checkout_field(
            [
                'id' => self::FIELD_IDENTIFICATION,
                'label' => 'Identificacion',
                'location' => 'address',
                'type' => 'text',
                'required' => true,
            ]
        );
    }

    public function validateAdditionalField(WP_Error $errors, string $fieldKey, $fieldValue): void
    {
        if ($fieldKey !== self::FIELD_IDENTIFICATION) {
            return;
        }

        $identification = $this->normalizeIdentification((string) $fieldValue);
        if ($identification === '') {
            $errors->add('facturacionEcIdentification', 'La identificacion es obligatoria.');
            return;
        }

        if (!preg_match('/^[A-Za-z0-9]+$/', $identification)) {
            $errors->add('facturacionEcIdentificationFormat', 'La identificacion contiene caracteres no validos.');
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function validateAddressFields(WP_Error $errors, array $fields, string $group): void
    {
        if ($group !== 'billing') {
            return;
        }

        $documentType = sanitize_text_field((string) ($fields[self::FIELD_DOCUMENT_TYPE] ?? ''));
        $identification = $this->normalizeIdentification((string) ($fields[self::FIELD_IDENTIFICATION] ?? ''));

        $allowedDocumentTypes = ['04', '05'];
        if (!in_array($documentType, $allowedDocumentTypes, true)) {
            $errors->add('facturacionEcDocumentType', 'Selecciona un tipo de documento valido.');
            return;
        }

        if ($identification === '') {
            $errors->add('facturacionEcIdentification', 'La identificacion es obligatoria.');
            return;
        }

        if ($documentType === '05' && !preg_match('/^\d{10}$/', $identification)) {
            $errors->add('facturacionEcIdentificationCedula', 'La cedula debe tener 10 digitos.');
        }

        if ($documentType === '04' && !preg_match('/^\d{13}$/', $identification)) {
            $errors->add('facturacionEcIdentificationRuc', 'El RUC debe tener 13 digitos.');
        }
    }

    /**
     * @param WC_Order|mixed $wcObject
     * @param mixed $value
     */
    public function mapAdditionalFieldsToOrderMeta(string $key, $value, string $group, $wcObject): void
    {
        if ($group !== 'billing' || !($wcObject instanceof WC_Order)) {
            return;
        }

        if ($key === self::FIELD_DOCUMENT_TYPE) {
            $wcObject->update_meta_data('_facturacionEcDocumentType', sanitize_text_field((string) $value));
        }

        if ($key === self::FIELD_IDENTIFICATION) {
            $wcObject->update_meta_data('_facturacionEcIdentification', $this->normalizeIdentification((string) $value));
        }
    }

    private function normalizeIdentification(string $identification): string
    {
        $identification = preg_replace('/\s+/', '', $identification) ?? '';

        return sanitize_text_field($identification);
    }
}
