<?php
/**
 * Utilidades centralizadas de sanitización y validación de datos.
 *
 * @package PodcastWP\Security
 */

declare(strict_types=1);

namespace PodcastWP\Security;

defined('ABSPATH') || exit;

/**
 * Provee métodos tipados para sanitizar y validar entradas de usuario.
 */
final class Validator
{
    /**
     * Sanitiza una cadena de texto de una sola línea con límite de longitud.
     */
    public static function text(mixed $value, int $max_length = 255): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $clean = sanitize_text_field((string) $value);
        if ($max_length > 0 && mb_strlen($clean, 'UTF-8') > $max_length) {
            $clean = mb_substr($clean, 0, $max_length, 'UTF-8');
        }

        return $clean;
    }

    /**
     * Sanitiza un bloque de texto multilínea conservando saltos de línea.
     */
    public static function textarea(mixed $value, int $max_length = 50000): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $clean = sanitize_textarea_field((string) $value);
        if ($max_length > 0 && mb_strlen($clean, 'UTF-8') > $max_length) {
            $clean = mb_substr($clean, 0, $max_length, 'UTF-8');
        }

        return $clean;
    }

    /**
     * Sanitiza contenido HTML permitido para descripciones o transcripciones.
     */
    public static function richText(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return wp_kses_post((string) $value);
    }

    /**
     * Sanitiza una URL permitiendo únicamente esquemas http y https.
     */
    public static function url(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        $sanitized = esc_url_raw($raw, ['http', 'https']);
        if ($sanitized === '' || !wp_http_validate_url($sanitized)) {
            return '';
        }

        return $sanitized;
    }

    /**
     * Sanitiza un color hexadecimal (#RGB o #RRGGBB).
     */
    public static function hexColor(mixed $value, string $fallback = '#1DB954'): string
    {
        if (!is_scalar($value)) {
            return $fallback;
        }

        $color = sanitize_hex_color(trim((string) $value));

        return is_string($color) && $color !== '' ? $color : $fallback;
    }

    /**
     * Valida y acota un número entero dentro de un rango inclusivo.
     */
    public static function intRange(mixed $value, int $min, int $max, int $fallback): int
    {
        if (!is_numeric($value)) {
            return $fallback;
        }

        $int = (int) $value;
        if ($int < $min) {
            return $min;
        }
        if ($int > $max) {
            return $max;
        }

        return $int;
    }

    /**
     * Convierte un valor de formulario a booleano estricto.
     */
    public static function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * Sanitiza una clave/slug segura (a-z, 0-9, guiones y guiones bajos).
     */
    public static function slug(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return sanitize_key((string) $value);
    }

    /**
     * Valida una fecha en formato ISO YYYY-MM-DD.
     */
    public static function date(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $raw = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return '';
        }

        [$year, $month, $day] = array_map('intval', explode('-', $raw));

        return checkdate($month, $day, $year) ? $raw : '';
    }

    /**
     * Valida un año de lanzamiento (4 dígitos entre 1900 y 2100).
     */
    public static function year(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $raw = trim((string) $value);
        if ($raw === '' || !preg_match('/^\d{4}$/', $raw)) {
            return '';
        }

        $year = (int) $raw;

        return ($year >= 1900 && $year <= 2100) ? (string) $year : '';
    }

    /**
     * Sanitiza una duración en formato MM:SS o HH:MM:SS.
     */
    public static function duration(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        // Si viene en segundos numéricos, formatear a MM:SS o HH:MM:SS.
        if (preg_match('/^\d+(\.\d+)?$/', $raw)) {
            $seconds = (int) round((float) $raw);
            if ($seconds <= 0) {
                return '';
            }

            $hours = intdiv($seconds, 3600);
            $mins  = intdiv($seconds % 3600, 60);
            $secs  = $seconds % 60;

            return $hours > 0
                ? sprintf('%02d:%02d:%02d', $hours, $mins, $secs)
                : sprintf('%02d:%02d', $mins, $secs);
        }

        if (preg_match('/^(\d{1,2}:)?\d{1,2}:\d{2}$/', $raw)) {
            return $raw;
        }

        return '';
    }

    /**
     * Valida que un valor pertenezca a una lista blanca permitida.
     *
     * @param mixed             $value    Valor de entrada.
     * @param array<int,string> $allowed  Valores permitidos.
     * @param string            $fallback Valor por defecto si no coincide.
     */
    public static function inList(mixed $value, array $allowed, string $fallback): string
    {
        if (!is_scalar($value)) {
            return $fallback;
        }

        $str = (string) $value;

        return in_array($str, $allowed, true) ? $str : $fallback;
    }

    /**
     * Obtiene un hash anonimizado de la IP del cliente mediante wp_hash() para analítica GDPR-friendly.
     */
    public static function hashClientIp(): string
    {
        $remote_addr = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']))
            : '';

        if ($remote_addr === '') {
            $remote_addr = '0.0.0.0';
        }

        return hash('sha256', wp_hash($remote_addr . '|pwp_analytics'));
    }
}
