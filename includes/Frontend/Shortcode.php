<?php
/**
 * Shortcode [podcastwp] — único punto de renderizado para no afectar al tema instalado.
 *
 * Atributos soportados:
 * tipo, campana, vista, limite, orden, id, playlist, tema
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;

defined('ABSPATH') || exit;

/**
 * Registra el shortcode [podcastwp] sin modificar plantillas ni filtros the_content del tema.
 */
final class Shortcode
{
    public const TAG = 'podcastwp';

    /**
     * Registra el shortcode en init.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerShortcode', 10, 0);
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
                'columnas' => '',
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
}
