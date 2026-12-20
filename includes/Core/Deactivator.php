<?php
/**
 * Rutina de desactivación de PodcastWP.
 *
 * @package PodcastWP\Core
 */

declare(strict_types=1);

namespace PodcastWP\Core;

defined('ABSPATH') || exit;

/**
 * Limpia transients temporales y refresca reglas de reescritura al desactivar.
 */
final class Deactivator
{
    /**
     * Ejecuta la desactivación del plugin.
     *
     * @param bool $network_wide Si se desactivó para toda la red Multisite.
     */
    public static function deactivate(bool $network_wide = false): void
    {
        if (is_multisite() && $network_wide) {
            $site_ids = get_sites(['fields' => 'ids']);
            foreach ($site_ids as $site_id) {
                switch_to_blog((int) $site_id);
                self::deactivateSingleSite();
                restore_current_blog();
            }

            return;
        }

        self::deactivateSingleSite();
    }

    /**
     * Limpieza para un sitio individual.
     */
    private static function deactivateSingleSite(): void
    {
        delete_transient('pwp_github_update_info');
        delete_transient('pwp_analytics_summary');

        flush_rewrite_rules();
    }
}
