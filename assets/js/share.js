/**
 * Módulo de Compartir en Redes Sociales sin scripts de terceros para PodcastWP.
 *
 * Incluye íconos SVG oficiales de cada red social: Copiar enlace (#pwp-audio-{ID}),
 * WhatsApp, Facebook, X/Twitter, LinkedIn, Telegram y navigator.share() en móviles.
 *
 * @package PodcastWP
 */

(() => {
    'use strict';

    let activePopover = null;
    let activeToastTimer = null;

    const BRAND_ICONS = {
        copy: {
            color: '#1DB954',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
        },
        whatsapp: {
            color: '#25D366',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.5 0 .16 5.34.16 11.9c0 2.1.55 4.15 1.59 5.95L0 24l6.33-1.66a11.85 11.85 0 0 0 5.73 1.46h.01c6.56 0 11.9-5.34 11.9-11.9 0-3.18-1.24-6.17-3.45-8.42zM12.07 21.8h-.01a9.86 9.86 0 0 1-5.03-1.38l-.36-.21-3.76.99 1-3.66-.24-.38a9.87 9.87 0 0 1-1.51-5.26c0-5.45 4.44-9.89 9.91-9.89 2.64 0 5.13 1.03 7 2.9a9.83 9.83 0 0 1 2.9 7c0 5.46-4.44 9.89-9.9 9.89zm5.43-7.41c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.21 5.09 4.5.71.31 1.27.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35z"/></svg>',
        },
        facebook: {
            color: '#1877F2',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.96h-1.51c-1.49 0-1.95.93-1.95 1.88v2.27h3.32l-.53 3.49h-2.79V24C19.61 23.1 24 18.1 24 12.07z"/></svg>',
        },
        x: {
            color: '#111111',
            svg: '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
        },
        linkedin: {
            color: '#0A66C2',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M20.45 20.45h-3.56v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.34V9h3.41v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM7.12 20.45H3.56V9h3.56v11.45zM22.22 0H1.77C.79 0 0 .77 0 1.72v20.56C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.72V1.72C24 .77 23.2 0 22.22 0z"/></svg>',
        },
        telegram: {
            color: '#229ED9',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>',
        },
        native: {
            color: '#5C626A',
            svg: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
        },
    };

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

    const buildItemContent = (iconKey, label) => {
        const frag = document.createDocumentFragment();
        const iconData = BRAND_ICONS[iconKey] || BRAND_ICONS.native;
        const iconWrap = document.createElement('span');
        iconWrap.className = 'pwp-share-icon';
        iconWrap.style.color = iconData.color;
        iconWrap.innerHTML = iconData.svg;

        const textSpan = document.createElement('span');
        textSpan.textContent = label;

        frag.append(iconWrap, textSpan);
        return frag;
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

        const addLink = (iconKey, label, href) => {
            const a = document.createElement('a');
            a.className = 'pwp-share-item';
            a.href = href;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.appendChild(buildItemContent(iconKey, label));
            a.addEventListener('click', () => {
                if (typeof onShareTrack === 'function') onShareTrack(track.id);
                closePopover();
            });
            popover.appendChild(a);
        };

        const addButton = (iconKey, label, onClick) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pwp-share-item';
            btn.appendChild(buildItemContent(iconKey, label));
            btn.addEventListener('click', () => {
                onClick();
                if (typeof onShareTrack === 'function') onShareTrack(track.id);
                closePopover();
            });
            popover.appendChild(btn);
        };

        if (networks.copy !== false) {
            addButton('copy', texts.copyLink || 'Copiar enlace', () => {
                copyToClipboard(url, texts.copied || 'Enlace copiado al portapapeles');
            });
        }

        if (networks.whatsapp !== false) {
            addLink('whatsapp', 'WhatsApp', `https://wa.me/?text=${encTitle}%20${encUrl}`);
        }

        if (networks.facebook !== false) {
            addLink('facebook', 'Facebook', `https://www.facebook.com/sharer/sharer.php?u=${encUrl}`);
        }

        if (networks.x !== false) {
            addLink('x', 'X / Twitter', `https://twitter.com/intent/tweet?text=${encTitle}&url=${encUrl}`);
        }

        if (networks.linkedin !== false) {
            addLink('linkedin', 'LinkedIn', `https://www.linkedin.com/sharing/share-offsite/?url=${encUrl}`);
        }

        if (networks.telegram !== false) {
            addLink('telegram', 'Telegram', `https://t.me/share/url?url=${encUrl}&text=${encTitle}`);
        }

        if (typeof navigator.share === 'function') {
            addButton('native', texts.nativeShare || 'Más opciones...', () => {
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
