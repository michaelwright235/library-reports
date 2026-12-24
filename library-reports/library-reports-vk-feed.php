<?php

class LibraryReportsVkFeed
{
    const NAME = 'library-reports-vk';
    const META_KEY = '_library_reports_vk_feed';
    const REWRITE_OPTION = 'library_reports_vk_feed_rewrite';

    public static function register(): void
    {
        add_feed(self::NAME, [self::class, 'render']);
        // Plugin upgrades do not run the activation hook.
        if (get_option(self::REWRITE_OPTION) !== self::NAME) {
            add_action('wp_loaded', [self::class, 'refresh_rewrite']);
        }
    }

    public static function refresh_rewrite(): void
    {
        flush_rewrite_rules(false);
        update_option(self::REWRITE_OPTION, self::NAME, false);
    }

    public static function reset_rewrite(): void
    {
        delete_option(self::REWRITE_OPTION);
    }

    public static function settings_info(): void
    {
        $url = get_feed_link(self::NAME);
        ?>
        <p>В управлении сообществом ВКонтакте включите «Импорт RSS» и «Публиковать в виде статьи».</p>
        <p><label for="library-reports-vk-url">Адрес ленты для импорта</label></p>
        <input type="text" id="library-reports-vk-url" class="large-text" readonly
            value="<?php echo esc_attr($url); ?>" onclick="this.select()">
        <p class="description">В ленте только опубликованные мероприятия с выбранным флажком ВКонтакте.
            Время появления статьи зависит от того, когда ВКонтакте проверит ленту.</p>
        <?php
    }

    public static function filter_query(WP_Query $query): void
    {
        if (!$query->is_main_query() || !$query->is_feed() || $query->get('feed') !== self::NAME) {
            return;
        }
        $query->set('post_type', 'post');
        $query->set('post_status', 'publish');
        $query->set('has_password', false);
        $query->set('ignore_sticky_posts', true);
        $query->set('meta_key', self::META_KEY);
        $query->set('meta_compare', 'EXISTS');
    }

    public static function render(): void
    {
        // Keep the site's Reading settings and ordinary feeds independent of VK.
        add_filter('pre_option_rss_use_excerpt', '__return_zero');
        add_filter('the_excerpt_rss', [self::class, 'excerpt']);
        add_filter('the_content_feed', [self::class, 'content']);
        add_filter('rss_enclosure', '__return_empty_string');
        add_action('rss2_ns', [self::class, 'media_namespace']);
        add_action('rss2_item', [self::class, 'cover']);
        do_feed_rss2(false);
    }

    public static function media_namespace(): void
    {
        echo ' xmlns:media="http://search.yahoo.com/mrss/"';
    }

    public static function excerpt(): string
    {
        $data = get_post_meta(get_the_ID(), self::META_KEY, true);
        $text = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6])>~i', ' ', $data['description']);
        return str_replace(']]>', ']]&gt;', wp_trim_words($text, 55, '…'));
    }

    public static function content(): string
    {
        $data = get_post_meta(get_the_ID(), self::META_KEY, true);
        $text = LibraryReportsCommon::append_publication_footer($data['description'], $data['footer']);
        $html = wpautop($text);
        $alt = esc_attr(get_the_title());
        foreach ($data['images'] as $image_id) {
            $url = wp_get_attachment_image_url($image_id, 'full');
            if ($url) {
                $html .= sprintf('<figure><img src="%s" alt="%s"></figure>', esc_url($url), $alt) . "\n";
            }
        }
        $html .= sprintf('<p><a href="%s">Статья на сайте библиотеки</a></p>', esc_url(get_permalink()));
        return str_replace(']]>', ']]&gt;', $html);
    }

    public static function cover(): void
    {
        $data = get_post_meta(get_the_ID(), self::META_KEY, true);
        $id = $data['images'][0];
        $url = wp_get_attachment_image_url($id, 'full');
        $type = get_post_mime_type($id);
        if (!$url || !$type) {
            return;
        }
        $metadata = wp_get_attachment_metadata($id);
        $size = (int) ($metadata['filesize'] ?? 0);
        if (!$size) {
            $path = get_attached_file($id);
            $size = $path ? wp_filesize($path) : 0;
        }
        printf(
            '<enclosure url="%s" length="%d" type="%s" />' . "\n",
            esc_url($url),
            $size,
            esc_attr($type)
        );
        $dimensions = '';
        if (!empty($metadata['width']) && !empty($metadata['height'])) {
            $dimensions = sprintf(' width="%d" height="%d"', $metadata['width'], $metadata['height']);
        }
        printf('<media:thumbnail url="%s"%s />' . "\n", esc_url($url), $dimensions);
    }
}

add_action('init', [LibraryReportsVkFeed::class, 'register']);
add_action('pre_get_posts', [LibraryReportsVkFeed::class, 'filter_query']);
