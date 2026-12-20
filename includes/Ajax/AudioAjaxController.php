<?php
/**
 * Controlador AJAX público para filtrado instantáneo de audios y registro de analítica.
 *
 * @package PodcastWP\Ajax
 */

declare(strict_types=1);

namespace PodcastWP\Ajax;

use PodcastWP\Core\Activator;
use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\Frontend\PlayerRenderer;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Gestiona peticiones AJAX de galería (filtros, buscador, paginación) y eventos de analítica.
 */
final class AudioAjaxController
{
    /**
     * Registra acciones wp_ajax y wp_ajax_nopriv.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('wp_ajax_pwp_filter_audios', $this, 'handleFilterAudios', 10, 0);
        $loader->addAction('wp_ajax_nopriv_pwp_filter_audios', $this, 'handleFilterAudios', 10, 0);

        $loader->addAction('wp_ajax_pwp_track_event', $this, 'handleTrackEvent', 10, 0);
        $loader->addAction('wp_ajax_nopriv_pwp_track_event', $this, 'handleTrackEvent', 10, 0);
    }

    /**
     * Filtra audios por tipo, campaña, búsqueda y paginación sin recargar la página.
     */
    public function handleFilterAudios(): void
    {
        if (!NonceGuard::verifyAjax(NonceGuard::ACTION_AJAX_PUBLIC, 'nonce')) {
            wp_send_json_error(['message' => __('Solicitud no autorizada.', 'podcastwp')], 403);
        }

        $settings = Plugin::getSettings();
        $raw      = [
            'tipo'    => isset($_POST['tipo']) ? wp_unslash($_POST['tipo']) : '',
            'campana' => isset($_POST['campana']) ? wp_unslash($_POST['campana']) : '',
            'anio'    => isset($_POST['anio']) ? wp_unslash($_POST['anio']) : '',
            'search'  => isset($_POST['search']) ? wp_unslash($_POST['search']) : '',
            'vista'   => isset($_POST['vista']) ? wp_unslash($_POST['vista']) : '',
            'limite'  => isset($_POST['limite']) ? wp_unslash($_POST['limite']) : '',
            'orden'   => isset($_POST['orden']) ? wp_unslash($_POST['orden']) : 'date_desc',
            'paged'   => isset($_POST['paged']) ? wp_unslash($_POST['paged']) : 1,
        ];

        $args = PlayerRenderer::normalizeAttributes($raw, $settings['general'], $settings['appearance']);
        $data = PlayerRenderer::queryTracks($args);
        $html = PlayerRenderer::renderCardsHtml($data['tracks'], $settings);

        wp_send_json_success([
            'html'      => $html,
            'tracks'    => $data['tracks'],
            'total'     => $data['total'],
            'paged'     => $data['paged'],
            'max_pages' => $data['max_pages'],
        ]);
    }

    /**
     * Registra un evento de analítica (play, download, share) en pwp_analytics.
     */
    public function handleTrackEvent(): void
    {
        if (!NonceGuard::verifyAjax(NonceGuard::ACTION_AJAX_PUBLIC, 'nonce')) {
            wp_send_json_error(['message' => __('Solicitud no autorizada.', 'podcastwp')], 403);
        }

        $audio_id   = isset($_POST['audio_id']) ? absint($_POST['audio_id']) : 0;
        $event_type = Validator::inList(
            isset($_POST['event_type']) ? wp_unslash($_POST['event_type']) : 'play',
            ['view', 'play', 'download', 'share'],
            'play'
        );

        $post_type = get_post_type($audio_id);
        if (
            $audio_id <= 0
            || !in_array($post_type, [AudioPostType::POST_TYPE, \PodcastWP\PostTypes\PlaylistPostType::POST_TYPE], true)
            || get_post_status($audio_id) !== 'publish'
        ) {
            wp_send_json_error(['message' => __('Audio inválido.', 'podcastwp')], 400);
        }

        $recorded = self::recordEvent($audio_id, $event_type);

        wp_send_json_success(['recorded' => $recorded]);
    }

    /**
     * Inserta un registro en la tabla pwp_analytics usando consulta preparada y IP anonimizada.
     */
    public static function recordEvent(int $audio_id, string $event_type): bool
    {
        global $wpdb;

        $table   = Activator::getAnalyticsTableName();
        $ip_hash = Validator::hashClientIp();
        $now     = current_time('mysql');

        // Deduplicación suave: 60s para vistas y 15s para play/download/share.
        $window = $event_type === 'view' ? 60 : 15;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $recent = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE audio_id = %d AND event_type = %s AND ip_hash = %s AND created_at >= DATE_SUB(%s, INTERVAL %d SECOND) LIMIT 1",
                $audio_id,
                $event_type,
                $ip_hash,
                $now,
                $window
            )
        );

        if ($recent !== null) {
            return false;
        }

        $inserted = $wpdb->insert(
            $table,
            [
                'audio_id'   => $audio_id,
                'event_type' => $event_type,
                'created_at' => $now,
                'ip_hash'    => $ip_hash,
            ],
            ['%d', '%s', '%s', '%s']
        );

        if ($inserted !== false) {
            delete_transient('pwp_analytics_summary');
            return true;
        }

        return false;
    }
}
