<?php
/**
 * Bloque de Gutenberg dinámico para insertar el reproductor PodcastWP.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;

defined('ABSPATH') || exit;

/**
 * Registra el bloque podcastwp/player con renderizado en servidor.
 */
final class Block
{
    public const BLOCK_NAME = 'podcastwp/player';

    /**
     * Registra el bloque en init.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerBlock', 12, 0);
    }

    /**
     * Registra el script del editor y el tipo de bloque en WordPress.
     */
    public function registerBlock(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'pwp-block-editor',
            PWP_PLUGIN_URL . 'assets/js/block.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render'],
            PWP_VERSION,
            true
        );

        register_block_type(
            self::BLOCK_NAME,
            [
                'api_version'     => 2,
                'editor_script'   => 'pwp-block-editor',
                'render_callback' => [$this, 'renderBlock'],
                'attributes'      => [
                    'tipo'    => ['type' => 'string', 'default' => ''],
                    'campana' => ['type' => 'string', 'default' => ''],
                    'vista'    => ['type' => 'string', 'default' => 'grid'],
                    'columnas' => ['type' => 'number', 'default' => 3],
                    'limite'   => ['type' => 'number', 'default' => 12],
                    'orden'    => ['type' => 'string', 'default' => 'date_desc'],
                    'id'       => ['type' => 'number', 'default' => 0],
                    'playlist' => ['type' => 'number', 'default' => 0],
                    'tema'     => ['type' => 'string', 'default' => 'light'],
                ],
            ]
        );
    }

    /**
     * Renderiza el bloque en el frontend y en la vista previa del editor.
     *
     * @param array<string, mixed> $attributes Atributos del bloque.
     */
    public function renderBlock(array $attributes): string
    {
        return PlayerRenderer::render($attributes);
    }
}
