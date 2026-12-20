<?php
/**
 * Validación estricta de tipos MIME, extensiones de audio y protección anti Path Traversal.
 *
 * @package PodcastWP\Security
 */

declare(strict_types=1);

namespace PodcastWP\Security;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;

defined('ABSPATH') || exit;

/**
 * Protege la subida, asociación y descarga de archivos de audio locales.
 */
final class MimeGuard
{
    /**
     * Mapa maestro de formatos de audio soportados y sus tipos MIME reales permitidos.
     *
     * @var array<string, array<int, string>>
     */
    public const SUPPORTED_FORMATS = [
        'mp3'  => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg'],
        'wav'  => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'],
        'ogg'  => ['audio/ogg', 'application/ogg', 'audio/vorbis'],
        'm4a'  => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'audio/aac'],
        'flac' => ['audio/flac', 'audio/x-flac'],
        'aac'  => ['audio/aac', 'audio/x-aac', 'audio/aacp', 'audio/mp4'],
        'opus' => ['audio/opus', 'audio/ogg'],
    ];

    /**
     * Registra filtros de WordPress para permitir subir los formatos de audio habilitados.
     */
    public function register(Loader $loader): void
    {
        $loader->addFilter('upload_mimes', $this, 'filterUploadMimes', 10, 1);
    }

    /**
     * Agrega los MIME types de audio permitidos por configuración a la Biblioteca de Medios.
     *
     * @param array<string, string> $mimes Mapa actual de MIME types permitidos.
     * @return array<string, string>
     */
    public function filterUploadMimes(array $mimes): array
    {
        $allowed = self::getAllowedMimesMap();

        foreach ($allowed as $ext => $primary_mime) {
            if (!isset($mimes[$ext])) {
                $mimes[$ext] = $primary_mime;
            }
        }

        return $mimes;
    }

    /**
     * Devuelve la lista de extensiones actualmente habilitadas en ajustes.
     *
     * @return array<int, string>
     */
    public static function getAllowedExtensions(): array
    {
        $settings   = Plugin::getSettings();
        $configured = $settings['security']['allowed_formats'] ?? array_keys(self::SUPPORTED_FORMATS);

        if (!is_array($configured)) {
            return array_keys(self::SUPPORTED_FORMATS);
        }

        $valid = [];
        foreach ($configured as $ext) {
            $ext = strtolower(trim((string) $ext));
            if (array_key_exists($ext, self::SUPPORTED_FORMATS)) {
                $valid[] = $ext;
            }
        }

        return $valid !== [] ? array_values(array_unique($valid)) : array_keys(self::SUPPORTED_FORMATS);
    }

    /**
     * Devuelve un mapa ext => mime_primario compatible con wp_check_filetype_and_ext().
     *
     * @return array<string, string>
     */
    public static function getAllowedMimesMap(): array
    {
        $map = [];
        foreach (self::getAllowedExtensions() as $ext) {
            $map[$ext] = self::SUPPORTED_FORMATS[$ext][0];
        }

        return $map;
    }

    /**
     * Valida un adjunto de la Biblioteca de Medios: ruta segura, existencia, extensión y MIME real.
     *
     * @param int $attachment_id ID del adjunto de WordPress.
     * @return array{valid: bool, error: string, path: string, ext: string, mime: string, size: int}
     */
    public static function validateAttachment(int $attachment_id): array
    {
        $invalid = static fn (string $error): array => [
            'valid' => false,
            'error' => $error,
            'path'  => '',
            'ext'   => '',
            'mime'  => '',
            'size'  => 0,
        ];

        if ($attachment_id <= 0 || get_post_type($attachment_id) !== 'attachment') {
            return $invalid(__('El archivo seleccionado no es un adjunto válido de la Biblioteca de Medios.', 'podcastwp'));
        }

        $file_path = get_attached_file($attachment_id);
        if (!is_string($file_path) || $file_path === '' || !is_readable($file_path)) {
            return $invalid(__('El archivo de audio no existe o no es legible en el servidor.', 'podcastwp'));
        }

        if (!self::isPathInsideUploads($file_path)) {
            return $invalid(__('Ruta de archivo no permitida por seguridad (fuera de wp-content/uploads).', 'podcastwp'));
        }

        $allowed_mimes = self::getAllowedMimesMap();
        $checked       = wp_check_filetype_and_ext($file_path, basename($file_path), $allowed_mimes);
        $ext           = strtolower((string) ($checked['ext'] ?? ''));
        $mime          = strtolower((string) ($checked['type'] ?? ''));

        if ($ext === '' || !isset(self::SUPPORTED_FORMATS[$ext])) {
            return $invalid(
                sprintf(
                    /* translators: %s: lista de extensiones permitidas */
                    __('Formato de audio no permitido. Formatos válidos: %s.', 'podcastwp'),
                    implode(', ', self::getAllowedExtensions())
                )
            );
        }

        // Verificación adicional del MIME real mediante finfo si la extensión PHP está disponible.
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $real_mime = strtolower((string) finfo_file($finfo, $file_path));
                finfo_close($finfo);

                $accepted_mimes = self::SUPPORTED_FORMATS[$ext];
                // Algunos contenedores MP4/M4A u OGG pueden reportar application/octet-stream o video/mp4 en ciertos servidores.
                $extra_safe_audio = ['audio/mpeg', 'audio/mp4', 'application/ogg', 'audio/ogg', 'audio/x-m4a'];

                if (
                    $real_mime !== ''
                    && !in_array($real_mime, $accepted_mimes, true)
                    && !in_array($real_mime, $extra_safe_audio, true)
                ) {
                    return $invalid(__('El contenido real del archivo no corresponde a un formato de audio permitido.', 'podcastwp'));
                }

                if ($mime === '' && $real_mime !== '') {
                    $mime = $real_mime;
                }
            }
        }

        $size = (int) (filesize($file_path) ?: 0);

        return [
            'valid' => true,
            'error' => '',
            'path'  => (string) realpath($file_path),
            'ext'   => $ext,
            'mime'  => $mime !== '' ? $mime : self::SUPPORTED_FORMATS[$ext][0],
            'size'  => $size,
        ];
    }

    /**
     * Comprueba estrictamente que un archivo resida dentro de wp_upload_dir()['basedir'] (anti Path Traversal).
     */
    public static function isPathInsideUploads(string $file_path): bool
    {
        $uploads  = wp_upload_dir();
        $base_dir = isset($uploads['basedir']) ? realpath((string) $uploads['basedir']) : false;
        $real     = realpath($file_path);

        if ($base_dir === false || $real === false) {
            return false;
        }

        // Normalizar separadores para compatibilidad Windows y Linux.
        $base_norm = rtrim(str_replace('\\', '/', $base_dir), '/') . '/';
        $real_norm = str_replace('\\', '/', $real);

        if (PHP_OS_FAMILY === 'Windows') {
            return str_starts_with(strtolower($real_norm), strtolower($base_norm));
        }

        return str_starts_with($real_norm, $base_norm);
    }

    /**
     * Protección anti-hotlink básica opcional verificando el Referer contra el dominio del sitio.
     */
    public static function isValidReferer(): bool
    {
        $settings = Plugin::getSettings();
        if (empty($settings['security']['anti_hotlink'])) {
            return true;
        }

        $referer = isset($_SERVER['HTTP_REFERER'])
            ? esc_url_raw(wp_unslash((string) $_SERVER['HTTP_REFERER']))
            : '';

        if ($referer === '') {
            return false;
        }

        $site_host    = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $referer_host = strtolower((string) wp_parse_url($referer, PHP_URL_HOST));

        return $site_host !== '' && $referer_host === $site_host;
    }
}
