<?php
/**
 * Feed RSS 2.0 + iTunes para Podcasts de PodcastWP.
 *
 * Compatible con Spotify for Podcasters, Apple Podcasts y lectores RSS estándar.
 *
 * @package PodcastWP\Frontend
 */

declare(strict_types=1);

namespace PodcastWP\Frontend;

use PodcastWP\Core\Loader;
use PodcastWP\Core\Plugin;
use PodcastWP\MetaBoxes\AudioMetaBox;
use PodcastWP\PostTypes\AudioPostType;
use PodcastWP\Security\MimeGuard;

defined('ABSPATH') || exit;

/**
 * Registra y renderiza el Feed RSS personalizado de PodcastWP.
 */
final class RssFeed
{
    /**
     * Registra el feed en init y el enlace de descubrimiento en wp_head.
     */
    public function register(Loader $loader): void
    {
        $loader->addAction('init', $this, 'registerFeed', 15, 0);
        $loader->addAction('wp_head', $this, 'outputFeedDiscoveryLink', 15, 0);
    }

    /**
     * Registra el endpoint /feed/{rss_slug}/ si está habilitado en Ajustes.
     */
    public function registerFeed(): void
    {
        $settings = Plugin::getSettings();
        if (empty($settings['security']['enable_rss'])) {
            return;
        }

        $slug = (string) ($settings['security']['rss_slug'] ?? 'podcastwp-feed');
        if ($slug === '') {
            $slug = 'podcastwp-feed';
        }

        add_feed($slug, [$this, 'renderFeed']);
    }

    /**
     * Inserta la etiqueta <link rel="alternate" type="application/rss+xml"> en el <head>.
     */
    public function outputFeedDiscoveryLink(): void
    {
        $settings = Plugin::getSettings();
        if (empty($settings['security']['enable_rss'])) {
            return;
        }

        $slug  = (string) ($settings['security']['rss_slug'] ?? 'podcastwp-feed');
        $title = (string) ($settings['security']['rss_title'] ?? '');
        if ($title === '') {
            $title = get_bloginfo('name') . ' — PodcastWP RSS';
        }

        printf(
            '<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
            esc_attr($title),
            esc_url(home_url('/feed/' . rawurlencode($slug) . '/'))
        );
    }

    /**
     * Genera el documento XML RSS 2.0 + iTunes de todos los audios publicados.
     */
    public function renderFeed(): void
    {
        $settings    = Plugin::getSettings();
        $sec         = $settings['security'];
        $feed_title  = trim((string) ($sec['rss_title'] ?? '')) ?: (string) get_bloginfo('name');
        $feed_desc   = trim((string) ($sec['rss_description'] ?? '')) ?: (string) get_bloginfo('description');
        $feed_author = trim((string) ($sec['rss_author'] ?? '')) ?: PWP_AUTHOR_NAME;
        $feed_lang   = (string) get_bloginfo('language');
        $slug        = (string) ($sec['rss_slug'] ?? 'podcastwp-feed');
        $self_url    = home_url('/feed/' . rawurlencode($slug) . '/');

        $query = new \WP_Query([
            'post_type'      => AudioPostType::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ]);

        header('Content-Type: application/rss+xml; charset=' . get_option('blog_charset'), true);

        echo '<?xml version="1.0" encoding="' . esc_attr((string) get_option('blog_charset')) . '"?>' . "\n";
        ?>
<rss version="2.0"
     xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:content="http://purl.org/rss/1.0/modules/content/">
    <channel>
        <title><?php echo esc_html($feed_title); ?></title>
        <link><?php echo esc_url(home_url('/')); ?></link>
        <atom:link href="<?php echo esc_url($self_url); ?>" rel="self" type="application/rss+xml" />
        <language><?php echo esc_html($feed_lang); ?></language>
        <description><?php echo esc_html($feed_desc); ?></description>
        <generator>PodcastWP v<?php echo esc_html(PWP_VERSION); ?></generator>
        <itunes:author><?php echo esc_html($feed_author); ?></itunes:author>
        <itunes:summary><?php echo esc_html($feed_desc); ?></itunes:summary>
        <itunes:explicit>false</itunes:explicit>
        <?php
        if ($query->have_posts()) :
            foreach ($query->posts as $post) :
                if (!$post instanceof \WP_Post) {
                    continue;
                }

                $meta  = AudioMetaBox::getAudioMeta($post->ID);
                $url   = (string) $meta['stream_url'];
                if ($url === '') {
                    continue;
                }

                $title   = $meta['track_name'] !== '' ? $meta['track_name'] : get_the_title($post->ID);
                $desc    = $meta['description'] !== '' ? $meta['description'] : wp_strip_all_tags($post->post_excerpt);
                $cover   = get_the_post_thumbnail_url($post->ID, 'full');
                $ext     = strtolower((string) ($meta['format'] ?: 'mp3'));
                $mime    = MimeGuard::SUPPORTED_FORMATS[$ext][0] ?? 'audio/mpeg';
                $length  = 0;

                if ($meta['source_type'] === 'local' && $meta['attachment_id'] > 0) {
                    $file = get_attached_file((int) $meta['attachment_id']);
                    if (is_string($file) && is_readable($file)) {
                        $length = (int) (filesize($file) ?: 0);
                    }
                }
                ?>
        <item>
            <title><?php echo esc_html($title); ?></title>
            <link><?php echo esc_url((string) get_permalink($post->ID)); ?></link>
            <guid isPermaLink="false"><?php echo esc_html('pwp-audio-' . $post->ID); ?></guid>
            <pubDate><?php echo esc_html((string) get_post_time('r', true, $post->ID)); ?></pubDate>
            <description><![CDATA[<?php echo wp_kses_post($desc); ?>]]></description>
            <enclosure url="<?php echo esc_url($url); ?>" length="<?php echo esc_attr((string) $length); ?>" type="<?php echo esc_attr($mime); ?>" />
            <?php if ($meta['author'] !== '') : ?>
            <itunes:author><?php echo esc_html($meta['author']); ?></itunes:author>
            <?php endif; ?>
            <?php if ($meta['duration'] !== '') : ?>
            <itunes:duration><?php echo esc_html($meta['duration']); ?></itunes:duration>
            <?php endif; ?>
            <?php if ($meta['season'] !== '') : ?>
            <itunes:season><?php echo esc_html($meta['season']); ?></itunes:season>
            <?php endif; ?>
            <?php if ($meta['episode'] !== '') : ?>
            <itunes:episode><?php echo esc_html($meta['episode']); ?></itunes:episode>
            <?php endif; ?>
            <?php if (is_string($cover) && $cover !== '') : ?>
            <itunes:image href="<?php echo esc_url($cover); ?>" />
            <?php endif; ?>
        </item>
                <?php
            endforeach;
        endif;
        ?>
    </channel>
</rss>
        <?php
        exit;
    }
}
