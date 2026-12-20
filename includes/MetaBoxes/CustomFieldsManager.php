<?php
/**
 * Gestor de Campos Personalizados Dinámicos de PodcastWP (sin ACF).
 *
 * Permite definir campos extra desde Ajustes (texto, textarea, URL, número, fecha),
 * renderizarlos en el metabox del audio y exponerlos en el reproductor frontend.
 *
 * @package PodcastWP\MetaBoxes
 */

declare(strict_types=1);

namespace PodcastWP\MetaBoxes;

use PodcastWP\Core\Loader;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Administra la definición, guardado y renderizado de campos personalizados dinámicos.
 */
final class CustomFieldsManager
{
    public const OPTION_NAME = 'pwp_custom_fields';
    public const META_KEY    = '_pwp_custom_fields_values';

    /**
     * Tipos de campo soportados por el creador dinámico.
     *
     * @var array<string, string>
     */
    public const FIELD_TYPES = [
        'text'     => 'Texto corto',
        'textarea' => 'Área de texto',
        'url'      => 'Enlace (URL)',
        'number'   => 'Número',
        'date'     => 'Fecha',
    ];

    /**
     * Registra hooks si se requieren en futuras extensiones.
     */
    public function register(Loader $loader): void
    {
        // Reservado para hooks auxiliares de campos dinámicos.
        unset($loader);
    }

    /**
     * Devuelve los tipos de campo soportados (traducibles).
     *
     * @return array<string, string>
     */
    public static function getSupportedTypes(): array
    {
        return [
            'text'     => __('Texto corto', 'podcastwp'),
            'textarea' => __('Área de texto', 'podcastwp'),
            'url'      => __('Enlace (URL)', 'podcastwp'),
            'number'   => __('Número', 'podcastwp'),
            'date'     => __('Fecha', 'podcastwp'),
        ];
    }

    /**
     * Obtiene todas las definiciones de campos personalizados ordenadas.
     *
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     type: string,
     *     placeholder: string,
     *     required: bool,
     *     show_in_player: bool,
     *     order: int
     * }>
     */
    public static function getFieldDefinitions(): array
    {
        $raw = get_option(self::OPTION_NAME, []);
        if (!is_array($raw)) {
            return [];
        }

        $definitions = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $key   = Validator::slug($item['key'] ?? '');
            $label = Validator::text($item['label'] ?? '', 120);
            if ($key === '' || $label === '') {
                continue;
            }

            $type = Validator::inList(
                $item['type'] ?? 'text',
                array_keys(self::FIELD_TYPES),
                'text'
            );

            $definitions[] = [
                'key'            => $key,
                'label'          => $label,
                'type'           => $type,
                'placeholder'    => Validator::text($item['placeholder'] ?? '', 160),
                'required'       => Validator::bool($item['required'] ?? false),
                'show_in_player' => array_key_exists('show_in_player', $item)
                    ? Validator::bool($item['show_in_player'])
                    : true,
                'order'          => isset($item['order']) ? (int) $item['order'] : (int) $index,
            ];
        }

        usort(
            $definitions,
            static fn (array $a, array $b): int => $a['order'] <=> $b['order']
        );

        return array_values($definitions);
    }

    /**
     * Sanitiza y guarda un listado completo de definiciones de campos personalizados.
     *
     * @param array<int|string, mixed> $raw_fields Datos recibidos desde el builder de ajustes.
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     type: string,
     *     placeholder: string,
     *     required: bool,
     *     show_in_player: bool,
     *     order: int
     * }>
     */
    public static function saveFieldDefinitions(array $raw_fields): array
    {
        $clean     = [];
        $used_keys = [];
        $order     = 0;

        foreach ($raw_fields as $item) {
            if (!is_array($item)) {
                continue;
            }

            $label = Validator::text($item['label'] ?? '', 120);
            if ($label === '') {
                continue;
            }

            $raw_key = Validator::slug($item['key'] ?? '');
            if ($raw_key === '') {
                $raw_key = Validator::slug(sanitize_title($label));
            }
            if ($raw_key === '') {
                $raw_key = 'campo_' . ($order + 1);
            }

            // Garantizar unicidad de clave.
            $key    = $raw_key;
            $suffix = 2;
            while (isset($used_keys[$key])) {
                $key = $raw_key . '_' . $suffix;
                $suffix++;
            }
            $used_keys[$key] = true;

            $type = Validator::inList(
                $item['type'] ?? 'text',
                array_keys(self::FIELD_TYPES),
                'text'
            );

            $clean[] = [
                'key'            => $key,
                'label'          => $label,
                'type'           => $type,
                'placeholder'    => Validator::text($item['placeholder'] ?? '', 160),
                'required'       => Validator::bool($item['required'] ?? false),
                'show_in_player' => Validator::bool($item['show_in_player'] ?? true),
                'order'          => $order,
            ];

            $order++;
        }

        update_option(self::OPTION_NAME, $clean, false);

        return $clean;
    }

    /**
     * Devuelve los valores guardados de campos dinámicos para un audio específico.
     *
     * @return array<string, string>
     */
    public static function getAudioCustomValues(int $post_id): array
    {
        $saved = get_post_meta($post_id, self::META_KEY, true);
        if (!is_array($saved)) {
            return [];
        }

        $values = [];
        foreach ($saved as $key => $val) {
            $clean_key = Validator::slug($key);
            if ($clean_key !== '' && is_scalar($val)) {
                $values[$clean_key] = (string) $val;
            }
        }

        return $values;
    }

    /**
     * Devuelve los campos dinámicos con valor no vacío listos para mostrarse en el reproductor.
     *
     * @return array<int, array{key: string, label: string, type: string, value: string}>
     */
    public static function getRenderableAudioCustomFields(int $post_id): array
    {
        $definitions = self::getFieldDefinitions();
        $values      = self::getAudioCustomValues($post_id);
        $result      = [];

        foreach ($definitions as $def) {
            if (!$def['show_in_player']) {
                continue;
            }

            $value = trim((string) ($values[$def['key']] ?? ''));
            if ($value === '') {
                continue;
            }

            $result[] = [
                'key'   => $def['key'],
                'label' => $def['label'],
                'type'  => $def['type'],
                'value' => $value,
            ];
        }

        return $result;
    }

    /**
     * Sanitiza un valor individual según el tipo de campo personalizado.
     */
    public static function sanitizeFieldValue(string $type, mixed $raw_value): string
    {
        return match ($type) {
            'textarea' => Validator::textarea($raw_value, 10000),
            'url'      => Validator::url($raw_value),
            'number'   => is_scalar($raw_value) && is_numeric(trim((string) $raw_value))
                ? trim((string) $raw_value)
                : '',
            'date'     => Validator::date($raw_value),
            default    => Validator::text($raw_value, 500),
        };
    }

    /**
     * Sanitiza y persiste los valores de campos dinámicos enviados desde el metabox.
     *
     * @param int                  $post_id   ID del post pwp_audio.
     * @param array<string, mixed> $submitted Datos enviados bajo pwp_custom[...].
     */
    public static function saveAudioCustomValues(int $post_id, array $submitted): void
    {
        $definitions = self::getFieldDefinitions();
        $to_save     = [];

        foreach ($definitions as $def) {
            $key = $def['key'];
            if (!array_key_exists($key, $submitted)) {
                $to_save[$key] = '';
                continue;
            }

            $to_save[$key] = self::sanitizeFieldValue($def['type'], $submitted[$key]);
        }

        update_post_meta($post_id, self::META_KEY, $to_save);
    }

    /**
     * Renderiza la pestaña de Campos Personalizados dentro del metabox de pwp_audio.
     */
    public static function renderMetaboxFields(int $post_id): void
    {
        $definitions  = self::getFieldDefinitions();
        $values       = self::getAudioCustomValues($post_id);
        $settings_url = admin_url('edit.php?post_type=pwp_audio&page=pwp-settings&tab=custom_fields');

        if ($definitions === []) {
            echo '<div class="pwp-empty-state">';
            echo '<span class="dashicons dashicons-forms" aria-hidden="true"></span>';
            echo '<p>' . esc_html__('Aún no has creado campos personalizados dinámicos.', 'podcastwp') . '</p>';
            echo '<p class="description">' . esc_html__('Puedes crear campos de texto, área de texto, URL, número o fecha desde PodcastWP > Ajustes > Campos Extra sin necesidad de ACF.', 'podcastwp') . '</p>';
            echo '<a href="' . esc_url($settings_url) . '" class="button button-secondary">' . esc_html__('Configurar Campos Extra', 'podcastwp') . '</a>';
            echo '</div>';
            return;
        }

        echo '<div class="pwp-grid-fields">';
        foreach ($definitions as $def) {
            $key         = $def['key'];
            $field_id    = 'pwp_custom_' . $key;
            $field_name  = 'pwp_custom[' . $key . ']';
            $value       = $values[$key] ?? '';
            $is_full     = $def['type'] === 'textarea';
            $required    = $def['required'] ? ' required' : '';
            $placeholder = $def['placeholder'];

            echo '<div class="pwp-field' . ($is_full ? ' pwp-field--full' : '') . '">';
            echo '<label for="' . esc_attr($field_id) . '" class="pwp-label">';
            echo esc_html($def['label']);
            if ($def['required']) {
                echo ' <span class="pwp-required" aria-hidden="true">*</span>';
            }
            if (!$def['show_in_player']) {
                echo ' <span class="pwp-badge pwp-badge--muted">' . esc_html__('Solo admin', 'podcastwp') . '</span>';
            }
            echo '</label>';

            switch ($def['type']) {
                case 'textarea':
                    echo '<textarea id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" rows="3" class="pwp-input" placeholder="' . esc_attr($placeholder) . '"' . $required . '>' . esc_textarea($value) . '</textarea>';
                    break;

                case 'url':
                    echo '<input type="url" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="pwp-input" placeholder="' . esc_attr($placeholder !== '' ? $placeholder : 'https://') . '"' . $required . ' />';
                    break;

                case 'number':
                    echo '<input type="number" step="any" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="pwp-input" placeholder="' . esc_attr($placeholder) . '"' . $required . ' />';
                    break;

                case 'date':
                    echo '<input type="date" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="pwp-input"' . $required . ' />';
                    break;

                default:
                    echo '<input type="text" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_name) . '" value="' . esc_attr($value) . '" class="pwp-input" placeholder="' . esc_attr($placeholder) . '"' . $required . ' />';
                    break;
            }

            echo '</div>';
        }
        echo '</div>';

        echo '<p class="pwp-helper-footer">';
        echo '<a href="' . esc_url($settings_url) . '">' . esc_html__('Gestionar campos personalizados en Ajustes →', 'podcastwp') . '</a>';
        echo '</p>';
    }
}
