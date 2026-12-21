<?php
/**
 * Generador de Schema JSON-LD (PodcastEpisode / MusicRecording) para PodcastWP.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;

defined('ABSPATH') || exit;

/**
 * Inyecta datos estructurados JSON-LD válidos en el <head> de las entradas pwp_audio.
 */
final class SchemaSEO
{
    /**
     * Registra el hook en wp_head.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('wp_head', $this, 'outputJsonLd', 25, 0);
    }

    /**
     * Imprime el bloque <script type="application/ld+json"> si está habilitado en Ajustes.
     */
    public function outputJsonLd(): void
    {
        if (!is_singular(AudioPostType::POST_TYPE)) {
            return;
        }

        $settings = Plugin::getSettings();
        if (empty($settings['security']['enable_schema'])) {
            return;
        }

        $post = get_queried_object();
        if (!$post instanceof \WP_Post) {
            return;
        }

        $meta   = AudioMetaBox::getAudioMeta($post->ID);
        $is_mus = has_term('musica', AudioTaxonomies::TAX_TYPE, $post->ID);
        $type   = $is_mus ? 'MusicRecording' : 'PodcastEpisode';
        $title  = $meta['track_name'] !== '' ? $meta['track_name'] : get_the_title($post->ID);
        $desc   = $meta['description'] !== ''
            ? wp_strip_all_tags($meta['description'])
            : wp_strip_all_tags(get_the_excerpt($post));
        $cover  = get_the_post_thumbnail_url($post->ID, 'full');

        $schema = [
            '@context'      => 'https://schema.org',
            '@type'         => $type,
            'name'          => $title,
            'url'           => get_permalink($post->ID),
            'datePublished' => get_the_date('c', $post->ID),
        ];

        if ($desc !== '') {
            $schema['description'] = mb_substr($desc, 0, 500, 'UTF-8');
        }

        if (is_string($cover) && $cover !== '') {
            $schema['image'] = $cover;
        }

        $iso_duration = self::toIso8601Duration((string) $meta['duration']);
        if ($iso_duration !== '') {
            $schema['duration'] = $iso_duration;
        }

        if ($meta['author'] !== '') {
            if ($is_mus) {
                $schema['byArtist'] = [
                    '@type' => 'MusicGroup',
                    'name'  => $meta['author'],
                ];
            } else {
                $schema['author'] = [
                    '@type' => 'Person',
                    'name'  => $meta['author'],
                ];
            }
        }

        if (!$is_mus) {
            if ($meta['episode'] !== '') {
                $schema['episodeNumber'] = (int) $meta['episode'];
            }
            if ($meta['season'] !== '') {
                $schema['partOfSeason'] = [
                    '@type'        => 'PodcastSeason',
                    'seasonNumber' => (int) $meta['season'],
                ];
            }
            $schema['partOfSeries'] = [
                '@type' => 'PodcastSeries',
                'name'  => $meta['campaign_name'] !== '' ? $meta['campaign_name'] : (string) get_bloginfo('name'),
                'url'   => home_url('/'),
            ];
        } elseif ($meta['campaign_name'] !== '') {
            $schema['inAlbum'] = [
                '@type' => 'MusicAlbum',
                'name'  => $meta['campaign_name'],
            ];
        }

        if ($meta['stream_url'] !== '') {
            $media = [
                '@type'      => 'MediaObject',
                'contentUrl' => $meta['stream_url'],
            ];
            if ($meta['format'] !== '') {
                $media['encodingFormat'] = 'audio/' . strtolower($meta['format']);
            }
            $schema['associatedMedia'] = $media;
        }

        $schema['publisher'] = [
            '@type' => 'Organization',
            'name'  => (string) get_bloginfo('name'),
            'url'   => home_url('/'),
        ];

        echo "\n<!-- PodcastWP Schema JSON-LD -->\n";
        echo '<script type="application/ld+json">' .
            wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) .
            "</script>\n";
    }

    /**
     * Genera el script Schema JSON-LD (ItemList de PodcastEpisode / MusicRecording) para la galería del shortcode.
     *
     * @param array<int, array<string, mixed>> $tracks Pistas renderizadas por el shortcode.
     */
    public static function renderTracksSchema(array $tracks): string
    {
        if ($tracks === []) {
            return '';
        }

        $items = [];
        $pos   = 1;

        foreach ($tracks as $track) {
            $types  = array_column((array) ($track['types'] ?? []), 'slug');
            $is_mus = in_array('musica', $types, true);

            $item = [
                '@type'    => $is_mus ? 'MusicRecording' : 'PodcastEpisode',
                'position' => $pos,
                'name'     => (string) ($track['title'] ?? ''),
                'url'      => (string) ($track['shareUrl'] ?? home_url('/')),
            ];

            if (!empty($track['cover'])) {
                $item['image'] = (string) $track['cover'];
            }
            if (!empty($track['author'])) {
                $item[$is_mus ? 'byArtist' : 'author'] = [
                    '@type' => $is_mus ? 'MusicGroup' : 'Person',
                    'name'  => (string) $track['author'],
                ];
            }
            $iso = self::toIso8601Duration((string) ($track['duration'] ?? ''));
            if ($iso !== '') {
                $item['duration'] = $iso;
            }
            if (!empty($track['canDownload']) && !empty($track['streamUrl'])) {
                $item['associatedMedia'] = [
                    '@type'      => 'MediaObject',
                    'contentUrl' => (string) $track['streamUrl'],
                ];
            }

            $items[] = $item;
            $pos++;
        }

        $schema = [
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'itemListElement' => $items,
        ];

        return "\n<script type=\"application/ld+json\">" .
            wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) .
            "</script>\n";
    }

    /**
     * Convierte duración MM:SS o HH:MM:SS al formato ISO-8601 (ej. PT12M30S).
     */
    public static function toIso8601Duration(string $duration): string
    {
        $duration = trim($duration);
        if ($duration === '') {
            return '';
        }

        $parts = array_map('intval', explode(':', $duration));
        if (count($parts) === 2) {
            [$m, $s] = $parts;
            return sprintf('PT%dM%dS', $m, $s);
        }
        if (count($parts) === 3) {
            [$h, $m, $s] = $parts;
            return sprintf('PT%dH%dM%dS', $h, $m, $s);
        }

        return '';
    }
}
