<?php
/**
 * The core plugin class.
 */
class Post2Podcast {
    protected $admin;
    protected $api;
    protected $analytics;
    protected $feed;
    protected $onboarding;
    protected $plugin_name;
    protected $version;

    public function __construct() {
        $this->plugin_name = 'post2podcast';
        $this->version = '1.6.0';
        
        $this->load_dependencies();
        // $this->set_locale(); // Removed as load_plugin_textdomain is no longer needed for WP.org plugins >= 4.6
        $this->define_admin_hooks();
    }

    private function load_dependencies() {
        $this->admin = new Post2Podcast_Admin($this->plugin_name, $this->version);
        $this->api = new Post2Podcast_API();
        $this->analytics = new Post2Podcast_Analytics($this->plugin_name, $this->version);
        $this->feed = Post2Podcast_Feed::instance();
        $this->onboarding = Post2Podcast_Onboarding::instance();
    }

    // Removed set_locale() and load_plugin_textdomain() methods

    private function define_admin_hooks() {
        $this->admin->init();
        $this->analytics->init();
        $this->feed->init();
        if (is_admin()) {
            $this->onboarding->init();
        }
        
        add_filter('the_content', array($this, 'add_audio_player_to_content'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_public_styles'));
    }
    
    public function enqueue_public_styles() {
        wp_enqueue_style(
            'post2podcast-public',
            plugin_dir_url(dirname(__FILE__)) . 'assets/css/public.css',
            array(),
            $this->version
        );
        wp_enqueue_style('waveform-player-css', 'https://unpkg.com/@arraypress/waveform-player/dist/waveform-player.css', array(), null);
        wp_enqueue_script('waveform-player-js', 'https://unpkg.com/@arraypress/waveform-player/dist/waveform-player.min.js', array(), null, true);

        // Enqueue analytics tracking script unless disabled
        $options = get_option('post2podcast_options');
        if (empty($options['disable_analytics'])) {
            wp_enqueue_script(
                'post2podcast-analytics-tracker',
                plugin_dir_url(dirname(__FILE__)) . 'assets/js/analytics-tracker.js',
                array(),
                $this->version,
                true
            );
            wp_localize_script('post2podcast-analytics-tracker', 'post2podcast_analytics', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('post2podcast_analytics_nonce'),
            ));
        }
    }
    
    public function add_audio_player_to_content($content) {
        $options = get_option('post2podcast_options');
        $enable_for_pages = isset($options['enable_for_pages']) && $options['enable_for_pages'];

        if (!is_singular('post') && !($enable_for_pages && is_singular('page'))) {
            return $content;
        }
        $post_id = get_the_ID();
        $audio_url = get_post_meta($post_id, '_post2podcast_audio', true);
        if (empty($audio_url)) {
            return $content;
        }
        $audio_url = rtrim($audio_url, '/');
        $post_title = get_the_title($post_id);
        
        // Build the player wrapper with post-id for analytics tracking
        $audio_player = '<div class="post2podcast-player-wrapper" data-post-id="' . esc_attr($post_id) . '" data-audio-url="' . esc_url($audio_url) . '">';
        
        // The Waveform Player
        $audio_player .= '<div data-waveform-player data-url="' . esc_url($audio_url) . '" data-title="' . esc_attr($post_title) . '"></div>';
        
        // Custom Controls (Speed & Download)
        $audio_player .= '<div class="post2podcast-custom-controls">';
        
        // Speed Button
        $audio_player .= '<button type="button" onclick="post2podcastToggleSpeed(this)" data-rate="1" class="post2podcast-speed-btn">';
        $audio_player .= '<svg class="post2podcast-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 4 15 12 5 20 5 4"></polygon><line x1="19" y1="5" x2="19" y2="19"></line></svg>';
        $audio_player .= '<span class="speed-label">1x Speed</span>';
        $audio_player .= '</button>';
        
        // Download Button (Conditional)
        $options = get_option('post2podcast_options');
        if (isset($options['enable_download']) && $options['enable_download']) {
            $audio_player .= '<a href="' . esc_url($audio_url) . '" download class="post2podcast-download-btn">';
            $audio_player .= '<svg class="post2podcast-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>';
            $audio_player .= 'Download mp3</a>';
        }
        
        $audio_player .= '</div>'; // End controls

        // Optional collapsible transcript (Settings > Player Settings).
        if (!empty($options['show_transcript'])) {
            $transcript = get_post_meta($post_id, '_post2podcast_transcript', true);
            if (is_string($transcript) && trim($transcript) !== '' && class_exists('Post2Podcast_Feed')) {
                $audio_player .= '<details class="post2podcast-transcript">';
                $audio_player .= '<summary>' . esc_html__('Transcript', 'post2podcast') . '</summary>';
                $audio_player .= '<div class="post2podcast-transcript-body">' . wp_kses_post(Post2Podcast_Feed::transcript_html($transcript)) . '</div>';
                $audio_player .= '</details>';
            }
        }
        
        // JavaScript for Speed Toggle
        $audio_player .= '<script>
        if (typeof window.post2podcastToggleSpeed !== "function") {
            window.post2podcastToggleSpeed = function(btn) {
                const wrapper = btn.closest(".post2podcast-player-wrapper");
                const playerEl = wrapper.querySelector("[data-waveform-player]");
                if (!playerEl || !window.WaveformPlayer) return;
                
                const instance = window.WaveformPlayer.getInstance(playerEl);
                if (!instance) return;
                
                let currentRate = parseFloat(btn.getAttribute("data-rate"));
                let newRate;
                if (currentRate === 1) {
                    newRate = 1.5;
                } else if (currentRate === 1.5) {
                    newRate = 2;
                } else {
                    newRate = 1;
                }
                
                instance.setPlaybackRate(newRate);
                btn.setAttribute("data-rate", newRate);
                btn.querySelector(".speed-label").innerText = newRate + "x Speed";
                
                if (newRate > 1) {
                    btn.classList.add("speed-active");
                } else {
                    btn.classList.remove("speed-active");
                }
            };
        }
        </script>';
        
        $audio_player .= '</div>'; // End wrapper
        
        return $audio_player . $content;
    }

    public function run() {
        add_action('rest_api_init', array($this, 'register_rest_routes'));
    }

    public function register_rest_routes() {
        register_rest_route('post2podcast/v1', '/update-subscription', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_update_subscription'),
            'permission_callback' => array($this, 'update_subscription_permissions_check'),
        ));
        register_rest_route('p2p/v1', '/update-subscription', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_update_subscription'),
            'permission_callback' => array($this, 'update_subscription_permissions_check'),
        ));
    }

    public function update_subscription_permissions_check($request) {
        return true;
    }

    public function handle_update_subscription($request) {
        $params = $request->get_json_params();
        $user_id = isset($params['user_id']) ? intval($params['user_id']) : 0;
        $stripe_customer_id = isset($params['stripe_customer_id']) ? sanitize_text_field($params['stripe_customer_id']) : null;
        $stripe_subscription_id = isset($params['stripe_subscription_id']) ? sanitize_text_field($params['stripe_subscription_id']) : null;
        $subscription_status = isset($params['subscription_status']) ? sanitize_text_field($params['subscription_status']) : null;
        $credits_to_add = isset($params['credits_to_add']) ? intval($params['credits_to_add']) : 300;
        $current_period_end = isset($params['current_period_end']) ? intval($params['current_period_end']) : null;

        if (!$user_id) {
            $user_id = 1;
        }

        if (!$subscription_status) {
            $subscription_status = 'active';
        }

        if ($stripe_customer_id) {
            update_user_meta($user_id, '_post2podcast_stripe_customer_id', $stripe_customer_id);
        }
        if ($stripe_subscription_id) {
            update_user_meta($user_id, '_post2podcast_subscription_id', $stripe_subscription_id);
            update_user_meta($user_id, '_post2podcast_stripe_subscription_id', $stripe_subscription_id);
        }
        update_user_meta($user_id, '_post2podcast_subscription_status', $subscription_status);

        if ($subscription_status === 'active' || $subscription_status === 'lifetime' || $subscription_status === 'trialing') {
            update_user_meta($user_id, '_post2podcast_credits_remaining', $credits_to_add > 0 ? $credits_to_add : 300);
            if ($current_period_end) {
                update_user_meta($user_id, '_post2podcast_current_period_end', $current_period_end);
            }
            delete_user_meta($user_id, '_post2podcast_free_credits_used');
        } elseif (in_array($subscription_status, array('canceled', 'deleted', 'inactive'), true)) {
            update_user_meta($user_id, '_post2podcast_credits_remaining', 0);
            delete_user_meta($user_id, '_post2podcast_current_period_end');
        }
        return new WP_REST_Response(array('success' => true, 'message' => 'Subscription updated for user ' . $user_id), 200);
    }

    /**
     * Sanitizes and cleans WordPress post content before sending to the Post2Podcast API.
     * Strips shortcodes, Gutenberg block comments, HTML comments, and bracketed syntax.
     *
     * @param string $content Raw post content
     * @return string Sanitized content ready for podcast generation
     */
    public static function clean_post_content_for_podcast($content) {
        if (empty($content) || !is_string($content)) {
            return '';
        }

        // 1. Remove non-text media/script tags and their contents. Note: we deliberately
        //    do NOT strip <figure> because it commonly wraps <figcaption> text that is part
        //    of the readable post (e.g. pullquotes, captioned images).
        $content = preg_replace('/<(script|style|noscript|svg|iframe|video|audio|canvas|map|object|embed)\b[^>]*>.*?<\/\1>/si', '', $content);

        // 2. If WordPress strip_shortcodes is available, strip all registered shortcodes
        if (function_exists('strip_shortcodes')) {
            $content = strip_shortcodes($content);
        }

        // 3. Remove WordPress Gutenberg block comments (<!-- wp:... --> and <!-- /wp:... -->)
        $content = preg_replace('/<!--\s*\/?wp:[^>]*?-->/s', '', $content);

        // 4. Remove all standard HTML comments (<!-- ... -->)
        $content = preg_replace('/<!--.*?-->/s', '', $content);

        // 5. Remove common non-content/media/separator enclosing shortcodes and their inner contents
        $media_and_separator_tags = 'embed|video|audio|caption|wp_caption|gallery|playlist|section[_\-]separator|separator|divider|spacer|contact\-form\-7|wpforms|gravityform';
        $content = preg_replace('/\[(' . $media_and_separator_tags . ')\b(?:[^"\'\]]+|"[^"]*"|\'[^\']*\')*\].*?\[\/\1\]/si', '', $content);

        // 6. Remove all remaining shortcode tags (opening, closing, self-closing) while preserving inner text
        $content = preg_replace('/\[\/?[a-zA-Z0-9_\-.:]+(?:[^"\'\]]+|"[^"]*"|\'[^\']*\')*\]/s', '', $content);

        // 7. Safeguard: Remove any leftover bracketed shortcode-like patterns
        $content = preg_replace('/\[\/?(?:separator|section[_\-]separator|divider|spacer|block|embed|caption|gallery|audio|video|wpforms|contact\-form\-7|elementor|vc_[a-zA-Z0-9_]+|fusion_[a-zA-Z0-9_]+)[^\]]*\]/si', '', $content);

        return trim($content);
    }
}
