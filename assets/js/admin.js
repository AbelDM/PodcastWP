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

    document.addEventListener('DOMContentLoaded', () => {
        initMetaboxTabs();
        initSourceSelector();
        initMediaLibraryPicker();
        initDriveValidator();
        initCustomFieldsBuilder();
        initColorPickerLabels();
    });
})();
