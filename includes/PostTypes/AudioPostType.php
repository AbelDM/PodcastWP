<?php
/**
 * Registro del Custom Post Type pwp_audio y columnas administrativas.
 *
 * @package PodcastWP\PostTypes
 */

declare(strict_types=1);

namespace PodcastWP\PostTypes;

use PodcastWP\Core\Activator;
use PodcastWP\Core\Loader;

defined('ABSPATH') || exit;

/**
 * Registra y gestiona el CPT pwp_audio en WordPress.
 */
final class AudioPostType
{
    public const POST_TYPE = 'pwp_audio';

    /**
     * Registra los hooks necesarios en el Loader.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerPostType', 5);
        $loader->addFilter('manage_' . self::POST_TYPE . '_posts_columns', $this, 'addAdminColumns', 10, 1);
        $loader->addAction('manage_' . self::POST_TYPE . '_posts_custom_column', $this, 'renderAdminColumns', 10, 2);
        $loader->addAction('restrict_manage_posts', $this, 'renderTaxonomyFilters', 10, 1);
    }

    /**
     * Registra el Custom Post Type pwp_audio.
     */
    public function registerPostType(): void
    {
        $labels = [
            'name'                     => _x('Audios', 'Post type general name', 'podcastwp'),
            'singular_name'            => _x('Audio', 'Post type singular name', 'podcastwp'),
            'menu_name'                => _x('PodcastWP', 'Admin Menu text', 'podcastwp'),
            'name_admin_bar'           => _x('Audio', 'Add New on Toolbar', 'podcastwp'),
            'add_new'                  => __('Añadir nuevo', 'podcastwp'),
            'add_new_item'             => __('Añadir nuevo audio', 'podcastwp'),
            'new_item'                 => __('Nuevo audio', 'podcastwp'),
            'edit_item'                => __('Editar audio', 'podcastwp'),
            'view_item'                => __('Ver audio', 'podcastwp'),
            'all_items'                => __('Todos los audios', 'podcastwp'),
            'search_items'             => __('Buscar audios', 'podcastwp'),
            'parent_item_colon'        => __('Audio superior:', 'podcastwp'),
            'not_found'                => __('No se encontraron audios.', 'podcastwp'),
            'not_found_in_trash'       => __('No hay audios en la papelera.', 'podcastwp'),
            'featured_image'           => _x('Portada del audio', 'Overrides the Featured Image phrase', 'podcastwp'),
            'set_featured_image'       => _x('Establecer portada', 'Overrides the Set featured image phrase', 'podcastwp'),
            'remove_featured_image'    => _x('Quitar portada', 'Overrides the Remove featured image phrase', 'podcastwp'),
            'use_featured_image'       => _x('Usar como portada', 'Overrides the Use as featured image phrase', 'podcastwp'),
            'archives'                 => _x('Archivo de audios', 'The post type archive label', 'podcastwp'),
            'insert_into_item'         => _x('Insertar en el audio', 'Overrides the Insert into post phrase', 'podcastwp'),
            'uploaded_to_this_item'    => _x('Subido a este audio', 'Overrides the Uploaded to this post phrase', 'podcastwp'),
            'filter_items_list'        => _x('Filtrar lista de audios', 'Screen reader text', 'podcastwp'),
            'items_list_navigation'    => _x('Navegación de lista de audios', 'Screen reader text', 'podcastwp'),
            'items_list'               => _x('Lista de audios', 'Screen reader text', 'podcastwp'),
        ];

        $args = [
            'labels'              => $labels,
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'query_var'           => true,
            'rewrite'             => [
                'slug'       => 'audios',
                'with_front' => false,
            ],
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 25,
            'menu_icon'           => 'dashicons-format-audio',
            'show_in_rest'        => true,
            'rest_base'           => 'pwp-audios',
            'supports'            => [
                'title',
                'editor',
                'thumbnail',
                'excerpt',
                'revisions',
            ],
        ];

        register_post_type(self::POST_TYPE, $args);
    }

    /**
     * Personaliza las columnas del listado de audios en el administrador.
     *
     * @param array<string, string> $columns Columnas existentes.
     * @return array<string, string>
     */
    public function addAdminColumns(array $columns): array
    {
        $new_columns = [];

        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;

            if ($key === 'cb') {
                $new_columns['pwp_cover'] = __('Portada', 'podcastwp');
            }

            if ($key === 'title') {
                $new_columns['pwp_source']    = __('Fuente', 'podcastwp');
                $new_columns['pwp_duration']  = __('Duración', 'podcastwp');
                $new_columns['pwp_shortcode'] = __('Shortcode', 'podcastwp');
                $new_columns['pwp_stats']     = __('Analítica', 'podcastwp');
            }
        }

        return $new_columns;
    }

    /**
     * Renderiza el contenido de las columnas personalizadas del listado.
     *
     * @param string $column  Identificador de columna.
     * @param int    $post_id ID del post.
     */
    public function renderAdminColumns(string $column, int $post_id): void
    {
        switch ($column) {
            case 'pwp_cover':
                if (has_post_thumbnail($post_id)) {
                    echo get_the_post_thumbnail(
                        $post_id,
                        [48, 48],
                        ['style' => 'width:48px;height:48px;object-fit:cover;border-radius:6px;display:block;']
                    );
                } else {
                    echo '<span class="dashicons dashicons-format-audio" style="font-size:28px;width:48px;height:48px;line-height:48px;text-align:center;background:#1e1e1e;color:#1db954;border-radius:6px;"></span>';
                }
                break;

            case 'pwp_source':
                $source = (string) get_post_meta($post_id, '_pwp_source_type', true);
                if ($source === 'gdrive') {
                    echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#e8f0fe;color:#1967d2;font-weight:600;font-size:11px;">Google Drive</span>';
                } elseif ($source === 'local') {
                    echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#e6f4ea;color:#137333;font-weight:600;font-size:11px;">' . esc_html__('Local', 'podcastwp') . '</span>';
                } else {
                    echo '<span style="color:#888;">&mdash;</span>';
                }
                break;

            case 'pwp_duration':
                $duration = (string) get_post_meta($post_id, '_pwp_duration', true);
                echo $duration !== '' ? esc_html($duration) : '<span style="color:#888;">&mdash;</span>';
                break;

            case 'pwp_shortcode':
                $shortcode = sprintf('[podcastwp id="%d"]', $post_id);
                echo '<code style="user-select:all;font-size:11px;">' . esc_html($shortcode) . '</code>';
                break;

            case 'pwp_stats':
                $counts = $this->getAudioQuickStats($post_id);
                printf(
                    '<span title="%1$s">▶ %2$d</span> &nbsp;|&nbsp; <span title="%3$s">⬇ %4$d</span>',
                    esc_attr__('Reproducciones', 'podcastwp'),
                    (int) $counts['play'],
                    esc_attr__('Descargas', 'podcastwp'),
                    (int) $counts['download']
                );
                break;
        }
    }

    /**
     * Agrega desplegables de filtro por Tipo y Campaña en la tabla del administrador.
     *
     * @param string $post_type Post type actual en pantalla.
     */
    public function renderTaxonomyFilters(string $post_type): void
    {
        if ($post_type !== self::POST_TYPE) {
            return;
        }

        $taxonomies = [
            AudioTaxonomies::TAX_TYPE     => __('Todos los tipos', 'podcastwp'),
            AudioTaxonomies::TAX_CAMPAIGN => __('Todas las campañas', 'podcastwp'),
        ];

        foreach ($taxonomies as $taxonomy => $show_option_all) {
            $selected = isset($_GET[$taxonomy])
                ? sanitize_text_field(wp_unslash((string) $_GET[$taxonomy]))
                : '';

            wp_dropdown_categories([
                'show_option_all' => $show_option_all,
                'taxonomy'        => $taxonomy,
                'name'            => $taxonomy,
                'orderby'         => 'name',
                'selected'        => $selected,
                'value_field'     => 'slug',
                'hierarchical'    => true,
                'hide_empty'      => false,
            ]);
        }
    }

    /**
     * Obtiene conteos rápidos de reproducciones y descargas desde pwp_analytics.
     *
     * @return array{play: int, download: int}
     */
    private function getAudioQuickStats(int $post_id): array
    {
        global $wpdb;

        $table = Activator::getAnalyticsTableName();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT event_type, COUNT(id) AS total FROM `{$table}` WHERE audio_id = %d AND event_type IN ('play', 'download') GROUP BY event_type",
                $post_id
            ),
            ARRAY_A
        );

        $stats = [
            'play'     => 0,
            'download' => 0,
        ];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $type = (string) ($row['event_type'] ?? '');
                if (isset($stats[$type])) {
                    $stats[$type] = (int) ($row['total'] ?? 0);
                }
            }
        }

        return $stats;
    }
}
