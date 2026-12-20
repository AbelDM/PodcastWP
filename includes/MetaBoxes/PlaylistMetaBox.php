<?php
/**
 * Metabox de gestión de Playlists con carga en grupo (Media Library),
 * importación masiva de enlaces de Google Drive y selección de audios existentes.
 *
 * @package PodcastWP\MetaBoxes
 */

declare(strict_types=1);

namespace PodcastWP\MetaBoxes;

use PodcastWP\Core\Loader;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\PlaylistPostType;
use PodcastWP\Security\DriveHelper;
use PodcastWP\Security\MimeGuard;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Permite armar y reordenar playlists subiendo audios en grupo o pegando múltiples enlaces.
 */
final class PlaylistMetaBox
{
    public const META_TRACKS = '_pwp_playlist_tracks';

    /**
     * Registra metabox, guardado, assets y endpoints AJAX de carga en lote.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('add_meta_boxes', $this, 'addMetaBoxes', 10, 0);
        $loader->addAction('save_post_' . PlaylistPostType::POST_TYPE, $this, 'saveMetaBox', 10, 2);
        $loader->addAction('admin_enqueue_scripts', $this, 'enqueuePlaylistAssets', 15, 1);
        $loader->addAction('wp_ajax_pwp_playlist_bulk_local', $this, 'ajaxBulkCreateLocal', 10, 0);
        $loader->addAction('wp_ajax_pwp_playlist_bulk_links', $this, 'ajaxBulkCreateLinks', 10, 0);
    }

    /**
     * Registra el metabox en la pantalla de edición de pwp_playlist.
     */
    public function addMetaBoxes(): void
    {
        add_meta_box(
            'pwp_playlist_tracks_metabox',
            __('Pistas de la Playlist — Subida en grupo o por enlaces', 'podcastwp'),
            [$this, 'renderMetaBox'],
            PlaylistPostType::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * Carga wp.media, admin.css y admin.js también en pantallas de pwp_playlist.
     */
    public function enqueuePlaylistAssets(string $hook_suffix): void
    {
        $screen = get_current_screen();
        if ($screen === null || $screen->post_type !== PlaylistPostType::POST_TYPE) {
            return;
        }

        if (in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
            wp_enqueue_media();
        }

        wp_enqueue_style(
            'pwp-admin',
            PWP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            PWP_VERSION
        );

        wp_enqueue_script(
            'pwp-admin',
            PWP_PLUGIN_URL . 'assets/js/admin.js',
            [],
            PWP_VERSION,
            true
        );

        wp_localize_script(
            'pwp-admin',
            'pwpPlaylistConfig',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce'   => NonceGuard::create(NonceGuard::ACTION_AJAX_ADMIN),
                'i18n'    => [
                    'mediaTitle'   => __('Subir o seleccionar múltiples audios para la Playlist', 'podcastwp'),
                    'mediaButton'  => __('Añadir audios seleccionados', 'podcastwp'),
                    'processing'   => __('Procesando pistas...', 'podcastwp'),
                    'emptyLinks'   => __('Pega al menos un enlace de Google Drive (uno por línea).', 'podcastwp'),
                    'errorGeneric' => __('No se pudieron procesar algunos elementos.', 'podcastwp'),
                ],
            ]
        );
    }

    /**
     * Renderiza la interfaz del constructor de Playlist.
     */
    public function renderMetaBox(\WP_Post $post): void
    {
        NonceGuard::field(NonceGuard::ACTION_METABOX, '_pwp_playlist_nonce');

        $track_ids = self::getPlaylistTrackIds($post->ID);
        $existing  = get_posts([
            'post_type'      => AudioPostType::POST_TYPE,
            'post_status'    => ['publish', 'draft'],
            'posts_per_page' => 200,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ]);
        ?>
        <div class="pwp-playlist-builder" data-pwp-playlist-builder>
            <div class="pwp-info-banner" style="margin-bottom:16px;">
                <span class="dashicons dashicons-playlist-audio" aria-hidden="true"></span>
                <div>
                    <strong><?php esc_html_e('Shortcode de esta Playlist:', 'podcastwp'); ?></strong>
                    <code style="user-select:all;">[podcastwp playlist="<?php echo esc_attr((string) $post->ID); ?>"]</code>
                </div>
            </div>

            <div class="pwp-grid-fields" style="margin-bottom:18px;">
                <!-- 1. Subida en grupo desde Biblioteca de Medios -->
                <div class="pwp-media-box">
                    <h4 style="margin:0 0 8px;"><?php esc_html_e('1. Subir / Seleccionar audios en grupo (Local)', 'podcastwp'); ?></h4>
                    <p class="pwp-hint" style="margin:0 0 12px;">
                        <?php esc_html_e('Selecciona varios archivos de audio a la vez desde tu equipo o Biblioteca de Medios. Se crearán y añadirán automáticamente a la playlist.', 'podcastwp'); ?>
                    </p>
                    <button type="button" class="button button-primary pwp-btn-accent" id="pwp_playlist_bulk_local_btn">
                        <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                        <?php esc_html_e('Subir / Elegir múltiples audios', 'podcastwp'); ?>
                    </button>
                </div>

                <!-- 2. Añadir audios existentes -->
                <div class="pwp-media-box">
                    <h4 style="margin:0 0 8px;"><?php esc_html_e('2. Añadir audio existente de PodcastWP', 'podcastwp'); ?></h4>
                    <p class="pwp-hint" style="margin:0 0 12px;">
                        <?php esc_html_e('Reutiliza audios ya creados sin duplicar archivos.', 'podcastwp'); ?>
                    </p>
                    <div style="display:flex;gap:8px;">
                        <select id="pwp_playlist_existing_select" class="pwp-input">
                            <option value=""><?php esc_html_e('— Seleccionar un audio —', 'podcastwp'); ?></option>
                            <?php foreach ($existing as $audio) : ?>
                                <?php if ($audio instanceof \WP_Post) : ?>
                                    <option
                                        value="<?php echo esc_attr((string) $audio->ID); ?>"
                                        data-title="<?php echo esc_attr(get_the_title($audio->ID)); ?>"
                                        data-source="<?php echo esc_attr((string) get_post_meta($audio->ID, '_pwp_source_type', true) ?: 'local'); ?>"
                                        data-duration="<?php echo esc_attr((string) get_post_meta($audio->ID, '_pwp_duration', true)); ?>"
                                    >
                                        <?php echo esc_html(get_the_title($audio->ID) . ' (#' . $audio->ID . ')'); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button button-secondary" id="pwp_playlist_add_existing_btn">
                            <?php esc_html_e('Añadir', 'podcastwp'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 3. Añadir múltiples enlaces de Google Drive -->
            <div class="pwp-media-box" style="margin-bottom:18px;">
                <h4 style="margin:0 0 8px;"><?php esc_html_e('3. Añadir múltiples enlaces de Google Drive (uno por línea)', 'podcastwp'); ?></h4>
                <p class="pwp-hint" style="margin:0 0 8px;">
                    <?php esc_html_e('Puedes pegar solo la URL o usar el formato "Título de la pista | https://drive.google.com/file/d/.../view".', 'podcastwp'); ?>
                </p>
                <textarea
                    id="pwp_playlist_bulk_links_input"
                    rows="4"
                    class="pwp-input"
                    placeholder="Episodio 1 - Bienvenida | https://drive.google.com/file/d/1A2B3C4D5E6F.../view&#10;https://drive.google.com/open?id=9Z8Y7X6W5V4U..."
                ></textarea>
                <div style="display:flex;align-items:center;gap:12px;margin-top:10px;">
                    <button type="button" class="button button-secondary" id="pwp_playlist_bulk_links_btn">
                        <span class="dashicons dashicons-cloud" aria-hidden="true" style="margin-top:3px;"></span>
                        <?php esc_html_e('Añadir enlaces en lote', 'podcastwp'); ?>
                    </button>
                    <span id="pwp_playlist_status" class="pwp-hint" aria-live="polite"></span>
                </div>
            </div>

            <!-- Lista ordenada de pistas de la playlist -->
            <h4 class="pwp-section-title"><?php esc_html_e('Orden de pistas en la Playlist', 'podcastwp'); ?></h4>
            <div id="pwp_playlist_tracks_list" class="pwp-playlist-list">
                <?php if ($track_ids === []) : ?>
                    <div class="pwp-empty-state pwp-playlist-empty">
                        <p><?php esc_html_e('Esta playlist aún no tiene pistas. Sube audios en grupo, pega enlaces de Google Drive o selecciona audios existentes arriba.', 'podcastwp'); ?></p>
                    </div>
                <?php else : ?>
                    <?php foreach ($track_ids as $tid) : ?>
                        <?php
                        $audio_post = get_post($tid);
                        if (!$audio_post instanceof \WP_Post || $audio_post->post_type !== AudioPostType::POST_TYPE) {
                            continue;
                        }
                        $src = (string) get_post_meta($tid, '_pwp_source_type', true) ?: 'local';
                        $dur = (string) get_post_meta($tid, '_pwp_duration', true);
                        ?>
                        <div class="pwp-playlist-item" data-track-id="<?php echo esc_attr((string) $tid); ?>">
                            <input type="hidden" name="pwp_playlist_tracks[]" value="<?php echo esc_attr((string) $tid); ?>" />
                            <div class="pwp-playlist-item__info">
                                <strong><?php echo esc_html(get_the_title($tid)); ?></strong>
                                <span class="pwp-badge pwp-badge--muted">
                                    <?php echo $src === 'gdrive' ? 'Google Drive' : esc_html__('Local', 'podcastwp'); ?>
                                </span>
                                <?php if ($dur !== '') : ?>
                                    <span class="pwp-hint"><?php echo esc_html($dur); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="pwp-builder-row__actions">
                                <a href="<?php echo esc_url((string) get_edit_post_link($tid)); ?>" target="_blank" class="button button-small"><?php esc_html_e('Editar', 'podcastwp'); ?></a>
                                <button type="button" class="button button-small" data-pwp-pl-move="up" title="<?php esc_attr_e('Subir', 'podcastwp'); ?>">↑</button>
                                <button type="button" class="button button-small" data-pwp-pl-move="down" title="<?php esc_attr_e('Bajar', 'podcastwp'); ?>">↓</button>
                                <button type="button" class="button button-small button-link-delete" data-pwp-pl-remove title="<?php esc_attr_e('Quitar de la playlist', 'podcastwp'); ?>">✕</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Guarda el orden de las pistas asociadas a la playlist.
     */
    public function saveMetaBox(int $post_id, \WP_Post $post): void
    {
        if ($post->post_type !== PlaylistPostType::POST_TYPE) {
            return;
        }

        if (NonceGuard::shouldSkipSave($post_id)) {
            return;
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_METABOX, '_pwp_playlist_nonce')) {
            return;
        }

        if (!NonceGuard::canEditAudio($post_id)) {
            return;
        }

        $raw_ids = isset($_POST['pwp_playlist_tracks']) && is_array($_POST['pwp_playlist_tracks'])
            ? $_POST['pwp_playlist_tracks']
            : [];

        $clean_ids = [];
        foreach ($raw_ids as $raw_id) {
            $aid = absint($raw_id);
            if ($aid > 0 && get_post_type($aid) === AudioPostType::POST_TYPE && !in_array($aid, $clean_ids, true)) {
                $clean_ids[] = $aid;
            }
        }

        update_post_meta($post_id, self::META_TRACKS, $clean_ids);
    }

    /**
     * AJAX: Crea posts pwp_audio en lote a partir de múltiples archivos seleccionados en wp.media.
     */
    public function ajaxBulkCreateLocal(): void
    {
        if (!current_user_can('edit_posts') || !NonceGuard::verifyAjax(NonceGuard::ACTION_AJAX_ADMIN, 'nonce')) {
            wp_send_json_error(['message' => __('No autorizado.', 'podcastwp')], 403);
        }

        $raw_items = isset($_POST['attachments']) ? wp_unslash($_POST['attachments']) : '';
        $items     = is_string($raw_items) ? json_decode($raw_items, true) : (is_array($raw_items) ? $raw_items : []);

        if (!is_array($items) || $items === []) {
            wp_send_json_error(['message' => __('No se recibieron archivos.', 'podcastwp')], 400);
        }

        $created = [];
        $errors  = [];

        foreach ($items as $item) {
            $att_id = is_array($item) ? absint($item['id'] ?? 0) : absint($item);
            if ($att_id <= 0) {
                continue;
            }

            $validation = MimeGuard::validateAttachment($att_id);
            if (!$validation['valid']) {
                $errors[] = $validation['error'];
                continue;
            }

            $title = is_array($item) && !empty($item['title'])
                ? Validator::text($item['title'], 200)
                : Validator::text(get_the_title($att_id) ?: basename($validation['path']), 200);
            $duration = is_array($item) ? Validator::duration($item['duration'] ?? '') : '';

            $new_id = wp_insert_post([
                'post_type'   => AudioPostType::POST_TYPE,
                'post_status' => 'publish',
                'post_title'  => $title,
            ], true);

            if (is_wp_error($new_id)) {
                $errors[] = $new_id->get_error_message();
                continue;
            }

            update_post_meta((int) $new_id, '_pwp_source_type', 'local');
            update_post_meta((int) $new_id, '_pwp_attachment_id', $att_id);
            update_post_meta((int) $new_id, '_pwp_format', strtoupper($validation['ext']));
            update_post_meta((int) $new_id, '_pwp_file_size', (string) size_format($validation['size'], 1));
            update_post_meta((int) $new_id, '_pwp_download_mode', 'inherit');
            if ($duration !== '') {
                update_post_meta((int) $new_id, '_pwp_duration', $duration);
            }

            $created[] = [
                'id'       => (int) $new_id,
                'title'    => $title,
                'source'   => 'local',
                'duration' => $duration,
                'editUrl'  => (string) get_edit_post_link((int) $new_id, 'raw'),
            ];
        }

        wp_send_json_success([
            'tracks' => $created,
            'errors' => $errors,
        ]);
    }

    /**
     * AJAX: Crea posts pwp_audio en lote desde múltiples enlaces públicos de Google Drive.
     */
    public function ajaxBulkCreateLinks(): void
    {
        if (!current_user_can('edit_posts') || !NonceGuard::verifyAjax(NonceGuard::ACTION_AJAX_ADMIN, 'nonce')) {
            wp_send_json_error(['message' => __('No autorizado.', 'podcastwp')], 403);
        }

        $raw_text = isset($_POST['links']) ? (string) wp_unslash($_POST['links']) : '';
        $lines    = preg_split('/\r\n|\r|\n/', trim($raw_text));

        if (!is_array($lines) || $lines === []) {
            wp_send_json_error(['message' => __('No se recibieron enlaces.', 'podcastwp')], 400);
        }

        $created = [];
        $errors  = [];
        $counter = 1;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $title = '';
            $url   = $line;

            if (str_contains($line, '|')) {
                [$left, $right] = array_map('trim', explode('|', $line, 2));
                $title          = Validator::text($left, 200);
                $url            = $right;
            }

            $parsed = DriveHelper::parse($url);
            if (!$parsed['valid']) {
                $errors[] = sprintf('%s (%s)', $parsed['error'], $url);
                continue;
            }

            if ($title === '') {
                $title = sprintf(__('Pista de Drive #%d', 'podcastwp'), $counter);
            }
            $counter++;

            $new_id = wp_insert_post([
                'post_type'   => AudioPostType::POST_TYPE,
                'post_status' => 'publish',
                'post_title'  => $title,
            ], true);

            if (is_wp_error($new_id)) {
                $errors[] = $new_id->get_error_message();
                continue;
            }

            update_post_meta((int) $new_id, '_pwp_source_type', 'gdrive');
            update_post_meta((int) $new_id, '_pwp_gdrive_url', Validator::url($url));
            update_post_meta((int) $new_id, '_pwp_gdrive_file_id', $parsed['file_id']);
            update_post_meta((int) $new_id, '_pwp_download_mode', 'inherit');

            $created[] = [
                'id'       => (int) $new_id,
                'title'    => $title,
                'source'   => 'gdrive',
                'duration' => '',
                'editUrl'  => (string) get_edit_post_link((int) $new_id, 'raw'),
            ];
        }

        wp_send_json_success([
            'tracks' => $created,
            'errors' => $errors,
        ]);
    }

    /**
     * Devuelve los IDs ordenados de pistas pertenecientes a una playlist.
     *
     * @return array<int, int>
     */
    public static function getPlaylistTrackIds(int $playlist_id): array
    {
        $ids = get_post_meta($playlist_id, self::META_TRACKS, true);
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_filter(array_map('absint', $ids), static fn (int $id): bool => $id > 0));
    }
}
