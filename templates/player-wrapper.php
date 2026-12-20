<?php
/**
 * Plantilla principal del reproductor PodcastWP (sobrescribible en tema hijo: podcastwp/player-wrapper.php).
 *
 * Variables disponibles:
 * - array  $args        Atributos normalizados del shortcode/bloque.
 * - array  $data        Resultado de PlayerRenderer::queryTracks().
 * - array  $settings    Ajustes globales del plugin.
 * - array  $types       Términos de pwp_audio_type.
 * - array  $campaigns   Términos de pwp_audio_campaign.
 * - string $instance_id ID único de la instancia.
 *
 * @package PodcastWP
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$general      = $settings['general'];
$is_single    = (int) ($args['id'] ?? 0) > 0;
$is_playlist  = is_array($playlist ?? null) && !empty($playlist['id']);
$theme_class  = 'pwp-theme-' . sanitize_html_class((string) ($args['tema'] ?? 'light'));
$view_class   = 'pwp-view-' . sanitize_html_class((string) ($args['vista'] ?? 'grid'));
$grid_cols    = max(1, min(6, (int) ($args['columnas'] ?? 3)));
$tracks       = $data['tracks'] ?? [];
$max_pages    = (int) ($data['max_pages'] ?? 1);
$sticky_on    = !empty($general['sticky_player']);
?>
<div
    id="<?php echo esc_attr($instance_id); ?>"
    class="pwp-app <?php echo esc_attr($theme_class); ?>"
    data-pwp-app
    data-vista="<?php echo esc_attr((string) $args['vista']); ?>"
    data-tipo="<?php echo esc_attr((string) $args['tipo']); ?>"
    data-campana="<?php echo esc_attr((string) $args['campana']); ?>"
    data-limite="<?php echo esc_attr((string) $args['limite']); ?>"
    data-orden="<?php echo esc_attr((string) $args['orden']); ?>"
    data-paged="1"
    data-max-pages="<?php echo esc_attr((string) $max_pages); ?>"
>
    <?php if ($is_playlist) : ?>
        <header id="pwp-playlist-<?php echo esc_attr((string) $playlist['id']); ?>" class="pwp-playlist-hero" data-pwp-playlist-id="<?php echo esc_attr((string) $playlist['id']); ?>">
            <?php if (!empty($playlist['cover'])) : ?>
                <img src="<?php echo esc_url((string) $playlist['cover']); ?>" alt="<?php echo esc_attr((string) $playlist['title']); ?>" class="pwp-playlist-hero__cover" />
            <?php else : ?>
                <div class="pwp-playlist-hero__cover pwp-card__cover--placeholder" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="48" height="48" fill="currentColor"><path d="M15 6H3v2h12V6zm0 4H3v2h12v-2zM3 16h8v-2H3v2zM17 6v8.18c-.31-.11-.65-.18-1-.18-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3V8h3V6h-5z"/></svg>
                </div>
            <?php endif; ?>

            <div class="pwp-playlist-hero__body">
                <span class="pwp-playlist-hero__label"><?php esc_html_e('PLAYLIST', 'podcastwp'); ?></span>
                <h2 class="pwp-playlist-hero__title"><?php echo esc_html((string) $playlist['title']); ?></h2>
                <?php if (!empty($playlist['description'])) : ?>
                    <p class="pwp-playlist-hero__desc"><?php echo esc_html((string) $playlist['description']); ?></p>
                <?php endif; ?>
                <div class="pwp-playlist-hero__meta">
                    <span><?php echo esc_html(sprintf(_n('%d pista', '%d pistas', (int) $playlist['trackCount'], 'podcastwp'), (int) $playlist['trackCount'])); ?></span>
                    <span>·</span>
                    <span title="<?php esc_attr_e('Vistas de la playlist', 'podcastwp'); ?>">👁 <strong data-pwp-pl-count="view"><?php echo esc_html((string) ($playlist['stats']['view'] ?? 0)); ?></strong></span>
                    <span title="<?php esc_attr_e('Veces compartida', 'podcastwp'); ?>">↗ <strong data-pwp-pl-count="share"><?php echo esc_html((string) ($playlist['stats']['share'] ?? 0)); ?></strong></span>
                </div>
                <div class="pwp-playlist-hero__actions">
                    <button type="button" class="pwp-btn-play-all" data-pwp-play-playlist>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                        <span><?php esc_html_e('Reproducir todo', 'podcastwp'); ?></span>
                    </button>
                    <button
                        type="button"
                        class="pwp-action-btn"
                        data-pwp-share-playlist
                        data-playlist-id="<?php echo esc_attr((string) $playlist['id']); ?>"
                        data-playlist-title="<?php echo esc_attr((string) $playlist['title']); ?>"
                        data-playlist-url="<?php echo esc_url((string) $playlist['shareUrl']); ?>"
                    >
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92s2.92-1.31 2.92-2.92-1.31-2.92-2.92-2.92z"/></svg>
                        <span><?php echo esc_html((string) ($general['text_share'] ?? 'Compartir')); ?></span>
                    </button>
                </div>
            </div>
        </header>
    <?php elseif (!$is_single) : ?>
        <?php
        $show_types    = !empty($general['show_filter_types']) && $types !== [];
        $show_campaign = !empty($general['show_filter_campaign']) && $campaigns !== [];
        $show_search   = !empty($general['show_filter_search']);
        $show_views    = !empty($general['show_view_switcher']);
        $has_toolbar   = $show_types || $show_campaign || $show_search || $show_views;
        ?>
        <?php if ($has_toolbar) : ?>
            <header class="pwp-toolbar">
                <?php if ($show_types) : ?>
                    <div class="pwp-filters" role="group" aria-label="<?php esc_attr_e('Filtrar audios por tipo', 'podcastwp'); ?>">
                        <button
                            type="button"
                            class="pwp-pill<?php echo $args['tipo'] === '' ? ' is-active' : ''; ?>"
                            data-pwp-filter-type=""
                        >
                            <?php echo esc_html((string) ($general['text_all_filter'] ?? 'Todos')); ?>
                        </button>
                        <?php foreach ($types as $term) : ?>
                            <button
                                type="button"
                                class="pwp-pill<?php echo $args['tipo'] === $term->slug ? ' is-active' : ''; ?>"
                                data-pwp-filter-type="<?php echo esc_attr($term->slug); ?>"
                            >
                                <?php echo esc_html($term->name); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($show_campaign || $show_search || $show_views) : ?>
                    <div class="pwp-toolbar__controls">
                        <?php if ($show_campaign) : ?>
                            <select class="pwp-select" data-pwp-filter-campaign aria-label="<?php esc_attr_e('Filtrar por campaña', 'podcastwp'); ?>">
                                <option value=""><?php esc_html_e('Todas las campañas', 'podcastwp'); ?></option>
                                <?php foreach ($campaigns as $camp) : ?>
                                    <option value="<?php echo esc_attr($camp->slug); ?>" <?php selected($args['campana'], $camp->slug); ?>>
                                        <?php echo esc_html($camp->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <?php if ($show_search) : ?>
                            <div class="pwp-search-wrap">
                                <input
                                    type="search"
                                    class="pwp-search-input"
                                    data-pwp-search
                                    placeholder="<?php echo esc_attr((string) ($general['text_search'] ?? 'Buscar...')); ?>"
                                    aria-label="<?php echo esc_attr((string) ($general['text_search'] ?? 'Buscar')); ?>"
                                />
                            </div>
                        <?php endif; ?>

                        <?php if ($show_views) : ?>
                            <div class="pwp-view-switcher" role="group" aria-label="<?php esc_attr_e('Cambiar vista', 'podcastwp'); ?>">
                                <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'grid' ? ' is-active' : ''; ?>" data-pwp-set-view="grid" title="<?php esc_attr_e('Vista cuadrícula', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista cuadrícula', 'podcastwp'); ?>">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M3 3h8v8H3V3zm10 0h8v8h-8V3zM3 13h8v8H3v-8zm10 0h8v8h-8v-8z"/></svg>
                                </button>
                                <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'list' ? ' is-active' : ''; ?>" data-pwp-set-view="list" title="<?php esc_attr_e('Vista lista', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista lista', 'podcastwp'); ?>">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M4 6h16v2H4V6zm0 5h16v2H4v-2zm0 5h16v2H4v-2z"/></svg>
                                </button>
                                <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'compact' ? ' is-active' : ''; ?>" data-pwp-set-view="compact" title="<?php esc_attr_e('Vista compacta Spotify', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista compacta Spotify', 'podcastwp'); ?>">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3V5zm0 4h18v2H3V9zm0 4h18v2H3v-2zm0 4h18v2H3v-2z"/></svg>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </header>
        <?php endif; ?>
    <?php endif; ?>

    <div
        class="pwp-tracks <?php echo esc_attr($view_class); ?>"
        style="--pwp-cols: <?php echo esc_attr((string) $grid_cols); ?>;"
        data-pwp-list
        aria-live="polite"
    >
        <?php echo \PodcastWP\Frontend\PlayerRenderer::renderCardsHtml($tracks, $settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>

    <?php if (!$is_single && !$is_playlist && $max_pages > 1) : ?>
        <div class="pwp-pagination" data-pwp-pagination>
            <button type="button" class="pwp-btn pwp-btn--outline" data-pwp-load-more>
                <?php esc_html_e('Cargar más audios', 'podcastwp'); ?>
            </button>
        </div>
    <?php endif; ?>

    <!-- Panel deslizable de Detalles y Letra / Transcripción -->
    <div class="pwp-drawer-backdrop" data-pwp-drawer-backdrop hidden></div>
    <aside class="pwp-drawer <?php echo esc_attr($theme_class); ?>" data-pwp-drawer aria-hidden="true" aria-label="<?php esc_attr_e('Detalles y letra del audio', 'podcastwp'); ?>">
        <div class="pwp-drawer__header">
            <div class="pwp-drawer__title-group">
                <h3 class="pwp-drawer__title" data-pwp-drawer-title></h3>
                <p class="pwp-drawer__subtitle" data-pwp-drawer-subtitle></p>
            </div>
            <button type="button" class="pwp-icon-btn" data-pwp-drawer-close aria-label="<?php esc_attr_e('Cerrar panel', 'podcastwp'); ?>">✕</button>
        </div>

        <div class="pwp-drawer__tabs" role="tablist">
            <button type="button" class="pwp-drawer__tab is-active" role="tab" data-pwp-drawer-tab="details">
                <?php echo esc_html((string) ($general['text_details'] ?? 'Detalles')); ?>
            </button>
            <button type="button" class="pwp-drawer__tab" role="tab" data-pwp-drawer-tab="lyrics">
                <?php echo esc_html((string) ($general['text_lyrics'] ?? 'Letra / Transcripción')); ?>
            </button>
        </div>

        <div class="pwp-drawer__body">
            <div class="pwp-drawer__panel is-active" data-pwp-drawer-panel="details">
                <div class="pwp-drawer__yt" data-pwp-drawer-yt hidden></div>
                <div class="pwp-drawer__description" data-pwp-drawer-description></div>
                <dl class="pwp-credits-list" data-pwp-drawer-credits></dl>
                <dl class="pwp-credits-list pwp-custom-fields-list" data-pwp-drawer-custom></dl>
            </div>

            <div class="pwp-drawer__panel" data-pwp-drawer-panel="lyrics">
                <div class="pwp-lyrics-content" data-pwp-drawer-lyrics></div>
            </div>
        </div>
    </aside>

    <?php if ($sticky_on) : ?>
        <!-- Mini-reproductor flotante inferior (Sticky Player) -->
        <div class="pwp-sticky <?php echo esc_attr($theme_class); ?>" data-pwp-sticky hidden role="region" aria-label="<?php esc_attr_e('Reproductor flotante', 'podcastwp'); ?>">
            <div class="pwp-sticky__inner">
                <div class="pwp-sticky__track">
                    <img class="pwp-sticky__cover" data-pwp-sticky-cover src="" alt="" hidden />
                    <div class="pwp-sticky__info">
                        <strong class="pwp-sticky__title" data-pwp-sticky-title></strong>
                        <span class="pwp-sticky__author" data-pwp-sticky-author></span>
                    </div>
                </div>

                <div class="pwp-sticky__center">
                    <div class="pwp-sticky__buttons">
                        <button type="button" class="pwp-icon-btn" data-pwp-sticky-prev aria-label="<?php esc_attr_e('Anterior', 'podcastwp'); ?>">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M6 6h2v12H6zm3.5 6l8.5 6V6z"/></svg>
                        </button>
                        <button type="button" class="pwp-skip-btn" data-pwp-skip="-10" title="<?php esc_attr_e('Retroceder 10 s', 'podcastwp'); ?>">-10s</button>
                        <button type="button" class="pwp-play-btn pwp-play-btn--sm" data-pwp-sticky-play aria-label="<?php echo esc_attr((string) ($general['text_play'] ?? 'Reproducir')); ?>">
                            <svg class="pwp-icon-play" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                            <svg class="pwp-icon-pause" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                        </button>
                        <button type="button" class="pwp-skip-btn" data-pwp-skip="10" title="<?php esc_attr_e('Avanzar 10 s', 'podcastwp'); ?>">+10s</button>
                        <button type="button" class="pwp-icon-btn" data-pwp-sticky-next aria-label="<?php esc_attr_e('Siguiente', 'podcastwp'); ?>">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg>
                        </button>
                        <button type="button" class="pwp-icon-btn pwp-repeat-btn" data-pwp-repeat title="<?php esc_attr_e('Repetir pista', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Repetir pista', 'podcastwp'); ?>" aria-pressed="false">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M7 7h10v3l4-4-4-4v3H5v6h2V7zm10 10H7v-3l-4 4 4 4v-3h12v-6h-2v4z"/></svg>
                        </button>
                    </div>
                    <div class="pwp-sticky__progress">
                        <span class="pwp-time" data-pwp-sticky-current>00:00</span>
                        <input type="range" class="pwp-range" min="0" max="100" step="0.1" value="0" data-pwp-sticky-range aria-label="<?php esc_attr_e('Progreso', 'podcastwp'); ?>" />
                        <span class="pwp-time" data-pwp-sticky-duration>00:00</span>
                    </div>
                </div>

                <div class="pwp-sticky__actions">
                    <button type="button" class="pwp-icon-btn" data-pwp-sticky-lyrics title="<?php echo esc_attr((string) ($general['text_lyrics'] ?? 'Letra')); ?>" aria-label="<?php echo esc_attr((string) ($general['text_lyrics'] ?? 'Letra')); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M3 5h18v2H3V5zm0 4h12v2H3V9zm0 4h18v2H3v-2zm0 4h12v2H3v-2z"/></svg>
                    </button>
                    <button type="button" class="pwp-icon-btn" data-pwp-sticky-share title="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>" aria-label="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92s2.92-1.31 2.92-2.92-1.31-2.92-2.92-2.92z"/></svg>
                    </button>
                    <button type="button" class="pwp-icon-btn" data-pwp-sticky-close aria-label="<?php esc_attr_e('Cerrar reproductor flotante', 'podcastwp'); ?>">✕</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Datos JSON iniciales de pistas -->
    <script type="application/json" data-pwp-tracks-json><?php echo wp_json_encode($tracks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
</div>
