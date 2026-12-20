<?php
/**
 * Registro de taxonomías de PodcastWP y siembra de tipos por defecto.
 *
 * @package PodcastWP\PostTypes
 */

declare(strict_types=1);

namespace PodcastWP\PostTypes;

use PodcastWP\Core\Loader;

defined('ABSPATH') || exit;

/**
 * Registra pwp_audio_type, pwp_audio_campaign y pwp_audio_tag.
 */
final class AudioTaxonomies
{
    public const TAX_TYPE     = 'pwp_audio_type';
    public const TAX_CAMPAIGN = 'pwp_audio_campaign';
    public const TAX_TAG      = 'pwp_audio_tag';

    /**
     * Registra el hook de taxonomías en el Loader.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerTaxonomies', 6);
    }

    /**
     * Registra las 3 taxonomías asociadas al CPT pwp_audio.
     */
    public function registerTaxonomies(): void
    {
        $this->registerAudioType();
        $this->registerAudioCampaign();
        $this->registerAudioTag();
    }

    /**
     * Pre-carga los tipos de audio predeterminados en la activación del plugin.
     */
    public static function seedDefaultTypes(): void
    {
        if (!taxonomy_exists(self::TAX_TYPE)) {
            return;
        }

        $defaults = [
            'podcast'      => __('Podcast', 'podcastwp'),
            'musica'       => __('Música', 'podcastwp'),
            'audiolibro'   => __('Audiolibro', 'podcastwp'),
            'entrevista'   => __('Entrevista', 'podcastwp'),
            'spot-campana' => __('Spot / Campaña', 'podcastwp'),
            'otros'        => __('Otros', 'podcastwp'),
        ];

        foreach ($defaults as $slug => $name) {
            if (!term_exists($slug, self::TAX_TYPE)) {
                wp_insert_term($name, self::TAX_TYPE, ['slug' => $slug]);
            }
        }
    }

    /**
     * Registra la taxonomía jerárquica pwp_audio_type (Tipos de Audio).
     */
    private function registerAudioType(): void
    {
        $labels = [
            'name'              => _x('Tipos de audio', 'taxonomy general name', 'podcastwp'),
            'singular_name'     => _x('Tipo de audio', 'taxonomy singular name', 'podcastwp'),
            'search_items'      => __('Buscar tipos', 'podcastwp'),
            'all_items'         => __('Todos los tipos', 'podcastwp'),
            'parent_item'       => __('Tipo superior', 'podcastwp'),
            'parent_item_colon' => __('Tipo superior:', 'podcastwp'),
            'edit_item'         => __('Editar tipo', 'podcastwp'),
            'update_item'       => __('Actualizar tipo', 'podcastwp'),
            'add_new_item'      => __('Añadir nuevo tipo', 'podcastwp'),
            'new_item_name'     => __('Nombre del nuevo tipo', 'podcastwp'),
            'menu_name'         => __('Tipos de audio', 'podcastwp'),
        ];

        register_taxonomy(
            self::TAX_TYPE,
            [AudioPostType::POST_TYPE],
            [
                'hierarchical'       => true,
                'labels'             => $labels,
                'public'             => false,
                'publicly_queryable' => false,
                'show_ui'            => true,
                'show_admin_column'  => true,
                'show_in_nav_menus'  => false,
                'show_in_rest'       => true,
                'query_var'          => false,
                'rewrite'            => false,
            ]
        );
    }

    /**
     * Registra la taxonomía jerárquica pwp_audio_campaign (Proyecto o Campaña).
     */
    private function registerAudioCampaign(): void
    {
        $labels = [
            'name'              => _x('Proyectos y Campañas', 'taxonomy general name', 'podcastwp'),
            'singular_name'     => _x('Proyecto o Campaña', 'taxonomy singular name', 'podcastwp'),
            'search_items'      => __('Buscar campañas', 'podcastwp'),
            'all_items'         => __('Todas las campañas', 'podcastwp'),
            'parent_item'       => __('Campaña superior', 'podcastwp'),
            'parent_item_colon' => __('Campaña superior:', 'podcastwp'),
            'edit_item'         => __('Editar campaña', 'podcastwp'),
            'update_item'       => __('Actualizar campaña', 'podcastwp'),
            'add_new_item'      => __('Añadir nuevo proyecto o campaña', 'podcastwp'),
            'new_item_name'     => __('Nombre de la nueva campaña', 'podcastwp'),
            'menu_name'         => __('Campañas / Proyectos', 'podcastwp'),
        ];

        register_taxonomy(
            self::TAX_CAMPAIGN,
            [AudioPostType::POST_TYPE],
            [
                'hierarchical'       => true,
                'labels'             => $labels,
                'public'             => false,
                'publicly_queryable' => false,
                'show_ui'            => true,
                'show_admin_column'  => true,
                'show_in_nav_menus'  => false,
                'show_in_rest'       => true,
                'query_var'          => false,
                'rewrite'            => false,
            ]
        );
    }

    /**
     * Registra la taxonomía no jerárquica pwp_audio_tag (Etiquetas libres).
     */
    private function registerAudioTag(): void
    {
        $labels = [
            'name'                       => _x('Etiquetas de audio', 'taxonomy general name', 'podcastwp'),
            'singular_name'              => _x('Etiqueta de audio', 'taxonomy singular name', 'podcastwp'),
            'search_items'               => __('Buscar etiquetas', 'podcastwp'),
            'popular_items'              => __('Etiquetas populares', 'podcastwp'),
            'all_items'                  => __('Todas las etiquetas', 'podcastwp'),
            'edit_item'                  => __('Editar etiqueta', 'podcastwp'),
            'update_item'                => __('Actualizar etiqueta', 'podcastwp'),
            'add_new_item'               => __('Añadir nueva etiqueta', 'podcastwp'),
            'new_item_name'              => __('Nombre de la nueva etiqueta', 'podcastwp'),
            'separate_items_with_commas' => __('Separa las etiquetas con comas', 'podcastwp'),
            'add_or_remove_items'        => __('Añadir o quitar etiquetas', 'podcastwp'),
            'choose_from_most_used'      => __('Elegir entre las más usadas', 'podcastwp'),
            'not_found'                  => __('No se encontraron etiquetas.', 'podcastwp'),
            'menu_name'                  => __('Etiquetas', 'podcastwp'),
        ];

        register_taxonomy(
            self::TAX_TAG,
            [AudioPostType::POST_TYPE],
            [
                'hierarchical'       => false,
                'labels'             => $labels,
                'public'             => false,
                'publicly_queryable' => false,
                'show_ui'            => true,
                'show_admin_column'  => false,
                'show_in_nav_menus'  => false,
                'show_in_rest'       => true,
                'query_var'          => false,
                'rewrite'            => false,
            ]
        );
    }
}
