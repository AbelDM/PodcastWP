/**
 * Controlador ES6+ para el Metabox de PodcastWP, Biblioteca de Medios,
 * validación en vivo de Google Drive y Creador de Campos Dinámicos.
 *
 * @package PodcastWP
 */

(() => {
    'use strict';

    const config = window.pwpAdminConfig || {
        allowedFormats: ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac', 'opus'],
        i18n: {},
        fieldTypes: {
            text: 'Texto corto',
            textarea: 'Área de texto',
            url: 'Enlace (URL)',
            number: 'Número',
            date: 'Fecha',
        },
    };

    /**
     * Formatea segundos a MM:SS o HH:MM:SS.
     * @param {number} totalSeconds
     * @returns {string}
     */
    const formatDuration = (totalSeconds) => {
        if (!Number.isFinite(totalSeconds) || totalSeconds <= 0) {
            return '';
        }
        const secs = Math.round(totalSeconds);
        const h = Math.floor(secs / 3600);
        const m = Math.floor((secs % 3600) / 60);
        const s = secs % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
    };

    /**
     * Formatea bytes a tamaño legible (KB / MB).
     * @param {number} bytes
     * @returns {string}
     */
    const formatBytes = (bytes) => {
        if (!Number.isFinite(bytes) || bytes <= 0) {
            return '';
        }
        if (bytes < 1024 * 1024) {
            return `${(bytes / 1024).toFixed(1)} KB`;
        }
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    };

    /**
     * Extrae el FILE_ID de una URL pública de Google Drive.
     * @param {string} rawUrl
     * @returns {{valid: boolean, fileId: string}}
     */
    const parseGoogleDriveUrl = (rawUrl) => {
        const trimmed = (rawUrl || '').trim();
        if (!trimmed) {
            return { valid: false, fileId: '' };
        }

        try {
            const url = new URL(trimmed);
            const host = url.hostname.toLowerCase();
            if (host !== 'drive.google.com' && host !== 'docs.google.com') {
                return { valid: false, fileId: '' };
            }

            let fileId = '';
            const pathMatch = url.pathname.match(/\/file\/d\/([a-zA-Z0-9_-]+)/);
            if (pathMatch && pathMatch[1]) {
                fileId = pathMatch[1];
            } else if (url.searchParams.has('id')) {
                fileId = url.searchParams.get('id') || '';
            }

            const validId = /^[a-zA-Z0-9_-]{10,128}$/.test(fileId);
            return { valid: validId, fileId: validId ? fileId : '' };
        } catch {
            return { valid: false, fileId: '' };
        }
    };

    /**
     * Convierte una etiqueta a un slug seguro.
     * @param {string} text
     * @returns {string}
     */
    const slugify = (text) =>
        (text || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 48);

    /**
     * Inicializa pestañas del Metabox.
     */
    const initMetaboxTabs = () => {
        const container = document.querySelector('[data-pwp-tabs]');
        if (!container) return;

        const buttons = container.querySelectorAll('[data-pwp-tab]');
        const panels = container.querySelectorAll('[data-pwp-panel]');

        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.getAttribute('data-pwp-tab');

                buttons.forEach((b) => {
                    const active = b === btn;
                    b.classList.toggle('is-active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                panels.forEach((panel) => {
                    panel.classList.toggle('is-active', panel.getAttribute('data-pwp-panel') === target);
                });
            });
        });
    };

    /**
     * Inicializa el selector Local vs Google Drive.
     */
    const initSourceSelector = () => {
        const radios = document.querySelectorAll('[data-pwp-source-radio]');
        const panels = document.querySelectorAll('[data-pwp-source-panel]');
        if (!radios.length) return;

        const sync = (selectedValue) => {
            radios.forEach((radio) => {
                const card = radio.closest('.pwp-source-card');
                if (card) {
                    card.classList.toggle('is-selected', radio.value === selectedValue);
                }
            });

            panels.forEach((panel) => {
                panel.classList.toggle(
                    'is-visible',
                    panel.getAttribute('data-pwp-source-panel') === selectedValue
                );
            });
        };

        radios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (radio.checked) {
                    sync(radio.value);
                }
            });
        });
    };

    /**
     * Inicializa la integración con la Biblioteca de Medios de WordPress (wp.media)
     * y la auto-detección de duración en JS.
     */
    const initMediaLibraryPicker = () => {
        const selectBtn = document.getElementById('pwp_select_media_btn');
        const removeBtn = document.getElementById('pwp_remove_media_btn');
        const attachmentInput = document.getElementById('pwp_attachment_id');
        const previewBox = document.getElementById('pwp_media_preview');
        const filenameEl = document.getElementById('pwp_media_filename');
        const urlEl = document.getElementById('pwp_media_url');
        const audioEl = document.getElementById('pwp_admin_audio_preview');
        const durationInput = document.getElementById('pwp_duration');
        const formatInput = document.getElementById('pwp_format');
        const sizeInput = document.getElementById('pwp_file_size');

        if (!selectBtn || !attachmentInput) return;

        let mediaFrame = null;

        const detectDurationFromUrl = (audioUrl) => {
            if (!audioUrl || !durationInput) return;
            const probe = new Audio();
            probe.preload = 'metadata';
            probe.addEventListener(
                'loadedmetadata',
                () => {
                    const formatted = formatDuration(probe.duration);
                    if (formatted) {
                        durationInput.value = formatted;
                    }
                },
                { once: true }
            );
            probe.src = audioUrl;
        };

        selectBtn.addEventListener('click', (event) => {
            event.preventDefault();

            if (!window.wp || !window.wp.media) {
                return;
            }

            if (mediaFrame) {
                mediaFrame.open();
                return;
            }

            mediaFrame = window.wp.media({
                title: config.i18n.mediaTitle || 'Seleccionar o subir archivo de audio',
                button: {
                    text: config.i18n.mediaButton || 'Usar este audio',
                },
                library: {
                    type: 'audio',
                },
                multiple: false,
            });

            mediaFrame.on('select', () => {
                const selection = mediaFrame.state().get('selection').first();
                if (!selection) return;

                const data = selection.toJSON();
                const fileUrl = data.url || '';
                const filename = data.filename || fileUrl.split('/').pop() || '';
                const ext = (filename.split('.').pop() || '').toLowerCase();

                if (
                    Array.isArray(config.allowedFormats) &&
                    config.allowedFormats.length &&
                    ext &&
                    !config.allowedFormats.includes(ext)
                ) {
                    window.alert(
                        `${config.i18n.invalidExt || 'Formato no permitido.'} ${config.allowedFormats.join(', ').toUpperCase()}`
                    );
                    return;
                }

                attachmentInput.value = String(data.id || '');
                if (filenameEl) filenameEl.textContent = filename;
                if (urlEl) urlEl.textContent = fileUrl;
                if (audioEl) {
                    audioEl.src = fileUrl;
                    audioEl.load();
                }
                if (previewBox) previewBox.style.display = 'block';
                if (removeBtn) removeBtn.style.display = 'inline-block';

                if (formatInput && ext) {
                    formatInput.value = ext.toUpperCase();
                }

                if (sizeInput) {
                    if (data.filesizeHumanReadable) {
                        sizeInput.value = data.filesizeHumanReadable;
                    } else if (data.filesizeInBytes) {
                        sizeInput.value = formatBytes(Number(data.filesizeInBytes));
                    }
                }

                if (durationInput) {
                    if (data.fileLength) {
                        durationInput.value = data.fileLength;
                    } else {
                        detectDurationFromUrl(fileUrl);
                    }
                }
            });

            mediaFrame.open();
        });

        if (removeBtn) {
            removeBtn.addEventListener('click', (event) => {
                event.preventDefault();
                attachmentInput.value = '';
                if (previewBox) previewBox.style.display = 'none';
                if (removeBtn) removeBtn.style.display = 'none';
                if (audioEl) {
                    audioEl.pause();
                    audioEl.removeAttribute('src');
                }
            });
        }
    };

    /**
     * Validación en tiempo real de enlaces públicos de Google Drive.
     */
    const initDriveValidator = () => {
        const input = document.getElementById('pwp_gdrive_url');
        const feedback = document.getElementById('pwp_drive_feedback');
        if (!input || !feedback) return;

        const renderFeedback = () => {
            const value = input.value.trim();
            feedback.textContent = '';

            if (!value) {
                return;
            }

            const result = parseGoogleDriveUrl(value);
            const badge = document.createElement('span');
            badge.className = result.valid
                ? 'pwp-badge pwp-badge--success'
                : 'pwp-badge pwp-badge--error';
            badge.textContent = result.valid
                ? `${config.i18n.driveValid || 'ID detectado:'} ${result.fileId}`
                : config.i18n.driveInvalid || 'Enlace de Google Drive no válido.';

            feedback.appendChild(badge);
        };

        input.addEventListener('input', renderFeedback);
        input.addEventListener('blur', renderFeedback);
    };

    /**
     * Inicializa el Builder de Campos Personalizados Dinámicos (usado en Ajustes > Campos Extra).
     */
    const initCustomFieldsBuilder = () => {
        const list = document.getElementById('pwp_custom_fields_list');
        const addBtn = document.getElementById('pwp_add_custom_field_btn');
        if (!list || !addBtn) return;

        const reindexRows = () => {
            const rows = list.querySelectorAll('.pwp-builder-row');
            rows.forEach((row, index) => {
                row.querySelectorAll('[data-field-prop]').forEach((input) => {
                    const prop = input.getAttribute('data-field-prop');
                    input.setAttribute('name', `pwp_custom_fields[${index}][${prop}]`);
                });
            });
        };

        const createRow = () => {
            const index = list.querySelectorAll('.pwp-builder-row').length;
            const row = document.createElement('div');
            row.className = 'pwp-builder-row';

            const typeOptions = Object.entries(config.fieldTypes || {})
                .map(([val, label]) => `<option value="${val}">${label}</option>`)
                .join('');

            row.innerHTML = `
                <div class="pwp-field">
                    <label class="pwp-label">${config.i18n.fieldLabel || 'Etiqueta'}</label>
                    <input type="text" class="pwp-input" data-field-prop="label" data-pwp-label-source name="pwp_custom_fields[${index}][label]" required />
                </div>
                <div class="pwp-field">
                    <label class="pwp-label">${config.i18n.fieldKey || 'Clave (slug)'}</label>
                    <input type="text" class="pwp-input" data-field-prop="key" data-pwp-key-target name="pwp_custom_fields[${index}][key]" placeholder="auto" />
                </div>
                <div class="pwp-field">
                    <label class="pwp-label">Tipo</label>
                    <select class="pwp-input" data-field-prop="type" name="pwp_custom_fields[${index}][type]">${typeOptions}</select>
                </div>
                <div class="pwp-field">
                    <label class="pwp-label">${config.i18n.fieldPlaceholder || 'Placeholder'}</label>
                    <input type="text" class="pwp-input" data-field-prop="placeholder" name="pwp_custom_fields[${index}][placeholder]" />
                    <div style="display:flex;gap:12px;margin-top:4px;">
                        <label class="pwp-checkbox-label"><input type="checkbox" value="1" checked data-field-prop="show_in_player" name="pwp_custom_fields[${index}][show_in_player]" /> <span>${config.i18n.showInPlayer || 'Mostrar'}</span></label>
                        <label class="pwp-checkbox-label"><input type="checkbox" value="1" data-field-prop="required" name="pwp_custom_fields[${index}][required]" /> <span>${config.i18n.requiredField || 'Obligatorio'}</span></label>
                    </div>
                </div>
                <div class="pwp-builder-row__actions">
                    <button type="button" class="button" data-pwp-move="up" title="Subir">↑</button>
                    <button type="button" class="button" data-pwp-move="down" title="Bajar">↓</button>
                    <button type="button" class="button button-link-delete" data-pwp-remove-row title="Eliminar">✕</button>
                </div>
            `;

            return row;
        };

        addBtn.addEventListener('click', () => {
            const emptyMsg = list.querySelector('.pwp-builder-empty');
            if (emptyMsg) emptyMsg.remove();
            list.appendChild(createRow());
            reindexRows();
        });

        list.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;

            const row = target.closest('.pwp-builder-row');
            if (!row) return;

            if (target.hasAttribute('data-pwp-remove-row')) {
                if (window.confirm(config.i18n.confirmDeleteRow || '¿Eliminar este campo?')) {
                    row.remove();
                    reindexRows();
                }
                return;
            }

            const moveDir = target.getAttribute('data-pwp-move');
            if (moveDir === 'up' && row.previousElementSibling) {
                list.insertBefore(row, row.previousElementSibling);
                reindexRows();
            } else if (moveDir === 'down' && row.nextElementSibling) {
                list.insertBefore(row.nextElementSibling, row);
                reindexRows();
            }
        });

        list.addEventListener('input', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLInputElement) || !target.hasAttribute('data-pwp-label-source')) {
                return;
            }
            const row = target.closest('.pwp-builder-row');
            const keyInput = row ? row.querySelector('[data-pwp-key-target]') : null;
            if (keyInput instanceof HTMLInputElement && !keyInput.dataset.manual) {
                keyInput.value = slugify(target.value);
            }
        });

        list.addEventListener('change', (event) => {
            const target = event.target;
            if (target instanceof HTMLInputElement && target.hasAttribute('data-pwp-key-target')) {
                target.dataset.manual = target.value.trim() !== '' ? '1' : '';
            }
        });
    };

    /**
     * Sincroniza la etiqueta hexadecimal junto a cada selector de color.
     */
    const initColorPickerLabels = () => {
        document.querySelectorAll('.pwp-color-picker').forEach((picker) => {
            picker.addEventListener('input', () => {
                const code = picker.parentElement ? picker.parentElement.querySelector('code') : null;
                if (code) {
                    code.textContent = picker.value.toUpperCase();
                }
            });
        });
    };

    /**
     * Inicializa el constructor de Playlists (subida en grupo, enlaces en lote y reordenamiento).
     */
    const initPlaylistBuilder = () => {
        const builder = document.querySelector('[data-pwp-playlist-builder]');
        if (!builder) return;

        const plConfig = window.pwpPlaylistConfig || { ajaxUrl: '', nonce: '', i18n: {} };
        const list = document.getElementById('pwp_playlist_tracks_list');
        const bulkLocalBtn = document.getElementById('pwp_playlist_bulk_local_btn');
        const bulkLinksBtn = document.getElementById('pwp_playlist_bulk_links_btn');
        const linksInput = document.getElementById('pwp_playlist_bulk_links_input');
        const existingSelect = document.getElementById('pwp_playlist_existing_select');
        const addExistingBtn = document.getElementById('pwp_playlist_add_existing_btn');
        const statusEl = document.getElementById('pwp_playlist_status');

        if (!list) return;

        const setStatus = (msg) => {
            if (statusEl) statusEl.textContent = msg;
        };

        const appendTrackRow = (track) => {
            if (!track || !track.id) return;
            if (list.querySelector(`.pwp-playlist-item[data-track-id="${track.id}"]`)) {
                return;
            }
            const empty = list.querySelector('.pwp-playlist-empty');
            if (empty) empty.remove();

            const row = document.createElement('div');
            row.className = 'pwp-playlist-item';
            row.setAttribute('data-track-id', String(track.id));

            const sourceBadge = track.source === 'gdrive' ? 'Google Drive' : 'Local';
            const editHtml = track.editUrl
                ? `<a href="${track.editUrl}" target="_blank" class="button button-small">Editar</a>`
                : '';

            row.innerHTML = `
                <input type="hidden" name="pwp_playlist_tracks[]" value="${Number(track.id)}" />
                <div class="pwp-playlist-item__info">
                    <strong></strong>
                    <span class="pwp-badge pwp-badge--muted">${sourceBadge}</span>
                    ${track.duration ? `<span class="pwp-hint">${track.duration}</span>` : ''}
                </div>
                <div class="pwp-builder-row__actions">
                    ${editHtml}
                    <button type="button" class="button button-small" data-pwp-pl-move="up" title="Subir">↑</button>
                    <button type="button" class="button button-small" data-pwp-pl-move="down" title="Bajar">↓</button>
                    <button type="button" class="button button-small button-link-delete" data-pwp-pl-remove title="Quitar">✕</button>
                </div>
            `;
            const strong = row.querySelector('strong');
            if (strong) strong.textContent = track.title || `#${track.id}`;
            list.appendChild(row);
        };

        // 1. Subida / selección múltiple desde wp.media
        if (bulkLocalBtn) {
            let multiFrame = null;
            bulkLocalBtn.addEventListener('click', (event) => {
                event.preventDefault();
                if (!window.wp || !window.wp.media) return;

                if (!multiFrame) {
                    multiFrame = window.wp.media({
                        title: plConfig.i18n.mediaTitle || 'Seleccionar múltiples audios',
                        button: { text: plConfig.i18n.mediaButton || 'Añadir audios' },
                        library: { type: 'audio' },
                        multiple: true,
                    });

                    multiFrame.on('select', async () => {
                        const selection = multiFrame.state().get('selection');
                        const items = [];
                        selection.each((att) => {
                            const data = att.toJSON();
                            items.push({
                                id: data.id,
                                title: data.title || data.filename || '',
                                duration: data.fileLength || '',
                            });
                        });

                        if (!items.length || !plConfig.ajaxUrl) return;
                        setStatus(plConfig.i18n.processing || 'Procesando pistas...');

                        const body = new URLSearchParams({
                            action: 'pwp_playlist_bulk_local',
                            nonce: plConfig.nonce,
                            attachments: JSON.stringify(items),
                        });

                        try {
                            const res = await fetch(plConfig.ajaxUrl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                                body: body.toString(),
                            });
                            const json = await res.json();
                            if (json && json.success && json.data) {
                                (json.data.tracks || []).forEach(appendTrackRow);
                                const errCount = (json.data.errors || []).length;
                                setStatus(
                                    errCount > 0
                                        ? `${(json.data.tracks || []).length} añadidos, ${errCount} omitidos.`
                                        : `${(json.data.tracks || []).length} pistas añadidas.`
                                );
                            }
                        } catch {
                            setStatus(plConfig.i18n.errorGeneric || 'Error al procesar.');
                        }
                    });
                }
                multiFrame.open();
            });
        }

        // 2. Añadir audio existente
        if (addExistingBtn && existingSelect instanceof HTMLSelectElement) {
            addExistingBtn.addEventListener('click', () => {
                const opt = existingSelect.options[existingSelect.selectedIndex];
                const id = Number(existingSelect.value || 0);
                if (!id || !opt) return;
                appendTrackRow({
                    id,
                    title: opt.dataset.title || opt.textContent,
                    source: opt.dataset.source || 'local',
                    duration: opt.dataset.duration || '',
                });
                existingSelect.value = '';
            });
        }

        // 3. Añadir múltiples enlaces de Google Drive
        if (bulkLinksBtn && linksInput instanceof HTMLTextAreaElement) {
            bulkLinksBtn.addEventListener('click', async () => {
                const raw = linksInput.value.trim();
                if (!raw) {
                    setStatus(plConfig.i18n.emptyLinks || 'Pega al menos un enlace.');
                    return;
                }
                if (!plConfig.ajaxUrl) return;

                setStatus(plConfig.i18n.processing || 'Procesando enlaces...');
                const body = new URLSearchParams({
                    action: 'pwp_playlist_bulk_links',
                    nonce: plConfig.nonce,
                    links: raw,
                });

                try {
                    const res = await fetch(plConfig.ajaxUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: body.toString(),
                    });
                    const json = await res.json();
                    if (json && json.success && json.data) {
                        (json.data.tracks || []).forEach(appendTrackRow);
                        linksInput.value = '';
                        const errs = json.data.errors || [];
                        setStatus(
                            errs.length
                                ? `${(json.data.tracks || []).length} añadidos. Avisos: ${errs.join(' | ')}`
                                : `${(json.data.tracks || []).length} enlaces añadidos correctamente.`
                        );
                    }
                } catch {
                    setStatus(plConfig.i18n.errorGeneric || 'Error al procesar enlaces.');
                }
            });
        }

        // Reordenar y quitar pistas de la playlist
        list.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            const row = target.closest('.pwp-playlist-item');
            if (!row) return;

            if (target.hasAttribute('data-pwp-pl-remove')) {
                row.remove();
                return;
            }
            const dir = target.getAttribute('data-pwp-pl-move');
            if (dir === 'up' && row.previousElementSibling) {
                list.insertBefore(row, row.previousElementSibling);
            } else if (dir === 'down' && row.nextElementSibling) {
                list.insertBefore(row.nextElementSibling, row);
            }
        });
    };

    /**
     * Sincroniza el selector de Proyecto / Campaña (taxonomía) con el campo de texto manual.
     */
    const initCampaignSync = () => {
        const select = document.getElementById('pwp_campaign_term_id');
        const input = document.getElementById('pwp_campaign_name');
        if (!(select instanceof HTMLSelectElement) || !(input instanceof HTMLInputElement)) return;

        select.addEventListener('change', () => {
            const opt = select.options[select.selectedIndex];
            if (opt && opt.value !== '0' && opt.dataset.name) {
                input.value = opt.dataset.name;
            }
        });
    };

    /**
     * Permite añadir intérpretes o integrantes de coros guardados previamente con un clic.
     */
    const initInterpreterChips = () => {
        const appendLineToTextarea = (textarea, name) => {
            if (!(textarea instanceof HTMLTextAreaElement) || !name) return;
            const lines = textarea.value
                .split(/\r?\n/)
                .map((l) => l.trim())
                .filter(Boolean);

            if (!lines.includes(name)) {
                lines.push(name);
                textarea.value = lines.join('\n');
            }
        };

        document.querySelectorAll('[data-pwp-add-interpreter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                appendLineToTextarea(
                    document.getElementById('pwp_interpreters'),
                    (btn.getAttribute('data-pwp-add-interpreter') || '').trim()
                );
            });
        });

        document.querySelectorAll('[data-pwp-add-chip]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-pwp-add-chip') || '';
                const value = (btn.getAttribute('data-chip-value') || '').trim();
                appendLineToTextarea(document.getElementById(targetId), value);
            });
        });
    };

    /**
     * Alterna entre Año de lanzamiento y Fecha de emisión cuando se marca como Podcast.
     */
    const initPodcastModeToggle = () => {
        const checkbox = document.getElementById('pwp_is_podcast');
        const yearWrap = document.querySelector('[data-pwp-year-wrap]');
        const broadcastWrap = document.querySelector('[data-pwp-broadcast-wrap]');
        const podcastFields = document.querySelector('[data-pwp-podcast-fields]');
        if (!(checkbox instanceof HTMLInputElement)) return;

        const sync = () => {
            const isPod = checkbox.checked;
            if (yearWrap instanceof HTMLElement) yearWrap.style.display = isPod ? 'none' : '';
            if (broadcastWrap instanceof HTMLElement) broadcastWrap.style.display = isPod ? '' : 'none';
            if (podcastFields instanceof HTMLElement) podcastFields.style.display = isPod ? '' : 'none';
        };

        checkbox.addEventListener('change', sync);
        sync();
    };

    document.addEventListener('DOMContentLoaded', () => {
        initMetaboxTabs();
        initSourceSelector();
        initMediaLibraryPicker();
        initDriveValidator();
        initCustomFieldsBuilder();
        initColorPickerLabels();
        initPlaylistBuilder();
        initCampaignSync();
        initInterpreterChips();
        initPodcastModeToggle();
    });
})();
