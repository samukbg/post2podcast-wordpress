<?php
/**
 * Welcome screen, "finish setup" prompt, upgrade banner and review request.
 * Every notice here is dismissible and only shows on the Plugins screen or
 * on Post2Podcast's own screens.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Post2Podcast_Onboarding {
    const WELCOME_SLUG         = 'post2podcast-welcome';
    const FREE_LIMIT           = 10;
    const UPGRADE_THRESHOLD    = 7;   // Show the upgrade banner once this many free episodes are used.
    const REVIEW_AFTER         = 3;   // Ask for a review after this many episodes on the site.
    const REVIEW_SNOOZE        = 14;  // Days.
    const META_SETUP_DISMISSED = 'post2podcast_setup_notice_dismissed';
    const META_UPGRADE_DISMISS = 'post2podcast_upgrade_notice_dismissed';
    const META_REVIEW          = 'post2podcast_review_notice';

    /** @var Post2Podcast_Onboarding|null */
    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function init() {
        add_action('admin_menu', array($this, 'add_welcome_page'), 20);
        add_action('admin_notices', array($this, 'render_notices'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_post2podcast_dismiss_notice', array($this, 'ajax_dismiss_notice'));
        add_action('wp_ajax_post2podcast_toggle_auto_generation', array($this, 'ajax_toggle_auto_generation'));
        add_action('admin_post_post2podcast_skip_welcome', array($this, 'handle_skip_welcome'));
    }

    /* ------------------------------------------------------------------
     * State helpers
     * ------------------------------------------------------------------ */

    /**
     * Number of posts on this site that have an episode.
     */
    public static function count_site_episodes() {
        static $count = null;
        if (null === $count) {
            global $wpdb;
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_status NOT IN ('trash', 'auto-draft')",
                '_post2podcast_audio'
            ));
        }
        return $count;
    }

    /**
     * Plan of the given user, as the plugin already tracks it.
     *
     * @return array{mode:string,free_used:int,free_left:int,pro_credits:int}
     */
    public static function get_plan_state($user_id = 0) {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        $options = get_option('post2podcast_options');
        $state   = array('mode' => 'free', 'free_used' => 0, 'free_left' => self::FREE_LIMIT, 'pro_credits' => 0);

        if (is_array($options) && !empty($options['self_hosted_enabled'])) {
            $state['mode'] = 'self_hosted';
            return $state;
        }

        $status     = get_user_meta($user_id, '_post2podcast_subscription_status', true);
        $period_end = (int) get_user_meta($user_id, '_post2podcast_current_period_end', true);
        if ($status === 'active' && $period_end && time() < $period_end) {
            $state['mode']        = 'pro';
            $state['pro_credits'] = (int) get_user_meta($user_id, '_post2podcast_credits_remaining', true);
            return $state;
        }

        $used                = (int) get_user_meta($user_id, '_post2podcast_free_credits_used', true);
        $state['free_used']  = $used;
        $state['free_left']  = max(0, self::FREE_LIMIT - $used);
        return $state;
    }

    public static function upgrade_url() {
        return admin_url('admin.php?page=post2podcast&post2podcast_upgrade=1#post2podcast-plans');
    }

    public static function welcome_url() {
        return admin_url('admin.php?page=' . self::WELCOME_SLUG);
    }

    /**
     * What Pro adds, limited to what the code really does today.
     */
    public static function pro_pitch() {
        return __('Pro gives you 300 episodes every month, so auto-generate keeps turning each new post into an episode.', 'post2podcast');
    }

    /**
     * Upgrade banner for free users who used 7 or more of their 10 free
     * episodes. Returns '' for everyone else.
     *
     * @param string $context 'metabox' or 'page'.
     */
    public static function upgrade_banner_html($context = 'page', $state = null) {
        $state = $state ? $state : self::get_plan_state();
        if ($state['mode'] !== 'free' || $state['free_used'] < self::UPGRADE_THRESHOLD) {
            return '';
        }

        if ($state['free_left'] > 0) {
            $headline = sprintf(
                /* translators: 1: free episodes left, 2: free episodes in total. */
                _n('%1$d of %2$d free episodes left.', '%1$d of %2$d free episodes left.', $state['free_left'], 'post2podcast'),
                $state['free_left'],
                self::FREE_LIMIT
            );
        } else {
            /* translators: %d: free episodes in total. */
            $headline = sprintf(__('You have used all %d free episodes.', 'post2podcast'), self::FREE_LIMIT);
        }

        $html  = '<div class="post2podcast-upgrade-banner' . ($state['free_left'] > 0 ? '' : ' is-empty') . ' is-' . esc_attr($context) . '">';
        $html .= '<p><strong>' . esc_html($headline) . '</strong> ' . esc_html(self::pro_pitch()) . '</p>';
        $html .= '<p><a class="button button-primary post2podcast-upgrade-cta" href="' . esc_url(self::upgrade_url()) . '">' . esc_html__('Upgrade to Pro', 'post2podcast') . '</a></p>';
        $html .= '</div>';
        return $html;
    }

    /* ------------------------------------------------------------------
     * Screens
     * ------------------------------------------------------------------ */

    private static function current_plugin_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return in_array($page, array('post2podcast', 'post2podcast-analytics', self::WELCOME_SLUG), true) ? $page : '';
    }

    private static function is_plugins_screen() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen && $screen->id === 'plugins';
    }

    public function add_welcome_page() {
        add_submenu_page(
            'post2podcast',
            __('Get started with Post2Podcast', 'post2podcast'),
            __('Get started', 'post2podcast'),
            'manage_options',
            self::WELCOME_SLUG,
            array($this, 'render_welcome_page')
        );
    }

    public function enqueue_assets() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $page = self::current_plugin_page();
        if ($page === '' && !self::is_plugins_screen()) {
            return;
        }

        wp_enqueue_style('post2podcast-admin', POST2PODCAST_PLUGIN_URL . 'assets/css/admin.css', array(), POST2PODCAST_VERSION);
        wp_enqueue_script('post2podcast-notices', POST2PODCAST_PLUGIN_URL . 'assets/js/notices.js', array('jquery'), POST2PODCAST_VERSION, true);
        wp_localize_script('post2podcast-notices', 'post2podcast_notices', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('post2podcast_notices'),
        ));

        if ($page === self::WELCOME_SLUG) {
            wp_enqueue_script('post2podcast-welcome', POST2PODCAST_PLUGIN_URL . 'assets/js/welcome.js', array('jquery'), POST2PODCAST_VERSION, true);
            wp_localize_script('post2podcast-welcome', 'post2podcast_welcome', array(
                'ajax_url'      => admin_url('admin-ajax.php'),
                'nonce'         => wp_create_nonce('post2podcast_nonce'),
                'toggle_nonce'  => wp_create_nonce('post2podcast_welcome'),
                'text_starting' => __('Starting…', 'post2podcast'),
                'text_working'  => __('Creating your episode. This usually takes 1 to 3 minutes; you can keep this page open.', 'post2podcast'),
                'text_elapsed'  => __('Elapsed:', 'post2podcast'),
                'text_done'     => __('Your episode is ready and already on the post.', 'post2podcast'),
                'text_view'     => __('View post', 'post2podcast'),
                'text_failed'   => __('Could not create the episode:', 'post2podcast'),
                'text_retry'    => __('Try again', 'post2podcast'),
                'text_timeout'  => __('This is taking longer than usual. The episode will still be added to the post when it is ready.', 'post2podcast'),
                'text_saved'    => __('Saved', 'post2podcast'),
                'text_error'    => __('Could not save. Please try again.', 'post2podcast'),
            ));
        }
    }

    public function render_welcome_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'post2podcast'));
        }

        $state    = self::get_plan_state();
        $options  = get_option('post2podcast_options');
        $auto_on  = is_array($options) && !empty($options['post2podcast_enable_auto_generation']);
        $can_make = $state['mode'] !== 'free' || $state['free_left'] > 0;
        $feed     = class_exists('Post2Podcast_Feed') ? Post2Podcast_Feed::instance() : null;
        $feed_on  = $feed && Post2Podcast_Feed::is_enabled();

        $posts = get_posts(array(
            'post_type'        => 'post',
            'post_status'      => 'publish',
            'posts_per_page'   => 5,
            'orderby'          => 'date',
            'order'            => 'DESC',
            'suppress_filters' => false,
        ));

        $skip_url = wp_nonce_url(admin_url('admin-post.php?action=post2podcast_skip_welcome'), 'post2podcast_skip_welcome');
        ?>
        <div class="wrap post2podcast-welcome">
            <h1><?php esc_html_e('Welcome to Post2Podcast', 'post2podcast'); ?></h1>
            <p class="post2podcast-welcome-lead"><?php esc_html_e('Turn your posts into a podcast in three steps: listeners get an audio version on your site, and on Spotify and Apple Podcasts.', 'post2podcast'); ?></p>

            <div class="post2podcast-welcome-step">
                <h2><span class="post2podcast-step-number">1</span> <?php esc_html_e('Create your first episode', 'post2podcast'); ?></h2>
                <?php if ($state['mode'] === 'free') : ?>
                    <p class="description">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: free episodes left, 2: free episodes in total. */
                            __('Free plan: %1$d of %2$d free episodes left. Each episode is a two-voice conversation about your post, added above the post content.', 'post2podcast'),
                            $state['free_left'],
                            self::FREE_LIMIT
                        ));
                        ?>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('Each episode is a two-voice conversation about your post, added above the post content.', 'post2podcast'); ?></p>
                <?php endif; ?>

                <?php
                $banner = self::upgrade_banner_html('page', $state);
                if ($banner) {
                    echo wp_kses_post($banner);
                }
                ?>

                <?php if (empty($posts)) : ?>
                    <p><?php esc_html_e('You have no published posts yet. Publish a post, then come back here.', 'post2podcast'); ?></p>
                    <p><a class="button button-primary" href="<?php echo esc_url(admin_url('post-new.php')); ?>"><?php esc_html_e('Write a post', 'post2podcast'); ?></a></p>
                <?php else : ?>
                    <table class="widefat striped post2podcast-welcome-posts">
                        <tbody>
                        <?php foreach ($posts as $post) :
                            $audio  = rtrim((string) get_post_meta($post->ID, '_post2podcast_audio', true), '/');
                            $status = (string) get_post_meta($post->ID, '_post2podcast_generation_status', true);
                            $busy   = !$audio && in_array($status, array('starting', 'processing', 'queued'), true);
                            ?>
                            <tr data-post-id="<?php echo esc_attr($post->ID); ?>" data-permalink="<?php echo esc_url(get_permalink($post)); ?>">
                                <td class="post2podcast-welcome-title">
                                    <strong><?php echo esc_html(get_the_title($post) !== '' ? get_the_title($post) : __('(no title)', 'post2podcast')); ?></strong>
                                    <div class="description"><?php echo esc_html(get_the_date('', $post)); ?></div>
                                </td>
                                <td class="post2podcast-welcome-action">
                                    <?php if ($audio) : ?>
                                        <audio controls preload="none" src="<?php echo esc_url($audio); ?>"></audio>
                                        <a href="<?php echo esc_url(get_permalink($post)); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View post', 'post2podcast'); ?></a>
                                    <?php elseif ($busy) : ?>
                                        <button type="button" class="button post2podcast-create-episode" data-post-id="<?php echo esc_attr($post->ID); ?>" data-resume="1" disabled><?php esc_html_e('Creating…', 'post2podcast'); ?></button>
                                        <div class="post2podcast-welcome-status"></div>
                                    <?php elseif ($can_make) : ?>
                                        <button type="button" class="button button-primary post2podcast-create-episode" data-post-id="<?php echo esc_attr($post->ID); ?>"><?php esc_html_e('Create episode', 'post2podcast'); ?></button>
                                        <div class="post2podcast-welcome-status"></div>
                                    <?php else : ?>
                                        <a class="button post2podcast-upgrade-cta" href="<?php echo esc_url(self::upgrade_url()); ?>"><?php esc_html_e('Upgrade to Pro to create episodes', 'post2podcast'); ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="description"><?php esc_html_e('You can also create an episode from the "Podcast Settings" box when you edit any post.', 'post2podcast'); ?></p>
                <?php endif; ?>
            </div>

            <div class="post2podcast-welcome-step">
                <h2><span class="post2podcast-step-number">2</span> <?php esc_html_e('Do it automatically', 'post2podcast'); ?></h2>
                <label class="post2podcast-welcome-toggle">
                    <span class="post2podcast-switch">
                        <input type="checkbox" id="post2podcast-welcome-auto" <?php checked($auto_on); ?> />
                        <span class="post2podcast-slider round"></span>
                    </span>
                    <span><?php esc_html_e('Create an episode automatically every time I publish a post', 'post2podcast'); ?></span>
                </label>
                <span class="post2podcast-welcome-toggle-status" aria-live="polite"></span>
                <p class="description">
                    <?php
                    if ($state['mode'] === 'free') {
                        esc_html_e('Each automatic episode uses one of your free episodes.', 'post2podcast');
                    } else {
                        esc_html_e('Each automatic episode uses one credit.', 'post2podcast');
                    }
                    ?>
                </p>
            </div>

            <div class="post2podcast-welcome-step">
                <h2><span class="post2podcast-step-number">3</span> <?php esc_html_e('Get on Spotify & Apple Podcasts', 'post2podcast'); ?></h2>
                <p><?php esc_html_e('Your episodes are collected in a podcast feed. Add your cover art and category, then submit the feed URL once to Apple Podcasts and Spotify. New episodes appear there on their own.', 'post2podcast'); ?></p>
                <?php if ($feed_on) : ?>
                    <p><code><?php echo esc_html($feed->get_feed_url()); ?></code></p>
                <?php endif; ?>
                <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=post2podcast#post2podcast-podcast-feed')); ?>"><?php esc_html_e('Set up the podcast feed', 'post2podcast'); ?></a></p>
            </div>

            <p class="post2podcast-welcome-skip"><a href="<?php echo esc_url($skip_url); ?>"><?php esc_html_e('Skip setup', 'post2podcast'); ?></a></p>
        </div>
        <?php
    }

    public function handle_skip_welcome() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'post2podcast'));
        }
        check_admin_referer('post2podcast_skip_welcome');
        update_user_meta(get_current_user_id(), self::META_SETUP_DISMISSED, time());
        wp_safe_redirect(admin_url('admin.php?page=post2podcast'));
        exit;
    }

    /* ------------------------------------------------------------------
     * Notices
     * ------------------------------------------------------------------ */

    public function render_notices() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $page    = self::current_plugin_page();
        $plugins = self::is_plugins_screen();
        if ($page === '' && !$plugins) {
            return;
        }

        $user_id  = get_current_user_id();
        $episodes = self::count_site_episodes();

        // 1. Finish setup: Plugins screen and our own screens, until the first episode exists.
        if ($episodes === 0 && $page !== self::WELCOME_SLUG && !get_user_meta($user_id, self::META_SETUP_DISMISSED, true)) {
            echo '<div class="notice notice-info is-dismissible post2podcast-notice" data-notice="setup">';
            echo '<p><strong>' . esc_html__('Post2Podcast is ready.', 'post2podcast') . '</strong> ';
            echo '<a href="' . esc_url(self::welcome_url()) . '">' . esc_html__('Finish setup: create your first episode →', 'post2podcast') . '</a></p>';
            echo '</div>';
        }

        if ($page === '') {
            return; // Everything below only shows on Post2Podcast's own screens.
        }

        // 2. Upgrade banner (free users with 7+ of 10 free episodes used).
        if ($page !== self::WELCOME_SLUG) {
            $state = self::get_plan_state($user_id);
            if ($state['mode'] === 'free' && $state['free_used'] >= self::UPGRADE_THRESHOLD) {
                // Dismissing hides it until all free episodes are used; then it shows once more.
                $dismissed_at = get_user_meta($user_id, self::META_UPGRADE_DISMISS, true);
                $hidden       = $dismissed_at !== '' && ($state['free_left'] > 0 || (string) $dismissed_at === '0');
                if (!$hidden) {
                    echo '<div class="notice notice-warning is-dismissible post2podcast-notice post2podcast-upgrade-notice" data-notice="upgrade" data-left="' . esc_attr($state['free_left']) . '">';
                    echo wp_kses_post(self::upgrade_banner_html('notice', $state));
                    echo '</div>';
                }
            }
        }

        // 3. Review request after 3 episodes on the site.
        if ($episodes >= self::REVIEW_AFTER) {
            $review = get_user_meta($user_id, self::META_REVIEW, true);
            if ($review !== 'done' && (!is_numeric($review) || time() >= (int) $review)) {
                echo '<div class="notice notice-info is-dismissible post2podcast-notice post2podcast-review-notice" data-notice="review_later">';
                echo '<p>' . esc_html(sprintf(
                    /* translators: %d: number of episodes. */
                    _n('You have created %d episode with Post2Podcast. If it is useful to you, would you leave a short review on WordPress.org? It helps other site owners find the plugin.', 'You have created %d episodes with Post2Podcast. If it is useful to you, would you leave a short review on WordPress.org? It helps other site owners find the plugin.', $episodes, 'post2podcast'),
                    $episodes
                )) . '</p>';
                echo '<p class="post2podcast-review-actions">';
                echo '<a class="button button-primary" data-review-action="review_done" href="https://wordpress.org/support/plugin/post2podcast/reviews/#new-post" target="_blank" rel="noopener noreferrer">' . esc_html__('Leave a review', 'post2podcast') . '</a> ';
                echo '<button type="button" class="button" data-review-action="review_later">' . esc_html__('Maybe later', 'post2podcast') . '</button> ';
                echo '<button type="button" class="button-link" data-review-action="review_done">' . esc_html__('I already did / don\'t ask again', 'post2podcast') . '</button>';
                echo '</p>';
                echo '</div>';
            }
        }
    }

    public function ajax_dismiss_notice() {
        check_ajax_referer('post2podcast_notices', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $notice  = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';
        $user_id = get_current_user_id();

        switch ($notice) {
            case 'setup':
                update_user_meta($user_id, self::META_SETUP_DISMISSED, time());
                break;
            case 'upgrade':
                $state = self::get_plan_state($user_id);
                update_user_meta($user_id, self::META_UPGRADE_DISMISS, (string) $state['free_left']);
                break;
            case 'review_later':
                update_user_meta($user_id, self::META_REVIEW, time() + self::REVIEW_SNOOZE * DAY_IN_SECONDS);
                break;
            case 'review_done':
                update_user_meta($user_id, self::META_REVIEW, 'done');
                break;
            default:
                wp_send_json_error(array('message' => 'Unknown notice'), 400);
        }
        wp_send_json_success();
    }

    public function ajax_toggle_auto_generation() {
        check_ajax_referer('post2podcast_welcome', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $enabled = !empty($_POST['enabled']) && 'false' !== $_POST['enabled'] && '0' !== $_POST['enabled'];
        $options = get_option('post2podcast_options', array());
        if (!is_array($options)) {
            $options = array();
        }
        $options['post2podcast_enable_auto_generation'] = $enabled ? 1 : 0;
        // A programmatic update (no settings-form marker) is merged as-is by validate_options().
        update_option('post2podcast_options', $options);
        $saved = get_option('post2podcast_options', array());
        wp_send_json_success(array('enabled' => !empty($saved['post2podcast_enable_auto_generation'])));
    }
}
