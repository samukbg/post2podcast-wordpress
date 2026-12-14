<?php
/**
 * Handles API interactions with the Text to Podcast API server.
 */
class Post2Podcast_API {
    private $api_base;
    private $audio_format = 'mp3';
    private $polling_interval = 5; // Seconds between status checks

    public function __construct() {
        // Register new AJAX actions for polling
        add_action('wp_ajax_post2podcast_start_audio_generation', array($this, 'ajax_start_audio_generation'));
        add_action('wp_ajax_post2podcast_get_generation_status', array($this, 'ajax_get_generation_status'));
        add_action('post2podcast_initiate_generation', array($this, 'initiate_generation'), 10, 1);
    }
    
    /**
     * Returns the best email to send with a generation request so the backend
     * can match this site's active subscription. Falls back gracefully when
     * posts are authored by non-subscriber users (contributors, editors).
     */
    private function resolve_subscriber_email($post = null) {
        // 1. Any WP user on this site with an active local subscription record.
        $subscribers = get_users(array(
            'meta_key'   => '_post2podcast_subscription_status',
            'meta_value' => 'active',
            'number'     => 1,
            'fields'     => array('ID', 'user_email'),
        ));
        if (!empty($subscribers) && !empty($subscribers[0]->user_email)) {
            return $subscribers[0]->user_email;
        }

        // 2. First administrator (typical site owner / Stripe customer).
        $admins = get_users(array(
            'role'    => 'administrator',
            'number'  => 1,
            'orderby' => 'ID',
            'order'   => 'ASC',
            'fields'  => array('ID', 'user_email'),
        ));
        if (!empty($admins) && !empty($admins[0]->user_email)) {
            return $admins[0]->user_email;
        }

        // 3. Current user (useful in AJAX context).
        $current_user = wp_get_current_user();
        if ($current_user && !empty($current_user->user_email)) {
            return $current_user->user_email;
        }

        // 4. Post author.
        if ($post && !empty($post->post_author)) {
            $author_email = get_the_author_meta('user_email', $post->post_author);
            if (!empty($author_email)) {
                return $author_email;
            }
        }

        // 5. WordPress admin email option as a last resort.
        $site_admin = get_option('admin_email');
        return !empty($site_admin) ? $site_admin : 'unknown';
    }

    /**
     * AJAX handler to start the audio generation job.
     */
    private function _start_generation($post_id, $custom_content = null) {
        try {
            $post = get_post($post_id);
            if (!$post && empty($custom_content)) throw new Exception('Post not found.');

            $raw_content = !empty($custom_content) ? $custom_content : ($post ? $post->post_content : '');
            $content = class_exists('Post2Podcast') ? Post2Podcast::clean_post_content_for_podcast($raw_content) : $raw_content;
            $clean_content = wp_strip_all_tags($content);
            if (empty(trim($clean_content))) {
                // Fall back to the raw post content if aggressive cleaning stripped everything.
                $raw_check = wp_strip_all_tags($raw_content);
                if (!empty(trim($raw_check))) {
                    $content = $raw_content;
                    $clean_content = $raw_check;
                } else {
                    throw new Exception('The post content is empty. Please add some text to the post before generating a podcast.');
                }
            }

            // If we received live editor content for a draft/auto-draft post, save it to the post as well
            if (!empty($custom_content) && $post && ($post->post_status === 'auto-draft' || $post->post_status === 'draft')) {
                wp_update_post(array(
                    'ID' => $post_id,
                    'post_content' => $custom_content
                ));
            }

            $options = get_option('post2podcast_options', array());
            $this->api_base = $this->get_api_base_url($options);
            $url = $this->api_base . '/generate-async';

            $elevenlabs_enabled = isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled'];
            
            $default_voice1 = $elevenlabs_enabled ? 
                (isset($options['default_elevenlabs_voice1']) && !empty($options['default_elevenlabs_voice1']) ? $options['default_elevenlabs_voice1'] : 'U1me6X0sIhQz6nAjDuVU') : 
                (isset($options['default_kokoro_voice1']) && !empty($options['default_kokoro_voice1']) ? $options['default_kokoro_voice1'] : 'af_heart');
                
            $default_voice2 = $elevenlabs_enabled ? 
                (isset($options['default_elevenlabs_voice2']) && !empty($options['default_elevenlabs_voice2']) ? $options['default_elevenlabs_voice2'] : 'pNInz6obpgDQGcFmaJgB') : 
                (isset($options['default_kokoro_voice2']) && !empty($options['default_kokoro_voice2']) ? $options['default_kokoro_voice2'] : 'am_michael');

            $default_speaker1 = isset($options['default_speaker1']) && !empty($options['default_speaker1']) ? $options['default_speaker1'] : 'Speak in an emotive and friendly tone.';
            $default_speaker2 = isset($options['default_speaker2']) && !empty($options['default_speaker2']) ? $options['default_speaker2'] : 'Speak in a friendly, but serious tone.';

            // Prefer the site's actual subscriber account so the backend can match the subscription,
            // instead of the post author (who may be a contributor / editor without a subscription).
            $user_email = $this->resolve_subscriber_email($post);

            $payload = array(
                'post_content' => $content,
                'voice1' => get_post_meta($post_id, '_post2podcast_voice1', true) ?: $default_voice1,
                'voice2' => get_post_meta($post_id, '_post2podcast_voice2', true) ?: $default_voice2,
                'speaker1_instructions' => get_post_meta($post_id, '_post2podcast_speaker1', true) ?: $default_speaker1,
                'speaker2_instructions' => get_post_meta($post_id, '_post2podcast_speaker2', true) ?: $default_speaker2,
                'wp_user_email' => $user_email,
                'wp_site_url' => site_url(),
                'language' => get_post_meta($post_id, '_post2podcast_manual_language', true) ?: null,
                'elevenlabs_api_key' => isset($options['elevenlabs_api_key']) ? $options['elevenlabs_api_key'] : null
            );

            $response = wp_remote_post($url, array(
                'method' => 'POST',
                'timeout' => 300,
                'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                'body' => json_encode($payload),
            ));

            if (is_wp_error($response)) {
                throw new Exception('Failed to connect to generation server: ' . $response->get_error_message());
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            $response_code = wp_remote_retrieve_response_code($response);
            if ($response_code >= 400) {
                $detail = isset($data['detail']) ? $data['detail'] : 'Unknown error';
                if ($response_code === 402) {
                    // The backend did not match an active subscription for this site/user.
                    // Try to resync so the next attempt succeeds without the user having to
                    // open the settings page manually.
                    try { $this->sync_active_subscriptions(); } catch (Exception $sync_e) {}
                    throw new Exception('Could not verify subscription credits for this site. Open Post-to-Podcast settings to re-sync your account, then try again. (' . $detail . ')');
                }
                throw new Exception('API Error: ' . $detail);
            }

            if (!isset($data['job_id'])) {
                throw new Exception('Invalid response from server, no job_id received.');
            }

            update_post_meta($post_id, '_post2podcast_py_job_id', $data['job_id']);
            if (isset($data['machine_id'])) {
                update_post_meta($post_id, '_post2podcast_machine_id', $data['machine_id']);
            }
            update_post_meta($post_id, '_post2podcast_generation_status', 'processing');

            return true;

        } catch (Exception $e) {
            update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
            update_post_meta($post_id, '_post2podcast_generation_error', $e->getMessage());
            return $e;
        }
    }

    /**
     * AJAX handler to start the audio generation job.
     */
    public function ajax_start_audio_generation() {
        check_ajax_referer('post2podcast_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error(array('message' => 'Invalid post ID. Please save the post first.'), 400);
        }
        
        // Set initial status
        update_post_meta($post_id, '_post2podcast_generation_status', 'starting');
        delete_post_meta($post_id, '_post2podcast_generation_error');
        delete_post_meta($post_id, '_post2podcast_py_job_id');

        if (isset($_POST['voice1'])) {
            $voice1 = sanitize_text_field(wp_unslash($_POST['voice1']));
            update_post_meta($post_id, '_post2podcast_voice1', $voice1);
            
            $options = get_option('post2podcast_options');
            if (isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled']) {
                update_post_meta($post_id, '_post2podcast_elevenlabs_voice1', $voice1);
            } else {
                update_post_meta($post_id, '_post2podcast_kokoro_voice1', $voice1);
            }
        }
        if (isset($_POST['voice2'])) {
            $voice2 = sanitize_text_field(wp_unslash($_POST['voice2']));
            update_post_meta($post_id, '_post2podcast_voice2', $voice2);
            
            $options = get_option('post2podcast_options');
            if (isset($options['elevenlabs_enabled']) && $options['elevenlabs_enabled']) {
                update_post_meta($post_id, '_post2podcast_elevenlabs_voice2', $voice2);
            } else {
                update_post_meta($post_id, '_post2podcast_kokoro_voice2', $voice2);
            }
        }

        $custom_content = isset($_POST['post_content']) ? wp_unslash($_POST['post_content']) : null;
        $result = $this->_start_generation($post_id, $custom_content);

        if ($result === true) {
            wp_send_json_success(array('message' => 'Audio generation started.', 'post_id' => $post_id));
        } else {
            wp_send_json_error(array('message' => $result->getMessage()));
        }
    }

    /**
     * Initiates the generation job with the Python backend.
     */
    public function initiate_generation($post_id) {
        $this->_start_generation($post_id);
    }
    /**
     * Finalizes the audio generation process once polling is complete.
     */
    private function finalize_generation($post_id, $data) {
        if (!isset($data['audio_content']) || !isset($data['filename'])) {
            update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
            update_post_meta($post_id, '_post2podcast_generation_error', 'Completed job is missing audio data.');
            return;
        }

        $audio_content = base64_decode($data['audio_content']);
        if ($audio_content === false) {
            update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
            update_post_meta($post_id, '_post2podcast_generation_error', 'Failed to decode base64 audio content.');
            return;
        }

        $upload_dir_info = wp_upload_dir();
        $audio_dir = $upload_dir_info['basedir'] . '/post2podcast';
        if (!file_exists($audio_dir)) {
            wp_mkdir_p($audio_dir);
        }
        $filename = sanitize_file_name($data['filename']);
        $filepath = $audio_dir . '/' . $filename;
        
        if (file_put_contents($filepath, $audio_content) === false) {
            update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
            update_post_meta($post_id, '_post2podcast_generation_error', 'Failed to write audio file to disk.');
            return;
        }
        
        $audio_url = $upload_dir_info['baseurl'] . '/post2podcast/' . $filename;

        $history = get_post_meta($post_id, '_post2podcast_history', true);
        if (!is_array($history)) {
            $history = array();
            // If there's an existing audio without history, we don't necessarily know its date, 
            // but we'll just track new ones going forward.
        }
        
        $transcript = isset($data['transcript']) ? $data['transcript'] : '';
        
        $history[] = array(
            'timestamp' => time(),
            'audio_url' => $audio_url,
            'audio_file' => $filepath,
            'transcript' => $transcript
        );
        
        update_post_meta($post_id, '_post2podcast_history', $history);

        update_post_meta($post_id, '_post2podcast_audio', $audio_url);
        update_post_meta($post_id, '_post2podcast_audio_file', $filepath);
        update_post_meta($post_id, '_post2podcast_generation_status', 'completed');
        
        if (!empty($transcript)) {
            update_post_meta($post_id, '_post2podcast_transcript', $transcript);
        }
        
        // Decrement credits
        $user_id = get_post_field('post_author', $post_id);
        if ($user_id) {
            $sub_status = get_user_meta($user_id, '_post2podcast_subscription_status', true);
            $period_end = get_user_meta($user_id, '_post2podcast_current_period_end', true);
            
            if ($sub_status === 'active' && $period_end && time() < intval($period_end)) {
                $rem = get_user_meta($user_id, '_post2podcast_credits_remaining', true);
                $rem_val = ($rem === '' || $rem === false) ? 300 : intval($rem);
                update_user_meta($user_id, '_post2podcast_credits_remaining', max(0, $rem_val - 1));
            } else {
                $free_credits_used = get_user_meta($user_id, '_post2podcast_free_credits_used', true) ?: 0;
                update_user_meta($user_id, '_post2podcast_free_credits_used', intval($free_credits_used) + 1);
            }
        }
    }
    
    /**
     * AJAX handler to poll for the status of the generation job from the frontend.
     */
    public function check_generation_status($post_id) {
        $status = get_post_meta($post_id, '_post2podcast_generation_status', true);

        if ($status === 'processing') {
            $job_id = get_post_meta($post_id, '_post2podcast_py_job_id', true);
            if (!$job_id) {
                $status = 'failed';
                update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
                update_post_meta($post_id, '_post2podcast_generation_error', 'Python job ID not found.');
            } else {
                try {
                    $options = get_option('post2podcast_options', array());
                    $this->api_base = $this->get_api_base_url($options);
                    $url = $this->api_base . '/job-status/' . $job_id;

                    $machine_id = get_post_meta($post_id, '_post2podcast_machine_id', true);
                    $args = array('timeout' => 30);
                    if ($machine_id) {
                        $args['headers'] = array('fly-force-instance-id' => $machine_id);
                    }
                    $response = wp_remote_get($url, $args);

                    if (!is_wp_error($response)) {
                        $body = wp_remote_retrieve_body($response);
                        $data = json_decode($body, true);
                        
                        if (wp_remote_retrieve_response_code($response) < 400) {
                            $backend_status = $data['status'] ?? 'unknown';

                            if ($backend_status === 'completed') {
                                $this->finalize_generation($post_id, $data);
                                $status = 'completed';
                            } elseif ($backend_status === 'failed') {
                                $status = 'failed';
                                update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
                                update_post_meta($post_id, '_post2podcast_generation_error', $data['message'] ?? 'Generation failed on the server.');
                            }
                        }
                    }
                } catch (Exception $e) {
                    $status = 'failed';
                    update_post_meta($post_id, '_post2podcast_generation_status', 'failed');
                    update_post_meta($post_id, '_post2podcast_generation_error', $e->getMessage());
                }
            }
        }
        return $status;
    }

    /**
     * AJAX handler to poll for the status of the generation job from the frontend.
     */
    public function ajax_get_generation_status() {
        check_ajax_referer('post2podcast_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id) {
            wp_send_json_error(array('message' => 'Invalid post ID.'), 400);
        }

        $status = $this->check_generation_status($post_id);

        $response = array('status' => $status);

        if ($status === 'completed') {
            $response['audio_url'] = get_post_meta($post_id, '_post2podcast_audio', true);
            $transcript = get_post_meta($post_id, '_post2podcast_transcript', true);
            $response['has_transcript'] = !empty($transcript);
            $response['transcript_url'] = admin_url('admin-ajax.php?action=post2podcast_download_transcript&post_id=' . $post_id);
        } elseif ($status === 'failed') {
            $response['error'] = get_post_meta($post_id, '_post2podcast_generation_error', true);
        }

        wp_send_json_success($response);
    }
    
    private function return_bytes($val) {
        if (empty($val)) return 0;
        $val = trim($val);
        $last = strtolower($val[strlen($val)-1]);
        $val = (int) $val;
        switch($last) {
            case 'g': $val *= 1024;
            case 'm': $val *= 1024;
            case 'k': $val *= 1024;
        }
        return $val;
    }


    private function get_api_base_url($options) {
        if (isset($options['self_hosted_enabled']) && $options['self_hosted_enabled'] && !empty($options['api_base_url'])) {
            return rtrim($options['api_base_url'], '/');
        }
        return 'https://post2podcast.fly.dev'; // Default Post2Podcast server
    }


    public function sync_active_subscriptions() {
        $options = get_option('post2podcast_options');
        $this->api_base = $this->get_api_base_url($options);
        $url = $this->api_base . '/sync-subscriptions';

        $current_user = wp_get_current_user();
        $target_user_id = ($current_user && $current_user->exists()) ? $current_user->ID : get_current_user_id();
        if (!$target_user_id) {
            $target_user_id = 1;
        }

        $user_email = ($current_user && $current_user->exists()) ? $current_user->user_email : get_option('admin_email');

        $payload = array(
            'site_url' => site_url(),
            'user_email' => $user_email,
            'user_id' => strval($target_user_id),
        );

        $response = wp_remote_post($url, array(
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => wp_json_encode($payload),
        ));

        if (is_wp_error($response)) {
            return new WP_Error('sync_failed', 'Failed to connect to the API server.');
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // 1. Direct subscription match returned from server
        if (!empty($data['subscription']) && !empty($data['subscription']['status'])) {
            $sub = $data['subscription'];
            $sub_status = sanitize_text_field($sub['status']);
            
            if (in_array($sub_status, array('active', 'lifetime', 'trialing'), true)) {
                update_user_meta($target_user_id, '_post2podcast_subscription_status', 'active');
                
                if (!empty($sub['stripe_subscription_id'])) {
                    $sub_id = sanitize_text_field($sub['stripe_subscription_id']);
                    update_user_meta($target_user_id, '_post2podcast_subscription_id', $sub_id);
                    update_user_meta($target_user_id, '_post2podcast_stripe_subscription_id', $sub_id);
                }
                if (!empty($sub['stripe_customer_id'])) {
                    update_user_meta($target_user_id, '_post2podcast_stripe_customer_id', sanitize_text_field($sub['stripe_customer_id']));
                }
                
                $old_period_end = intval(get_user_meta($target_user_id, '_post2podcast_current_period_end', true));
                $new_period_end = !empty($sub['current_period_end']) ? intval($sub['current_period_end']) : 0;
                
                if ($new_period_end > 0) {
                    update_user_meta($target_user_id, '_post2podcast_current_period_end', $new_period_end);
                }
                
                $credits_remaining = get_user_meta($target_user_id, '_post2podcast_credits_remaining', true);
                
                // If a new monthly period started in Stripe ($new_period_end > $old_period_end) OR credits missing/low
                if (($new_period_end > 0 && $new_period_end > $old_period_end) || $credits_remaining === '' || $credits_remaining === false || intval($credits_remaining) <= 10) {
                    update_user_meta($target_user_id, '_post2podcast_credits_remaining', 300);
                }
                
                delete_user_meta($target_user_id, '_post2podcast_free_credits_used');
            }
        }

        // Ensure active_subscriptions is an array
        $active_subscription_ids = isset($data['active_subscriptions']) && is_array($data['active_subscriptions']) ? $data['active_subscriptions'] : [];
        
        // Check users with stored subscription IDs
        $users = get_users(array('meta_key' => '_post2podcast_subscription_id'));
        if (empty($users)) {
            $users = get_users(array('meta_key' => '_post2podcast_stripe_subscription_id'));
        }

        foreach ($users as $user) {
            $user_subscription_id = get_user_meta($user->ID, '_post2podcast_subscription_id', true);
            if (empty($user_subscription_id)) {
                $user_subscription_id = get_user_meta($user->ID, '_post2podcast_stripe_subscription_id', true);
            }
            $current_status = get_user_meta($user->ID, '_post2podcast_subscription_status', true);
            
            if (empty($user_subscription_id)) {
                continue;
            }
            
            if (in_array($user_subscription_id, $active_subscription_ids)) {
                update_user_meta($user->ID, '_post2podcast_subscription_status', 'active');
                update_user_meta($user->ID, '_post2podcast_subscription_id', $user_subscription_id);
                update_user_meta($user->ID, '_post2podcast_stripe_subscription_id', $user_subscription_id);
                
                if ($current_status !== 'active') {
                    $current_period_end = get_user_meta($user->ID, '_post2podcast_current_period_end', true);
                    if ($current_period_end && time() < $current_period_end) {
                        $credits_remaining = get_user_meta($user->ID, '_post2podcast_credits_remaining', true);
                        if (empty($credits_remaining) || $credits_remaining < 1 || $credits_remaining == 10) {
                            update_user_meta($user->ID, '_post2podcast_credits_remaining', 300);
                        }
                    }
                }
            } else {
                if (strpos($user_subscription_id, 'sub_manual_') === 0) {
                    continue;
                }

                update_user_meta($user->ID, '_post2podcast_subscription_status', 'inactive');
                delete_user_meta($user->ID, '_post2podcast_current_period_end');
                delete_user_meta($user->ID, '_post2podcast_credits_remaining');
                delete_user_meta($user->ID, '_post2podcast_stripe_customer_id');
                delete_user_meta($user->ID, '_post2podcast_subscription_id');
                delete_user_meta($user->ID, '_post2podcast_stripe_subscription_id');

                if ($current_status === 'active') {
                    delete_user_meta($user->ID, '_post2podcast_free_credits_used');
                }
            }
        }

        return true;
    }
    
    private function format_duration($seconds) {
        $minutes = floor($seconds / 60);
        $remaining_seconds = $seconds % 60;
        return sprintf('%d min %02d sec', $minutes, $remaining_seconds);
    }
    
    public function prepare_content_public($content, $speaker1 = '', $speaker2 = '') { 
        $content = wp_strip_all_tags($content);
        $content = trim($content);
        $paragraphs = preg_split('/(?<=[.!?])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $formatted_content = '';
        $current_speaker = 1;
        foreach ($paragraphs as $sentence) {
            $sentence = trim($sentence);
            if (empty($sentence)) continue;
            $speaker = ($current_speaker % 2 == 1) ? 'SPEAKER_1' : 'SPEAKER_2';
            $formatted_content .= "\n\n$speaker: $sentence";
            $current_speaker++;
        }
        $formatted_content = "SPEAKER_1_INSTRUCTION: $speaker1\nSPEAKER_2_INSTRUCTION: $speaker2\n" . $formatted_content;
        return trim($formatted_content);
    }

    private function prepare_content($content, $speaker1 = '', $speaker2 = '') {
        return $this->prepare_content_public($content, $speaker1, $speaker2);
    }

    public function check_whitelist_status($site_url) {
        // ALWAYS check whitelist status against the central Post2Podcast server
        $whitelist_api_base = 'https://post2podcast.fly.dev';
        
        // Strip www. to ensure consistent whitelist matching across all sites
        $normalized_site_url = preg_replace('#^https?://(?:www\.)?#i', 'https://', $site_url);
        
        $url = add_query_arg('site_url', urlencode($normalized_site_url), $whitelist_api_base . '/whitelist/check');

        $response = wp_remote_get($url, array('timeout' => 15));

        if (is_wp_error($response)) {
            // In case of error, default to not whitelisted for security
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        return isset($data['is_whitelisted']) && $data['is_whitelisted'];
    }
}
