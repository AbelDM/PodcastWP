<?php
/**
 * Renderizador del reproductor estilo Spotify y localizador de plantillas sobrescribibles.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;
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

        $args = self::normalizeAttributes($atts, $general, $appear);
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

        $instance_id = 'pwp-' . wp_unique_id();

        ob_start();
        $template = self::locateTemplate('player-wrapper.php');
        if (is_readable($template)) {
            include $template;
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

        if ((int) $args['id'] > 0) {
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

            if (!empty($args['search'])) {
                $query_args['s'] = (string) $args['search'];
            }
        }

        $query  = new \WP_Query($query_args);
        $tracks = [];

        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                if ($post instanceof \WP_Post) {
                    $tracks[] = self::buildTrackData($post);
                }
            }
        }

        return [
            'tracks'    => $tracks,
            'total'     => (int) $query->found_posts,
            'max_pages' => (int) $query->max_num_pages,
            'paged'     => (int) $query_args['paged'],
        ];
    }

    /**
     * Construye la estructura normalizada y escapable de una pista de audio.
     *
     * @return array<string, mixed>
     */
    public static function buildTrackData(\WP_Post $post): array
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
            $credits[] = ['label' => __('Autor / Intérprete', 'podcastwp'), 'value' => $meta['author']];
        }
        if (!empty($player['show_year']) && $meta['release_year'] !== '') {
            $credits[] = ['label' => __('Año', 'podcastwp'), 'value' => $meta['release_year']];
        }
        if (!empty($player['show_production']) && $meta['music_production'] !== '') {
            $credits[] = ['label' => __('Producción Musical', 'podcastwp'), 'value' => $meta['music_production']];
        }
        if (!empty($player['show_realization']) && $meta['music_realization'] !== '') {
            $credits[] = ['label' => __('Realización Musical', 'podcastwp'), 'value' => $meta['music_realization']];
        }
        if (!empty($player['show_campaign']) && $campaign_label !== '') {
            $credits[] = ['label' => __('Proyecto / Campaña', 'podcastwp'), 'value' => $campaign_label];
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

        return [
            'id'              => $post_id,
            'title'           => $title,
            'author'          => $meta['author'],
            'year'            => $meta['release_year'],
            'campaign'        => $campaign_label,
            'cover'           => $cover,
            'sourceType'      => $meta['source_type'],
            'streamUrl'       => $meta['stream_url'],
            'largeUrl'        => $meta['drive_large_url'],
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
            'customFields'    => !empty($player['show_custom_fields']) ? $meta['custom_fields'] : [],
            'types'           => $types,
            'campaigns'       => $campaigns,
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
            'tipo'    => Validator::text($atts['tipo'] ?? '', 120),
            'campana' => Validator::text($atts['campana'] ?? '', 120),
            'vista'   => Validator::inList($atts['vista'] ?? ($general['default_view'] ?? 'grid'), ['grid', 'list', 'compact'], 'grid'),
            'limite'  => Validator::intRange($atts['limite'] ?? ($general['per_page'] ?? 12), 1, 100, 12),
            'orden'   => Validator::inList($atts['orden'] ?? 'date_desc', ['date_desc', 'date_asc', 'title_asc', 'title_desc'], 'date_desc'),
            'id'      => isset($atts['id']) ? absint($atts['id']) : 0,
            'tema'    => Validator::inList($atts['tema'] ?? ($appear['theme_mode'] ?? 'dark'), ['dark', 'light', 'auto'], 'dark'),
            'search'  => Validator::text($atts['search'] ?? '', 120),
            'paged'   => Validator::intRange($atts['paged'] ?? 1, 1, 999, 1),
        ];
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
