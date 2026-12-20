<?php
/**
 * Página "Acerca del Autor" en PodcastWP > Acerca del Autor.
 *
 * Muestra la información profesional de Abel Daza, versión del plugin,
 * diagnóstico rápido y botón de soporte directo por WhatsApp.
 *
 * @package PodcastWP\Admin
 */

declare(strict_types=1);

namespace PodcastWP\Admin;

use PodcastWP\Core\Activator;
use PodcastWP\Core\Loader;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\NonceGuard;

defined('ABSPATH') || exit;

/**
 * Renderiza la pantalla PodcastWP > Acerca del Autor.
 */
final class AuthorPage
{
    public const MENU_SLUG = 'pwp-author';

    /**
     * Registra el submenú bajo PodcastWP.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('admin_menu', $this, 'registerMenu', 40, 0);
    }

    /**
     * Agrega la página Acerca del Autor al menú de PodcastWP.
     */
    public function registerMenu(): void
    {
        add_submenu_page(
            'edit.php?post_type=' . AudioPostType::POST_TYPE,
            __('Acerca del Autor — PodcastWP', 'podcastwp'),
            __('Acerca del Autor', 'podcastwp'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'renderPage']
        );
    }

    /**
     * Renderiza la información del autor, soporte WhatsApp y guía rápida.
     */
    public function renderPage(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('Acceso denegado.', 'podcastwp'), 403);
        }

        global $wp_version, $wpdb;

        $table_name   = Activator::getAnalyticsTableName();
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name;
        ?>
        <div class="wrap pwp-admin-wrap">
            <div class="pwp-admin-header">
                <div>
                    <h1>
                        <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
                        <?php esc_html_e('Acerca del Autor', 'podcastwp'); ?>
                    </h1>
                    <p class="pwp-admin-header__subtitle">
                        <?php esc_html_e('Soporte técnico oficial, desarrollo a medida y documentación rápida de PodcastWP.', 'podcastwp'); ?>
                    </p>
                </div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <a
                        href="<?php echo esc_url(\PodcastWP\Updater\GitHubUpdater::getManualCheckUrl(admin_url('edit.php?post_type=' . AudioPostType::POST_TYPE . '&page=' . self::MENU_SLUG))); ?>"
                        class="button button-secondary"
                    >
                        <span class="dashicons dashicons-update" aria-hidden="true" style="margin-top:3px;"></span>
                        <?php esc_html_e('Buscar actualizaciones', 'podcastwp'); ?>
                    </a>
                    <span class="pwp-version-pill">PodcastWP v<?php echo esc_html(PWP_VERSION); ?></span>
                </div>
            </div>

            <div class="pwp-author-grid">
                <section class="pwp-admin-card pwp-author-card">
                    <div class="pwp-author-card__top">
                        <div class="pwp-author-avatar" aria-hidden="true">AD</div>
                        <div>
                            <h2 class="pwp-author-name"><?php echo esc_html(PWP_AUTHOR_NAME); ?></h2>
                            <p class="pwp-author-role">
                                <?php esc_html_e('Arquitecto de Software & Desarrollador Principal de WordPress', 'podcastwp'); ?>
                            </p>
                        </div>
                    </div>

                    <p class="pwp-author-bio">
                        <?php
                        esc_html_e(
                            'Especialista en desarrollo de plugins profesionales para WordPress, arquitectura PHP moderna (8.2+), optimización de rendimiento, seguridad y soluciones multimedia a medida para medios, creadores, emisoras y campañas.',
                            'podcastwp'
                        );
                        ?>
                    </p>

                    <div class="pwp-author-meta">
                        <div>
                            <span><?php esc_html_e('Plugin', 'podcastwp'); ?></span>
                            <strong>PodcastWP v<?php echo esc_html(PWP_VERSION); ?></strong>
                        </div>
                        <div>
                            <span><?php esc_html_e('WhatsApp / Soporte', 'podcastwp'); ?></span>
                            <strong><?php echo esc_html(PWP_AUTHOR_WHATSAPP_NUMBER); ?></strong>
                        </div>
                        <div>
                            <span><?php esc_html_e('Repositorio Oficial', 'podcastwp'); ?></span>
                            <a href="https://github.com/AbelDM/PodcastWP" target="_blank" rel="noopener noreferrer">
                                github.com/AbelDM/PodcastWP
                            </a>
                        </div>
                    </div>

                    <div class="pwp-author-cta">
                        <a
                            href="<?php echo esc_url(PWP_AUTHOR_WHATSAPP_URL); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="pwp-whatsapp-btn"
                        >
                            <span class="dashicons dashicons-whatsapp" aria-hidden="true"></span>
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: número de WhatsApp */
                                    __('Contactar por WhatsApp (%s)', 'podcastwp'),
                                    PWP_AUTHOR_WHATSAPP_NUMBER
                                )
                            );
                            ?>
                        </a>
                    </div>
                </section>

                <aside class="pwp-admin-card">
                    <h2 class="pwp-section-title"><?php esc_html_e('Guía rápida de Shortcode', 'podcastwp'); ?></h2>
                    <p class="pwp-hint"><?php esc_html_e('Inserta el reproductor estilo Spotify en cualquier página o entrada:', 'podcastwp'); ?></p>

                    <div class="pwp-shortcode-list">
                        <div>
                            <small><?php esc_html_e('Galería completa con filtros AJAX:', 'podcastwp'); ?></small>
                            <code>[podcastwp]</code>
                        </div>
                        <div>
                            <small><?php esc_html_e('Filtrado por tipo, campaña y vista:', 'podcastwp'); ?></small>
                            <code>[podcastwp tipo="podcast" campana="temporada-1" vista="list" limite="10"]</code>
                        </div>
                        <div>
                            <small><?php esc_html_e('Un solo audio destacado:', 'podcastwp'); ?></small>
                            <code>[podcastwp id="123" tema="dark"]</code>
                        </div>
                    </div>

                    <div class="pwp-divider"></div>
                    <h2 class="pwp-section-title"><?php esc_html_e('Estado del entorno', 'podcastwp'); ?></h2>
                    <ul class="pwp-env-list">
                        <li>
                            <span>PHP:</span>
                            <strong><?php echo esc_html(PHP_VERSION); ?></strong>
                        </li>
                        <li>
                            <span>WordPress:</span>
                            <strong><?php echo esc_html((string) $wp_version); ?></strong>
                        </li>
                        <li>
                            <span><?php esc_html_e('Tabla pwp_analytics:', 'podcastwp'); ?></span>
                            <span class="pwp-badge <?php echo $table_exists ? 'pwp-badge--success' : 'pwp-badge--error'; ?>">
                                <?php echo $table_exists ? esc_html__('Activa', 'podcastwp') : esc_html__('No encontrada', 'podcastwp'); ?>
                            </span>
                        </li>
                    </ul>
                </aside>
            </div>
        </div>
        <?php
    }
}
