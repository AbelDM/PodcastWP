<?php
/**
 * Registro y carga condicional de CSS/JS del reproductor Frontend de PodcastWP.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\Security\NonceGuard;

defined('ABSPATH') || exit;

/**
 * Carga assets del reproductor únicamente cuando se renderiza un shortcode, bloque o single pwp_audio.
 */
final class Assets
{
    private static bool $enqueued = false;

    /**
     * Registra los scripts y estilos en WordPress sin encolarlos aún.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('wp_enqueue_scripts', $this, 'registerAssets', 10, 0);
    }

    /**
     * Registra hojas de estilo y scripts ES6+ del reproductor.
     */
    public function registerAssets(): void
    {
        wp_register_style(
            'pwp-player-spotify',
            PWP_PLUGIN_URL . 'assets/css/player-spotify.css',
            [],
            PWP_VERSION
        );

        wp_register_script(
            'pwp-waveform',
            PWP_PLUGIN_URL . 'assets/js/waveform.js',
            [],
            PWP_VERSION,
            true
        );

        wp_register_script(
            'pwp-share',
            PWP_PLUGIN_URL . 'assets/js/share.js',
            [],
            PWP_VERSION,
            true
        );

        wp_register_script(
            'pwp-player-spotify',
            PWP_PLUGIN_URL . 'assets/js/player-spotify.js',
            ['pwp-waveform', 'pwp-share'],
            PWP_VERSION,
            true
        );
    }

    /**
     * Encola los assets del reproductor e inyecta variables CSS y configuración JS.
     */
    public static function enqueue(): void
    {
        if (self::$enqueued) {
            return;
        }

        self::$enqueued = true;

        if (!wp_style_is('pwp-player-spotify', 'registered')) {
            (new self())->registerAssets();
        }

        $settings   = Plugin::getSettings();
        $appearance = $settings['appearance'];
        $general    = $settings['general'];
        $player     = $settings['player'];

        wp_enqueue_style('pwp-player-spotify');
        wp_add_inline_style('pwp-player-spotify', self::buildDynamicCss($appearance));

        wp_enqueue_script('pwp-waveform');
        wp_enqueue_script('pwp-share');
        wp_enqueue_script('pwp-player-spotify');

        wp_localize_script(
            'pwp-player-spotify',
            'pwpFrontendConfig',
            [
                'ajaxUrl'         => admin_url('admin-ajax.php'),
                'nonce'           => NonceGuard::create(NonceGuard::ACTION_AJAX_PUBLIC),
                'stickyEnabled'   => !empty($general['sticky_player']),
                'waveformEnabled' => !empty($player['enable_waveform']),
                'autoplayNext'    => !empty($player['autoplay_next']),
                'speeds'          => array_values((array) ($player['speeds'] ?? ['0.75', '1', '1.25', '1.5', '2'])),
                'shareNetworks'   => (array) ($general['share_networks'] ?? []),
                'texts'           => [
                    'play'          => (string) ($general['text_play'] ?? 'Reproducir'),
                    'pause'         => (string) ($general['text_pause'] ?? 'Pausar'),
                    'download'      => (string) ($general['text_download'] ?? 'Descargar'),
                    'share'         => (string) ($general['text_share'] ?? 'Compartir'),
                    'details'       => (string) ($general['text_details'] ?? 'Detalles'),
                    'lyrics'        => (string) ($general['text_lyrics'] ?? 'Letra / Transcripción'),
                    'noResults'     => (string) ($general['text_no_results'] ?? 'No se encontraron audios.'),
                    'copied'        => (string) ($general['text_copied'] ?? 'Enlace copiado al portapapeles'),
                    'copyLink'      => __('Copiar enlace', 'podcastwp'),
                    'nativeShare'   => __('Más opciones...', 'podcastwp'),
                    'driveFallback' => __('Reproduciendo mediante vista previa segura de Google Drive.', 'podcastwp'),
                    'noLyrics'      => __('No hay letra ni transcripción disponible para este audio.', 'podcastwp'),
                    'loading'       => __('Cargando audios...', 'podcastwp'),
                ],
            ]
        );
    }

    /**
     * Construye las variables CSS personalizadas y el CSS extra del usuario.
     *
     * @param array<string, mixed> $a Ajustes de apariencia.
     */
    private static function buildDynamicCss(array $a): string
    {
        $primary      = (string) ($a['primary_color'] ?? '#1DB954');
        $bg           = (string) ($a['bg_color'] ?? '#F6F7F9');
        $card         = (string) ($a['card_color'] ?? '#FFFFFF');
        $text         = (string) ($a['text_primary'] ?? '#141414');
        $secondary    = (string) ($a['text_secondary'] ?? '#5C626A');
        $title_size   = (int) ($a['title_size'] ?? 16);
        $title_color  = (string) ($a['title_color'] ?? $text);
        $title_weight = (string) ($a['title_weight'] ?? '700');
        $radius       = (int) ($a['border_radius'] ?? 12);
        $custom       = trim((string) ($a['custom_css'] ?? ''));

        $css = sprintf(
            ".pwp-app, .pwp-drawer, .pwp-sticky {\n  --pwp-primary: %s;\n  --pwp-bg: %s;\n  --pwp-card: %s;\n  --pwp-text: %s;\n  --pwp-text-secondary: %s;\n  --pwp-title-size: %dpx;\n  --pwp-title-color: %s;\n  --pwp-title-weight: %s;\n  --pwp-radius: %dpx;\n}\n",
            $primary,
            $bg,
            $card,
            $text,
            $secondary,
            $title_size,
            $title_color,
            $title_weight,
            $radius
        );

        if ($custom !== '') {
            $css .= "\n" . $custom . "\n";
        }

        return $css;
    }
}
