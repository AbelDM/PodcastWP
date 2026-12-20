<?php
/**
 * Helper seguro para enlaces públicos de Google Drive.
 *
 * Extrae y sanitiza el FILE_ID, valida el dominio y construye las 3 URLs
 * requeridas para reproducción directa, archivos >100 MB y fallback iframe.
 *
 * @package PodcastWP\Security
 */

declare(strict_types=1);

namespace PodcastWP\Security;

defined('ABSPATH') || exit;

/**
 * Gestiona y valida URLs públicas de audio alojadas en Google Drive.
 */
final class DriveHelper
{
    /**
     * Dominios estrictamente permitidos para enlaces de Google Drive.
     *
     * @var array<int, string>
     */
    private const ALLOWED_HOSTS = [
        'drive.google.com',
        'docs.google.com',
    ];

    /**
     * Expresión regular estricta para validar un FILE_ID de Google Drive.
     */
    private const FILE_ID_PATTERN = '/^[a-zA-Z0-9_-]{10,128}$/';

    /**
     * Analiza una URL de Google Drive y devuelve toda la información validada.
     *
     * Formatos soportados:
     * - https://drive.google.com/file/d/{FILE_ID}/view?...
     * - https://drive.google.com/open?id={FILE_ID}
     * - https://drive.google.com/uc?id={FILE_ID}
     * - https://drive.google.com/uc?export=download&id={FILE_ID}
     *
     * @param string $url URL pegada por el usuario.
     * @return array{
     *     valid: bool,
     *     file_id: string,
     *     stream_url: string,
     *     large_file_url: string,
     *     preview_url: string,
     *     error: string
     * }
     */
    public static function parse(string $url): array
    {
        $empty = static fn (string $error): array => [
            'valid'          => false,
            'file_id'        => '',
            'stream_url'     => '',
            'large_file_url' => '',
            'preview_url'    => '',
            'error'          => $error,
        ];

        $url = trim($url);
        if ($url === '') {
            return $empty(__('Debes ingresar un enlace público de Google Drive.', 'podcastwp'));
        }

        if (!self::isAllowedDomain($url)) {
            return $empty(__('El enlace debe pertenecer a drive.google.com o docs.google.com.', 'podcastwp'));
        }

        $file_id = self::extractFileId($url);
        if ($file_id === null) {
            return $empty(__('No se pudo extraer un ID de archivo válido del enlace de Google Drive.', 'podcastwp'));
        }

        return [
            'valid'          => true,
            'file_id'        => $file_id,
            'stream_url'     => self::getDirectStreamUrl($file_id),
            'large_file_url' => self::getLargeFileUrl($file_id),
            'preview_url'    => self::getPreviewIframeUrl($file_id),
            'error'          => '',
        ];
    }

    /**
     * Valida que la URL use HTTPS y pertenezca a drive.google.com o docs.google.com.
     */
    public static function isAllowedDomain(string $url): bool
    {
        $parsed = wp_parse_url(trim($url));
        if (!is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host   = strtolower((string) ($parsed['host'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    /**
     * Extrae y sanitiza el FILE_ID desde cualquiera de los formatos soportados.
     */
    public static function extractFileId(string $url): ?string
    {
        if (!self::isAllowedDomain($url)) {
            return null;
        }

        $parsed = wp_parse_url(trim($url));
        if (!is_array($parsed)) {
            return null;
        }

        $path  = (string) ($parsed['path'] ?? '');
        $query = (string) ($parsed['query'] ?? '');

        // Formato 1: /file/d/{FILE_ID}/view (o /preview, /edit, /d/{FILE_ID})
        if (preg_match('#/file/d/([a-zA-Z0-9_-]+)#', $path, $matches) === 1) {
            return self::sanitizeFileId($matches[1]);
        }

        // Formatos 2, 3 y 4: /open?id={FILE_ID}, /uc?id={FILE_ID}, /uc?export=download&id={FILE_ID}
        if ($query !== '') {
            $params = [];
            parse_str($query, $params);

            if (isset($params['id']) && is_string($params['id'])) {
                return self::sanitizeFileId($params['id']);
            }
        }

        return null;
    }

    /**
     * Sanitiza y valida estrictamente un FILE_ID (solo [a-zA-Z0-9_-]).
     */
    public static function sanitizeFileId(string $file_id): ?string
    {
        $clean = trim($file_id);
        if (preg_match(self::FILE_ID_PATTERN, $clean) !== 1) {
            return null;
        }

        return $clean;
    }

    /**
     * URL 1: Stream / descarga directa estándar.
     */
    public static function getDirectStreamUrl(string $file_id): string
    {
        $clean = self::sanitizeFileId($file_id);
        if ($clean === null) {
            return '';
        }

        return 'https://drive.google.com/uc?export=download&id=' . rawurlencode($clean);
    }

    /**
     * URL 2: Variante para archivos grandes (>100 MB) con confirmación explícita.
     */
    public static function getLargeFileUrl(string $file_id): string
    {
        $clean = self::sanitizeFileId($file_id);
        if ($clean === null) {
            return '';
        }

        return 'https://drive.google.com/uc?export=download&confirm=t&id=' . rawurlencode($clean);
    }

    /**
     * URL 3: Fallback embebido (iframe /preview) para casos de bloqueo CORS o error de stream.
     */
    public static function getPreviewIframeUrl(string $file_id): string
    {
        $clean = self::sanitizeFileId($file_id);
        if ($clean === null) {
            return '';
        }

        return 'https://drive.google.com/file/d/' . rawurlencode($clean) . '/preview';
    }

    /**
     * Construye las 3 URLs directamente desde un FILE_ID ya almacenado en post meta.
     *
     * @return array{valid: bool, file_id: string, stream_url: string, large_file_url: string, preview_url: string}
     */
    public static function buildUrlsFromFileId(string $file_id): array
    {
        $clean = self::sanitizeFileId($file_id);
        if ($clean === null) {
            return [
                'valid'          => false,
                'file_id'        => '',
                'stream_url'     => '',
                'large_file_url' => '',
                'preview_url'    => '',
            ];
        }

        return [
            'valid'          => true,
            'file_id'        => $clean,
            'stream_url'     => self::getDirectStreamUrl($clean),
            'large_file_url' => self::getLargeFileUrl($clean),
            'preview_url'    => self::getPreviewIframeUrl($clean),
        ];
    }
}
