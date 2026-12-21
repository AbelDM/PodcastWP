/**
 * Motor principal ES6+ del reproductor estilo Spotify de PodcastWP.
 *
 * Incluye: reproducción única global, Waveform local, fallback automático de Google Drive
 * a iframe /preview, marcas de tiempo clicables, filtros AJAX sin recarga, Drawer de
 * Detalles/Letra, Mini-reproductor flotante (Sticky Player) y atajos de teclado.
 *
 * @package PodcastWP
 */

(() => {
    'use strict';

    const config = window.pwpFrontendConfig || {
        ajaxUrl: '',
        nonce: '',
        stickyEnabled: true,
        waveformEnabled: true,
        autoplayNext: true,
        texts: {},
    };

    const normalizeStr = (str) =>
        String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');

    const formatTime = (seconds) => {
        if (!Number.isFinite(seconds) || seconds < 0) return '00:00';
        const s = Math.floor(seconds);
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const rem = s % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${pad(h)}:${pad(m)}:${pad(rem)}` : `${pad(m)}:${pad(rem)}`;
    };

    const extractYouTubeId = (rawUrl) => {
        if (!rawUrl) return '';
        try {
            const url = new URL(rawUrl);
            const host = url.hostname.toLowerCase();
            let id = '';
            if (host === 'youtu.be') {
                id = url.pathname.replace(/^\/+/, '').split('/')[0] || '';
            } else if (host.endsWith('youtube.com')) {
                if (url.searchParams.has('v')) {
                    id = url.searchParams.get('v') || '';
                } else {
                    const m = url.pathname.match(/\/(?:embed|shorts|live)\/([a-zA-Z0-9_-]{11})/);
                    if (m && m[1]) id = m[1];
                }
            }
            return /^[a-zA-Z0-9_-]{11}$/.test(id) ? id : '';
        } catch {
            return '';
        }
    };

    let ytModalEl = null;

    const closeYouTubePopup = () => {
        if (!ytModalEl) return;
        const iframe = ytModalEl.querySelector('iframe');
        if (iframe) iframe.src = '';
        ytModalEl.hidden = true;
        document.documentElement.classList.remove('pwp-drawer-open');
    };

    const openYouTubePopup = (url, title = 'YouTube') => {
        const videoId = extractYouTubeId(url);
        if (!videoId) {
            window.open(url, '_blank', 'noopener,noreferrer');
            return;
        }

        if (!ytModalEl) {
            ytModalEl = document.createElement('div');
            ytModalEl.className = 'pwp-yt-modal';
            ytModalEl.setAttribute('role', 'dialog');
            ytModalEl.setAttribute('aria-modal', 'true');
            ytModalEl.innerHTML = `
                <div class="pwp-yt-modal__dialog">
                    <div class="pwp-yt-modal__header">
                        <h3 class="pwp-yt-modal__title"></h3>
                        <button type="button" class="pwp-yt-modal__close" aria-label="Cerrar video">✕</button>
                    </div>
                    <div class="pwp-yt-modal__frame">
                        <iframe allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
                    </div>
                </div>
            `;
            ytModalEl.addEventListener('click', (e) => {
                if (e.target === ytModalEl || (e.target instanceof Element && e.target.closest('.pwp-yt-modal__close'))) {
                    closeYouTubePopup();
                }
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && ytModalEl && !ytModalEl.hidden) {
                    closeYouTubePopup();
                }
            });
            document.body.appendChild(ytModalEl);
        }

        const titleEl = ytModalEl.querySelector('.pwp-yt-modal__title');
        const iframe = ytModalEl.querySelector('iframe');
        if (titleEl) titleEl.textContent = title || 'YouTube';
        if (iframe) {
            iframe.src = `https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&rel=0`;
        }
        ytModalEl.hidden = false;
        document.documentElement.classList.add('pwp-drawer-open');
    };

    const trackAnalytics = (audioId, eventType, onRecorded = null) => {
        if (!config.ajaxUrl || !config.nonce || !audioId) return;
        const body = new URLSearchParams({
            action: 'pwp_track_event',
            nonce: config.nonce,
            audio_id: String(audioId),
            event_type: eventType,
        });
        fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString(),
        })
            .then((r) => r.json())
            .then((json) => {
                if (json && json.success && json.data && json.data.recorded && typeof onRecorded === 'function') {
                    onRecorded();
                }
            })
            .catch(() => {});
    };

    class PodcastWPApp {
        /** @param {HTMLElement} root */
        constructor(root) {
            this.root = root;
            this.listEl = root.querySelector('[data-pwp-list]');
            this.tracks = new Map();
            this.trackOrder = [];
            this.waveforms = new Map();
            this.playedTracked = new Set();
            this.viewedTracked = new Set();

            this.audio = new Audio();
            this.audio.preload = 'metadata';
            if ('controlsList' in this.audio) {
                this.audio.setAttribute('controlsList', 'nodownload');
            }

            this.activeTrackId = null;
            this.driveAttempt = 0;
            this.isRepeat = false;
            this.searchTimer = null;

            this.state = {
                tipo: root.dataset.tipo || '',
                campana: root.dataset.campana || '',
                anio: root.dataset.anio || '',
                vista: root.dataset.vista || 'grid',
                limite: Number(root.dataset.limite || 12),
                orden: root.dataset.orden || 'date_desc',
                search: '',
                paged: Number(root.dataset.paged || 1),
                maxPages: Number(root.dataset.maxPages || 1),
                plType: '',
                plYear: '',
                plSeason: '',
                plSearch: '',
                plSort: root.dataset.plOrder || 'manual',
                plDefaultSort: root.dataset.plOrder || 'manual',
                plPage: 1,
                plPerPage: Number(root.dataset.plPerPage || 0),
            };

            // Drawer elements (portal a document.body para quedar siempre por encima del menú del tema)
            this.drawer = root.querySelector('[data-pwp-drawer]');
            this.drawerBackdrop = root.querySelector('[data-pwp-drawer-backdrop]');

            // Sticky player elements (portal a document.body)
            this.sticky = root.querySelector('[data-pwp-sticky]');

            this.mountOverlaysToBody();
            this.loadInitialTracks();
            this.initWaveforms();
            if (this.state.plPerPage > 0) {
                this.applyPlaylistFilterAndSort();
            }
            this.initViewObserver();
            this.bindAudioEvents();
            this.bindUiEvents();
            this.bindOverlayEvents();
            this.bindKeyboardShortcuts();
            this.handleDeepLinkHash();
        }

        mountOverlaysToBody() {
            if (this.drawerBackdrop && this.drawerBackdrop.parentElement !== document.body) {
                document.body.appendChild(this.drawerBackdrop);
            }
            if (this.drawer && this.drawer.parentElement !== document.body) {
                document.body.appendChild(this.drawer);
            }
            if (this.sticky && this.sticky.parentElement !== document.body) {
                document.body.appendChild(this.sticky);
            }
        }

        loadInitialTracks() {
            const jsonEl = this.root.querySelector('[data-pwp-tracks-json]');
            if (!jsonEl) return;
            try {
                const parsed = JSON.parse(jsonEl.textContent || '[]');
                if (Array.isArray(parsed)) {
                    this.registerTracks(parsed, true);
                }
            } catch {
                // Ignorar JSON malformado.
            }
        }

        registerTracks(tracksArray, reset = false) {
            if (reset) {
                this.tracks.clear();
                this.trackOrder = [];
            }
            tracksArray.forEach((track) => {
                const id = Number(track.id);
                if (!id) return;
                this.tracks.set(id, track);
                if (!this.trackOrder.includes(id)) {
                    this.trackOrder.push(id);
                }
            });
        }

        initWaveforms() {
            if (!config.waveformEnabled || typeof window.PodcastWPWaveform !== 'function') return;

            this.root.querySelectorAll('[data-pwp-waveform]').forEach((canvas) => {
                if (!(canvas instanceof HTMLCanvasElement)) return;
                const trackId = Number(canvas.getAttribute('data-pwp-waveform'));
                const track = this.tracks.get(trackId);
                if (!track) return;

                const wf = new window.PodcastWPWaveform(canvas, trackId, track.streamUrl, (ratio) => {
                    if (this.activeTrackId !== trackId) {
                        this.playTrack(trackId, null, ratio);
                    } else if (Number.isFinite(this.audio.duration) && this.audio.duration > 0) {
                        this.audio.currentTime = ratio * this.audio.duration;
                    }
                });
                this.waveforms.set(trackId, wf);
            });
        }

        incrementCardCounter(trackId, metric) {
            const card = this.root.querySelector(`[data-pwp-card][data-track-id="${trackId}"]`);
            if (!card) return;
            const el = card.querySelector(`[data-pwp-count="${metric}"]`);
            if (el) {
                const current = parseInt(el.textContent || '0', 10) || 0;
                el.textContent = String(current + 1);
            }
        }

        incrementPlaylistCounter(metric) {
            const el = this.root.querySelector(`[data-pwp-pl-count="${metric}"]`);
            if (el) {
                const current = parseInt(el.textContent || '0', 10) || 0;
                el.textContent = String(current + 1);
            }
        }

        initViewObserver() {
            const plHero = this.root.querySelector('[data-pwp-playlist-id]');
            if (plHero) {
                const plId = Number(plHero.getAttribute('data-pwp-playlist-id') || 0);
                if (plId && !this.viewedTracked.has(`pl_${plId}`)) {
                    this.viewedTracked.add(`pl_${plId}`);
                    trackAnalytics(plId, 'view', () => this.incrementPlaylistCounter('view'));
                }
            }

            const cards = this.root.querySelectorAll('[data-pwp-card]');
            if (!cards.length) return;

            const recordCardView = (card) => {
                const id = Number(card.getAttribute('data-track-id') || 0);
                if (!id || this.viewedTracked.has(id)) return;
                this.viewedTracked.add(id);
                trackAnalytics(id, 'view', () => this.incrementCardCounter(id, 'view'));
            };

            if ('IntersectionObserver' in window) {
                const io = new IntersectionObserver(
                    (entries) => {
                        entries.forEach((entry) => {
                            if (entry.isIntersecting) {
                                recordCardView(entry.target);
                                io.unobserve(entry.target);
                            }
                        });
                    },
                    { threshold: 0.35 }
                );
                cards.forEach((c) => io.observe(c));
            } else {
                cards.forEach(recordCardView);
            }
        }

        bindAudioEvents() {
            this.audio.addEventListener('timeupdate', () => this.syncProgressUI());
            this.audio.addEventListener('loadedmetadata', () => this.syncProgressUI());
            this.audio.addEventListener('play', () => this.syncPlayingState(true));
            this.audio.addEventListener('pause', () => this.syncPlayingState(false));

            this.audio.addEventListener('ended', () => {
                if (this.isRepeat && this.activeTrackId) {
                    this.audio.currentTime = 0;
                    this.audio.play().catch(() => {});
                    return;
                }
                this.syncPlayingState(false);
                if (config.autoplayNext) {
                    this.playAdjacent(1);
                }
            });

            // Fallback híbrido automático para Google Drive si falla el stream directo o hay CORS.
            this.audio.addEventListener('error', () => {
                if (!this.activeTrackId) return;
                const track = this.tracks.get(this.activeTrackId);
                if (!track || track.sourceType !== 'gdrive') return;

                if (this.driveAttempt === 0 && track.largeUrl && track.largeUrl !== this.audio.src) {
                    this.driveAttempt = 1;
                    this.audio.src = track.largeUrl;
                    this.audio.play().catch(() => this.activateDriveIframeFallback(track));
                    return;
                }

                this.activateDriveIframeFallback(track);
            });
        }

        activateDriveIframeFallback(track) {
            if (!track || !track.previewUrl) return;
            const card = this.root.querySelector(`[data-pwp-card][data-track-id="${track.id}"]`);
            if (!card) return;

            const playerUi = card.querySelector('[data-pwp-player-ui]');
            const fallbackBox = card.querySelector('[data-pwp-drive-fallback]');
            if (playerUi instanceof HTMLElement) {
                playerUi.hidden = true;
            }
            if (fallbackBox instanceof HTMLElement) {
                fallbackBox.innerHTML = '';
                const notice = document.createElement('div');
                notice.className = 'pwp-drive-fallback__notice';
                notice.textContent =
                    (config.texts && config.texts.driveFallback) ||
                    'Reproduciendo mediante vista previa segura de Google Drive.';

                const iframe = document.createElement('iframe');
                iframe.src = track.previewUrl;
                iframe.allow = 'autoplay';
                iframe.loading = 'lazy';
                iframe.setAttribute('title', track.title || 'Google Drive Audio');

                fallbackBox.appendChild(notice);
                fallbackBox.appendChild(iframe);
                fallbackBox.hidden = false;
            }

            this.syncPlayingState(false);
        }

        playTrack(trackId, seekSeconds = null, seekRatio = null) {
            const track = this.tracks.get(trackId);
            if (!track) return;

            // Si ya está activo el mismo audio, alternar play/pausa (salvo salto explícito).
            if (this.activeTrackId === trackId && seekSeconds === null && seekRatio === null) {
                if (this.audio.paused) {
                    this.audio.play().catch(() => {});
                } else {
                    this.audio.pause();
                }
                return;
            }

            // Si es Google Drive sin streamUrl pero con previewUrl, activar iframe directamente.
            if (track.sourceType === 'gdrive' && !track.streamUrl && track.previewUrl) {
                this.activateDriveIframeFallback(track);
                return;
            }

            if (!track.streamUrl) return;

            this.activeTrackId = trackId;
            this.driveAttempt = 0;

            const card = this.root.querySelector(`[data-pwp-card][data-track-id="${trackId}"]`);
            const speedBtn = card ? card.querySelector('[data-pwp-speed-btn]') : null;
            const volInput = card ? card.querySelector('[data-pwp-volume]') : null;

            this.audio.src = track.streamUrl;
            this.audio.playbackRate = speedBtn instanceof HTMLElement ? Number(speedBtn.dataset.speedValue || 1) : 1;
            this.audio.volume = volInput instanceof HTMLInputElement ? Number(volInput.value || 1) : 1;

            const applySeek = () => {
                if (seekSeconds !== null && Number.isFinite(seekSeconds)) {
                    this.audio.currentTime = Math.min(seekSeconds, this.audio.duration || seekSeconds);
                } else if (seekRatio !== null && Number.isFinite(this.audio.duration) && this.audio.duration > 0) {
                    this.audio.currentTime = seekRatio * this.audio.duration;
                }
            };

            if (seekSeconds !== null || seekRatio !== null) {
                this.audio.addEventListener('loadedmetadata', applySeek, { once: true });
            }

            this.audio.play().catch(() => {
                if (track.sourceType === 'gdrive') {
                    this.activateDriveIframeFallback(track);
                }
            });

            // Mejorar Waveform con Web Audio API en segundo plano para archivos locales.
            const wf = this.waveforms.get(trackId);
            if (wf && track.sourceType === 'local') {
                wf.enhanceWithRealAudio();
            }

            // Registrar reproducción en analítica una sola vez por sesión/pista.
            if (!this.playedTracked.has(trackId)) {
                this.playedTracked.add(trackId);
                trackAnalytics(trackId, 'play', () => this.incrementCardCounter(trackId, 'play'));
            }

            this.updateStickyTrack(track);
        }

        toggleRepeat() {
            this.isRepeat = !this.isRepeat;
            document.querySelectorAll('[data-pwp-repeat]').forEach((btn) => {
                btn.classList.toggle('is-active', this.isRepeat);
                btn.setAttribute('aria-pressed', this.isRepeat ? 'true' : 'false');
            });
        }

        skipSeconds(delta, trackId = null) {
            const targetId = trackId || this.activeTrackId;
            if (!targetId) return;

            if (this.activeTrackId !== targetId) {
                this.playTrack(targetId, Math.max(0, delta));
                return;
            }

            const duration = Number.isFinite(this.audio.duration) ? this.audio.duration : this.audio.currentTime + Math.max(0, delta);
            const nextTime = Math.max(0, Math.min(duration, (this.audio.currentTime || 0) + delta));
            this.audio.currentTime = nextTime;
            this.syncProgressUI();
        }

        playAdjacent(direction) {
            if (!this.trackOrder.length || !this.activeTrackId) return;
            const idx = this.trackOrder.indexOf(this.activeTrackId);
            if (idx === -1) return;
            const nextIdx = (idx + direction + this.trackOrder.length) % this.trackOrder.length;
            this.playTrack(this.trackOrder[nextIdx]);
        }

        syncPlayingState(isPlaying) {
            this.root.querySelectorAll('[data-pwp-card]').forEach((card) => {
                const id = Number(card.getAttribute('data-track-id'));
                card.classList.toggle('is-playing', isPlaying && id === this.activeTrackId);
            });

            if (this.sticky) {
                const stickyPlay = this.sticky.querySelector('[data-pwp-sticky-play]');
                if (stickyPlay) {
                    stickyPlay.classList.toggle('is-playing', isPlaying);
                }
            }
        }

        syncProgressUI() {
            if (!this.activeTrackId) return;
            const current = this.audio.currentTime || 0;
            const duration = Number.isFinite(this.audio.duration) ? this.audio.duration : 0;
            const ratio = duration > 0 ? current / duration : 0;

            const card = this.root.querySelector(`[data-pwp-card][data-track-id="${this.activeTrackId}"]`);
            if (card) {
                const curEl = card.querySelector('[data-pwp-current-time]');
                const totEl = card.querySelector('[data-pwp-total-time]');
                const range = card.querySelector('[data-pwp-range]');
                if (curEl) curEl.textContent = formatTime(current);
                if (totEl && duration > 0) totEl.textContent = formatTime(duration);
                if (range instanceof HTMLInputElement) range.value = String(ratio * 100);
            }

            const wf = this.waveforms.get(this.activeTrackId);
            if (wf) wf.setProgress(ratio);

            if (this.sticky && !this.sticky.hidden) {
                const sCur = this.sticky.querySelector('[data-pwp-sticky-current]');
                const sTot = this.sticky.querySelector('[data-pwp-sticky-duration]');
                const sRange = this.sticky.querySelector('[data-pwp-sticky-range]');
                if (sCur) sCur.textContent = formatTime(current);
                if (sTot && duration > 0) sTot.textContent = formatTime(duration);
                if (sRange instanceof HTMLInputElement) sRange.value = String(ratio * 100);
            }
        }

        updateStickyTrack(track) {
            if (!this.sticky || !config.stickyEnabled) return;
            const cover = this.sticky.querySelector('[data-pwp-sticky-cover]');
            const title = this.sticky.querySelector('[data-pwp-sticky-title]');
            const author = this.sticky.querySelector('[data-pwp-sticky-author]');

            if (cover instanceof HTMLImageElement) {
                if (track.cover) {
                    cover.src = track.cover;
                    cover.alt = track.title || '';
                    cover.hidden = false;
                } else {
                    cover.hidden = true;
                }
            }
            if (title) title.textContent = track.title || '';
            if (author) author.textContent = track.author || track.campaign || '';

            this.sticky.hidden = false;
        }

        openDrawer(trackId, mode = 'details') {
            if (!this.drawer) return;
            const track = this.tracks.get(trackId);
            if (!track) return;

            const titleEl = this.drawer.querySelector('[data-pwp-drawer-title]');
            const subEl = this.drawer.querySelector('[data-pwp-drawer-subtitle]');
            const ytEl = this.drawer.querySelector('[data-pwp-drawer-yt]');
            const descEl = this.drawer.querySelector('[data-pwp-drawer-description]');
            const creditsEl = this.drawer.querySelector('[data-pwp-drawer-credits]');
            const customEl = this.drawer.querySelector('[data-pwp-drawer-custom]');
            const lyricsEl = this.drawer.querySelector('[data-pwp-drawer-lyrics]');

            if (titleEl) titleEl.textContent = track.title || '';
            const dateDisplay = track.isPodcast && track.broadcastFormatted ? track.broadcastFormatted : track.year;
            if (subEl) subEl.textContent = [track.author, track.episodeLabel, dateDisplay].filter(Boolean).join(' · ');
            if (ytEl instanceof HTMLElement) {
                ytEl.innerHTML = '';
                if (track.youtubeUrl) {
                    const ytBtn = document.createElement('button');
                    ytBtn.type = 'button';
                    ytBtn.className = 'pwp-action-btn pwp-action-btn--yt';
                    ytBtn.setAttribute('data-pwp-open-yt', track.youtubeUrl);
                    ytBtn.setAttribute('data-yt-title', track.title || 'YouTube');
                    ytBtn.textContent = '▶ Ver video en YouTube';
                    ytEl.appendChild(ytBtn);
                    ytEl.hidden = false;
                } else {
                    ytEl.hidden = true;
                }
            }
            if (descEl) descEl.innerHTML = track.descriptionHtml || '';

            if (creditsEl) {
                creditsEl.innerHTML = '';
                (track.credits || []).forEach((item) => {
                    const wrap = document.createElement('div');
                    const dt = document.createElement('dt');
                    const dd = document.createElement('dd');
                    dt.textContent = item.label;
                    if (Array.isArray(item.items) && item.items.length > 1) {
                        const ul = document.createElement('ul');
                        ul.className = 'pwp-credit-ul';
                        item.items.forEach((name) => {
                            const li = document.createElement('li');
                            li.textContent = name;
                            ul.appendChild(li);
                        });
                        dd.appendChild(ul);
                    } else {
                        dd.textContent = item.value;
                    }
                    wrap.append(dt, dd);
                    creditsEl.appendChild(wrap);
                });
            }

            if (customEl instanceof HTMLElement) {
                customEl.innerHTML = '';
                const customList = Array.isArray(track.customFields) ? track.customFields : [];
                customEl.hidden = customList.length === 0;
                customList.forEach((field) => {
                    const wrap = document.createElement('div');
                    const dt = document.createElement('dt');
                    const dd = document.createElement('dd');
                    dt.textContent = field.label;
                    if (field.type === 'url') {
                        const a = document.createElement('a');
                        a.href = field.value;
                        a.target = '_blank';
                        a.rel = 'noopener noreferrer';
                        a.textContent = field.value;
                        dd.appendChild(a);
                    } else {
                        dd.textContent = field.value;
                    }
                    wrap.append(dt, dd);
                    customEl.appendChild(wrap);
                });
            }

            if (lyricsEl) {
                lyricsEl.innerHTML =
                    track.lyricsHtml ||
                    `<p>${(config.texts && config.texts.noLyrics) || 'Sin letra disponible.'}</p>`;
            }

            this.switchDrawerTab(mode);
            this.drawer.classList.add('is-open');
            this.drawer.setAttribute('aria-hidden', 'false');
            if (this.drawerBackdrop) this.drawerBackdrop.hidden = false;
            document.documentElement.classList.add('pwp-drawer-open');
        }

        switchDrawerTab(mode) {
            if (!this.drawer) return;
            this.drawer.querySelectorAll('[data-pwp-drawer-tab]').forEach((tab) => {
                tab.classList.toggle('is-active', tab.getAttribute('data-pwp-drawer-tab') === mode);
            });
            this.drawer.querySelectorAll('[data-pwp-drawer-panel]').forEach((panel) => {
                panel.classList.toggle('is-active', panel.getAttribute('data-pwp-drawer-panel') === mode);
            });
        }

        closeDrawer() {
            if (!this.drawer) return;
            this.drawer.classList.remove('is-open');
            this.drawer.setAttribute('aria-hidden', 'true');
            if (this.drawerBackdrop) this.drawerBackdrop.hidden = true;
            document.documentElement.classList.remove('pwp-drawer-open');
        }

        applyPlaylistFilterAndSort() {
            if (!this.listEl) return;
            const cards = Array.from(this.listEl.querySelectorAll('[data-pwp-card]'));
            if (!cards.length) return;

            const query = normalizeStr(this.state.plSearch);
            const typeFilter = this.state.plType || '';
            const yearFilter = this.state.plYear || '';
            const seasonFilter = this.state.plSeason || '';
            const sortMode = this.state.plSort || 'manual';
            const perPage = Number(this.state.plPerPage || 0);

            const sorted = cards.sort((a, b) => {
                const ta = this.tracks.get(Number(a.getAttribute('data-track-id'))) || {};
                const tb = this.tracks.get(Number(b.getAttribute('data-track-id'))) || {};

                if (sortMode === 'date_desc') {
                    return (Number(tb.publishedAt) || 0) - (Number(ta.publishedAt) || 0);
                }
                if (sortMode === 'date_asc') {
                    return (Number(ta.publishedAt) || 0) - (Number(tb.publishedAt) || 0);
                }
                if (sortMode === 'title_asc') {
                    return String(ta.title || '').localeCompare(String(tb.title || ''), undefined, { sensitivity: 'base' });
                }
                if (sortMode === 'title_desc') {
                    return String(tb.title || '').localeCompare(String(ta.title || ''), undefined, { sensitivity: 'base' });
                }
                if (sortMode === 'year_desc') {
                    return (Number(tb.year) || 0) - (Number(ta.year) || 0);
                }
                if (sortMode === 'year_asc') {
                    return (Number(ta.year) || 9999) - (Number(tb.year) || 9999);
                }
                return (Number(ta.manualIndex) || 0) - (Number(tb.manualIndex) || 0);
            });

            const matched = [];
            sorted.forEach((card) => {
                const id = Number(card.getAttribute('data-track-id'));
                const track = this.tracks.get(id) || {};
                const typeSlugs = (track.types || []).map((t) => t.slug);
                const matchesType = !typeFilter || typeSlugs.includes(typeFilter);
                const matchesYear = !yearFilter || String(track.year || '') === yearFilter;
                const matchesSeason = !seasonFilter || String(track.season || '') === seasonFilter;
                const haystack = normalizeStr(
                    track.searchBlob || `${track.title || ''} ${track.author || ''} ${track.year || ''} ${track.campaign || ''}`
                );
                const matchesQuery = !query || haystack.includes(query);

                this.listEl.appendChild(card);
                if (matchesType && matchesYear && matchesSeason && matchesQuery) {
                    matched.push({ card, id });
                } else {
                    card.hidden = true;
                    card.classList.add('is-hidden');
                }
            });

            const totalMatched = matched.length;
            const totalPages = perPage > 0 ? Math.max(1, Math.ceil(totalMatched / perPage)) : 1;
            if (this.state.plPage > totalPages) {
                this.state.plPage = totalPages;
            }
            const start = perPage > 0 ? (this.state.plPage - 1) * perPage : 0;
            const end = perPage > 0 ? start + perPage : totalMatched;

            const newOrder = [];
            matched.forEach((item, index) => {
                const visible = index >= start && index < end;
                item.card.hidden = !visible;
                item.card.classList.toggle('is-hidden', !visible);
                newOrder.push(item.id);
            });

            const emptyEl = this.root.querySelector('[data-pwp-pl-empty]');
            if (emptyEl instanceof HTMLElement) {
                emptyEl.hidden = totalMatched > 0;
            }

            this.renderPlaylistPagination(totalPages);
            this.trackOrder = newOrder;
            window.requestAnimationFrame(() => {
                this.waveforms.forEach((wf) => wf.draw());
            });
        }

        renderPlaylistPagination(totalPages) {
            const nav = this.root.querySelector('[data-pwp-pl-pagination]');
            if (!(nav instanceof HTMLElement)) return;

            nav.innerHTML = '';
            if (totalPages <= 1) {
                nav.hidden = true;
                return;
            }

            const current = this.state.plPage;
            const addBtn = (label, page, disabled = false, active = false) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `pwp-page-btn${active ? ' is-active' : ''}`;
                btn.textContent = label;
                btn.disabled = disabled;
                btn.setAttribute('data-pwp-pl-page', String(page));
                nav.appendChild(btn);
            };

            addBtn('‹', Math.max(1, current - 1), current <= 1, false);
            for (let p = 1; p <= totalPages; p++) {
                addBtn(String(p), p, false, p === current);
            }
            addBtn('›', Math.min(totalPages, current + 1), current >= totalPages, false);

            nav.hidden = false;
        }

        async fetchFiltered(append = false) {
            if (!config.ajaxUrl || !this.listEl) return;
            this.listEl.classList.add('is-loading');

            const body = new URLSearchParams({
                action: 'pwp_filter_audios',
                nonce: config.nonce,
                tipo: this.state.tipo,
                campana: this.state.campana,
                anio: this.state.anio,
                search: this.state.search,
                vista: this.state.vista,
                limite: String(this.state.limite),
                orden: this.state.orden,
                paged: String(this.state.paged),
            });

            try {
                const res = await fetch(config.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString(),
                });
                const json = await res.json();
                if (!json || !json.success || !json.data) return;

                if (append) {
                    this.listEl.insertAdjacentHTML('beforeend', json.data.html || '');
                    this.registerTracks(json.data.tracks || [], false);
                } else {
                    this.listEl.innerHTML = json.data.html || '';
                    this.registerTracks(json.data.tracks || [], true);
                }

                this.state.maxPages = Number(json.data.max_pages || 1);
                const pagBox = this.root.querySelector('[data-pwp-pagination]');
                if (pagBox instanceof HTMLElement) {
                    pagBox.hidden = this.state.paged >= this.state.maxPages;
                }

                this.initWaveforms();
                this.initViewObserver();
                this.syncPlayingState(!this.audio.paused);
            } catch {
                // Error de red silencioso.
            } finally {
                this.listEl.classList.remove('is-loading');
            }
        }

        bindUiEvents() {
            // Delegación de clics dentro de la instancia PodcastWP.
            this.root.addEventListener('click', (event) => {
                const target = event.target;
                if (!(target instanceof Element)) return;

                // Abrir video de YouTube en Popup Lightbox
                const ytTrigger = target.closest('[data-pwp-open-yt]');
                if (ytTrigger) {
                    const ytUrl = ytTrigger.getAttribute('data-pwp-open-yt') || '';
                    const ytTitle = ytTrigger.getAttribute('data-yt-title') || 'YouTube';
                    this.audio.pause();
                    openYouTubePopup(ytUrl, ytTitle);
                    return;
                }

                // Filtro por tipo dentro de Playlist (en cliente)
                const plTypeBtn = target.closest('[data-pwp-pl-filter-type]');
                if (plTypeBtn) {
                    this.state.plType = plTypeBtn.getAttribute('data-pwp-pl-filter-type') || '';
                    this.root.querySelectorAll('[data-pwp-pl-filter-type]').forEach((b) => {
                        b.classList.toggle('is-active', b === plTypeBtn);
                    });
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                // Play / Pausa en tarjeta
                const playBtn = target.closest('[data-pwp-play]');
                if (playBtn) {
                    this.playTrack(Number(playBtn.getAttribute('data-pwp-play')));
                    return;
                }

                // Retroceder / Avanzar 10s
                const skipBtn = target.closest('[data-pwp-skip]');
                if (skipBtn) {
                    const delta = Number(skipBtn.getAttribute('data-pwp-skip') || 0);
                    const tid = Number(skipBtn.getAttribute('data-track-id') || 0) || null;
                    this.skipSeconds(delta, tid);
                    return;
                }

                // Repetir (Loop)
                if (target.closest('[data-pwp-repeat]')) {
                    this.toggleRepeat();
                    return;
                }

                // Velocidad cíclica compacta (1x -> 1.25x -> 1.5x -> 2x -> 0.75x)
                const speedBtn = target.closest('[data-pwp-speed-btn]');
                if (speedBtn instanceof HTMLElement) {
                    const list = (speedBtn.dataset.speeds || '0.75,1,1.25,1.5,2')
                        .split(',')
                        .map((s) => s.trim())
                        .filter(Boolean);
                    const current = String(speedBtn.dataset.speedValue || '1');
                    const idx = list.indexOf(current);
                    const next = list[(idx + 1) % list.length] || '1';
                    const rate = Number(next) || 1;
                    speedBtn.dataset.speedValue = next;
                    speedBtn.textContent = `${next}x`;
                    speedBtn.classList.toggle('is-boosted', rate !== 1);
                    this.audio.playbackRate = rate;
                    return;
                }

                // Abrir Drawer (Detalles / Letra)
                const drawerBtn = target.closest('[data-pwp-open-drawer]');
                if (drawerBtn) {
                    this.openDrawer(
                        Number(drawerBtn.getAttribute('data-pwp-open-drawer')),
                        drawerBtn.getAttribute('data-pwp-drawer-mode') || 'details'
                    );
                    return;
                }

                // Cerrar Drawer o cambiar pestaña
                if (target.closest('[data-pwp-drawer-close], [data-pwp-drawer-backdrop]')) {
                    this.closeDrawer();
                    return;
                }
                const drawerTab = target.closest('[data-pwp-drawer-tab]');
                if (drawerTab) {
                    this.switchDrawerTab(drawerTab.getAttribute('data-pwp-drawer-tab') || 'details');
                    return;
                }

                // Marca de tiempo clicable (01:30)
                const tsBtn = target.closest('[data-pwp-seek]');
                if (tsBtn) {
                    const seconds = Number(tsBtn.getAttribute('data-pwp-seek') || 0);
                    const trackId = Number(tsBtn.getAttribute('data-pwp-track-id') || this.activeTrackId);
                    if (trackId) {
                        if (this.activeTrackId === trackId) {
                            this.audio.currentTime = seconds;
                            this.audio.play().catch(() => {});
                        } else {
                            this.playTrack(trackId, seconds);
                        }
                    }
                    return;
                }

                // Reproducir toda la playlist
                if (target.closest('[data-pwp-play-playlist]')) {
                    if (this.trackOrder.length) {
                        this.playTrack(this.trackOrder[0]);
                    }
                    return;
                }

                // Compartir playlist completa
                const sharePlBtn = target.closest('[data-pwp-share-playlist]');
                if (sharePlBtn instanceof HTMLElement && window.PodcastWPShare) {
                    const plId = Number(sharePlBtn.dataset.playlistId || 0);
                    const plObj = {
                        id: plId,
                        title: sharePlBtn.dataset.playlistTitle || document.title,
                        shareUrl: sharePlBtn.dataset.playlistUrl || window.location.href,
                    };
                    window.PodcastWPShare.open(sharePlBtn, plObj, config, (id) => {
                        trackAnalytics(id, 'share', () => this.incrementPlaylistCounter('share'));
                    });
                    return;
                }

                // Compartir (tarjeta o sticky)
                const shareBtn = target.closest('[data-pwp-share-trigger]');
                if (shareBtn instanceof HTMLElement && window.PodcastWPShare) {
                    const track = this.tracks.get(Number(shareBtn.getAttribute('data-pwp-share-trigger')));
                    if (track) {
                        window.PodcastWPShare.open(shareBtn, track, config, (id) => {
                            trackAnalytics(id, 'share', () => this.incrementCardCounter(id, 'share'));
                        });
                    }
                    return;
                }

                // Descarga (local o externa Google Drive)
                const dlLink = target.closest('[data-pwp-download]');
                if (dlLink) {
                    const dlId = Number(dlLink.getAttribute('data-pwp-download'));
                    const track = this.tracks.get(dlId);
                    if (track && track.isExternalDrive) {
                        trackAnalytics(dlId, 'download', () => this.incrementCardCounter(dlId, 'download'));
                    } else if (dlId) {
                        this.incrementCardCounter(dlId, 'download');
                    }
                    return;
                }

                // Silenciar
                const muteBtn = target.closest('[data-pwp-mute]');
                if (muteBtn) {
                    this.audio.muted = !this.audio.muted;
                    this.root.querySelectorAll('[data-pwp-mute]').forEach((b) => {
                        b.classList.toggle('is-muted', this.audio.muted);
                    });
                    return;
                }

                // Filtro por tipo
                const typeBtn = target.closest('[data-pwp-filter-type]');
                if (typeBtn) {
                    this.state.tipo = typeBtn.getAttribute('data-pwp-filter-type') || '';
                    this.state.paged = 1;
                    this.root.querySelectorAll('[data-pwp-filter-type]').forEach((b) => {
                        b.classList.toggle('is-active', b === typeBtn);
                    });
                    this.fetchFiltered(false);
                    return;
                }

                // Cambiar vista (Grid / List / Compact)
                const viewBtn = target.closest('[data-pwp-set-view]');
                if (viewBtn && this.listEl) {
                    const view = viewBtn.getAttribute('data-pwp-set-view') || 'grid';
                    this.state.vista = view;
                    this.listEl.classList.remove('pwp-view-grid', 'pwp-view-list', 'pwp-view-compact');
                    this.listEl.classList.add(`pwp-view-${view}`);
                    this.root.querySelectorAll('[data-pwp-set-view]').forEach((b) => {
                        b.classList.toggle('is-active', b === viewBtn);
                    });
                    window.requestAnimationFrame(() => {
                        this.waveforms.forEach((wf) => wf.draw());
                    });
                    return;
                }

                // Limpiar filtros de Playlist
                if (target.closest('[data-pwp-pl-clear]')) {
                    this.state.plSearch = '';
                    this.state.plYear = '';
                    this.state.plSeason = '';
                    this.state.plType = '';
                    this.state.plSort = this.state.plDefaultSort || 'manual';
                    this.state.plPage = 1;

                    const sInput = this.root.querySelector('[data-pwp-pl-search]');
                    const ySel = this.root.querySelector('[data-pwp-pl-filter-year]');
                    const seaSel = this.root.querySelector('[data-pwp-pl-filter-season]');
                    const tSel = this.root.querySelector('[data-pwp-pl-filter-select]');
                    const oSel = this.root.querySelector('[data-pwp-pl-sort]');
                    if (sInput instanceof HTMLInputElement) sInput.value = '';
                    if (ySel instanceof HTMLSelectElement) ySel.value = '';
                    if (seaSel instanceof HTMLSelectElement) seaSel.value = '';
                    if (tSel instanceof HTMLSelectElement) tSel.value = '';
                    if (oSel instanceof HTMLSelectElement) oSel.value = this.state.plSort;

                    this.applyPlaylistFilterAndSort();
                    return;
                }

                // Limpiar filtros de Galería General
                if (target.closest('[data-pwp-clear-filters]')) {
                    this.state.tipo = '';
                    this.state.campana = '';
                    this.state.anio = '';
                    this.state.search = '';
                    this.state.paged = 1;

                    const sInput = this.root.querySelector('[data-pwp-search]');
                    const cSel = this.root.querySelector('[data-pwp-filter-campaign]');
                    const ySel = this.root.querySelector('[data-pwp-filter-year]');
                    if (sInput instanceof HTMLInputElement) sInput.value = '';
                    if (cSel instanceof HTMLSelectElement) cSel.value = '';
                    if (ySel instanceof HTMLSelectElement) ySel.value = '';

                    this.root.querySelectorAll('[data-pwp-filter-type]').forEach((b) => {
                        b.classList.toggle('is-active', (b.getAttribute('data-pwp-filter-type') || '') === '');
                    });
                    this.fetchFiltered(false);
                    return;
                }

                // Paginación numérica de Playlist
                const plPageBtn = target.closest('[data-pwp-pl-page]');
                if (plPageBtn) {
                    const nextPage = Number(plPageBtn.getAttribute('data-pwp-pl-page') || 1);
                    if (nextPage >= 1) {
                        this.state.plPage = nextPage;
                        this.applyPlaylistFilterAndSort();
                        if (this.listEl) {
                            this.listEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }
                    return;
                }

                // Cargar más
                if (target.closest('[data-pwp-load-more]')) {
                    this.state.paged += 1;
                    this.fetchFiltered(true);
                    return;
                }

                // Controles Sticky Player
                if (target.closest('[data-pwp-sticky-play]') && this.activeTrackId) {
                    this.playTrack(this.activeTrackId);
                } else if (target.closest('[data-pwp-sticky-prev]')) {
                    this.playAdjacent(-1);
                } else if (target.closest('[data-pwp-sticky-next]')) {
                    this.playAdjacent(1);
                } else if (target.closest('[data-pwp-sticky-lyrics]') && this.activeTrackId) {
                    this.openDrawer(this.activeTrackId, 'lyrics');
                } else if (target.closest('[data-pwp-sticky-share]') && this.activeTrackId && window.PodcastWPShare) {
                    const btn = target.closest('[data-pwp-sticky-share]');
                    const track = this.tracks.get(this.activeTrackId);
                    if (btn instanceof HTMLElement && track) {
                        window.PodcastWPShare.open(btn, track, config, (id) =>
                            trackAnalytics(id, 'share')
                        );
                    }
                } else if (target.closest('[data-pwp-sticky-close]') && this.sticky) {
                    this.audio.pause();
                    this.sticky.hidden = true;
                }
            });

            // Inputs: velocidad, volumen, rango de progreso, campaña y buscador.
            this.root.addEventListener('change', (event) => {
                const target = event.target;
                if (!(target instanceof HTMLElement)) return;

                if (target.matches('[data-pwp-speed]') && target instanceof HTMLSelectElement) {
                    const rate = Number(target.value || 1);
                    this.audio.playbackRate = rate;
                    return;
                }

                if (target.matches('[data-pwp-pl-filter-select]') && target instanceof HTMLSelectElement) {
                    this.state.plType = target.value || '';
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                if (target.matches('[data-pwp-pl-filter-year]') && target instanceof HTMLSelectElement) {
                    this.state.plYear = target.value || '';
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                if (target.matches('[data-pwp-pl-filter-season]') && target instanceof HTMLSelectElement) {
                    this.state.plSeason = target.value || '';
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                if (target.matches('[data-pwp-pl-sort]') && target instanceof HTMLSelectElement) {
                    this.state.plSort = target.value || 'manual';
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                if (target.matches('[data-pwp-filter-year]') && target instanceof HTMLSelectElement) {
                    this.state.anio = target.value;
                    this.state.paged = 1;
                    this.fetchFiltered(false);
                    return;
                }

                if (target.matches('[data-pwp-filter-campaign]') && target instanceof HTMLSelectElement) {
                    this.state.campana = target.value;
                    this.state.paged = 1;
                    this.fetchFiltered(false);
                }
            });

            this.root.addEventListener('input', (event) => {
                const target = event.target;
                if (!(target instanceof HTMLInputElement)) return;

                if (target.matches('[data-pwp-volume]')) {
                    this.audio.volume = Number(target.value || 1);
                    this.audio.muted = this.audio.volume === 0;
                    return;
                }

                if (target.matches('[data-pwp-range], [data-pwp-sticky-range]')) {
                    if (Number.isFinite(this.audio.duration) && this.audio.duration > 0) {
                        this.audio.currentTime = (Number(target.value) / 100) * this.audio.duration;
                    }
                    return;
                }

                if (target.matches('[data-pwp-pl-search]')) {
                    this.state.plSearch = target.value.trim();
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                    return;
                }

                if (target.matches('[data-pwp-search]')) {
                    window.clearTimeout(this.searchTimer);
                    this.searchTimer = window.setTimeout(() => {
                        this.state.search = target.value.trim();
                        this.state.paged = 1;
                        this.fetchFiltered(false);
                    }, 300);
                }
            });

            // Bloquear clic derecho sobre controles de audio protegidos contra descarga.
            this.root.addEventListener('contextmenu', (event) => {
                const target = event.target;
                if (!(target instanceof Element)) return;
                const card = target.closest('[data-pwp-card]');
                if (!card) return;
                const track = this.tracks.get(Number(card.getAttribute('data-track-id')));
                if (track && !track.canDownload && target.closest('[data-pwp-player-ui], .pwp-card__media')) {
                    event.preventDefault();
                }
            });

            // Evento search (botón nativo × para limpiar búsqueda).
            this.root.addEventListener('search', (event) => {
                const target = event.target;
                if (!(target instanceof HTMLInputElement)) return;
                if (target.matches('[data-pwp-pl-search]')) {
                    this.state.plSearch = target.value.trim();
                    this.state.plPage = 1;
                    this.applyPlaylistFilterAndSort();
                } else if (target.matches('[data-pwp-search]')) {
                    this.state.search = target.value.trim();
                    this.state.paged = 1;
                    this.fetchFiltered(false);
                }
            });
        }

        bindOverlayEvents() {
            if (this.drawerBackdrop) {
                this.drawerBackdrop.addEventListener('click', () => this.closeDrawer());
            }

            if (this.drawer) {
                this.drawer.addEventListener('click', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) return;

                    if (target.closest('[data-pwp-drawer-close]')) {
                        this.closeDrawer();
                        return;
                    }

                    const ytBtn = target.closest('[data-pwp-open-yt]');
                    if (ytBtn) {
                        const ytUrl = ytBtn.getAttribute('data-pwp-open-yt') || '';
                        const ytTitle = ytBtn.getAttribute('data-yt-title') || 'YouTube';
                        this.audio.pause();
                        openYouTubePopup(ytUrl, ytTitle);
                        return;
                    }

                    const drawerTab = target.closest('[data-pwp-drawer-tab]');
                    if (drawerTab) {
                        this.switchDrawerTab(drawerTab.getAttribute('data-pwp-drawer-tab') || 'details');
                        return;
                    }

                    const tsBtn = target.closest('[data-pwp-seek]');
                    if (tsBtn) {
                        const seconds = Number(tsBtn.getAttribute('data-pwp-seek') || 0);
                        const trackId = Number(tsBtn.getAttribute('data-pwp-track-id') || this.activeTrackId);
                        if (trackId) {
                            if (this.activeTrackId === trackId) {
                                this.audio.currentTime = seconds;
                                this.audio.play().catch(() => {});
                            } else {
                                this.playTrack(trackId, seconds);
                            }
                        }
                    }
                });
            }

            if (this.sticky) {
                this.sticky.addEventListener('click', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) return;

                    if (target.closest('[data-pwp-sticky-play]') && this.activeTrackId) {
                        this.playTrack(this.activeTrackId);
                    } else if (target.closest('[data-pwp-skip]')) {
                        const sb = target.closest('[data-pwp-skip]');
                        this.skipSeconds(Number(sb ? sb.getAttribute('data-pwp-skip') : 0));
                    } else if (target.closest('[data-pwp-repeat]')) {
                        this.toggleRepeat();
                    } else if (target.closest('[data-pwp-sticky-prev]')) {
                        this.playAdjacent(-1);
                    } else if (target.closest('[data-pwp-sticky-next]')) {
                        this.playAdjacent(1);
                    } else if (target.closest('[data-pwp-sticky-lyrics]') && this.activeTrackId) {
                        this.openDrawer(this.activeTrackId, 'lyrics');
                    } else if (target.closest('[data-pwp-sticky-share]') && this.activeTrackId && window.PodcastWPShare) {
                        const btn = target.closest('[data-pwp-sticky-share]');
                        const track = this.tracks.get(this.activeTrackId);
                        if (btn instanceof HTMLElement && track) {
                            window.PodcastWPShare.open(btn, track, config, (id) => {
                                trackAnalytics(id, 'share', () => this.incrementCardCounter(id, 'share'));
                            });
                        }
                    } else if (target.closest('[data-pwp-sticky-close]')) {
                        this.audio.pause();
                        this.sticky.hidden = true;
                    }
                });

                this.sticky.addEventListener('input', (event) => {
                    const target = event.target;
                    if (target instanceof HTMLInputElement && target.matches('[data-pwp-sticky-range]')) {
                        if (Number.isFinite(this.audio.duration) && this.audio.duration > 0) {
                            this.audio.currentTime = (Number(target.value) / 100) * this.audio.duration;
                        }
                    }
                });
            }
        }

        bindKeyboardShortcuts() {
            document.addEventListener('keydown', (event) => {
                if (!this.activeTrackId) return;
                const active = document.activeElement;
                if (
                    active &&
                    (active.tagName === 'INPUT' ||
                        active.tagName === 'TEXTAREA' ||
                        active.tagName === 'SELECT' ||
                        active.isContentEditable)
                ) {
                    return;
                }

                if (event.code === 'Space') {
                    event.preventDefault();
                    this.playTrack(this.activeTrackId);
                } else if (event.code === 'ArrowRight') {
                    event.preventDefault();
                    this.audio.currentTime = Math.min(
                        this.audio.duration || this.audio.currentTime + 10,
                        this.audio.currentTime + 10
                    );
                } else if (event.code === 'ArrowLeft') {
                    event.preventDefault();
                    this.audio.currentTime = Math.max(0, this.audio.currentTime - 10);
                } else if (event.key === 'Escape') {
                    this.closeDrawer();
                }
            });
        }

        handleDeepLinkHash() {
            const hash = window.location.hash || '';
            const match = hash.match(/^#pwp-audio-(\d+)$/);
            if (!match) return;

            const card = this.root.querySelector(hash);
            if (card instanceof HTMLElement) {
                card.classList.add('is-highlighted');
                window.setTimeout(() => {
                    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 200);
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-pwp-app]').forEach((el) => {
            if (el instanceof HTMLElement) {
                new PodcastWPApp(el);
            }
        });
    });
})();
