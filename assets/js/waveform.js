/**
 * Renderizador local de Waveform en Canvas HTML5 para PodcastWP (sin APIs externas).
 *
 * Genera ondas deterministas instantáneas y, para audios locales del mismo origen,
 * refina los picos reales usando Web Audio API (AudioContext.decodeAudioData) con caché.
 *
 * @package PodcastWP
 */

(() => {
    'use strict';

    const BAR_COUNT = 56;
    const peakCache = new Map();
    let sharedAudioCtx = null;

    /**
     * Genera picos deterministas suaves basados en el ID de la pista.
     * @param {number} seed
     * @param {number} count
     * @returns {number[]}
     */
    const generateProceduralPeaks = (seed, count = BAR_COUNT) => {
        const peaks = [];
        let state = (seed * 9301 + 49297) % 233280;
        for (let i = 0; i < count; i++) {
            state = (state * 9301 + 49297) % 233280;
            const rand = state / 233280;
            const envelope = Math.sin((i / count) * Math.PI) * 0.45 + 0.55;
            peaks.push(Math.max(0.18, Math.min(1, (0.25 + rand * 0.75) * envelope)));
        }
        return peaks;
    };

    /**
     * Intenta decodificar picos reales con Web Audio API solo para URLs del mismo origen.
     * @param {string} url
     * @param {number} count
     * @returns {Promise<number[]|null>}
     */
    const decodeRealPeaks = async (url, count = BAR_COUNT) => {
        if (!url || url.includes('pwp_stream_audio')) return null;
        if (peakCache.has(url)) return peakCache.get(url);

        try {
            const parsed = new URL(url, window.location.href);
            if (parsed.origin !== window.location.origin) {
                return null;
            }

            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return null;

            const response = await fetch(url, { credentials: 'same-origin' });
            if (!response.ok) return null;

            // Evitar decodificar en memoria archivos locales muy pesados (>25 MB).
            const contentLength = Number(response.headers.get('content-length') || 0);
            if (contentLength > 25 * 1024 * 1024) {
                return null;
            }

            const buffer = await response.arrayBuffer();
            if (!sharedAudioCtx) {
                sharedAudioCtx = new AudioCtx();
            }
            const audioBuffer = await sharedAudioCtx.decodeAudioData(buffer);
            const channel = audioBuffer.getChannelData(0);
            const blockSize = Math.max(1, Math.floor(channel.length / count));
            const peaks = [];

            let maxPeak = 0.01;
            for (let i = 0; i < count; i++) {
                const start = i * blockSize;
                let sum = 0;
                const step = Math.max(1, Math.floor(blockSize / 64));
                let samples = 0;
                for (let j = 0; j < blockSize; j += step) {
                    sum += Math.abs(channel[start + j] || 0);
                    samples++;
                }
                const avg = samples > 0 ? sum / samples : 0;
                peaks.push(avg);
                if (avg > maxPeak) maxPeak = avg;
            }

            const normalized = peaks.map((v) => Math.max(0.15, Math.min(1, v / maxPeak)));
            peakCache.set(url, normalized);
            return normalized;
        } catch {
            return null;
        }
    };

    class WaveformRenderer {
        /**
         * @param {HTMLCanvasElement} canvas
         * @param {number} trackId
         * @param {string} audioUrl
         * @param {(ratio: number) => void} onSeek
         */
        constructor(canvas, trackId, audioUrl, onSeek) {
            this.canvas = canvas;
            this.trackId = trackId;
            this.audioUrl = audioUrl;
            this.onSeek = onSeek;
            this.progress = 0;
            this.peaks = generateProceduralPeaks(trackId);
            this.realLoaded = false;

            this.bindEvents();
            this.draw();
        }

        bindEvents() {
            this.canvas.addEventListener('click', (event) => {
                const rect = this.canvas.getBoundingClientRect();
                if (rect.width <= 0) return;
                const ratio = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
                this.setProgress(ratio);
                if (typeof this.onSeek === 'function') {
                    this.onSeek(ratio);
                }
            });
        }

        async enhanceWithRealAudio() {
            if (this.realLoaded || !this.audioUrl) return;
            this.realLoaded = true;
            const realPeaks = await decodeRealPeaks(this.audioUrl);
            if (realPeaks) {
                this.peaks = realPeaks;
                this.draw();
            }
        }

        setProgress(ratio) {
            this.progress = Math.max(0, Math.min(1, Number(ratio) || 0));
            this.draw();
        }

        draw() {
            const canvas = this.canvas;
            const rect = canvas.getBoundingClientRect();
            const width = Math.max(120, Math.floor(rect.width || 240));
            const height = Math.max(32, Math.floor(rect.height || 44));
            const dpr = window.devicePixelRatio || 1;

            if (canvas.width !== Math.floor(width * dpr) || canvas.height !== Math.floor(height * dpr)) {
                canvas.width = Math.floor(width * dpr);
                canvas.height = Math.floor(height * dpr);
            }

            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const styles = getComputedStyle(canvas.closest('.pwp-app') || document.documentElement);
            const activeColor = (styles.getPropertyValue('--pwp-primary') || '#1db954').trim();
            const isDark = canvas.closest('.pwp-theme-dark') !== null;
            const inactiveColor = isDark ? 'rgba(255, 255, 255, 0.22)' : 'rgba(15, 23, 42, 0.16)';

            const count = this.peaks.length;
            const gap = 2;
            const barWidth = Math.max(2, (width - gap * (count - 1)) / count);
            const progressIndex = this.progress * count;

            for (let i = 0; i < count; i++) {
                const barH = Math.max(4, this.peaks[i] * (height - 6));
                const x = i * (barWidth + gap);
                const y = (height - barH) / 2;

                ctx.fillStyle = i <= progressIndex ? activeColor : inactiveColor;
                ctx.beginPath();
                if (typeof ctx.roundRect === 'function') {
                    ctx.roundRect(x, y, barWidth, barH, 2);
                } else {
                    ctx.rect(x, y, barWidth, barH);
                }
                ctx.fill();
            }
        }
    }

    window.PodcastWPWaveform = WaveformRenderer;
})();
