<?php
/**
 * Shortcode [podcastwp] y renderizado automático en vista individual de pwp_audio.
 *
 * Atributos soportados:
 * tipo, campana, vista, limite, orden, id, tema
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\PlaylistPostType;

defined('ABSPATH') || exit;

/**
 * Registra el shortcode [podcastwp] y el filtro para entradas individuales pwp_audio.
 */
final class Shortcode
{
    public const TAG = 'podcastwp';

    /**
     * Registra el shortcode y el filtro de contenido individual.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerShortcode', 10, 0);
        $loader->addFilter('the_content', $this, 'appendSingleAudioPlayer', 15, 1);
    }

    /**
     * Registra [podcastwp] en WordPress.
     */
    public function registerShortcode(): void
    {
        add_shortcode(self::TAG, [$this, 'handleShortcode']);
    }

    /**
     * Callback del shortcode [podcastwp].
     *
     * @param array<string, mixed>|string $atts Atributos pasados en el shortcode.
     */
    public function handleShortcode(array|string $atts = []): string
    {
        $atts = is_array($atts) ? $atts : [];

        $merged = shortcode_atts(
            [
                'tipo'     => '',
                'campana'  => '',
                'vista'    => '',
                'limite'   => '',
                'orden'    => 'date_desc',
                'id'       => 0,
                'playlist' => 0,
                'tema'     => '',
            ],
            $atts,
            self::TAG
        );

        // Filtrar vacíos para que PlayerRenderer aplique los valores por defecto de Ajustes.
        $filtered = array_filter(
            $merged,
            static fn (mixed $v): bool => $v !== '' && $v !== 0 && $v !== '0'
        );

        return PlayerRenderer::render($filtered);
    }

    /**
     * Muestra automáticamente el reproductor en la página individual de un pwp_audio o pwp_playlist.
     */
    public function appendSingleAudioPlayer(string $content): string
    {
        if (!in_the_loop() || !is_main_query() || has_shortcode($content, self::TAG)) {
            return $content;
        }

        $post_id = (int) get_the_ID();
        if ($post_id <= 0) {
            return $content;
        }

        if (is_singular(AudioPostType::POST_TYPE)) {
            return PlayerRenderer::render(['id' => $post_id]) . $content;
        }

        if (is_singular(PlaylistPostType::POST_TYPE)) {
            return PlayerRenderer::render(['playlist' => $post_id, 'vista' => 'compact']) . $content;
        }

        return $content;
    }
}
