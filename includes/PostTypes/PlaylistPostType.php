<?php
/**
 * Registro del Custom Post Type pwp_playlist (Playlists de PodcastWP).
 *
 * @package PodcastWP\PostTypes
 */

declare(strict_types=1);

namespace PodcastWP\PostTypes;

use PodcastWP\Core\Loader;

defined('ABSPATH') || exit;

/**
 * Registra el CPT pwp_playlist bajo el menú PodcastWP y columnas de shortcode / pistas.
 */
final class PlaylistPostType
{
    public const POST_TYPE = 'pwp_playlist';

    /**
     * Registra hooks del CPT de Playlists.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerPostType', 7, 0);
        $loader->addFilter('manage_' . self::POST_TYPE . '_posts_columns', $this, 'addAdminColumns', 10, 1);
        $loader->addAction('manage_' . self::POST_TYPE . '_posts_custom_column', $this, 'renderAdminColumns', 10, 2);
    }

    /**
     * Registra el CPT pwp_playlist.
     */
    public function registerPostType(): void
    {
        $labels = [
            'name'                  => _x('Playlists', 'Post type general name', 'podcastwp'),
            'singular_name'         => _x('Playlist', 'Post type singular name', 'podcastwp'),
            'menu_name'             => _x('Playlists', 'Admin Menu text', 'podcastwp'),
            'add_new'               => __('Nueva playlist', 'podcastwp'),
            'add_new_item'          => __('Crear nueva playlist', 'podcastwp'),
            'edit_item'             => __('Editar playlist', 'podcastwp'),
            'new_item'              => __('Nueva playlist', 'podcastwp'),
            'view_item'             => __('Ver playlist', 'podcastwp'),
            'all_items'             => __('Playlists', 'podcastwp'),
            'search_items'          => __('Buscar playlists', 'podcastwp'),
            'not_found'             => __('No se encontraron playlists.', 'podcastwp'),
            'not_found_in_trash'    => __('No hay playlists en la papelera.', 'podcastwp'),
            'featured_image'        => _x('Portada de la playlist', 'Featured Image', 'podcastwp'),
            'set_featured_image'    => _x('Establecer portada', 'Set featured image', 'podcastwp'),
            'remove_featured_image' => _x('Quitar portada', 'Remove featured image', 'podcastwp'),
            'use_featured_image'    => _x('Usar como portada', 'Use as featured image', 'podcastwp'),
        ];

        register_post_type(
            self::POST_TYPE,
            [
                'labels'             => $labels,
                'public'             => true,
                'publicly_queryable' => true,
                'show_ui'            => true,
                'show_in_menu'       => 'edit.php?post_type=' . AudioPostType::POST_TYPE,
                'query_var'          => true,
                'rewrite'            => [
                    'slug'       => 'playlists-audio',
                    'with_front' => false,
                ],
                'capability_type'    => 'post',
                'has_archive'        => true,
                'hierarchical'       => false,
                'show_in_rest'       => true,
                'rest_base'          => 'pwp-playlists',
                'supports'           => [
                    'title',
                    'editor',
                    'thumbnail',
                    'excerpt',
                    'revisions',
                ],
            ]
        );
    }

    /**
     * Agrega columnas personalizadas al listado de Playlists.
     *
     * @param array<string, string> $columns Columnas actuales.
     * @return array<string, string>
     */
    public function addAdminColumns(array $columns): array
    {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'cb') {
                $new['pwp_pl_cover'] = __('Portada', 'podcastwp');
            }
            if ($key === 'title') {
                $new['pwp_pl_tracks']    = __('Pistas', 'podcastwp');
                $new['pwp_pl_shortcode'] = __('Shortcode', 'podcastwp');
            }
        }

        return $new;
    }

    /**
     * Renderiza las columnas personalizadas de Playlists.
     */
    public function renderAdminColumns(string $column, int $post_id): void
    {
        switch ($column) {
            case 'pwp_pl_cover':
                if (has_post_thumbnail($post_id)) {
                    echo get_the_post_thumbnail(
                        $post_id,
                        [48, 48],
                        ['style' => 'width:48px;height:48px;object-fit:cover;border-radius:6px;display:block;']
                    );
                } else {
                    echo '<span class="dashicons dashicons-playlist-audio" style="font-size:28px;width:48px;height:48px;line-height:48px;text-align:center;background:#1e1e1e;color:#1db954;border-radius:6px;"></span>';
                }
                break;

            case 'pwp_pl_tracks':
                $ids = get_post_meta($post_id, '_pwp_playlist_tracks', true);
                $count = is_array($ids) ? count($ids) : 0;
                echo '<strong>' . esc_html((string) $count) . '</strong> ' . esc_html(_n('pista', 'pistas', $count, 'podcastwp'));
                break;

            case 'pwp_pl_shortcode':
                $sc = sprintf('[podcastwp playlist="%d"]', $post_id);
                echo '<code style="user-select:all;font-size:11px;">' . esc_html($sc) . '</code>';
                break;
        }
    }
}
