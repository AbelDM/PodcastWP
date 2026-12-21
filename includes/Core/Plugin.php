<?php
/**
 * Clase orquestadora principal de PodcastWP.
 *
 * @package PodcastWP\Core
 */

declare(strict_types=1);

namespace PodcastWP\Core;

use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;
use PodcastWP\Security\MimeGuard;

defined('ABSPATH') || exit;

/**
 * Singleton principal que coordina todos los módulos del plugin.
 */
final class Plugin
{
    private static ?self $instance = null;

    private Loader $loader;

    private bool $booted = false;

    /**
     * Constructor privado (patrón Singleton).
     */
    private function __construct()
    {
        $this->loader = new Loader();
    }

    /**
     * Evita la clonación del singleton.
     */
    private function __clone()
    {
    }

    /**
     * Evita la deserialización del singleton.
     */
    public function __wakeup(): void
    {
        throw new \LogicException('No se permite deserializar la instancia de PodcastWP.');
    }

    /**
     * Retorna la instancia única de PodcastWP.
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Inicializa todos los módulos del plugin y ejecuta los hooks.
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        $this->loader->addAction('init', $this, 'loadTextDomain', 1);
        $this->loader->addAction('init', $this, 'maybeUpgradePlugin', 99);
        $this->loader->addAction('wp_initialize_site', $this, 'onNewMultisiteBlog', 10, 1);

        $this->registerCoreModules();
        $this->registerOptionalPhaseModules();

        $this->loader->run();
    }

    /**
     * Devuelve el gestor de hooks.
     */
    public function getLoader(): Loader
    {
        return $this->loader;
    }

    /**
     * Carga el dominio de traducciones del plugin.
     */
    public function loadTextDomain(): void
    {
        load_plugin_textdomain(
            PWP_TEXT_DOMAIN,
            false,
            dirname(PWP_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Ejecuta actualizaciones de esquema DB y limpia reglas de enlaces permanentes (rewrite_rules)
     * cuando el plugin se actualiza de versión, eliminando cualquier ruta residual como /audios/.
     */
    public function maybeUpgradePlugin(): void
    {
        $installed_db      = (string) get_option('pwp_db_version', '');
        $installed_version = (string) get_option('pwp_version', '');
        $needs_flush       = get_option('pwp_flush_rewrites_needed', '') === '1';

        if ($installed_db !== PWP_DB_VERSION) {
            Activator::createAnalyticsTable();
            update_option('pwp_db_version', PWP_DB_VERSION, false);
            $needs_flush = true;
        }

        if ($installed_version !== PWP_VERSION) {
            // Migrar instalaciones previas que tenían el tema dark por defecto de v1.0-1.2 al nuevo modo light.
            if ($installed_version !== '' && version_compare($installed_version, '1.3.0', '<')) {
                $saved = get_option('pwp_settings', []);
                if (
                    is_array($saved)
                    && isset($saved['appearance'])
                    && is_array($saved['appearance'])
                    && ($saved['appearance']['theme_mode'] ?? '') === 'dark'
                    && strtoupper((string) ($saved['appearance']['bg_color'] ?? '')) === '#121212'
                ) {
                    $saved['appearance']['theme_mode']     = 'light';
                    $saved['appearance']['bg_color']       = '#F6F7F9';
                    $saved['appearance']['card_color']     = '#FFFFFF';
                    $saved['appearance']['text_primary']   = '#141414';
                    $saved['appearance']['text_secondary'] = '#5C626A';
                    update_option('pwp_settings', $saved, false);
                }
            }

            update_option('pwp_version', PWP_VERSION, false);
            $needs_flush = true;
        }

        if ($needs_flush) {
            delete_option('pwp_flush_rewrites_needed');
            flush_rewrite_rules(false);
        }
    }

    /**
     * Inicializa tabla y taxonomías al crear un nuevo sub-sitio en Multisite.
     *
     * @param \WP_Site $new_site Objeto del nuevo sitio.
     */
    public function onNewMultisiteBlog(\WP_Site $new_site): void
    {
        if (!function_exists('is_plugin_active_for_network') || !is_plugin_active_for_network(PWP_PLUGIN_BASENAME)) {
            return;
        }

        switch_to_blog((int) $new_site->blog_id);
        Activator::activate(false);
        restore_current_blog();
    }

    /**
     * Devuelve las opciones actuales combinadas con los valores por defecto.
     *
     * @return array<string, mixed>
     */
    public static function getSettings(): array
    {
        $saved    = get_option('pwp_settings', []);
        $defaults = self::getDefaultSettings();

        if (!is_array($saved)) {
            return $defaults;
        }

        foreach ($defaults as $section => $values) {
            if (!isset($saved[$section]) || !is_array($saved[$section])) {
                $saved[$section] = $values;
                continue;
            }

            $saved[$section] = array_merge($values, $saved[$section]);
        }

        return $saved;
    }

    /**
     * Estructura completa de ajustes por defecto de PodcastWP.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getDefaultSettings(): array
    {
        return [
            'general' => [
                'default_view'        => 'grid', // grid | list | compact
                'grid_columns'        => 3,
                'per_page'            => 12,
                'sticky_player'       => true,
                'show_filter_types'    => true,
                'show_filter_campaign' => true,
                'show_filter_search'   => true,
                'show_view_switcher'   => true,
                'text_play'           => 'Reproducir',
                'text_pause'          => 'Pausar',
                'text_download'       => 'Descargar',
                'text_share'          => 'Compartir',
                'text_details'        => 'Detalles',
                'text_lyrics'         => 'Letra / Transcripción',
                'text_search'         => 'Buscar audios, autores o campañas...',
                'text_all_filter'     => 'Todos',
                'text_no_results'     => 'No se encontraron audios que coincidan con tu búsqueda.',
                'text_copied'         => 'Enlace copiado al portapapeles',
                'share_networks'      => [
                    'copy'     => true,
                    'whatsapp' => true,
                    'facebook' => true,
                    'x'        => true,
                    'linkedin' => true,
                    'telegram' => true,
                ],
            ],
            'appearance' => [
                'theme_mode'      => 'light', // light | dark | auto
                'primary_color'   => '#1DB954',
                'bg_color'        => '#F6F7F9',
                'card_color'      => '#FFFFFF',
                'text_primary'    => '#141414',
                'text_secondary'  => '#5C626A',
                'title_size'      => 16,
                'title_color'     => '#141414',
                'title_weight'    => '700',
                'border_radius'   => 12,
                'custom_css'      => '',
            ],
            'player' => [
                'enable_waveform'    => true,
                'allow_download'     => true,
                'autoplay_next'      => true,
                'show_counters'      => true,
                'show_new_badge'     => true,
                'new_badge_days'     => 14,
                'new_badge_text'     => 'NUEVO',
                'speeds'             => ['0.75', '1', '1.25', '1.5', '2'],
                'show_author'        => true,
                'show_year'          => true,
                'show_production'    => true,
                'show_realization'   => true,
                'show_campaign'      => true,
                'show_episode'       => true,
                'show_duration'      => true,
                'show_format'        => false,
                'show_custom_fields' => true,
                'show_lyrics'        => true,
            ],
            'playlist' => [
                'show_cover'         => true,
                'show_badge'         => false,
                'show_filters'       => true,
                'show_sort'          => true,
                'show_view_switcher' => true,
                'toolbar_position'   => 'hero', // hero | below
                'default_view'       => 'grid',
                'per_page'           => 12,
                'order_mode'         => 'manual',
                'hero_bg'            => '#FFFFFF',
                'hero_accent'        => '#1DB954',
                'title_size'         => 24,
                'title_weight'       => '800',
                'title_color'        => '#141414',
                'desc_size'          => 14,
                'desc_weight'        => '400',
                'desc_color'         => '#5C626A',
                'play_btn_text'      => 'Reproducir todo',
                'play_btn_bg'        => '#1DB954',
                'play_btn_color'     => '#08120B',
                'play_btn_size'      => 13,
                'play_btn_weight'    => '800',
            ],
            'security' => [
                'allowed_formats'    => ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac', 'opus'],
                'anti_hotlink'       => false,
                'clean_on_uninstall' => false,
                'enable_schema'      => true,
                'enable_rss'         => true,
                'rss_slug'           => 'podcastwp-feed',
                'rss_title'          => '',
                'rss_description'    => '',
                'rss_author'         => PWP_AUTHOR_NAME,
            ],
        ];
    }

    /**
     * Registra los módulos base implementados en la Fase 1.
     */
    private function registerCoreModules(): void
    {
        $post_type = new AudioPostType();
        $post_type->register($this->loader);

        if (class_exists('PodcastWP\\PostTypes\\PlaylistPostType')) {
            (new \PodcastWP\PostTypes\PlaylistPostType())->register($this->loader);
        }

        $taxonomies = new AudioTaxonomies();
        $taxonomies->register($this->loader);

        $mime_guard = new MimeGuard();
        $mime_guard->register($this->loader);
    }

    /**
     * Registra automáticamente módulos de fases posteriores a medida que existan.
     */
    private function registerOptionalPhaseModules(): void
    {
        $modules = [
            // Fase 2: Metaboxes y Campos Dinámicos.
            'PodcastWP\\MetaBoxes\\AudioMetaBox',
            'PodcastWP\\MetaBoxes\\PlaylistMetaBox',
            'PodcastWP\\MetaBoxes\\CustomFieldsManager',
            // Fase 3: Admin (Ajustes, Autor, Import/Export).
            'PodcastWP\\Admin\\SettingsPage',
            'PodcastWP\\Admin\\AuthorPage',
            'PodcastWP\\Admin\\ImportExport',
            // Fase 4: Frontend y AJAX.
            'PodcastWP\\Frontend\\Assets',
            'PodcastWP\\Frontend\\Shortcode',
            'PodcastWP\\Frontend\\Block',
            'PodcastWP\\Ajax\\AudioAjaxController',
            'PodcastWP\\Ajax\\DownloadController',
            'PodcastWP\\Ajax\\StreamController',
            // Fase 5: Analítica, SEO, RSS y Actualizador GitHub.
            'PodcastWP\\Admin\\AnalyticsPage',
            'PodcastWP\\Frontend\\SchemaSEO',
            'PodcastWP\\Frontend\\RssFeed',
            'PodcastWP\\Updater\\GitHubUpdater',
        ];

        foreach ($modules as $class_name) {
            if (!class_exists($class_name)) {
                continue;
            }

            $instance = new $class_name();
            if (method_exists($instance, 'register')) {
                $instance->register($this->loader);
            }
        }
    }
}
