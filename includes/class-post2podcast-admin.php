<?php
/**
 * The admin-specific functionality of the plugin.
 */
class Post2Podcast_Admin {
    private $is_whitelisted = null;
    private $plugin_name;
    private $version;

    public function init() {
        add_action('admin_init', array($this, 'sync_subscriptions_on_load'));
        add_action('admin_notices', array($this, 'show_stripe_checkout_status_notice'));
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_box_data'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_post2podcast_download_transcript', array($this, 'download_transcript_ajax'));
        add_action('wp_ajax_post2podcast_restore_version', array($this, 'restore_version_ajax'));
        add_action('wp_ajax_post2podcast_preview_voice', array($this, 'preview_voice_ajax'));
        add_action('wp_ajax_post2podcast_validate_keys', array($this, 'validate_api_keys'));
        add_action('wp_ajax_post2podcast_get_audio_url', array($this, 'get_audio_url'));
        add_action('wp_ajax_post2podcast_bulk_delete_audio', array($this, 'bulk_delete_audio'));
        add_action('wp_ajax_post2podcast_delete_podcast_audio', array($this, 'delete_podcast_audio'));
        add_action('wp_ajax_post2podcast_detect_language', array($this, 'detect_language'));
        add_action('wp_ajax_post2podcast_get_credit_info', array($this, 'get_credit_info'));
        add_action('wp_ajax_post2podcast_bulk_start_generation', array($this, 'bulk_start_generation'));
        add_action('wp_ajax_post2podcast_bulk_get_status', array($this, 'bulk_get_status'));
    }

    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }
    
    /**
     * Validate API keys via AJAX
     */
    public function validate_api_keys() {
        check_ajax_referer('post2podcast_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        // Parse the form data
        $raw_form_data = isset($_POST['form_data']) ? sanitize_text_field(wp_unslash($_POST['form_data'])) : '';
        parse_str($raw_form_data, $form_data);
        $options = isset($form_data['post2podcast_options']) ? $form_data['post2podcast_options'] : array();
        
        $openai_key = !empty($options['openai_api_key']) ? sanitize_text_field($options['openai_api_key']) : '';
        $api_base_url = !empty($options['api_base_url']) ? sanitize_text_field($options['api_base_url']) : '';
        
        $errors = array();
        
        // Validate API key format (for Ollama or OpenAI compatibility)
        // Accept 'ollama' as a special value for Ollama-only mode, or standard API keys
        if (empty($openai_key)) {
            $errors[] = 'API key is required';
        } elseif ($openai_key !== 'ollama' && !preg_match('/^(sk-|kok_)[a-zA-Z0-9]{20,}$/', $openai_key)) {
            $errors[] = 'Invalid API key format (use "ollama" for Ollama-only, or a valid API key)';
        }
        
        // Validate API Base URL
        if (empty($api_base_url)) {
            $errors[] = 'API Base URL is required';
        } elseif (!filter_var($api_base_url, FILTER_VALIDATE_URL)) {
            $errors[] = 'Invalid API Base URL format';
        }
        
        if (!empty($errors)) {
            wp_send_json_error(array(
                'message' => implode('<br>', $errors)
            ));
        }
        
        // If we got here, validation passed
        wp_send_json_success(array(
            'message' => 'API keys validated successfully!'
        ));
    }

    public function add_settings_page() {
        // add_options_page(
        //     __('Post2Podcast Settings', 'post2podcast'),
        //     __('Post2Podcast', 'post2podcast'),
        //     'manage_options',
        //     'post2podcast',
        //     array($this, 'render_settings_page')
        // );
        add_menu_page(
            __('Post2Podcast Settings', 'post2podcast'), // Page title
            __('Post-to-Podcast', 'post2podcast'),    // Menu title
            'manage_options',                         // Capability
            'post2podcast',                           // Menu slug
            array($this, 'render_settings_page'),     // Function
            'dashicons-microphone',                   // Icon URL (can be a dashicon class)
            26                                        // Position (optional, just below Posts)
        );

        add_submenu_page(
            'post2podcast',
            __('Settings', 'post2podcast'),
            __('Settings', 'post2podcast'),
            'manage_options',
            'post2podcast',
            array($this, 'render_settings_page')
        );

        add_submenu_page(
            'post2podcast',
            __('Podcast Analytics', 'post2podcast'),
            __('Analytics', 'post2podcast'),
            'manage_options',
            'post2podcast-analytics',
            array($this, 'render_analytics_page')
        );
    }

    public function render_analytics_page() {
        $analytics = new Post2Podcast_Analytics($this->plugin_name, $this->version);
        $analytics->render_analytics_page();
    }

    public function get_supported_languages() {
        return array(
            'en' => 'English',
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese',
            'nl' => 'Dutch',
            'ru' => 'Russian',
            'ja' => 'Japanese',
            'zh' => 'Chinese',
            'ar' => 'Arabic',
            'hi' => 'Hindi'
        );
    }
    
    

    public function self_hosted_callback() {
        $api = new Post2Podcast_API();
        $is_whitelisted = $api->check_whitelist_status(site_url());
        
        if ($is_whitelisted) {
            echo '<div class="notice notice-success inline" style="margin: 0 0 10px 0;"><p>' . esc_html__('This website is WHITELISTED. All generation features are automatically unlocked.', 'post2podcast') . '</p></div>';
            echo '<input type="hidden" name="post2podcast_options[self_hosted_enabled]" value="1" />';
            echo '<input type="hidden" name="post2podcast_options[api_base_url]" value="https://post2podcast.fly.dev" />';
            echo '<input type="hidden" name="post2podcast_options[openai_api_key]" value="ollama" />';
        } else {
            echo '<p>' . esc_html__('This website is using the standard Post2Podcast service. Subscribe to unlock more features.', 'post2podcast') . '</p>';
            echo '<p><a href="https://post2podcast.com" target="_blank" class="button button-secondary">' . esc_html__('Check Subscription Plans', 'post2podcast') . '</a></p>';
        }
    }

public function api_base_url_callback() {
        // Hidden field handled in self_hosted_callback for whitelisted users
        $options = get_option('post2podcast_options');
        $api = new Post2Podcast_API();
        if ($api->check_whitelist_status(site_url())) {
            return;
        }
        $value = isset($options['api_base_url']) ? $options['api_base_url'] : '';
        echo "<input id='api_base_url' name='post2podcast_options[api_base_url]' type='text' value='" . esc_attr($value) . "' class='regular-text' placeholder='https://your-server.fly.dev' />";
    }

    public function register_settings() {
        register_setting('post2podcast_options', 'post2podcast_options', array($this, 'validate_options'));

        // One-time cleanup of the old 'text_model' setting.
        $options = get_option('post2podcast_options');
        if (isset($options['text_model'])) {
            unset($options['text_model']);
            update_option('post2podcast_options', $options);
        }

        // Section for Subscription and Credits (Moved to top)
        add_settings_section(
            'post2podcast_subscription_credits',
            __('Subscription & Credits', 'post2podcast'),
            array($this, 'subscription_credits_section_text'),
            'post2podcast'
        );

        add_settings_field(
            'post2podcast_credits_info',
            __('Choose Your Option', 'post2podcast'),
            array($this, 'credits_info_callback'),
            'post2podcast',
            'post2podcast_subscription_credits'
        );


        // Podcast feed for Apple Podcasts & Spotify, right below the plans.
        if (class_exists('Post2Podcast_Feed')) {
            Post2Podcast_Feed::instance()->register_settings();
        }

        // The former "Authentication" section (WordPress Application Password) is
        // no longer shown: the plugin never sends that password anywhere. Episodes
        // come back from the service and are saved locally, so no setup is needed.
        // Stored values are kept untouched by validate_options().

        // Section for ElevenLabs (PRO or Self-Hosted)
        add_settings_section(
            'post2podcast_elevenlabs',
            __('ElevenLabs Integration', 'post2podcast'),
            array($this, 'elevenlabs_section_text'),
            'post2podcast'
        );

        add_settings_field(
            'elevenlabs_enabled',
            __('Enable ElevenLabs', 'post2podcast'),
            array($this, 'elevenlabs_enabled_callback'),
            'post2podcast',
            'post2podcast_elevenlabs'
        );

        add_settings_field(
            'elevenlabs_api_key',
            __('ElevenLabs API Key', 'post2podcast'),
            array($this, 'elevenlabs_api_key_callback'),
            'post2podcast',
            'post2podcast_elevenlabs',
            array('class' => 'elevenlabs-dependent-field') // To target via JS
        );

        // Section for Bulk Generation
        add_settings_section(
            'post2podcast_bulk_generation_section',
            __('Bulk Generation', 'post2podcast'),
            array($this, 'bulk_generation_section_text'),
            'post2podcast'
        );

        add_settings_field(
            'post2podcast_enable_auto_generation',
            __('Enable Automatic Generation for Future Posts', 'post2podcast'),
            array($this, 'enable_auto_generation_callback'),
            'post2podcast',
            'post2podcast_bulk_generation_section'
        );

        add_settings_field(
            'post2podcast_enable_bulk_generation',
            __('Enable Bulk Generation', 'post2podcast'),
            array($this, 'enable_bulk_generation_callback'),
            'post2podcast',
            'post2podcast_bulk_generation_section'
        );

        add_settings_field(
            'post2podcast_bulk_generation_ui',
            '',
            array($this, 'bulk_generation_ui_callback'),
            'post2podcast',
            'post2podcast_bulk_generation_section'
        );

        // Section for Player Settings
        add_settings_section(
            'post2podcast_player_settings',
            __('Player Settings', 'post2podcast'),
            array($this, 'player_settings_section_text'),
            'post2podcast'
        );

        add_settings_field(
            'post2podcast_enable_download',
            __('Enable MP3 Download Button', 'post2podcast'),
            array($this, 'enable_download_callback'),
            'post2podcast',
            'post2podcast_player_settings'
        );

        add_settings_field(
            'post2podcast_show_transcript',
            __('Show Transcript Under the Player', 'post2podcast'),
            array($this, 'show_transcript_callback'),
            'post2podcast',
            'post2podcast_player_settings'
        );

        add_settings_field(
            'post2podcast_episode_schema',
            __('Episode Structured Data (SEO)', 'post2podcast'),
            array($this, 'episode_schema_callback'),
            'post2podcast',
            'post2podcast_player_settings'
        );

        // Section for General Features
        add_settings_section(
            'post2podcast_general_features',
            __('General Features', 'post2podcast'),
            array($this, 'general_features_section_text'),
            'post2podcast'
        );

        add_settings_field(
            'post2podcast_enable_for_pages',
            __('Enable Pages-to-Podcast', 'post2podcast'),
            array($this, 'enable_for_pages_callback'),
            'post2podcast',
            'post2podcast_general_features'
        );

        add_settings_field(
            'post2podcast_enable_analytics',
            __('Podcast Analytics Tracking', 'post2podcast'),
            array($this, 'enable_analytics_callback'),
            'post2podcast',
            'post2podcast_general_features'
        );



        // Check if the site is whitelisted and store it for later use on the page.
        $api = new Post2Podcast_API();
        $this->is_whitelisted = $api->check_whitelist_status(site_url());

        // If the site is not whitelisted but self-hosted is enabled, disable it.
        $options = get_option('post2podcast_options');
        if (!$this->is_whitelisted && isset($options['self_hosted_enabled']) && $options['self_hosted_enabled']) {
            $options['self_hosted_enabled'] = 0;
            update_option('post2podcast_options', $options);
        }

        if ($this->is_whitelisted) {
            // Section for Self-Hosted Settings (conditionally displayed for whitelisted sites only)
            add_settings_section(
                'post2podcast_self_hosted',
                __('Self-Hosted Server Configuration', 'post2podcast'),
                array($this, 'self_hosted_section_text'),
                'post2podcast'
            );

            add_settings_field(
                'self_hosted_enabled',
                __('Use Self-Hosted Server', 'post2podcast'),
                array($this, 'self_hosted_callback'),
                'post2podcast',
                'post2podcast_self_hosted'
            );

            add_settings_field(
                'api_base_url',
                __('API Base URL', 'post2podcast'),
                array($this, 'api_base_url_callback'),
                'post2podcast',
                'post2podcast_self_hosted'
            );

            add_settings_field(
                'openai_api_key',
                __('API Key (Ollama/Kokoro)', 'post2podcast'),
                array($this, 'openai_api_key_callback'),
                'post2podcast',
                'post2podcast_self_hosted'
            );

            // add_settings_field(
            //     'text_model',
            //     __('Ollama Model Name', 'post2podcast'),
            //     array($this, 'text_model_callback'),
            //     'post2podcast',
            //     'post2podcast_self_hosted'
            // );

            add_settings_section(
                'post2podcast_instructions',
                __('How to Get API Keys & Setup Self-Hosted Server', 'post2podcast'),
                array($this, 'instructions_section_text'),
                'post2podcast'
            );
        }
    }

    public function bulk_generate_section_text() {
        echo '<p>' . esc_html__('Generate podcast audio for all published posts that do not currently have one. This process runs in the background.', 'post2podcast') . '</p>';
    }

    public function bulk_generate_field_callback() {
        $bulk_status = get_option('post2podcast_bulk_status', array(
            'running' => false,
            'total_posts' => 0,
            'processed_count' => 0,
            'last_processed_id' => 0,
            'last_processed_title' => '',
            'errors' => 0,
            'error_messages' => array()
        ));

        echo '<div id="bulk-generate-status-area">';
        if ($bulk_status['running']) {
            echo '<p><strong>' . esc_html__('Bulk generation in progress...', 'post2podcast') . '</strong></p>';
        }
        // translators: %1$d: Number of posts processed, %2$d: Total number of posts.
        echo '<p>' . sprintf(esc_html__('Processed: %1$d / %2$d posts.', 'post2podcast'), (int) $bulk_status['processed_count'], (int) $bulk_status['total_posts']) . '</p>';
        if (!empty($bulk_status['last_processed_title'])) {
            // translators: %s: Title of the last processed post.
            echo '<p>' . sprintf(esc_html__('Last processed: %s', 'post2podcast'), esc_html($bulk_status['last_processed_title'])) . '</p>';
        }
        if ($bulk_status['errors'] > 0) {
            // translators: %d: Number of errors encountered.
            echo '<p class="post2podcast-error-text">' . sprintf(esc_html__('Errors encountered: %d', 'post2podcast'), (int) $bulk_status['errors']) . '</p>';
        }
        echo '</div>';

        echo '<p><button type="button" id="post2podcast_start_bulk_generate" class="button button-secondary" ' . ($bulk_status['running'] ? 'disabled' : '') . '>' . esc_html__('Start Bulk Generation for Published Posts', 'post2podcast') . '</button> <span class="spinner" id="post2podcast_bulk_spinner" style="display:none; float:none; vertical-align: middle;"></span></p>';
        echo '<p class="description">' . esc_html__('This will queue all published posts without existing audio for generation. It may take a long time depending on the number of posts.', 'post2podcast') . '</p>';

        // RSS-To-Post Generator Plugin Promotional Banner
        ?>
        <div class="post2podcast-promo-banner">
            <div class="promo-banner-header">
                <svg class="promo-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 11a9 9 0 0 1 9 9"></path>
                    <path d="M4 4a16 16 0 0 1 16 16"></path>
                    <circle cx="5" cy="19" r="1"></circle>
                </svg>
                <h3><?php esc_html_e('Want to Put Your Content Creation on Autopilot?', 'post2podcast'); ?></h3>
            </div>
            <div class="promo-banner-content">
                <p class="promo-description">
                    <?php esc_html_e('Automatically import and publish articles from any RSS feed with our RSS-To-Post Generator plugin. Set it once and let fresh content flow into your site!', 'post2podcast'); ?>
                </p>
                <ul class="promo-features">
                    <li>
                        <svg class="check-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Auto-import posts from unlimited RSS feeds', 'post2podcast'); ?>
                    </li>
                    <li>
                        <svg class="check-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Schedule automatic imports (hourly, daily, weekly)', 'post2podcast'); ?>
                    </li>
                    <li>
                        <svg class="check-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Customize post format, categories & tags', 'post2podcast'); ?>
                    </li>
                    <li>
                        <svg class="check-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Works perfectly with Post2Podcast!', 'post2podcast'); ?>
                    </li>
                </ul>
                <div class="promo-cta">
                    <a href="https://wordpress.org/plugins/rss-to-post-generator/" target="_blank" rel="noopener noreferrer" class="button button-primary promo-button">
                        <svg class="external-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                            <polyline points="15 3 21 3 21 9"></polyline>
                            <line x1="10" y1="14" x2="21" y2="3"></line>
                        </svg>
                        <?php esc_html_e('Get RSS-To-Post Generator - FREE', 'post2podcast'); ?>
                    </a>
                    <span class="promo-rating">
                        <span class="stars">★★★★★</span>
                        <span class="rating-text"><?php esc_html_e('Free & Open Source', 'post2podcast'); ?></span>
                    </span>
                </div>
            </div>
        </div>
        <?php
    }

    // Removed webhook_settings_section_text()
    // Removed webhook_secret_callback()

    public function subscription_credits_section_text() {
        echo '<p>' . esc_html__('Choose how you want to use Post2Podcast. You have two options: use our free hosted service with limited generations, or upgrade to PRO for monthly credits.', 'post2podcast') . '</p>';
    }

    public function credits_info_callback() {
        $user_id = get_current_user_id();
        $credits_remaining = get_user_meta($user_id, '_post2podcast_credits_remaining', true);
        $subscription_status = get_user_meta($user_id, '_post2podcast_subscription_status', true);
        if (empty($subscription_status)) {
            $subscription_status = 'free';
            update_user_meta($user_id, '_post2podcast_subscription_status', 'free');
            update_user_meta($user_id, '_post2podcast_credits_remaining', 10);
        }
        $free_credits_used = get_user_meta($user_id, '_post2podcast_free_credits_used', true);
        $current_period_end_ts = get_user_meta($user_id, '_post2podcast_current_period_end', true);

        $options = get_option('post2podcast_options');

        // Check if self-hosted is configured (for whitelisted sites)
        $self_hosted_api_key = isset($options['openai_api_key']) ? $options['openai_api_key'] : '';
        $self_hosted_server_url = isset($options['api_base_url']) ? $options['api_base_url'] : '';
        $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
        $is_self_hosted_configured = $this->is_whitelisted && $self_hosted_enabled && !empty($self_hosted_api_key) && !empty($self_hosted_server_url);

        // Display tier options in a clear layout
        echo '<div id="post2podcast-plans" class="post2podcast-options-container" style="display: flex; gap: 20px; flex-wrap: wrap; margin: 20px 0;">';

        // Option 1: Free Hosted Service
        $free_credits_available = 10 - intval($free_credits_used);
        $credits_display = $free_credits_available > 0 ? $free_credits_available : 0;
        $free_credits_percentage = ($credits_display / 10) * 100;
        $is_current_free = !$is_self_hosted_configured && (($subscription_status !== 'active') || (!$current_period_end_ts) || (time() > $current_period_end_ts));
        
        echo '<div class="post2podcast-tier-card post2podcast-free-tier-status" style="flex: 1; min-width: 280px; ' . ($is_current_free ? 'border: 2px solid #667eea;' : '') . '">';
        echo '<div class="post2podcast-tier-header">';
        echo '<div class="post2podcast-tier-badge">' . esc_html__('FREE', 'post2podcast') . '</div>';
        if ($is_current_free) {
            echo '<div style="margin-left: auto; background: #667eea; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600;">' . esc_html__('CURRENT', 'post2podcast') . '</div>';
        }
        echo '</div>';
        
        echo '<div class="post2podcast-tier-content">';
        echo '<div class="post2podcast-credits-display">';
        echo '<div class="post2podcast-credits-count" style="color: #718096;">' . esc_html($credits_display) . '<span style="font-size: 0.6em; opacity: 0.7;">/10</span></div>';
        echo '<span class="post2podcast-credits-label">' . esc_html__('Free Generations Remaining', 'post2podcast') . '</span>';
        echo '</div>';
        
        echo '<div class="post2podcast-credits-meter">';
        echo '<div class="post2podcast-credits-progress" style="width: ' . esc_attr($free_credits_percentage) . '%;"></div>';
        echo '</div>';
        
        echo '<ul class="post2podcast-tier-features">';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('10 free generations', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('All voices, the player and the podcast feed', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('Multi language support', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('Standard support', 'post2podcast') . '</li>';
        echo '</ul>';
        echo '</div>';
        echo '</div>';

        // Option 2: PRO Hosted Service
        $is_current_pro = !$is_self_hosted_configured && $subscription_status === 'active' && $current_period_end_ts && time() < $current_period_end_ts;
        
        echo '<div class="post2podcast-tier-card post2podcast-pro-tier-status" style="flex: 1; min-width: 280px; ' . ($is_current_pro ? 'border: 2px solid #667eea;' : '') . '">';
        echo '<div class="post2podcast-tier-header">';
        echo '<div class="post2podcast-tier-badge">' . esc_html__('PRO', 'post2podcast') . '</div>';
        if ($is_current_pro) {
            echo '<div style="margin-left: auto; background: #667eea; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600;">' . esc_html__('CURRENT', 'post2podcast') . '</div>';
        }
        echo '</div>';
        
        echo '<div class="post2podcast-tier-content">';
        if ($is_current_pro) {
            echo '<div class="post2podcast-credits-display">';
            echo '<div class="post2podcast-credits-count">' . esc_html(intval($credits_remaining)) . '<span style="font-size: 0.6em; opacity: 0.7;">/300</span></div>';
            echo '<span class="post2podcast-credits-label">' . esc_html__('Credits Remaining', 'post2podcast') . '</span>';
            echo '</div>';
            
            $credits_percentage = min(100, max(0, (intval($credits_remaining) / 300) * 100));
            echo '<div class="post2podcast-credits-meter">';
            echo '<div class="post2podcast-credits-progress" style="width: ' . esc_attr($credits_percentage) . '%;"></div>';
            echo '</div>';
        } else {
            echo '<div class="post2podcast-credits-display">';
            echo '<div class="post2podcast-credits-count">300</div>';
            echo '<span class="post2podcast-credits-label">' . esc_html__('Credits Per Month', 'post2podcast') . '</span>';
            echo '</div>';
        }
        
        echo '<ul class="post2podcast-tier-features">';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('300 credits per month', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('ElevenLabs voices with your own key', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('Multi language support', 'post2podcast') . '</li>';
        echo '<li class="post2podcast-tier-feature">' . esc_html__('Priority support', 'post2podcast') . '</li>';
        echo '</ul>';
        
        echo '<div class="post2podcast-tier-actions">';
        if ($is_current_pro) {
            $stripe_customer_portal_link_option = get_option('post2podcast_stripe_customer_portal_link', '');
            if ($stripe_customer_portal_link_option) {
                echo '<a href="' . esc_url($stripe_customer_portal_link_option) . '" class="post2podcast-button post2podcast-button-secondary" target="_blank">' . 
                     '<span class="dashicons dashicons-update"></span> ' . 
                     esc_html__('Manage Subscription', 'post2podcast') . 
                     '</a>';
            }
            
            if ($current_period_end_ts) {
                echo '<div style="font-size: 13px; color: #6c757d; margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 6px;">';
                echo '<div style="font-weight: 500; margin-bottom: 3px;">' . esc_html__('Next Billing Date', 'post2podcast') . '</div>';
                echo esc_html(date_i18n(get_option('date_format'), $current_period_end_ts));
                echo '</div>';
            }
        } else {
            echo '<button type="button" class="post2podcast-button post2podcast-button-primary" id="post2podcast-subscribe-button">';
            echo '<span class="dashicons dashicons-arrow-up-alt"></span> ';
            echo esc_html__('Upgrade to PRO', 'post2podcast');
            echo '</button>';
            echo '<span class="spinner post2podcast-subscribe-spinner" id="post2podcast-subscribe-spinner" style="margin-top: 0; float: none; vertical-align: middle;"></span>';
            echo '<div id="post2podcast-subscribe-message" style="margin-top: 10px;"></div>';
        }
        echo '</div>';
        echo '</div>';
        echo '</div>';

        // Option 3: Self-Hosted (only for whitelisted sites)
        if ($this->is_whitelisted) {
            echo '<div class="post2podcast-tier-card post2podcast-selfhosted-tier-status" style="flex: 1; min-width: 280px; ' . ($is_self_hosted_configured ? 'border: 2px solid #48bb78;' : '') . '">';
            echo '<div class="post2podcast-tier-header">';
            echo '<div class="post2podcast-tier-badge" style="background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);">' . esc_html__('SELF-HOSTED', 'post2podcast') . '</div>';
            if ($is_self_hosted_configured) {
                echo '<div style="margin-left: auto; background: #48bb78; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600;">' . esc_html__('ENABLED', 'post2podcast') . '</div>';
            }
            echo '</div>';

            echo '<div class="post2podcast-tier-content">';
            echo '<div class="post2podcast-credits-display">';
            echo '<div class="post2podcast-credits-count" style="font-size: 2em;">∞</div>';
            echo '<span class="post2podcast-credits-label">' . esc_html__('Unlimited Generations', 'post2podcast') . '</span>';
            echo '</div>';

            echo '<ul class="post2podcast-tier-features">';
            echo '<li class="post2podcast-tier-feature">' . esc_html__('Use your own Ollama + Kokoro servers', 'post2podcast') . '</li>';
            echo '<li class="post2podcast-tier-feature">' . esc_html__('Custom server configuration', 'post2podcast') . '</li>';
            echo '<li class="post2podcast-tier-feature">' . esc_html__('Full data control & privacy', 'post2podcast') . '</li>';
            echo '</ul>';

            echo '<div class="post2podcast-tier-actions">';
            if ($is_self_hosted_configured) {
                echo '<div style="font-size: 13px; color: #48bb78; padding: 10px; background: #f0fff4; border-radius: 6px; font-weight: 500; text-align: center;">';
                echo '<span class="dashicons dashicons-yes-alt" style="vertical-align: middle;"></span> ';
                echo esc_html__('Self-hosted mode active', 'post2podcast');
                echo '</div>';
            } else {
                echo '<div style="font-size: 13px; color: #718096; padding: 10px; background: #f7fafc; border-radius: 6px; text-align: center;">';
                echo esc_html__('Configure API key below to enable', 'post2podcast');
                echo '</div>';
            }
            echo '</div>';
            echo '</div>';
            echo '</div>';
        }

        echo '</div>'; // .post2podcast-options-container

        // Free users who used all their free episodes (but not self-hosted sites).
        // The dismissible upgrade notice says the same at the top of the page.
        if (!$is_current_pro && !$is_self_hosted_configured && $free_credits_available <= 0) {
            echo '<div class="notice notice-info inline" style="margin: 15px 0;">';
            echo '<p>' . esc_html__('You\'ve used all your free generations. Upgrade to PRO for 300 monthly credits.', 'post2podcast') . '</p>';
            echo '</div>';
        }
    }

    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <!-- RSS2Post Promotional Section -->
            <div class="post2podcast-section post2podcast-promo-section" style="margin-top: 20px; margin-bottom: 30px; max-width: 800px;">
                <div class="post2podcast-promo-content">
                    <div class="post2podcast-promo-icon">
                        <span class="dashicons dashicons-rss"></span>
                    </div>
                    <div class="post2podcast-promo-text">
                        <h3>Automate Your Blog with RSS2Post</h3>
                        <p>Want to generate blog posts on autopilot? Try <a href="https://wordpress.org/plugins/rss-to-post-generator/" target="_blank" rel="noopener noreferrer"><strong>RSS2Post</strong></a> to automatically generate unique, AI-powered WordPress posts from RSS feeds.</p>
                        <ul class="post2podcast-promo-features">
                            <li><span class="dashicons dashicons-yes-alt"></span> AI-Powered Content Generation</li>
                            <li><span class="dashicons dashicons-yes-alt"></span> Multiple RSS Feeds Support</li>
                            <li><span class="dashicons dashicons-yes-alt"></span> Free Generations to Start</li>
                        </ul>
                    </div>
                    <div class="post2podcast-promo-cta">
                        <a href="https://wordpress.org/plugins/rss-to-post-generator/" target="_blank" rel="noopener noreferrer" class="button button-secondary post2podcast-promo-button">
                            Learn More
                        </a>
                    </div>
                </div>
            </div>

            <form action="options.php" method="post">
                <?php
                settings_fields('post2podcast_options');
                do_settings_sections('post2podcast');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function section_text() {
        // This section is now part of self-hosted, or not explicitly needed if we have a dedicated self-hosted section.
        // echo '<p>' . esc_html__('Enter your API settings below. You will need an OpenAI API key for the plugin to work. The Text to Podcast API server handles the conversion of text to audio.', 'post2podcast') . '</p>';
    }

    public function self_hosted_section_text() {
        // This text is displayed above the "Use Self-Hosted Server" switch.
        // The conditional visibility of the fields below the switch will be handled by JS.
        echo '<p>' . esc_html__('Enable self-hosted mode to use your own Ollama AI and Kokoro TTS servers for complete control and privacy. This option is available for whitelisted websites only.', 'post2podcast') . '</p>';
        echo '<div class="notice notice-info inline" style="margin: 15px 0;"><p>';
        echo '<strong>' . esc_html__('What you need:', 'post2podcast') . '</strong><br>';
        echo esc_html__('• Ollama server for AI text processing (summarization & script generation)', 'post2podcast') . '<br>';
        echo esc_html__('• Kokoro TTS server for natural voice synthesis (9 languages supported)', 'post2podcast') . '<br>';
        echo esc_html__('• Post2Podcast backend server to orchestrate the podcast generation', 'post2podcast');
        echo '</p></div>';
    }

    public function authentication_section_text() {
        echo '<p>' . esc_html__('These settings are required to allow the Post2Podcast service to publish audio to your WordPress site. Please generate an Application Password in your WordPress user profile.', 'post2podcast') . '</p>';
    }
    
    public function audio_section_text() {
       // This section might be redundant if 'AI Model' is moved under self-hosted.
       // Or it could be for other audio settings not related to self-hosting.
       // For now, let's assume AI Model is the primary audio setting here.
       // echo '<p>' . esc_html__('Configure the default audio generation settings. These can be overridden for individual posts.', 'post2podcast') . '</p>';
    }
    
    public function instructions_section_text() {
        ?>
        <div class="post2podcast-instructions" id="post2podcast_instructions">
            <h3><?php esc_html_e('Setup Guide: Quick Start vs Advanced', 'post2podcast'); ?></h3>
            
            <div class="api-instruction" style="border: 2px solid #48bb78; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <h4><?php esc_html_e('Quick Start: Use OpenAI (Recommended for Ease)', 'post2podcast'); ?></h4>
                <p><?php esc_html_e('The easiest way to get started. No servers to set up, no CLI tools. It takes minutes.', 'post2podcast'); ?></p>
                <ol>
                    <li><?php esc_html_e('Get your OpenAI API key (starts with sk-):', 'post2podcast'); ?> <a href="https://platform.openai.com/api-keys" target="_blank">https://platform.openai.com/api-keys</a></li>
                    <li><?php esc_html_e('Enter your OpenAI API key in the "API Key (Ollama/Kokoro)" field above.', 'post2podcast'); ?></li>
                    <li><?php esc_html_e('Save changes and start generating podcasts immediately!', 'post2podcast'); ?></li>
                </ol>
                <p class="description"><?php esc_html_e('Note: OpenAI charges a small fee per generated text/audio based on their usage rates.', 'post2podcast'); ?></p>
            </div>

            <div class="api-instruction">
                <h4><?php esc_html_e('Advanced: Completely Free Self-Hosted (Ollama + Kokoro)', 'post2podcast'); ?></h4>
                <p><?php esc_html_e('Use your own AI servers for complete control, privacy, and zero recurring API costs. Recommended only for technical users.', 'post2podcast'); ?></p>
                <p><?php esc_html_e('To use this mode, enter "ollama" as your API Key above, and follow these steps:', 'post2podcast'); ?></p>
                
                <h5><?php esc_html_e('Step 1. Set up Ollama AI Server', 'post2podcast'); ?></h5>
                <ol>
                    <li><?php esc_html_e('Install Ollama from', 'post2podcast'); ?> <a href="https://ollama.ai" target="_blank">https://ollama.ai</a></li>
                    <li><?php esc_html_e('Pull a model: ollama pull llama2 (or any compatible model)', 'post2podcast'); ?></li>
                    <li><?php esc_html_e('Run: ollama serve (starts on localhost:11434)', 'post2podcast'); ?></li>
                </ol>

                <h5><?php esc_html_e('Step 2. Set up Kokoro TTS Server', 'post2podcast'); ?></h5>
                <ol>
                    <li><?php esc_html_e('Clone the Kokoro server:', 'post2podcast'); ?> <a href="https://github.com/thewh1teagle/kokoro-onnx" target="_blank">https://github.com/thewh1teagle/kokoro-onnx</a></li>
                    <li><?php esc_html_e('Deploy to your server or cloud hosting (fly.io recommended)', 'post2podcast'); ?></li>
                </ol>

                <h5><?php esc_html_e('Step 3. Configure Post2Podcast Backend', 'post2podcast'); ?></h5>
                <ol>
                    <li><?php esc_html_e('Clone the server code:', 'post2podcast'); ?> <a href="https://github.com/samukbg/post2podcast-server" target="_blank">https://github.com/samukbg/post2podcast-server</a></li>
                    <li><?php esc_html_e('Set environment variables: OLLAMA_BASE_URL, KOKORO_BASE_URL, KOKORO_API_TOKEN', 'post2podcast'); ?></li>
                    <li><?php esc_html_e('Deploy and enter your API Base URL in the settings above', 'post2podcast'); ?></li>
                </ol>
            </div>
        </div>
        <?php
        // Inline styles moved to admin.css
    }

    public function openai_api_key_callback() {
        $options = get_option('post2podcast_options');
        $value = isset($options['openai_api_key']) ? $options['openai_api_key'] : '';
        echo "<input id='openai_api_key' name='post2podcast_options[openai_api_key]' type='password' value='" . esc_attr($value) . "' class='regular-text' autocomplete='off' placeholder='ollama' />";
        echo "<p class='description'>" . esc_html__('Enter "ollama" for Ollama-only mode, or your OpenAI/Kokoro API key for hybrid mode.', 'post2podcast') . " <a href='#post2podcast_instructions' class='show-instructions'>" . esc_html__('Setup guide', 'post2podcast') . "</a></p>";
    }

    public function wordpress_site_url_callback() {
        $options = get_option('post2podcast_options');
        $value = isset($options['wordpress_site_url']) && !empty($options['wordpress_site_url']) ? $options['wordpress_site_url'] : site_url();
        
        // Display as text but include a hidden field to save the value
        echo '<span class="regular-text" style="padding: 5px 0; display: inline-block;"><strong>' . esc_html($value) . '</strong></span>';
        echo "<input id='wordpress_site_url_hidden' name='post2podcast_options[wordpress_site_url]' type='hidden' value='" . esc_attr($value) . "' />";
        echo "<p class='description'>" . esc_html__('This is the URL of your WordPress site, used by the backend to publish audio. It is automatically detected.', 'post2podcast') . "</p>";
    }

    public function application_password_callback() {
        $options = get_option('post2podcast_options');
        $value = isset($options['application_password']) ? $options['application_password'] : '';
        $profile_url = admin_url('profile.php#application-passwords-section');
        
        echo "<input id='application_password' name='post2podcast_options[application_password]' type='password' value='" . esc_attr($value) . "' class='regular-text' autocomplete='off' />";
        echo "<p class='description'><a href='" . esc_url($profile_url) . "' target='_blank'>" . esc_html__('Generate an Application Password in your user profile.', 'post2podcast') . "</a></p>";
        // The original description "The Application Password generated from your WordPress user profile." is good to keep.
        echo "<p class='description'>" . esc_html__('This password allows the plugin to securely publish audio to your site.', 'post2podcast') . "</p>";
    }
    public function player_settings_section_text() {
        echo '<p>' . esc_html__('Configure the frontend audio player appearance and features.', 'post2podcast') . '</p>';
    }

    public function enable_download_callback() {
        $options = get_option('post2podcast_options');
        $checked = isset($options['enable_download']) && $options['enable_download'] ? 'checked="checked"' : '';
        echo "<label class='switch'>";
        echo "<input id='post2podcast_enable_download' name='post2podcast_options[enable_download]' type='checkbox' value='1' $checked />";
        echo "<span class='slider round'></span>";
        echo "</label>";
        echo "<p class='description'>" . esc_html__('Toggle to display the "Download MP3" button beneath the frontend audio player.', 'post2podcast') . "</p>";
    }

    public function show_transcript_callback() {
        $options = get_option('post2podcast_options');
        $checked = !empty($options['show_transcript']) ? 'checked="checked"' : '';
        echo "<label class='switch'>";
        echo "<input id='post2podcast_show_transcript' name='post2podcast_options[show_transcript]' type='checkbox' value='1' $checked />";
        echo "<span class='slider round'></span>";
        echo "</label>";
        echo "<p class='description'>" . esc_html__('Add a collapsible "Transcript" section under the audio player on your posts.', 'post2podcast') . "</p>";
    }

    public function episode_schema_callback() {
        $options = get_option('post2podcast_options');
        $checked = empty($options['disable_episode_schema']) ? 'checked="checked"' : '';
        echo "<label class='switch'>";
        echo "<input id='post2podcast_episode_schema' name='post2podcast_options[episode_schema]' type='checkbox' value='1' $checked />";
        echo "<span class='slider round'></span>";
        echo "</label>";
        echo "<p class='description'>" . esc_html__('Describe each episode to search engines (invisible JSON-LD with the audio file, duration, language and transcript).', 'post2podcast') . "</p>";
    }

    public function elevenlabs_section_text() {
        echo '<p>' . esc_html__('Add your ElevenLabs API key for higher quality Text-to-Speech generation. This feature requires an active PRO subscription.', 'post2podcast') . '</p>';
    }

    public function elevenlabs_enabled_callback() {
        $options = get_option('post2podcast_options');
        $checked = isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled'] ? 'checked="checked"' : '';
        echo "<label class='switch'>";
        echo "<input id='elevenlabs_enabled' name='post2podcast_options[elevenlabs_enabled]' type='checkbox' value='1' $checked />";
        echo "<span class='slider round'></span>";
        echo "</label>";
        echo "<p class='description'>" . esc_html__('Toggle to activate ElevenLabs Text-to-Speech.', 'post2podcast') . "</p>";
    }

    public function elevenlabs_api_key_callback() {
        $options = get_option('post2podcast_options');
        $value = isset($options['elevenlabs_api_key']) ? $options['elevenlabs_api_key'] : '';
        
        $user_id = get_current_user_id();
        $subscription_status = get_user_meta($user_id, '_post2podcast_subscription_status', true);
        $current_period_end_ts = get_user_meta($user_id, '_post2podcast_current_period_end', true);
        $api = new Post2Podcast_API();
        $is_whitelisted = $api->check_whitelist_status(site_url());
        
        $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
        
        $is_pro_or_self_hosted = $is_whitelisted || $self_hosted_enabled || ($subscription_status === 'active' && $current_period_end_ts && time() < $current_period_end_ts);
        
        if ($is_pro_or_self_hosted) {
            echo "<input id='elevenlabs_api_key' name='post2podcast_options[elevenlabs_api_key]' type='password' value='" . esc_attr($value) . "' class='regular-text' autocomplete='off' />";
            echo "<p class='description'>" . esc_html__('Your ElevenLabs API key.', 'post2podcast') . "</p>";
        } else {
            echo "<input id='elevenlabs_api_key' type='password' value='' class='regular-text' disabled='disabled' />";
            echo "<p class='description' style='color: #d63638;'>" . esc_html__('Upgrade to PRO to unlock ElevenLabs TTS integration.', 'post2podcast') . "</p>";
        }
    }



    public function show_stripe_checkout_status_notice() {
        if (isset($_GET['page']) && $_GET['page'] === 'post2podcast') {
            if (isset($_GET['stripe_checkout']) && $_GET['stripe_checkout'] === 'success') {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Thank you for upgrading! Your account is being updated. Please refresh the page in a moment to see your new status.', 'post2podcast') . '</p></div>';
            } elseif (isset($_GET['stripe_checkout']) && $_GET['stripe_checkout'] === 'cancel') {
                echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Your purchase was canceled. If this was a mistake, you can try again.', 'post2podcast') . '</p></div>';
            }
        }
    }
    
    public function huggingface_token_callback() {
        $options = get_option('post2podcast_options');
        $value = isset($options['huggingface_token']) ? $options['huggingface_token'] : '';
        echo "<input id='huggingface_token' name='post2podcast_options[huggingface_token]' type='password' value='" . esc_attr($value) . "' class='regular-text' autocomplete='off' />";
        echo "<p class='description'>" . esc_html__('Required. Your Hugging Face access token.', 'post2podcast') . " <a href='#huggingface-instructions' class='show-instructions'>" . esc_html__('How to get this', 'post2podcast') . "</a></p>";
    }

    public function general_features_section_text() {
        echo '<p>' . esc_html__('Configure general plugin features and behavior.', 'post2podcast') . '</p>';
    }

    public function enable_for_pages_callback() {
        $options = get_option('post2podcast_options');
        $checked = isset($options['enable_for_pages']) && $options['enable_for_pages'] ? 'checked="checked"' : '';
        echo "<input id='enable_for_pages' name='post2podcast_options[enable_for_pages]' type='checkbox' value='1' $checked />";
        echo "<p class='description'>" . esc_html__('Enable the podcast generator widget on WordPress Pages (not just Posts).', 'post2podcast') . "</p>";
    }

    public function enable_analytics_callback() {
        $options = get_option('post2podcast_options');
        $disable = !empty($options['disable_analytics']);
        $checked = $disable ? 'checked="checked"' : '';
        echo "<label><input id='disable_analytics' name='post2podcast_options[disable_analytics]' type='checkbox' value='1' $checked /> " . esc_html__('Disable podcast analytics tracking', 'post2podcast') . "</label>";
        echo "<p class='description'>" . esc_html__('By default, anonymous visitor playback metrics (plays, listen duration, completion rate, device) are recorded for your Analytics dashboard.', 'post2podcast') . ' <a href="' . esc_url(admin_url('admin.php?page=post2podcast-analytics')) . '">' . esc_html__('View Analytics &rarr;', 'post2podcast') . "</a></p>";
    }

    public function add_meta_boxes() {
        $screens = array('post');
        
        // Add 'page' to screens if enabled
        $options = get_option('post2podcast_options');
        if (isset($options['enable_for_pages']) && $options['enable_for_pages']) {
            $screens[] = 'page';
        }
        
        foreach ($screens as $screen) {
            add_meta_box(
                'post2podcast_meta',
                __('Podcast Settings', 'post2podcast'),
                array($this, 'render_meta_box'),
                $screen,
                'side',
                'high'
            );
        }
    }

    public function render_meta_box($post) {
    wp_nonce_field('post2podcast_meta_box', 'post2podcast_meta_box_nonce');

    $options = get_option('post2podcast_options');
    $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
    $user_id = get_current_user_id();

    // Free users who used all their free episodes get an upgrade call to action
    // in place of the generate / regenerate buttons.
    $plan_state = class_exists('Post2Podcast_Onboarding') ? Post2Podcast_Onboarding::get_plan_state($user_id) : null;
    $out_of_free_episodes = $plan_state && $plan_state['mode'] === 'free' && $plan_state['free_left'] <= 0;

    if ($post) {
        echo '<div id="post2podcast-credits-info-metabox" class="post2podcast-credits-info-metabox">';
        echo $this->get_credits_info_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping in get_credits_info_html().
        echo '</div>';
    }

    // Define hardcoded defaults
    $hc_kokoro_voice1 = 'af_heart';
    $hc_kokoro_voice2 = 'am_michael';
    $hc_elevenlabs_voice1 = 'U1me6X0sIhQz6nAjDuVU';
    $hc_elevenlabs_voice2 = '';
    $hc_speaker1 = 'Speak in an emotive and friendly tone.';
    $hc_speaker2 = 'Speak in a friendly, but serious tone.';

    // Resolve configured global defaults from options
    $def_voice1 = isset($options['default_voice1']) && !empty($options['default_voice1']) ? $options['default_voice1'] : $hc_kokoro_voice1;
    $def_voice2 = isset($options['default_voice2']) && !empty($options['default_voice2']) ? $options['default_voice2'] : $hc_kokoro_voice2;
    $def_kokoro_voice1 = isset($options['default_kokoro_voice1']) && !empty($options['default_kokoro_voice1']) ? $options['default_kokoro_voice1'] : '';
    $def_kokoro_voice2 = isset($options['default_kokoro_voice2']) && !empty($options['default_kokoro_voice2']) ? $options['default_kokoro_voice2'] : '';
    $def_elevenlabs_voice1 = isset($options['default_elevenlabs_voice1']) && !empty($options['default_elevenlabs_voice1']) ? $options['default_elevenlabs_voice1'] : '';
    $def_elevenlabs_voice2 = isset($options['default_elevenlabs_voice2']) && !empty($options['default_elevenlabs_voice2']) ? $options['default_elevenlabs_voice2'] : '';
    $def_speaker1 = isset($options['default_speaker1']) && !empty($options['default_speaker1']) ? $options['default_speaker1'] : $hc_speaker1;
    $def_speaker2 = isset($options['default_speaker2']) && !empty($options['default_speaker2']) ? $options['default_speaker2'] : $hc_speaker2;

    // Get saved values from post meta if editing a post
    $voice1 = $post ? get_post_meta($post->ID, '_post2podcast_voice1', true) : '';
    $voice1 = $voice1 ?: $def_voice1;

    $voice2 = $post ? get_post_meta($post->ID, '_post2podcast_voice2', true) : '';
    $voice2 = $voice2 ?: $def_voice2;

    $speaker1 = $post ? get_post_meta($post->ID, '_post2podcast_speaker1', true) : '';
    $speaker1 = $speaker1 ?: $def_speaker1;

    $speaker2 = $post ? get_post_meta($post->ID, '_post2podcast_speaker2', true) : '';
    $speaker2 = $speaker2 ?: $def_speaker2;

    $audio_url = $post ? get_post_meta($post->ID, '_post2podcast_audio', true) : '';
    $audio_url = rtrim($audio_url, '/');
    $show_existing_player = !empty($audio_url) && filter_var($audio_url, FILTER_VALIDATE_URL);

    $elevenlabs_enabled = isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled'];
    
    // Get stored specific voices to preserve them when switching models
    $kokoro_voice1 = $post ? get_post_meta($post->ID, '_post2podcast_kokoro_voice1', true) : '';
    $kokoro_voice1 = $kokoro_voice1 ?: $def_kokoro_voice1;

    $kokoro_voice2 = $post ? get_post_meta($post->ID, '_post2podcast_kokoro_voice2', true) : '';
    $kokoro_voice2 = $kokoro_voice2 ?: $def_kokoro_voice2;

    $elevenlabs_voice1 = $post ? get_post_meta($post->ID, '_post2podcast_elevenlabs_voice1', true) : '';
    $elevenlabs_voice1 = $elevenlabs_voice1 ?: $def_elevenlabs_voice1;

    $elevenlabs_voice2 = $post ? get_post_meta($post->ID, '_post2podcast_elevenlabs_voice2', true) : '';
    $elevenlabs_voice2 = $elevenlabs_voice2 ?: $def_elevenlabs_voice2;

    if ($elevenlabs_enabled) {
        $fallback1 = $def_elevenlabs_voice1 ?: $hc_elevenlabs_voice1;
        $voice1 = $elevenlabs_voice1 ?: (strpos($voice1, '_') !== false ? $fallback1 : $voice1);
        $voice2 = $elevenlabs_voice2 ?: (strpos($voice2, '_') !== false ? '' : $voice2);
    } else {
        $fallback1 = $def_kokoro_voice1 ?: $hc_kokoro_voice1;
        $voice1 = $kokoro_voice1 ?: (strpos($voice1, '_') === false ? $fallback1 : $voice1);
        $fallback2 = $def_kokoro_voice2 ?: $hc_kokoro_voice2;
        $voice2 = $kokoro_voice2 ?: (strpos($voice2, '_') === false ? $fallback2 : $voice2);
    }

    if (empty($voice1)) {
        $voice1 = $elevenlabs_enabled ? ($def_elevenlabs_voice1 ?: $hc_elevenlabs_voice1) : ($def_kokoro_voice1 ?: $hc_kokoro_voice1);
    }
    if (empty($voice2) && !$elevenlabs_enabled) {
        $voice2 = $def_kokoro_voice2 ?: $hc_kokoro_voice2;
    }
    if (empty($speaker1)) {
        $speaker1 = $def_speaker1;
    }
    if (empty($speaker2)) {
        $speaker2 = $def_speaker2;
    }

    // Kokoro TTS voices organized by gender and language
    $voices = array(
        'English (US)' => array(
            'female' => array(
                'af_heart' => 'Heart (Grade A)',
                'af_alloy' => 'Alloy',
                'af_aoede' => 'Aoede',
                'af_bella' => 'Bella (Grade A-)',
                'af_jessica' => 'Jessica',
                'af_kore' => 'Kore',
                'af_nicole' => 'Nicole (Grade B-)',
                'af_nova' => 'Nova',
                'af_river' => 'River',
                'af_sarah' => 'Sarah (Grade C+)',
                'af_sky' => 'Sky (Grade C-)',
            ),
            'male' => array(
                'am_adam' => 'Adam',
                'am_echo' => 'Echo',
                'am_eric' => 'Eric',
                'am_fenrir' => 'Fenrir (Grade C+)',
                'am_liam' => 'Liam',
                'am_michael' => 'Michael (Grade C+)',
                'am_onyx' => 'Onyx',
                'am_puck' => 'Puck (Grade C+)',
                'am_santa' => 'Santa',
            ),
        ),
        'English (UK)' => array(
            'female' => array(
                'bf_alice' => 'Alice',
                'bf_emma' => 'Emma (Grade B-)',
                'bf_isabella' => 'Isabella (Grade C)',
                'bf_lily' => 'Lily',
            ),
            'male' => array(
                'bm_daniel' => 'Daniel',
                'bm_fable' => 'Fable',
                'bm_george' => 'George',
                'bm_lewis' => 'Lewis',
            ),
        ),
        'Spanish' => array(
            'female' => array(
                'ef_dora' => 'Dora',
            ),
            'male' => array(
                'em_alex' => 'Alex',
                'em_santa' => 'Santa',
            ),
        ),
        'French' => array(
            'female' => array(
                'ff_siwis' => 'Siwis',
            ),
            'male' => array(),
        ),
        'Hindi' => array(
            'female' => array(
                'hf_alpha' => 'Alpha',
                'hf_beta' => 'Beta',
            ),
            'male' => array(
                'hm_omega' => 'Omega',
                'hm_psi' => 'Psi',
            ),
        ),
        'Italian' => array(
            'female' => array(
                'if_sara' => 'Sara',
            ),
            'male' => array(
                'im_nicola' => 'Nicola',
            ),
        ),
        'Japanese' => array(
            'female' => array(
                'jf_alpha' => 'Alpha',
                'jf_gongitsune' => 'Gongitsune',
                'jf_nezumi' => 'Nezumi',
                'jf_tebukuro' => 'Tebukuro',
            ),
            'male' => array(
                'jm_kumo' => 'Kumo',
            ),
        ),
        'Portuguese (BR)' => array(
            'female' => array(
                'pf_dora' => 'Dora',
            ),
            'male' => array(
                'pm_alex' => 'Alex',
                'pm_santa' => 'Santa',
            ),
        ),
        'Chinese' => array(
            'female' => array(
                'zf_xiaobei' => 'Xiaobei',
                'zf_xiaoni' => 'Xiaoni',
                'zf_xiaoxiao' => 'Xiaoxiao',
                'zf_xiaoyi' => 'Xiaoyi',
            ),
            'male' => array(
                'zm_yunjian' => 'Yunjian',
                'zm_yunxi' => 'Yunxi',
                'zm_yunxia' => 'Yunxia',
                'zm_yunyang' => 'Yunyang',
            ),
        ),
    );

    // Get stored detected language info
    $detected_language = $post ? get_post_meta($post->ID, '_post2podcast_detected_language', true) : '';
    $detected_language_name = $post ? get_post_meta($post->ID, '_post2podcast_detected_language_name', true) : '';
    ?>

    <!-- Language Detection Section -->
    <div class="language-detection-section" style="margin-bottom: 15px; padding: 10px; background: #f9f9f9; border-radius: 4px;">
        <h4 style="margin-top: 0;"><?php esc_html_e('Language Detection', 'post2podcast'); ?></h4>
        <div id="detected-language-info">
            <?php if ($detected_language): ?>
                <p><strong><?php esc_html_e('Detected Language:', 'post2podcast'); ?></strong>
                <?php echo esc_html($detected_language_name ?: $detected_language); ?>
                <span class="language-code">(<?php echo esc_html($detected_language); ?>)</span></p>
                <p class="description"><?php esc_html_e('Voices will be automatically selected based on detected language.', 'post2podcast'); ?></p>
            <?php else: ?>
                <p class="description"><?php esc_html_e('Language will be automatically detected when generating audio.', 'post2podcast'); ?></p>
                <button type="button" id="detect-language-btn" class="button button-secondary">
                    <?php esc_html_e('Detect Language Now', 'post2podcast'); ?>
                </button>
                <span class="spinner" id="detect-language-spinner" style="float: none; vertical-align: middle;"></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="speaker-controls">
        <!-- Speaker 1 -->
        <div class="speaker-control" style="margin-bottom: 20px; padding: 15px; background: #fff; border: 1px solid #ddd; border-radius: 4px;">
            <h4 style="margin-top: 0; color: #2271b1;">
                <?php esc_html_e('🎙️ Speaker 1', 'post2podcast'); ?>
            </h4>

            <div class="elevenlabs-voice-fields" style="<?php echo $elevenlabs_enabled ? '' : 'display:none;'; ?>">
                <label for="post2podcast_voice1_elevenlabs"><?php esc_html_e('ElevenLabs Voice ID:', 'post2podcast'); ?></label>
                <input type="text" name="<?php echo $post ? 'post2podcast_voice1' : 'post2podcast_options[default_elevenlabs_voice1]'; ?>" id="post2podcast_voice1_elevenlabs" class="widefat" value="<?php echo esc_attr($elevenlabs_voice1); ?>" placeholder="e.g. U1me6X0sIhQz6nAjDuVU" oninput="validateVoiceSelection()" <?php echo $elevenlabs_enabled ? '' : 'disabled="disabled"'; ?> />
                <p class="description">
                    <?php esc_html_e('Enter the Voice ID from ElevenLabs.', 'post2podcast'); ?>
                </p>
            </div>

            <div class="kokoro-voice-fields" style="<?php echo $elevenlabs_enabled ? 'display:none;' : ''; ?>">
                <label for="post2podcast_voice1_kokoro"><?php esc_html_e('Select Voice:', 'post2podcast'); ?></label>
                <div style="display: flex; gap: 10px;">
                <select name="<?php echo $post ? 'post2podcast_voice1' : 'post2podcast_options[default_kokoro_voice1]'; ?>" id="post2podcast_voice1_kokoro" class="widefat" onchange="validateVoiceSelection()" <?php echo $elevenlabs_enabled ? 'disabled="disabled"' : ''; ?>>
                    <?php foreach ($voices as $language => $genders): ?>
                        <optgroup label="<?php echo esc_attr($language); ?>">
                            <?php if (!empty($genders['female'])): ?>
                                <option disabled style="font-weight: bold; color: #d63384;">— Female Voices —</option>
                                <?php foreach ($genders['female'] as $voice_id => $voice_name): ?>
                                    <option value="<?php echo esc_attr($voice_id); ?>" <?php selected($voice1, $voice_id); ?>>
                                        ♀ <?php echo esc_html($voice_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <?php if (!empty($genders['male'])): ?>
                                <option disabled style="font-weight: bold; color: #0d6efd;">— Male Voices —</option>
                                <?php foreach ($genders['male'] as $voice_id => $voice_name): ?>
                                    <option value="<?php echo esc_attr($voice_id); ?>" <?php selected($voice1, $voice_id); ?>>
                                        ♂ <?php echo esc_html($voice_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button post2podcast-preview-btn" data-target="post2podcast_voice1_kokoro" title="Preview Voice"><span class="dashicons dashicons-controls-play"></span></button>
                </div>
                <p class="description">
                    <?php esc_html_e('Choose a voice for the first speaker. Grade A voices have best quality.', 'post2podcast'); ?>
                </p>
            </div>

            <br />
            <label for="post2podcast_speaker1"><?php esc_html_e('Speaker Instructions:', 'post2podcast'); ?></label>
            <textarea name="<?php echo $post ? 'post2podcast_speaker1' : 'post2podcast_options[default_speaker1]'; ?>" id="post2podcast_speaker1"
                     class="widefat" rows="3" placeholder="e.g., You are the host. Speak enthusiastically and ask good questions."><?php echo esc_textarea($speaker1); ?></textarea>
            <p class="description">
                <?php esc_html_e('Describe how this speaker should sound and act. This shapes both their tone and their role in the conversation (e.g., "host asking good questions" or "expert answering").', 'post2podcast'); ?>
            </p>
        </div>

        <!-- Speaker 2 -->
        <div class="speaker-control" style="margin-bottom: 20px; padding: 15px; background: #fff; border: 1px solid #ddd; border-radius: 4px;">
            <h4 style="margin-top: 0; color: #2271b1;">
                <?php esc_html_e('🎙️ Speaker 2', 'post2podcast'); ?>
            </h4>

            <div class="elevenlabs-voice-fields" style="<?php echo $elevenlabs_enabled ? '' : 'display:none;'; ?>">
                <label for="post2podcast_voice2_elevenlabs"><?php esc_html_e('ElevenLabs Voice ID:', 'post2podcast'); ?></label>
                <input type="text" name="<?php echo $post ? 'post2podcast_voice2' : 'post2podcast_options[default_elevenlabs_voice2]'; ?>" id="post2podcast_voice2_elevenlabs" class="widefat" value="<?php echo esc_attr($elevenlabs_voice2); ?>" placeholder="Leave blank to use Speaker 1 only" oninput="validateVoiceSelection()" <?php echo $elevenlabs_enabled ? '' : 'disabled="disabled"'; ?> />
                <p class="description">
                    <?php esc_html_e('Enter the Voice ID from ElevenLabs for Speaker 2, or leave empty.', 'post2podcast'); ?>
                </p>
            </div>

            <div class="kokoro-voice-fields" style="<?php echo $elevenlabs_enabled ? 'display:none;' : ''; ?>">
                <label for="post2podcast_voice2_kokoro"><?php esc_html_e('Select Voice:', 'post2podcast'); ?></label>
                <div style="display: flex; gap: 10px;">
                <select name="<?php echo $post ? 'post2podcast_voice2' : 'post2podcast_options[default_kokoro_voice2]'; ?>" id="post2podcast_voice2_kokoro" class="widefat" onchange="validateVoiceSelection()" <?php echo $elevenlabs_enabled ? 'disabled="disabled"' : ''; ?>>
                    <?php foreach ($voices as $language => $genders): ?>
                        <optgroup label="<?php echo esc_attr($language); ?>">
                            <?php if (!empty($genders['female'])): ?>
                                <option disabled style="font-weight: bold; color: #d63384;">— Female Voices —</option>
                                <?php foreach ($genders['female'] as $voice_id => $voice_name): ?>
                                    <option value="<?php echo esc_attr($voice_id); ?>" <?php selected($voice2, $voice_id); ?>>
                                        ♀ <?php echo esc_html($voice_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <?php if (!empty($genders['male'])): ?>
                                <option disabled style="font-weight: bold; color: #0d6efd;">— Male Voices —</option>
                                <?php foreach ($genders['male'] as $voice_id => $voice_name): ?>
                                    <option value="<?php echo esc_attr($voice_id); ?>" <?php selected($voice2, $voice_id); ?>>
                                        ♂ <?php echo esc_html($voice_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button post2podcast-preview-btn" data-target="post2podcast_voice2_kokoro" title="Preview Voice"><span class="dashicons dashicons-controls-play"></span></button>
                </div>
                <p class="description">
                    <?php esc_html_e('Choose a DIFFERENT voice for the second speaker.', 'post2podcast'); ?>
                </p>
            </div>

            <br />
            <label for="post2podcast_speaker2"><?php esc_html_e('Speaker Instructions:', 'post2podcast'); ?></label>
            <textarea name="<?php echo $post ? 'post2podcast_speaker2' : 'post2podcast_options[default_speaker2]'; ?>" id="post2podcast_speaker2"
                      class="widefat" rows="3" placeholder="e.g., You are the guest expert. Speak formally and answer questions directly."><?php echo esc_textarea($speaker2); ?></textarea>
            <p class="description">
                <?php esc_html_e('Describe how this speaker should sound and act. This shapes both their tone and their role in the conversation.', 'post2podcast'); ?>
            </p>
        </div>

        <!-- Voice Warning -->
        <div id="voice-warning" style="display: none; padding: 10px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; margin-bottom: 15px;">
            <p style="margin: 0; color: #856404;">
                <strong>⚠️ <?php esc_html_e('Warning:', 'post2podcast'); ?></strong>
                <?php esc_html_e('Both speakers are using the same voice. Please select different voices for better podcast quality.', 'post2podcast'); ?>
            </p>
        </div>
    </div>

    <script type="text/javascript">
    function validateVoiceSelection() {
        let voice1 = '';
        let voice2 = '';
        
        const isElevenLabs = document.getElementById('post2podcast_voice1_elevenlabs') && 
                            !document.getElementById('post2podcast_voice1_elevenlabs').disabled;

        if (isElevenLabs) {
            const v1El = document.getElementById('post2podcast_voice1_elevenlabs');
            const v2El = document.getElementById('post2podcast_voice2_elevenlabs');
            voice1 = v1El ? v1El.value : '';
            voice2 = v2El ? v2El.value : '';
        } else {
            const v1El = document.getElementById('post2podcast_voice1_kokoro');
            const v2El = document.getElementById('post2podcast_voice2_kokoro');
            voice1 = v1El ? v1El.value : '';
            voice2 = v2El ? v2El.value : '';
        }

        const warning = document.getElementById('voice-warning');
        if (warning) {
            if (voice1 && voice1 === voice2) {
                warning.style.display = 'block';
            } else {
                warning.style.display = 'none';
            }
        }
    }

    // Run validation on page load
    jQuery(document).ready(function($) {
        validateVoiceSelection();
        
        let previewAudio = new Audio();
        
        $('.post2podcast-preview-btn').on('click', function(e) {
            e.preventDefault();
            const btn = $(this);
            const targetId = btn.data('target');
            const voiceId = $('#' + targetId).val();
            
            if (!voiceId) return;
            
            if (btn.hasClass('playing') || btn.hasClass('loading')) return; // Already playing/loading
            
            // Stop current playback
            previewAudio.pause();
            
            const originalHtml = btn.html();
            btn.html('<span class="dashicons dashicons-update"></span>').addClass('loading');
            
            // For Kokoro voices, use the pre-generated static audio files bundled with the plugin
            if (!voiceId.includes('elevenlabs')) {
                previewAudio.src = '<?php echo esc_url(POST2PODCAST_PLUGIN_URL); ?>assets/audio/' + voiceId + '.mp3';
                previewAudio.play().then(() => {
                    btn.html(originalHtml).removeClass('loading');
                }).catch((error) => {
                    alert('Audio preview not available for this voice.');
                    btn.html(originalHtml).removeClass('loading');
                });
                return;
            }
            
            // If it's not a pre-generated voice, fallback to AJAX (useful if we add other engines later)
            $.ajax({
                url: (typeof ajaxurl !== 'undefined' ? ajaxurl : '<?php echo esc_url(admin_url('admin-ajax.php')); ?>'),
                type: 'POST',
                data: {
                    action: 'post2podcast_preview_voice',
                    nonce: $('#post2podcast_meta_box_nonce').val() || '<?php echo esc_js(wp_create_nonce('post2podcast_nonce')); ?>',
                    voice_id: voiceId
                },
                success: function(response) {
                    if (response.success && response.data && response.data.audio) {
                        previewAudio.src = 'data:audio/mpeg;base64,' + response.data.audio;
                        previewAudio.play();
                    } else {
                        alert('Failed to load preview');
                    }
                },
                error: function() {
                    alert('Error loading preview');
                },
                complete: function() {
                    btn.html(originalHtml).removeClass('loading');
                }
            });
        });
    });
    </script>

    <?php if ($post) : ?>
    <!-- Generation Status Section -->
    <div id="generation-status" class="post2podcast-generation-status" style="display: none;">
        <h4><?php esc_html_e('Generation Progress', 'post2podcast'); ?></h4>
        <div class="status-log post2podcast-status-log">
            <!-- Status messages will appear here -->
        </div>
        <div class="post2podcast-progress-bar-container" style="display: none;">
            <div id="post2podcast-progress-bar" class="post2podcast-progress-bar">
                0%
            </div>
        </div>
        <p class="post2podcast-delete-generation-para">
            <button type="button" id="delete_generation" class="button button-link-delete deletion">
                <?php esc_html_e('Cancel & Delete', 'post2podcast'); ?>
            </button>
            <span class="spinner post2podcast-delete-generation-spinner"></span>
        </p>
    </div>

    <!-- Audio Preview Section -->
    <div id="audio-preview-container" class="post2podcast-audio-preview-container" style="display: none;">
        <h4><?php esc_html_e('Audio Preview', 'post2podcast'); ?></h4>
        <div id="audio-preview-player" class="post2podcast-audio-preview-player">
            <audio controls class="post2podcast-preview-audio">
                <source src="" type="audio/mpeg" id="preview-audio-source">
            </audio>
            <div class="post2podcast-download-preview-link-container">
                <a href="#" id="download-preview-audio" class="post2podcast-download-preview-link">
                    <?php esc_html_e('Download Audio', 'post2podcast'); ?>
                </a>
                <span id="download-preview-transcript-wrapper" style="display: none;">
                    &nbsp;|&nbsp;
                    <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=post2podcast_download_transcript&post_id=' . $post->ID)); ?>" id="download-preview-transcript" download="transcript.txt">
                        <?php esc_html_e('Download Transcript', 'post2podcast'); ?>
                    </a>
                </span>
                <span id="audio-duration" class="post2podcast-audio-duration"></span>
            </div>
            <p class="post2podcast-delete-preview-para">
                <button type="button" id="delete_preview" class="button button-link-delete deletion">
                    <?php esc_html_e('Delete Audio', 'post2podcast'); ?>
                </button>
                <span class="spinner post2podcast-delete-preview-spinner"></span>
            </p>
        </div>
    </div>

    <?php if ($show_existing_player): ?>
        <div class="post2podcast-existing-audio-player">
             <h4><?php esc_html_e('Current Audio', 'post2podcast'); ?></h4>
            <audio controls>
                <source src="<?php echo esc_url($audio_url); ?>" type="audio/mpeg">
            </audio>
            <a href="<?php echo esc_url($audio_url); ?>" download>
                <?php esc_html_e('Download Audio', 'post2podcast'); ?>
            </a>
            <?php $transcript = get_post_meta($post->ID, '_post2podcast_transcript', true); ?>
            <?php if (!empty($transcript)): ?>
                &nbsp;|&nbsp;
                <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=post2podcast_download_transcript&post_id=' . $post->ID)); ?>" download="transcript.txt">
                    <?php esc_html_e('Download Transcript', 'post2podcast'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php if ($out_of_free_episodes) : ?>
        <p>
            <a class="button button-primary post2podcast-upgrade-cta" href="<?php echo esc_url(Post2Podcast_Onboarding::upgrade_url()); ?>">
                <?php esc_html_e('Upgrade to Pro to regenerate', 'post2podcast'); ?>
            </a>
        </p>
        <?php else : ?>
        <p>
            <button type="button" id="regenerate_audio" class="button button-secondary">
                <?php esc_html_e('Regenerate Audio', 'post2podcast'); ?>
            </button>
            <span class="spinner post2podcast-regenerate-spinner"></span>
        </p>
        <p class="description">
            <?php esc_html_e('Regenerating will create a new audio version. Previous versions will be saved in your history.', 'post2podcast'); ?>
        </p>
        <?php endif; ?>
        <p class="post2podcast-delete-podcast-para">
            <button type="button" id="delete_podcast" class="button button-link-delete deletion">
                <?php esc_html_e('Delete Audio', 'post2podcast'); ?>
            </button>
            <span class="spinner post2podcast-delete-podcast-spinner"></span>
        </p>
        
        <?php 
        $history = get_post_meta($post->ID, '_post2podcast_history', true);
        if (is_array($history) && count($history) > 1): 
        ?>
            <div class="post2podcast-history-section" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
                <h4><?php esc_html_e('Version History', 'post2podcast'); ?></h4>
                <select id="post2podcast-version-select" class="widefat">
                    <?php foreach (array_reverse($history, true) as $index => $version): 
                        $is_current = ($version['audio_url'] === $audio_url);
                        $date_str = date('Y-m-d H:i:s', $version['timestamp']);
                    ?>
                        <option value="<?php echo esc_attr($index); ?>" <?php echo $is_current ? 'selected' : ''; ?>>
                            <?php echo esc_html($date_str); ?> <?php echo $is_current ? '(Current)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="restore_version" class="button button-secondary" style="margin-top: 5px;">
                    <?php esc_html_e('Restore Selected Version', 'post2podcast'); ?>
                </button>
                <span class="spinner post2podcast-restore-spinner"></span>
            </div>
            
            <script type="text/javascript">
            jQuery(document).ready(function($) {
                $('#restore_version').on('click', function(e) {
                    e.preventDefault();
                    const versionIndex = $('#post2podcast-version-select').val();
                    if (!versionIndex) return;
                    
                    const btn = $(this);
                    const spinner = $('.post2podcast-restore-spinner');
                    
                    btn.prop('disabled', true);
                    spinner.addClass('is-active');
                    
                    $.ajax({
                        url: (typeof ajaxurl !== 'undefined' ? ajaxurl : '<?php echo esc_url(admin_url('admin-ajax.php')); ?>'),
                        type: 'POST',
                        data: {
                            action: 'post2podcast_restore_version',
                            nonce: $('#post2podcast_meta_box_nonce').val() || '<?php echo esc_js(wp_create_nonce('post2podcast_nonce')); ?>',
                            post_id: <?php echo intval($post->ID); ?>,
                            version_index: versionIndex
                        },
                        success: function(response) {
                            if (response.success) {
                                location.reload();
                            } else {
                                alert(response.data.message || 'Failed to restore version');
                                btn.prop('disabled', false);
                                spinner.removeClass('is-active');
                            }
                        },
                        error: function() {
                            alert('Error contacting server');
                            btn.prop('disabled', false);
                            spinner.removeClass('is-active');
                        }
                    });
                });
            });
            </script>
        <?php endif; ?>
    <?php elseif ($out_of_free_episodes) : ?>
        <p>
            <a class="button button-primary post2podcast-upgrade-cta" href="<?php echo esc_url(Post2Podcast_Onboarding::upgrade_url()); ?>">
                <?php esc_html_e('Upgrade to Pro to create this episode', 'post2podcast'); ?>
            </a>
        </p>
    <?php else: ?>
        <p>
            <button type="button" id="generate_audio" class="button button-primary">
                <?php esc_html_e('Generate Audio', 'post2podcast'); ?>
            </button>
            <span class="spinner post2podcast-generate-spinner"></span>
        </p>
    <?php endif; ?>
    <?php endif; ?>

    <?php
}
    public function restore_version_ajax() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $version_index = isset($_POST['version_index']) ? intval($_POST['version_index']) : -1;
        
        if (!$post_id || $version_index < 0) {
            wp_send_json_error(array('message' => 'Invalid data.'), 400);
        }
        
        $history = get_post_meta($post_id, '_post2podcast_history', true);
        if (!is_array($history) || !isset($history[$version_index])) {
            wp_send_json_error(array('message' => 'Version not found.'), 404);
        }
        
        $version = $history[$version_index];
        update_post_meta($post_id, '_post2podcast_audio', $version['audio_url']);
        update_post_meta($post_id, '_post2podcast_audio_file', $version['audio_file']);
        
        if (!empty($version['transcript'])) {
            update_post_meta($post_id, '_post2podcast_transcript', $version['transcript']);
        } else {
            delete_post_meta($post_id, '_post2podcast_transcript');
        }
        
        wp_send_json_success(array('message' => 'Version restored successfully.'));
    }

    public function download_transcript_ajax() {
        if (!current_user_can('edit_posts')) {
            wp_die('Unauthorized');
        }
        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
        if (!$post_id) {
            wp_die('Invalid post ID.');
        }
        $transcript = get_post_meta($post_id, '_post2podcast_transcript', true);
        if (empty($transcript)) {
            wp_die('No transcript found for this post.');
        }
        
        $post = get_post($post_id);
        $filename = 'transcript-' . ($post ? $post->post_name : $post_id) . '.txt';
        
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $transcript;
        exit;
    }

    public function preview_voice_ajax() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $voice_id = isset($_POST['voice_id']) ? sanitize_text_field($_POST['voice_id']) : '';
        if (empty($voice_id)) {
            wp_send_json_error(array('message' => 'No voice ID provided.'), 400);
        }
        
        $options = get_option('post2podcast_options');
        $api_base = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'] && !empty($options['api_base_url']) 
            ? rtrim($options['api_base_url'], '/') 
            : 'https://post2podcast.fly.dev';
            
        $url = $api_base . '/preview-voice';
        
        $body = wp_json_encode(array(
            'voice_id' => $voice_id,
            'text' => 'Hello, this is a preview of how my voice sounds.',
            'language' => 'en'
        ));
        
        $response = wp_remote_post($url, array(
            'body' => $body,
            'headers' => array('Content-Type' => 'application/json'),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'Error contacting server.'));
        }
        
        $response_body = wp_remote_retrieve_body($response);
        $data = json_decode($response_body, true);
        
        if (isset($data['audio_content'])) {
            wp_send_json_success(array('audio' => $data['audio_content']));
        } else {
            wp_send_json_error(array('message' => 'No audio returned.'));
        }
    }
    
    public function save_meta_box_data($post_id) {
        $nonce = isset($_POST['post2podcast_meta_box_nonce']) ? sanitize_text_field(wp_unslash($_POST['post2podcast_meta_box_nonce'])) : '';

        if (empty($nonce)) {
            return;
        }

        if (!wp_verify_nonce($nonce, 'post2podcast_meta_box')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Save voices
        if (isset($_POST['post2podcast_voice1'])) {
            $voice1 = sanitize_text_field(wp_unslash($_POST['post2podcast_voice1']));
            update_post_meta($post_id, '_post2podcast_voice1', $voice1);
            
            $options = get_option('post2podcast_options');
            if (isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled']) {
                update_post_meta($post_id, '_post2podcast_elevenlabs_voice1', $voice1);
            } else {
                update_post_meta($post_id, '_post2podcast_kokoro_voice1', $voice1);
            }
        }
        
        if (isset($_POST['post2podcast_voice2'])) {
            $voice2 = sanitize_text_field(wp_unslash($_POST['post2podcast_voice2']));
            update_post_meta($post_id, '_post2podcast_voice2', $voice2);

            $options = get_option('post2podcast_options');
            if (isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled']) {
                update_post_meta($post_id, '_post2podcast_elevenlabs_voice2', $voice2);
            } else {
                update_post_meta($post_id, '_post2podcast_kokoro_voice2', $voice2);
            }
        }

        // Save speaker instructions
        if (isset($_POST['post2podcast_speaker1'])) {
            update_post_meta(
                $post_id,
                '_post2podcast_speaker1',
                sanitize_textarea_field(wp_unslash($_POST['post2podcast_speaker1']))
            );
        }

        if (isset($_POST['post2podcast_speaker2'])) {
            update_post_meta(
                $post_id,
                '_post2podcast_speaker2',
                sanitize_textarea_field(wp_unslash($_POST['post2podcast_speaker2']))
            );
        }

        // Save manual language override
        if (isset($_POST['post2podcast_manual_language'])) {
            update_post_meta(
                $post_id,
                '_post2podcast_manual_language',
                sanitize_text_field(wp_unslash($_POST['post2podcast_manual_language']))
            );
        }
    }

    public function enqueue_admin_scripts($hook) {
        // Enqueue admin styles for all admin pages
        wp_enqueue_style(
            'post2podcast-admin',
            POST2PODCAST_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            $this->version,
            'all'
        );

        // Enqueue for post edit screens
        if ('post.php' === $hook || 'post-new.php' === $hook) {
            wp_enqueue_script(
                'post2podcast-admin',
                POST2PODCAST_PLUGIN_URL . 'assets/js/admin.js',
                array('jquery'),
                $this->version,
                true
            );
            
            $options = get_option('post2podcast_options');
            wp_localize_script('post2podcast-admin', 'post2podcast', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('post2podcast_nonce'),
                'generating' => __('Generating audio...', 'post2podcast'),
                'error' => __('Error generating audio. Please try again.', 'post2podcast'),
                'confirmDelete' => __('Are you sure you want to delete the podcast audio? This cannot be undone.', 'post2podcast'),
                'elevenlabs_enabled' => !empty($options['elevenlabs_enabled']),
                'settings_url' => admin_url('admin.php?page=post2podcast') // Add settings page URL
            ));
        }

        // Enqueue for plugin settings page
        // The settings page slug is 'post2podcast' and it's a top-level menu page
        if ('toplevel_page_post2podcast' === $hook) {
            wp_enqueue_media();
            wp_enqueue_script(
                'post2podcast-podcast-feed',
                POST2PODCAST_PLUGIN_URL . 'assets/js/podcast-feed.js',
                array('jquery'),
                $this->version,
                true
            );
            wp_localize_script('post2podcast-podcast-feed', 'post2podcast_feed_i18n', array(
                'format'  => __('The cover must be a JPG or PNG file.', 'post2podcast'),
                /* translators: 1: width in pixels, 2: height in pixels. */
                'square'  => __('The cover must be square (this one is %1$d x %2$d pixels).', 'post2podcast'),
                /* translators: 1: width in pixels, 2: height in pixels. */
                'size'    => __('The cover must be between 1400 x 1400 and 3000 x 3000 pixels (this one is %1$d x %2$d).', 'post2podcast'),
                'missing' => __('No cover art yet. Apple Podcasts and Spotify will not accept the podcast without it.', 'post2podcast'),
            ));

            wp_enqueue_script(
                'post2podcast-settings',
                POST2PODCAST_PLUGIN_URL . 'assets/js/settings.js',
                array('jquery'),
                $this->version,
                true
            );

            // Get API base URL from options or default
            $options = get_option('post2podcast_options');
            $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
            $api_base_url = '';
            if ($self_hosted_enabled) {
                $api_base_url = !empty($options['api_base_url']) ? rtrim($options['api_base_url'], '/') : '';
            } else {
                // Default Post2Podcast service URL (needs to be defined, e.g., as a constant or fetched)
                // For now, let's assume it's a known value or you'll replace this placeholder.
                $api_base_url = defined('POST2PODCAST_DEFAULT_API_URL') ? POST2PODCAST_DEFAULT_API_URL : 'https://post2podcast.fly.dev';
            }
            
            $current_user = wp_get_current_user();
            
            wp_localize_script('post2podcast-settings', 'post2podcast_settings_data', array(
                'ajax_url' => admin_url('admin-ajax.php'), // For other AJAX calls if any
                'nonce' => wp_create_nonce('post2podcast_settings_nonce'), // A general nonce for settings page JS
                'current_user_id' => $current_user->ID,
                'user_email' => $current_user->user_email,
                'site_url' => site_url(),
                'checkout_api_url' => esc_url_raw(rtrim($api_base_url, '/') . '/create-checkout-session'),
                'is_self_hosted' => $self_hosted_enabled,
                'text_creating_session' => __('Creating checkout session...', 'post2podcast'),
                'text_redirecting' => __('Redirecting to Stripe...', 'post2podcast'),
                'text_error_creating_session' => __('Error creating checkout session. Please try again or contact support.', 'post2podcast'),
                // Localized strings for bulk generation
                'text_bulk_starting' => __('Starting bulk generation...', 'post2podcast'),
                'text_bulk_in_progress' => __('Bulk generation in progress...', 'post2podcast'),
                'text_bulk_idle' => __('Bulk generation idle.', 'post2podcast'),
                'text_processed' => __('Processed:', 'post2podcast'),
                'text_posts' => __('posts', 'post2podcast'),
                'text_last_processed' => __('Last processed:', 'post2podcast'),
                'text_errors_encountered' => __('Errors encountered:', 'post2podcast'),
                'text_bulk_completed' => __('Bulk generation completed!', 'post2podcast'),
                'text_error_fetching_status' => __('Error fetching bulk status.', 'post2podcast'),
                'text_ajax_error' => __('AJAX error.', 'post2podcast'), 
                'text_ajax_error_status' => __('AJAX error fetching status.', 'post2podcast')
            ));
        }

        // Enqueue for analytics dashboard
        if (strpos($hook, 'post2podcast-analytics') !== false) {
            wp_enqueue_style(
                'post2podcast-analytics-css',
                POST2PODCAST_PLUGIN_URL . 'assets/css/analytics-dashboard.css',
                array(),
                $this->version
            );

            wp_enqueue_script(
                'chartjs',
                'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
                array(),
                '4.4.1',
                true
            );

            wp_enqueue_script(
                'post2podcast-analytics-js',
                POST2PODCAST_PLUGIN_URL . 'assets/js/analytics-dashboard.js',
                array('jquery', 'chartjs'),
                $this->version,
                true
            );

            $analytics_handler = new Post2Podcast_Analytics($this->plugin_name, $this->version);
            $default_dates = $analytics_handler->get_date_range('30days');
            $initial_timeline = $analytics_handler->get_daily_trends($default_dates['from'], $default_dates['to']);
            $initial_devices = $analytics_handler->get_device_breakdown($default_dates['from'], $default_dates['to']);
            $initial_episodes = $analytics_handler->get_episodes($default_dates['from'], $default_dates['to'], 500);

            wp_localize_script('post2podcast-analytics-js', 'p2p_analytics_admin', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('post2podcast_analytics_admin_nonce'),
            ));

            wp_localize_script('post2podcast-analytics-js', 'p2p_initial_analytics', array(
                'timeline' => $initial_timeline,
                'devices'  => $initial_devices,
                'episodes' => $initial_episodes,
            ));
        }

        // Enqueue admin styles for both post edit screens and the settings page
        $current_screen = get_current_screen();
        $is_post_edit_page = ($current_screen && $current_screen->base === 'post' && ($current_screen->id === 'post' || $current_screen->id === $current_screen->post_type));
        $is_settings_page = ('toplevel_page_post2podcast' === $hook);

        if ($is_post_edit_page || $is_settings_page) {
            $css_handle = $this->plugin_name . '-admin-styles';
            wp_enqueue_style(
                $css_handle,
                POST2PODCAST_PLUGIN_URL . 'assets/css/admin.css',
                array(),
                $this->version,
                'all'
            );

            // Debug: Add a simple inline style to test if any style from PHP is applied
            if ($is_post_edit_page) {
                $custom_css = "#post2podcast_meta .inside { border: 2px solid red !important; }";
                // wp_add_inline_style( $css_handle, $custom_css ); 
                // Temporarily commenting out wp_add_inline_style as it might be too aggressive for debugging now.
                // The primary check is if admin.css loads.
            }
        }
    }
    
    /**
     * Handle AJAX request to delete podcast audio
     */
    public function bulk_generation_section_text() {
        echo '<p>' . esc_html__('Configure settings for bulk and automatic podcast generation.', 'post2podcast') . '</p>';
    }

    public function enable_bulk_generation_callback() {
        $options = get_option('post2podcast_options');
        $is_checked = isset($options['post2podcast_enable_bulk_generation']) && $options['post2podcast_enable_bulk_generation'];

        $credit_check = $this->check_user_credits();
        $can_generate = $credit_check['can_generate'];
        $credits_message = $credit_check['message'];

        // Preserve the user's stored choice. If credits temporarily appear
        // exhausted (e.g. subscription data has not yet re-synced), surface a
        // warning but keep the toggle editable so the setting is never silently
        // flipped off in the database.
        echo '<label class="post2podcast-switch"><input type="checkbox" id="post2podcast_enable_bulk_generation" name="post2podcast_options[post2podcast_enable_bulk_generation]" value="1" ' . checked($is_checked, true, false) . ' /><span class="post2podcast-slider round"></span></label>';

        if (!$can_generate && !empty($credits_message)) {
            echo '<div style="color: #d63384; font-size: 13px; margin-top: 8px;">';
            echo esc_html($credits_message);
            echo '</div>';
        }
    }

    public function enable_auto_generation_callback() {
        $options = get_option('post2podcast_options');
        $is_checked = isset($options['post2podcast_enable_auto_generation']) && $options['post2podcast_enable_auto_generation'];

        $credit_check = $this->check_user_credits();
        $can_generate = $credit_check['can_generate'];
        $credits_message = $credit_check['message'];

        // Preserve the user's stored choice (see note in enable_bulk_generation_callback).
        echo '<label class="post2podcast-switch"><input type="checkbox" id="post2podcast_enable_auto_generation" name="post2podcast_options[post2podcast_enable_auto_generation]" value="1" ' . checked($is_checked, true, false) . ' /><span class="post2podcast-slider round"></span></label>';

        if (!$can_generate && !empty($credits_message)) {
            echo '<div style="color: #d63384; font-size: 13px; margin-top: 8px;">';
            echo esc_html($credits_message);
            echo '</div>';
        }
    }

    public function bulk_generation_ui_callback() {
        $options = get_option('post2podcast_options');
        $style = (!isset($options['post2podcast_enable_bulk_generation']) || !$options['post2podcast_enable_bulk_generation']) ? 'style="display: none;"' : '';
        ?>
        <div id="post2podcast-bulk-generation-ui-container" <?php echo esc_attr($style); ?>>
        <?php
        // This single nonce will be used for all AJAX actions on this page.
        wp_nonce_field('post2podcast_settings_nonce', 'post2podcast_settings_nonce');
        $posts_per_page = 10;
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $args = array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => $posts_per_page,
            'paged' => $paged,
        );
        $posts_query = new WP_Query($args);
        ?>
        <div id="post2podcast-bulk-generation-ui">
            <div class="post2podcast-podcast-options">
                <?php $this->render_meta_box(null); ?>
            </div>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <td id="cb" class="manage-column column-cb check-column">
                            <label class="screen-reader-text" for="cb-select-all-1"><?php esc_html_e('Select All', 'post2podcast'); ?></label>
                            <input id="cb-select-all-1" type="checkbox">
                        </td>
                        <th><?php esc_html_e('Title', 'post2podcast'); ?></th>
                        <th><?php esc_html_e('Podcast Status', 'post2podcast'); ?></th>
                        <th><?php esc_html_e('Created At', 'post2podcast'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($posts_query->have_posts()) : ?>
                        <?php while ($posts_query->have_posts()) : $posts_query->the_post(); ?>
                            <tr data-post-id="<?php the_ID(); ?>">
                                <th scope="row" class="check-column">
                                    <input type="checkbox" name="post[]" value="<?php the_ID(); ?>">
                                </th>
                                <td><?php the_title(); ?></td>
                                <td class="podcast-status">
                                    <?php
                                    $audio_url = get_post_meta(get_the_ID(), '_post2podcast_audio', true);
                                    $transcript = get_post_meta(get_the_ID(), '_post2podcast_transcript', true);
                                    if ($audio_url) {
                                        echo '<span>Generated: <a href="' . esc_url(get_permalink(get_the_ID())) . '" target="_blank">View Post</a></span>';
                                        if (!empty($transcript)) {
                                            echo '<br><a href="' . esc_url(admin_url('admin-ajax.php?action=post2podcast_download_transcript&post_id=' . get_the_ID())) . '" download="transcript.txt">Download Transcript</a>';
                                        }
                                        echo '<br><button type="button" class="button-link-delete post2podcast-delete-audio" data-post-id="' . esc_attr(get_the_ID()) . '">' . esc_html__('Delete Audio', 'post2podcast') . '</button>';
                                    } else {
                                        echo '<span>Not Generated</span>';
                                    }
                                    ?>
                                </td>
                                <td><?php echo get_the_date(); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="4"><?php esc_html_e('No posts found.', 'post2podcast'); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php echo esc_html($posts_query->found_posts); ?> items</span>
                    <span class="pagination-links">
                        <?php
                        $pagination = paginate_links(array(
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;', 'post2podcast'),
                            'next_text' => __('&raquo;', 'post2podcast'),
                            'total' => $posts_query->max_num_pages,
                            'current' => $paged,
                        ));
                        echo wp_kses_post($pagination);
                        ?>
                    </span>
                </div>
                <div class="alignleft actions bulkactions">
                    <?php 
                    $credit_check = $this->check_user_credits();
                    $can_generate = $credit_check['can_generate'];
                    $credits_message = $credit_check['message'];
                    ?>
                    <button type="button" id="post2podcast-bulk-generate-button" class="button <?php echo $can_generate ? 'button-primary' : 'button-secondary'; ?>" <?php echo !$can_generate ? 'disabled' : ''; ?>>
                        <?php esc_html_e('Bulk Generate', 'post2podcast'); ?>
                    </button>
                    <?php if (!$can_generate): ?>
                        <div style="color: #d63384; font-size: 13px; margin-top: 8px;">
                            <?php echo esc_html($credits_message); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>
        <?php
        wp_reset_postdata();
    }

    /**
     * Delete audio files on disk and all associated podcast metadata for a given post.
     *
     * @param int $post_id
     */
    public function delete_post_audio_data($post_id) {
        $post_id = intval($post_id);
        if (!$post_id) {
            return;
        }

        // 1. Delete main audio file
        $audio_path = get_post_meta($post_id, '_post2podcast_audio_file', true);
        if (!$audio_path || !file_exists($audio_path)) {
            $audio_url = get_post_meta($post_id, '_post2podcast_audio', true);
            if (!empty($audio_url)) {
                $upload_dir = wp_upload_dir();
                if (strpos($audio_url, $upload_dir['baseurl']) === 0) {
                    $derived_path = $upload_dir['basedir'] . substr($audio_url, strlen($upload_dir['baseurl']));
                    if (file_exists($derived_path)) {
                        $audio_path = $derived_path;
                    }
                }
            }
        }

        if ($audio_path && file_exists($audio_path)) {
            wp_delete_file($audio_path);
        }

        // 2. Delete history audio files if any
        $history = get_post_meta($post_id, '_post2podcast_history', true);
        if (is_array($history)) {
            foreach ($history as $version) {
                if (!empty($version['audio_file']) && file_exists($version['audio_file'])) {
                    wp_delete_file($version['audio_file']);
                } elseif (!empty($version['audio_url'])) {
                    $upload_dir = wp_upload_dir();
                    if (strpos($version['audio_url'], $upload_dir['baseurl']) === 0) {
                        $derived = $upload_dir['basedir'] . substr($version['audio_url'], strlen($upload_dir['baseurl']));
                        if (file_exists($derived)) {
                            wp_delete_file($derived);
                        }
                    }
                }
            }
        }

        // 3. Remove post meta
        delete_post_meta($post_id, '_post2podcast_audio_file');
        delete_post_meta($post_id, '_post2podcast_audio');
        delete_post_meta($post_id, '_post2podcast_transcript');
        delete_post_meta($post_id, '_post2podcast_history');
        delete_post_meta($post_id, '_post2podcast_duration');
        delete_post_meta($post_id, '_post2podcast_episode_info');
        delete_post_meta($post_id, '_post2podcast_generation_status');
        delete_post_meta($post_id, '_post2podcast_generation_error');
        delete_post_meta($post_id, '_post2podcast_py_job_id');
        delete_post_meta($post_id, '_post2podcast_machine_id');
    }

    public function bulk_delete_audio() {
        check_ajax_referer('post2podcast_settings_nonce', 'nonce');
    
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'You do not have permission to perform this action.']);
            return;
        }
    
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    
        if (!$post_id) {
            wp_send_json_error(['message' => 'Invalid post ID.']);
            return;
        }
    
        $this->delete_post_audio_data($post_id);
    
        wp_send_json_success(['message' => 'Podcast audio deleted successfully.']);
    }

    /**
     * Handle AJAX request to delete podcast audio from post edit page
     */
    public function delete_podcast_audio() {
        check_ajax_referer('post2podcast_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'You do not have permission to perform this action.']);
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(['message' => 'Invalid post ID.']);
            return;
        }
        
        $this->delete_post_audio_data($post_id);
        
        wp_send_json_success(['message' => 'Podcast audio deleted successfully.']);
    }

    /**
     * Handle AJAX request to detect language from post content
     */
    public function detect_language() {
        check_ajax_referer('post2podcast_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'You do not have permission to perform this action.']);
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(['message' => 'Invalid post ID.']);
            return;
        }
        
        $raw_content = isset($_POST['content']) && !empty(trim($_POST['content'])) ? wp_unslash($_POST['content']) : ($post ? $post->post_content : '');
        $post_content = class_exists('Post2Podcast') ? Post2Podcast::clean_post_content_for_podcast($raw_content) : $raw_content;
        
        if (empty(trim(wp_strip_all_tags($post_content)))) {
            wp_send_json_error(['message' => 'The post content is empty. Please add some text before detecting language.']);
            return;
        }
        
        try {
            // Get API settings
            $options = get_option('post2podcast_options');
            $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
            
            if ($self_hosted_enabled) {
                $api_base_url = !empty($options['api_base_url']) ? rtrim($options['api_base_url'], '/') : '';
            } else {
                $api_base_url = 'https://post2podcast.fly.dev'; // Default server
            }
            
            // Call the language detection endpoint
            $detection_url = $api_base_url . '/detect-language';
            $response = wp_remote_post($detection_url, array(
                'timeout' => 30,
                'headers' => array('Content-Type' => 'application/json'),
                'body' => json_encode(array(
                    'content' => $post_content,
                    'min_text_length' => 50
                ))
            ));
            
            if (is_wp_error($response)) {
                wp_send_json_error(['message' => 'Failed to connect to language detection service: ' . $response->get_error_message()]);
                return;
            }
            
            $status_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
            
            if ($status_code !== 200) {
                wp_send_json_error(['message' => 'Language detection service error: ' . $response_body]);
                return;
            }
            
            $detection_result = json_decode($response_body, true);

            if (!$detection_result) {
                wp_send_json_error(['message' => 'Invalid response from language detection service.']);
                return;
            }

            // Log the detection result for debugging
            error_log('Post2Podcast: Language detection result: ' . wp_json_encode($detection_result));

            // Save detected language to post meta
            if ($detection_result['language_code']) {
                update_post_meta($post_id, '_post2podcast_detected_language', $detection_result['language_code']);
                update_post_meta($post_id, '_post2podcast_detected_language_name', $detection_result['language_name']);

                // Also save suggested voices if available
                if (!empty($detection_result['suggested_voices'])) {
                    error_log('Post2Podcast: Suggested voices: ' . wp_json_encode($detection_result['suggested_voices']));
                }
            }

            wp_send_json_success([
                'detection_result' => $detection_result,
                'message' => 'Language detected successfully.'
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Error detecting language: ' . $e->getMessage()]);
        }
    }

    public function get_audio_url() {
        check_ajax_referer('post2podcast_settings_nonce', 'nonce');
    
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }
    
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    
        if (!$post_id) {
            wp_send_json_error(['message' => 'Invalid post ID.']);
        }
    
        $audio_url = get_post_meta($post_id, '_post2podcast_audio', true);
    
        if ($audio_url) {
            wp_send_json_success(['audio_url' => rtrim(esc_url($audio_url), '/')]);
        } else {
            wp_send_json_error(['message' => 'Audio not found.']);
        }
    }

    /**
     * True while options.php is saving the Post2Podcast settings form.
     */
    public static function is_settings_form_save() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has already verified the nonce.
        return isset($_POST['option_page']) && 'post2podcast_options' === $_POST['option_page'];
    }

    public function validate_options($input) {
        $valid = array();
        $options = get_option('post2podcast_options', array()); // Get existing options to preserve others
        if (!is_array($options)) {
            $options = array();
        }

        // Programmatic update_option() calls (subscription sync, the Welcome
        // screen toggle, ...) pass the complete array they want to store. The
        // checkbox rules below are for the settings form only: applied here they
        // would turn stored 0 values into 1 and drop keys, so keep such input as is.
        if (!self::is_settings_form_save()) {
            return is_array($input) ? $input : $options;
        }
        if (!is_array($input)) {
            $input = array();
        }

        // Self-hosted enabled
        $valid['self_hosted_enabled'] = isset($input['self_hosted_enabled']) ? 1 : 0;

        if ($valid['self_hosted_enabled']) {
            // API Base URL: required if self-hosted
            if (isset($input['api_base_url']) && !empty(trim($input['api_base_url']))) {
                $api_base_url = sanitize_url(trim($input['api_base_url']));
                if (filter_var($api_base_url, FILTER_VALIDATE_URL)) {
                    $valid['api_base_url'] = $api_base_url;
                } else {
                    add_settings_error('post2podcast_options', 'invalid_api_base_url', __('The API Base URL must be a valid URL.', 'post2podcast'));
                    $valid['api_base_url'] = $options['api_base_url'] ?? ''; 
                }
            } else {
                add_settings_error('post2podcast_options', 'missing_api_base_url', __('API Base URL is required when self-hosting is enabled.', 'post2podcast'));
                $valid['api_base_url'] = $options['api_base_url'] ?? ''; // Keep old value if input is missing/empty
            }

            // API Key: required if self-hosted (accept 'ollama' or API key format)
            if (isset($input['openai_api_key']) && !empty(trim($input['openai_api_key']))) {
                $valid['openai_api_key'] = sanitize_text_field(trim($input['openai_api_key']));
                // Accept 'ollama' as a special value, or standard API key formats (OpenAI: sk-, Kokoro: kok_)
                if ($valid['openai_api_key'] !== 'ollama' && !preg_match('/^(sk-|kok_)[a-zA-Z0-9]{20,}$/', $valid['openai_api_key'])) {
                    add_settings_error('post2podcast_options', 'invalid_openai_api_key', __('Invalid API key format. Use "ollama" for Ollama-only mode, or a valid API key (sk- or kok_).', 'post2podcast'));
                }
            } else {
                add_settings_error('post2podcast_options', 'missing_openai_api_key', __('API Key is required when self-hosting is enabled. Use "ollama" for Ollama+Kokoro setup.', 'post2podcast'));
                $valid['openai_api_key'] = $options['openai_api_key'] ?? ''; // Keep old value
            }

        } else {
            // If self-hosted is disabled, retain existing values for these fields
            $valid['api_base_url'] = isset($options['api_base_url']) ? $options['api_base_url'] : '';
            $valid['openai_api_key'] = isset($options['openai_api_key']) ? $options['openai_api_key'] : '';
        }

        $valid['elevenlabs_enabled'] = isset($input['elevenlabs_enabled']) ? 1 : 0;
        if (isset($input['elevenlabs_api_key'])) {
            $valid['elevenlabs_api_key'] = sanitize_text_field(trim($input['elevenlabs_api_key']));
        } else {
            $valid['elevenlabs_api_key'] = isset($options['elevenlabs_api_key']) ? $options['elevenlabs_api_key'] : '';
        }
        

        // WordPress Site URL - Default to site_url() if not provided
        if (isset($input['wordpress_site_url']) && !empty(trim($input['wordpress_site_url']))) {
            $wordpress_site_url = sanitize_url(trim($input['wordpress_site_url']));
            if (filter_var($wordpress_site_url, FILTER_VALIDATE_URL)) {
                $valid['wordpress_site_url'] = $wordpress_site_url;
            } else {
                $valid['wordpress_site_url'] = !empty($options['wordpress_site_url']) ? $options['wordpress_site_url'] : site_url(); 
            }
        } else {
            $valid['wordpress_site_url'] = !empty($options['wordpress_site_url']) ? $options['wordpress_site_url'] : site_url();
        }

        // Application Password - Save if provided
        if (isset($input['application_password']) && !empty(trim($input['application_password']))) {
            $valid['application_password'] = sanitize_text_field(trim($input['application_password']));
        } else {
            $valid['application_password'] = $options['application_password'] ?? '';
        }

        $valid['post2podcast_enable_bulk_generation'] = isset($input['post2podcast_enable_bulk_generation']) ? 1 : 0;
        $valid['post2podcast_enable_auto_generation'] = isset($input['post2podcast_enable_auto_generation']) ? 1 : 0;
        $valid['enable_download'] = isset($input['enable_download']) ? 1 : 0;
        $valid['enable_for_pages'] = isset($input['enable_for_pages']) ? 1 : 0;
        // These were rendered on the form but never saved before 1.6.0.
        $valid['disable_analytics'] = !empty($input['disable_analytics']) ? 1 : 0;
        $valid['show_transcript'] = !empty($input['show_transcript']) ? 1 : 0;
        // Structured data is on by default, so the stored flag is the inverse.
        $valid['disable_episode_schema'] = !empty($input['episode_schema']) ? 0 : 1;

        // Default Voices and Speakers
        if (isset($input['default_voice1'])) $valid['default_voice1'] = sanitize_text_field($input['default_voice1']);
        if (isset($input['default_voice2'])) $valid['default_voice2'] = sanitize_text_field($input['default_voice2']);
        if (isset($input['default_elevenlabs_voice1'])) $valid['default_elevenlabs_voice1'] = sanitize_text_field($input['default_elevenlabs_voice1']);
        if (isset($input['default_elevenlabs_voice2'])) $valid['default_elevenlabs_voice2'] = sanitize_text_field($input['default_elevenlabs_voice2']);
        if (isset($input['default_kokoro_voice1'])) $valid['default_kokoro_voice1'] = sanitize_text_field($input['default_kokoro_voice1']);
        if (isset($input['default_kokoro_voice2'])) $valid['default_kokoro_voice2'] = sanitize_text_field($input['default_kokoro_voice2']);
        if (isset($input['default_speaker1'])) $valid['default_speaker1'] = sanitize_textarea_field($input['default_speaker1']);
        if (isset($input['default_speaker2'])) $valid['default_speaker2'] = sanitize_textarea_field($input['default_speaker2']);

        
        return $valid;
    }

    public function get_credit_info() {
        check_ajax_referer('post2podcast_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Unauthorized']);
            return;
        }
        
        wp_send_json_success(['html' => $this->get_credits_info_html()]);
    }

    /**
     * Credit summary shown in the post editor's "Podcast Settings" box, with the
     * upgrade banner once a free user has used 7 or more free episodes.
     */
    public function get_credits_info_html() {
        $options = get_option('post2podcast_options');
        $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
        $user_id = get_current_user_id();

        ob_start();

        if ($self_hosted_enabled) {
            echo '<p><em>' . esc_html__('Self-hosted mode is active. Credit limits do not apply.', 'post2podcast') . '</em></p>';
        } else {
            $subscription_status = get_user_meta($user_id, '_post2podcast_subscription_status', true);
            $current_period_end = get_user_meta($user_id, '_post2podcast_current_period_end', true);
            $credits_remaining = get_user_meta($user_id, '_post2podcast_credits_remaining', true);
            $free_credits_used = get_user_meta($user_id, '_post2podcast_free_credits_used', true);
            if ($free_credits_used === '') $free_credits_used = 0;
            if ($credits_remaining === '') $credits_remaining = 0;

            if ($subscription_status === 'active' && $current_period_end && time() < $current_period_end) {
                // translators: %s: Number of credits remaining, wrapped in <strong>.
                echo '<p>' . sprintf(esc_html__('Credits remaining this month: %s/300', 'post2podcast'), '<strong>' . esc_html(intval($credits_remaining)) . '</strong>') . '</p>';
            } else {
                $free_credits_available = 10 - intval($free_credits_used);
                $credits_display_meta = $free_credits_available > 0 ? $free_credits_available : 0;
                // translators: %s: Number of free generations remaining, wrapped in <strong>.
                echo '<p>' . sprintf(esc_html__('Free generations remaining: %s/10.', 'post2podcast'), '<strong>' . esc_html(intval($credits_display_meta)) . '</strong>') . '</p>';
                $banner = class_exists('Post2Podcast_Onboarding') ? Post2Podcast_Onboarding::upgrade_banner_html('metabox') : '';
                if ($banner) {
                    echo wp_kses_post($banner);
                } elseif ($free_credits_available <= 0) {
                    echo '<p><a href="' . esc_url(admin_url('admin.php?page=post2podcast')) . '">' . esc_html__('Subscribe for more credits.', 'post2podcast') . '</a></p>';
                }
            }
        }

        return ob_get_clean();
    }

    public function sync_subscriptions_on_load() {
        if (current_user_can('manage_options') && isset($_GET['page']) && $_GET['page'] === 'post2podcast') {
            $api = new Post2Podcast_API();
            $api->sync_active_subscriptions();
            
            // Auto-check whitelist status and update options
            $site_url = site_url();
            $is_whitelisted = $api->check_whitelist_status($site_url);
            $this->is_whitelisted = $is_whitelisted;
            
            $options = get_option('post2podcast_options', array());
            $changed = false;
            
            if ($is_whitelisted) {
                // Automatically enable "self-hosted" logic for whitelisted sites
                if (!isset($options['self_hosted_enabled']) || !$options['self_hosted_enabled']) {
                    $options['self_hosted_enabled'] = 1;
                    $changed = true;
                }
                // Ensure we use the default API URL which handles the whitelist
                if (!isset($options['api_base_url']) || $options['api_base_url'] !== 'https://post2podcast.fly.dev') {
                    $options['api_base_url'] = 'https://post2podcast.fly.dev';
                    $changed = true;
                }
                // Set a dummy key since the backend handles it via whitelist
                if (!isset($options['openai_api_key']) || $options['openai_api_key'] !== 'ollama') {
                    $options['openai_api_key'] = 'ollama';
                    $changed = true;
                }
            } else {
                // Ensure non-whitelisted sites never have self_hosted_enabled active
                if (isset($options['self_hosted_enabled']) && $options['self_hosted_enabled']) {
                    $options['self_hosted_enabled'] = 0;
                    $changed = true;
                }
            }
            
            if ($changed) {
                update_option('post2podcast_options', $options);
            }
        }
    }

    /**
     * Check if the current user has credits available for generation
     * 
     * @return array Array with 'can_generate' boolean and 'message' string
     */
    public function check_user_credits() {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return array(
                'can_generate' => false,
                'message' => __('User not logged in.', 'post2podcast'),
                'credits_remaining' => 0
            );
        }

        // Check if self-hosted is configured (unlimited credits for whitelisted sites)
        $options = get_option('post2podcast_options');
        $self_hosted_api_key = isset($options['openai_api_key']) ? $options['openai_api_key'] : '';
        $self_hosted_server_url = isset($options['api_base_url']) ? $options['api_base_url'] : '';
        $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];
        $is_self_hosted_configured = $this->is_whitelisted && $self_hosted_enabled && !empty($self_hosted_api_key) && !empty($self_hosted_server_url);

        if ($is_self_hosted_configured) {
            return array(
                'can_generate' => true,
                'message' => '',
                'credits_remaining' => PHP_INT_MAX // Unlimited
            );
        }

        $subscription_status = get_user_meta($user_id, '_post2podcast_subscription_status', true);
        $current_period_end = get_user_meta($user_id, '_post2podcast_current_period_end', true);
        $credits_remaining = get_user_meta($user_id, '_post2podcast_credits_remaining', true);
        $free_credits_used = get_user_meta($user_id, '_post2podcast_free_credits_used', true);

        if ($free_credits_used === '') $free_credits_used = 0;
        if ($credits_remaining === '') $credits_remaining = 0;

        // Check PRO subscription first
        if ($subscription_status === 'active' && $current_period_end && time() < $current_period_end) {
            if (intval($credits_remaining) > 0) {
                return array(
                    'can_generate' => true,
                    'message' => '',
                    'credits_remaining' => intval($credits_remaining)
                );
            } else {
                return array(
                    'can_generate' => false,
                    'message' => __('You have no remaining credits for this billing period. Please wait for your next renewal or contact support.', 'post2podcast'),
                    'credits_remaining' => 0
                );
            }
        } else {
            // Check free tier credits
            $free_credits_available = 10 - intval($free_credits_used);
            if ($free_credits_available > 0) {
                return array(
                    'can_generate' => true,
                    'message' => '',
                    'credits_remaining' => $free_credits_available
                );
            } else {
                return array(
                    'can_generate' => false,
                    'message' => __('You have used all your free credits. Please subscribe for more.', 'post2podcast'),
                    'credits_remaining' => 0
                );
            }
        }
    }
    public function bulk_start_generation() {
        check_ajax_referer('post2podcast_settings_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', $_POST['post_ids']) : array();
        if (empty($post_ids)) {
            wp_send_json_error(array('message' => 'No post IDs provided.'), 400);
        }

        foreach ($post_ids as $post_id) {
            update_post_meta($post_id, '_post2podcast_generation_status', 'queued');
            wp_schedule_single_event(time(), 'post2podcast_initiate_generation', array($post_id));
        }

        wp_send_json_success(array('message' => 'Bulk generation started.'));
    }

    public function bulk_get_status() {
        check_ajax_referer('post2podcast_settings_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', $_POST['post_ids']) : array();
        if (empty($post_ids)) {
            wp_send_json_error(array('message' => 'No post IDs provided.'), 400);
        }

        $api = new Post2Podcast_API();
        $statuses = array();
        foreach ($post_ids as $post_id) {
            // Use the API method to check remote status if needed
            $status = $api->check_generation_status($post_id);
            $error = get_post_meta($post_id, '_post2podcast_generation_error', true);
            $audio_url = get_post_meta($post_id, '_post2podcast_audio', true);
            $statuses[$post_id] = array(
                'status' => $status,
                'error' => $error,
                'audio_url' => $audio_url,
            );
        }

        wp_send_json_success(array('statuses' => $statuses));
    }
}
