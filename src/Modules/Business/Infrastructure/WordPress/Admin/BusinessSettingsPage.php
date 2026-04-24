<?php

declare(strict_types=1);

namespace FacturacionEc\Modules\Business\Infrastructure\WordPress\Admin;

use FacturacionEc\Modules\Business\App\BusinessService;
use FacturacionEc\Modules\Business\App\ValidationException;
use FacturacionEc\Modules\Business\Domain\BusinessData;
use Throwable;

final class BusinessSettingsPage
{
    private const MENU_SLUG = 'facturacion-ec-business-settings';
    private const ACTION_SAVE = 'facturacionEcSaveBusinessSettings';
    private const NONCE_ACTION = 'facturacionEcBusinessSettingsNonce';

    private BusinessService $businessService;

    public function __construct(BusinessService $businessService)
    {
        $this->businessService = $businessService;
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
                    <?php $this->renderInput('ruc', 'RUC', $business->ruc ?? ''); ?>
                    <?php $this->renderLogoUpload($business->iconUrl ?? ''); ?>
                    <?php $this->renderEnvironmentSelect($business->environment ?? 'test'); ?>
                    <?php $this->renderInput('branch', 'Sucursal', $business->branch ?? '', 'text', '3 digitos.'); ?>
                    <?php $this->renderInput('emissionPoint', 'Punto de emision', $business->emissionPoint ?? '', 'text', '3 digitos.'); ?>
                    <?php $this->renderInput('sequential', 'Secuencial', $business->sequential ?? '', 'text', 'Opcional, de 1 a 9 digitos.'); ?>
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

        return new BusinessData(
            isset($_POST['id']) ? (int) $_POST['id'] : null,
            sanitize_text_field((string) ($_POST['tradeName'] ?? '')),
            sanitize_text_field((string) ($_POST['businessName'] ?? '')),
            sanitize_text_field((string) ($_POST['ruc'] ?? '')),
            $iconUrl,
            $currentBusiness->signature ?? '',
            $currentBusiness->secretKey ?? '',
            sanitize_text_field((string) ($_POST['environment'] ?? 'test')),
            sanitize_text_field((string) ($_POST['branch'] ?? '')),
            sanitize_text_field((string) ($_POST['emissionPoint'] ?? '')),
            $sequential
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
        string $description = ''
    ): void {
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
                <select id="environment" name="environment">
                    <option value="test" <?php selected($value, 'test'); ?>>Pruebas</option>
                    <option value="production" <?php selected($value, 'production'); ?>>Produccion</option>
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
}
