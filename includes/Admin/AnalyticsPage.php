<?php
/**
 * Panel de Analítica local de PodcastWP con filtros por rango y exportación CSV.
 *
 * @package PodcastWP\Admin
 */

declare(strict_types=1);

namespace PodcastWP\Admin;

use PodcastWP\Core\Activator;
use PodcastWP\Core\Loader;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Muestra métricas de reproducciones, descargas y compartidos desde pwp_analytics.
 */
final class AnalyticsPage
{
    public const MENU_SLUG = 'pwp-analytics';

    /**
     * Registra el submenú de Analítica y el endpoint de exportación CSV.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('admin_menu', $this, 'registerMenu', 30, 0);
        $loader->addAction('admin_post_pwp_export_analytics_csv', $this, 'handleExportCsv', 10, 0);
    }

    /**
     * Agrega PodcastWP > Analítica al menú de administración.
     */
    public function registerMenu(): void
    {
        add_submenu_page(
            'edit.php?post_type=' . AudioPostType::POST_TYPE,
            __('Analítica — PodcastWP', 'podcastwp'),
            __('Analítica', 'podcastwp'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'renderPage']
        );
    }

    /**
     * Renderiza el panel de KPIs, Top Audios y actividad reciente.
     */
    public function renderPage(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('Acceso denegado.', 'podcastwp'), 403);
        }

        $range = Validator::inList(
            isset($_GET['range']) ? wp_unslash($_GET['range']) : '30',
            ['7', '30', '90', 'all'],
            '30'
        );

        $summary  = $this->getSummaryStats($range);
        $top_rows = $this->getTopAudios($range, 20);
        $recent   = $this->getRecentEvents(20);
        $base_url = admin_url('edit.php?post_type=' . AudioPostType::POST_TYPE . '&page=' . self::MENU_SLUG);

        $ranges = [
            '7'   => __('Últimos 7 días', 'podcastwp'),
            '30'  => __('Últimos 30 días', 'podcastwp'),
            '90'  => __('Últimos 90 días', 'podcastwp'),
            'all' => __('Todo el historial', 'podcastwp'),
        ];
        ?>
        <div class="wrap pwp-admin-wrap">
            <div class="pwp-admin-header">
                <div>
                    <h1>
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                        <?php esc_html_e('PodcastWP — Analítica Local', 'podcastwp'); ?>
                    </h1>
                    <p class="pwp-admin-header__subtitle">
                        <?php esc_html_e('Métricas privadas almacenadas en tu base de datos (IP anonimizada con wp_hash, sin rastreadores externos).', 'podcastwp'); ?>
                    </p>
                </div>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="pwp_export_analytics_csv" />
                    <input type="hidden" name="range" value="<?php echo esc_attr($range); ?>" />
                    <?php NonceGuard::field(NonceGuard::ACTION_AJAX_ADMIN, '_pwp_csv_nonce'); ?>
                    <button type="submit" class="button button-primary pwp-btn-accent">
                        <span class="dashicons dashicons-download" aria-hidden="true"></span>
                        <?php esc_html_e('Exportar CSV', 'podcastwp'); ?>
                    </button>
                </form>
            </div>

            <nav class="pwp-settings-tabs" aria-label="<?php esc_attr_e('Periodo de analítica', 'podcastwp'); ?>">
                <?php foreach ($ranges as $key => $label) : ?>
                    <a
                        href="<?php echo esc_url(add_query_arg('range', $key, $base_url)); ?>"
                        class="pwp-settings-tab<?php echo $range === $key ? ' is-active' : ''; ?>"
                    >
                        <?php echo esc_html($label); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- KPIs -->
            <div class="pwp-grid-fields pwp-grid-fields--5" style="margin-bottom:20px;">
                <div class="pwp-admin-card" style="margin:0;">
                    <span class="pwp-hint"><?php esc_html_e('Vistas', 'podcastwp'); ?></span>
                    <div style="font-size:28px;font-weight:800;margin-top:6px;color:#f59e0b;">
                        <?php echo esc_html(number_format_i18n($summary['view'])); ?>
                    </div>
                </div>
                <div class="pwp-admin-card" style="margin:0;">
                    <span class="pwp-hint"><?php esc_html_e('Reproducciones', 'podcastwp'); ?></span>
                    <div style="font-size:28px;font-weight:800;margin-top:6px;color:#1db954;">
                        <?php echo esc_html(number_format_i18n($summary['play'])); ?>
                    </div>
                </div>
                <div class="pwp-admin-card" style="margin:0;">
                    <span class="pwp-hint"><?php esc_html_e('Descargas', 'podcastwp'); ?></span>
                    <div style="font-size:28px;font-weight:800;margin-top:6px;color:#2271b1;">
                        <?php echo esc_html(number_format_i18n($summary['download'])); ?>
                    </div>
                </div>
                <div class="pwp-admin-card" style="margin:0;">
                    <span class="pwp-hint"><?php esc_html_e('Compartidos', 'podcastwp'); ?></span>
                    <div style="font-size:28px;font-weight:800;margin-top:6px;color:#8c52ff;">
                        <?php echo esc_html(number_format_i18n($summary['share'])); ?>
                    </div>
                </div>
                <div class="pwp-admin-card" style="margin:0;">
                    <span class="pwp-hint"><?php esc_html_e('Audios activos', 'podcastwp'); ?></span>
                    <div style="font-size:28px;font-weight:800;margin-top:6px;">
                        <?php echo esc_html(number_format_i18n($summary['unique_audios'])); ?>
                    </div>
                </div>
            </div>

            <!-- Top Audios -->
            <div class="pwp-admin-card">
                <h2 class="pwp-section-title"><?php esc_html_e('Audios más escuchados y descargados', 'podcastwp'); ?></h2>
                <?php if ($top_rows === []) : ?>
                    <p class="pwp-hint"><?php esc_html_e('Aún no hay registros de actividad en este periodo.', 'podcastwp'); ?></p>
                <?php else : ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Audio / Playlist', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Vistas', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Reproducciones', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Descargas', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Compartidos', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Última actividad', 'podcastwp'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_rows as $row) : ?>
                                <?php
                                $audio_id  = (int) $row['audio_id'];
                                $title     = get_the_title($audio_id);
                                $edit_link = get_edit_post_link($audio_id);
                                ?>
                                <tr>
                                    <td>
                                        <?php if ($edit_link) : ?>
                                            <a href="<?php echo esc_url($edit_link); ?>">
                                                <strong><?php echo esc_html($title !== '' ? $title : '#' . $audio_id); ?></strong>
                                            </a>
                                        <?php else : ?>
                                            <strong><?php echo esc_html($title !== '' ? $title : '#' . $audio_id); ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row['views'])); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row['plays'])); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row['downloads'])); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row['shares'])); ?></td>
                                    <td><?php echo esc_html((string) $row['last_event']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Actividad reciente -->
            <div class="pwp-admin-card">
                <h2 class="pwp-section-title"><?php esc_html_e('Eventos recientes', 'podcastwp'); ?></h2>
                <?php if ($recent === []) : ?>
                    <p class="pwp-hint"><?php esc_html_e('Sin eventos registrados todavía.', 'podcastwp'); ?></p>
                <?php else : ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Fecha y hora', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Audio', 'podcastwp'); ?></th>
                                <th><?php esc_html_e('Evento', 'podcastwp'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent as $ev) : ?>
                                <?php
                                $aid   = (int) $ev['audio_id'];
                                $etype = (string) $ev['event_type'];
                                $label = match ($etype) {
                                    'view'     => __('Vista', 'podcastwp'),
                                    'download' => __('Descarga', 'podcastwp'),
                                    'share'    => __('Compartido', 'podcastwp'),
                                    default    => __('Reproducción', 'podcastwp'),
                                };
                                ?>
                                <tr>
                                    <td><?php echo esc_html((string) $ev['created_at']); ?></td>
                                    <td><?php echo esc_html(get_the_title($aid) ?: '#' . $aid); ?></td>
                                    <td><span class="pwp-badge pwp-badge--muted"><?php echo esc_html($label); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Exporta los datos de analítica a un archivo CSV seguro (con BOM UTF-8 y protección contra CSV Injection).
     */
    public function handleExportCsv(): void
    {
        if (!NonceGuard::canManageOptions()) {
            wp_die(esc_html__('No tienes permisos para exportar analítica.', 'podcastwp'), 403);
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_AJAX_ADMIN, '_pwp_csv_nonce')) {
            wp_die(esc_html__('Nonce de seguridad inválido.', 'podcastwp'), 403);
        }

        $range = Validator::inList(
            isset($_POST['range']) ? wp_unslash($_POST['range']) : 'all',
            ['7', '30', '90', 'all'],
            'all'
        );

        $rows     = $this->getTopAudios($range, 1000);
        $filename = 'podcastwp-analytics-' . $range . '-' . gmdate('Y-m-d') . '.csv';

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            exit;
        }

        // BOM UTF-8 para compatibilidad directa con Microsoft Excel.
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, ['ID', 'Audio', 'Vistas', 'Reproducciones', 'Descargas', 'Compartidos', 'Ultima Actividad']);

        foreach ($rows as $row) {
            $audio_id = (int) $row['audio_id'];
            $title    = $this->escapeCsvFormula(get_the_title($audio_id) ?: ('#' . $audio_id));

            fputcsv($output, [
                $audio_id,
                $title,
                (int) $row['views'],
                (int) $row['plays'],
                (int) $row['downloads'],
                (int) $row['shares'],
                (string) $row['last_event'],
            ]);
        }

        fclose($output);
        exit;
    }

    /**
     * Calcula los totales KPI para el rango seleccionado.
     *
     * @return array{play: int, download: int, share: int, unique_audios: int}
     */
    private function getSummaryStats(string $range): array
    {
        global $wpdb;

        $table = Activator::getAnalyticsTableName();
        $since = $this->getSinceDate($range);

        if ($since !== null) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT event_type, COUNT(id) AS total FROM `{$table}` WHERE created_at >= %s GROUP BY event_type",
                    $since
                ),
                ARRAY_A
            );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $unique = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT audio_id) FROM `{$table}` WHERE created_at >= %s",
                    $since
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                "SELECT event_type, COUNT(id) AS total FROM `{$table}` GROUP BY event_type",
                ARRAY_A
            );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $unique = (int) $wpdb->get_var("SELECT COUNT(DISTINCT audio_id) FROM `{$table}`");
        }

        $stats = [
            'view'          => 0,
            'play'          => 0,
            'download'      => 0,
            'share'         => 0,
            'unique_audios' => $unique,
        ];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $type = (string) ($row['event_type'] ?? '');
                if (isset($stats[$type])) {
                    $stats[$type] = (int) ($row['total'] ?? 0);
                }
            }
        }

        return $stats;
    }

    /**
     * Obtiene el ranking de audios agrupados por métricas.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getTopAudios(string $range, int $limit): array
    {
        global $wpdb;

        $table = Activator::getAnalyticsTableName();
        $since = $this->getSinceDate($range);

        if ($since !== null) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT audio_id,
                        SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) AS views,
                        SUM(CASE WHEN event_type = 'play' THEN 1 ELSE 0 END) AS plays,
                        SUM(CASE WHEN event_type = 'download' THEN 1 ELSE 0 END) AS downloads,
                        SUM(CASE WHEN event_type = 'share' THEN 1 ELSE 0 END) AS shares,
                        MAX(created_at) AS last_event
                    FROM `{$table}`
                    WHERE created_at >= %s
                    GROUP BY audio_id
                    ORDER BY plays DESC, views DESC, downloads DESC
                    LIMIT %d",
                    $since,
                    $limit
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT audio_id,
                        SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) AS views,
                        SUM(CASE WHEN event_type = 'play' THEN 1 ELSE 0 END) AS plays,
                        SUM(CASE WHEN event_type = 'download' THEN 1 ELSE 0 END) AS downloads,
                        SUM(CASE WHEN event_type = 'share' THEN 1 ELSE 0 END) AS shares,
                        MAX(created_at) AS last_event
                    FROM `{$table}`
                    GROUP BY audio_id
                    ORDER BY plays DESC, views DESC, downloads DESC
                    LIMIT %d",
                    $limit
                ),
                ARRAY_A
            );
        }

        return is_array($results) ? $results : [];
    }

    /**
     * Obtiene los eventos más recientes.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getRecentEvents(int $limit): array
    {
        global $wpdb;

        $table = Activator::getAnalyticsTableName();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT audio_id, event_type, created_at FROM `{$table}` ORDER BY id DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );

        return is_array($results) ? $results : [];
    }

    /**
     * Devuelve la fecha límite SQL para el filtro de días.
     */
    private function getSinceDate(string $range): ?string
    {
        if ($range === 'all') {
            return null;
        }

        $days = max(1, (int) $range);

        return gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));
    }

    /**
     * Protege celdas CSV contra inyección de fórmulas en Excel (=, +, -, @).
     */
    private function escapeCsvFormula(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
