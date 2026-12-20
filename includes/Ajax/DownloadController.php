<?php
/**
 * Controlador seguro de descargas para archivos locales de PodcastWP.
 *
 * Verifica permisos de descarga, nonce, anti-hotlink opcional, pertenencia estricta
 * a wp_upload_dir() (anti Path Traversal), registra el evento en pwp_analytics
 * y entrega cabeceras Content-Disposition: attachment.
 *
 * @package PodcastWP\Ajax
 */

declare(strict_types=1);

namespace PodcastWP\Ajax;

use PodcastWP\Core\Loader;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\MimeGuard;
use PodcastWP\Security\NonceGuard;

defined('ABSPATH') || exit;

/**
 * Endpoint controlado de descarga de audio local.
 */
final class DownloadController
{
    /**
     * Registra los hooks AJAX para usuarios autenticados e invitados.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('wp_ajax_pwp_download_audio', $this, 'handleDownload', 10, 0);
        $loader->addAction('wp_ajax_nopriv_pwp_download_audio', $this, 'handleDownload', 10, 0);
    }

    /**
     * Procesa la descarga controlada de un audio local.
     */
    public function handleDownload(): void
    {
        if (!NonceGuard::verifyGet(NonceGuard::ACTION_DOWNLOAD, '_wpnonce')) {
            wp_die(esc_html__('Enlace de descarga expirado o inválido.', 'podcastwp'), 403);
        }

        if (!MimeGuard::isValidReferer()) {
            wp_die(esc_html__('Descarga bloqueada por política anti-hotlink.', 'podcastwp'), 403);
        }

        $audio_id = isset($_GET['audio_id']) ? absint($_GET['audio_id']) : 0;
        if (
            $audio_id <= 0
            || get_post_type($audio_id) !== AudioPostType::POST_TYPE
            || get_post_status($audio_id) !== 'publish'
        ) {
            wp_die(esc_html__('Audio no encontrado.', 'podcastwp'), 404);
        }

        $meta = AudioMetaBox::getAudioMeta($audio_id);
        if (empty($meta['can_download'])) {
            wp_die(esc_html__('La descarga no está habilitada para este audio.', 'podcastwp'), 403);
        }

        // Si es Google Drive, registrar y redirigir a la URL segura de descarga.
        if ($meta['source_type'] === 'gdrive') {
            $drive_url = $meta['gdrive_large'] ? $meta['drive_large_url'] : $meta['drive_stream_url'];
            if ($drive_url === '') {
                wp_die(esc_html__('Enlace de Google Drive no disponible.', 'podcastwp'), 404);
            }

            AudioAjaxController::recordEvent($audio_id, 'download');
            wp_redirect($drive_url, 302);
            exit;
        }

        $attachment_id = (int) ($meta['attachment_id'] ?? 0);
        $validation    = MimeGuard::validateAttachment($attachment_id);

        if (!$validation['valid'] || $validation['path'] === '' || !is_readable($validation['path'])) {
            wp_die(esc_html__('El archivo de audio no está disponible o no superó la verificación de seguridad.', 'podcastwp'), 404);
        }

        // Registrar evento de descarga en pwp_analytics.
        AudioAjaxController::recordEvent($audio_id, 'download');

        $file_path = $validation['path'];
        $file_size = $validation['size'];
        $mime_type = $validation['mime'];
        $ext       = $validation['ext'];

        $base_name = sanitize_file_name(
            ($meta['track_name'] !== '' ? $meta['track_name'] : get_the_title($audio_id)) . '.' . $ext
        );
        if ($base_name === '.' . $ext || $base_name === '') {
            $base_name = basename($file_path);
        }

        // Limpiar buffers activos antes de enviar binario.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime_type);
        header('Content-Disposition: attachment; filename="' . $base_name . '"');
        header('Content-Transfer-Encoding: binary');
        if ($file_size > 0) {
            header('Content-Length: ' . $file_size);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($file_path);
        exit;
    }
}
