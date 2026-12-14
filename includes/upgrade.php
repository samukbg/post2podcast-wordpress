<?php
// Functions for handling plugin upgrades.

/**
 * Check if there are any pending jobs and reschedule them.
 *
 * This function is called when the plugin is updated.
 */
function post2podcast_upgrade() {
    $last_version = get_option('post2podcast_version', '1.0.0');
    if (version_compare($last_version, POST2PODCAST_VERSION, '<')) {
        $options = get_option('post2podcast_options');
        $post_types = array('post');
        if (isset($options['enable_for_pages']) && $options['enable_for_pages']) {
            $post_types[] = 'page';
        }

        // Reschedule any pending jobs.
        $args = array(
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'meta_query' => array(
                array(
                    'key' => '_post2podcast_generation_status',
                    'value' => 'processing',
                    'compare' => '=',
                ),
            ),
            'fields' => 'ids',
        );
        $posts = get_posts($args);
        foreach ($posts as $post_id) {
            // For each post that was processing, we need to restart the polling.
            // The job should still be running on the python side.
            // We can't easily restart the client-side polling, so the user will have to reopen the post edit page.
            // We can, however, change the status to 'starting' so that the user knows that something is happening.
            update_post_meta($post_id, '_post2podcast_generation_status', 'starting');
        }
        update_option('post2podcast_version', POST2PODCAST_VERSION);
    }
}
add_action('plugins_loaded', 'post2podcast_upgrade');
