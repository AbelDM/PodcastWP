<?php
/**
 * Sistema nativo de actualizaciones automáticas desde GitHub (wp-plugins-updates).
 *
 * Utiliza wp_remote_get(), transients y filtros nativos de WordPress sin librerías externas.
 *
 * @package PodcastWP\Updater
 */

declare(strict_types=1);

namespace PodcastWP\Updater;

use PodcastWP\Core\Loader;
use PodcastWP\Security\NonceGuard;

defined('ABSPATH') || exit;

/**
 * Conecta PodcastWP al manifiesto JSON alojado en AbelDM/wp-plugins-updates.
 */
final class GitHubUpdater
{
    private const TRANSIENT_KEY = 'pwp_github_update_info';
    private const CACHE_TTL     = 12 * HOUR_IN_SECONDS;
    private const PLUGIN_SLUG   = 'podcastwp';
    private const MANIFEST_URL  = 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/podcastwp/info.json';

    /**
     * Registra los filtros nativos de actualización de WordPress.
     */
    public function register(Loader $loader): void
    {
        $loader->addFilter('pre_set_site_transient_update_plugins', $this, 'checkForUpdate', 10, 1);
        $loader->addFilter('plugins_api', $this, 'pluginInfoPopup', 20, 3);
        $loader->addFilter('upgrader_post_install', $this, 'normalizeInstalledDirectory', 10, 3);
        $loader->addAction('upgrader_process_complete', $this, 'purgeCacheOnUpgrade', 10, 2);
        $loader->addFilter('plugin_action_links_' . PWP_PLUGIN_BASENAME, $this, 'addActionUpdateLink', 15, 1);
        $loader->addFilter('plugin_row_meta', $this, 'addCheckUpdateLink', 10, 2);
        $loader->addAction('admin_init', $this, 'handleManualUpdateCheck', 10, 0);
        $loader->addAction('admin_notices', $this, 'renderUpdateCheckNotice', 10, 0);
    }

    /**
     * Inyecta información de nueva versión en el transient de actualizaciones de WordPress.
     *
     * @param mixed $transient Objeto transient de update_plugins.
     * @return mixed
     */
    public function checkForUpdate(mixed $transient): mixed
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return $transient;
        }

        $remote = $this->fetchRemoteManifest();
        if ($remote === null) {
            return $transient;
        }

        $remote_version = (string) ($remote['version'] ?? '');
        $requires_php   = (string) ($remote['requires_php'] ?? PWP_MIN_PHP_VERSION);
        $requires_wp    = (string) ($remote['requires'] ?? PWP_MIN_WP_VERSION);
        $download_url   = (string) ($remote['download_url'] ?? '');

        global $wp_version;

        $is_newer = $remote_version !== '' && version_compare(PWP_VERSION, $remote_version, '<');
        $php_ok   = version_compare(PHP_VERSION, $requires_php, '>=');
        $wp_ok    = !isset($wp_version) || version_compare((string) $wp_version, $requires_wp, '>=');

        if ($is_newer && $php_ok && $wp_ok && $download_url !== '') {
            $update               = new \stdClass();
            $update->id           = 'https://github.com/AbelDM/PodcastWP';
            $update->slug         = self::PLUGIN_SLUG;
            $update->plugin       = PWP_PLUGIN_BASENAME;
            $update->new_version  = $remote_version;
            $update->url          = (string) ($remote['homepage'] ?? 'https://github.com/AbelDM/PodcastWP');
            $update->package      = esc_url_raw($download_url);
            $update->tested       = (string) ($remote['tested'] ?? '');
            $update->requires_php = $requires_php;
            $update->requires     = $requires_wp;

            if (!empty($remote['icons']) && is_array($remote['icons'])) {
                $update->icons = $remote['icons'];
            }

            $transient->response[PWP_PLUGIN_BASENAME] = $update;
        } else {
            $no_update              = new \stdClass();
            $no_update->slug        = self::PLUGIN_SLUG;
            $no_update->plugin      = PWP_PLUGIN_BASENAME;
            $no_update->new_version = PWP_VERSION;
            $no_update->url         = 'https://github.com/AbelDM/PodcastWP';
            $no_update->package     = '';

            $transient->no_update[PWP_PLUGIN_BASENAME] = $no_update;
        }

        return $transient;
    }

    /**
     * Provee los detalles para el modal "Ver detalles de la versión" en wp-admin/plugins.php.
     *
     * @param mixed  $result Resultado previo.
     * @param string $action Acción solicitada.
     * @param object $args   Argumentos de plugins_api.
     * @return mixed
     */
    public function pluginInfoPopup(mixed $result, string $action, object $args): mixed
    {
        if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== self::PLUGIN_SLUG) {
            return $result;
        }

        $remote = $this->fetchRemoteManifest();
        if ($remote === null) {
            return $result;
        }

        $info                = new \stdClass();
        $info->name          = (string) ($remote['name'] ?? 'PodcastWP');
        $info->slug          = self::PLUGIN_SLUG;
        $info->version       = (string) ($remote['version'] ?? PWP_VERSION);
        $raw_author          = (string) ($remote['author'] ?? PWP_AUTHOR_NAME);
        $info->author        = str_contains($raw_author, '<a')
            ? wp_kses_post($raw_author)
            : '<a href="' . esc_url(PWP_AUTHOR_WHATSAPP_URL) . '">' . esc_html($raw_author) . '</a>';
        $info->homepage      = (string) ($remote['homepage'] ?? 'https://github.com/AbelDM/PodcastWP');
        $info->requires      = (string) ($remote['requires'] ?? PWP_MIN_WP_VERSION);
        $info->tested        = (string) ($remote['tested'] ?? '');
        $info->requires_php  = (string) ($remote['requires_php'] ?? PWP_MIN_PHP_VERSION);
        $info->last_updated  = (string) ($remote['last_updated'] ?? '');
        $info->download_link = (string) ($remote['download_url'] ?? '');
        $info->sections      = [
            'description'  => wp_kses_post((string) ($remote['sections']['description'] ?? '')),
            'installation' => wp_kses_post((string) ($remote['sections']['installation'] ?? '')),
            'changelog'    => wp_kses_post((string) ($remote['sections']['changelog'] ?? '')),
        ];

        if (!empty($remote['banners']) && is_array($remote['banners'])) {
            $info->banners = $remote['banners'];
        }

        return $info;
    }

    /**
     * Garantiza que la carpeta instalada mantenga el slug exacto podcastwp/ tras descomprimir el ZIP de GitHub.
     *
     * @param bool|mixed           $response   Resultado de la instalación.
     * @param array<string, mixed> $hook_extra Metadatos del paquete.
     * @param array<string, mixed> $result     Rutas de destino.
     * @return array<string, mixed>
     */
    public function normalizeInstalledDirectory(mixed $response, array $hook_extra, array $result): array
    {
        if (empty($hook_extra['plugin']) || $hook_extra['plugin'] !== PWP_PLUGIN_BASENAME) {
            return $result;
        }

        global $wp_filesystem;

        $proper_destination = trailingslashit(WP_PLUGIN_DIR) . self::PLUGIN_SLUG;
        if (
            isset($result['destination'])
            && is_string($result['destination'])
            && rtrim($result['destination'], '/\\') !== rtrim($proper_destination, '/\\')
            && $wp_filesystem
        ) {
            $wp_filesystem->move($result['destination'], $proper_destination, true);
            $result['destination'] = $proper_destination;
        }

        if (is_plugin_active(PWP_PLUGIN_BASENAME)) {
            activate_plugin(PWP_PLUGIN_BASENAME);
        }

        return $result;
    }

    /**
     * Limpia la caché de actualización cuando el plugin es actualizado.
     *
     * @param object               $upgrader Instancia de WP_Upgrader.
     * @param array<string, mixed> $options  Opciones de actualización.
     */
    public function purgeCacheOnUpgrade(object $upgrader, array $options): void
    {
        unset($upgrader);

        if (($options['action'] ?? '') === 'update' && ($options['type'] ?? '') === 'plugin') {
            delete_transient(self::TRANSIENT_KEY);
            update_option('pwp_flush_rewrites_needed', '1', false);
        }
    }

    /**
     * Devuelve la URL firmada con nonce para ejecutar "Buscar actualizaciones".
     */
    public static function getManualCheckUrl(?string $redirect_to = null): string
    {
        $args = ['pwp_force_update_check' => '1'];
        if ($redirect_to !== null && $redirect_to !== '') {
            $args['pwp_redirect'] = rawurlencode($redirect_to);
        }

        return wp_nonce_url(
            add_query_arg($args, admin_url('plugins.php')),
            'pwp_force_update_check'
        );
    }

    /**
     * Agrega "Buscar actualizaciones" en los enlaces de acción principales de la lista de plugins.
     *
     * @param array<int, string> $links Enlaces actuales.
     * @return array<int, string>
     */
    public function addActionUpdateLink(array $links): array
    {
        if (!NonceGuard::canManageOptions()) {
            return $links;
        }

        $links[] = '<a href="' . esc_url(self::getManualCheckUrl()) . '">' . esc_html__('Buscar actualizaciones', 'podcastwp') . '</a>';

        return $links;
    }

    /**
     * Agrega enlace "Buscar actualizaciones" en los metadatos de la fila del plugin.
     *
     * @param array<int, string> $links Enlaces actuales.
     * @param string             $file  Archivo del plugin.
     * @return array<int, string>
     */
    public function addCheckUpdateLink(array $links, string $file): array
    {
        if ($file !== PWP_PLUGIN_BASENAME || !NonceGuard::canManageOptions()) {
            return $links;
        }

        $links[] = '<a href="' . esc_url(self::getManualCheckUrl()) . '">' . esc_html__('Buscar actualizaciones', 'podcastwp') . '</a>';

        return $links;
    }

    /**
     * Procesa la comprobación manual de actualizaciones y prepara un aviso claro de estado.
     */
    public function handleManualUpdateCheck(): void
    {
        if (empty($_GET['pwp_force_update_check']) || !NonceGuard::canManageOptions()) {
            return;
        }

        if (!NonceGuard::verifyGet('pwp_force_update_check', '_wpnonce')) {
            return;
        }

        delete_transient(self::TRANSIENT_KEY);
        delete_site_transient('update_plugins');

        $remote = $this->fetchRemoteManifest();
        wp_update_plugins();

        if ($remote === null) {
            $notice = [
                'type'    => 'error',
                'message' => __('No se pudo conectar con GitHub para buscar actualizaciones de PodcastWP. Intenta de nuevo en unos minutos.', 'podcastwp'),
            ];
        } else {
            $remote_version = (string) ($remote['version'] ?? '');
            if ($remote_version !== '' && version_compare(PWP_VERSION, $remote_version, '<')) {
                $notice = [
                    'type'    => 'warning',
                    'message' => sprintf(
                        /* translators: 1: nueva versión, 2: versión actual */
                        __('¡Hay una nueva versión disponible de PodcastWP (v%1$s)! Actualmente tienes instalada la v%2$s. Puedes actualizar desde Plugins.', 'podcastwp'),
                        $remote_version,
                        PWP_VERSION
                    ),
                ];
            } else {
                $notice = [
                    'type'    => 'success',
                    'message' => sprintf(
                        /* translators: %s: versión actual */
                        __('PodcastWP está actualizado (v%s). No hay nuevas versiones disponibles.', 'podcastwp'),
                        PWP_VERSION
                    ),
                ];
            }
        }

        set_transient('pwp_update_check_notice_' . get_current_user_id(), $notice, 60);

        $redirect = admin_url('plugins.php');
        if (!empty($_GET['pwp_redirect'])) {
            $candidate = esc_url_raw(rawurldecode((string) wp_unslash($_GET['pwp_redirect'])));
            if ($candidate !== '' && str_starts_with($candidate, admin_url())) {
                $redirect = $candidate;
            }
        }

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Muestra el resultado de la comprobación manual de actualizaciones en wp-admin.
     */
    public function renderUpdateCheckNotice(): void
    {
        if (!NonceGuard::canManageOptions()) {
            return;
        }

        $key    = 'pwp_update_check_notice_' . get_current_user_id();
        $notice = get_transient($key);

        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }

        delete_transient($key);

        $type  = (string) ($notice['type'] ?? 'info');
        $class = match ($type) {
            'error'   => 'notice-error',
            'warning' => 'notice-warning',
            default   => 'notice-success',
        };

        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p><strong>PodcastWP:</strong> ' .
            esc_html((string) $notice['message']) .
            '</p></div>';
    }

    /**
     * Obtiene y cachea el manifiesto JSON desde GitHub mediante wp_remote_get().
     *
     * @return array<string, mixed>|null
     */
    private function fetchRemoteManifest(): ?array
    {
        $cached = get_transient(self::TRANSIENT_KEY);
        if (is_array($cached)) {
            return $cached;
        }
        if ($cached === 'error') {
            return null;
        }

        $url = (string) apply_filters('pwp_update_manifest_url', self::MANIFEST_URL);

        $response = wp_remote_get(
            $url,
            [
                'timeout' => 10,
                'headers' => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'PodcastWP/' . PWP_VERSION . '; ' . home_url('/'),
                ],
            ]
        );

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_transient(self::TRANSIENT_KEY, 'error', HOUR_IN_SECONDS);
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!is_array($data) || empty($data['version']) || empty($data['download_url'])) {
            set_transient(self::TRANSIENT_KEY, 'error', HOUR_IN_SECONDS);
            return null;
        }

        set_transient(self::TRANSIENT_KEY, $data, self::CACHE_TTL);

        return $data;
    }
}
