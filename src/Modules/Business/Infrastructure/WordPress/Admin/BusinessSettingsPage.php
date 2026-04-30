<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\WordPress\Admin;

use FacturacionEc\Modules\Business\App\BusinessService;
use FacturacionEc\Modules\Business\App\ValidationException;
use FacturacionEc\Modules\Business\Domain\BusinessData;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbPaymentMethodCatalogRepository;
use FacturacionEc\Modules\Business\Infrastructure\Persistence\WpdbTaxCatalogRepository;
use Throwable;

final class BusinessSettingsPage
{
    private const MENU_SLUG = 'facturacion-ec-business-settings';
    private const ACTION_SAVE = 'facturacionEcSaveBusinessSettings';
    private const NONCE_ACTION = 'facturacionEcBusinessSettingsNonce';

    private BusinessService $businessService;
    private WpdbTaxCatalogRepository $taxCatalogRepository;
    private WpdbPaymentMethodCatalogRepository $paymentMethodCatalogRepository;

    public function __construct(
        BusinessService $businessService,
        WpdbTaxCatalogRepository $taxCatalogRepository,
        WpdbPaymentMethodCatalogRepository $paymentMethodCatalogRepository
    )
    {
        $this->businessService = $businessService;
        $this->taxCatalogRepository = $taxCatalogRepository;
        $this->paymentMethodCatalogRepository = $paymentMethodCatalogRepository;
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_post_' . self::ACTION_SAVE, [$this, 'handleSave']);
    }

    public function registerMenu(): void
    {
        add_menu_page(
            'Facturacion EC',
            'Facturacion EC',
            'manage_options',
            self::MENU_SLUG,
            [$this, 'renderPage'],
            'dashicons-media-spreadsheet',
            56
        );
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('No tienes permisos para acceder a esta pagina.');
        }

        $business = $this->businessService->read();
        $errors = $this->getErrorsFromQuery();
        $isSaved = isset($_GET['saved']) && $_GET['saved'] === '1';

        ?>
        <div class="wrap">
            <h1>Configuracion fiscal</h1>

            <?php if ($isSaved) : ?>
                <div class="notice notice-success is-dismissible"><p>Configuracion guardada correctamente.</p></div>
            <?php endif; ?>

            <?php if ($errors !== []) : ?>
                <div class="notice notice-error">
                    <p>No se pudo guardar la configuracion:</p>
                    <ul>
                        <?php foreach ($errors as $error) : ?>
                            <li><?php echo esc_html($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION_SAVE); ?>">
                <?php wp_nonce_field(self::NONCE_ACTION, '_wpnonceFacturacionEcBusinessSettings'); ?>
                <input type="hidden" name="id" value="<?php echo esc_attr((string) ($business->id ?? '')); ?>">
                <input type="hidden" name="currentIconUrl" value="<?php echo esc_attr($business->iconUrl ?? ''); ?>">

                <table class="form-table" role="presentation">
                    <?php $this->renderInput('tradeName', 'Nombre del comercio', $business->tradeName ?? ''); ?>
                    <?php $this->renderInput('businessName', 'Razon social', $business->businessName ?? ''); ?>
                    <?php $this->renderInput('businessAddress', 'Direccion del negocio', $business->businessAddress ?? ''); ?>
                    <?php $this->renderInput('ruc', 'RUC', $business->ruc ?? ''); ?>
                    <?php $this->renderLogoUpload($business->iconUrl ?? ''); ?>
                    <?php $this->renderInput('apiBaseUrl', 'API Base URL', $business->apiBaseUrl ?? '', 'url', 'Ej: https://tu-servicio.com', ['required' => 'required']); ?>
                    <?php $this->renderEnvironmentSelect($business->environment ?? ''); ?>
                    <?php $this->renderTaxTypeSelect($business->taxTypeCode ?? ''); ?>
                    <?php $this->renderTaxPercentageSelect($business->taxCatalogId ?? 0); ?>
                    <?php $this->renderPaymentMethodCodeSelect($business->paymentMethodCode ?? '01'); ?>
                    <?php $this->renderInput('branch', 'Sucursal', $this->formatThreeDigits($business->branch ?? ''), 'text', '3 digitos.', ['maxlength' => '3', 'pattern' => '[0-9]{3}', 'inputmode' => 'numeric']); ?>
                    <?php $this->renderInput('emissionPoint', 'Punto de emision', $this->formatThreeDigits($business->emissionPoint ?? ''), 'text', '3 digitos.', ['maxlength' => '3', 'pattern' => '[0-9]{3}', 'inputmode' => 'numeric']); ?>
                    <?php $this->renderInput('sequential', 'Secuencial', $business->sequential ?? '', 'text', 'Opcional, de 1 a 9 digitos.'); ?>
                    <?php $this->renderCheckbox('obligatedAccounting', 'Obligado a llevar contabilidad', ($business->obligatedAccounting ?? 'NO') === 'SI'); ?>
                </table>

                <?php submit_button('Guardar configuracion'); ?>
            </form>
        </div>
        <?php
    }

    public function handleSave(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('No tienes permisos para realizar esta accion.');
        }

        check_admin_referer(self::NONCE_ACTION, '_wpnonceFacturacionEcBusinessSettings');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

        try {
            $businessData = $this->buildBusinessDataFromPost();

            if ($id > 0) {
                $this->businessService->update($id, $businessData);
            } else {
                $this->businessService->create($businessData);
            }

            $this->redirect(['saved' => '1']);
        } catch (ValidationException $exception) {
            $this->redirect(['errors' => rawurlencode(wp_json_encode(array_values($exception->errors())) ?: '[]')]);
        } catch (Throwable $exception) {
            $this->redirect(['errors' => rawurlencode(wp_json_encode([$exception->getMessage()]) ?: '[]')]);
        }
    }

    private function buildBusinessDataFromPost(): BusinessData
    {
        $currentBusiness = $this->businessService->read();
        $sequential = isset($_POST['sequential']) ? sanitize_text_field((string) $_POST['sequential']) : '';
        if ($sequential === '') {
            $sequential = null;
        }

        $iconUrl = $this->resolveLogoFilePath();

        $branch = $this->formatThreeDigits((string) ($_POST['branch'] ?? ''));
        $emissionPoint = $this->formatThreeDigits((string) ($_POST['emissionPoint'] ?? ''));
        $obligatedAccounting = isset($_POST['obligatedAccounting']) ? 'SI' : 'NO';

        return new BusinessData(
            isset($_POST['id']) ? (int) $_POST['id'] : null,
            sanitize_text_field((string) ($_POST['tradeName'] ?? '')),
            sanitize_text_field((string) ($_POST['businessName'] ?? '')),
            sanitize_text_field((string) ($_POST['businessAddress'] ?? '')),
            sanitize_text_field((string) ($_POST['ruc'] ?? '')),
            $iconUrl,
            $currentBusiness->signature ?? '',
            $currentBusiness->secretKey ?? '',
            sanitize_text_field((string) ($_POST['environment'] ?? '')),
            esc_url_raw((string) ($_POST['apiBaseUrl'] ?? '')),
            sanitize_text_field((string) ($_POST['taxTypeCode'] ?? '')),
            isset($_POST['taxCatalogId']) ? (int) $_POST['taxCatalogId'] : 0,
            sanitize_text_field((string) ($_POST['paymentMethodCode'] ?? '01')),
            $branch,
            $emissionPoint,
            $sequential,
            $obligatedAccounting
        );
    }

    /**
     * @return array<int, string>
     */
    private function getErrorsFromQuery(): array
    {
        if (!isset($_GET['errors'])) {
            return [];
        }

        $decoded = json_decode(wp_unslash((string) $_GET['errors']), true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_map('strval', $decoded);
    }

    /**
     * @param array<string, string> $params
     */
    private function redirect(array $params): void
    {
        $url = add_query_arg(
            $params,
            admin_url('admin.php?page=' . self::MENU_SLUG)
        );

        wp_safe_redirect($url);
        exit;
    }

    private function renderInput(
        string $name,
        string $label,
        string $value,
        string $type = 'text',
        string $description = '',
        array $attributes = []
    ): void {
        $attributesHtml = '';
        foreach ($attributes as $attributeName => $attributeValue) {
            $attributesHtml .= ' ' . esc_attr((string) $attributeName) . '="' . esc_attr((string) $attributeValue) . '"';
        }

        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input
                    type="<?php echo esc_attr($type); ?>"
                    class="regular-text"
                    id="<?php echo esc_attr($name); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    <?php echo wp_kses_post($attributesHtml); ?>
                >
                <?php if ($description !== '') : ?>
                    <p class="description"><?php echo esc_html($description); ?></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    private function renderEnvironmentSelect(string $value): void
    {
        ?>
        <tr>
            <th scope="row"><label for="environment">Ambiente</label></th>
            <td>
                <select id="environment" name="environment" required>
                    <option value="">Selecciona ambiente</option>
                    <option value="1" <?php selected($value, '1'); ?>>Pruebas / Desarrollo</option>
                    <option value="2" <?php selected($value, '2'); ?>>Produccion</option>
                </select>
            </td>
        </tr>
        <?php
    }

    private function renderCheckbox(string $name, string $label, bool $isChecked, string $description = ''): void
    {
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td>
                <label for="<?php echo esc_attr($name); ?>">
                    <input
                        type="checkbox"
                        id="<?php echo esc_attr($name); ?>"
                        name="<?php echo esc_attr($name); ?>"
                        value="1"
                        <?php checked($isChecked); ?>
                    >
                    <?php echo esc_html($label); ?>
                </label>
                <?php if ($description !== '') : ?>
                    <p class="description"><?php echo esc_html($description); ?></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    private function renderTaxTypeSelect(string $value): void
    {
        ?>
        <tr>
            <th scope="row"><label for="taxTypeCode">Tipo de impuesto</label></th>
            <td>
                <select id="taxTypeCode" name="taxTypeCode" required>
                    <option value="">Selecciona tipo de impuesto</option>
                    <option value="2" <?php selected($value, '2'); ?>>IVA</option>
                </select>
            </td>
        </tr>
        <?php
    }

    private function renderTaxPercentageSelect(int $value): void
    {
        $catalog = $this->taxCatalogRepository->all();

        ?>
        <tr>
            <th scope="row"><label for="taxCatalogId">Porcentaje de impuesto</label></th>
            <td>
                <select id="taxCatalogId" name="taxCatalogId" required>
                    <option value="">Selecciona porcentaje</option>
                    <?php foreach ($catalog as $item) : ?>
                        <option value="<?php echo esc_attr((string) $item['id']); ?>" <?php selected($value, $item['id']); ?>>
                            <?php echo esc_html($item['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php
    }

    private function renderPaymentMethodCodeSelect(string $value): void
    {
        $catalog = $this->paymentMethodCatalogRepository->all();

        ?>
        <tr>
            <th scope="row"><label for="paymentMethodCode">Metodo de pago SRI</label></th>
            <td>
                <select id="paymentMethodCode" name="paymentMethodCode" required>
                    <option value="">Selecciona metodo de pago</option>
                    <?php foreach ($catalog as $item) : ?>
                        <option value="<?php echo esc_attr((string) $item['code']); ?>" <?php selected($value, (string) $item['code']); ?>>
                            <?php echo esc_html((string) $item['code'] . ' - ' . (string) $item['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <?php
    }

    private function renderLogoUpload(string $currentIconUrl): void
    {
        ?>
        <tr>
            <th scope="row"><label for="logoFile">Logo</label></th>
            <td>
                <input type="file" id="logoFile" name="logoFile" accept="image/*">
                <p class="description">Sube una imagen para el logo.</p>
                <?php if ($currentIconUrl !== '') : ?>
                    <p><a href="<?php echo esc_url($currentIconUrl); ?>" target="_blank" rel="noopener noreferrer">Ver logo actual</a></p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    private function resolveLogoFilePath(): string
    {
        $fallback = esc_url_raw((string) ($_POST['currentIconUrl'] ?? ''));
        if (!isset($_FILES['logoFile']) || (int) ($_FILES['logoFile']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $fallback;
        }

        $file = $_FILES['logoFile'];
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new ValidationException(['logoFile' => 'No se pudo subir el logo.']);
        }

        $fileName = (string) ($file['name'] ?? '');
        $tmpName = (string) ($file['tmp_name'] ?? '');
        $fileType = wp_check_filetype($fileName);
        if (($fileType['type'] ?? '') === '' || strpos((string) $fileType['type'], 'image/') !== 0) {
            throw new ValidationException(['logoFile' => 'El logo debe ser una imagen valida.']);
        }

        return $this->storeUploadedFile($tmpName, $fileName, 'logos');
    }

    private function storeUploadedFile(string $tmpPath, string $originalName, string $subDir): string
    {
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new ValidationException(['upload' => 'Archivo invalido para subir.']);
        }

        $uploadDir = wp_upload_dir();
        if (!empty($uploadDir['error'])) {
            throw new ValidationException(['upload' => (string) $uploadDir['error']]);
        }

        $baseDir = trailingslashit((string) $uploadDir['basedir']) . 'facturacion-ec/' . $subDir;
        $baseUrl = trailingslashit((string) $uploadDir['baseurl']) . 'facturacion-ec/' . $subDir;

        if (!wp_mkdir_p($baseDir)) {
            throw new ValidationException(['upload' => 'No se pudo crear la carpeta de subida.']);
        }

        $safeName = sanitize_file_name($originalName);
        $targetName = wp_unique_filename($baseDir, $safeName);
        $targetPath = trailingslashit($baseDir) . $targetName;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            throw new ValidationException(['upload' => 'No se pudo guardar el archivo subido.']);
        }

        return trailingslashit($baseUrl) . $targetName;
    }

    private function formatThreeDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) > 3) {
            return $digits;
        }

        return str_pad($digits, 3, '0', STR_PAD_LEFT);
    }
}
