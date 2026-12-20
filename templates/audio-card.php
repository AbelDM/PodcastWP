<?php
/**
 * Plantilla de tarjeta individual de audio (sobrescribible en tema hijo: podcastwp/audio-card.php).
 *
 * Variables disponibles:
 * - array $track    Datos normalizados de la pista (PlayerRenderer::buildTrackData).
 * - array $settings Ajustes globales del plugin.
 *
 * @package PodcastWP
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$general  = $settings['general'];
$player   = $settings['player'];
$speeds   = array_values((array) ($player['speeds'] ?? ['0.75', '1', '1.25', '1.5', '2']));
$waveform = !empty($player['enable_waveform']);
$track_id = (int) $track['id'];
?>
<article
    id="pwp-audio-<?php echo esc_attr((string) $track_id); ?>"
    class="pwp-card"
    data-pwp-card
    data-track-id="<?php echo esc_attr((string) $track_id); ?>"
>
    <div class="pwp-card__media">
        <?php if (!empty($track['cover'])) : ?>
            <img
                src="<?php echo esc_url((string) $track['cover']); ?>"
                alt="<?php echo esc_attr((string) $track['title']); ?>"
                class="pwp-card__cover"
                loading="lazy"
            />
        <?php else : ?>
            <div class="pwp-card__cover pwp-card__cover--placeholder" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="42" height="42" fill="currentColor"><path d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z"/></svg>
            </div>
        <?php endif; ?>

        <?php if (!empty($track['types'][0]['name'])) : ?>
            <span class="pwp-card__type-badge"><?php echo esc_html((string) $track['types'][0]['name']); ?></span>
        <?php endif; ?>

        <?php if (!empty($track['isNew'])) : ?>
            <span class="pwp-new-badge"><?php echo esc_html((string) ($track['newBadgeText'] ?? 'NUEVO')); ?></span>
        <?php endif; ?>

        <button
            type="button"
            class="pwp-play-btn pwp-card__play"
            data-pwp-play="<?php echo esc_attr((string) $track_id); ?>"
            aria-label="<?php echo esc_attr(sprintf('%s: %s', (string) ($general['text_play'] ?? 'Reproducir'), (string) $track['title'])); ?>"
        >
            <svg class="pwp-icon-play" viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
            <svg class="pwp-icon-pause" viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
        </button>
    </div>

    <div class="pwp-card__content">
        <div class="pwp-card__head">
            <?php if (!empty($track['isPodcast']) && !empty($track['episodeLabel'])) : ?>
                <div class="pwp-card__podcast-row">
                    <span class="pwp-episode-badge"><?php echo esc_html((string) $track['episodeLabel']); ?></span>
                </div>
            <?php endif; ?>

            <div class="pwp-card__title-row">
                <h3 class="pwp-card__title"><?php echo esc_html((string) $track['title']); ?></h3>
                <?php if (!empty($track['isPodcast']) && !empty($track['broadcastFormatted'])) : ?>
                    <span class="pwp-year-badge" title="<?php esc_attr_e('Fecha de emisión', 'podcastwp'); ?>">
                        <?php echo esc_html((string) $track['broadcastFormatted']); ?>
                    </span>
                <?php elseif (!empty($track['year'])) : ?>
                    <span class="pwp-year-badge" title="<?php echo !empty($track['isPodcast']) ? esc_attr__('Fecha de emisión', 'podcastwp') : esc_attr__('Año de lanzamiento', 'podcastwp'); ?>">
                        <?php echo esc_html((string) $track['year']); ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="pwp-card__meta">
                <?php if (!empty($player['show_author']) && !empty($track['author'])) : ?>
                    <span class="pwp-meta-author"><?php echo esc_html((string) $track['author']); ?></span>
                <?php endif; ?>
                <?php if (!empty($player['show_campaign']) && !empty($track['campaign'])) : ?>
                    <?php if (!empty($player['show_author']) && !empty($track['author'])) : ?>
                        <span class="pwp-meta-sep">·</span>
                    <?php endif; ?>
                    <span class="pwp-meta-campaign"><?php echo esc_html((string) $track['campaign']); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Barra de progreso / Waveform local -->
        <div class="pwp-card__player" data-pwp-player-ui>
            <?php if ($waveform) : ?>
                <div class="pwp-waveform-wrap" data-pwp-waveform-wrap>
                    <canvas
                        class="pwp-waveform-canvas"
                        data-pwp-waveform="<?php echo esc_attr((string) $track_id); ?>"
                        height="44"
                        aria-label="<?php esc_attr_e('Forma de onda del audio', 'podcastwp'); ?>"
                    ></canvas>
                </div>
            <?php else : ?>
                <input
                    type="range"
                    class="pwp-range pwp-card__range"
                    min="0"
                    max="100"
                    step="0.1"
                    value="0"
                    data-pwp-range="<?php echo esc_attr((string) $track_id); ?>"
                    aria-label="<?php esc_attr_e('Progreso de reproducción', 'podcastwp'); ?>"
                />
            <?php endif; ?>

            <div class="pwp-card__controls-row">
                <div class="pwp-time-group">
                    <span class="pwp-time" data-pwp-current-time>00:00</span>
                    <span class="pwp-time-sep">/</span>
                    <span class="pwp-time" data-pwp-total-time>
                        <?php echo esc_html(!empty($track['duration']) ? (string) $track['duration'] : '00:00'); ?>
                    </span>
                </div>

                <div class="pwp-inline-controls">
                    <button type="button" class="pwp-skip-btn" data-pwp-skip="-10" data-track-id="<?php echo esc_attr((string) $track_id); ?>" title="<?php esc_attr_e('Retroceder 10 s', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Retroceder 10 segundos', 'podcastwp'); ?>">-10s</button>
                    <button type="button" class="pwp-skip-btn" data-pwp-skip="10" data-track-id="<?php echo esc_attr((string) $track_id); ?>" title="<?php esc_attr_e('Avanzar 10 s', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Avanzar 10 segundos', 'podcastwp'); ?>">+10s</button>
                    <button type="button" class="pwp-icon-btn pwp-repeat-btn" data-pwp-repeat title="<?php esc_attr_e('Repetir pista', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Repetir pista', 'podcastwp'); ?>" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M7 7h10v3l4-4-4-4v3H5v6h2V7zm10 10H7v-3l-4 4 4 4v-3h12v-6h-2v4z"/></svg>
                    </button>

                    <button
                        type="button"
                        class="pwp-speed-btn"
                        data-pwp-speed-btn
                        data-speeds="<?php echo esc_attr(implode(',', array_map('strval', $speeds))); ?>"
                        data-speed-value="1"
                        title="<?php esc_attr_e('Cambiar velocidad de reproducción', 'podcastwp'); ?>"
                        aria-label="<?php esc_attr_e('Velocidad de reproducción', 'podcastwp'); ?>"
                    >1x</button>

                    <button type="button" class="pwp-icon-btn pwp-mute-btn" data-pwp-mute aria-label="<?php esc_attr_e('Silenciar', 'podcastwp'); ?>">
                        <svg class="pwp-icon-vol" viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02z"/></svg>
                        <svg class="pwp-icon-muted" viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/></svg>
                    </button>
                    <input type="range" class="pwp-vol-range" min="0" max="1" step="0.05" value="1" data-pwp-volume aria-label="<?php esc_attr_e('Volumen', 'podcastwp'); ?>" />
                </div>
            </div>
        </div>

        <!-- Contenedor oculto para Fallback automático de Google Drive (/preview iframe) -->
        <div class="pwp-drive-fallback" data-pwp-drive-fallback hidden></div>

        <?php if (!empty($player['show_counters'])) : ?>
            <?php $st = is_array($track['stats'] ?? null) ? $track['stats'] : ['view' => 0, 'play' => 0, 'download' => 0, 'share' => 0]; ?>
            <div class="pwp-card__stats" aria-label="<?php esc_attr_e('Estadísticas del audio', 'podcastwp'); ?>">
                <span class="pwp-stat" title="<?php esc_attr_e('Vistas', 'podcastwp'); ?>">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    <span data-pwp-count="view"><?php echo esc_html((string) ($st['view'] ?? 0)); ?></span>
                </span>
                <span class="pwp-stat" title="<?php esc_attr_e('Reproducciones', 'podcastwp'); ?>">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                    <span data-pwp-count="play"><?php echo esc_html((string) ($st['play'] ?? 0)); ?></span>
                </span>
                <span class="pwp-stat" title="<?php esc_attr_e('Descargas', 'podcastwp'); ?>">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span data-pwp-count="download"><?php echo esc_html((string) ($st['download'] ?? 0)); ?></span>
                </span>
                <button
                    type="button"
                    class="pwp-stat pwp-stat--share"
                    data-pwp-share-trigger="<?php echo esc_attr((string) $track_id); ?>"
                    title="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>"
                    aria-label="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>"
                >
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                    <span data-pwp-count="share"><?php echo esc_html((string) ($st['share'] ?? 0)); ?></span>
                </button>
            </div>
        <?php endif; ?>

        <!-- Acciones inferiores: Detalles, Letra, Descargar, Compartir -->
        <div class="pwp-card__actions">
            <button type="button" class="pwp-action-btn" data-pwp-open-drawer="<?php echo esc_attr((string) $track_id); ?>" data-pwp-drawer-mode="details">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M11 7h2v2h-2zm0 4h2v6h-2zm1-9C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z"/></svg>
                <span><?php echo esc_html((string) ($general['text_details'] ?? 'Detalles')); ?></span>
            </button>

            <?php if (!empty($track['hasLyrics'])) : ?>
                <button type="button" class="pwp-action-btn" data-pwp-open-drawer="<?php echo esc_attr((string) $track_id); ?>" data-pwp-drawer-mode="lyrics">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3V5zm0 4h12v2H3V9zm0 4h18v2H3v-2zm0 4h12v2H3v-2z"/></svg>
                    <span><?php echo esc_html((string) ($general['text_lyrics'] ?? 'Letra')); ?></span>
                </button>
            <?php endif; ?>

            <?php if (!empty($track['youtubeUrl'])) : ?>
                <button
                    type="button"
                    class="pwp-action-btn pwp-action-btn--yt"
                    data-pwp-open-yt="<?php echo esc_url((string) $track['youtubeUrl']); ?>"
                    data-yt-title="<?php echo esc_attr((string) $track['title']); ?>"
                >
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.4.5A3 3 0 0 0 .5 6.2C0 8.1 0 12 0 12s0 3.9.5 5.8a3 3 0 0 0 2.1 2.1c1.9.5 9.4.5 9.4.5s7.5 0 9.4-.5a3 3 0 0 0 2.1-2.1c.5-1.9.5-5.8.5-5.8s0-3.9-.5-5.8zM9.6 15.6V8.4l6.3 3.6-6.3 3.6z"/></svg>
                    <span>YouTube</span>
                </button>
            <?php endif; ?>

            <?php if (!empty($track['canDownload'])) : ?>
                <a
                    href="<?php echo esc_url((string) $track['downloadUrl']); ?>"
                    class="pwp-action-btn"
                    data-pwp-download="<?php echo esc_attr((string) $track_id); ?>"
                    <?php if (!empty($track['isExternalDrive'])) : ?>
                        target="_blank" rel="noopener noreferrer"
                    <?php endif; ?>
                >
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M5 20h14v-2H5v2zM19 9h-4V3H9v6H5l7 7 7-7z"/></svg>
                    <span><?php echo esc_html((string) ($general['text_download'] ?? 'Descargar')); ?></span>
                </a>
            <?php endif; ?>

            <?php if (empty($player['show_counters'])) : ?>
                <button
                    type="button"
                    class="pwp-action-btn"
                    data-pwp-share-trigger="<?php echo esc_attr((string) $track_id); ?>"
                >
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92s2.92-1.31 2.92-2.92-1.31-2.92-2.92-2.92z"/></svg>
                    <span><?php echo esc_html((string) ($general['text_share'] ?? 'Compartir')); ?></span>
                </button>
            <?php endif; ?>
        </div>
    </div>
</article>
