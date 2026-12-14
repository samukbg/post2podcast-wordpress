<?php
/**
 * Plugin Name: Post2Podcast – AI Podcast Generator & Text to Speech
 * Plugin URI: https://post2podcast.xyz/
 * Description: Turn each post into a two-host AI podcast episode, with an audio player and a podcast feed for Spotify and Apple Podcasts.
 * Version: 1.6.0
 * Author: Samuel Bezerra
 * Author URI: https://github.com/samukbg
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: post2podcast
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Define plugin constants
define('POST2PODCAST_VERSION', '1.6.0');
define('POST2PODCAST_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('POST2PODCAST_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include required files
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast.php';
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-admin.php';
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-api.php';
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-analytics.php';
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-feed.php';
require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-onboarding.php';
if (file_exists(POST2PODCAST_PLUGIN_DIR . 'includes/upgrade.php')) {
    require_once POST2PODCAST_PLUGIN_DIR . 'includes/upgrade.php';
}

// Plugin activation hook
register_activation_hook(__FILE__, 'post2podcast_activate');
function post2podcast_activate() {
    require_once POST2PODCAST_PLUGIN_DIR . 'includes/class-post2podcast-analytics.php';
    $analytics = new Post2Podcast_Analytics();
    $analytics->install_table();

    // The podcast feed's rewrite rules are flushed once on the next normal
    // request, after the feed has been registered (see Post2Podcast_Feed).
    delete_option('post2podcast_rewrite_version');
}

// Plugin deactivation hook: drop the stored rewrite rules so WordPress rebuilds
// them without the podcast feed on the next request.
register_deactivation_hook(__FILE__, 'post2podcast_deactivate');
function post2podcast_deactivate() {
    delete_option('post2podcast_rewrite_version');
    delete_option('rewrite_rules');
}

// Initialize the plugin
function post2podcast_init() {
    $plugin = new Post2Podcast();
    $plugin->run();
}
add_action('plugins_loaded', 'post2podcast_init');



add_action('post2podcast_generate_podcast_cron', 'post2podcast_do_generate_podcast_cron', 10, 1);
function post2podcast_do_generate_podcast_cron($post_id) {
    error_log("Post2Podcast: Starting auto-generation cron job for post {$post_id}");

    $options = get_option('post2podcast_options');
    $self_hosted_enabled = isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'];

    // Check credits for auto-generation (only for hosted service). Look across
    // any admin / subscriber on the site rather than just the first admin so
    // auto-generation does not get silently skipped when the subscription is
    // owned by a user other than the first administrator.
    if (!$self_hosted_enabled && !post2podcast_site_can_generate()) {
        error_log("Post2Podcast: Auto-generation skipped for post {$post_id} - no credits available on any admin/subscriber account.");
        return;
    }

    $api = new Post2Podcast_API();
    $api->initiate_generation($post_id);
}

/**
 * Returns true when the site has at least one user with available credits for
 * generation (active subscription with credits remaining, or free-tier credits).
 */
function post2podcast_site_can_generate() {
    $active_subscribers = get_users(array(
        'meta_key'   => '_post2podcast_subscription_status',
        'meta_value' => 'active',
        'number'     => -1,
    ));
    foreach ($active_subscribers as $user) {
        $period_end = get_user_meta($user->ID, '_post2podcast_current_period_end', true);
        $credits    = get_user_meta($user->ID, '_post2podcast_credits_remaining', true);
        if ($period_end && time() < intval($period_end) && intval($credits) > 0) {
            return true;
        }
    }

    $admin_users = get_users(array('role' => 'administrator', 'number' => -1));
    foreach ($admin_users as $user) {
        $free_used = get_user_meta($user->ID, '_post2podcast_free_credits_used', true);
        $free_used = ($free_used === '' || $free_used === false) ? 0 : intval($free_used);
        if ($free_used < 10) {
            return true;
        }
    }

    return false;
}

add_action('publish_post', 'post2podcast_auto_generate_podcast', 10, 2);
function post2podcast_auto_generate_podcast($post_id, $post) {
    // Skip if audio already exists or is in progress
    $existing_audio = get_post_meta($post_id, '_post2podcast_audio', true);
    $status = get_post_meta($post_id, '_post2podcast_generation_status', true);
    
    if (!empty($existing_audio) || in_array($status, ['queued', 'starting', 'processing', 'completed'])) {
        return;
    }
    
    $options = get_option('post2podcast_options');
    if (isset($options['post2podcast_enable_auto_generation']) && $options['post2podcast_enable_auto_generation']) {
        wp_schedule_single_event(time(), 'post2podcast_generate_podcast_cron', array($post_id));
    }
}

add_filter('cron_schedules', 'post2podcast_add_cron_interval');
function post2podcast_add_cron_interval($schedules) {
    $schedules['five_minutes'] = array(
        'interval' => 300,
        'display'  => esc_html__('Every Five Minutes'),
    );
    return $schedules;
}

add_action('wp', 'post2podcast_schedule_cron_jobs');
function post2podcast_schedule_cron_jobs() {
    if (!wp_next_scheduled('post2podcast_check_auto_generation_status')) {
        wp_schedule_event(time(), 'five_minutes', 'post2podcast_check_auto_generation_status');
    }
}

add_action('post2podcast_check_auto_generation_status', 'post2podcast_check_auto_generation_status_callback');
function post2podcast_check_auto_generation_status_callback() {
    $options = get_option('post2podcast_options');
    $post_types = array('post');
    if (isset($options['enable_for_pages']) && $options['enable_for_pages']) {
        $post_types[] = 'page';
    }

    $args = array(
        'post_type' => $post_types,
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'key' => '_post2podcast_generation_status',
                'value' => 'processing',
                'compare' => '=',
            ),
            array(
                'key' => '_post2podcast_generation_status',
                'value' => 'queued',
                'compare' => '=',
            ),
        ),
        'fields' => 'ids',
    );
    $posts = get_posts($args);

    if (!empty($posts)) {
        $api = new Post2Podcast_API();
        foreach ($posts as $post_id) {
            $api->check_generation_status($post_id);
        }
    }
}

