/**
 * Módulo de Compartir en Redes Sociales sin scripts de terceros para PodcastWP.
 *
 * Soporta Copiar enlace (#pwp-audio-{ID}), WhatsApp, Facebook, X/Twitter,
 * LinkedIn, Telegram y navigator.share() en dispositivos móviles.
 *
 * @package PodcastWP
 */

(() => {
    'use strict';

    let activePopover = null;
    let activeToastTimer = null;

    const showToast = (message) => {
        let toast = document.querySelector('.pwp-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'pwp-toast';
            toast.setAttribute('role', 'status');
            toast.setAttribute('aria-live', 'polite');
            document.body.appendChild(toast);
        }

        toast.textContent = message;
        toast.hidden = false;

        if (activeToastTimer) {
            window.clearTimeout(activeToastTimer);
        }

        activeToastTimer = window.setTimeout(() => {
            toast.hidden = true;
        }, 2600);
    };

    const closePopover = () => {
        if (activePopover) {
            activePopover.remove();
            activePopover = null;
        }
    };

    const copyToClipboard = async (text, copiedMsg) => {
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
            } else {
                const temp = document.createElement('textarea');
                temp.value = text;
                temp.style.position = 'fixed';
                temp.style.opacity = '0';
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                temp.remove();
            }
            showToast(copiedMsg || 'Enlace copiado');
        } catch {
            showToast(text);
        }
    };

    /**
     * Abre el popover de compartir junto al botón disparador.
     *
     * @param {HTMLElement} triggerEl
     * @param {{id: number, title: string, shareUrl: string}} track
     * @param {object} config
     * @param {(trackId: number) => void} onShareTrack
     */
    const openSharePopover = (triggerEl, track, config, onShareTrack) => {
        closePopover();

        const networks = (config && config.shareNetworks) || {
            copy: true,
            whatsapp: true,
            facebook: true,
            x: true,
            linkedin: true,
            telegram: true,
        };
        const texts = (config && config.texts) || {};
        const url = track.shareUrl || `${window.location.href.split('#')[0]}#pwp-audio-${track.id}`;
        const title = track.title || document.title;
        const encUrl = encodeURIComponent(url);
        const encTitle = encodeURIComponent(title);

        const popover = document.createElement('div');
        popover.className = 'pwp-share-popover';
        popover.setAttribute('role', 'menu');

        const addLink = (label, href) => {
            const a = document.createElement('a');
            a.className = 'pwp-share-item';
            a.href = href;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.textContent = label;
            a.addEventListener('click', () => {
                if (typeof onShareTrack === 'function') onShareTrack(track.id);
                closePopover();
            });
            popover.appendChild(a);
        };

        const addButton = (label, onClick) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pwp-share-item';
            btn.textContent = label;
            btn.addEventListener('click', () => {
                onClick();
                if (typeof onShareTrack === 'function') onShareTrack(track.id);
                closePopover();
            });
            popover.appendChild(btn);
        };

        if (networks.copy !== false) {
            addButton(`🔗 ${texts.copyLink || 'Copiar enlace'}`, () => {
                copyToClipboard(url, texts.copied || 'Enlace copiado al portapapeles');
            });
        }

        if (networks.whatsapp !== false) {
            addLink('💬 WhatsApp', `https://wa.me/?text=${encTitle}%20${encUrl}`);
        }

        if (networks.facebook !== false) {
            addLink('📘 Facebook', `https://www.facebook.com/sharer/sharer.php?u=${encUrl}`);
        }

        if (networks.x !== false) {
            addLink('𝕏 X / Twitter', `https://twitter.com/intent/tweet?text=${encTitle}&url=${encUrl}`);
        }

        if (networks.linkedin !== false) {
            addLink('💼 LinkedIn', `https://www.linkedin.com/sharing/share-offsite/?url=${encUrl}`);
        }

        if (networks.telegram !== false) {
            addLink('✈️ Telegram', `https://t.me/share/url?url=${encUrl}&text=${encTitle}`);
        }

        if (typeof navigator.share === 'function') {
            addButton(`📤 ${texts.nativeShare || 'Más opciones...'}`, () => {
                navigator.share({ title, url }).catch(() => {});
            });
        }

        document.body.appendChild(popover);
        activePopover = popover;

        // Posicionar inteligentemente dentro del viewport.
        const rect = triggerEl.getBoundingClientRect();
        const popRect = popover.getBoundingClientRect();
        let top = rect.bottom + 8;
        let left = rect.left;

        if (top + popRect.height > window.innerHeight - 12) {
            top = Math.max(12, rect.top - popRect.height - 8);
        }
        if (left + popRect.width > window.innerWidth - 12) {
            left = Math.max(12, window.innerWidth - popRect.width - 12);
        }

        popover.style.top = `${top}px`;
        popover.style.left = `${left}px`;
    };

    document.addEventListener('click', (event) => {
        if (!activePopover) return;
        const target = event.target;
        if (
            target instanceof Node &&
            !activePopover.contains(target) &&
            !(target instanceof Element && target.closest('[data-pwp-share-trigger], [data-pwp-sticky-share], [data-pwp-share-playlist]'))
        ) {
            closePopover();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closePopover();
        }
    });

    window.PodcastWPShare = {
        open: openSharePopover,
        close: closePopover,
        toast: showToast,
    };
})();
