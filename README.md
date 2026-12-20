# PodcastWP

Plugin profesional, modular, rápido y sin dependencias externas pesadas para WordPress (PHP 8.2+ compatible con 8.3/8.4, ES6+, CSS3) que ofrece un **reproductor estilo Spotify** para Podcasts, Música, Audiolibros, Entrevistas y Campañas.

## Características principales

- **Arquitectura OOP + PSR-4 nativo (sin Composer):** prefijo `pwp_`, namespace `PodcastWP\`.
- **Fuentes de audio duales:**
  - Biblioteca de Medios de WordPress (`.mp3`, `.wav`, `.ogg`, `.m4a`, `.flac`, `.aac`, `.opus`) con validación estricta de MIME real (`wp_check_filetype_and_ext` + `finfo`) y protección anti Path Traversal.
  - Enlaces públicos de **Google Drive** con extracción/sanitización estricta de `FILE_ID` y **fallback híbrido automático** a `iframe /preview` si hay bloqueo CORS o error de stream.
- **Metabox con 4 pestañas + Creador de Campos Personalizados Dinámicos (sin ACF).**
- **Reproductor estilo Spotify (`[podcastwp]` + Bloque de Gutenberg):**
  - Modo Oscuro, Claro o Automático + paleta 100% personalizable.
  - Waveform visual local en Canvas HTML5 (sin APIs externas).
  - Filtros instantáneos AJAX (Tipos, Campañas, buscador en tiempo real) y vistas Grid / Lista / Compacto Spotify.
  - Marcas de tiempo clicables (`01:30 Introducción`), panel deslizable de Detalles y Letra/Transcripción, Mini-reproductor flotante (Sticky Player) y atajos de teclado (`Espacio`, `←`/`→` ±10 s).
  - Descarga condicional segura y popover de Compartir sin scripts de terceros (Copiar enlace `#pwp-audio-{ID}`, WhatsApp, Facebook, X/Twitter, LinkedIn, Telegram y `navigator.share()`).
- **Analítica local GDPR-friendly (`pwp_analytics`)** con IP anonimizada (`wp_hash`), panel KPI y exportación CSV.
- **SEO Schema JSON-LD** (`PodcastEpisode` / `MusicRecording`) y **Feed RSS 2.0 + iTunes**.
- **Actualizaciones automáticas nativas** desde `AbelDM/wp-plugins-updates`.

## Uso rápido del Shortcode

```text
[podcastwp]
[podcastwp playlist="123"]
[podcastwp tipo="podcast" campana="temporada-1" vista="list" limite="12" orden="date_desc" tema="dark"]
[podcastwp id="123"]
```

## Plantillas sobrescribibles desde Tema Hijo

Copia los archivos de `podcastwp/templates/` dentro de tu tema hijo en `tu-tema-hijo/podcastwp/`:
- `player-wrapper.php`
- `audio-card.php`

## Autor y Soporte

- **Autor:** Abel Daza
- **WhatsApp / Soporte:** [+51 994447715](https://wa.me/51994447715?text=Hola%20Abel,%20necesito%20soporte%20con%20el%20plugin%20PodcastWP)
- **Repositorio:** https://github.com/AbelDM/PodcastWP
