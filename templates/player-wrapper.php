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
$pl_per_page  = $is_playlist ? (int) ($playlist['settings']['per_page'] ?? 12) : 0;
$pl_order_val = $is_playlist ? (string) ($playlist['settings']['order_mode'] ?? 'manual') : 'manual';
?>
<div
    id="<?php echo esc_attr($instance_id); ?>"
    class="pwp-app <?php echo esc_attr($theme_class); ?>"
    data-pwp-app
    data-vista="<?php echo esc_attr((string) $args['vista']); ?>"
    data-tipo="<?php echo esc_attr((string) $args['tipo']); ?>"
    data-campana="<?php echo esc_attr((string) $args['campana']); ?>"
    data-anio="<?php echo esc_attr((string) ($args['anio'] ?? '')); ?>"
    data-limite="<?php echo esc_attr((string) $args['limite']); ?>"
    data-orden="<?php echo esc_attr((string) $args['orden']); ?>"
    data-paged="1"
    data-max-pages="<?php echo esc_attr((string) $max_pages); ?>"
    data-pl-per-page="<?php echo esc_attr((string) $pl_per_page); ?>"
    data-pl-order="<?php echo esc_attr($pl_order_val); ?>"
>
    <?php if ($is_playlist) : ?>
        <?php
        $pl_set      = is_array($playlist['settings'] ?? null) ? $playlist['settings'] : [];
        $pl_cover_on = !array_key_exists('show_cover', $pl_set) || !empty($pl_set['show_cover']);
        $pl_badge_on = !empty($pl_set['show_badge']);
        $pl_filters  = !empty($pl_set['show_filters']);
        $pl_sort     = !empty($pl_set['show_sort']);
        $pl_views    = !empty($pl_set['show_view_switcher']);
        $pl_pos      = (string) ($pl_set['toolbar_position'] ?? 'hero');
        $pl_order    = (string) ($pl_set['order_mode'] ?? 'manual');
        $pl_btn_text = trim((string) ($pl_set['play_btn_text'] ?? '')) ?: __('Reproducir todo', 'podcastwp');
        $pl_style    = sprintf(
            '--pwp-pl-bg:%s;--pwp-pl-accent:%s;--pwp-pl-title-size:%dpx;--pwp-pl-title-weight:%s;--pwp-pl-title-color:%s;--pwp-pl-desc-size:%dpx;--pwp-pl-desc-weight:%s;--pwp-pl-desc-color:%s;--pwp-pl-btn-bg:%s;--pwp-pl-btn-color:%s;--pwp-pl-btn-size:%dpx;--pwp-pl-btn-weight:%s;',
            esc_attr((string) ($pl_set['hero_bg'] ?? '#FFFFFF')),
            esc_attr((string) ($pl_set['hero_accent'] ?? '#1DB954')),
            (int) ($pl_set['title_size'] ?? 24),
            esc_attr((string) ($pl_set['title_weight'] ?? '800')),
            esc_attr((string) ($pl_set['title_color'] ?? '#141414')),
            (int) ($pl_set['desc_size'] ?? 14),
            esc_attr((string) ($pl_set['desc_weight'] ?? '400')),
            esc_attr((string) ($pl_set['desc_color'] ?? '#5C626A')),
            esc_attr((string) ($pl_set['play_btn_bg'] ?? '#1DB954')),
            esc_attr((string) ($pl_set['play_btn_color'] ?? '#08120B')),
            (int) ($pl_set['play_btn_size'] ?? 13),
            esc_attr((string) ($pl_set['play_btn_weight'] ?? '800'))
        );

        // Recolectar tipos, años y temporadas (podcasts) presentes en esta playlist para filtros rápidos.
        $pl_types   = [];
        $pl_years   = [];
        $pl_seasons = [];
        foreach ($tracks as $t) {
            foreach ((array) ($t['types'] ?? []) as $tt) {
                if (!empty($tt['slug']) && !empty($tt['name'])) {
                    $pl_types[(string) $tt['slug']] = (string) $tt['name'];
                }
            }
            if (!empty($t['year'])) {
                $pl_years[(string) $t['year']] = (string) $t['year'];
            }
            if (!empty($t['isPodcast']) && !empty($t['season'])) {
                $pl_seasons[(string) $t['season']] = (string) $t['season'];
            }
        }
        krsort($pl_years, SORT_NUMERIC);
        ksort($pl_seasons, SORT_NUMERIC);

        // Construir barra horizontal de controles de la playlist (buscador primero y ancho, luego año, otros filtros, limpiar y vista).
        ob_start();
        if ($pl_filters || $pl_sort || $pl_views) :
            ?>
            <div class="pwp-pl-inline-bar">
                <?php if ($pl_filters) : ?>
                    <div class="pwp-search-wrap pwp-pl-search-wrap">
                        <input
                            type="search"
                            class="pwp-search-input"
                            data-pwp-pl-search
                            placeholder="<?php echo esc_attr((string) ($general['text_search'] ?? 'Buscar...')); ?>"
                            aria-label="<?php esc_attr_e('Buscar en la playlist', 'podcastwp'); ?>"
                        />
                    </div>
                <?php endif; ?>

                <?php if ($pl_filters && $pl_years !== []) : ?>
                    <select class="pwp-select pwp-pl-select" data-pwp-pl-filter-year aria-label="<?php esc_attr_e('Filtrar por año de lanzamiento', 'podcastwp'); ?>">
                        <option value=""><?php esc_html_e('Todos los años', 'podcastwp'); ?></option>
                        <?php foreach ($pl_years as $yr) : ?>
                            <option value="<?php echo esc_attr($yr); ?>"><?php echo esc_html($yr); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($pl_filters && $pl_seasons !== []) : ?>
                    <select class="pwp-select pwp-pl-select" data-pwp-pl-filter-season aria-label="<?php esc_attr_e('Filtrar por temporada', 'podcastwp'); ?>">
                        <option value=""><?php esc_html_e('Todas las temporadas', 'podcastwp'); ?></option>
                        <?php foreach ($pl_seasons as $sea) : ?>
                            <option value="<?php echo esc_attr($sea); ?>">
                                <?php echo esc_html(sprintf(__('Temporada %s', 'podcastwp'), $sea)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($pl_filters && count($pl_types) > 1) : ?>
                    <select class="pwp-select pwp-pl-select" data-pwp-pl-filter-select aria-label="<?php esc_attr_e('Filtrar por tipo', 'podcastwp'); ?>">
                        <option value=""><?php echo esc_html((string) ($general['text_all_filter'] ?? 'Todos')); ?></option>
                        <?php foreach ($pl_types as $slug => $name) : ?>
                            <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($pl_sort) : ?>
                    <select class="pwp-select pwp-pl-select" data-pwp-pl-sort aria-label="<?php esc_attr_e('Ordenar pistas', 'podcastwp'); ?>">
                        <option value="manual" <?php selected($pl_order, 'manual'); ?>><?php esc_html_e('Orden original', 'podcastwp'); ?></option>
                        <option value="date_desc" <?php selected($pl_order, 'date_desc'); ?>><?php esc_html_e('Publicación (reciente)', 'podcastwp'); ?></option>
                        <option value="date_asc" <?php selected($pl_order, 'date_asc'); ?>><?php esc_html_e('Publicación (antiguo)', 'podcastwp'); ?></option>
                        <option value="title_asc" <?php selected($pl_order, 'title_asc'); ?>><?php esc_html_e('Ascendente (A–Z)', 'podcastwp'); ?></option>
                        <option value="title_desc" <?php selected($pl_order, 'title_desc'); ?>><?php esc_html_e('Descendente (Z–A)', 'podcastwp'); ?></option>
                        <option value="year_desc" <?php selected($pl_order, 'year_desc'); ?>><?php esc_html_e('Año (reciente)', 'podcastwp'); ?></option>
                        <option value="year_asc" <?php selected($pl_order, 'year_asc'); ?>><?php esc_html_e('Año (antiguo)', 'podcastwp'); ?></option>
                    </select>
                <?php endif; ?>

                <?php if ($pl_filters || $pl_sort) : ?>
                    <button type="button" class="pwp-clear-btn" data-pwp-pl-clear>
                        <?php esc_html_e('Limpiar filtros', 'podcastwp'); ?>
                    </button>
                <?php endif; ?>

                <?php if ($pl_views) : ?>
                    <div class="pwp-view-switcher" role="group" aria-label="<?php esc_attr_e('Cambiar vista', 'podcastwp'); ?>">
                        <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'grid' ? ' is-active' : ''; ?>" data-pwp-set-view="grid" title="<?php esc_attr_e('Vista cuadrícula', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista cuadrícula', 'podcastwp'); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M3 3h8v8H3V3zm10 0h8v8h-8V3zM3 13h8v8H3v-8zm10 0h8v8h-8v-8z"/></svg>
                        </button>
                        <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'list' ? ' is-active' : ''; ?>" data-pwp-set-view="list" title="<?php esc_attr_e('Vista lista', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista lista', 'podcastwp'); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M4 6h16v2H4V6zm0 5h16v2H4v-2zm0 5h16v2H4v-2z"/></svg>
                        </button>
                        <button type="button" class="pwp-icon-btn<?php echo $args['vista'] === 'compact' ? ' is-active' : ''; ?>" data-pwp-set-view="compact" title="<?php esc_attr_e('Vista compacta Spotify', 'podcastwp'); ?>" aria-label="<?php esc_attr_e('Vista compacta Spotify', 'podcastwp'); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3V5zm0 4h18v2H3V9zm0 4h18v2H3v-2zm0 4h18v2H3v-2z"/></svg>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        endif;
        $pl_controls_html = (string) ob_get_clean();
        ?>
        <header
            id="pwp-playlist-<?php echo esc_attr((string) $playlist['id']); ?>"
            class="pwp-playlist-hero"
            style="<?php echo esc_attr($pl_style); ?>"
            data-pwp-playlist-id="<?php echo esc_attr((string) $playlist['id']); ?>"
        >
            <?php if ($pl_cover_on) : ?>
                <?php if (!empty($playlist['cover'])) : ?>
                    <img src="<?php echo esc_url((string) $playlist['cover']); ?>" alt="<?php echo esc_attr((string) $playlist['title']); ?>" class="pwp-playlist-hero__cover" />
                <?php else : ?>
                    <div class="pwp-playlist-hero__cover pwp-card__cover--placeholder" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="48" height="48" fill="currentColor"><path d="M15 6H3v2h12V6zm0 4H3v2h12v-2zM3 16h8v-2H3v2zM17 6v8.18c-.31-.11-.65-.18-1-.18-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3V8h3V6h-5z"/></svg>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="pwp-playlist-hero__body">
                <?php if ($pl_badge_on) : ?>
                    <span class="pwp-playlist-hero__label"><?php esc_html_e('PLAYLIST', 'podcastwp'); ?></span>
                <?php endif; ?>

                <h2 class="pwp-playlist-hero__title"><?php echo esc_html((string) $playlist['title']); ?></h2>

                <?php if (!empty($playlist['description'])) : ?>
                    <p class="pwp-playlist-hero__desc"><?php echo esc_html((string) $playlist['description']); ?></p>
                <?php endif; ?>

                <div class="pwp-playlist-hero__meta">
                    <span class="pwp-stat" title="<?php esc_attr_e('Total de pistas', 'podcastwp'); ?>">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                        <span><?php echo esc_html(sprintf(_n('%d pista', '%d pistas', (int) $playlist['trackCount'], 'podcastwp'), (int) $playlist['trackCount'])); ?></span>
                    </span>
                    <span class="pwp-stat" title="<?php esc_attr_e('Vistas de la playlist', 'podcastwp'); ?>">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        <span data-pwp-pl-count="view"><?php echo esc_html((string) ($playlist['stats']['view'] ?? 0)); ?></span>
                    </span>
                    <button
                        type="button"
                        class="pwp-stat pwp-stat--share pwp-stat--share-inline"
                        data-pwp-share-playlist
                        data-playlist-id="<?php echo esc_attr((string) $playlist['id']); ?>"
                        data-playlist-title="<?php echo esc_attr((string) $playlist['title']); ?>"
                        data-playlist-url="<?php echo esc_url((string) $playlist['shareUrl']); ?>"
                        title="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>"
                        aria-label="<?php echo esc_attr((string) ($general['text_share'] ?? 'Compartir')); ?>"
                    >
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        <span data-pwp-pl-count="share"><?php echo esc_html((string) ($playlist['stats']['share'] ?? 0)); ?></span>
                    </button>
                </div>

                <div class="pwp-playlist-hero__actions">
                    <button type="button" class="pwp-btn-play-all" data-pwp-play-playlist>
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                        <span><?php echo esc_html($pl_btn_text); ?></span>
                    </button>

                    <?php if ($pl_pos === 'hero' && $pl_controls_html !== '') : ?>
                        <?php echo $pl_controls_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <?php if ($pl_pos === 'below' && $pl_controls_html !== '') : ?>
            <div class="pwp-toolbar pwp-toolbar--playlist">
                <?php echo $pl_controls_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php endif; ?>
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

                        <?php if (!empty($years) && is_array($years)) : ?>
                            <select class="pwp-select" data-pwp-filter-year aria-label="<?php esc_attr_e('Filtrar por año de lanzamiento', 'podcastwp'); ?>">
                                <option value=""><?php esc_html_e('Todos los años', 'podcastwp'); ?></option>
                                <?php foreach ($years as $yr) : ?>
                                    <option value="<?php echo esc_attr((string) $yr); ?>" <?php selected((string) ($args['anio'] ?? ''), (string) $yr); ?>>
                                        <?php echo esc_html((string) $yr); ?>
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

                        <?php if ($show_types || $show_campaign || $show_search || !empty($years)) : ?>
                            <button type="button" class="pwp-clear-btn" data-pwp-clear-filters>
                                <?php esc_html_e('Limpiar filtros', 'podcastwp'); ?>
                            </button>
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

    <?php if ($is_playlist) : ?>
        <div class="pwp-empty" data-pwp-pl-empty hidden>
            <?php echo esc_html((string) ($general['text_no_results'] ?? __('No se encontraron audios que coincidan con tu búsqueda.', 'podcastwp'))); ?>
        </div>
        <nav class="pwp-pl-pagination" data-pwp-pl-pagination hidden aria-label="<?php esc_attr_e('Paginación de la playlist', 'podcastwp'); ?>"></nav>
    <?php endif; ?>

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
