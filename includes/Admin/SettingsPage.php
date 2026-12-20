<?php
/**
 * Panel de Ajustes completo de PodcastWP (5 pestañas).
 *
 * 1. General (textos editables, vista por defecto, sticky player, redes sociales)
 * 2. Apariencia y Colores (tema Oscuro/Claro/Auto, paleta completa, radios, CSS)
 * 3. Reproductor y Audio (Waveform, descargas, velocidades, autoplay, visibilidad de metadatos)
 * 4. Campos Extra (Builder dinámico sin ACF)
 * 5. Seguridad y Avanzado (formatos, anti-hotlink, limpieza al desinstalar, Schema, RSS, Import/Export)
 *
 * @package PodcastWP\Admin
 */

declare(strict_types=1);

namespace PodcastWP\Admin;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\CustomFieldsManager;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\MimeGuard;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Registra y renderiza la página PodcastWP > Ajustes.
 */
final class SettingsPage
{
    public const MENU_SLUG = 'pwp-settings';

    private const AVAILABLE_SPEEDS = ['0.5', '0.75', '1', '1.25', '1.5', '1.75', '2'];

    /**
     * Registra menú, guardado y enlace rápido en la lista de plugins.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('admin_menu', $this, 'registerMenu', 20, 0);
        $loader->addAction('admin_post_pwp_save_settings', $this, 'handleSaveSettings', 10, 0);
        $loader->addFilter('plugin_action_links_' . PWP_PLUGIN_BASENAME, $this, 'addPluginActionLinks', 10, 1);
    }

    /**
     * Registra el submenú Ajustes bajo PodcastWP.
     */
    public function registerMenu(): void
    {
        add_submenu_page(
            'edit.php?post_type=' . AudioPostType::POST_TYPE,
            __('Ajustes de PodcastWP', 'podcastwp'),
            __('Ajustes', 'podcastwp'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'renderPage']
        );
    }

    /**
     * Agrega enlace rápido a Ajustes en la pantalla de Plugins.
     *
     * @param array<int, string> $links Enlaces actuales.
     * @return array<int, string>
     */
    public function addPluginActionLinks(array $links): array
    {
        $url = admin_url('edit.php?post_type=' . AudioPostType::POST_TYPE . '&page=' . self::MENU_SLUG);
        array_unshift(
            $links,
            '<a href="' . esc_url($url) . '">' . esc_html__('Ajustes', 'podcastwp') . '</a>'
        );

        return $links;
    }

    /**
     * Procesa y guarda de forma segura los ajustes enviados por pestaña.
     */
    public function handleSaveSettings(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('No tienes permisos para modificar los ajustes de PodcastWP.', 'podcastwp'), 403);
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_SETTINGS, '_pwp_settings_nonce')) {
            wp_die(esc_html__('Nonce de seguridad inválido.', 'podcastwp'), 403);
        }

        $tab = Validator::inList(
            isset($_POST['pwp_active_tab']) ? wp_unslash($_POST['pwp_active_tab']) : 'general',
            ['general', 'appearance', 'player', 'playlists', 'custom_fields', 'security'],
            'general'
        );

        $settings = Plugin::getSettings();
        $raw      = isset($_POST['pwp_settings']) && is_array($_POST['pwp_settings'])
            ? wp_unslash($_POST['pwp_settings'])
            : [];

        $needs_rewrite_flush = false;

        switch ($tab) {
            case 'general':
                $settings['general'] = self::sanitizeGeneralSection($raw['general'] ?? []);
                break;

            case 'appearance':
                $settings['appearance'] = self::sanitizeAppearanceSection($raw['appearance'] ?? []);
                break;

            case 'player':
                $settings['player'] = self::sanitizePlayerSection($raw['player'] ?? []);
                break;

            case 'playlists':
                $settings['playlist'] = self::sanitizePlaylistSection($raw['playlist'] ?? []);
                break;

            case 'custom_fields':
                $raw_fields = isset($_POST['pwp_custom_fields']) && is_array($_POST['pwp_custom_fields'])
                    ? wp_unslash($_POST['pwp_custom_fields'])
                    : [];
                CustomFieldsManager::saveFieldDefinitions($raw_fields);
                break;

            case 'security':
                $old_rss_slug         = (string) ($settings['security']['rss_slug'] ?? 'podcastwp-feed');
                $old_rss_enabled      = !empty($settings['security']['enable_rss']);
                $settings['security'] = self::sanitizeSecuritySection($raw['security'] ?? []);

                if (
                    $old_rss_slug !== $settings['security']['rss_slug']
                    || $old_rss_enabled !== $settings['security']['enable_rss']
                ) {
                    $needs_rewrite_flush = true;
                }
                break;
        }

        if ($tab !== 'custom_fields') {
            update_option('pwp_settings', $settings, false);
        }

        if ($needs_rewrite_flush) {
            flush_rewrite_rules();
        }

        set_transient(
            'pwp_settings_notice_' . get_current_user_id(),
            [
                'type'    => 'success',
                'message' => __('Ajustes guardados correctamente.', 'podcastwp'),
            ],
            60
        );

        wp_safe_redirect(
            admin_url('edit.php?post_type=' . AudioPostType::POST_TYPE . '&page=' . self::MENU_SLUG . '&tab=' . $tab)
        );
        exit;
    }

    /**
     * Sanitiza un paquete completo de ajustes (usado también por ImportExport).
     *
     * @param array<string, mixed> $raw Ajustes sin sanitizar.
     * @return array<string, array<string, mixed>>
     */
    public static function sanitizeFullSettings(array $raw): array
    {
        return [
            'general'    => self::sanitizeGeneralSection(is_array($raw['general'] ?? null) ? $raw['general'] : []),
            'appearance' => self::sanitizeAppearanceSection(is_array($raw['appearance'] ?? null) ? $raw['appearance'] : []),
            'player'     => self::sanitizePlayerSection(is_array($raw['player'] ?? null) ? $raw['player'] : []),
            'playlist'   => self::sanitizePlaylistSection(is_array($raw['playlist'] ?? null) ? $raw['playlist'] : []),
            'security'   => self::sanitizeSecuritySection(is_array($raw['security'] ?? null) ? $raw['security'] : []),
        ];
    }

    /**
     * Renderiza la página de Ajustes con sus 5 pestañas.
     */
    public function renderPage(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('Acceso denegado.', 'podcastwp'), 403);
        }

        $active_tab = Validator::inList(
            isset($_GET['tab']) ? wp_unslash($_GET['tab']) : 'general',
            ['general', 'appearance', 'player', 'playlists', 'custom_fields', 'security'],
            'general'
        );

        $settings = Plugin::getSettings();
        $tabs     = [
            'general'       => ['label' => __('General', 'podcastwp'), 'icon' => 'dashicons-admin-settings'],
            'appearance'    => ['label' => __('Apariencia y Colores', 'podcastwp'), 'icon' => 'dashicons-art'],
            'player'        => ['label' => __('Reproductor y Audio', 'podcastwp'), 'icon' => 'dashicons-controls-play'],
            'playlists'     => ['label' => __('Playlists', 'podcastwp'), 'icon' => 'dashicons-playlist-audio'],
            'custom_fields' => ['label' => __('Campos Extra', 'podcastwp'), 'icon' => 'dashicons-forms'],
            'security'      => ['label' => __('Seguridad y Avanzado', 'podcastwp'), 'icon' => 'dashicons-shield-alt'],
        ];

        $base_url = admin_url('edit.php?post_type=' . AudioPostType::POST_TYPE . '&page=' . self::MENU_SLUG);
        ?>
        <div class="wrap pwp-admin-wrap">
            <div class="pwp-admin-header">
                <div>
                    <h1>
                        <img src="<?php echo esc_url(PWP_PLUGIN_URL . 'assets/images/plugin-icon.svg'); ?>" alt="PodcastWP" width="32" height="32" style="border-radius:8px;" />
                        <?php esc_html_e('PodcastWP — Ajustes', 'podcastwp'); ?>
                    </h1>
                    <p class="pwp-admin-header__subtitle">
                        <?php esc_html_e('Configura el reproductor estilo Spotify, paleta visual, campos dinámicos, SEO y seguridad.', 'podcastwp'); ?>
                    </p>
                </div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <a
                        href="<?php echo esc_url(\PodcastWP\Updater\GitHubUpdater::getManualCheckUrl(add_query_arg('tab', $active_tab, $base_url))); ?>"
                        class="button button-secondary"
                    >
                        <span class="dashicons dashicons-update" aria-hidden="true" style="margin-top:3px;"></span>
                        <?php esc_html_e('Buscar actualizaciones', 'podcastwp'); ?>
                    </a>
                    <span class="pwp-version-pill">v<?php echo esc_html(PWP_VERSION); ?></span>
                </div>
            </div>

            <?php $this->renderNotice(); ?>

            <nav class="pwp-settings-tabs" aria-label="<?php esc_attr_e('Pestañas de ajustes', 'podcastwp'); ?>">
                <?php foreach ($tabs as $slug => $tab) : ?>
                    <a
                        href="<?php echo esc_url(add_query_arg('tab', $slug, $base_url)); ?>"
                        class="pwp-settings-tab<?php echo $active_tab === $slug ? ' is-active' : ''; ?>"
                    >
                        <span class="dashicons <?php echo esc_attr($tab['icon']); ?>" aria-hidden="true"></span>
                        <?php echo esc_html($tab['label']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pwp-admin-card">
                <input type="hidden" name="action" value="pwp_save_settings" />
                <input type="hidden" name="pwp_active_tab" value="<?php echo esc_attr($active_tab); ?>" />
                <?php NonceGuard::field(NonceGuard::ACTION_SETTINGS, '_pwp_settings_nonce'); ?>

                <?php
                match ($active_tab) {
                    'appearance'    => $this->renderAppearanceTab($settings['appearance']),
                    'player'        => $this->renderPlayerTab($settings['player']),
                    'playlists'     => $this->renderPlaylistsTab($settings['playlist']),
                    'custom_fields' => $this->renderCustomFieldsTab(),
                    'security'      => $this->renderSecurityTab($settings['security']),
                    default         => $this->renderGeneralTab($settings['general']),
                };
                ?>

                <div class="pwp-form-actions">
                    <button type="submit" class="button button-primary button-large pwp-btn-accent">
                        <?php esc_html_e('Guardar cambios', 'podcastwp'); ?>
                    </button>
                </div>
            </form>

            <?php if ($active_tab === 'security') : ?>
                <?php $this->renderImportExportCard(); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Pestaña 1: General.
     *
     * @param array<string, mixed> $g Ajustes generales.
     */
    private function renderGeneralTab(array $g): void
    {
        $networks = is_array($g['share_networks'] ?? null) ? $g['share_networks'] : [];
        $network_labels = [
            'copy'     => __('Copiar enlace directo (#pwp-audio-{ID})', 'podcastwp'),
            'whatsapp' => 'WhatsApp',
            'facebook' => 'Facebook',
            'x'        => 'X / Twitter',
            'linkedin' => 'LinkedIn',
            'telegram' => 'Telegram',
        ];
        ?>
        <h2 class="pwp-section-title"><?php esc_html_e('Visualización y comportamiento', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields">
            <div class="pwp-field">
                <label for="pwp_default_view" class="pwp-label"><?php esc_html_e('Vista por defecto', 'podcastwp'); ?></label>
                <select id="pwp_default_view" name="pwp_settings[general][default_view]" class="pwp-input">
                    <option value="grid" <?php selected($g['default_view'] ?? 'grid', 'grid'); ?>><?php esc_html_e('Grid (Tarjetas)', 'podcastwp'); ?></option>
                    <option value="list" <?php selected($g['default_view'] ?? 'grid', 'list'); ?>><?php esc_html_e('Lista detallada', 'podcastwp'); ?></option>
                    <option value="compact" <?php selected($g['default_view'] ?? 'grid', 'compact'); ?>><?php esc_html_e('Compacto Spotify', 'podcastwp'); ?></option>
                </select>
            </div>

            <div class="pwp-field">
                <label for="pwp_grid_columns" class="pwp-label"><?php esc_html_e('Columnas de tarjetas (vista Grid)', 'podcastwp'); ?></label>
                <select id="pwp_grid_columns" name="pwp_settings[general][grid_columns]" class="pwp-input">
                    <?php
                    $cols = (int) ($g['grid_columns'] ?? 3);
                    for ($c = 1; $c <= 6; $c++) :
                        ?>
                        <option value="<?php echo esc_attr((string) $c); ?>" <?php selected($cols, $c); ?>>
                            <?php echo esc_html(sprintf(_n('%d columna', '%d columnas', $c, 'podcastwp'), $c)); ?>
                        </option>
                    <?php endfor; ?>
                </select>
                <small class="pwp-hint"><?php esc_html_e('También puedes sobrescribirlo en el shortcode con columnas="4".', 'podcastwp'); ?></small>
            </div>

            <div class="pwp-field">
                <label for="pwp_per_page" class="pwp-label"><?php esc_html_e('Audios por página', 'podcastwp'); ?></label>
                <input
                    type="number"
                    id="pwp_per_page"
                    name="pwp_settings[general][per_page]"
                    min="1"
                    max="100"
                    value="<?php echo esc_attr((string) ($g['per_page'] ?? 12)); ?>"
                    class="pwp-input"
                />
            </div>

            <div class="pwp-field pwp-field--full">
                <label class="pwp-checkbox-label">
                    <input
                        type="checkbox"
                        name="pwp_settings[general][sticky_player]"
                        value="1"
                        <?php checked(!empty($g['sticky_player']), true); ?>
                    />
                    <span><strong><?php esc_html_e('Activar mini-reproductor flotante inferior (Sticky Player)', 'podcastwp'); ?></strong></span>
                </label>
                <small class="pwp-hint"><?php esc_html_e('Mantiene los controles de reproducción visibles al hacer scroll por la página.', 'podcastwp'); ?></small>
            </div>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Filtros visibles en la galería', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid">
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[general][show_filter_types]" value="1" <?php checked(!empty($g['show_filter_types']), true); ?> />
                <span><?php esc_html_e('Mostrar filtro por Tipos de audio (Podcast, Música, etc.)', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[general][show_filter_campaign]" value="1" <?php checked(!empty($g['show_filter_campaign']), true); ?> />
                <span><?php esc_html_e('Mostrar desplegable de Campañas / Proyectos', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[general][show_filter_search]" value="1" <?php checked(!empty($g['show_filter_search']), true); ?> />
                <span><?php esc_html_e('Mostrar buscador en tiempo real', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[general][show_view_switcher]" value="1" <?php checked(!empty($g['show_view_switcher']), true); ?> />
                <span><?php esc_html_e('Mostrar selector de vista (Grid / Lista / Compacto)', 'podcastwp'); ?></span>
            </label>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Redes sociales para compartir', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid">
            <?php foreach ($network_labels as $key => $label) : ?>
                <label class="pwp-checkbox-card">
                    <input
                        type="checkbox"
                        name="pwp_settings[general][share_networks][<?php echo esc_attr($key); ?>]"
                        value="1"
                        <?php checked(!empty($networks[$key]), true); ?>
                    />
                    <span><?php echo esc_html($label); ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Textos editables de la interfaz', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields">
            <?php
            $text_fields = [
                'text_play'       => __('Botón Reproducir', 'podcastwp'),
                'text_pause'      => __('Botón Pausar', 'podcastwp'),
                'text_download'   => __('Botón Descargar', 'podcastwp'),
                'text_share'      => __('Botón Compartir', 'podcastwp'),
                'text_details'    => __('Botón Detalles', 'podcastwp'),
                'text_lyrics'     => __('Título de Letra / Transcripción', 'podcastwp'),
                'text_all_filter' => __('Etiqueta filtro "Todos"', 'podcastwp'),
                'text_copied'     => __('Aviso "Enlace copiado"', 'podcastwp'),
                'text_search'     => __('Placeholder del buscador', 'podcastwp'),
                'text_no_results' => __('Mensaje "Sin resultados"', 'podcastwp'),
            ];

            foreach ($text_fields as $field_key => $field_label) :
                ?>
                <div class="pwp-field">
                    <label for="pwp_<?php echo esc_attr($field_key); ?>" class="pwp-label">
                        <?php echo esc_html($field_label); ?>
                    </label>
                    <input
                        type="text"
                        id="pwp_<?php echo esc_attr($field_key); ?>"
                        name="pwp_settings[general][<?php echo esc_attr($field_key); ?>]"
                        value="<?php echo esc_attr((string) ($g[$field_key] ?? '')); ?>"
                        class="pwp-input"
                    />
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Pestaña 2: Apariencia y Colores.
     *
     * @param array<string, mixed> $a Ajustes de apariencia.
     */
    private function renderAppearanceTab(array $a): void
    {
        $colors = [
            'primary_color'  => __('Color primario (acentos y Play)', 'podcastwp'),
            'bg_color'       => __('Fondo del reproductor', 'podcastwp'),
            'card_color'     => __('Fondo de tarjetas', 'podcastwp'),
            'text_primary'   => __('Texto principal', 'podcastwp'),
            'text_secondary' => __('Texto secundario', 'podcastwp'),
        ];
        ?>
        <h2 class="pwp-section-title"><?php esc_html_e('Tema y geometría', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields">
            <div class="pwp-field">
                <label for="pwp_theme_mode" class="pwp-label"><?php esc_html_e('Modo de color', 'podcastwp'); ?></label>
                <select id="pwp_theme_mode" name="pwp_settings[appearance][theme_mode]" class="pwp-input">
                    <option value="light" <?php selected($a['theme_mode'] ?? 'light', 'light'); ?>><?php esc_html_e('Claro (por defecto)', 'podcastwp'); ?></option>
                    <option value="dark" <?php selected($a['theme_mode'] ?? 'light', 'dark'); ?>><?php esc_html_e('Oscuro (estilo Spotify)', 'podcastwp'); ?></option>
                    <option value="auto" <?php selected($a['theme_mode'] ?? 'light', 'auto'); ?>><?php esc_html_e('Automático (preferencia del sistema)', 'podcastwp'); ?></option>
                </select>
            </div>

            <div class="pwp-field">
                <label for="pwp_border_radius" class="pwp-label"><?php esc_html_e('Radio de bordes (px)', 'podcastwp'); ?></label>
                <input
                    type="number"
                    id="pwp_border_radius"
                    name="pwp_settings[appearance][border_radius]"
                    min="0"
                    max="32"
                    value="<?php echo esc_attr((string) ($a['border_radius'] ?? 12)); ?>"
                    class="pwp-input"
                />
            </div>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Paleta de colores personalizable', 'podcastwp'); ?></h2>
        <div class="pwp-color-grid">
            <?php foreach ($colors as $key => $label) : ?>
                <div class="pwp-color-item">
                    <label for="pwp_color_<?php echo esc_attr($key); ?>" class="pwp-label">
                        <?php echo esc_html($label); ?>
                    </label>
                    <div class="pwp-color-input-wrap">
                        <input
                            type="color"
                            id="pwp_color_<?php echo esc_attr($key); ?>"
                            name="pwp_settings[appearance][<?php echo esc_attr($key); ?>]"
                            value="<?php echo esc_attr((string) ($a[$key] ?? '#1DB954')); ?>"
                            class="pwp-color-picker"
                        />
                        <code><?php echo esc_html((string) ($a[$key] ?? '#1DB954')); ?></code>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Título de los audios (Tipografía)', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields pwp-grid-fields--4" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="pwp-field">
                <label for="pwp_title_size" class="pwp-label"><?php esc_html_e('Tamaño del título (px)', 'podcastwp'); ?></label>
                <input
                    type="number"
                    id="pwp_title_size"
                    name="pwp_settings[appearance][title_size]"
                    min="12"
                    max="32"
                    value="<?php echo esc_attr((string) ($a['title_size'] ?? 16)); ?>"
                    class="pwp-input"
                />
            </div>

            <div class="pwp-field">
                <label for="pwp_title_weight" class="pwp-label"><?php esc_html_e('Grosor del título', 'podcastwp'); ?></label>
                <select id="pwp_title_weight" name="pwp_settings[appearance][title_weight]" class="pwp-input">
                    <option value="400" <?php selected((string) ($a['title_weight'] ?? '700'), '400'); ?>><?php esc_html_e('Normal (400)', 'podcastwp'); ?></option>
                    <option value="500" <?php selected((string) ($a['title_weight'] ?? '700'), '500'); ?>><?php esc_html_e('Medio (500)', 'podcastwp'); ?></option>
                    <option value="600" <?php selected((string) ($a['title_weight'] ?? '700'), '600'); ?>><?php esc_html_e('Semi-negrita (600)', 'podcastwp'); ?></option>
                    <option value="700" <?php selected((string) ($a['title_weight'] ?? '700'), '700'); ?>><?php esc_html_e('Negrita (700)', 'podcastwp'); ?></option>
                    <option value="800" <?php selected((string) ($a['title_weight'] ?? '700'), '800'); ?>><?php esc_html_e('Extra-negrita (800)', 'podcastwp'); ?></option>
                </select>
            </div>

            <div class="pwp-field">
                <label for="pwp_title_color" class="pwp-label"><?php esc_html_e('Color del título', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input
                        type="color"
                        id="pwp_title_color"
                        name="pwp_settings[appearance][title_color]"
                        value="<?php echo esc_attr((string) ($a['title_color'] ?? '#141414')); ?>"
                        class="pwp-color-picker"
                    />
                    <code><?php echo esc_html((string) ($a['title_color'] ?? '#141414')); ?></code>
                </div>
            </div>
        </div>

        <div class="pwp-divider"></div>
        <div class="pwp-field pwp-field--full">
            <label for="pwp_custom_css" class="pwp-label"><?php esc_html_e('CSS personalizado', 'podcastwp'); ?></label>
            <textarea
                id="pwp_custom_css"
                name="pwp_settings[appearance][custom_css]"
                rows="6"
                class="pwp-input pwp-code-area"
                placeholder=".pwp-player { /* tus estilos */ }"
            ><?php echo esc_textarea((string) ($a['custom_css'] ?? '')); ?></textarea>
            <small class="pwp-hint"><?php esc_html_e('Se inyecta únicamente en páginas donde se renderiza PodcastWP.', 'podcastwp'); ?></small>
        </div>
        <?php
    }

    /**
     * Pestaña 3: Reproductor y Audio.
     *
     * @param array<string, mixed> $p Ajustes del reproductor.
     */
    private function renderPlayerTab(array $p): void
    {
        $active_speeds = is_array($p['speeds'] ?? null) ? $p['speeds'] : ['0.75', '1', '1.25', '1.5', '2'];

        $metadata_toggles = [
            'show_author'        => __('Autor / Intérprete', 'podcastwp'),
            'show_year'          => __('Año de lanzamiento', 'podcastwp'),
            'show_production'    => __('Producción Musical', 'podcastwp'),
            'show_realization'   => __('Realización Musical', 'podcastwp'),
            'show_campaign'      => __('Proyecto o Campaña', 'podcastwp'),
            'show_episode'       => __('Temporada / Episodio', 'podcastwp'),
            'show_duration'      => __('Duración', 'podcastwp'),
            'show_format'        => __('Formato del archivo', 'podcastwp'),
            'show_custom_fields' => __('Campos personalizados dinámicos', 'podcastwp'),
            'show_lyrics'        => __('Letra / Transcripción', 'podcastwp'),
        ];
        ?>
        <h2 class="pwp-section-title"><?php esc_html_e('Funciones del reproductor', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid">
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[player][enable_waveform]" value="1" <?php checked(!empty($p['enable_waveform']), true); ?> />
                <span><?php esc_html_e('Activar Waveform visual (Canvas HTML5 local)', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[player][allow_download]" value="1" <?php checked(!empty($p['allow_download']), true); ?> />
                <span><?php esc_html_e('Permitir descargas globalmente', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[player][autoplay_next]" value="1" <?php checked(!empty($p['autoplay_next']), true); ?> />
                <span><?php esc_html_e('Reproducir automáticamente la siguiente pista', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[player][show_counters]" value="1" <?php checked(!empty($p['show_counters']), true); ?> />
                <span><?php esc_html_e('Mostrar contadores públicos (Vistas, Reproducciones, Descargas, Compartidos)', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[player][show_new_badge]" value="1" <?php checked(!empty($p['show_new_badge']), true); ?> />
                <span><?php esc_html_e('Mostrar etiqueta "NUEVO" en audios recientes', 'podcastwp'); ?></span>
            </label>
        </div>

        <div class="pwp-grid-fields" style="margin-top:14px;">
            <div class="pwp-field">
                <label for="pwp_new_badge_text" class="pwp-label"><?php esc_html_e('Texto de etiqueta "NUEVO"', 'podcastwp'); ?></label>
                <input type="text" id="pwp_new_badge_text" name="pwp_settings[player][new_badge_text]" value="<?php echo esc_attr((string) ($p['new_badge_text'] ?? 'NUEVO')); ?>" class="pwp-input" />
            </div>
            <div class="pwp-field">
                <label for="pwp_new_badge_days" class="pwp-label"><?php esc_html_e('Días para considerar un audio como nuevo', 'podcastwp'); ?></label>
                <input type="number" id="pwp_new_badge_days" name="pwp_settings[player][new_badge_days]" min="1" max="365" value="<?php echo esc_attr((string) ($p['new_badge_days'] ?? 14)); ?>" class="pwp-input" />
            </div>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Velocidades de reproducción disponibles', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid pwp-checkbox-grid--compact">
            <?php foreach (self::AVAILABLE_SPEEDS as $speed) : ?>
                <label class="pwp-checkbox-card">
                    <input
                        type="checkbox"
                        name="pwp_settings[player][speeds][]"
                        value="<?php echo esc_attr($speed); ?>"
                        <?php checked(in_array($speed, $active_speeds, true), true); ?>
                    />
                    <span><?php echo esc_html($speed . 'x'); ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Visibilidad de metadatos en el reproductor', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid">
            <?php foreach ($metadata_toggles as $key => $label) : ?>
                <label class="pwp-checkbox-card">
                    <input
                        type="checkbox"
                        name="pwp_settings[player][<?php echo esc_attr($key); ?>]"
                        value="1"
                        <?php checked(!empty($p[$key]), true); ?>
                    />
                    <span><?php echo esc_html($label); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Pestaña 4: Configuración Global de Playlists.
     *
     * @param array<string, mixed> $pl Ajustes globales de playlists.
     */
    private function renderPlaylistsTab(array $pl): void
    {
        ?>
        <h2 class="pwp-section-title"><?php esc_html_e('Comportamiento y elementos visibles (Global para Playlists)', 'podcastwp'); ?></h2>
        <p class="pwp-hint" style="margin-bottom:14px;">
            <?php esc_html_e('Estos ajustes se aplican a todas las Playlists por defecto. Cada playlist también puede sobrescribirlos individualmente desde su editor.', 'podcastwp'); ?>
        </p>

        <div class="pwp-checkbox-grid" style="margin-bottom:16px;">
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[playlist][show_cover]" value="1" <?php checked(!empty($pl['show_cover']), true); ?> />
                <span><?php esc_html_e('Mostrar portada de la playlist', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[playlist][show_badge]" value="1" <?php checked(!empty($pl['show_badge']), true); ?> />
                <span><?php esc_html_e('Mostrar etiqueta "PLAYLIST"', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[playlist][show_filters]" value="1" <?php checked(!empty($pl['show_filters']), true); ?> />
                <span><?php esc_html_e('Mostrar filtros y buscador', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[playlist][show_sort]" value="1" <?php checked(!empty($pl['show_sort']), true); ?> />
                <span><?php esc_html_e('Permitir ordenar lista al visitante', 'podcastwp'); ?></span>
            </label>
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[playlist][show_view_switcher]" value="1" <?php checked(!empty($pl['show_view_switcher']), true); ?> />
                <span><?php esc_html_e('Mostrar selector de vista (Grid / Lista / Compacto)', 'podcastwp'); ?></span>
            </label>
        </div>

        <div class="pwp-grid-fields" style="margin-bottom:16px;">
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Ubicación de filtros y controles', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][toolbar_position]" class="pwp-input">
                    <option value="hero" <?php selected((string) ($pl['toolbar_position'] ?? 'hero'), 'hero'); ?>><?php esc_html_e('En la portada (al costado de Reproducir todo)', 'podcastwp'); ?></option>
                    <option value="below" <?php selected((string) ($pl['toolbar_position'] ?? 'hero'), 'below'); ?>><?php esc_html_e('Barra horizontal debajo de la portada', 'podcastwp'); ?></option>
                </select>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Vista por defecto', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][default_view]" class="pwp-input">
                    <option value="grid" <?php selected((string) ($pl['default_view'] ?? 'grid'), 'grid'); ?>><?php esc_html_e('Grid (Tarjetas)', 'podcastwp'); ?></option>
                    <option value="list" <?php selected((string) ($pl['default_view'] ?? 'grid'), 'list'); ?>><?php esc_html_e('Lista detallada', 'podcastwp'); ?></option>
                    <option value="compact" <?php selected((string) ($pl['default_view'] ?? 'grid'), 'compact'); ?>><?php esc_html_e('Compacto Spotify', 'podcastwp'); ?></option>
                </select>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Audios por página (0 = mostrar todos)', 'podcastwp'); ?></label>
                <input type="number" name="pwp_settings[playlist][per_page]" min="0" max="100" value="<?php echo esc_attr((string) ($pl['per_page'] ?? 12)); ?>" class="pwp-input" />
                <small class="pwp-hint"><?php esc_html_e('Si hay más audios que este número, se mostrará paginación numérica automática.', 'podcastwp'); ?></small>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Orden inicial de las pistas', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][order_mode]" class="pwp-input">
                    <option value="manual" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'manual'); ?>><?php esc_html_e('Orden manual de la playlist', 'podcastwp'); ?></option>
                    <option value="date_desc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'date_desc'); ?>><?php esc_html_e('Fecha de publicación (más reciente)', 'podcastwp'); ?></option>
                    <option value="date_asc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'date_asc'); ?>><?php esc_html_e('Fecha de publicación (más antiguo)', 'podcastwp'); ?></option>
                    <option value="title_asc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'title_asc'); ?>><?php esc_html_e('Ascendente (A–Z)', 'podcastwp'); ?></option>
                    <option value="title_desc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'title_desc'); ?>><?php esc_html_e('Descendente (Z–A)', 'podcastwp'); ?></option>
                    <option value="year_desc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'year_desc'); ?>><?php esc_html_e('Año de lanzamiento (más reciente)', 'podcastwp'); ?></option>
                    <option value="year_asc" <?php selected((string) ($pl['order_mode'] ?? 'manual'), 'year_asc'); ?>><?php esc_html_e('Año de lanzamiento (más antiguo)', 'podcastwp'); ?></option>
                </select>
            </div>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Colores y Tipografía de la Portada', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields pwp-grid-fields--4" style="margin-bottom:14px;">
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Fondo cabecera', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][hero_bg]" value="<?php echo esc_attr((string) ($pl['hero_bg'] ?? '#FFFFFF')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['hero_bg'] ?? '#FFFFFF')); ?></code>
                </div>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Acento cabecera', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][hero_accent]" value="<?php echo esc_attr((string) ($pl['hero_accent'] ?? '#1DB954')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['hero_accent'] ?? '#1DB954')); ?></code>
                </div>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Color título', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][title_color]" value="<?php echo esc_attr((string) ($pl['title_color'] ?? '#141414')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['title_color'] ?? '#141414')); ?></code>
                </div>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Color descripción', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][desc_color]" value="<?php echo esc_attr((string) ($pl['desc_color'] ?? '#5C626A')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['desc_color'] ?? '#5C626A')); ?></code>
                </div>
            </div>
        </div>

        <div class="pwp-grid-fields pwp-grid-fields--4" style="margin-bottom:14px;">
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Tamaño título (px)', 'podcastwp'); ?></label>
                <input type="number" name="pwp_settings[playlist][title_size]" min="14" max="48" value="<?php echo esc_attr((string) ($pl['title_size'] ?? 24)); ?>" class="pwp-input" />
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Grosor título', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][title_weight]" class="pwp-input">
                    <?php foreach (['400' => 'Normal (400)', '500' => 'Medio (500)', '600' => 'Semi-negrita (600)', '700' => 'Negrita (700)', '800' => 'Extra-negrita (800)'] as $w => $wl) : ?>
                        <option value="<?php echo esc_attr($w); ?>" <?php selected((string) ($pl['title_weight'] ?? '800'), $w); ?>><?php echo esc_html($wl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Tamaño descripción (px)', 'podcastwp'); ?></label>
                <input type="number" name="pwp_settings[playlist][desc_size]" min="11" max="24" value="<?php echo esc_attr((string) ($pl['desc_size'] ?? 14)); ?>" class="pwp-input" />
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Grosor descripción', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][desc_weight]" class="pwp-input">
                    <?php foreach (['400' => 'Normal (400)', '500' => 'Medio (500)', '600' => 'Semi-negrita (600)', '700' => 'Negrita (700)'] as $w => $wl) : ?>
                        <option value="<?php echo esc_attr($w); ?>" <?php selected((string) ($pl['desc_weight'] ?? '400'), $w); ?>><?php echo esc_html($wl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Botón "Reproducir todo"', 'podcastwp'); ?></h2>
        <div class="pwp-grid-fields pwp-grid-fields--4">
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Texto del botón', 'podcastwp'); ?></label>
                <input type="text" name="pwp_settings[playlist][play_btn_text]" value="<?php echo esc_attr((string) ($pl['play_btn_text'] ?? 'Reproducir todo')); ?>" class="pwp-input" />
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Color del texto', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][play_btn_color]" value="<?php echo esc_attr((string) ($pl['play_btn_color'] ?? '#08120B')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['play_btn_color'] ?? '#08120B')); ?></code>
                </div>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Color de fondo', 'podcastwp'); ?></label>
                <div class="pwp-color-input-wrap" style="margin-top:0;">
                    <input type="color" name="pwp_settings[playlist][play_btn_bg]" value="<?php echo esc_attr((string) ($pl['play_btn_bg'] ?? '#1DB954')); ?>" class="pwp-color-picker" />
                    <code><?php echo esc_html((string) ($pl['play_btn_bg'] ?? '#1DB954')); ?></code>
                </div>
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Tamaño texto (px)', 'podcastwp'); ?></label>
                <input type="number" name="pwp_settings[playlist][play_btn_size]" min="11" max="22" value="<?php echo esc_attr((string) ($pl['play_btn_size'] ?? 13)); ?>" class="pwp-input" />
            </div>
            <div class="pwp-field">
                <label class="pwp-label"><?php esc_html_e('Grosor del texto', 'podcastwp'); ?></label>
                <select name="pwp_settings[playlist][play_btn_weight]" class="pwp-input">
                    <?php foreach (['400' => 'Normal (400)', '500' => 'Medio (500)', '600' => 'Semi-negrita (600)', '700' => 'Negrita (700)', '800' => 'Extra-negrita (800)'] as $w => $wl) : ?>
                        <option value="<?php echo esc_attr($w); ?>" <?php selected((string) ($pl['play_btn_weight'] ?? '800'), $w); ?>><?php echo esc_html($wl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php
    }

    /**
     * Pestaña 5: Campos Extra (Builder sin ACF).
     */
    private function renderCustomFieldsTab(): void
    {
        $definitions = CustomFieldsManager::getFieldDefinitions();
        $types       = CustomFieldsManager::getSupportedTypes();
        ?>
        <div class="pwp-section-head">
            <div>
                <h2 class="pwp-section-title"><?php esc_html_e('Creador de Campos Personalizados Dinámicos', 'podcastwp'); ?></h2>
                <p class="pwp-hint">
                    <?php esc_html_e('Crea campos extra sin depender de ACF. Aparecerán automáticamente en la pestaña "Campos Personalizados" de cada audio y en el panel de detalles del reproductor.', 'podcastwp'); ?>
                </p>
            </div>
            <button type="button" class="button button-secondary" id="pwp_add_custom_field_btn">
                + <?php esc_html_e('Añadir campo', 'podcastwp'); ?>
            </button>
        </div>

        <div id="pwp_custom_fields_list" class="pwp-builder-list">
            <?php if ($definitions === []) : ?>
                <div class="pwp-empty-state pwp-builder-empty">
                    <span class="dashicons dashicons-forms" aria-hidden="true"></span>
                    <p><?php esc_html_e('No hay campos personalizados creados todavía. Haz clic en "+ Añadir campo" para comenzar.', 'podcastwp'); ?></p>
                </div>
            <?php else : ?>
                <?php foreach ($definitions as $index => $def) : ?>
                    <div class="pwp-builder-row">
                        <div class="pwp-field">
                            <label class="pwp-label"><?php esc_html_e('Etiqueta', 'podcastwp'); ?></label>
                            <input
                                type="text"
                                class="pwp-input"
                                data-field-prop="label"
                                data-pwp-label-source
                                name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][label]"
                                value="<?php echo esc_attr($def['label']); ?>"
                                required
                            />
                        </div>

                        <div class="pwp-field">
                            <label class="pwp-label"><?php esc_html_e('Clave (slug)', 'podcastwp'); ?></label>
                            <input
                                type="text"
                                class="pwp-input"
                                data-field-prop="key"
                                data-pwp-key-target
                                data-manual="1"
                                name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][key]"
                                value="<?php echo esc_attr($def['key']); ?>"
                            />
                        </div>

                        <div class="pwp-field">
                            <label class="pwp-label"><?php esc_html_e('Tipo', 'podcastwp'); ?></label>
                            <select
                                class="pwp-input"
                                data-field-prop="type"
                                name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][type]"
                            >
                                <?php foreach ($types as $type_key => $type_label) : ?>
                                    <option value="<?php echo esc_attr($type_key); ?>" <?php selected($def['type'], $type_key); ?>>
                                        <?php echo esc_html($type_label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="pwp-field">
                            <label class="pwp-label"><?php esc_html_e('Placeholder', 'podcastwp'); ?></label>
                            <input
                                type="text"
                                class="pwp-input"
                                data-field-prop="placeholder"
                                name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][placeholder]"
                                value="<?php echo esc_attr($def['placeholder']); ?>"
                            />
                            <div style="display:flex;gap:12px;margin-top:4px;">
                                <label class="pwp-checkbox-label">
                                    <input
                                        type="checkbox"
                                        value="1"
                                        data-field-prop="show_in_player"
                                        name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][show_in_player]"
                                        <?php checked($def['show_in_player'], true); ?>
                                    />
                                    <span><?php esc_html_e('Mostrar', 'podcastwp'); ?></span>
                                </label>
                                <label class="pwp-checkbox-label">
                                    <input
                                        type="checkbox"
                                        value="1"
                                        data-field-prop="required"
                                        name="pwp_custom_fields[<?php echo esc_attr((string) $index); ?>][required]"
                                        <?php checked($def['required'], true); ?>
                                    />
                                    <span><?php esc_html_e('Obligatorio', 'podcastwp'); ?></span>
                                </label>
                            </div>
                        </div>

                        <div class="pwp-builder-row__actions">
                            <button type="button" class="button" data-pwp-move="up" title="<?php esc_attr_e('Subir', 'podcastwp'); ?>">↑</button>
                            <button type="button" class="button" data-pwp-move="down" title="<?php esc_attr_e('Bajar', 'podcastwp'); ?>">↓</button>
                            <button type="button" class="button button-link-delete" data-pwp-remove-row title="<?php esc_attr_e('Eliminar', 'podcastwp'); ?>">✕</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Pestaña 5: Seguridad y Avanzado (Formatos, Anti-Hotlink, Desinstalación, Schema, RSS).
     *
     * @param array<string, mixed> $s Ajustes de seguridad y avanzado.
     */
    private function renderSecurityTab(array $s): void
    {
        $allowed  = is_array($s['allowed_formats'] ?? null) ? $s['allowed_formats'] : array_keys(MimeGuard::SUPPORTED_FORMATS);
        $rss_slug = (string) ($s['rss_slug'] ?? 'podcastwp-feed');
        $rss_url  = home_url('/feed/' . rawurlencode($rss_slug) . '/');
        ?>
        <h2 class="pwp-section-title"><?php esc_html_e('Formatos de audio permitidos', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid pwp-checkbox-grid--compact">
            <?php foreach (array_keys(MimeGuard::SUPPORTED_FORMATS) as $ext) : ?>
                <label class="pwp-checkbox-card">
                    <input
                        type="checkbox"
                        name="pwp_settings[security][allowed_formats][]"
                        value="<?php echo esc_attr($ext); ?>"
                        <?php checked(in_array($ext, $allowed, true), true); ?>
                    />
                    <span>.<?php echo esc_html(strtoupper($ext)); ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('Seguridad y limpieza', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid">
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[security][anti_hotlink]" value="1" <?php checked(!empty($s['anti_hotlink']), true); ?> />
                <span><?php esc_html_e('Activar protección anti-hotlink básica (verifica Referer en descargas locales)', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card pwp-checkbox-card--danger">
                <input type="checkbox" name="pwp_settings[security][clean_on_uninstall]" value="1" <?php checked(!empty($s['clean_on_uninstall']), true); ?> />
                <span><?php esc_html_e('Eliminar todos los audios, tabla de analítica y ajustes al desinstalar el plugin', 'podcastwp'); ?></span>
            </label>
        </div>

        <div class="pwp-divider"></div>
        <h2 class="pwp-section-title"><?php esc_html_e('SEO (Schema JSON-LD) y Feed RSS de Podcast', 'podcastwp'); ?></h2>
        <div class="pwp-checkbox-grid" style="margin-bottom:16px;">
            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[security][enable_schema]" value="1" <?php checked(!empty($s['enable_schema']), true); ?> />
                <span><?php esc_html_e('Inyectar Schema JSON-LD (PodcastEpisode / MusicRecording)', 'podcastwp'); ?></span>
            </label>

            <label class="pwp-checkbox-card">
                <input type="checkbox" name="pwp_settings[security][enable_rss]" value="1" <?php checked(!empty($s['enable_rss']), true); ?> />
                <span><?php esc_html_e('Activar Feed RSS compatible con Spotify / Apple Podcasts', 'podcastwp'); ?></span>
            </label>
        </div>

        <div class="pwp-grid-fields">
            <div class="pwp-field">
                <label for="pwp_rss_slug" class="pwp-label"><?php esc_html_e('Slug del Feed RSS', 'podcastwp'); ?></label>
                <input
                    type="text"
                    id="pwp_rss_slug"
                    name="pwp_settings[security][rss_slug]"
                    value="<?php echo esc_attr($rss_slug); ?>"
                    class="pwp-input"
                />
                <small class="pwp-hint">
                    <?php esc_html_e('URL del Feed:', 'podcastwp'); ?>
                    <a href="<?php echo esc_url($rss_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($rss_url); ?></a>
                </small>
            </div>

            <div class="pwp-field">
                <label for="pwp_rss_author" class="pwp-label"><?php esc_html_e('Autor del Feed RSS', 'podcastwp'); ?></label>
                <input
                    type="text"
                    id="pwp_rss_author"
                    name="pwp_settings[security][rss_author]"
                    value="<?php echo esc_attr((string) ($s['rss_author'] ?? PWP_AUTHOR_NAME)); ?>"
                    class="pwp-input"
                />
            </div>

            <div class="pwp-field">
                <label for="pwp_rss_title" class="pwp-label"><?php esc_html_e('Título del Feed RSS (opcional)', 'podcastwp'); ?></label>
                <input
                    type="text"
                    id="pwp_rss_title"
                    name="pwp_settings[security][rss_title]"
                    value="<?php echo esc_attr((string) ($s['rss_title'] ?? '')); ?>"
                    placeholder="<?php echo esc_attr((string) get_bloginfo('name')); ?>"
                    class="pwp-input"
                />
            </div>

            <div class="pwp-field">
                <label for="pwp_rss_description" class="pwp-label"><?php esc_html_e('Descripción del Feed RSS (opcional)', 'podcastwp'); ?></label>
                <input
                    type="text"
                    id="pwp_rss_description"
                    name="pwp_settings[security][rss_description]"
                    value="<?php echo esc_attr((string) ($s['rss_description'] ?? '')); ?>"
                    placeholder="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    class="pwp-input"
                />
            </div>
        </div>
        <?php
    }

    /**
     * Renderiza la tarjeta de Exportación / Importación JSON.
     */
    private function renderImportExportCard(): void
    {
        ?>
        <div class="pwp-admin-card">
            <h2 class="pwp-section-title"><?php esc_html_e('Exportar / Importar configuración (JSON)', 'podcastwp'); ?></h2>
            <div class="pwp-grid-fields">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pwp-field">
                    <input type="hidden" name="action" value="pwp_export_settings" />
                    <?php NonceGuard::field(NonceGuard::ACTION_IMPORT, '_pwp_import_nonce'); ?>
                    <p class="pwp-hint"><?php esc_html_e('Descarga un respaldo JSON con todos los ajustes y campos personalizados dinámicos.', 'podcastwp'); ?></p>
                    <div>
                        <button type="submit" class="button button-secondary">
                            <?php esc_html_e('Exportar configuración (.json)', 'podcastwp'); ?>
                        </button>
                    </div>
                </form>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" class="pwp-field">
                    <input type="hidden" name="action" value="pwp_import_settings" />
                    <?php NonceGuard::field(NonceGuard::ACTION_IMPORT, '_pwp_import_nonce'); ?>
                    <p class="pwp-hint"><?php esc_html_e('Restaura ajustes desde un archivo JSON exportado previamente desde PodcastWP.', 'podcastwp'); ?></p>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <input type="file" name="pwp_import_file" accept=".json,application/json" required />
                        <button type="submit" class="button button-secondary">
                            <?php esc_html_e('Importar JSON', 'podcastwp'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Muestra el aviso de guardado o importación si existe en transient.
     */
    private function renderNotice(): void
    {
        $key    = 'pwp_settings_notice_' . get_current_user_id();
        $notice = get_transient($key);

        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }

        delete_transient($key);

        $class = ($notice['type'] ?? 'success') === 'error' ? 'notice-error' : 'notice-success';
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html((string) $notice['message']) . '</p></div>';
    }

    /**
     * Sanitiza la sección General.
     *
     * @param array<string, mixed> $in Datos sin sanitizar.
     * @return array<string, mixed>
     */
    private static function sanitizeGeneralSection(array $in): array
    {
        $defaults     = Plugin::getDefaultSettings()['general'];
        $raw_networks = is_array($in['share_networks'] ?? null) ? $in['share_networks'] : [];

        $share_networks = [];
        foreach (array_keys($defaults['share_networks']) as $net) {
            $share_networks[$net] = Validator::bool($raw_networks[$net] ?? false);
        }

        return [
            'default_view'         => Validator::inList($in['default_view'] ?? 'grid', ['grid', 'list', 'compact'], 'grid'),
            'grid_columns'         => Validator::intRange($in['grid_columns'] ?? 3, 1, 6, 3),
            'per_page'             => Validator::intRange($in['per_page'] ?? 12, 1, 100, 12),
            'sticky_player'        => Validator::bool($in['sticky_player'] ?? false),
            'show_filter_types'    => Validator::bool($in['show_filter_types'] ?? false),
            'show_filter_campaign' => Validator::bool($in['show_filter_campaign'] ?? false),
            'show_filter_search'   => Validator::bool($in['show_filter_search'] ?? false),
            'show_view_switcher'   => Validator::bool($in['show_view_switcher'] ?? false),
            'text_play'       => Validator::text($in['text_play'] ?? $defaults['text_play'], 60),
            'text_pause'      => Validator::text($in['text_pause'] ?? $defaults['text_pause'], 60),
            'text_download'   => Validator::text($in['text_download'] ?? $defaults['text_download'], 60),
            'text_share'      => Validator::text($in['text_share'] ?? $defaults['text_share'], 60),
            'text_details'    => Validator::text($in['text_details'] ?? $defaults['text_details'], 60),
            'text_lyrics'     => Validator::text($in['text_lyrics'] ?? $defaults['text_lyrics'], 80),
            'text_search'     => Validator::text($in['text_search'] ?? $defaults['text_search'], 120),
            'text_all_filter' => Validator::text($in['text_all_filter'] ?? $defaults['text_all_filter'], 60),
            'text_no_results' => Validator::text($in['text_no_results'] ?? $defaults['text_no_results'], 180),
            'text_copied'     => Validator::text($in['text_copied'] ?? $defaults['text_copied'], 120),
            'share_networks'  => $share_networks,
        ];
    }

    /**
     * Sanitiza la sección Apariencia y Colores.
     *
     * @param array<string, mixed> $in Datos sin sanitizar.
     * @return array<string, mixed>
     */
    private static function sanitizeAppearanceSection(array $in): array
    {
        $defaults = Plugin::getDefaultSettings()['appearance'];
        $css      = isset($in['custom_css']) && is_scalar($in['custom_css'])
            ? wp_strip_all_tags((string) $in['custom_css'])
            : '';

        return [
            'theme_mode'     => Validator::inList($in['theme_mode'] ?? 'light', ['light', 'dark', 'auto'], 'light'),
            'primary_color'  => Validator::hexColor($in['primary_color'] ?? $defaults['primary_color'], '#1DB954'),
            'bg_color'       => Validator::hexColor($in['bg_color'] ?? $defaults['bg_color'], '#F6F7F9'),
            'card_color'     => Validator::hexColor($in['card_color'] ?? $defaults['card_color'], '#FFFFFF'),
            'text_primary'   => Validator::hexColor($in['text_primary'] ?? $defaults['text_primary'], '#141414'),
            'text_secondary' => Validator::hexColor($in['text_secondary'] ?? $defaults['text_secondary'], '#5C626A'),
            'title_size'     => Validator::intRange($in['title_size'] ?? 16, 12, 32, 16),
            'title_color'    => Validator::hexColor($in['title_color'] ?? $defaults['title_color'], '#141414'),
            'title_weight'   => Validator::inList($in['title_weight'] ?? '700', ['400', '500', '600', '700', '800'], '700'),
            'border_radius'  => Validator::intRange($in['border_radius'] ?? 12, 0, 32, 12),
            'custom_css'     => mb_substr($css, 0, 20000, 'UTF-8'),
        ];
    }

    /**
     * Sanitiza la sección Reproductor y Audio.
     *
     * @param array<string, mixed> $in Datos sin sanitizar.
     * @return array<string, mixed>
     */
    private static function sanitizePlayerSection(array $in): array
    {
        $raw_speeds = is_array($in['speeds'] ?? null) ? $in['speeds'] : [];
        $speeds     = [];
        foreach ($raw_speeds as $speed) {
            $s = (string) $speed;
            if (in_array($s, self::AVAILABLE_SPEEDS, true)) {
                $speeds[] = $s;
            }
        }
        if ($speeds === []) {
            $speeds = ['1'];
        }

        return [
            'enable_waveform'    => Validator::bool($in['enable_waveform'] ?? false),
            'allow_download'     => Validator::bool($in['allow_download'] ?? false),
            'autoplay_next'      => Validator::bool($in['autoplay_next'] ?? false),
            'show_counters'      => Validator::bool($in['show_counters'] ?? false),
            'show_new_badge'     => Validator::bool($in['show_new_badge'] ?? false),
            'new_badge_days'     => Validator::intRange($in['new_badge_days'] ?? 14, 1, 365, 14),
            'new_badge_text'     => Validator::text($in['new_badge_text'] ?? 'NUEVO', 30) ?: 'NUEVO',
            'speeds'             => array_values(array_unique($speeds)),
            'show_author'        => Validator::bool($in['show_author'] ?? false),
            'show_year'          => Validator::bool($in['show_year'] ?? false),
            'show_production'    => Validator::bool($in['show_production'] ?? false),
            'show_realization'   => Validator::bool($in['show_realization'] ?? false),
            'show_campaign'      => Validator::bool($in['show_campaign'] ?? false),
            'show_episode'       => Validator::bool($in['show_episode'] ?? false),
            'show_duration'      => Validator::bool($in['show_duration'] ?? false),
            'show_format'        => Validator::bool($in['show_format'] ?? false),
            'show_custom_fields' => Validator::bool($in['show_custom_fields'] ?? false),
            'show_lyrics'        => Validator::bool($in['show_lyrics'] ?? false),
        ];
    }

    /**
     * Sanitiza la sección global de Playlists.
     *
     * @param array<string, mixed> $in Datos sin sanitizar.
     * @return array<string, mixed>
     */
    public static function sanitizePlaylistSection(array $in): array
    {
        return [
            'show_cover'         => Validator::bool($in['show_cover'] ?? false),
            'show_badge'         => Validator::bool($in['show_badge'] ?? false),
            'show_filters'       => Validator::bool($in['show_filters'] ?? false),
            'show_sort'          => Validator::bool($in['show_sort'] ?? false),
            'show_view_switcher' => Validator::bool($in['show_view_switcher'] ?? false),
            'toolbar_position'   => Validator::inList($in['toolbar_position'] ?? 'hero', ['hero', 'below'], 'hero'),
            'default_view'       => Validator::inList($in['default_view'] ?? 'grid', ['grid', 'list', 'compact'], 'grid'),
            'per_page'           => Validator::intRange($in['per_page'] ?? 12, 0, 100, 12),
            'order_mode'         => Validator::inList($in['order_mode'] ?? 'manual', ['manual', 'date_desc', 'date_asc', 'title_asc', 'title_desc', 'year_desc', 'year_asc'], 'manual'),
            'hero_bg'            => Validator::hexColor($in['hero_bg'] ?? '#FFFFFF', '#FFFFFF'),
            'hero_accent'        => Validator::hexColor($in['hero_accent'] ?? '#1DB954', '#1DB954'),
            'title_size'         => Validator::intRange($in['title_size'] ?? 24, 14, 48, 24),
            'title_weight'       => Validator::inList($in['title_weight'] ?? '800', ['400', '500', '600', '700', '800'], '800'),
            'title_color'        => Validator::hexColor($in['title_color'] ?? '#141414', '#141414'),
            'desc_size'          => Validator::intRange($in['desc_size'] ?? 14, 11, 24, 14),
            'desc_weight'        => Validator::inList($in['desc_weight'] ?? '400', ['400', '500', '600', '700'], '400'),
            'desc_color'         => Validator::hexColor($in['desc_color'] ?? '#5C626A', '#5C626A'),
            'play_btn_text'      => Validator::text($in['play_btn_text'] ?? 'Reproducir todo', 60) ?: 'Reproducir todo',
            'play_btn_bg'        => Validator::hexColor($in['play_btn_bg'] ?? '#1DB954', '#1DB954'),
            'play_btn_color'     => Validator::hexColor($in['play_btn_color'] ?? '#08120B', '#08120B'),
            'play_btn_size'      => Validator::intRange($in['play_btn_size'] ?? 13, 11, 22, 13),
            'play_btn_weight'    => Validator::inList($in['play_btn_weight'] ?? '800', ['400', '500', '600', '700', '800'], '800'),
        ];
    }

    /**
     * Sanitiza la sección Seguridad y Avanzado.
     *
     * @param array<string, mixed> $in Datos sin sanitizar.
     * @return array<string, mixed>
     */
    private static function sanitizeSecuritySection(array $in): array
    {
        $raw_formats = is_array($in['allowed_formats'] ?? null) ? $in['allowed_formats'] : [];
        $formats     = [];
        foreach ($raw_formats as $ext) {
            $clean = strtolower(trim((string) $ext));
            if (array_key_exists($clean, MimeGuard::SUPPORTED_FORMATS)) {
                $formats[] = $clean;
            }
        }
        if ($formats === []) {
            $formats = ['mp3'];
        }

        $rss_slug = Validator::slug($in['rss_slug'] ?? 'podcastwp-feed');
        if ($rss_slug === '') {
            $rss_slug = 'podcastwp-feed';
        }

        return [
            'allowed_formats'    => array_values(array_unique($formats)),
            'anti_hotlink'       => Validator::bool($in['anti_hotlink'] ?? false),
            'clean_on_uninstall' => Validator::bool($in['clean_on_uninstall'] ?? false),
            'enable_schema'      => Validator::bool($in['enable_schema'] ?? false),
            'enable_rss'         => Validator::bool($in['enable_rss'] ?? false),
            'rss_slug'           => $rss_slug,
            'rss_title'          => Validator::text($in['rss_title'] ?? '', 160),
            'rss_description'    => Validator::text($in['rss_description'] ?? '', 300),
            'rss_author'         => Validator::text($in['rss_author'] ?? PWP_AUTHOR_NAME, 120),
        ];
    }
}
