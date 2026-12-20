<?php
/**
 * Metabox principal con pestañas para el CPT pwp_audio.
 *
 * Gestiona las 4 pestañas:
 * 1. Archivo y Reproducción (Local Media Library + Google Drive)
 * 2. Detalles del Audio (créditos, descripción con marcas de tiempo, episodio)
 * 3. Letra / Transcripción (estilo Spotify Lyrics)
 * 4. Campos Personalizados Dinámicos
 *
 * @package PodcastWP\MetaBoxes
 */

declare(strict_types=1);

namespace PodcastWP\MetaBoxes;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\PostTypes\AudioTaxonomies;
use PodcastWP\PostTypes\PlaylistPostType;
use PodcastWP\Security\DriveHelper;
use PodcastWP\Security\MimeGuard;
use PodcastWP\Security\NonceGuard;
use PodcastWP\Security\Validator;

defined('ABSPATH') || exit;

/**
 * Registra, renderiza y guarda de forma segura los metadatos de cada audio.
 */
final class AudioMetaBox
{
    private const METABOX_ID = 'pwp_audio_details_metabox';

    /**
     * Registra los hooks del metabox y los assets condicionales de administración.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('add_meta_boxes', $this, 'addMetaBoxes', 10, 0);
        $loader->addAction('save_post_' . AudioPostType::POST_TYPE, $this, 'saveMetaBox', 10, 2);
        $loader->addAction('admin_enqueue_scripts', $this, 'enqueueAdminAssets', 10, 1);
        $loader->addAction('admin_notices', $this, 'renderAdminValidationNotices', 10, 0);
    }

    /**
     * Registra el metabox en la pantalla de edición de pwp_audio.
     */
    public function addMetaBoxes(): void
    {
        add_meta_box(
            self::METABOX_ID,
            __('Configuración y Detalles del Audio — PodcastWP', 'podcastwp'),
            [$this, 'renderMetaBox'],
            AudioPostType::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * Carga CSS/JS de administración únicamente en pantallas de PodcastWP.
     */
    public function enqueueAdminAssets(string $hook_suffix): void
    {
        $screen = get_current_screen();
        if ($screen === null) {
            return;
        }

        $is_audio_screen = $screen->post_type === AudioPostType::POST_TYPE;
        $is_pwp_page     = str_contains($hook_suffix, 'pwp-');

        if (!$is_audio_screen && !$is_pwp_page) {
            return;
        }

        if ($is_audio_screen && in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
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
            'pwpAdminConfig',
            [
                'allowedFormats' => MimeGuard::getAllowedExtensions(),
                'i18n'           => [
                    'mediaTitle'        => __('Seleccionar o subir archivo de audio', 'podcastwp'),
                    'mediaButton'       => __('Usar este audio', 'podcastwp'),
                    'invalidExt'        => __('Formato no permitido. Formatos válidos:', 'podcastwp'),
                    'driveValid'        => __('Enlace válido de Google Drive. ID detectado:', 'podcastwp'),
                    'driveInvalid'      => __('Enlace no válido. Pega una URL pública de drive.google.com o docs.google.com.', 'podcastwp'),
                    'detectingDuration' => __('Detectando duración...', 'podcastwp'),
                    'confirmDeleteRow'  => __('¿Eliminar este campo personalizado?', 'podcastwp'),
                    'fieldLabel'        => __('Etiqueta del campo', 'podcastwp'),
                    'fieldKey'          => __('Clave interna (slug)', 'podcastwp'),
                    'fieldPlaceholder'  => __('Placeholder opcional', 'podcastwp'),
                    'showInPlayer'      => __('Mostrar en reproductor', 'podcastwp'),
                    'requiredField'     => __('Obligatorio', 'podcastwp'),
                ],
                'fieldTypes'     => CustomFieldsManager::getSupportedTypes(),
            ]
        );
    }

    /**
     * Renderiza las 4 pestañas del metabox.
     */
    public function renderMetaBox(\WP_Post $post): void
    {
        NonceGuard::field(NonceGuard::ACTION_METABOX, '_pwp_nonce');

        $meta           = self::getAudioMeta($post->ID);
        $allowed_labels = strtoupper(implode(', ', MimeGuard::getAllowedExtensions()));
        ?>
        <div class="pwp-metabox" data-pwp-tabs>
            <nav class="pwp-tabs-nav" role="tablist" aria-label="<?php esc_attr_e('Secciones del audio', 'podcastwp'); ?>">
                <button type="button" class="pwp-tab-btn is-active" role="tab" aria-selected="true" data-pwp-tab="source">
                    <span class="dashicons dashicons-format-audio" aria-hidden="true"></span>
                    <?php esc_html_e('Archivo y Reproducción', 'podcastwp'); ?>
                </button>
                <button type="button" class="pwp-tab-btn" role="tab" aria-selected="false" data-pwp-tab="details">
                    <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                    <?php esc_html_e('Detalles del Audio', 'podcastwp'); ?>
                </button>
                <button type="button" class="pwp-tab-btn" role="tab" aria-selected="false" data-pwp-tab="lyrics">
                    <span class="dashicons dashicons-editor-alignleft" aria-hidden="true"></span>
                    <?php esc_html_e('Letra / Transcripción', 'podcastwp'); ?>
                </button>
            </nav>

            <!-- PESTANA 1: ARCHIVO Y REPRODUCCIÓN -->
            <section class="pwp-tab-panel is-active" role="tabpanel" data-pwp-panel="source">
                <div class="pwp-source-selector">
                    <label class="pwp-source-card<?php echo $meta['source_type'] === 'local' ? ' is-selected' : ''; ?>">
                        <input
                            type="radio"
                            name="pwp_source_type"
                            value="local"
                            <?php checked($meta['source_type'], 'local'); ?>
                            data-pwp-source-radio
                        />
                        <span class="pwp-source-card__icon dashicons dashicons-admin-media" aria-hidden="true"></span>
                        <span class="pwp-source-card__body">
                            <strong><?php esc_html_e('Archivo Local (Biblioteca de Medios)', 'podcastwp'); ?></strong>
                            <small><?php echo esc_html(sprintf(__('Formatos: %s', 'podcastwp'), $allowed_labels)); ?></small>
                        </span>
                    </label>

                    <label class="pwp-source-card<?php echo $meta['source_type'] === 'gdrive' ? ' is-selected' : ''; ?>">
                        <input
                            type="radio"
                            name="pwp_source_type"
                            value="gdrive"
                            <?php checked($meta['source_type'], 'gdrive'); ?>
                            data-pwp-source-radio
                        />
                        <span class="pwp-source-card__icon dashicons dashicons-cloud" aria-hidden="true"></span>
                        <span class="pwp-source-card__body">
                            <strong><?php esc_html_e('Enlace público de Google Drive', 'podcastwp'); ?></strong>
                            <small><?php esc_html_e('Stream directo con fallback automático a reproductor embebido.', 'podcastwp'); ?></small>
                        </span>
                    </label>
                </div>

                <!-- PANEL LOCAL -->
                <div class="pwp-source-panel<?php echo $meta['source_type'] === 'local' ? ' is-visible' : ''; ?>" data-pwp-source-panel="local">
                    <div class="pwp-media-box">
                        <input type="hidden" id="pwp_attachment_id" name="pwp_attachment_id" value="<?php echo esc_attr((string) $meta['attachment_id']); ?>" />

                        <div class="pwp-media-box__controls">
                            <button type="button" class="button button-primary pwp-btn-accent" id="pwp_select_media_btn">
                                <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                                <?php esc_html_e('Seleccionar / Subir Audio', 'podcastwp'); ?>
                            </button>
                            <button
                                type="button"
                                class="button button-link-delete"
                                id="pwp_remove_media_btn"
                                <?php echo $meta['attachment_id'] <= 0 ? 'style="display:none;"' : ''; ?>
                            >
                                <?php esc_html_e('Quitar archivo', 'podcastwp'); ?>
                            </button>
                        </div>

                        <div class="pwp-media-preview" id="pwp_media_preview" <?php echo $meta['local_url'] === '' ? 'style="display:none;"' : ''; ?>>
                            <div class="pwp-media-preview__meta">
                                <strong id="pwp_media_filename">
                                    <?php echo esc_html($meta['local_filename'] !== '' ? $meta['local_filename'] : basename($meta['local_url'])); ?>
                                </strong>
                                <code id="pwp_media_url"><?php echo esc_html($meta['local_url']); ?></code>
                            </div>
                            <audio id="pwp_admin_audio_preview" controls preload="metadata" src="<?php echo esc_url($meta['local_url']); ?>"></audio>
                        </div>
                    </div>
                </div>

                <!-- PANEL GOOGLE DRIVE -->
                <div class="pwp-source-panel<?php echo $meta['source_type'] === 'gdrive' ? ' is-visible' : ''; ?>" data-pwp-source-panel="gdrive">
                    <div class="pwp-info-banner">
                        <span class="dashicons dashicons-info" aria-hidden="true"></span>
                        <div>
                            <strong><?php esc_html_e('Requisito de permisos en Google Drive:', 'podcastwp'); ?></strong>
                            <?php esc_html_e('Asegúrate de compartir el archivo como "Cualquier persona con el enlace" con rol de Lector. Formatos de URL aceptados: /file/d/{ID}/view, /open?id={ID}, /uc?id={ID} o /uc?export=download&id={ID}.', 'podcastwp'); ?>
                        </div>
                    </div>

                    <div class="pwp-field pwp-field--full">
                        <label for="pwp_gdrive_url" class="pwp-label">
                            <?php esc_html_e('Enlace público de Google Drive', 'podcastwp'); ?>
                        </label>
                        <input
                            type="url"
                            id="pwp_gdrive_url"
                            name="pwp_gdrive_url"
                            value="<?php echo esc_attr($meta['gdrive_url']); ?>"
                            class="pwp-input"
                            placeholder="https://drive.google.com/file/d/1A2B3C4D5E6F.../view?usp=sharing"
                        />
                        <div class="pwp-drive-feedback" id="pwp_drive_feedback" aria-live="polite">
                            <?php if ($meta['gdrive_file_id'] !== '') : ?>
                                <span class="pwp-badge pwp-badge--success">
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: %s: Google Drive File ID */
                                            __('ID detectado: %s', 'podcastwp'),
                                            $meta['gdrive_file_id']
                                        )
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="pwp-field pwp-field--full">
                        <label class="pwp-checkbox-label">
                            <input
                                type="checkbox"
                                name="pwp_gdrive_large"
                                value="1"
                                <?php checked($meta['gdrive_large'], true); ?>
                            />
                            <span>
                                <?php esc_html_e('Archivo grande (>100 MB): usar URL con confirmación directa (confirm=t).', 'podcastwp'); ?>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- METADATOS TÉCNICOS Y DESCARGA -->
                <div class="pwp-divider"></div>
                <div class="pwp-grid-fields pwp-grid-fields--4">
                    <div class="pwp-field">
                        <label for="pwp_duration" class="pwp-label"><?php esc_html_e('Duración (MM:SS o HH:MM:SS)', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_duration"
                            name="pwp_duration"
                            value="<?php echo esc_attr($meta['duration']); ?>"
                            class="pwp-input"
                            placeholder="04:35"
                        />
                        <small class="pwp-hint" id="pwp_duration_hint"><?php esc_html_e('Se detecta automáticamente en archivos locales.', 'podcastwp'); ?></small>
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_format" class="pwp-label"><?php esc_html_e('Formato', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_format"
                            name="pwp_format"
                            value="<?php echo esc_attr($meta['format']); ?>"
                            class="pwp-input"
                            placeholder="MP3"
                        />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_file_size" class="pwp-label"><?php esc_html_e('Tamaño del archivo', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_file_size"
                            name="pwp_file_size"
                            value="<?php echo esc_attr($meta['file_size']); ?>"
                            class="pwp-input"
                            placeholder="8.4 MB"
                        />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_download_mode" class="pwp-label"><?php esc_html_e('Control de descarga', 'podcastwp'); ?></label>
                        <select id="pwp_download_mode" name="pwp_download_mode" class="pwp-input">
                            <option value="inherit" <?php selected($meta['download_mode'], 'inherit'); ?>>
                                <?php esc_html_e('Heredar ajuste global', 'podcastwp'); ?>
                            </option>
                            <option value="allow" <?php selected($meta['download_mode'], 'allow'); ?>>
                                <?php esc_html_e('Permitir descarga', 'podcastwp'); ?>
                            </option>
                            <option value="block" <?php selected($meta['download_mode'], 'block'); ?>>
                                <?php esc_html_e('Bloquear descarga', 'podcastwp'); ?>
                            </option>
                        </select>
                    </div>
                </div>
            </section>

            <!-- PESTANA 2: DETALLES DEL AUDIO -->
            <?php
            $campaign_terms = get_terms([
                'taxonomy'   => AudioTaxonomies::TAX_CAMPAIGN,
                'hide_empty' => false,
            ]);
            if (is_wp_error($campaign_terms) || !is_array($campaign_terms)) {
                $campaign_terms = [];
            }
            $assigned_campaigns = wp_get_post_terms($post->ID, AudioTaxonomies::TAX_CAMPAIGN, ['fields' => 'ids']);
            $selected_camp_id   = (!is_wp_error($assigned_campaigns) && is_array($assigned_campaigns) && $assigned_campaigns !== [])
                ? (int) $assigned_campaigns[0]
                : 0;

            // Sugerencias guardadas de audios anteriores para autocompletado rápido.
            $suggestions = [
                'author'             => self::getSavedSuggestions('_pwp_author'),
                'campaign_name'      => self::getSavedSuggestions('_pwp_campaign_name'),
                'music_production'   => self::getSavedSuggestions('_pwp_music_production'),
                'music_realization'  => self::getSavedSuggestions('_pwp_music_realization'),
                'sound_engineer'     => self::getSavedSuggestions('_pwp_sound_engineer'),
                'editing'            => self::getSavedSuggestions('_pwp_editing'),
                'recorded_at'        => self::getSavedSuggestions('_pwp_recorded_at'),
                'recording_location' => self::getSavedSuggestions('_pwp_recording_location'),
                'supported_by'       => self::getSavedSuggestions('_pwp_supported_by'),
                'sponsored_by'       => self::getSavedSuggestions('_pwp_sponsored_by'),
                'collaboration'      => self::getSavedSuggestions('_pwp_collaboration'),
                'copyright'          => self::getSavedSuggestions('_pwp_copyright'),
            ];
            $interpreter_chips  = self::getSavedMultiLineSuggestions('_pwp_interpreters');
            $choir_chips        = self::getSavedMultiLineSuggestions('_pwp_choir');
            $host_chips         = self::getSavedMultiLineSuggestions('_pwp_podcast_hosts');
            $guest_chips        = self::getSavedMultiLineSuggestions('_pwp_podcast_guests');
            $correspondent_chips = self::getSavedMultiLineSuggestions('_pwp_podcast_correspondents');
            $all_playlists     = get_posts([
                'post_type'      => PlaylistPostType::POST_TYPE,
                'post_status'    => ['publish', 'draft'],
                'posts_per_page' => 100,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            ]);
            ?>
            <section class="pwp-tab-panel" role="tabpanel" data-pwp-panel="details">
                <div class="pwp-grid-fields">
                    <div class="pwp-field pwp-field--full">
                        <label class="pwp-checkbox-card" style="max-width:420px;">
                            <input type="checkbox" id="pwp_is_podcast" name="pwp_is_podcast" value="1" <?php checked(!empty($meta['is_podcast']), true); ?> />
                            <span><strong><?php esc_html_e('Marcar este audio como Podcast', 'podcastwp'); ?></strong></span>
                        </label>
                        <small class="pwp-hint"><?php esc_html_e('Cambia "Año de lanzamiento" por "Fecha de emisión" y muestra la Temporada y Episodio en la tarjeta.', 'podcastwp'); ?></small>
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_track_name" class="pwp-label"><?php esc_html_e('Nombre de audio / canción', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_track_name"
                            name="pwp_track_name"
                            value="<?php echo esc_attr($meta['track_name']); ?>"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e('Opcional: si se deja vacío, se usa el título de la entrada', 'podcastwp'); ?>"
                        />
                    </div>

                    <div class="pwp-field" data-pwp-year-wrap <?php echo !empty($meta['is_podcast']) ? 'style="display:none;"' : ''; ?>>
                        <label for="pwp_release_year" class="pwp-label"><?php esc_html_e('Año de lanzamiento', 'podcastwp'); ?></label>
                        <input
                            type="number"
                            id="pwp_release_year"
                            name="pwp_release_year"
                            min="1900"
                            max="2100"
                            value="<?php echo esc_attr($meta['release_year']); ?>"
                            class="pwp-input"
                            placeholder="<?php echo esc_attr(gmdate('Y')); ?>"
                        />
                        <label class="pwp-checkbox-label" style="margin-top:4px;">
                            <input type="checkbox" name="pwp_force_new" value="1" <?php checked(!empty($meta['force_new']), true); ?> />
                            <span><?php esc_html_e('Destacar con etiqueta "NUEVO"', 'podcastwp'); ?></span>
                        </label>
                    </div>

                    <div class="pwp-field" data-pwp-broadcast-wrap <?php echo empty($meta['is_podcast']) ? 'style="display:none;"' : ''; ?>>
                        <label for="pwp_broadcast_date" class="pwp-label"><?php esc_html_e('Fecha de emisión', 'podcastwp'); ?></label>
                        <input
                            type="date"
                            id="pwp_broadcast_date"
                            name="pwp_broadcast_date"
                            value="<?php echo esc_attr($meta['broadcast_date']); ?>"
                            class="pwp-input"
                        />
                        <label class="pwp-checkbox-label" style="margin-top:4px;">
                            <input type="checkbox" name="pwp_force_new_podcast" value="1" <?php checked(!empty($meta['force_new']), true); ?> />
                            <span><?php esc_html_e('Destacar con etiqueta "NUEVO"', 'podcastwp'); ?></span>
                        </label>
                    </div>

                    <!-- BLOQUE EXCLUSIVO PARA PODCASTS -->
                    <div class="pwp-field pwp-field--full pwp-podcast-fields" data-pwp-podcast-fields <?php echo empty($meta['is_podcast']) ? 'style="display:none;"' : ''; ?>>
                        <div class="pwp-media-box" style="margin:6px 0;">
                            <h4 class="pwp-section-title" style="margin-bottom:12px;">
                                <?php esc_html_e('Detalles del Podcast', 'podcastwp'); ?>
                            </h4>
                            <div class="pwp-grid-fields">
                                <div class="pwp-field pwp-field--full">
                                    <label for="pwp_podcast_hosts" class="pwp-label"><?php esc_html_e('Conducción (puede incluir organización)', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_hosts"
                                        name="pwp_podcast_hosts"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Un conductor por línea (puedes indicar su organización):\nMaría Pérez (Radio Comunidad)\nLuis Vargas (Red Nacional)", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_hosts']); ?></textarea>
                                    <?php if ($host_chips !== []) : ?>
                                        <div class="pwp-suggestion-chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                            <span class="pwp-hint" style="width:100%;"><?php esc_html_e('Conductores usados anteriormente (clic para añadir):', 'podcastwp'); ?></span>
                                            <?php foreach ($host_chips as $chip) : ?>
                                                <button type="button" class="button button-small" data-pwp-add-chip="pwp_podcast_hosts" data-chip-value="<?php echo esc_attr($chip); ?>">
                                                    + <?php echo esc_html($chip); ?>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="pwp-field">
                                    <label for="pwp_podcast_topics" class="pwp-label"><?php esc_html_e('Temas', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_topics"
                                        name="pwp_podcast_topics"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Un tema por línea (si hay varios, se muestran en lista)", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_topics']); ?></textarea>
                                </div>

                                <div class="pwp-field">
                                    <label for="pwp_podcast_guests" class="pwp-label"><?php esc_html_e('Invitados', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_guests"
                                        name="pwp_podcast_guests"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Un invitado por línea (si hay varios, se muestran en lista)", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_guests']); ?></textarea>
                                    <?php if ($guest_chips !== []) : ?>
                                        <div class="pwp-suggestion-chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                            <?php foreach ($guest_chips as $chip) : ?>
                                                <button type="button" class="button button-small" data-pwp-add-chip="pwp_podcast_guests" data-chip-value="<?php echo esc_attr($chip); ?>">
                                                    + <?php echo esc_html($chip); ?>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="pwp-field">
                                    <label for="pwp_podcast_correspondents" class="pwp-label"><?php esc_html_e('Corresponsal / Corresponsales', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_correspondents"
                                        name="pwp_podcast_correspondents"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Un corresponsal por línea (si hay varios, se muestran en lista)", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_correspondents']); ?></textarea>
                                    <?php if ($correspondent_chips !== []) : ?>
                                        <div class="pwp-suggestion-chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                            <?php foreach ($correspondent_chips as $chip) : ?>
                                                <button type="button" class="button button-small" data-pwp-add-chip="pwp_podcast_correspondents" data-chip-value="<?php echo esc_attr($chip); ?>">
                                                    + <?php echo esc_html($chip); ?>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="pwp-field">
                                    <label for="pwp_podcast_interviews" class="pwp-label"><?php esc_html_e('Entrevistas', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_interviews"
                                        name="pwp_podcast_interviews"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Una entrevista por línea (si hay varias, se muestran en lista)", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_interviews']); ?></textarea>
                                </div>

                                <div class="pwp-field pwp-field--full">
                                    <label for="pwp_podcast_materials" class="pwp-label"><?php esc_html_e('Material usado en la realización del podcast (canciones, spots, etc.)', 'podcastwp'); ?></label>
                                    <textarea
                                        id="pwp_podcast_materials"
                                        name="pwp_podcast_materials"
                                        rows="3"
                                        class="pwp-input"
                                        placeholder="<?php esc_attr_e("Una canción, spot o recurso por línea:\nCanción: Tema de apertura\nSpot: Campaña anual", 'podcastwp'); ?>"
                                    ><?php echo esc_textarea($meta['podcast_materials']); ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_author" class="pwp-label"><?php esc_html_e('Autor / Compositor', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_author"
                            name="pwp_author"
                            list="pwp_list_author"
                            value="<?php echo esc_attr($meta['author']); ?>"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e('Ej. Abel Daza', 'podcastwp'); ?>"
                        />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_campaign_term_id" class="pwp-label"><?php esc_html_e('Proyecto o Campaña (desde lista)', 'podcastwp'); ?></label>
                        <select id="pwp_campaign_term_id" name="pwp_campaign_term_id" class="pwp-input">
                            <option value="0"><?php esc_html_e('— Seleccionar de Campañas / Proyectos o escribir manual —', 'podcastwp'); ?></option>
                            <?php foreach ($campaign_terms as $cterm) : ?>
                                <option
                                    value="<?php echo esc_attr((string) $cterm->term_id); ?>"
                                    data-name="<?php echo esc_attr($cterm->name); ?>"
                                    <?php selected($selected_camp_id, (int) $cterm->term_id); ?>
                                >
                                    <?php echo esc_html($cterm->name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="pwp-hint"><?php esc_html_e('Se sincroniza con PodcastWP > Campañas / Proyectos.', 'podcastwp'); ?></small>
                    </div>

                    <?php if (is_array($all_playlists) && $all_playlists !== []) : ?>
                        <div class="pwp-field pwp-field--full">
                            <span class="pwp-label"><?php esc_html_e('Incluir en Playlists existentes (opcional)', 'podcastwp'); ?></span>
                            <div class="pwp-checkbox-grid" style="margin-top:4px;">
                                <?php foreach ($all_playlists as $pl_post) : ?>
                                    <?php
                                    if (!$pl_post instanceof \WP_Post) {
                                        continue;
                                    }
                                    $pl_tracks   = PlaylistMetaBox::getPlaylistTrackIds($pl_post->ID);
                                    $is_assigned = in_array($post->ID, $pl_tracks, true);
                                    ?>
                                    <label class="pwp-checkbox-card">
                                        <input
                                            type="checkbox"
                                            name="pwp_assigned_playlists[]"
                                            value="<?php echo esc_attr((string) $pl_post->ID); ?>"
                                            <?php checked($is_assigned, true); ?>
                                        />
                                        <span><?php echo esc_html(get_the_title($pl_post->ID)); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <small class="pwp-hint"><?php esc_html_e('Marca las playlists donde deseas que aparezca este audio automáticamente.', 'podcastwp'); ?></small>
                        </div>
                    <?php endif; ?>

                    <div class="pwp-field pwp-field--full">
                        <label for="pwp_interpreters" class="pwp-label"><?php esc_html_e('Intérprete o Intérpretes', 'podcastwp'); ?></label>
                        <textarea
                            id="pwp_interpreters"
                            name="pwp_interpreters"
                            rows="3"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e("Escribe un intérprete por línea (si hay varios, se mostrarán en lista en Detalles):\nMaría Pérez\nJuan Gómez", 'podcastwp'); ?>"
                        ><?php echo esc_textarea($meta['interpreters']); ?></textarea>
                        <?php if ($interpreter_chips !== []) : ?>
                            <div class="pwp-suggestion-chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                <span class="pwp-hint" style="width:100%;"><?php esc_html_e('Intérpretes usados anteriormente (clic para añadir):', 'podcastwp'); ?></span>
                                <?php foreach ($interpreter_chips as $chip) : ?>
                                    <button type="button" class="button button-small" data-pwp-add-interpreter="<?php echo esc_attr($chip); ?>">
                                        + <?php echo esc_html($chip); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pwp-field pwp-field--full">
                        <label for="pwp_choir" class="pwp-label"><?php esc_html_e('Coro o Coros', 'podcastwp'); ?></label>
                        <textarea
                            id="pwp_choir"
                            name="pwp_choir"
                            rows="3"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e("Escribe un integrante por línea (si hay varios, se mostrarán en lista en Detalles):\nAna Torres\nCarlos Ruiz", 'podcastwp'); ?>"
                        ><?php echo esc_textarea($meta['choir']); ?></textarea>
                        <?php if ($choir_chips !== []) : ?>
                            <div class="pwp-suggestion-chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                <span class="pwp-hint" style="width:100%;"><?php esc_html_e('Integrantes de coros usados anteriormente (clic para añadir):', 'podcastwp'); ?></span>
                                <?php foreach ($choir_chips as $chip) : ?>
                                    <button type="button" class="button button-small" data-pwp-add-chip="pwp_choir" data-chip-value="<?php echo esc_attr($chip); ?>">
                                        + <?php echo esc_html($chip); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_campaign_name" class="pwp-label"><?php esc_html_e('Proyecto o Campaña (manual / personalizado)', 'podcastwp'); ?></label>
                        <input
                            type="text"
                            id="pwp_campaign_name"
                            name="pwp_campaign_name"
                            list="pwp_list_campaign_name"
                            value="<?php echo esc_attr($meta['campaign_name']); ?>"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e('Se rellena al elegir arriba o escríbelo manualmente', 'podcastwp'); ?>"
                        />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_youtube_url" class="pwp-label"><?php esc_html_e('Enlace de video en YouTube (opcional)', 'podcastwp'); ?></label>
                        <input
                            type="url"
                            id="pwp_youtube_url"
                            name="pwp_youtube_url"
                            value="<?php echo esc_attr($meta['youtube_url']); ?>"
                            class="pwp-input"
                            placeholder="https://www.youtube.com/watch?v=... o https://youtu.be/..."
                        />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_music_production" class="pwp-label"><?php esc_html_e('Producción Musical', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_music_production" name="pwp_music_production" list="pwp_list_music_production" value="<?php echo esc_attr($meta['music_production']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_music_realization" class="pwp-label"><?php esc_html_e('Realización Musical', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_music_realization" name="pwp_music_realization" list="pwp_list_music_realization" value="<?php echo esc_attr($meta['music_realization']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_sound_engineer" class="pwp-label"><?php esc_html_e('Técnico en Sonido', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_sound_engineer" name="pwp_sound_engineer" list="pwp_list_sound_engineer" value="<?php echo esc_attr($meta['sound_engineer']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_editing" class="pwp-label"><?php esc_html_e('Edición', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_editing" name="pwp_editing" list="pwp_list_editing" value="<?php echo esc_attr($meta['editing']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_recorded_at" class="pwp-label"><?php esc_html_e('Grabado en', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_recorded_at" name="pwp_recorded_at" list="pwp_list_recorded_at" value="<?php echo esc_attr($meta['recorded_at']); ?>" class="pwp-input" placeholder="<?php esc_attr_e('Ej. Estudio Central', 'podcastwp'); ?>" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_recording_location" class="pwp-label"><?php esc_html_e('Lugar de grabación', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_recording_location" name="pwp_recording_location" list="pwp_list_recording_location" value="<?php echo esc_attr($meta['recording_location']); ?>" class="pwp-input" placeholder="<?php esc_attr_e('Ej. Lima, Perú', 'podcastwp'); ?>" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_supported_by" class="pwp-label"><?php esc_html_e('Con el apoyo de', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_supported_by" name="pwp_supported_by" list="pwp_list_supported_by" value="<?php echo esc_attr($meta['supported_by']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_sponsored_by" class="pwp-label"><?php esc_html_e('Con el auspicio de', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_sponsored_by" name="pwp_sponsored_by" list="pwp_list_sponsored_by" value="<?php echo esc_attr($meta['sponsored_by']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_collaboration" class="pwp-label"><?php esc_html_e('Colaboración', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_collaboration" name="pwp_collaboration" list="pwp_list_collaboration" value="<?php echo esc_attr($meta['collaboration']); ?>" class="pwp-input" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_copyright" class="pwp-label"><?php esc_html_e('Derechos reservados', 'podcastwp'); ?></label>
                        <input type="text" id="pwp_copyright" name="pwp_copyright" list="pwp_list_copyright" value="<?php echo esc_attr($meta['copyright']); ?>" class="pwp-input" placeholder="<?php esc_attr_e('Ej. © 2026 Todos los derechos reservados', 'podcastwp'); ?>" />
                    </div>

                    <?php foreach ($suggestions as $s_key => $s_values) : ?>
                        <?php if ($s_values !== []) : ?>
                            <datalist id="pwp_list_<?php echo esc_attr($s_key); ?>">
                                <?php foreach ($s_values as $val) : ?>
                                    <option value="<?php echo esc_attr($val); ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <div class="pwp-field">
                        <label for="pwp_season" class="pwp-label"><?php esc_html_e('Temporada (opcional)', 'podcastwp'); ?></label>
                        <input type="number" id="pwp_season" name="pwp_season" min="1" max="999" value="<?php echo esc_attr($meta['season']); ?>" class="pwp-input" placeholder="1" />
                    </div>

                    <div class="pwp-field">
                        <label for="pwp_episode" class="pwp-label"><?php esc_html_e('Episodio (opcional)', 'podcastwp'); ?></label>
                        <input type="number" id="pwp_episode" name="pwp_episode" min="1" max="9999" value="<?php echo esc_attr($meta['episode']); ?>" class="pwp-input" placeholder="1" />
                    </div>

                    <div class="pwp-field pwp-field--full">
                        <label for="pwp_description" class="pwp-label">
                            <?php esc_html_e('Descripción y marcas de tiempo', 'podcastwp'); ?>
                        </label>
                        <textarea
                            id="pwp_description"
                            name="pwp_description"
                            rows="5"
                            class="pwp-input"
                            placeholder="<?php esc_attr_e("Describe el audio o episodio.\nPuedes incluir capítulos clicables:\n00:00 Introducción\n01:30 Tema principal\n05:45 Conclusiones", 'podcastwp'); ?>"
                        ><?php echo esc_textarea($meta['description']); ?></textarea>
                        <small class="pwp-hint">
                            <?php esc_html_e('Las marcas de tiempo con formato MM:SS o HH:MM:SS (ej. 01:30 Introducción) se volverán clicables en el reproductor para saltar a ese segundo exacto.', 'podcastwp'); ?>
                        </small>
                    </div>
                </div>

                <div class="pwp-divider"></div>
                <h4 class="pwp-section-title"><?php esc_html_e('Campos Personalizados', 'podcastwp'); ?></h4>
                <?php CustomFieldsManager::renderMetaboxFields($post->ID); ?>
            </section>

            <!-- PESTANA 3: LETRA / TRANSCRIPCIÓN -->
            <section class="pwp-tab-panel" role="tabpanel" data-pwp-panel="lyrics">
                <p class="pwp-hint pwp-mb-12">
                    <?php esc_html_e('Agrega aquí la letra de la canción o la transcripción del podcast. Se mostrará en el panel deslizable estilo Spotify Lyrics.', 'podcastwp'); ?>
                </p>
                <?php
                wp_editor(
                    $meta['lyrics'],
                    'pwp_lyrics_editor',
                    [
                        'textarea_name' => 'pwp_lyrics',
                        'textarea_rows' => 12,
                        'media_buttons' => false,
                        'teeny'         => true,
                        'quicktags'     => true,
                    ]
                );
                ?>
            </section>
        </div>
        <?php
    }

    /**
     * Valida, sanitiza y guarda los metadatos del metabox al guardar un pwp_audio.
     */
    public function saveMetaBox(int $post_id, \WP_Post $post): void
    {
        if ($post->post_type !== AudioPostType::POST_TYPE) {
            return;
        }

        if (NonceGuard::shouldSkipSave($post_id)) {
            return;
        }

        if (!NonceGuard::verifyPost(NonceGuard::ACTION_METABOX, '_pwp_nonce')) {
            return;
        }

        if (!NonceGuard::canEditAudio($post_id)) {
            return;
        }

        $errors = [];

        // 1. Fuente de audio (Local vs Google Drive).
        $source_type = Validator::inList(
            isset($_POST['pwp_source_type']) ? wp_unslash($_POST['pwp_source_type']) : 'local',
            ['local', 'gdrive'],
            'local'
        );
        update_post_meta($post_id, '_pwp_source_type', $source_type);

        $attachment_id = isset($_POST['pwp_attachment_id']) ? absint($_POST['pwp_attachment_id']) : 0;
        $format        = Validator::text(isset($_POST['pwp_format']) ? wp_unslash($_POST['pwp_format']) : '', 20);
        $file_size     = Validator::text(isset($_POST['pwp_file_size']) ? wp_unslash($_POST['pwp_file_size']) : '', 40);

        if ($source_type === 'local') {
            if ($attachment_id > 0) {
                $validation = MimeGuard::validateAttachment($attachment_id);
                if ($validation['valid']) {
                    update_post_meta($post_id, '_pwp_attachment_id', $attachment_id);
                    if ($format === '') {
                        $format = strtoupper($validation['ext']);
                    }
                    if ($file_size === '' && $validation['size'] > 0) {
                        $file_size = (string) size_format($validation['size'], 1);
                    }
                } else {
                    $errors[] = $validation['error'];
                    delete_post_meta($post_id, '_pwp_attachment_id');
                }
            } else {
                delete_post_meta($post_id, '_pwp_attachment_id');
            }
        } else {
            // Mantener attachment_id limpio si se cambió a Google Drive.
            if ($attachment_id > 0) {
                update_post_meta($post_id, '_pwp_attachment_id', $attachment_id);
            }
        }

        // Google Drive URL & ID.
        $raw_gdrive_url = isset($_POST['pwp_gdrive_url'])
            ? trim((string) wp_unslash($_POST['pwp_gdrive_url']))
            : '';
        $gdrive_large = Validator::bool($_POST['pwp_gdrive_large'] ?? false);
        update_post_meta($post_id, '_pwp_gdrive_large', $gdrive_large ? '1' : '0');

        if ($source_type === 'gdrive' && $raw_gdrive_url !== '') {
            $parsed_drive = DriveHelper::parse($raw_gdrive_url);
            if ($parsed_drive['valid']) {
                update_post_meta($post_id, '_pwp_gdrive_url', Validator::url($raw_gdrive_url));
                update_post_meta($post_id, '_pwp_gdrive_file_id', $parsed_drive['file_id']);
            } else {
                $errors[] = $parsed_drive['error'];
                update_post_meta($post_id, '_pwp_gdrive_url', Validator::url($raw_gdrive_url));
                delete_post_meta($post_id, '_pwp_gdrive_file_id');
            }
        } elseif ($raw_gdrive_url === '') {
            delete_post_meta($post_id, '_pwp_gdrive_url');
            delete_post_meta($post_id, '_pwp_gdrive_file_id');
        }

        // Metadatos técnicos y control de descarga.
        $duration = Validator::duration(isset($_POST['pwp_duration']) ? wp_unslash($_POST['pwp_duration']) : '');
        $download = Validator::inList(
            isset($_POST['pwp_download_mode']) ? wp_unslash($_POST['pwp_download_mode']) : 'inherit',
            ['inherit', 'allow', 'block'],
            'inherit'
        );

        update_post_meta($post_id, '_pwp_duration', $duration);
        update_post_meta($post_id, '_pwp_format', strtoupper($format));
        update_post_meta($post_id, '_pwp_file_size', $file_size);
        update_post_meta($post_id, '_pwp_download_mode', $download);

        // 2. Detalles del Audio.
        $is_podcast     = Validator::bool($_POST['pwp_is_podcast'] ?? false);
        $broadcast_date = Validator::date(isset($_POST['pwp_broadcast_date']) ? wp_unslash($_POST['pwp_broadcast_date']) : '');
        $release_year   = Validator::year(isset($_POST['pwp_release_year']) ? wp_unslash($_POST['pwp_release_year']) : '');

        // Si es podcast con fecha de emisión, derivar el año automáticamente para mantener compatibilidad con el filtro de años.
        if ($is_podcast && $broadcast_date !== '') {
            $release_year = substr($broadcast_date, 0, 4);
        }

        $force_new = $is_podcast
            ? Validator::bool($_POST['pwp_force_new_podcast'] ?? false)
            : Validator::bool($_POST['pwp_force_new'] ?? false);

        update_post_meta($post_id, '_pwp_is_podcast', $is_podcast ? '1' : '0');
        update_post_meta($post_id, '_pwp_broadcast_date', $broadcast_date);
        update_post_meta($post_id, '_pwp_podcast_hosts', Validator::textarea(isset($_POST['pwp_podcast_hosts']) ? wp_unslash($_POST['pwp_podcast_hosts']) : '', 3000));
        update_post_meta($post_id, '_pwp_podcast_topics', Validator::textarea(isset($_POST['pwp_podcast_topics']) ? wp_unslash($_POST['pwp_podcast_topics']) : '', 3000));
        update_post_meta($post_id, '_pwp_podcast_guests', Validator::textarea(isset($_POST['pwp_podcast_guests']) ? wp_unslash($_POST['pwp_podcast_guests']) : '', 3000));
        update_post_meta($post_id, '_pwp_podcast_correspondents', Validator::textarea(isset($_POST['pwp_podcast_correspondents']) ? wp_unslash($_POST['pwp_podcast_correspondents']) : '', 3000));
        update_post_meta($post_id, '_pwp_podcast_interviews', Validator::textarea(isset($_POST['pwp_podcast_interviews']) ? wp_unslash($_POST['pwp_podcast_interviews']) : '', 3000));
        update_post_meta($post_id, '_pwp_podcast_materials', Validator::textarea(isset($_POST['pwp_podcast_materials']) ? wp_unslash($_POST['pwp_podcast_materials']) : '', 5000));
        update_post_meta($post_id, '_pwp_track_name', Validator::text(isset($_POST['pwp_track_name']) ? wp_unslash($_POST['pwp_track_name']) : '', 200));
        update_post_meta($post_id, '_pwp_description', Validator::textarea(isset($_POST['pwp_description']) ? wp_unslash($_POST['pwp_description']) : '', 15000));
        update_post_meta($post_id, '_pwp_release_year', $release_year);
        update_post_meta($post_id, '_pwp_force_new', $force_new ? '1' : '0');

        if ($is_podcast && term_exists('podcast', AudioTaxonomies::TAX_TYPE)) {
            wp_set_post_terms($post_id, ['podcast'], AudioTaxonomies::TAX_TYPE, true);
        }
        update_post_meta($post_id, '_pwp_author', Validator::text(isset($_POST['pwp_author']) ? wp_unslash($_POST['pwp_author']) : '', 160));
        update_post_meta($post_id, '_pwp_interpreters', Validator::textarea(isset($_POST['pwp_interpreters']) ? wp_unslash($_POST['pwp_interpreters']) : '', 2000));
        update_post_meta($post_id, '_pwp_choir', Validator::textarea(isset($_POST['pwp_choir']) ? wp_unslash($_POST['pwp_choir']) : '', 2000));
        update_post_meta($post_id, '_pwp_music_production', Validator::text(isset($_POST['pwp_music_production']) ? wp_unslash($_POST['pwp_music_production']) : '', 160));
        update_post_meta($post_id, '_pwp_music_realization', Validator::text(isset($_POST['pwp_music_realization']) ? wp_unslash($_POST['pwp_music_realization']) : '', 160));
        update_post_meta($post_id, '_pwp_sound_engineer', Validator::text(isset($_POST['pwp_sound_engineer']) ? wp_unslash($_POST['pwp_sound_engineer']) : '', 160));
        update_post_meta($post_id, '_pwp_editing', Validator::text(isset($_POST['pwp_editing']) ? wp_unslash($_POST['pwp_editing']) : '', 160));
        update_post_meta($post_id, '_pwp_recorded_at', Validator::text(isset($_POST['pwp_recorded_at']) ? wp_unslash($_POST['pwp_recorded_at']) : '', 160));
        update_post_meta($post_id, '_pwp_recording_location', Validator::text(isset($_POST['pwp_recording_location']) ? wp_unslash($_POST['pwp_recording_location']) : '', 160));
        update_post_meta($post_id, '_pwp_supported_by', Validator::text(isset($_POST['pwp_supported_by']) ? wp_unslash($_POST['pwp_supported_by']) : '', 200));
        update_post_meta($post_id, '_pwp_sponsored_by', Validator::text(isset($_POST['pwp_sponsored_by']) ? wp_unslash($_POST['pwp_sponsored_by']) : '', 200));
        update_post_meta($post_id, '_pwp_collaboration', Validator::text(isset($_POST['pwp_collaboration']) ? wp_unslash($_POST['pwp_collaboration']) : '', 200));
        update_post_meta($post_id, '_pwp_copyright', Validator::text(isset($_POST['pwp_copyright']) ? wp_unslash($_POST['pwp_copyright']) : '', 200));

        // Enlace de YouTube (opcional).
        $raw_yt = isset($_POST['pwp_youtube_url']) ? trim((string) wp_unslash($_POST['pwp_youtube_url'])) : '';
        if ($raw_yt !== '') {
            $clean_yt = Validator::url($raw_yt);
            $yt_host  = strtolower((string) wp_parse_url($clean_yt, PHP_URL_HOST));
            $allowed_yt = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com'];
            if ($clean_yt !== '' && in_array($yt_host, $allowed_yt, true)) {
                update_post_meta($post_id, '_pwp_youtube_url', $clean_yt);
            } else {
                $errors[] = __('El enlace de YouTube no es válido. Usa una URL de youtube.com o youtu.be.', 'podcastwp');
                delete_post_meta($post_id, '_pwp_youtube_url');
            }
        } else {
            delete_post_meta($post_id, '_pwp_youtube_url');
        }

        // Sincronización de Proyecto o Campaña (lista de taxonomía + texto manual).
        $camp_term_id = isset($_POST['pwp_campaign_term_id']) ? absint($_POST['pwp_campaign_term_id']) : 0;
        $camp_manual  = Validator::text(isset($_POST['pwp_campaign_name']) ? wp_unslash($_POST['pwp_campaign_name']) : '', 160);
        if ($camp_term_id > 0) {
            $term = get_term($camp_term_id, AudioTaxonomies::TAX_CAMPAIGN);
            if ($term instanceof \WP_Term) {
                wp_set_post_terms($post_id, [$camp_term_id], AudioTaxonomies::TAX_CAMPAIGN, false);
                if ($camp_manual === '') {
                    $camp_manual = $term->name;
                }
            }
        }
        update_post_meta($post_id, '_pwp_campaign_name', $camp_manual);

        // Sincronizar asignación bidireccional con Playlists existentes.
        $selected_pl_ids = isset($_POST['pwp_assigned_playlists']) && is_array($_POST['pwp_assigned_playlists'])
            ? array_values(array_unique(array_filter(array_map('absint', $_POST['pwp_assigned_playlists']))))
            : [];

        $existing_playlists = get_posts([
            'post_type'      => PlaylistPostType::POST_TYPE,
            'post_status'    => ['publish', 'draft'],
            'posts_per_page' => 200,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);

        if (is_array($existing_playlists)) {
            foreach ($existing_playlists as $pl_id) {
                $pl_id     = (int) $pl_id;
                $tracks    = PlaylistMetaBox::getPlaylistTrackIds($pl_id);
                $has_audio = in_array($post_id, $tracks, true);
                $wants_it  = in_array($pl_id, $selected_pl_ids, true);

                if ($wants_it && !$has_audio) {
                    $tracks[] = $post_id;
                    update_post_meta($pl_id, PlaylistMetaBox::META_TRACKS, array_values($tracks));
                } elseif (!$wants_it && $has_audio) {
                    $tracks = array_values(array_filter($tracks, static fn (int $tid): bool => $tid !== $post_id));
                    update_post_meta($pl_id, PlaylistMetaBox::META_TRACKS, $tracks);
                }
            }
        }

        $season  = isset($_POST['pwp_season']) && trim((string) $_POST['pwp_season']) !== ''
            ? (string) Validator::intRange(wp_unslash($_POST['pwp_season']), 1, 999, 1)
            : '';
        $episode = isset($_POST['pwp_episode']) && trim((string) $_POST['pwp_episode']) !== ''
            ? (string) Validator::intRange(wp_unslash($_POST['pwp_episode']), 1, 9999, 1)
            : '';

        update_post_meta($post_id, '_pwp_season', $season);
        update_post_meta($post_id, '_pwp_episode', $episode);

        // 3. Letra / Transcripción.
        $lyrics = Validator::richText(isset($_POST['pwp_lyrics']) ? wp_unslash($_POST['pwp_lyrics']) : '');
        update_post_meta($post_id, '_pwp_lyrics', $lyrics);

        // 4. Campos Personalizados Dinámicos.
        $raw_custom = isset($_POST['pwp_custom']) && is_array($_POST['pwp_custom'])
            ? wp_unslash($_POST['pwp_custom'])
            : [];
        CustomFieldsManager::saveAudioCustomValues($post_id, $raw_custom);

        // Guardar avisos de validación para mostrarlos tras el redirect de WordPress.
        if ($errors !== []) {
            set_transient('pwp_metabox_errors_' . get_current_user_id(), $errors, 60);
        }
    }

    /**
     * Muestra errores de validación de archivo o Google Drive tras guardar el post.
     */
    public function renderAdminValidationNotices(): void
    {
        $key    = 'pwp_metabox_errors_' . get_current_user_id();
        $errors = get_transient($key);

        if (!is_array($errors) || $errors === []) {
            return;
        }

        delete_transient($key);

        echo '<div class="notice notice-error is-dismissible">';
        echo '<p><strong>' . esc_html__('PodcastWP — Aviso de validación:', 'podcastwp') . '</strong></p>';
        echo '<ul style="list-style:disc;margin-left:20px;">';
        foreach ($errors as $error) {
            echo '<li>' . esc_html((string) $error) . '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * Devuelve todos los metadatos normalizados de un audio (fuente única de verdad para Admin, Frontend, SEO y RSS).
     *
     * @return array<string, mixed>
     */
    public static function getAudioMeta(int $post_id): array
    {
        $source_type = (string) get_post_meta($post_id, '_pwp_source_type', true);
        if (!in_array($source_type, ['local', 'gdrive'], true)) {
            $source_type = 'local';
        }

        $attachment_id  = (int) get_post_meta($post_id, '_pwp_attachment_id', true);
        $local_url      = $attachment_id > 0 ? (string) wp_get_attachment_url($attachment_id) : '';
        $attached_file  = $attachment_id > 0 ? (string) get_attached_file($attachment_id) : '';
        $local_filename = $attached_file !== '' ? basename($attached_file) : '';

        $gdrive_url     = (string) get_post_meta($post_id, '_pwp_gdrive_url', true);
        $gdrive_file_id = (string) get_post_meta($post_id, '_pwp_gdrive_file_id', true);
        $gdrive_large   = get_post_meta($post_id, '_pwp_gdrive_large', true) === '1';
        $drive_urls     = $gdrive_file_id !== '' ? DriveHelper::buildUrlsFromFileId($gdrive_file_id) : [
            'valid'          => false,
            'file_id'        => '',
            'stream_url'     => '',
            'large_file_url' => '',
            'preview_url'    => '',
        ];

        $download_mode = (string) get_post_meta($post_id, '_pwp_download_mode', true);
        if (!in_array($download_mode, ['inherit', 'allow', 'block'], true)) {
            $download_mode = 'inherit';
        }

        $settings        = Plugin::getSettings();
        $global_download = !empty($settings['player']['allow_download']);
        $can_download    = match ($download_mode) {
            'allow' => true,
            'block' => false,
            default => $global_download,
        };

        $stream_url = $source_type === 'local'
            ? $local_url
            : ($gdrive_large ? $drive_urls['large_file_url'] : $drive_urls['stream_url']);

        return [
            'post_id'            => $post_id,
            'source_type'       => $source_type,
            'attachment_id'     => $attachment_id,
            'local_url'         => $local_url,
            'local_filename'    => $local_filename,
            'gdrive_url'        => $gdrive_url,
            'gdrive_file_id'    => $gdrive_file_id,
            'gdrive_large'      => $gdrive_large,
            'drive_stream_url'  => $drive_urls['stream_url'],
            'drive_large_url'   => $drive_urls['large_file_url'],
            'drive_preview_url' => $drive_urls['preview_url'],
            'stream_url'        => $stream_url,
            'duration'          => (string) get_post_meta($post_id, '_pwp_duration', true),
            'format'            => (string) get_post_meta($post_id, '_pwp_format', true),
            'file_size'         => (string) get_post_meta($post_id, '_pwp_file_size', true),
            'download_mode'     => $download_mode,
            'can_download'      => $can_download,
            'track_name'         => (string) get_post_meta($post_id, '_pwp_track_name', true),
            'description'        => (string) get_post_meta($post_id, '_pwp_description', true),
            'is_podcast'             => get_post_meta($post_id, '_pwp_is_podcast', true) === '1',
            'broadcast_date'         => (string) get_post_meta($post_id, '_pwp_broadcast_date', true),
            'podcast_hosts'          => (string) get_post_meta($post_id, '_pwp_podcast_hosts', true),
            'podcast_topics'         => (string) get_post_meta($post_id, '_pwp_podcast_topics', true),
            'podcast_guests'         => (string) get_post_meta($post_id, '_pwp_podcast_guests', true),
            'podcast_correspondents' => (string) get_post_meta($post_id, '_pwp_podcast_correspondents', true),
            'podcast_interviews'     => (string) get_post_meta($post_id, '_pwp_podcast_interviews', true),
            'podcast_materials'      => (string) get_post_meta($post_id, '_pwp_podcast_materials', true),
            'release_year'       => (string) get_post_meta($post_id, '_pwp_release_year', true),
            'force_new'          => get_post_meta($post_id, '_pwp_force_new', true) === '1',
            'author'             => (string) get_post_meta($post_id, '_pwp_author', true),
            'interpreters'       => (string) get_post_meta($post_id, '_pwp_interpreters', true),
            'choir'              => (string) get_post_meta($post_id, '_pwp_choir', true),
            'music_production'   => (string) get_post_meta($post_id, '_pwp_music_production', true),
            'music_realization'  => (string) get_post_meta($post_id, '_pwp_music_realization', true),
            'sound_engineer'     => (string) get_post_meta($post_id, '_pwp_sound_engineer', true),
            'editing'            => (string) get_post_meta($post_id, '_pwp_editing', true),
            'recorded_at'        => (string) get_post_meta($post_id, '_pwp_recorded_at', true),
            'recording_location' => (string) get_post_meta($post_id, '_pwp_recording_location', true),
            'supported_by'       => (string) get_post_meta($post_id, '_pwp_supported_by', true),
            'sponsored_by'       => (string) get_post_meta($post_id, '_pwp_sponsored_by', true),
            'collaboration'      => (string) get_post_meta($post_id, '_pwp_collaboration', true),
            'copyright'          => (string) get_post_meta($post_id, '_pwp_copyright', true),
            'youtube_url'        => (string) get_post_meta($post_id, '_pwp_youtube_url', true),
            'campaign_name'      => (string) get_post_meta($post_id, '_pwp_campaign_name', true),
            'season'            => (string) get_post_meta($post_id, '_pwp_season', true),
            'episode'           => (string) get_post_meta($post_id, '_pwp_episode', true),
            'lyrics'             => (string) get_post_meta($post_id, '_pwp_lyrics', true),
            'custom_fields'      => CustomFieldsManager::getRenderableAudioCustomFields($post_id),
        ];
    }

    /**
     * Obtiene valores únicos previamente guardados para un metadato (autocompletado datalist).
     *
     * @return array<int, string>
     */
    private static function getSavedSuggestions(string $meta_key): array
    {
        global $wpdb;

        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != '' ORDER BY meta_value ASC LIMIT 80",
                $meta_key
            )
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', array_map('strval', $rows)), static fn (string $v): bool => $v !== ''));
    }

    /**
     * Obtiene una lista única de nombres previos (separando líneas/comas) para chips clicables.
     *
     * @return array<int, string>
     */
    private static function getSavedMultiLineSuggestions(string $meta_key): array
    {
        $raw_entries = self::getSavedSuggestions($meta_key);
        $unique      = [];

        foreach ($raw_entries as $entry) {
            $parts = preg_split('/\r\n|\r|\n|,/', $entry);
            if (!is_array($parts)) {
                continue;
            }
            foreach ($parts as $p) {
                $clean = trim($p);
                if ($clean !== '') {
                    $unique[$clean] = true;
                }
            }
        }

        $list = array_keys($unique);
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return array_slice($list, 0, 24);
    }
}
