<?php
/**
 * Guardia de Nonces y Capacidades de WordPress para PodcastWP.
 *
 * @package PodcastWP\Security
 */

declare(strict_types=1);

namespace PodcastWP\Security;

defined('ABSPATH') || exit;

/**
 * Centraliza la creación y verificación de nonces y permisos de usuario.
 */
final class NonceGuard
{
    public const ACTION_METABOX     = 'pwp_save_audio_metabox';
    public const ACTION_SETTINGS    = 'pwp_save_settings';
    public const ACTION_FIELDS      = 'pwp_manage_custom_fields';
    public const ACTION_AJAX_PUBLIC = 'pwp_public_ajax';
    public const ACTION_AJAX_ADMIN  = 'pwp_admin_ajax';
    public const ACTION_DOWNLOAD    = 'pwp_download_audio';
    public const ACTION_IMPORT      = 'pwp_import_export';

    /**
     * Genera un campo nonce HTML para formularios y metaboxes.
     */
    public static function field(
        string $action,
        string $name = '_pwp_nonce',
        bool $referer = true,
        bool $echo = true
    ): string {
        return (string) wp_nonce_field($action, $name, $referer, $echo);
    }

    /**
     * Crea un token nonce para uso en JS o enlaces seguros.
     */
    public static function create(string $action): string
    {
        return wp_create_nonce($action);
    }

    /**
     * Verifica un nonce enviado por POST.
     */
    public static function verifyPost(string $action, string $field_name = '_pwp_nonce'): bool
    {
        if (!isset($_POST[$field_name])) {
            return false;
        }

        $nonce = sanitize_text_field(wp_unslash((string) $_POST[$field_name]));

        return wp_verify_nonce($nonce, $action) !== false;
    }

    /**
     * Verifica un nonce enviado por GET (por ejemplo, enlaces de descarga).
     */
    public static function verifyGet(string $action, string $param_name = '_wpnonce'): bool
    {
        if (!isset($_GET[$param_name])) {
            return false;
        }

        $nonce = sanitize_text_field(wp_unslash((string) $_GET[$param_name]));

        return wp_verify_nonce($nonce, $action) !== false;
    }

    /**
     * Verifica un nonce en peticiones AJAX sin terminar el proceso automáticamente.
     */
    public static function verifyAjax(string $action, string $query_arg = 'nonce'): bool
    {
        return check_ajax_referer($action, $query_arg, false) !== false;
    }

    /**
     * Verifica si el usuario actual puede administrar opciones del plugin.
     */
    public static function canManageOptions(): bool
    {
        return current_user_can('manage_options');
    }

    /**
     * Verifica si el usuario actual puede editar una entrada específica de audio.
     */
    public static function canEditAudio(int $post_id): bool
    {
        return $post_id > 0 && current_user_can('edit_post', $post_id);
    }

    /**
     * Determina si debe omitirse el guardado de metaboxes (autosave, revisiones o cron).
     */
    public static function shouldSkipSave(int $post_id): bool
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return true;
        }

        if (wp_doing_cron()) {
            return true;
        }

        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return true;
        }

        return false;
    }
}
