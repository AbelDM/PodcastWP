<?php
/**
 * Importación y exportación segura (JSON) de ajustes y campos personalizados de PodcastWP.
 *
 * @package PodcastWP\Admin
 */

declare(strict_types=1);

namespace PodcastWP\Admin;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\CustomFieldsManager;
use PodcastWP\Security\NonceGuard;

defined('ABSPATH') || exit;

/**
 * Maneja la exportación e importación validada de la configuración del plugin.
 */
final class ImportExport
{
    /**
     * Registra los handlers admin_post para exportar e importar configuración.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('admin_post_pwp_export_settings', $this, 'handleExport', 10, 0);
        $loader->addAction('admin_post_pwp_import_settings', $this, 'handleImport', 10, 0);
    }

    /**
     * Exporta ajustes y campos personalizados en un archivo JSON descargable.
     */
    public function handleExport(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('No tienes permisos para exportar la configuración.', 'podcastwp'), 403);
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_IMPORT, '_pwp_import_nonce')) {
            wp_die(esc_html__('Nonce de seguridad inválido.', 'podcastwp'), 403);
        }

        $payload = [
            'plugin'        => 'PodcastWP',
            'version'       => PWP_VERSION,
            'exported_at'   => gmdate('c'),
            'settings'      => Plugin::getSettings(),
            'custom_fields' => CustomFieldsManager::getFieldDefinitions(),
        ];

        $filename = 'podcastwp-settings-' . gmdate('Y-m-d') . '.json';

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Importa y sanitiza un archivo JSON de configuración de PodcastWP.
     */
    public function handleImport(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('No tienes permisos para importar configuración.', 'podcastwp'), 403);
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_IMPORT, '_pwp_import_nonce')) {
            wp_die(esc_html__('Nonce de seguridad inválido.', 'podcastwp'), 403);
        }

        $redirect_url = admin_url('edit.php?post_type=pwp_audio&page=pwp-settings&tab=security');

        if (
            empty($_FILES['pwp_import_file']['tmp_name'])
            || !is_uploaded_file((string) $_FILES['pwp_import_file']['tmp_name'])
        ) {
            $this->redirectWithNotice($redirect_url, 'error', __('No se recibió ningún archivo JSON válido.', 'podcastwp'));
        }

        $file_name = isset($_FILES['pwp_import_file']['name'])
            ? sanitize_file_name((string) $_FILES['pwp_import_file']['name'])
            : '';
        $ext = strtolower((string) pathinfo($file_name, PATHINFO_EXTENSION));

        if ($ext !== 'json') {
            $this->redirectWithNotice($redirect_url, 'error', __('El archivo debe tener extensión .json.', 'podcastwp'));
        }

        $file_size = (int) ($_FILES['pwp_import_file']['size'] ?? 0);
        if ($file_size <= 0 || $file_size > 512 * 1024) {
            $this->redirectWithNotice($redirect_url, 'error', __('El archivo JSON está vacío o supera el límite permitido (512 KB).', 'podcastwp'));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $raw_content = file_get_contents((string) $_FILES['pwp_import_file']['tmp_name']);
        if (!is_string($raw_content) || $raw_content === '') {
            $this->redirectWithNotice($redirect_url, 'error', __('No se pudo leer el contenido del archivo.', 'podcastwp'));
        }

        $decoded = json_decode($raw_content, true);
        if (!is_array($decoded) || ($decoded['plugin'] ?? '') !== 'PodcastWP') {
            $this->redirectWithNotice($redirect_url, 'error', __('El archivo JSON no corresponde a una exportación válida de PodcastWP.', 'podcastwp'));
        }

        if (isset($decoded['settings']) && is_array($decoded['settings'])) {
            $sanitized_settings = SettingsPage::sanitizeFullSettings($decoded['settings']);
            update_option('pwp_settings', $sanitized_settings, false);
        }

        if (isset($decoded['custom_fields']) && is_array($decoded['custom_fields'])) {
            CustomFieldsManager::saveFieldDefinitions($decoded['custom_fields']);
        }

        flush_rewrite_rules();

        $this->redirectWithNotice($redirect_url, 'success', __('Configuración y campos personalizados importados correctamente.', 'podcastwp'));
    }

    /**
     * Guarda un aviso temporal y redirige de vuelta a Ajustes.
     */
    private function redirectWithNotice(string $url, string $type, string $message): never
    {
        set_transient(
            'pwp_settings_notice_' . get_current_user_id(),
            ['type' => $type, 'message' => $message],
            60
        );

        wp_safe_redirect($url);
        exit;
    }
}
