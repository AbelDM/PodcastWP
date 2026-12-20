<?php
/**
 * Rutina de activación de PodcastWP.
 *
 * Crea la tabla pwp_analytics, registra CPT y taxonomías, siembra términos
 * por defecto e inicializa la configuración del plugin.
 *
 * @package PodcastWP\Core
 */

declare(strict_types=1);

namespace PodcastWP\Core;

use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;

defined('ABSPATH') || exit;

/**
 * Maneja la activación inicial y actualización de esquema de base de datos.
 */
final class Activator
{
    /**
     * Ejecuta la activación del plugin (soporte single-site y multisite).
     *
     * @param bool $network_wide Si se activó para toda la red Multisite.
     */
    public static function activate(bool $network_wide = false): void
    {
        self::assertRequirements();

        if (is_multisite() && $network_wide) {
            $site_ids = get_sites(['fields' => 'ids']);
            foreach ($site_ids as $site_id) {
                switch_to_blog((int) $site_id);
                self::activateSingleSite();
                restore_current_blog();
            }

            return;
        }

        self::activateSingleSite();
    }

    /**
     * Crea o actualiza la tabla de analítica pwp_analytics mediante dbDelta.
     */
    public static function createAnalyticsTable(): void
    {
        global $wpdb;

        $table_name      = self::getAnalyticsTableName();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            audio_id bigint(20) unsigned NOT NULL,
            event_type varchar(32) NOT NULL DEFAULT 'play',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ip_hash char(64) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY idx_audio_event (audio_id, event_type),
            KEY idx_event_created (event_type, created_at),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Devuelve el nombre completo (con prefijo) de la tabla de analítica.
     */
    public static function getAnalyticsTableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'pwp_analytics';
    }

    /**
     * Verifica requisitos mínimos durante la activación.
     */
    private static function assertRequirements(): void
    {
        global $wp_version;

        if (version_compare(PHP_VERSION, PWP_MIN_PHP_VERSION, '<')) {
            deactivate_plugins(PWP_PLUGIN_BASENAME);
            wp_die(
                sprintf(
                    /* translators: 1: versión mínima PHP, 2: versión actual PHP */
                    esc_html__('PodcastWP requiere PHP %1$s o superior. Tu servidor tiene PHP %2$s.', 'podcastwp'),
                    esc_html(PWP_MIN_PHP_VERSION),
                    esc_html(PHP_VERSION)
                ),
                esc_html__('Error de activación de PodcastWP', 'podcastwp'),
                ['back_link' => true]
            );
        }

        if (isset($wp_version) && version_compare((string) $wp_version, PWP_MIN_WP_VERSION, '<')) {
            deactivate_plugins(PWP_PLUGIN_BASENAME);
            wp_die(
                sprintf(
                    /* translators: 1: versión mínima WP, 2: versión actual WP */
                    esc_html__('PodcastWP requiere WordPress %1$s o superior. Tu sitio tiene WordPress %2$s.', 'podcastwp'),
                    esc_html(PWP_MIN_WP_VERSION),
                    esc_html((string) $wp_version)
                ),
                esc_html__('Error de activación de PodcastWP', 'podcastwp'),
                ['back_link' => true]
            );
        }
    }

    /**
     * Ejecuta tareas de activación para un sitio individual.
     */
    private static function activateSingleSite(): void
    {
        self::createAnalyticsTable();
        self::initializeOptions();

        // Registrar CPT y taxonomías antes de sembrar términos y refrescar permalinks.
        $post_type  = new AudioPostType();
        $taxonomies = new AudioTaxonomies();

        $post_type->registerPostType();
        if (class_exists('PodcastWP\\PostTypes\\PlaylistPostType')) {
            (new \PodcastWP\PostTypes\PlaylistPostType())->registerPostType();
        }
        $taxonomies->registerTaxonomies();
        AudioTaxonomies::seedDefaultTypes();

        update_option('pwp_db_version', PWP_DB_VERSION, false);
        update_option('pwp_version', PWP_VERSION, false);

        flush_rewrite_rules();
    }

    /**
     * Crea las opciones iniciales si todavía no existen en la base de datos.
     */
    private static function initializeOptions(): void
    {
        $defaults = Plugin::getDefaultSettings();
        $existing = get_option('pwp_settings', null);

        if (!is_array($existing)) {
            add_option('pwp_settings', $defaults, '', false);
        } else {
            // Mezcla recursiva conservando valores ya configurados por el usuario.
            $merged = self::mergeDefaults($defaults, $existing);
            update_option('pwp_settings', $merged, false);
        }

        if (get_option('pwp_custom_fields', null) === null) {
            add_option('pwp_custom_fields', [], '', false);
        }
    }

    /**
     * Fusiona de manera segura valores por defecto con opciones existentes.
     *
     * @param array<string, mixed> $defaults Valores por defecto.
     * @param array<string, mixed> $existing Valores existentes.
     * @return array<string, mixed>
     */
    private static function mergeDefaults(array $defaults, array $existing): array
    {
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $existing)) {
                $existing[$key] = $value;
            } elseif (is_array($value) && is_array($existing[$key]) && !array_is_list($value)) {
                $existing[$key] = self::mergeDefaults($value, $existing[$key]);
            }
        }

        return $existing;
    }
}
