<?php
/**
 * Podcast RSS feed (Apple Podcasts, Spotify and any podcast app), episode
 * audio details, structured data for search engines and the feed settings.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Post2Podcast_Feed {
    const OPTION          = 'post2podcast_feed';
    const GUID_OPTION     = 'post2podcast_feed_guid';
    const MODIFIED_OPTION = 'post2podcast_feed_modified';
    const REWRITE_OPTION  = 'post2podcast_rewrite_version';
    const EPISODE_META    = '_post2podcast_episode_info';
    const MAX_ITEMS       = 300;
    const PRIMARY_SLUG    = 'podcast';
    const FALLBACK_SLUG   = 'post2podcast';

    /** @var Post2Podcast_Feed|null */
    private static $instance = null;

    /** @var bool Whether /feed/podcast/ belongs to us (another podcast plugin may own it). */
    private $owns_primary_slug = false;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function init() {
        add_action('init', array($this, 'register_feeds'), 20);
        add_action('init', array($this, 'maybe_flush_rewrite_rules'), 99);
        add_filter('feed_content_type', array($this, 'filter_feed_content_type'), 10, 2);
        add_filter('get_lastpostmodified', array($this, 'filter_last_modified'), 10, 2);

        // Any change to an episode moves the feed's Last-Modified date so podcast
        // apps never get a stale "304 Not Modified" after a new episode.
        add_action('added_post_meta', array($this, 'maybe_touch_on_meta_change'), 10, 3);
        add_action('updated_post_meta', array($this, 'maybe_touch_on_meta_change'), 10, 3);
        add_action('deleted_post_meta', array($this, 'maybe_touch_on_meta_change'), 10, 3);
        add_action('transition_post_status', array($this, 'maybe_touch_on_status_change'), 10, 3);
        add_action('update_option_' . self::OPTION, array($this, 'touch'));

        add_action('wp_head', array($this, 'output_feed_link'), 4);
        add_action('wp_head', array($this, 'output_episode_schema'), 20);
    }

    /* ------------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------------ */

    public static function defaults() {
        return array(
            'enabled'            => 1,
            'title'              => '',
            'description'        => '',
            'author'             => '',
            'owner_name'         => '',
            'owner_email'        => '',
            'image_id'           => 0,
            'category'           => '',
            'explicit'           => 0,
            'language'           => '',
            'copyright'          => '',
            'include_transcript' => 0,
            'credit_link'        => 0,
        );
    }

    public static function get_settings() {
        $saved = get_option(self::OPTION, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        return array_merge(self::defaults(), $saved);
    }

    public static function is_enabled() {
        $settings = self::get_settings();
        return !empty($settings['enabled']);
    }

    /**
     * Apple Podcasts categories (https://podcasters.apple.com/support/1691-apple-podcasts-categories).
     * Values are the exact strings Apple expects in <itunes:category text="">.
     */
    public static function get_categories() {
        return array(
            'Arts'                    => array('Books', 'Design', 'Fashion & Beauty', 'Food', 'Performing Arts', 'Visual Arts'),
            'Business'                => array('Careers', 'Entrepreneurship', 'Investing', 'Management', 'Marketing', 'Non-Profit'),
            'Comedy'                  => array('Comedy Interviews', 'Improv', 'Stand-Up'),
            'Education'               => array('Courses', 'How To', 'Language Learning', 'Self-Improvement'),
            'Fiction'                 => array('Comedy Fiction', 'Drama', 'Science Fiction'),
            'Government'              => array(),
            'History'                 => array(),
            'Health & Fitness'        => array('Alternative Health', 'Fitness', 'Medicine', 'Mental Health', 'Nutrition', 'Sexuality'),
            'Kids & Family'           => array('Education for Kids', 'Parenting', 'Pets & Animals', 'Stories for Kids'),
            'Leisure'                 => array('Animation & Manga', 'Automotive', 'Aviation', 'Crafts', 'Games', 'Hobbies', 'Home & Garden', 'Video Games'),
            'Music'                   => array('Music Commentary', 'Music History', 'Music Interviews'),
            'News'                    => array('Business News', 'Daily News', 'Entertainment News', 'News Commentary', 'Politics', 'Sports News', 'Tech News'),
            'Religion & Spirituality' => array('Buddhism', 'Christianity', 'Hinduism', 'Islam', 'Judaism', 'Religion', 'Spirituality'),
            'Science'                 => array('Astronomy', 'Chemistry', 'Earth Sciences', 'Life Sciences', 'Mathematics', 'Natural Sciences', 'Nature', 'Physics', 'Social Sciences'),
            'Society & Culture'       => array('Documentary', 'Personal Journals', 'Philosophy', 'Places & Travel', 'Relationships'),
            'Sports'                  => array('Baseball', 'Basketball', 'Cricket', 'Fantasy Sports', 'Football', 'Golf', 'Hockey', 'Rugby', 'Running', 'Soccer', 'Swimming', 'Tennis', 'Volleyball', 'Wilderness', 'Wrestling'),
            'Technology'              => array(),
            'True Crime'              => array(),
            'TV & Film'               => array('After Shows', 'Film History', 'Film Interviews', 'Film Reviews', 'TV Reviews'),
        );
    }

    /**
     * @return array{0:string,1:string} Parent and sub category ('' when none).
     */
    private static function split_category($value) {
        $parts  = explode('|', (string) $value, 2);
        $parent = isset($parts[0]) ? $parts[0] : '';
        $sub    = isset($parts[1]) ? $parts[1] : '';
        $all    = self::get_categories();
        if (!isset($all[$parent])) {
            return array('', '');
        }
        if ($sub !== '' && !in_array($sub, $all[$parent], true)) {
            $sub = '';
        }
        return array($parent, $sub);
    }

    public function sanitize_settings($input) {
        $current = self::get_settings();

        // Outside the settings form this is a programmatic update_option()
        // call: merge the given keys into what we have, so no switch is
        // flipped by accident.
        if (!is_array($input)) {
            return $current;
        }
        if (!Post2Podcast_Admin::is_settings_form_save()) {
            $input = array_merge($current, $input);
        }

        $clean = array();
        foreach (array('enabled', 'explicit', 'include_transcript', 'credit_link') as $flag) {
            $clean[$flag] = !empty($input[$flag]) ? 1 : 0;
        }
        foreach (array('title', 'author', 'owner_name', 'language', 'copyright') as $text) {
            $clean[$text] = isset($input[$text]) ? sanitize_text_field($input[$text]) : '';
        }
        $clean['description'] = isset($input['description']) ? sanitize_textarea_field($input['description']) : '';

        $email = isset($input['owner_email']) ? sanitize_email($input['owner_email']) : '';
        if (!empty($input['owner_email']) && !is_email($email)) {
            add_settings_error(self::OPTION, 'post2podcast_owner_email', __('The podcast owner email is not a valid email address.', 'post2podcast'));
            $email = $current['owner_email'];
        }
        $clean['owner_email'] = $email;

        $image_id = isset($input['image_id']) ? absint($input['image_id']) : 0;
        if ($image_id && !wp_attachment_is_image($image_id)) {
            $image_id = 0;
        }
        $clean['image_id'] = $image_id;

        list($parent, $sub) = self::split_category(isset($input['category']) ? (string) $input['category'] : '');
        $clean['category'] = $parent === '' ? '' : ($sub === '' ? $parent : $parent . '|' . $sub);

        return $clean;
    }

    /**
     * Adds the "Podcast feed" section to the settings page. Called from
     * Post2Podcast_Admin::register_settings() so it sits near the top.
     */
    public function register_settings() {
        register_setting('post2podcast_options', self::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array($this, 'sanitize_settings'),
            'default'           => self::defaults(),
        ));

        add_settings_section(
            'post2podcast_podcast_feed',
            __('Podcast feed (Apple Podcasts & Spotify)', 'post2podcast'),
            array($this, 'render_section_intro'),
            'post2podcast'
        );

        $fields = array(
            'enabled'            => __('Podcast feed', 'post2podcast'),
            'title'              => __('Podcast title', 'post2podcast'),
            'description'        => __('Podcast description', 'post2podcast'),
            'image_id'           => __('Cover art', 'post2podcast'),
            'category'           => __('Category', 'post2podcast'),
            'explicit'           => __('Explicit content', 'post2podcast'),
            'author'             => __('Author', 'post2podcast'),
            'owner'              => __('Owner name & email', 'post2podcast'),
            'language'           => __('Language', 'post2podcast'),
            'copyright'          => __('Copyright', 'post2podcast'),
            'include_transcript' => __('Transcript in show notes', 'post2podcast'),
            'credit_link'        => __('Credit link', 'post2podcast'),
        );
        foreach ($fields as $key => $label) {
            add_settings_field(
                'post2podcast_feed_' . $key,
                $label,
                array($this, 'render_field'),
                'post2podcast',
                'post2podcast_podcast_feed',
                array('key' => $key, 'label_for' => 'post2podcast_feed_' . $key)
            );
        }
    }

    public function render_section_intro() {
        $settings = self::get_settings();
        $feed_url = $this->get_feed_url();
        $cover    = $this->get_cover_image();
        $stats    = $this->get_feed_stats();
        list($cat_parent) = self::split_category($settings['category']);

        echo '<div id="post2podcast-podcast-feed" class="post2podcast-feed-intro">';
        echo '<p>' . esc_html__('Your episodes are listed in a podcast feed. Submit its address once to Apple Podcasts and Spotify, and every new episode shows up there automatically.', 'post2podcast') . '</p>';

        if (!empty($settings['enabled'])) {
            echo '<div class="post2podcast-feed-url-box">';
            echo '<label for="post2podcast-feed-url"><strong>' . esc_html__('Your podcast feed URL', 'post2podcast') . '</strong></label>';
            echo '<div class="post2podcast-feed-url-row">';
            echo '<input type="text" readonly id="post2podcast-feed-url" class="large-text code" value="' . esc_attr($feed_url) . '" onfocus="this.select();" />';
            echo '<button type="button" class="button post2podcast-copy-feed" data-copy-target="post2podcast-feed-url" data-copied-text="' . esc_attr__('Copied!', 'post2podcast') . '">' . esc_html__('Copy', 'post2podcast') . '</button>';
            echo '<a class="button-link" href="' . esc_url($feed_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Open feed', 'post2podcast') . '</a>';
            echo '</div></div>';

            // Readiness checklist.
            $checks = array(
                array(
                    'ok'   => $stats['included'] > 0,
                    'text' => $stats['included'] > 0
                        /* translators: %d: number of episodes in the feed. */
                        ? sprintf(_n('%d episode in the feed', '%d episodes in the feed', $stats['included'], 'post2podcast'), $stats['included'])
                        : __('No episodes yet: create one from any post first', 'post2podcast'),
                ),
                array(
                    'ok'   => !empty($cover['url']) && empty($cover['problems']),
                    'text' => !empty($cover['url']) && empty($cover['problems'])
                        ? __('Cover art is valid', 'post2podcast')
                        : __('Cover art: Apple Podcasts and Spotify need a square JPG or PNG between 1400 x 1400 and 3000 x 3000 pixels', 'post2podcast'),
                ),
                array(
                    'ok'   => $cat_parent !== '',
                    'text' => $cat_parent !== '' ? __('Category is set', 'post2podcast') : __('Choose a category (Apple Podcasts requires one)', 'post2podcast'),
                ),
            );
            echo '<ul class="post2podcast-feed-checklist">';
            foreach ($checks as $check) {
                echo '<li class="' . ($check['ok'] ? 'is-ok' : 'is-missing') . '"><span class="dashicons ' . ($check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning') . '"></span> ' . esc_html($check['text']) . '</li>';
            }
            echo '</ul>';

            if ($stats['skipped_format'] > 0 || $stats['skipped_missing'] > 0) {
                echo '<div class="notice notice-warning inline"><p>';
                if ($stats['skipped_format'] > 0) {
                    /* translators: %d: number of episodes. */
                    echo esc_html(sprintf(_n('%d older episode is not in the feed because its audio is not MP3 or M4A. Regenerate it to include it.', '%d older episodes are not in the feed because their audio is not MP3 or M4A. Regenerate them to include them.', $stats['skipped_format'], 'post2podcast'), $stats['skipped_format'])) . ' ';
                }
                if ($stats['skipped_missing'] > 0) {
                    /* translators: %d: number of episodes. */
                    echo esc_html(sprintf(_n('%d episode is not in the feed because its audio file is missing from this site.', '%d episodes are not in the feed because their audio files are missing from this site.', $stats['skipped_missing'], 'post2podcast'), $stats['skipped_missing']));
                }
                echo '</p></div>';
            }

            echo '<details class="post2podcast-feed-steps"' . ($stats['included'] > 0 && $cat_parent !== '' && empty($cover['problems']) && !empty($cover['url']) ? ' open' : '') . '>';
            echo '<summary>' . esc_html__('How to publish on Apple Podcasts and Spotify', 'post2podcast') . '</summary>';
            echo '<p><strong>' . esc_html__('Apple Podcasts', 'post2podcast') . '</strong></p><ol>';
            echo '<li>' . wp_kses(
                sprintf(
                    /* translators: %s: link to Apple Podcasts Connect. */
                    __('Sign in to %s with your Apple Account.', 'post2podcast'),
                    '<a href="https://podcastsconnect.apple.com" target="_blank" rel="noopener noreferrer">Apple Podcasts Connect</a>'
                ),
                array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))
            ) . '</li>';
            echo '<li>' . esc_html__('Click the + button, choose "New Show", then "Add a show with an RSS feed".', 'post2podcast') . '</li>';
            echo '<li>' . esc_html__('Paste your feed URL from above and submit. Apple reviews new shows, usually within a few days.', 'post2podcast') . '</li>';
            echo '</ol>';
            echo '<p><strong>' . esc_html__('Spotify', 'post2podcast') . '</strong></p><ol>';
            echo '<li>' . wp_kses(
                sprintf(
                    /* translators: %s: link to Spotify for Creators. */
                    __('Sign in to %s.', 'post2podcast'),
                    '<a href="https://creators.spotify.com" target="_blank" rel="noopener noreferrer">Spotify for Creators</a>'
                ),
                array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))
            ) . '</li>';
            echo '<li>' . esc_html__('Choose to add an existing podcast, then paste your feed URL.', 'post2podcast') . '</li>';
            echo '<li>' . esc_html__('Spotify emails a verification code to the owner email in your feed, so fill in "Owner name & email" below first. You can remove the email again once your show is verified.', 'post2podcast') . '</li>';
            echo '</ol>';
            echo '<p class="description">' . esc_html__('Your feed URL must stay the same after you submit it, so keep this plugin active and do not change your permalink settings afterwards.', 'post2podcast') . '</p>';
            echo '</details>';
        } else {
            echo '<p><em>' . esc_html__('The podcast feed is turned off. Turn it on below to get your feed URL.', 'post2podcast') . '</em></p>';
        }
        echo '</div>';
    }

    public function render_field($args) {
        $settings = self::get_settings();
        $key      = $args['key'];
        $name     = self::OPTION;
        $id       = 'post2podcast_feed_' . $key;

        switch ($key) {
            case 'enabled':
            case 'explicit':
            case 'include_transcript':
            case 'credit_link':
                $descriptions = array(
                    'enabled'            => __('Publish a podcast feed of all posts that have an episode.', 'post2podcast'),
                    'explicit'           => __('Mark the podcast as containing explicit content.', 'post2podcast'),
                    'include_transcript' => __('Add the episode transcript to the show notes in podcast apps.', 'post2podcast'),
                    'credit_link'        => __('Add a small "Made with Post2Podcast" link to episode show notes. Off by default.', 'post2podcast'),
                );
                echo '<label class="post2podcast-switch"><input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[' . $key . ']') . '" value="1" ' . checked(!empty($settings[$key]), true, false) . ' /><span class="post2podcast-slider round"></span></label>';
                echo '<p class="description">' . esc_html($descriptions[$key]) . '</p>';
                break;

            case 'title':
                echo '<input type="text" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[title]') . '" value="' . esc_attr($settings['title']) . '" placeholder="' . esc_attr(get_bloginfo('name')) . '" />';
                echo '<p class="description">' . esc_html__('Leave empty to use your site title.', 'post2podcast') . '</p>';
                break;

            case 'description':
                echo '<textarea class="large-text" rows="3" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[description]') . '" placeholder="' . esc_attr(get_bloginfo('description')) . '">' . esc_textarea($settings['description']) . '</textarea>';
                echo '<p class="description">' . esc_html__('What your podcast is about. Leave empty to use your site tagline. A note that episodes are voiced by AI is always added, as Apple Podcasts requires.', 'post2podcast') . '</p>';
                break;

            case 'author':
                echo '<input type="text" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[author]') . '" value="' . esc_attr($settings['author']) . '" placeholder="' . esc_attr(get_bloginfo('name')) . '" />';
                echo '<p class="description">' . esc_html__('Shown as the podcast creator in apps. Leave empty to use your site title.', 'post2podcast') . '</p>';
                break;

            case 'owner':
                echo '<input type="text" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[owner_name]') . '" value="' . esc_attr($settings['owner_name']) . '" placeholder="' . esc_attr__('Name', 'post2podcast') . '" /><br />';
                echo '<input type="email" class="regular-text" id="post2podcast_feed_owner_email" name="' . esc_attr($name . '[owner_email]') . '" value="' . esc_attr($settings['owner_email']) . '" placeholder="' . esc_attr__('Email', 'post2podcast') . '" style="margin-top:6px;" />';
                echo '<p class="description">' . esc_html__('Optional. Anything you enter here is public in the feed. Spotify sends its verification code to this email; Apple may use it to contact you. Leave both empty to keep them private.', 'post2podcast') . '</p>';
                break;

            case 'language':
                echo '<input type="text" class="small-text" style="width:8em;" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[language]') . '" value="' . esc_attr($settings['language']) . '" placeholder="' . esc_attr(strtolower(get_bloginfo('language'))) . '" />';
                echo '<p class="description">' . esc_html__('Language code such as en-us, fr or pt-br. Leave empty to use your site language.', 'post2podcast') . '</p>';
                break;

            case 'copyright':
                echo '<input type="text" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[copyright]') . '" value="' . esc_attr($settings['copyright']) . '" placeholder="' . esc_attr($this->default_copyright()) . '" />';
                break;

            case 'category':
                echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($name . '[category]') . '">';
                echo '<option value="">' . esc_html__('Choose a category', 'post2podcast') . '</option>';
                foreach (self::get_categories() as $parent => $subs) {
                    echo '<optgroup label="' . esc_attr($parent) . '">';
                    echo '<option value="' . esc_attr($parent) . '" ' . selected($settings['category'], $parent, false) . '>' . esc_html($parent) . '</option>';
                    foreach ($subs as $sub) {
                        $value = $parent . '|' . $sub;
                        echo '<option value="' . esc_attr($value) . '" ' . selected($settings['category'], $value, false) . '>' . esc_html($parent . ' › ' . $sub) . '</option>';
                    }
                    echo '</optgroup>';
                }
                echo '</select>';
                break;

            case 'image_id':
                $cover     = $this->get_cover_image();
                $image_id  = absint($settings['image_id']);
                $preview   = $cover['url'];
                echo '<div class="post2podcast-cover-field">';
                echo '<input type="hidden" id="' . esc_attr($id) . '" name="' . esc_attr($name . '[image_id]') . '" value="' . esc_attr($image_id ? $image_id : '') . '" />';
                echo '<div class="post2podcast-cover-preview">' . ($preview ? '<img src="' . esc_url($preview) . '" alt="" />' : '') . '</div>';
                echo '<p><button type="button" class="button post2podcast-cover-select" data-title="' . esc_attr__('Choose podcast cover art', 'post2podcast') . '" data-button="' . esc_attr__('Use this image', 'post2podcast') . '">' . esc_html__('Choose image', 'post2podcast') . '</button> ';
                echo '<button type="button" class="button-link post2podcast-cover-remove"' . ($image_id ? '' : ' style="display:none;"') . '>' . esc_html__('Remove', 'post2podcast') . '</button></p>';
                echo '<p class="description">' . esc_html__('Square JPG or PNG, 1400 x 1400 to 3000 x 3000 pixels.', 'post2podcast') . '</p>';
                echo '<div class="post2podcast-cover-warning notice notice-warning inline"' . (empty($cover['problems']) && $cover['url'] ? ' style="display:none;"' : '') . '><p>';
                if (!$cover['url']) {
                    echo esc_html__('No cover art yet. Apple Podcasts and Spotify will not accept the podcast without it.', 'post2podcast');
                    if ($cover['site_icon_problem']) {
                        echo ' ' . esc_html__('Your site icon cannot be used because it is too small.', 'post2podcast');
                    }
                } else {
                    echo esc_html(implode(' ', $cover['problems']));
                }
                echo '</p></div>';
                if ($cover['source'] === 'site_icon') {
                    echo '<p class="description">' . esc_html__('Using your site icon because it meets the requirements.', 'post2podcast') . '</p>';
                }
                echo '</div>';
                break;
        }
    }

    /* ------------------------------------------------------------------
     * Feed registration
     * ------------------------------------------------------------------ */

    public function register_feeds() {
        // /feed/podcast/ is the address we show, unless another podcast plugin
        // already registered it. /feed/post2podcast/ always works as a stable fallback.
        if (!has_action('do_feed_' . self::PRIMARY_SLUG)) {
            add_feed(self::PRIMARY_SLUG, array($this, 'render_feed'));
            $this->owns_primary_slug = true;
        }
        add_feed(self::FALLBACK_SLUG, array($this, 'render_feed'));
    }

    /**
     * Flushes rewrite rules once per plugin version (and when the set of feed
     * slugs we own changes), never on every page load.
     */
    public function maybe_flush_rewrite_rules() {
        $signature = POST2PODCAST_VERSION . '|' . ($this->owns_primary_slug ? self::PRIMARY_SLUG . ',' : '') . self::FALLBACK_SLUG;
        if (get_option(self::REWRITE_OPTION) === $signature) {
            return;
        }
        flush_rewrite_rules(false);
        update_option(self::REWRITE_OPTION, $signature);
    }

    public function get_feed_slug() {
        return $this->owns_primary_slug ? self::PRIMARY_SLUG : self::FALLBACK_SLUG;
    }

    public function get_feed_url() {
        return get_feed_link($this->get_feed_slug());
    }

    public function filter_feed_content_type($content_type, $type) {
        if (self::PRIMARY_SLUG === $type || self::FALLBACK_SLUG === $type) {
            return 'application/rss+xml';
        }
        return $content_type;
    }

    private static function is_podcast_feed_request() {
        global $wp;
        $feed = '';
        if (isset($wp->query_vars['feed'])) {
            $feed = $wp->query_vars['feed'];
        }
        return self::PRIMARY_SLUG === $feed || self::FALLBACK_SLUG === $feed;
    }

    /**
     * WordPress answers feed requests with "304 Not Modified" based on the last
     * modified post. Episodes are added after a post is published, so for our
     * feed also count the last episode change.
     */
    public function filter_last_modified($last_modified, $timezone) {
        if (!self::is_podcast_feed_request()) {
            return $last_modified;
        }
        $ours = get_option(self::MODIFIED_OPTION);
        if (!$ours) {
            return $last_modified;
        }
        $ours_mysql = gmdate('Y-m-d H:i:s', (int) $ours);
        if ('gmt' !== strtolower((string) $timezone)) {
            $ours_mysql = get_date_from_gmt($ours_mysql);
        }
        if (empty($last_modified) || strtotime($ours_mysql) > strtotime($last_modified)) {
            return $ours_mysql;
        }
        return $last_modified;
    }

    public function touch() {
        update_option(self::MODIFIED_OPTION, time(), false);
    }

    public function maybe_touch_on_meta_change($meta_id, $post_id, $meta_key) {
        if ('_post2podcast_audio' === $meta_key) {
            $this->touch();
        }
    }

    public function maybe_touch_on_status_change($new_status, $old_status, $post) {
        if ($new_status !== $old_status && ('publish' === $new_status || 'publish' === $old_status) && $post && get_post_meta($post->ID, '_post2podcast_audio', true)) {
            $this->touch();
        }
    }

    /* ------------------------------------------------------------------
     * Episodes
     * ------------------------------------------------------------------ */

    private static function episode_post_types() {
        $options    = get_option('post2podcast_options');
        $post_types = array('post');
        if (is_array($options) && !empty($options['enable_for_pages'])) {
            $post_types[] = 'page';
        }
        return $post_types;
    }

    /**
     * Published, public posts with an episode, newest first.
     *
     * @return int[]
     */
    public static function get_episode_post_ids($limit = self::MAX_ITEMS) {
        $query = new WP_Query(array(
            'post_type'           => self::episode_post_types(),
            'post_status'         => 'publish',
            'has_password'        => false,
            'posts_per_page'      => $limit,
            'orderby'             => 'date',
            'order'               => 'DESC',
            'fields'              => 'ids',
            'no_found_rows'       => true,
            'ignore_sticky_posts' => true,
            'meta_query'          => array(
                array(
                    'key'     => '_post2podcast_audio',
                    'value'   => '',
                    'compare' => '!=',
                ),
            ),
        ));
        return array_map('intval', $query->posts);
    }

    private static function audio_mime_for_extension($ext) {
        $types = array(
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/x-m4a',
        );
        return isset($types[$ext]) ? $types[$ext] : '';
    }

    /**
     * Finds the local file behind an episode URL.
     */
    public static function resolve_audio_path($post_id, $url) {
        $file = get_post_meta($post_id, '_post2podcast_audio_file', true);
        if (is_string($file) && $file !== '' && @is_file($file)) {
            return $file;
        }
        $uploads = wp_upload_dir(null, false);
        if (!empty($uploads['basedir']) && !empty($uploads['baseurl'])) {
            $base = preg_replace('#^https?:#i', '', $uploads['baseurl']);
            $bare = preg_replace('#^https?:#i', '', $url);
            if (strpos($bare, $base) === 0) {
                $relative = rawurldecode(substr($bare, strlen($base)));
                if (strpos($relative, '..') === false) {
                    $candidate = $uploads['basedir'] . $relative;
                    if (@is_file($candidate)) {
                        return $candidate;
                    }
                }
            }
            $path = wp_parse_url($url, PHP_URL_PATH);
            if ($path) {
                $candidate = $uploads['basedir'] . '/post2podcast/' . basename($path);
                if (@is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        return '';
    }

    /**
     * Quick check without reading the audio: is this episode feed-ready?
     *
     * @return string '' when OK, otherwise 'format' or 'missing'.
     */
    private static function quick_episode_problem($post_id) {
        $url = rtrim((string) get_post_meta($post_id, '_post2podcast_audio', true), '/');
        if ($url === '') {
            return 'missing';
        }
        $ext = strtolower(pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!self::audio_mime_for_extension($ext)) {
            return 'format';
        }
        if (!self::resolve_audio_path($post_id, $url)) {
            return 'missing';
        }
        $cached = get_post_meta($post_id, self::EPISODE_META, true);
        if (is_array($cached) && isset($cached['url']) && $cached['url'] === $url && !empty($cached['reason'])) {
            return $cached['reason'];
        }
        return '';
    }

    /**
     * Episode audio details: URL, exact byte length, MIME type and duration.
     * The duration is read once with wp_read_audio_metadata() and cached in
     * post meta until the audio changes.
     *
     * @return array|null Null when the post has no audio.
     */
    public static function get_episode_audio($post_id) {
        $url = rtrim((string) get_post_meta($post_id, '_post2podcast_audio', true), '/');
        if ($url === '') {
            return null;
        }
        $path  = self::resolve_audio_path($post_id, $url);
        $size  = $path ? (int) @filesize($path) : 0;
        $mtime = $path ? (int) @filemtime($path) : 0;

        $cached = get_post_meta($post_id, self::EPISODE_META, true);
        if (is_array($cached) && isset($cached['url'], $cached['size'], $cached['mtime']) && $cached['url'] === $url && (int) $cached['size'] === $size && (int) $cached['mtime'] === $mtime) {
            return $cached;
        }

        $ext  = strtolower(pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        $info = array(
            'url'      => $url,
            'size'     => $size,
            'mtime'    => $mtime,
            'mime'     => self::audio_mime_for_extension($ext),
            'duration' => 0,
            'reason'   => '',
        );

        if ($info['mime'] === '') {
            $info['reason'] = 'format';
        } elseif (!$path || $size <= 0) {
            $info['reason'] = 'missing';
        } else {
            if (!function_exists('wp_read_audio_metadata')) {
                require_once ABSPATH . 'wp-admin/includes/media.php';
            }
            $meta = function_exists('wp_read_audio_metadata') ? wp_read_audio_metadata($path) : false;
            if (is_array($meta)) {
                if (!empty($meta['length'])) {
                    $info['duration'] = (int) $meta['length'];
                }
                // The extension says MP3/M4A but the content is something else (e.g. WAV).
                if (!empty($meta['fileformat']) && !in_array($meta['fileformat'], array('mp3', 'mp4', 'quicktime'), true)) {
                    $info['reason'] = 'format';
                }
            }
        }

        update_post_meta($post_id, self::EPISODE_META, $info);
        return $info;
    }

    /**
     * Counts for the settings screen, without reading any audio.
     */
    public function get_feed_stats() {
        $stats = array('included' => 0, 'skipped_format' => 0, 'skipped_missing' => 0);
        foreach (self::get_episode_post_ids() as $post_id) {
            $problem = self::quick_episode_problem($post_id);
            if ($problem === 'format') {
                $stats['skipped_format']++;
            } elseif ($problem === 'missing') {
                $stats['skipped_missing']++;
            } else {
                $stats['included']++;
            }
        }
        return $stats;
    }

    /* ------------------------------------------------------------------
     * Cover art
     * ------------------------------------------------------------------ */

    /**
     * @return array{url:string,width:int,height:int,source:string,problems:string[],site_icon_problem:bool}
     */
    public function get_cover_image() {
        $settings = self::get_settings();
        $result   = array('url' => '', 'width' => 0, 'height' => 0, 'source' => '', 'problems' => array(), 'site_icon_problem' => false);

        $image_id = absint($settings['image_id']);
        if ($image_id && wp_attachment_is_image($image_id)) {
            $check = self::check_cover_attachment($image_id);
            $result = array_merge($result, $check, array('source' => 'custom'));
            return $result;
        }

        $icon_id = (int) get_option('site_icon');
        if ($icon_id && wp_attachment_is_image($icon_id)) {
            $check = self::check_cover_attachment($icon_id);
            if (empty($check['problems'])) {
                return array_merge($result, $check, array('source' => 'site_icon'));
            }
            $result['site_icon_problem'] = true;
        }
        return $result;
    }

    private static function check_cover_attachment($attachment_id) {
        $url    = wp_get_attachment_url($attachment_id);
        $meta   = wp_get_attachment_metadata($attachment_id);
        $width  = is_array($meta) && isset($meta['width']) ? (int) $meta['width'] : 0;
        $height = is_array($meta) && isset($meta['height']) ? (int) $meta['height'] : 0;
        $mime   = get_post_mime_type($attachment_id);

        $problems = array();
        if (!in_array($mime, array('image/jpeg', 'image/png'), true)) {
            $problems[] = __('The cover must be a JPG or PNG file.', 'post2podcast');
        }
        if ($width !== $height) {
            /* translators: 1: width in pixels, 2: height in pixels. */
            $problems[] = sprintf(__('The cover must be square (this one is %1$d x %2$d pixels).', 'post2podcast'), $width, $height);
        } elseif ($width < 1400 || $width > 3000) {
            /* translators: 1: width in pixels, 2: height in pixels. */
            $problems[] = sprintf(__('The cover must be between 1400 x 1400 and 3000 x 3000 pixels (this one is %1$d x %2$d).', 'post2podcast'), $width, $height);
        }
        return array('url' => $url ? $url : '', 'width' => $width, 'height' => $height, 'problems' => $problems);
    }

    /* ------------------------------------------------------------------
     * Feed output
     * ------------------------------------------------------------------ */

    private static function xml_text($text) {
        $text = wp_check_invalid_utf8((string) $text, true);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
        $text = htmlspecialchars((string) $text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        // Apple asks for these as numeric character references.
        return str_replace(array('©', '℗', '™'), array('&#xA9;', '&#x2117;', '&#x2122;'), $text);
    }

    private static function xml_cdata($html) {
        $html = wp_check_invalid_utf8((string) $html, true);
        $html = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $html);
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string) $html) . ']]>';
    }

    private static function plain_text($html) {
        $text = wp_strip_all_tags((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function default_copyright() {
        return '© ' . gmdate('Y') . ' ' . self::plain_text(get_bloginfo('name'));
    }

    private static function site_name() {
        $name = self::plain_text(get_bloginfo('name'));
        if ($name === '') {
            $name = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        }
        return $name;
    }

    public static function get_podcast_title() {
        $settings = self::get_settings();
        return $settings['title'] !== '' ? $settings['title'] : self::site_name();
    }

    /**
     * Plain-text excerpt of a post, without running other plugins' content filters.
     */
    public static function get_episode_excerpt($post, $words = 55) {
        if (!empty($post->post_excerpt)) {
            return self::plain_text($post->post_excerpt);
        }
        $content = $post->post_content;
        if (function_exists('excerpt_remove_blocks')) {
            $content = excerpt_remove_blocks($content);
        }
        if (class_exists('Post2Podcast')) {
            $content = Post2Podcast::clean_post_content_for_podcast($content);
        }
        $content = strip_shortcodes($content);
        return wp_trim_words(self::plain_text($content), $words, '…');
    }

    /**
     * Turns the stored transcript ("SPEAKER_1: …") into readable paragraphs.
     *
     * @return array<int,array{speaker:string,text:string}>
     */
    public static function parse_transcript($transcript) {
        $lines = preg_split('/\r\n|\r|\n/', (string) $transcript);
        $out   = array();
        foreach ($lines as $line) {
            $line = trim(wp_strip_all_tags($line));
            if ($line === '') {
                continue;
            }
            $speaker = '';
            if (preg_match('/^\**\s*[\[\(]?\s*(?:SPEAKER|Speaker|speaker|HOST|Host|host)[\s_]*([0-9]+)\s*[\]\)]?\s*\**\s*[:\-–]\s*\**\s*(.*)$/u', $line, $m)) {
                /* translators: %d: speaker number. */
                $speaker = sprintf(__('Speaker %d', 'post2podcast'), (int) $m[1]);
                $line    = trim($m[2]);
            }
            if ($line === '' || preg_match('/^SPEAKER_\d+_INSTRUCTION:/i', $line)) {
                continue;
            }
            $out[] = array('speaker' => $speaker, 'text' => $line);
        }
        return $out;
    }

    public static function transcript_html($transcript) {
        $html = '';
        foreach (self::parse_transcript($transcript) as $row) {
            $html .= '<p>' . ($row['speaker'] !== '' ? '<strong>' . esc_html($row['speaker']) . ':</strong> ' : '') . esc_html($row['text']) . '</p>';
        }
        return $html;
    }

    public static function transcript_plain($transcript) {
        $parts = array();
        foreach (self::parse_transcript($transcript) as $row) {
            $parts[] = ($row['speaker'] !== '' ? $row['speaker'] . ': ' : '') . $row['text'];
        }
        return implode("\n", $parts);
    }

    private static function ai_disclosure_channel() {
        return __('All episodes are voiced by AI.', 'post2podcast');
    }

    private static function ai_disclosure_episode() {
        /* translators: %s: site name. */
        return sprintf(__('This episode is voiced by AI, based on the article on %s.', 'post2podcast'), self::site_name());
    }

    /**
     * RFC 4122 v5 UUID, as the Podcasting 2.0 <podcast:guid> spec asks for.
     */
    private static function uuid_v5($namespace, $name) {
        $ns_hex = str_replace('-', '', $namespace);
        $ns_bin = '';
        for ($i = 0; $i < 32; $i += 2) {
            $ns_bin .= chr(hexdec($ns_hex[$i] . $ns_hex[$i + 1]));
        }
        $hash = sha1($ns_bin . $name);
        return sprintf(
            '%08s-%04s-%04x-%04x-%12s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000,
            (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000,
            substr($hash, 20, 12)
        );
    }

    private function get_podcast_guid() {
        $guid = get_option(self::GUID_OPTION);
        if (!$guid) {
            $feed = preg_replace('#^[a-z]+://#i', '', $this->get_feed_url());
            $guid = self::uuid_v5('ead4c236-bf58-58c6-a2c6-a6b28d128cb6', rtrim($feed, '/'));
            update_option(self::GUID_OPTION, $guid, false);
        }
        return $guid;
    }

    private static function match_home_scheme($url) {
        $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
        $url_host  = wp_parse_url($url, PHP_URL_HOST);
        if ($home_host && $url_host && strtolower($home_host) === strtolower($url_host)) {
            return set_url_scheme($url, wp_parse_url(home_url(), PHP_URL_SCHEME));
        }
        return $url;
    }

    private static function count_callbacks($hook) {
        global $wp_filter;
        if (!isset($wp_filter[$hook]) || !is_object($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks)) {
            return 0;
        }
        $count = 0;
        foreach ($wp_filter[$hook]->callbacks as $callbacks) {
            $count += count($callbacks);
        }
        return $count;
    }

    public function render_feed($is_comment_feed = false, $feed = '') {
        // Another podcast plugin attached to /feed/podcast/ after us: let it answer.
        if (self::PRIMARY_SLUG === $feed && self::count_callbacks('do_feed_' . self::PRIMARY_SLUG) > 1) {
            return;
        }

        if (!self::is_enabled()) {
            wp_die(esc_html__('This podcast feed is turned off.', 'post2podcast'), '', array('response' => 404));
        }

        if (!headers_sent()) {
            header('Content-Type: application/rss+xml; charset=UTF-8', true);
        }
        echo $this->build_feed_xml(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped while building the XML.
    }

    public function build_feed_xml() {
        $settings  = self::get_settings();
        $site_link = home_url('/');
        $feed_url  = $this->get_feed_url();
        $title     = self::get_podcast_title();
        $author    = $settings['author'] !== '' ? $settings['author'] : self::site_name();
        $language  = $settings['language'] !== '' ? $settings['language'] : get_bloginfo('language');
        $copyright = $settings['copyright'] !== '' ? $settings['copyright'] : $this->default_copyright();
        $cover     = $this->get_cover_image();
        list($cat_parent, $cat_sub) = self::split_category($settings['category']);

        $description = $settings['description'] !== '' ? $settings['description'] : self::plain_text(get_bloginfo('description'));
        if ($description === '') {
            /* translators: %s: site name. */
            $description = sprintf(__('Audio editions of the articles published on %s.', 'post2podcast'), self::site_name());
        }
        $description = rtrim($description) . ' ' . self::ai_disclosure_channel();

        $items     = array();
        $last_date = 0;
        foreach (self::get_episode_post_ids() as $post_id) {
            $item = $this->build_item_xml($post_id, $settings);
            if ($item !== '') {
                $items[] = $item;
                $date    = (int) get_post_time('U', true, $post_id);
                $last_date = max($last_date, $date);
            }
        }
        $modified   = (int) get_option(self::MODIFIED_OPTION);
        $build_time = max($last_date, $modified) ?: time();

        $x  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $x .= '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:podcast="https://podcastindex.org/namespace/1.0">' . "\n";
        $x .= "<channel>\n";
        $x .= "\t<title>" . self::xml_text($title) . "</title>\n";
        $x .= "\t<link>" . self::xml_text($site_link) . "</link>\n";
        $x .= "\t<atom:link href=\"" . self::xml_text($feed_url) . "\" rel=\"self\" type=\"application/rss+xml\" />\n";
        $x .= "\t<description>" . self::xml_text($description) . "</description>\n";
        $x .= "\t<language>" . self::xml_text(strtolower($language)) . "</language>\n";
        $x .= "\t<copyright>" . self::xml_text($copyright) . "</copyright>\n";
        $x .= "\t<lastBuildDate>" . gmdate('D, d M Y H:i:s +0000', $build_time) . "</lastBuildDate>\n";
        $x .= "\t<itunes:author>" . self::xml_text($author) . "</itunes:author>\n";
        $x .= "\t<itunes:type>episodic</itunes:type>\n";
        if ($settings['owner_name'] !== '' || $settings['owner_email'] !== '') {
            $x .= "\t<itunes:owner>\n";
            if ($settings['owner_name'] !== '') {
                $x .= "\t\t<itunes:name>" . self::xml_text($settings['owner_name']) . "</itunes:name>\n";
            }
            if ($settings['owner_email'] !== '') {
                $x .= "\t\t<itunes:email>" . self::xml_text($settings['owner_email']) . "</itunes:email>\n";
            }
            $x .= "\t</itunes:owner>\n";
        }
        if (!empty($cover['url'])) {
            $cover_url = self::match_home_scheme($cover['url']);
            $x .= "\t<itunes:image href=\"" . self::xml_text($cover_url) . "\" />\n";
            $x .= "\t<image>\n\t\t<url>" . self::xml_text($cover_url) . "</url>\n\t\t<title>" . self::xml_text($title) . "</title>\n\t\t<link>" . self::xml_text($site_link) . "</link>\n\t</image>\n";
        }
        if ($cat_parent !== '') {
            if ($cat_sub !== '') {
                $x .= "\t<itunes:category text=\"" . self::xml_text($cat_parent) . "\">\n\t\t<itunes:category text=\"" . self::xml_text($cat_sub) . "\" />\n\t</itunes:category>\n";
            } else {
                $x .= "\t<itunes:category text=\"" . self::xml_text($cat_parent) . "\" />\n";
            }
        }
        $x .= "\t<itunes:explicit>" . (!empty($settings['explicit']) ? 'true' : 'false') . "</itunes:explicit>\n";
        $x .= "\t<podcast:guid>" . self::xml_text($this->get_podcast_guid()) . "</podcast:guid>\n";
        $x .= implode('', $items);
        $x .= "</channel>\n</rss>\n";
        return $x;
    }

    private function build_item_xml($post_id, $settings) {
        $post = get_post($post_id);
        if (!$post) {
            return '';
        }
        $audio = self::get_episode_audio($post_id);
        if (!$audio || $audio['reason'] !== '') {
            return '';
        }

        $permalink = get_permalink($post);
        $title     = self::plain_text(get_the_title($post));
        if ($title === '') {
            /* translators: %d: post ID. */
            $title = sprintf(__('Episode %d', 'post2podcast'), $post_id);
        }
        $excerpt = self::get_episode_excerpt($post);

        $notes = '';
        if ($excerpt !== '') {
            $notes .= '<p>' . esc_html($excerpt) . '</p>';
        }
        $notes .= '<p><a href="' . esc_url($permalink) . '">' . esc_html__('Read the full article', 'post2podcast') . '</a></p>';
        $notes .= '<p>' . esc_html(self::ai_disclosure_episode()) . '</p>';
        if (!empty($settings['credit_link'])) {
            $notes .= '<p>' . wp_kses(
                sprintf(
                    /* translators: %s: link to the Post2Podcast plugin. */
                    __('Made with %s', 'post2podcast'),
                    '<a href="https://wordpress.org/plugins/post2podcast/">Post2Podcast</a>'
                ),
                array('a' => array('href' => array()))
            ) . '</p>';
        }

        $content = $notes;
        if (!empty($settings['include_transcript'])) {
            $transcript = get_post_meta($post_id, '_post2podcast_transcript', true);
            if (is_string($transcript) && trim($transcript) !== '') {
                $content .= '<h3>' . esc_html__('Transcript', 'post2podcast') . '</h3>' . self::transcript_html($transcript);
            }
        }

        $x  = "\t<item>\n";
        $x .= "\t\t<title>" . self::xml_text($title) . "</title>\n";
        $x .= "\t\t<link>" . self::xml_text($permalink) . "</link>\n";
        $x .= "\t\t<description>" . self::xml_cdata($notes) . "</description>\n";
        $x .= "\t\t<content:encoded>" . self::xml_cdata($content) . "</content:encoded>\n";
        $x .= "\t\t<enclosure url=\"" . self::xml_text(self::match_home_scheme($audio['url'])) . "\" length=\"" . (int) $audio['size'] . "\" type=\"" . self::xml_text($audio['mime']) . "\" />\n";
        $x .= "\t\t<guid isPermaLink=\"false\">" . self::xml_text(get_the_guid($post)) . "</guid>\n";
        $x .= "\t\t<pubDate>" . self::xml_text(get_post_time('D, d M Y H:i:s +0000', true, $post)) . "</pubDate>\n";
        if ($audio['duration'] > 0) {
            $x .= "\t\t<itunes:duration>" . (int) $audio['duration'] . "</itunes:duration>\n";
        }
        $x .= "\t\t<itunes:episodeType>full</itunes:episodeType>\n";
        $x .= "\t</item>\n";
        return $x;
    }

    /* ------------------------------------------------------------------
     * Front end: feed discovery link and episode structured data
     * ------------------------------------------------------------------ */

    public function output_feed_link() {
        if (!self::is_enabled()) {
            return;
        }
        /* translators: %s: podcast title. */
        $label = sprintf(__('%s (Podcast)', 'post2podcast'), self::get_podcast_title());
        echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr($label) . '" href="' . esc_url($this->get_feed_url()) . "\" />\n";
    }

    private static function iso8601_duration($seconds) {
        $seconds = max(0, (int) $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        return 'PT' . ($h ? $h . 'H' : '') . ($m ? $m . 'M' : '') . ($s || (!$h && !$m) ? $s . 'S' : '');
    }

    /**
     * JSON-LD AudioObject for posts with an episode, so search engines can
     * understand the audio version and its transcript. On by default.
     */
    public function output_episode_schema() {
        if (!is_singular()) {
            return;
        }
        $options = get_option('post2podcast_options');
        if (is_array($options) && !empty($options['disable_episode_schema'])) {
            return;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post) || !in_array($post->post_type, self::episode_post_types(), true) || post_password_required($post)) {
            return;
        }
        $audio = self::get_episode_audio($post->ID);
        if (!$audio || $audio['reason'] !== '') {
            return;
        }

        $language = get_post_meta($post->ID, '_post2podcast_detected_language', true);
        if (!$language) {
            $language = get_bloginfo('language');
        }

        $data = array(
            '@context'       => 'https://schema.org',
            '@type'          => 'AudioObject',
            'name'           => self::plain_text(get_the_title($post)),
            'description'    => self::get_episode_excerpt($post, 40),
            'contentUrl'     => self::match_home_scheme($audio['url']),
            'encodingFormat' => $audio['mime'] ? $audio['mime'] : 'audio/mpeg',
            'datePublished'  => get_post_time('c', true, $post),
            'uploadDate'     => get_post_time('c', true, $post),
            'inLanguage'     => $language,
            'url'            => get_permalink($post),
        );
        if ($audio['duration'] > 0) {
            $data['duration'] = self::iso8601_duration($audio['duration']);
        }
        if ($audio['size'] > 0) {
            $data['contentSize'] = size_format($audio['size'], 1);
        }
        $transcript = get_post_meta($post->ID, '_post2podcast_transcript', true);
        if (is_string($transcript) && trim($transcript) !== '') {
            $data['transcript'] = self::transcript_plain($transcript);
        }

        echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
    }
}
