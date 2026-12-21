<?php
/**
 * Renderizador del reproductor estilo Spotify y localizador de plantillas sobrescribibles.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Ajax\StreamController;
use PodcastWP\Core\Activator;
use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\MetaBoxes\PlaylistMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;
use PodcastWP\PostTypes\PlaylistPostType;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Consulta audios, construye payloads seguros y renderiza plantillas sobrescribibles desde tema hijo.
 */
final class PlayerRenderer
{
    /**
     * Localiza una plantilla primero en el tema hijo/padre (podcastwp/{archivo}) y luego en templates/.
     */
    public static function locateTemplate(string $template_name): string
    {
        $clean_name = basename($template_name);
        $theme_file = locate_template(['podcastwp/' . $clean_name]);

        if (is_string($theme_file) && $theme_file !== '' && is_readable($theme_file)) {
            return $theme_file;
        }

        return PWP_PLUGIN_DIR . 'templates/' . $clean_name;
    }

    /**
     * Renderiza la interfaz completa del reproductor (para Shortcode y Bloque Gutenberg).
     *
     * @param array<string, mixed> $atts Atributos de shortcode o bloque.
     */
    public static function render(array $atts = []): string
    {
        Assets::enqueue();

        $settings = Plugin::getSettings();
        $general  = $settings['general'];
        $appear   = $settings['appearance'];

        $args     = self::normalizeAttributes($atts, $general, $appear);
        $playlist = null;

        if ((int) $args['playlist'] > 0) {
            $playlist = self::buildPlaylistData((int) $args['playlist']);
            if ($playlist !== null && empty($atts['vista']) && !empty($playlist['settings']['default_view'])) {
                $args['vista'] = (string) $playlist['settings']['default_view'];
            }
        }

        $data = self::queryTracks($args);

        $types = get_terms([
            'taxonomy'   => AudioTaxonomies::TAX_TYPE,
            'hide_empty' => true,
        ]);
        if (is_wp_error($types) || !is_array($types)) {
            $types = [];
        }

        $campaigns = get_terms([
            'taxonomy'   => AudioTaxonomies::TAX_CAMPAIGN,
            'hide_empty' => true,
        ]);
        if (is_wp_error($campaigns) || !is_array($campaigns)) {
            $campaigns = [];
        }

        $years = self::getAvailableReleaseYears();

        $instance_id = 'pwp-' . wp_unique_id();

        ob_start();
        $template = self::locateTemplate('player-wrapper.php');
        if (is_readable($template)) {
            include $template;
        }

        if (!empty($settings['security']['enable_schema']) && !empty($data['tracks']) && class_exists('PodcastWP\\Frontend\\SchemaSEO')) {
            echo SchemaSEO::renderTracksSchema($data['tracks']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        return (string) ob_get_clean();
    }

    /**
     * Renderiza únicamente las tarjetas de audio (usado por AJAX al filtrar o buscar).
     *
     * @param array<int, array<string, mixed>> $tracks   Lista de pistas normalizadas.
     * @param array<string, mixed>             $settings Ajustes del plugin.
     */
    public static function renderCardsHtml(array $tracks, array $settings): string
    {
        if ($tracks === []) {
            $no_results = (string) ($settings['general']['text_no_results'] ?? __('No se encontraron audios.', 'podcastwp'));
            return '<div class="pwp-empty">' . esc_html($no_results) . '</div>';
        }

        $card_template = self::locateTemplate('audio-card.php');
        if (!is_readable($card_template)) {
            return '';
        }

        ob_start();
        foreach ($tracks as $track) {
            include $card_template;
        }

        return (string) ob_get_clean();
    }

    /**
     * Ejecuta WP_Query para pwp_audio y devuelve pistas normalizadas + paginación.
     *
     * @param array<string, mixed> $args Parámetros normalizados.
     * @return array{tracks: array<int, array<string, mixed>>, total: int, max_pages: int, paged: int}
     */
    public static function queryTracks(array $args): array
    {
        $query_args = [
            'post_type'      => AudioPostType::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => (int) $args['limite'],
            'paged'          => max(1, (int) ($args['paged'] ?? 1)),
            'orderby'        => self::mapOrderBy((string) $args['orden']),
            'order'          => self::mapOrderDirection((string) $args['orden']),
        ];

        if ((int) $args['playlist'] > 0) {
            $track_ids = PlaylistMetaBox::getPlaylistTrackIds((int) $args['playlist']);
            if ($track_ids === []) {
                return [
                    'tracks'    => [],
                    'total'     => 0,
                    'max_pages' => 1,
                    'paged'     => 1,
                ];
            }

            $query_args['post__in']       = $track_ids;
            $query_args['orderby']        = 'post__in';
            $query_args['posts_per_page'] = count($track_ids);
            $query_args['paged']          = 1;
        } elseif ((int) $args['id'] > 0) {
            $query_args['p']              = (int) $args['id'];
            $query_args['posts_per_page'] = 1;
        } else {
            $tax_query = [];

            if (!empty($args['tipo'])) {
                $tax_query[] = [
                    'taxonomy' => AudioTaxonomies::TAX_TYPE,
                    'field'    => 'slug',
                    'terms'    => array_map('sanitize_title', explode(',', (string) $args['tipo'])),
                ];
            }

            if (!empty($args['campana'])) {
                $tax_query[] = [
                    'taxonomy' => AudioTaxonomies::TAX_CAMPAIGN,
                    'field'    => 'slug',
                    'terms'    => array_map('sanitize_title', explode(',', (string) $args['campana'])),
                ];
            }

            if ($tax_query !== []) {
                $tax_query['relation']   = 'AND';
                $query_args['tax_query'] = $tax_query;
            }

            if (!empty($args['anio'])) {
                $query_args['meta_query'] = [
                    [
                        'key'     => '_pwp_release_year',
                        'value'   => (string) $args['anio'],
                        'compare' => '=',
                    ],
                ];
            }

            if (!empty($args['search'])) {
                $query_args['s'] = (string) $args['search'];
            }
        }

        $query  = new \WP_Query($query_args);
        $tracks = [];

        if ($query->have_posts()) {
            $post_ids    = array_map(static fn (\WP_Post $p): int => $p->ID, array_filter($query->posts, static fn ($p): bool => $p instanceof \WP_Post));
            $batch_stats = self::getBatchStats($post_ids);

            foreach ($query->posts as $idx => $post) {
                if ($post instanceof \WP_Post) {
                    $track                = self::buildTrackData($post, $batch_stats[$post->ID] ?? null);
                    $track['manualIndex'] = (int) $idx;
                    $tracks[]             = $track;
                }
            }
        }

        // Aplicar orden inicial configurado en la Playlist (manual, A-Z, Z-A, año reciente/antiguo).
        if ((int) $args['playlist'] > 0 && count($tracks) > 1) {
            $pl_settings = PlaylistMetaBox::getPlaylistSettings((int) $args['playlist']);
            $order_mode  = (string) ($pl_settings['order_mode'] ?? 'manual');
            $tracks      = self::sortTracksArray($tracks, $order_mode);
        }

        return [
            'tracks'    => $tracks,
            'total'     => (int) $query->found_posts,
            'max_pages' => (int) $query->max_num_pages,
            'paged'     => (int) $query_args['paged'],
        ];
    }

    /**
     * Construye los datos de cabecera de una Playlist.
     *
     * @return array<string, mixed>|null
     */
    public static function buildPlaylistData(int $playlist_id): ?array
    {
        $post = get_post($playlist_id);
        if (!$post instanceof \WP_Post || $post->post_type !== PlaylistPostType::POST_TYPE || $post->post_status !== 'publish') {
            return null;
        }

        $cover     = get_the_post_thumbnail_url($playlist_id, 'medium_large');
        $track_ids = PlaylistMetaBox::getPlaylistTrackIds($playlist_id);
        $stats_map = self::getBatchStats([$playlist_id]);
        $current   = is_singular() ? (string) get_permalink() : home_url(add_query_arg([]));

        return [
            'id'          => $playlist_id,
            'title'       => get_the_title($playlist_id),
            'description' => wp_strip_all_tags($post->post_excerpt !== '' ? $post->post_excerpt : $post->post_content),
            'cover'       => is_string($cover) ? $cover : '',
            'trackCount'  => count($track_ids),
            'shareUrl'    => rtrim($current, '#') . '#pwp-playlist-' . $playlist_id,
            'stats'       => $stats_map[$playlist_id] ?? ['view' => 0, 'play' => 0, 'download' => 0, 'share' => 0],
            'settings'    => PlaylistMetaBox::getPlaylistSettings($playlist_id),
        ];
    }

    /**
     * Ordena un listado de pistas normalizadas según el modo elegido en la Playlist.
     *
     * @param array<int, array<string, mixed>> $tracks Lista de pistas.
     * @param string                           $mode   Modo de ordenamiento.
     * @return array<int, array<string, mixed>>
     */
    private static function sortTracksArray(array $tracks, string $mode): array
    {
        if ($mode === 'manual') {
            return $tracks;
        }

        usort(
            $tracks,
            static function (array $a, array $b) use ($mode): int {
                return match ($mode) {
                    'date_desc'  => ((int) ($b['publishedAt'] ?? 0)) <=> ((int) ($a['publishedAt'] ?? 0)),
                    'date_asc'   => ((int) ($a['publishedAt'] ?? 0)) <=> ((int) ($b['publishedAt'] ?? 0)),
                    'title_asc'  => strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? '')),
                    'title_desc' => strcasecmp((string) ($b['title'] ?? ''), (string) ($a['title'] ?? '')),
                    'year_desc'  => ((int) ($b['year'] ?? 0)) <=> ((int) ($a['year'] ?? 0)),
                    'year_asc'   => ((int) ($a['year'] ?? 9999)) <=> ((int) ($b['year'] ?? 9999)),
                    default      => ((int) ($a['manualIndex'] ?? 0)) <=> ((int) ($b['manualIndex'] ?? 0)),
                };
            }
        );

        return array_values($tracks);
    }

    /**
     * Obtiene contadores (view, play, download, share) en una sola consulta SQL preparada.
     *
     * @param array<int, int> $ids Lista de IDs de audio/playlist.
     * @return array<int, array{view: int, play: int, download: int, share: int}>
     */
    public static function getBatchStats(array $ids): array
    {
        global $wpdb;

        $clean_ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
        if ($clean_ids === []) {
            return [];
        }

        $map = [];
        foreach ($clean_ids as $id) {
            $map[$id] = ['view' => 0, 'play' => 0, 'download' => 0, 'share' => 0];
        }

        $table        = Activator::getAnalyticsTableName();
        $placeholders = implode(',', array_fill(0, count($clean_ids), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT audio_id, event_type, COUNT(id) AS total FROM `{$table}` WHERE audio_id IN ({$placeholders}) AND event_type IN ('view','play','download','share') GROUP BY audio_id, event_type",
                ...$clean_ids
            ),
            ARRAY_A
        );

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $aid  = (int) ($row['audio_id'] ?? 0);
                $type = (string) ($row['event_type'] ?? '');
                if (isset($map[$aid][$type])) {
                    $map[$aid][$type] = (int) ($row['total'] ?? 0);
                }
            }
        }

        return $map;
    }

    /**
     * Construye la estructura normalizada y escapable de una pista de audio.
     *
     * @param \WP_Post                                                  $post  Post pwp_audio.
     * @param array{view: int, play: int, download: int, share: int}|null $stats Contadores precargados.
     * @return array<string, mixed>
     */
    public static function buildTrackData(\WP_Post $post, ?array $stats = null): array
    {
        $post_id  = $post->ID;
        $meta     = AudioMetaBox::getAudioMeta($post_id);
        $settings = Plugin::getSettings();
        $player   = $settings['player'];

        $title = $meta['track_name'] !== '' ? $meta['track_name'] : get_the_title($post_id);
        $cover = get_the_post_thumbnail_url($post_id, 'medium_large');
        if (!is_string($cover) || $cover === '') {
            $cover = '';
        }

        $type_terms = get_the_terms($post_id, AudioTaxonomies::TAX_TYPE);
        $types      = [];
        if (is_array($type_terms)) {
            foreach ($type_terms as $term) {
                $types[] = ['slug' => $term->slug, 'name' => $term->name];
            }
        }

        $campaign_terms = get_the_terms($post_id, AudioTaxonomies::TAX_CAMPAIGN);
        $campaigns      = [];
        if (is_array($campaign_terms)) {
            foreach ($campaign_terms as $term) {
                $campaigns[] = ['slug' => $term->slug, 'name' => $term->name];
            }
        }

        $campaign_label = $meta['campaign_name'];
        if ($campaign_label === '' && $campaigns !== []) {
            $campaign_label = $campaigns[0]['name'];
        }

        // URL de descarga segura (endpoint controlado para locales; enlace directo para Google Drive).
        $download_url = '';
        if ($meta['can_download']) {
            if ($meta['source_type'] === 'local' && $meta['attachment_id'] > 0) {
                $download_url = add_query_arg(
                    [
                        'action'   => 'pwp_download_audio',
                        'audio_id' => $post_id,
                        '_wpnonce' => NonceGuard::create(NonceGuard::ACTION_DOWNLOAD),
                    ],
                    admin_url('admin-ajax.php')
                );
            } elseif ($meta['source_type'] === 'gdrive' && $meta['gdrive_file_id'] !== '') {
                $download_url = $meta['gdrive_large'] ? $meta['drive_large_url'] : $meta['drive_stream_url'];
            }
        }

        $description_raw  = $meta['description'] !== '' ? $meta['description'] : wp_strip_all_tags($post->post_excerpt);
        $description_html = self::formatDescriptionWithTimestamps($description_raw, $post_id);
        $lyrics_html      = $meta['lyrics'] !== '' ? wpautop(wp_kses_post($meta['lyrics'])) : '';

        $credits = [];
        if (!empty($player['show_author']) && $meta['author'] !== '') {
            $credits[] = ['label' => __('Autor / Compositor', 'podcastwp'), 'value' => $meta['author']];
        }
        if ($meta['interpreters'] !== '') {
            $interp_lines = preg_split('/\r\n|\r|\n/', trim($meta['interpreters']));
            if (is_array($interp_lines) && count($interp_lines) === 1 && str_contains($interp_lines[0], ',')) {
                $interp_lines = explode(',', $interp_lines[0]);
            }
            $interp_items = is_array($interp_lines)
                ? array_values(array_filter(array_map('trim', $interp_lines), static fn (string $v): bool => $v !== ''))
                : [];

            if (count($interp_items) > 1) {
                $credits[] = [
                    'label' => __('Intérpretes', 'podcastwp'),
                    'value' => implode(', ', $interp_items),
                    'items' => $interp_items,
                ];
            } elseif (count($interp_items) === 1) {
                $credits[] = [
                    'label' => __('Intérprete', 'podcastwp'),
                    'value' => $interp_items[0],
                ];
            }
        }
        if ($meta['choir'] !== '') {
            $choir_lines = preg_split('/\r\n|\r|\n/', trim($meta['choir']));
            if (is_array($choir_lines) && count($choir_lines) === 1 && str_contains($choir_lines[0], ',')) {
                $choir_lines = explode(',', $choir_lines[0]);
            }
            $choir_items = is_array($choir_lines)
                ? array_values(array_filter(array_map('trim', $choir_lines), static fn (string $v): bool => $v !== ''))
                : [];

            if (count($choir_items) > 1) {
                $credits[] = [
                    'label' => __('Coros', 'podcastwp'),
                    'value' => implode(', ', $choir_items),
                    'items' => $choir_items,
                ];
            } elseif (count($choir_items) === 1) {
                $credits[] = [
                    'label' => __('Coro', 'podcastwp'),
                    'value' => $choir_items[0],
                ];
            }
        }
        $is_podcast = !empty($meta['is_podcast']);
        $broadcast_formatted = '';
        if ($meta['broadcast_date'] !== '') {
            $ts = strtotime($meta['broadcast_date']);
            $broadcast_formatted = $ts !== false ? wp_date('d/m/Y', $ts) : $meta['broadcast_date'];
        }

        if ($is_podcast && $broadcast_formatted !== '') {
            $credits[] = ['label' => __('Fecha de emisión', 'podcastwp'), 'value' => $broadcast_formatted];
        } elseif (!empty($player['show_year']) && $meta['release_year'] !== '') {
            $credits[] = ['label' => __('Año de lanzamiento', 'podcastwp'), 'value' => $meta['release_year']];
        }
        if ($is_podcast) {
            self::addMultiLineCredit($credits, (string) ($meta['podcast_hosts'] ?? ''), __('Conducción', 'podcastwp'), __('Conducción', 'podcastwp'));
            self::addMultiLineCredit($credits, (string) ($meta['podcast_topics'] ?? ''), __('Tema', 'podcastwp'), __('Temas', 'podcastwp'));
            self::addMultiLineCredit($credits, (string) ($meta['podcast_guests'] ?? ''), __('Invitado', 'podcastwp'), __('Invitados', 'podcastwp'));
            self::addMultiLineCredit($credits, (string) ($meta['podcast_correspondents'] ?? ''), __('Corresponsal', 'podcastwp'), __('Corresponsales', 'podcastwp'));
            self::addMultiLineCredit($credits, (string) ($meta['podcast_interviews'] ?? ''), __('Entrevista', 'podcastwp'), __('Entrevistas', 'podcastwp'));
            self::addMultiLineCredit(
                $credits,
                (string) ($meta['podcast_materials'] ?? ''),
                __('Material usado en la realización', 'podcastwp'),
                __('Material usado en la realización', 'podcastwp')
            );
        }
        if (!empty($player['show_campaign']) && $campaign_label !== '') {
            $credits[] = ['label' => __('Proyecto / Campaña', 'podcastwp'), 'value' => $campaign_label];
        }
        if (!empty($player['show_production']) && $meta['music_production'] !== '') {
            $credits[] = ['label' => __('Producción Musical', 'podcastwp'), 'value' => $meta['music_production']];
        }
        if (!empty($player['show_realization']) && $meta['music_realization'] !== '') {
            $credits[] = ['label' => __('Realización Musical', 'podcastwp'), 'value' => $meta['music_realization']];
        }
        if ($meta['sound_engineer'] !== '') {
            $credits[] = ['label' => __('Técnico en Sonido', 'podcastwp'), 'value' => $meta['sound_engineer']];
        }
        if ($meta['editing'] !== '') {
            $credits[] = ['label' => __('Edición', 'podcastwp'), 'value' => $meta['editing']];
        }
        if ($meta['recorded_at'] !== '') {
            $credits[] = ['label' => __('Grabado en', 'podcastwp'), 'value' => $meta['recorded_at']];
        }
        if ($meta['recording_location'] !== '') {
            $credits[] = ['label' => __('Lugar de grabación', 'podcastwp'), 'value' => $meta['recording_location']];
        }
        if ($meta['supported_by'] !== '') {
            $credits[] = ['label' => __('Con el apoyo de', 'podcastwp'), 'value' => $meta['supported_by']];
        }
        if ($meta['sponsored_by'] !== '') {
            $credits[] = ['label' => __('Con el auspicio de', 'podcastwp'), 'value' => $meta['sponsored_by']];
        }
        if ($meta['collaboration'] !== '') {
            $credits[] = ['label' => __('Colaboración', 'podcastwp'), 'value' => $meta['collaboration']];
        }
        if ($meta['copyright'] !== '') {
            $credits[] = ['label' => __('Derechos reservados', 'podcastwp'), 'value' => $meta['copyright']];
        }
        if (!empty($player['show_episode']) && ($meta['season'] !== '' || $meta['episode'] !== '')) {
            $ep_parts = [];
            if ($meta['season'] !== '') {
                $ep_parts[] = sprintf(__('Temp. %s', 'podcastwp'), $meta['season']);
            }
            if ($meta['episode'] !== '') {
                $ep_parts[] = sprintf(__('Ep. %s', 'podcastwp'), $meta['episode']);
            }
            $credits[] = ['label' => __('Episodio', 'podcastwp'), 'value' => implode(' · ', $ep_parts)];
        }
        if (!empty($player['show_format']) && $meta['format'] !== '') {
            $credits[] = [
                'label' => __('Formato', 'podcastwp'),
                'value' => $meta['file_size'] !== '' ? $meta['format'] . ' (' . $meta['file_size'] . ')' : $meta['format'],
            ];
        }

        $permalink = (string) get_permalink($post_id);
        $current   = is_singular() ? (string) get_permalink() : home_url(add_query_arg([]));

        $show_new   = !empty($player['show_new_badge']);
        $new_days   = max(1, (int) ($player['new_badge_days'] ?? 14));
        $new_text   = trim((string) ($player['new_badge_text'] ?? 'NUEVO')) ?: 'NUEVO';
        $post_ts    = (int) get_post_time('U', true, $post_id);
        $is_recent  = $post_ts > 0 && (time() - $post_ts) <= ($new_days * DAY_IN_SECONDS);
        $is_new     = !empty($meta['force_new']) || ($show_new && $is_recent);

        $search_blob = trim(implode(' ', array_filter([
            $title,
            $meta['author'],
            $meta['interpreters'],
            $meta['choir'],
            $meta['podcast_hosts'] ?? '',
            $meta['podcast_topics'] ?? '',
            $meta['podcast_guests'] ?? '',
            $meta['podcast_correspondents'] ?? '',
            $meta['podcast_interviews'] ?? '',
            $meta['podcast_materials'] ?? '',
            $meta['release_year'],
            $broadcast_formatted,
            $campaign_label,
            $meta['music_production'],
            $meta['recording_location'],
        ])));

        $episode_label = '';
        if ($is_podcast && ($meta['season'] !== '' || $meta['episode'] !== '')) {
            $parts = [];
            if ($meta['season'] !== '') {
                $parts[] = sprintf(__('Temp. %s', 'podcastwp'), $meta['season']);
            }
            if ($meta['episode'] !== '') {
                $parts[] = sprintf(__('Ep. %s', 'podcastwp'), $meta['episode']);
            }
            $episode_label = implode(' · ', $parts);
        }

        // Seguridad para audios sin descarga permitida: ocultar URL real directa.
        $effective_stream_url = $meta['stream_url'];
        $effective_large_url  = $meta['drive_large_url'];

        if (!$meta['can_download']) {
            if ($meta['source_type'] === 'local' && $meta['attachment_id'] > 0) {
                $effective_stream_url = StreamController::buildProtectedStreamUrl($post_id);
            } elseif ($meta['source_type'] === 'gdrive') {
                // Ocultar URLs de descarga directa de Drive y usar únicamente vista previa embebida.
                $effective_stream_url = '';
                $effective_large_url  = '';
            }
        }

        return [
            'id'                   => $post_id,
            'title'                => $title,
            'author'               => $meta['author'],
            'isPodcast'            => $is_podcast,
            'broadcastDate'        => $meta['broadcast_date'],
            'broadcastFormatted'   => $broadcast_formatted,
            'season'               => $meta['season'],
            'episode'              => $meta['episode'],
            'episodeLabel'         => $episode_label,
            'year'                 => $meta['release_year'],
            'publishedAt'     => $post_ts,
            'isNew'           => $is_new,
            'newBadgeText'    => $new_text,
            'youtubeUrl'      => $meta['youtube_url'],
            'campaign'        => $campaign_label,
            'searchBlob'      => $search_blob,
            'cover'           => $cover,
            'sourceType'      => $meta['source_type'],
            'streamUrl'       => $effective_stream_url,
            'largeUrl'        => $effective_large_url,
            'previewUrl'      => $meta['drive_preview_url'],
            'duration'        => $meta['duration'],
            'format'          => $meta['format'],
            'fileSize'        => $meta['file_size'],
            'canDownload'     => $meta['can_download'] && $download_url !== '',
            'downloadUrl'     => $download_url,
            'isExternalDrive' => $meta['source_type'] === 'gdrive',
            'permalink'       => $permalink,
            'shareUrl'        => rtrim($current, '#') . '#pwp-audio-' . $post_id,
            'descriptionHtml' => $description_html,
            'lyricsHtml'      => !empty($player['show_lyrics']) ? $lyrics_html : '',
            'hasLyrics'       => !empty($player['show_lyrics']) && $lyrics_html !== '',
            'credits'         => $credits,
            'customFields'    => (!array_key_exists('show_custom_fields', $player) || !empty($player['show_custom_fields']))
                ? $meta['custom_fields']
                : [],
            'types'           => $types,
            'campaigns'       => $campaigns,
            'stats'           => $stats ?? (self::getBatchStats([$post_id])[$post_id] ?? ['view' => 0, 'play' => 0, 'download' => 0, 'share' => 0]),
        ];
    }

    /**
     * Convierte marcas de tiempo (MM:SS o HH:MM:SS) en botones clicables para saltar a ese segundo.
     */
    public static function formatDescriptionWithTimestamps(string $description, int $audio_id): string
    {
        if (trim($description) === '') {
            return '';
        }

        $escaped = esc_html($description);

        $linked = preg_replace_callback(
            '/\b(?:(\d{1,2}):)?(\d{1,2}):(\d{2})\b/',
            static function (array $matches) use ($audio_id): string {
                $hours   = $matches[1] !== '' ? (int) $matches[1] : 0;
                $minutes = (int) $matches[2];
                $seconds = (int) $matches[3];
                $total   = ($hours * 3600) + ($minutes * 60) + $seconds;

                return sprintf(
                    '<button type="button" class="pwp-timestamp" data-pwp-seek="%d" data-pwp-track-id="%d">%s</button>',
                    $total,
                    $audio_id,
                    esc_html($matches[0])
                );
            },
            $escaped
        );

        return nl2br((string) $linked);
    }

    /**
     * Normaliza atributos de shortcode / bloque con los ajustes globales.
     *
     * @param array<string, mixed> $atts    Atributos entrantes.
     * @param array<string, mixed> $general Ajustes generales.
     * @param array<string, mixed> $appear  Ajustes de apariencia.
     * @return array<string, mixed>
     */
    public static function normalizeAttributes(array $atts, array $general, array $appear): array
    {
        return [
            'tipo'     => Validator::text($atts['tipo'] ?? '', 120),
            'campana'  => Validator::text($atts['campana'] ?? '', 120),
            'anio'     => Validator::year($atts['anio'] ?? ''),
            'vista'    => Validator::inList($atts['vista'] ?? ($general['default_view'] ?? 'grid'), ['grid', 'list', 'compact'], 'grid'),
            'columnas' => Validator::intRange($atts['columnas'] ?? ($general['grid_columns'] ?? 3), 1, 6, 3),
            'limite'   => Validator::intRange($atts['limite'] ?? ($general['per_page'] ?? 12), 1, 100, 12),
            'orden'    => Validator::inList($atts['orden'] ?? 'date_desc', ['date_desc', 'date_asc', 'title_asc', 'title_desc'], 'date_desc'),
            'id'       => isset($atts['id']) ? absint($atts['id']) : 0,
            'playlist' => isset($atts['playlist']) ? absint($atts['playlist']) : 0,
            'tema'     => Validator::inList($atts['tema'] ?? ($appear['theme_mode'] ?? 'light'), ['light', 'dark', 'auto'], 'light'),
            'search'   => Validator::text($atts['search'] ?? '', 120),
            'paged'    => Validator::intRange($atts['paged'] ?? 1, 1, 999, 1),
        ];
    }

    /**
     * Agrega un crédito multilínea a $credits como lista (items) cuando tiene 2 o más elementos.
     *
     * @param array<int, array<string, mixed>> $credits        Lista de créditos por referencia.
     * @param string                           $raw            Texto multilínea o separado por comas.
     * @param string                           $singular_label Etiqueta para 1 elemento.
     * @param string                           $plural_label   Etiqueta para 2+ elementos.
     */
    private static function addMultiLineCredit(array &$credits, string $raw, string $singular_label, string $plural_label): void
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', $trimmed);
        if (is_array($lines) && count($lines) === 1 && str_contains($lines[0], ',')) {
            $lines = explode(',', $lines[0]);
        }

        $items = is_array($lines)
            ? array_values(array_filter(array_map('trim', $lines), static fn (string $v): bool => $v !== ''))
            : [];

        if (count($items) > 1) {
            $credits[] = [
                'label' => $plural_label,
                'value' => implode(', ', $items),
                'items' => $items,
            ];
        } elseif (count($items) === 1) {
            $credits[] = [
                'label' => $singular_label,
                'value' => $items[0],
            ];
        }
    }

    /**
     * Obtiene todos los años de lanzamiento únicos registrados en audios publicados.
     *
     * @return array<int, string>
     */
    public static function getAvailableReleaseYears(): array
    {
        global $wpdb;

        $rows = $wpdb->get_col(
            "SELECT DISTINCT pm.meta_value
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = '_pwp_release_year'
              AND pm.meta_value != ''
              AND p.post_type = 'pwp_audio'
              AND p.post_status = 'publish'
            ORDER BY pm.meta_value DESC"
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', array_map('strval', $rows)), static fn (string $y): bool => preg_match('/^\d{4}$/', $y) === 1));
    }

    /**
     * Traduce el parámetro orden a orderby de WP_Query.
     */
    private static function mapOrderBy(string $orden): string
    {
        return str_starts_with($orden, 'title_') ? 'title' : 'date';
    }

    /**
     * Traduce el parámetro orden a dirección ASC/DESC.
     */
    private static function mapOrderDirection(string $orden): string
    {
        return str_ends_with($orden, '_asc') ? 'ASC' : 'DESC';
    }
}
