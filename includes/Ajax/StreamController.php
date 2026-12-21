<?php
/**
 * Controlador de streaming protegido para audios con descarga deshabilitada.
 *
 * Oculta la ruta real de wp-content/uploads mediante tokens HMAC temporales,
 * verifica Referer y cabeceras Fetch (bloquea apertura directa en pestaña),
 * y soporta HTTP Range (206 Partial Content) para adelantar/retroceder audio.
 *
 * @package PodcastWP\Ajax
 */

declare(strict_types=1);

namespace PodcastWP\Ajax;

use PodcastWP\Core\Loader;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\MimeGuard;

defined('ABSPATH') || exit;

/**
 * Sirve audio protegido en streaming inline sin exponer la URL real del archivo.
 */
final class StreamController
{
    private const TOKEN_TTL = 1800; // 30 minutos.

    /**
     * Registra el endpoint AJAX para usuarios autenticados e invitados.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('wp_ajax_pwp_stream_audio', $this, 'handleStream', 10, 0);
        $loader->addAction('wp_ajax_nopriv_pwp_stream_audio', $this, 'handleStream', 10, 0);
    }

    /**
     * Genera una URL de streaming firmada y temporal para un audio protegido.
     */
    public static function buildProtectedStreamUrl(int $audio_id): string
    {
        $exp = time() + self::TOKEN_TTL;
        $sig = self::signToken($audio_id, $exp);

        return add_query_arg(
            [
                'action'   => 'pwp_stream_audio',
                'audio_id' => $audio_id,
                'exp'      => $exp,
                'sig'      => $sig,
            ],
            admin_url('admin-ajax.php')
        );
    }

    /**
     * Sirve el stream de audio con verificación HMAC, bloqueo de navegación directa y soporte Range.
     */
    public function handleStream(): void
    {
        $audio_id = isset($_GET['audio_id']) ? absint($_GET['audio_id']) : 0;
        $exp      = isset($_GET['exp']) ? absint($_GET['exp']) : 0;
        $sig      = isset($_GET['sig']) ? sanitize_text_field(wp_unslash((string) $_GET['sig'])) : '';

        if ($audio_id <= 0 || $exp < time() || $sig === '') {
            status_header(403);
            exit;
        }

        $expected = self::signToken($audio_id, $exp);
        if (!hash_equals($expected, $sig)) {
            status_header(403);
            exit;
        }

        // Bloquear si el usuario abre la URL directamente en la barra del navegador (Sec-Fetch-Dest: document).
        $fetch_dest = isset($_SERVER['HTTP_SEC_FETCH_DEST'])
            ? strtolower(sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_SEC_FETCH_DEST'])))
            : '';
        if ($fetch_dest !== '' && !in_array($fetch_dest, ['audio', 'video', 'empty'], true)) {
            status_header(403);
            exit;
        }

        // Verificar que la petición provenga del mismo sitio (anti copia de enlace / hotlink).
        $referer = isset($_SERVER['HTTP_REFERER'])
            ? esc_url_raw(wp_unslash((string) $_SERVER['HTTP_REFERER']))
            : '';
        $site_host    = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $referer_host = $referer !== '' ? strtolower((string) wp_parse_url($referer, PHP_URL_HOST)) : '';

        if ($site_host !== '' && ($referer_host === '' || $referer_host !== $site_host)) {
            status_header(403);
            exit;
        }

        if (get_post_type($audio_id) !== AudioPostType::POST_TYPE || get_post_status($audio_id) !== 'publish') {
            status_header(404);
            exit;
        }

        $meta          = AudioMetaBox::getAudioMeta($audio_id);
        $attachment_id = (int) ($meta['attachment_id'] ?? 0);
        $validation    = MimeGuard::validateAttachment($attachment_id);

        if (!$validation['valid'] || $validation['path'] === '' || !is_readable($validation['path'])) {
            status_header(404);
            exit;
        }

        $file_path = $validation['path'];
        $file_size = $validation['size'];
        $mime_type = $validation['mime'];

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $start  = 0;
        $end    = max(0, $file_size - 1);
        $length = $file_size;

        header('Content-Type: ' . $mime_type);
        header('Content-Disposition: inline');
        header('Accept-Ranges: bytes');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');

        // Soporte HTTP Range (206 Partial Content) para seek / adelantar / retroceder.
        if (isset($_SERVER['HTTP_RANGE']) && $file_size > 0) {
            $range_header = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_RANGE']));
            if (preg_match('/bytes=(\d*)-(\d*)/i', $range_header, $matches) === 1) {
                $r_start = $matches[1] !== '' ? (int) $matches[1] : 0;
                $r_end   = $matches[2] !== '' ? (int) $matches[2] : ($file_size - 1);

                if ($r_start > $r_end || $r_start >= $file_size) {
                    status_header(416);
                    header('Content-Range: bytes */' . $file_size);
                    exit;
                }

                $start  = $r_start;
                $end    = min($r_end, $file_size - 1);
                $length = ($end - $start) + 1;

                status_header(206);
                header(sprintf('Content-Range: bytes %d-%d/%d', $start, $end, $file_size));
            }
        }

        header('Content-Length: ' . $length);

        $handle = fopen($file_path, 'rb');
        if ($handle === false) {
            exit;
        }

        if ($start > 0) {
            fseek($handle, $start);
        }

        $chunk_size = 65536;
        $remaining  = $length;
        while (!feof($handle) && $remaining > 0 && connection_status() === CONNECTION_NORMAL) {
            $read = (int) min($chunk_size, $remaining);
            $buf  = fread($handle, $read);
            if ($buf === false) {
                break;
            }
            echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            flush();
            $remaining -= strlen($buf);
        }

        fclose($handle);
        exit;
    }

    /**
     * Firma HMAC-SHA256 usando la sal interna de WordPress.
     */
    private static function signToken(int $audio_id, int $exp): string
    {
        $payload = $audio_id . '|' . $exp . '|pwp_stream';

        return hash_hmac('sha256', $payload, wp_salt('auth'));
    }
}
