<?php
/**
 * Plugin Name:       PodcastWP
 * Plugin URI:        https://github.com/AbelDM/PodcastWP
 * Description:       Reproductor profesional estilo Spotify para Podcasts, Música, Audiolibros y Campañas con soporte para Biblioteca de Medios y Google Drive, Waveform local, Letras, Analítica y Feed RSS.
 * Version:           1.11.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715?text=Hola%20Abel,%20necesito%20soporte%20con%20el%20plugin%20PodcastWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       podcastwp
 * Domain Path:       /languages
 *
 * @package PodcastWP
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Constantes principales del plugin.
 */
define('PWP_VERSION', '1.11.0');
define('PWP_DB_VERSION', '1.0.0');
define('PWP_MIN_PHP_VERSION', '8.2');
define('PWP_MIN_WP_VERSION', '6.0');
define('PWP_PLUGIN_FILE', __FILE__);
define('PWP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('PWP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PWP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PWP_TEXT_DOMAIN', 'podcastwp');
define('PWP_AUTHOR_NAME', 'Abel Daza');
define('PWP_AUTHOR_WHATSAPP_NUMBER', '+51 994447715');
define(
    'PWP_AUTHOR_WHATSAPP_URL',
    'https://wa.me/51994447715?text=Hola%20Abel,%20necesito%20soporte%20con%20el%20plugin%20PodcastWP'
);

/**
 * Verifica requisitos mínimos de PHP y WordPress antes de cargar el plugin.
 *
 * @return bool
 */
function pwp_check_requirements(): bool
{
    global $wp_version;

    $php_ok = version_compare(PHP_VERSION, PWP_MIN_PHP_VERSION, '>=');
    $wp_ok  = isset($wp_version) && version_compare((string) $wp_version, PWP_MIN_WP_VERSION, '>=');

    if ($php_ok && $wp_ok) {
        return true;
    }

    add_action(
        'admin_notices',
        static function () use ($php_ok, $wp_ok, $wp_version): void {
            if (!current_user_can('activate_plugins')) {
                return;
            }

            $messages = [];

            if (!$php_ok) {
                $messages[] = sprintf(
                    /* translators: 1: versión mínima de PHP, 2: versión actual de PHP */
                    esc_html__('PodcastWP requiere PHP %1$s o superior. Tu servidor ejecuta PHP %2$s.', 'podcastwp'),
                    PWP_MIN_PHP_VERSION,
                    PHP_VERSION
                );
            }

            if (!$wp_ok) {
                $messages[] = sprintf(
                    /* translators: 1: versión mínima de WordPress, 2: versión actual de WordPress */
                    esc_html__('PodcastWP requiere WordPress %1$s o superior. Tu sitio ejecuta WordPress %2$s.', 'podcastwp'),
                    PWP_MIN_WP_VERSION,
                    (string) ($wp_version ?? 'desconocida')
                );
            }

            echo '<div class="notice notice-error"><p><strong>PodcastWP:</strong> ' .
                implode(' ', $messages) .
                '</p></div>';
        }
    );

    return false;
}

if (!pwp_check_requirements()) {
    return;
}

/**
 * Autoloader PSR-4 nativo sin Composer para el namespace PodcastWP\.
 */
spl_autoload_register(
    static function (string $class): void {
        $prefix = 'PodcastWP\\';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative_class = substr($class, strlen($prefix));
        $file           = PWP_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR
            . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';

        if (is_readable($file)) {
            require_once $file;
        }
    }
);

/**
 * Hooks de activación y desactivación.
 */
register_activation_hook(
    PWP_PLUGIN_FILE,
    static function (bool $network_wide = false): void {
        \PodcastWP\Core\Activator::activate($network_wide);
    }
);

register_deactivation_hook(
    PWP_PLUGIN_FILE,
    static function (bool $network_wide = false): void {
        \PodcastWP\Core\Deactivator::deactivate($network_wide);
    }
);

/**
 * Devuelve la instancia única del plugin.
 *
 * @return \PodcastWP\Core\Plugin
 */
function pwp_plugin(): \PodcastWP\Core\Plugin
{
    return \PodcastWP\Core\Plugin::getInstance();
}

/**
 * Arranca PodcastWP cuando los plugins han sido cargados.
 */
add_action(
    'plugins_loaded',
    static function (): void {
        pwp_plugin()->boot();
    },
    10
);
