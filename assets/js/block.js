/**
 * Bloque de Gutenberg para PodcastWP (sin dependencias de compilación).
 *
 * @package PodcastWP
 */

((wp) => {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
        return;
    }

    const { registerBlockType } = wp.blocks;
    const { createElement: el, Fragment } = wp.element;
    const { InspectorControls, useBlockProps } = wp.blockEditor;
    const { PanelBody, TextControl, SelectControl, RangeControl } = wp.components;
    const ServerSideRender = wp.serverSideRender;

    registerBlockType('podcastwp/player', {
        title: 'PodcastWP — Reproductor',
        description: 'Muestra tu galería de podcasts, música o audiolibros con reproductor estilo Spotify.',
        icon: 'format-audio',
        category: 'media',
        keywords: ['podcast', 'audio', 'spotify', 'musica', 'podcastwp'],

        edit: (props) => {
            const { attributes, setAttributes } = props;
            const blockProps = useBlockProps();

            return el(
                Fragment,
                null,
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: 'Configuración de PodcastWP', initialOpen: true },
                        el(SelectControl, {
                            label: 'Vista',
                            value: attributes.vista,
                            options: [
                                { label: 'Grid (Tarjetas)', value: 'grid' },
                                { label: 'Lista detallada', value: 'list' },
                                { label: 'Compacto Spotify', value: 'compact' },
                            ],
                            onChange: (vista) => setAttributes({ vista }),
                        }),
                        el(RangeControl, {
                            label: 'Columnas de tarjetas (Grid)',
                            value: attributes.columnas || 3,
                            min: 1,
                            max: 6,
                            onChange: (columnas) => setAttributes({ columnas }),
                        }),
                        el(SelectControl, {
                            label: 'Tema visual',
                            value: attributes.tema || 'light',
                            options: [
                                { label: 'Claro (por defecto)', value: 'light' },
                                { label: 'Oscuro (Spotify)', value: 'dark' },
                                { label: 'Automático', value: 'auto' },
                            ],
                            onChange: (tema) => setAttributes({ tema }),
                        }),
                        el(TextControl, {
                            label: 'Tipo de audio (slug)',
                            help: 'Ej: podcast, musica, audiolibro (vacío = todos).',
                            value: attributes.tipo,
                            onChange: (tipo) => setAttributes({ tipo }),
                        }),
                        el(TextControl, {
                            label: 'Proyecto o Campaña (slug)',
                            value: attributes.campana,
                            onChange: (campana) => setAttributes({ campana }),
                        }),
                        el(RangeControl, {
                            label: 'Límite por página',
                            value: attributes.limite,
                            min: 1,
                            max: 50,
                            onChange: (limite) => setAttributes({ limite }),
                        }),
                        el(SelectControl, {
                            label: 'Orden',
                            value: attributes.orden,
                            options: [
                                { label: 'Más recientes primero', value: 'date_desc' },
                                { label: 'Más antiguos primero', value: 'date_asc' },
                                { label: 'Título (A-Z)', value: 'title_asc' },
                                { label: 'Título (Z-A)', value: 'title_desc' },
                            ],
                            onChange: (orden) => setAttributes({ orden }),
                        }),
                        el(TextControl, {
                            label: 'ID de Playlist (opcional)',
                            help: 'Si indicas un ID de Playlist > 0, mostrará esa playlist con reproducción continua.',
                            type: 'number',
                            value: attributes.playlist || '',
                            onChange: (val) => setAttributes({ playlist: parseInt(val, 10) || 0 }),
                        }),
                        el(TextControl, {
                            label: 'ID de audio individual (opcional)',
                            help: 'Si indicas un ID > 0, se mostrará únicamente ese audio.',
                            type: 'number',
                            value: attributes.id || '',
                            onChange: (val) => setAttributes({ id: parseInt(val, 10) || 0 }),
                        })
                    )
                ),
                el(
                    'div',
                    blockProps,
                    ServerSideRender
                        ? el(ServerSideRender, {
                              block: 'podcastwp/player',
                              attributes,
                          })
                        : el(
                              'div',
                              {
                                  style: {
                                      padding: '20px',
                                      background: '#121212',
                                      color: '#fff',
                                      borderRadius: '10px',
                                      textAlign: 'center',
                                  },
                              },
                              'PodcastWP — Reproductor estilo Spotify'
                          )
                )
            );
        },

        save: () => null,
    });
})(window.wp);
