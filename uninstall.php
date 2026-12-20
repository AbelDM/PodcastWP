<?php
/**
 * Rutina de desinstalación segura de PodcastWP.
 *
 * Solo elimina datos si el administrador habilitó expresamente
 * la opción "clean_on_uninstall" en PodcastWP > Ajustes > Seguridad y Avanzado.
 *
 * @package PodcastWP
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN') || !defined('ABSPATH')) {
    exit;
}

/**
 * Elimina datos de PodcastWP para el sitio actual.
 */
$pwp_cleanup_site = static function (): void {
    global $wpdb;

    $settings = get_option('pwp_settings', []);
    $clean    = is_array($settings) && !empty($settings['security']['clean_on_uninstall']);

    if (!$clean) {
        return;
    }

    // Eliminar posts del CPT pwp_audio y sus metadatos asociados.
    $audio_ids = get_posts([
        'post_type'      => 'pwp_audio',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ]);

    if (is_array($audio_ids)) {
        foreach ($audio_ids as $audio_id) {
            wp_delete_post((int) $audio_id, true);
        }
    }

    // Eliminar términos de taxonomías propias.
    $taxonomies = ['pwp_audio_type', 'pwp_audio_campaign', 'pwp_audio_tag'];
    foreach ($taxonomies as $taxonomy) {
        $terms = get_terms([
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'fields'     => 'ids',
        ]);

        if (!is_wp_error($terms) && is_array($terms)) {
            foreach ($terms as $term_id) {
                wp_delete_term((int) $term_id, $taxonomy);
            }
        }
    }

    // Eliminar tabla de analítica.
    $table_name = $wpdb->prefix . 'pwp_analytics';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");

    // Eliminar opciones y transients del plugin.
    $options = [
        'pwp_settings',
        'pwp_custom_fields',
        'pwp_db_version',
        'pwp_version',
    ];

    foreach ($options as $option) {
        delete_option($option);
    }

    delete_transient('pwp_github_update_info');
    delete_transient('pwp_analytics_summary');
};

if (is_multisite()) {
    $site_ids = get_sites(['fields' => 'ids']);
    foreach ($site_ids as $site_id) {
        switch_to_blog((int) $site_id);
        $pwp_cleanup_site();
        restore_current_blog();
    }
} else {
    $pwp_cleanup_site();
}
