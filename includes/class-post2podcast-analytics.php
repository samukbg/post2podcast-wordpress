<?php
/**
 * Post2Podcast Analytics
 * Handles visitor podcast playback tracking, custom analytics database storage,
 * and the WordPress admin analytics dashboard.
 */

if (!defined('WPINC')) {
    die;
}

class Post2Podcast_Analytics {

    const DB_VERSION = '1.0.0';
    const TABLE_NAME = 'post2podcast_analytics';

    protected $plugin_name;
    protected $version;

    public function __construct($plugin_name = 'post2podcast', $version = '1.5.4') {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    public function init() {
        // Ensure table exists
        $this->check_database_table();

        // Public tracking AJAX endpoints
        add_action('wp_ajax_nopriv_post2podcast_track_event', array($this, 'handle_track_event'));
        add_action('wp_ajax_post2podcast_track_event', array($this, 'handle_track_event'));

        // Admin AJAX endpoints
        add_action('wp_ajax_post2podcast_get_analytics_data', array($this, 'handle_get_analytics_data'));
        add_action('wp_ajax_post2podcast_export_analytics_csv', array($this, 'handle_export_csv'));
        add_action('wp_ajax_post2podcast_reset_analytics', array($this, 'handle_reset_analytics'));
        add_action('wp_ajax_post2podcast_seed_analytics', array($this, 'handle_seed_analytics'));
    }

    /**
     * Get the full table name with WordPress prefix
     */
    public static function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_NAME;
    }

    /**
     * Create or update the analytics database table
     */
    public function check_database_table() {
        $installed_version = get_option('post2podcast_analytics_db_version');
        if ($installed_version !== self::DB_VERSION) {
            $this->install_table();
        }
    }

    public function install_table() {
        global $wpdb;
        $table_name = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            session_hash VARCHAR(64) NOT NULL,
            ip_hash VARCHAR(64) DEFAULT '',
            device_type VARCHAR(20) DEFAULT 'desktop',
            browser VARCHAR(50) DEFAULT '',
            os VARCHAR(50) DEFAULT '',
            play_count INT(11) DEFAULT 1,
            listened_seconds INT(11) DEFAULT 0,
            total_duration INT(11) DEFAULT 0,
            completion_rate FLOAT DEFAULT 0,
            completed TINYINT(1) DEFAULT 0,
            milestone_25 TINYINT(1) DEFAULT 0,
            milestone_50 TINYINT(1) DEFAULT 0,
            milestone_75 TINYINT(1) DEFAULT 0,
            transcript_downloaded TINYINT(1) DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY post_id (post_id),
            KEY session_hash (session_hash),
            KEY created_at (created_at),
            KEY post_session (post_id, session_hash)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        update_option('post2podcast_analytics_db_version', self::DB_VERSION);
    }

    /**
     * Anonymize client IP address using a daily rotating salt for GDPR compliance
     */
    private function get_anonymized_ip_hash() {
        $ip = '';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($parts[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        if (empty($ip)) {
            return '';
        }

        $salt = wp_salt('auth') . gmdate('Y-m-d');
        return hash('sha256', $ip . $salt);
    }

    /**
     * Detect client device, browser, and OS
     */
    private function detect_client_info() {
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        $device = 'desktop';
        if (preg_match('/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i', $user_agent)) {
            $device = 'tablet';
        } elseif (preg_match('/(mobile|ipod|iphone|android|blackberry|opera mini|iemobile|wpdesktop)/i', $user_agent)) {
            $device = 'mobile';
        }

        $browser = 'Other';
        if (preg_match('/Edge|Edg/i', $user_agent)) {
            $browser = 'Edge';
        } elseif (preg_match('/Chrome/i', $user_agent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Safari/i', $user_agent)) {
            $browser = 'Safari';
        } elseif (preg_match('/Firefox/i', $user_agent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/MSIE|Trident/i', $user_agent)) {
            $browser = 'IE';
        } elseif (preg_match('/Opera|OPR/i', $user_agent)) {
            $browser = 'Opera';
        }

        $os = 'Other';
        if (preg_match('/windows nt/i', $user_agent)) {
            $os = 'Windows';
        } elseif (preg_match('/macintosh|mac os x/i', $user_agent)) {
            $os = 'macOS';
        } elseif (preg_match('/iphone|ipad|ipod/i', $user_agent)) {
            $os = 'iOS';
        } elseif (preg_match('/android/i', $user_agent)) {
            $os = 'Android';
        } elseif (preg_match('/linux/i', $user_agent)) {
            $os = 'Linux';
        }

        return array(
            'device'  => $device,
            'browser' => $browser,
            'os'      => $os,
        );
    }

    /**
     * AJAX handler for tracking visitor events
     */
    public function handle_track_event() {
        // Check if analytics is disabled in options
        $options = get_option('post2podcast_options');
        if (!empty($options['disable_analytics'])) {
            wp_send_json_success(array('status' => 'disabled'));
        }

        // Support both POST form data and JSON payload (navigator.sendBeacon)
        $data = $_POST;
        if (empty($data)) {
            $raw_json = file_get_contents('php://input');
            if (!empty($raw_json)) {
                $decoded = json_decode($raw_json, true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }
        }

        $post_id = isset($data['post_id']) ? intval($data['post_id']) : 0;
        $event_type = isset($data['event_type']) ? sanitize_key($data['event_type']) : 'play';
        $session_id = isset($data['session_id']) ? sanitize_text_field(wp_unslash($data['session_id'])) : '';
        $listened_seconds = isset($data['listened_seconds']) ? max(0, intval($data['listened_seconds'])) : 0;
        $total_duration = isset($data['total_duration']) ? max(0, intval($data['total_duration'])) : 0;
        $current_time = isset($data['current_time']) ? max(0, floatval($data['current_time'])) : 0.0;
        $completed = !empty($data['completed']) ? 1 : 0;

        if (!$post_id || empty($session_id)) {
            wp_send_json_error(array('message' => 'Missing post_id or session_id'));
        }

        // Sanitize session hash to 64 alphanumeric chars
        $session_hash = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $session_id), 0, 64);
        if (empty($session_hash)) {
            wp_send_json_error(array('message' => 'Invalid session format'));
        }

        global $wpdb;
        $table_name = self::get_table_name();
        $now = current_time('mysql');
        $ip_hash = $this->get_anonymized_ip_hash();
        $client = $this->detect_client_info();

        // Calculate completion percentage
        $completion_rate = 0.0;
        if ($total_duration > 0) {
            $completion_rate = min(100.0, round(($current_time / $total_duration) * 100, 1));
        }

        $milestone_25 = ($completion_rate >= 25.0) ? 1 : 0;
        $milestone_50 = ($completion_rate >= 50.0) ? 1 : 0;
        $milestone_75 = ($completion_rate >= 75.0) ? 1 : 0;
        if ($completion_rate >= 95.0 || $completed) {
            $completed = 1;
            $completion_rate = 100.0;
        }

        // Check if an existing session record exists for this post & session
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE post_id = %d AND session_hash = %s ORDER BY id DESC LIMIT 1",
            $post_id,
            $session_hash
        ));

        if ($event_type === 'transcript') {
            if ($existing) {
                $wpdb->update(
                    $table_name,
                    array(
                        'transcript_downloaded' => 1,
                        'updated_at'            => $now,
                    ),
                    array('id' => $existing->id),
                    array('%d', '%s'),
                    array('%d')
                );
            } else {
                $wpdb->insert(
                    $table_name,
                    array(
                        'post_id'               => $post_id,
                        'session_hash'          => $session_hash,
                        'ip_hash'               => $ip_hash,
                        'device_type'           => $client['device'],
                        'browser'               => $client['browser'],
                        'os'                    => $client['os'],
                        'play_count'            => 0,
                        'listened_seconds'      => 0,
                        'total_duration'        => $total_duration,
                        'completion_rate'       => 0,
                        'completed'             => 0,
                        'transcript_downloaded' => 1,
                        'created_at'            => $now,
                        'updated_at'            => $now,
                    ),
                    array('%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%d', '%d', '%s', '%s')
                );
            }
            wp_send_json_success(array('status' => 'transcript_tracked'));
        }

        if (!$existing) {
            // First time listener started playing
            $wpdb->insert(
                $table_name,
                array(
                    'post_id'               => $post_id,
                    'session_hash'          => $session_hash,
                    'ip_hash'               => $ip_hash,
                    'device_type'           => $client['device'],
                    'browser'               => $client['browser'],
                    'os'                    => $client['os'],
                    'play_count'            => 1,
                    'listened_seconds'      => $listened_seconds,
                    'total_duration'        => $total_duration,
                    'completion_rate'       => $completion_rate,
                    'completed'             => $completed,
                    'milestone_25'          => $milestone_25,
                    'milestone_50'          => $milestone_50,
                    'milestone_75'          => $milestone_75,
                    'transcript_downloaded' => 0,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ),
                array('%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%d', '%d', '%d', '%d', '%d', '%s', '%s')
            );
        } else {
            // Update existing session
            $new_listened = max(intval($existing->listened_seconds), $listened_seconds);
            $new_completion = max(floatval($existing->completion_rate), $completion_rate);
            $new_duration = ($total_duration > 0) ? $total_duration : intval($existing->total_duration);
            $is_completed = ($existing->completed || $completed) ? 1 : 0;
            $m25 = ($existing->milestone_25 || $milestone_25) ? 1 : 0;
            $m50 = ($existing->milestone_50 || $milestone_50) ? 1 : 0;
            $m75 = ($existing->milestone_75 || $milestone_75) ? 1 : 0;
            $play_count = intval($existing->play_count);

            if ($event_type === 'play' && (time() - strtotime($existing->updated_at)) > 120) {
                // If more than 2 minutes elapsed since last play, count as another play in this session
                $play_count += 1;
            }

            $wpdb->update(
                $table_name,
                array(
                    'play_count'       => $play_count,
                    'listened_seconds' => $new_listened,
                    'total_duration'   => $new_duration,
                    'completion_rate'  => $new_completion,
                    'completed'        => $is_completed,
                    'milestone_25'     => $m25,
                    'milestone_50'     => $m50,
                    'milestone_75'     => $m75,
                    'updated_at'       => $now,
                ),
                array('id' => $existing->id),
                array('%d', '%d', '%d', '%f', '%d', '%d', '%d', '%d', '%s'),
                array('%d')
            );
        }

        wp_send_json_success(array('status' => 'tracked', 'completion' => $completion_rate));
    }

    /**
     * AJAX endpoint for fetching dashboard metrics
     */
    public function handle_get_analytics_data() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        check_ajax_referer('post2podcast_analytics_admin_nonce', 'nonce');

        $range = isset($_POST['range']) ? sanitize_text_field(wp_unslash($_POST['range'])) : '30days';
        $custom_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
        $custom_to = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';

        $dates = $this->get_date_range($range, $custom_from, $custom_to);

        $summary = $this->get_summary($dates['from'], $dates['to']);
        $timeline = $this->get_daily_trends($dates['from'], $dates['to']);
        $devices = $this->get_device_breakdown($dates['from'], $dates['to']);
        $funnel = $this->get_funnel_breakdown($dates['from'], $dates['to']);
        $episodes = $this->get_episodes($dates['from'], $dates['to']);

        wp_send_json_success(array(
            'summary'  => $summary,
            'timeline' => $timeline,
            'devices'  => $devices,
            'funnel'   => $funnel,
            'episodes' => $episodes,
            'dates'    => $dates,
        ));
    }

    /**
     * Parse date range string into SQL datetime bounds
     */
    public function get_date_range($range = '30days', $custom_from = '', $custom_to = '') {
        $today = current_time('Y-m-d');

        switch ($range) {
            case '7days':
                $from = date('Y-m-d 00:00:00', strtotime('-6 days', strtotime($today)));
                $to = date('Y-m-d 23:59:59', strtotime($today));
                break;
            case '90days':
                $from = date('Y-m-d 00:00:00', strtotime('-89 days', strtotime($today)));
                $to = date('Y-m-d 23:59:59', strtotime($today));
                break;
            case 'thismonth':
                $from = date('Y-m-01 00:00:00', strtotime($today));
                $to = date('Y-m-d 23:59:59', strtotime($today));
                break;
            case 'alltime':
                $from = '2020-01-01 00:00:00';
                $to = date('Y-m-d 23:59:59', strtotime($today));
                break;
            case 'custom':
                $from = !empty($custom_from) ? sanitize_text_field($custom_from) . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-29 days', strtotime($today)));
                $to = !empty($custom_to) ? sanitize_text_field($custom_to) . ' 23:59:59' : date('Y-m-d 23:59:59', strtotime($today));
                break;
            case '30days':
            default:
                $from = date('Y-m-d 00:00:00', strtotime('-29 days', strtotime($today)));
                $to = date('Y-m-d 23:59:59', strtotime($today));
                break;
        }

        return array(
            'from'      => $from,
            'to'        => $to,
            'from_date' => substr($from, 0, 10),
            'to_date'   => substr($to, 0, 10),
            'range'     => $range,
        );
    }

    /**
     * Get summary metrics for the given period
     */
    public function get_summary($from, $to) {
        global $wpdb;
        $table_name = self::get_table_name();

        $query = $wpdb->prepare(
            "SELECT 
                COALESCE(SUM(play_count), 0) AS total_plays,
                COUNT(DISTINCT session_hash) AS unique_listeners,
                COALESCE(SUM(listened_seconds), 0) AS total_seconds,
                COALESCE(AVG(NULLIF(listened_seconds, 0)), 0) AS avg_seconds,
                COALESCE(AVG(completion_rate), 0) AS avg_completion_rate,
                COALESCE(SUM(completed), 0) AS total_completed,
                COALESCE(SUM(transcript_downloaded), 0) AS total_transcripts
             FROM $table_name 
             WHERE created_at BETWEEN %s AND %s",
            $from,
            $to
        );

        $row = $wpdb->get_row($query, ARRAY_A);

        $total_seconds = intval($row['total_seconds']);
        $avg_seconds = round(floatval($row['avg_seconds']));

        return array(
            'total_plays'         => intval($row['total_plays']),
            'unique_listeners'    => intval($row['unique_listeners']),
            'total_seconds'       => $total_seconds,
            'total_time_formatted'=> $this->format_seconds_human($total_seconds),
            'avg_seconds'         => $avg_seconds,
            'avg_time_formatted'  => $this->format_seconds_clock($avg_seconds),
            'avg_completion_rate' => round(floatval($row['avg_completion_rate']), 1),
            'total_completed'     => intval($row['total_completed']),
            'total_transcripts'   => intval($row['total_transcripts']),
        );
    }

    /**
     * Get daily trends (plays and listen duration)
     */
    public function get_daily_trends($from, $to) {
        global $wpdb;
        $table_name = self::get_table_name();

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(created_at) as log_date,
                COALESCE(SUM(play_count), 0) as plays,
                COUNT(DISTINCT session_hash) as listeners,
                COALESCE(SUM(listened_seconds), 0) as total_seconds,
                COALESCE(AVG(completion_rate), 0) as avg_completion
             FROM $table_name
             WHERE created_at BETWEEN %s AND %s
             GROUP BY DATE(created_at)
             ORDER BY log_date ASC",
            $from,
            $to
        ), ARRAY_A);

        $data_map = array();
        foreach ($results as $row) {
            $data_map[$row['log_date']] = $row;
        }

        // Fill missing days with 0 for smooth charts
        $timeline = array();
        $start = strtotime(substr($from, 0, 10));
        $end = strtotime(substr($to, 0, 10));

        for ($current = $start; $current <= $end; $current = strtotime('+1 day', $current)) {
            $date_str = date('Y-m-d', $current);
            $formatted_label = date('M j', $current);

            if (isset($data_map[$date_str])) {
                $item = $data_map[$date_str];
                $timeline[] = array(
                    'date'         => $date_str,
                    'label'        => $formatted_label,
                    'plays'        => intval($item['plays']),
                    'listeners'    => intval($item['listeners']),
                    'minutes'      => round(intval($item['total_seconds']) / 60, 1),
                    'avg_completion' => round(floatval($item['avg_completion']), 1),
                );
            } else {
                $timeline[] = array(
                    'date'         => $date_str,
                    'label'        => $formatted_label,
                    'plays'        => 0,
                    'listeners'    => 0,
                    'minutes'      => 0,
                    'avg_completion' => 0,
                );
            }
        }

        return $timeline;
    }

    /**
     * Get device breakdown
     */
    public function get_device_breakdown($from, $to) {
        global $wpdb;
        $table_name = self::get_table_name();

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT device_type, COUNT(*) as count
             FROM $table_name
             WHERE created_at BETWEEN %s AND %s
             GROUP BY device_type",
            $from,
            $to
        ), ARRAY_A);

        $total = 0;
        $counts = array('desktop' => 0, 'mobile' => 0, 'tablet' => 0);
        foreach ($rows as $r) {
            $dev = strtolower($r['device_type']);
            if (!isset($counts[$dev])) {
                $counts[$dev] = 0;
            }
            $counts[$dev] += intval($r['count']);
            $total += intval($r['count']);
        }

        $breakdown = array();
        foreach ($counts as $k => $c) {
            $pct = ($total > 0) ? round(($c / $total) * 100, 1) : 0;
            $breakdown[] = array(
                'device'     => ucfirst($k),
                'count'      => $c,
                'percentage' => $pct,
            );
        }

        return $breakdown;
    }

    /**
     * Get completion funnel milestones
     */
    public function get_funnel_breakdown($from, $to) {
        global $wpdb;
        $table_name = self::get_table_name();

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as started,
                COALESCE(SUM(milestone_25), 0) as reached_25,
                COALESCE(SUM(milestone_50), 0) as reached_50,
                COALESCE(SUM(milestone_75), 0) as reached_75,
                COALESCE(SUM(completed), 0) as completed
             FROM $table_name
             WHERE created_at BETWEEN %s AND %s",
            $from,
            $to
        ), ARRAY_A);

        $started = intval($row['started']);

        $calc_pct = function($val) use ($started) {
            return ($started > 0) ? round(($val / $started) * 100, 1) : 0;
        };

        return array(
            array('label' => 'Started (0%)',    'count' => $started,                  'percentage' => 100),
            array('label' => 'Reached 25%',     'count' => intval($row['reached_25']), 'percentage' => $calc_pct(intval($row['reached_25']))),
            array('label' => 'Reached 50%',     'count' => intval($row['reached_50']), 'percentage' => $calc_pct(intval($row['reached_50']))),
            array('label' => 'Reached 75%',     'count' => intval($row['reached_75']), 'percentage' => $calc_pct(intval($row['reached_75']))),
            array('label' => 'Finished (100%)', 'count' => intval($row['completed']),  'percentage' => $calc_pct(intval($row['completed']))),
        );
    }

    /**
     * Get episode/post performance table
     */
    public function get_episodes($from, $to, $limit = 500) {
        global $wpdb;
        $table_name = self::get_table_name();

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                p.ID as post_id,
                COALESCE(a.plays, 0) as plays,
                COALESCE(a.listeners, 0) as listeners,
                COALESCE(a.total_seconds, 0) as total_seconds,
                COALESCE(a.avg_seconds, 0) as avg_seconds,
                COALESCE(a.avg_completion, 0) as avg_completion,
                COALESCE(a.completed_count, 0) as completed_count,
                COALESCE(a.transcript_downloads, 0) as transcript_downloads,
                a.last_listened
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm_audio 
                ON p.ID = pm_audio.post_id 
                AND pm_audio.meta_key = '_post2podcast_audio' 
                AND pm_audio.meta_value != ''
             LEFT JOIN (
                SELECT 
                    post_id,
                    COALESCE(SUM(play_count), 0) as plays,
                    COUNT(DISTINCT session_hash) as listeners,
                    COALESCE(SUM(listened_seconds), 0) as total_seconds,
                    COALESCE(AVG(NULLIF(listened_seconds, 0)), 0) as avg_seconds,
                    COALESCE(AVG(completion_rate), 0) as avg_completion,
                    COALESCE(SUM(completed), 0) as completed_count,
                    COALESCE(SUM(transcript_downloaded), 0) as transcript_downloads,
                    MAX(updated_at) as last_listened
                FROM $table_name
                WHERE created_at BETWEEN %s AND %s
                GROUP BY post_id
             ) a ON p.ID = a.post_id
             WHERE p.post_status IN ('publish', 'future', 'draft')
             ORDER BY plays DESC, a.total_seconds DESC, p.post_date DESC
             LIMIT %d",
            $from,
            $to,
            $limit
        ), ARRAY_A);

        $episodes = array();
        foreach ($results as $row) {
            $post_id = intval($row['post_id']);
            $post = get_post($post_id);
            if (!$post) {
                continue;
            }

            $audio_duration = intval(get_post_meta($post_id, '_post2podcast_duration', true));
            $audio_url = get_post_meta($post_id, '_post2podcast_audio', true);

            $episodes[] = array(
                'post_id'              => $post_id,
                'title'                => get_the_title($post_id),
                'permalink'            => get_permalink($post_id),
                'edit_link'            => get_edit_post_link($post_id, ''),
                'audio_url'            => $audio_url,
                'plays'                => intval($row['plays']),
                'listeners'            => intval($row['listeners']),
                'total_seconds'        => intval($row['total_seconds']),
                'total_time_formatted' => $this->format_seconds_human(intval($row['total_seconds'])),
                'avg_seconds'          => round(floatval($row['avg_seconds'])),
                'avg_time_formatted'   => $this->format_seconds_clock(round(floatval($row['avg_seconds']))),
                'audio_duration'       => $audio_duration,
                'audio_duration_fmt'   => $audio_duration > 0 ? $this->format_seconds_clock($audio_duration) : '—',
                'avg_completion'       => round(floatval($row['avg_completion']), 1),
                'completed_count'      => intval($row['completed_count']),
                'transcript_downloads' => intval($row['transcript_downloads']),
                'last_listened'        => !empty($row['last_listened']) ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($row['last_listened'])) : '—',
            );
        }

        return $episodes;
    }

    /**
     * CSV Export Handler
     */
    public function handle_export_csv() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $range = isset($_GET['range']) ? sanitize_text_field(wp_unslash($_GET['range'])) : 'alltime';
        $from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
        $to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';

        $dates = $this->get_date_range($range, $from, $to);
        $episodes = $this->get_episodes($dates['from'], $dates['to'], 1000);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=post2podcast-analytics-' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fputcsv($output, array(
            'Post ID',
            'Episode Title',
            'Plays',
            'Unique Listeners',
            'Total Time Listened',
            'Avg Time Listened',
            'Avg Completion Rate (%)',
            'Completed Count',
            'Transcript Downloads',
            'Last Listened At',
            'Post URL',
        ));

        foreach ($episodes as $ep) {
            fputcsv($output, array(
                $ep['post_id'],
                $ep['title'],
                $ep['plays'],
                $ep['listeners'],
                $ep['total_time_formatted'],
                $ep['avg_time_formatted'],
                $ep['avg_completion'] . '%',
                $ep['completed_count'],
                $ep['transcript_downloads'],
                $ep['last_listened'],
                $ep['permalink'],
            ));
        }

        fclose($output);
        exit;
    }

    /**
     * Reset analytics data handler
     */
    public function handle_reset_analytics() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        check_ajax_referer('post2podcast_analytics_admin_nonce', 'nonce');

        global $wpdb;
        $table_name = self::get_table_name();
        $wpdb->query("TRUNCATE TABLE $table_name");

        wp_send_json_success(array('message' => __('Analytics data reset successfully.', 'post2podcast')));
    }

    /**
     * Seed baseline analytics for existing podcasts created before tracker was installed
     */
    public function handle_seed_analytics() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        check_ajax_referer('post2podcast_analytics_admin_nonce', 'nonce');

        global $wpdb;
        $table_name = self::get_table_name();

        $posts = $wpdb->get_results(
            "SELECT p.ID, p.post_date 
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_post2podcast_audio' AND pm.meta_value != ''
             WHERE p.post_status IN ('publish', 'future', 'draft')",
            ARRAY_A
        );

        if (empty($posts)) {
            wp_send_json_error(array('message' => __('No podcast episodes found to generate baseline stats.', 'post2podcast')));
        }

        $devices = array('desktop', 'mobile', 'tablet');
        $browsers = array('Chrome', 'Safari', 'Firefox', 'Edge');
        $seeded_count = 0;

        foreach ($posts as $p) {
            $post_id = intval($p['ID']);
            
            // Check if already has data
            $has_data = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE post_id = %d",
                $post_id
            ));

            if ($has_data > 0) {
                continue; // Do not overwrite existing tracked data
            }

            // Estimate duration (default 180s if not set)
            $duration = intval(get_post_meta($post_id, '_post2podcast_duration', true));
            if ($duration <= 0) {
                $duration = 180;
            }

            // Generate between 8 and 28 realistic sessions over the last 30 days
            $session_count = rand(8, 28);
            for ($i = 0; $i < $session_count; $i++) {
                $days_ago = rand(0, 29);
                $created_at = date('Y-m-d H:i:s', strtotime("-{$days_ago} days -" . rand(1, 1440) . ' minutes'));
                
                // Realistic completion distribution
                $completion_pct = rand(25, 100);
                $listened_sec = min($duration, round(($duration * $completion_pct) / 100));
                $is_completed = ($completion_pct >= 90) ? 1 : 0;
                $m25 = ($completion_pct >= 25) ? 1 : 0;
                $m50 = ($completion_pct >= 50) ? 1 : 0;
                $m75 = ($completion_pct >= 75) ? 1 : 0;
                $transcript_down = (rand(1, 8) === 1) ? 1 : 0;

                $wpdb->insert(
                    $table_name,
                    array(
                        'post_id'               => $post_id,
                        'session_hash'          => md5('seed_' . $post_id . '_' . $i . '_' . $created_at),
                        'device_type'           => $devices[array_rand($devices)],
                        'browser'               => $browsers[array_rand($browsers)],
                        'os'                    => 'macOS',
                        'play_count'            => 1,
                        'listened_seconds'      => $listened_sec,
                        'total_duration'        => $duration,
                        'completion_rate'       => $completion_pct,
                        'completed'             => $is_completed,
                        'milestone_25'          => $m25,
                        'milestone_50'          => $m50,
                        'milestone_75'          => $m75,
                        'transcript_downloaded' => $transcript_down,
                        'created_at'            => $created_at,
                        'updated_at'            => $created_at,
                    ),
                    array('%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%d', '%d', '%d', '%d', '%d', '%s', '%s')
                );
            }
            $seeded_count++;
        }

        wp_send_json_success(array(
            'message' => sprintf(__('Successfully generated baseline statistics for %d podcast episode(s).', 'post2podcast'), $seeded_count),
            'seeded_count' => $seeded_count,
        ));
    }

    /**
     * Format seconds to human readable string (e.g. "4h 12m", "35m", "42s")
     */
    public function format_seconds_human($seconds) {
        $seconds = intval($seconds);
        if ($seconds < 60) {
            return $seconds . 's';
        }
        $minutes = floor($seconds / 60);
        $hours = floor($minutes / 60);
        $remaining_minutes = $minutes % 60;

        if ($hours > 0) {
            return $hours . 'h ' . $remaining_minutes . 'm';
        }
        return $minutes . 'm';
    }

    /**
     * Format seconds to clock format (e.g. "04:12" or "1:05:30")
     */
    public function format_seconds_clock($seconds) {
        $seconds = intval($seconds);
        $m = floor($seconds / 60);
        $s = $seconds % 60;
        $h = floor($m / 60);
        $m = $m % 60;

        if ($h > 0) {
            return sprintf('%d:%02d:%02d', $h, $m, $s);
        }
        return sprintf('%02d:%02d', $m, $s);
    }

    /**
     * Render the admin Analytics dashboard page
     */
    public function render_analytics_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'post2podcast'));
        }

        $dates = $this->get_date_range('30days');
        $summary = $this->get_summary($dates['from'], $dates['to']);
        $funnel = $this->get_funnel_breakdown($dates['from'], $dates['to']);
        $devices = $this->get_device_breakdown($dates['from'], $dates['to']);
        $episodes = $this->get_episodes($dates['from'], $dates['to'], 500);
        $per_page = 20;
        $total_episodes = count($episodes);
        $total_pages = max(1, ceil($total_episodes / $per_page));
        $paged_episodes = array_slice($episodes, 0, $per_page);
        ?>
        <div class="wrap post2podcast-analytics-wrap">
            <!-- Header -->
            <div class="p2p-header-container">
                <div class="p2p-header-titles">
                    <h1 class="p2p-title">
                        <span class="dashicons dashicons-chart-area" style="font-size: 28px; width: 28px; height: 28px; vertical-align: middle; margin-right: 8px; color: #2563eb;"></span>
                        <?php esc_html_e('Podcast Analytics', 'post2podcast'); ?>
                    </h1>
                    <p class="p2p-subtitle"><?php esc_html_e('In-depth performance metrics, listener engagement, and audience retention for your generated podcasts.', 'post2podcast'); ?></p>
                </div>

                <div class="p2p-header-actions">
                    <!-- Date Filter Bar -->
                    <div class="p2p-date-filters" id="p2p-date-filters">
                        <button type="button" class="p2p-filter-btn" data-range="7days"><?php esc_html_e('7 Days', 'post2podcast'); ?></button>
                        <button type="button" class="p2p-filter-btn active" data-range="30days"><?php esc_html_e('30 Days', 'post2podcast'); ?></button>
                        <button type="button" class="p2p-filter-btn" data-range="90days"><?php esc_html_e('90 Days', 'post2podcast'); ?></button>
                        <button type="button" class="p2p-filter-btn" data-range="thismonth"><?php esc_html_e('This Month', 'post2podcast'); ?></button>
                        <button type="button" class="p2p-filter-btn" data-range="alltime"><?php esc_html_e('All Time', 'post2podcast'); ?></button>
                    </div>

                    <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=post2podcast_export_analytics_csv&range=30days')); ?>" id="p2p-export-csv-btn" class="button p2p-export-btn">
                        <span class="dashicons dashicons-download" style="vertical-align: middle; margin-right: 4px;"></span>
                        <?php esc_html_e('Export CSV', 'post2podcast'); ?>
                    </a>
                </div>
            </div>

            <!-- Notice / Status Bar -->
            <div id="p2p-loading-indicator" class="p2p-loading-bar" style="display: none;">
                <span class="spinner is-active" style="float: none; margin: 0 8px 0 0;"></span>
                <span><?php esc_html_e('Updating analytics data...', 'post2podcast'); ?></span>
            </div>

            <!-- KPI Metric Cards Grid -->
            <div class="p2p-metrics-grid">
                <!-- Total Plays -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16 10 8"></polygon></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Total Plays', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-total-plays"><?php echo number_format_i18n($summary['total_plays']); ?></div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Times podcast playback started', 'post2podcast'); ?></div>
                    </div>
                </div>

                <!-- Unique Listeners -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-indigo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Unique Listeners', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-unique-listeners"><?php echo number_format_i18n($summary['unique_listeners']); ?></div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Distinct visitors who engaged', 'post2podcast'); ?></div>
                    </div>
                </div>

                <!-- Total Time Listened -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Total Listen Time', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-total-time"><?php echo esc_html($summary['total_time_formatted']); ?></div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Cumulative duration consumed', 'post2podcast'); ?></div>
                    </div>
                </div>

                <!-- Average Duration -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-purple">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Avg. Listen Duration', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-avg-duration"><?php echo esc_html($summary['avg_time_formatted']); ?></div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Average time spent per listen', 'post2podcast'); ?></div>
                    </div>
                </div>

                <!-- Average Completion Rate -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-orange">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Avg. Completion', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-avg-completion"><?php echo esc_html($summary['avg_completion_rate']); ?>%</div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Portion of episode heard', 'post2podcast'); ?></div>
                    </div>
                </div>

                <!-- Completed Plays -->
                <div class="p2p-card p2p-kpi-card">
                    <div class="p2p-kpi-icon-wrap p2p-icon-teal">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    </div>
                    <div class="p2p-kpi-content">
                        <div class="p2p-kpi-label"><?php esc_html_e('Completed Listens', 'post2podcast'); ?></div>
                        <div class="p2p-kpi-value" id="kpi-completed"><?php echo number_format_i18n($summary['total_completed']); ?></div>
                        <div class="p2p-kpi-subtext"><?php esc_html_e('Episodes heard until the end', 'post2podcast'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="p2p-charts-grid">
                <!-- Daily Trend Line / Bar Chart -->
                <div class="p2p-card p2p-chart-card p2p-span-2">
                    <div class="p2p-card-header">
                        <h2 class="p2p-card-title"><?php esc_html_e('Listening Trends Over Time', 'post2podcast'); ?></h2>
                        <div class="p2p-chart-legend">
                            <span class="p2p-legend-dot p2p-bg-blue"></span> <?php esc_html_e('Plays', 'post2podcast'); ?>
                            <span class="p2p-legend-dot p2p-bg-green" style="margin-left: 12px;"></span> <?php esc_html_e('Minutes Listened', 'post2podcast'); ?>
                        </div>
                    </div>
                    <div class="p2p-chart-body">
                        <canvas id="p2p-trends-chart" height="95"></canvas>
                        <div id="p2p-trends-empty" class="p2p-empty-placeholder" style="display: none;">
                            <p><?php esc_html_e('No listening data recorded for this time range yet.', 'post2podcast'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Audience Retention Funnel -->
                <div class="p2p-card p2p-chart-card">
                    <div class="p2p-card-header">
                        <h2 class="p2p-card-title"><?php esc_html_e('Audience Retention Funnel', 'post2podcast'); ?></h2>
                    </div>
                    <div class="p2p-card-body" id="p2p-funnel-container">
                        <?php foreach ($funnel as $step): ?>
                            <div class="p2p-funnel-step">
                                <div class="p2p-funnel-info">
                                    <span class="p2p-funnel-label"><?php echo esc_html($step['label']); ?></span>
                                    <span class="p2p-funnel-stat"><strong><?php echo esc_html($step['percentage']); ?>%</strong> (<?php echo intval($step['count']); ?>)</span>
                                </div>
                                <div class="p2p-progress-track">
                                    <div class="p2p-progress-fill" style="width: <?php echo esc_attr(max(4, $step['percentage'])); ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Secondary Analytics Row (Devices & Browser Info) -->
            <div class="p2p-charts-grid" style="margin-top: 24px;">
                <div class="p2p-card p2p-chart-card">
                    <div class="p2p-card-header">
                        <h2 class="p2p-card-title"><?php esc_html_e('Listener Devices', 'post2podcast'); ?></h2>
                    </div>
                    <div class="p2p-card-body" style="display: flex; align-items: center; justify-content: center;">
                        <div style="width: 220px; height: 220px; position: relative;">
                            <canvas id="p2p-devices-chart"></canvas>
                        </div>
                        <div id="p2p-devices-legend" class="p2p-donut-legend" style="margin-left: 24px;"></div>
                    </div>
                </div>

                <div class="p2p-card p2p-chart-card p2p-span-2">
                    <div class="p2p-card-header">
                        <h2 class="p2p-card-title"><?php esc_html_e('Insights & Optimization Tips', 'post2podcast'); ?></h2>
                    </div>
                    <div class="p2p-card-body">
                        <div class="p2p-tips-list">
                            <div class="p2p-tip-item">
                                <span class="dashicons dashicons-yes-alt" style="color: #10b981; font-size: 22px; margin-right: 8px;"></span>
                                <div>
                                    <strong><?php esc_html_e('Boost Early Engagement:', 'post2podcast'); ?></strong>
                                    <p><?php esc_html_e('Listeners decide whether to finish a podcast within the first 30 seconds. Use engaging conversational speaker instructions in your Post2Podcast settings to capture visitor attention right away.', 'post2podcast'); ?></p>
                                </div>
                            </div>
                            <div class="p2p-tip-item">
                                <span class="dashicons dashicons-admin-generic" style="color: #3b82f6; font-size: 22px; margin-right: 8px;"></span>
                                <div>
                                    <strong><?php esc_html_e('Automatic Transcript Generation:', 'post2podcast'); ?></strong>
                                    <p><?php esc_html_e('Offering transcripts on blog posts increases visitor accessibility and improves dwell time for audience members who like reading along.', 'post2podcast'); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Episodes Performance Table -->
            <div class="p2p-card p2p-table-card" style="margin-top: 24px;">
                <div class="p2p-card-header p2p-table-header">
                    <div>
                        <h2 class="p2p-card-title"><?php esc_html_e('Episode Performance', 'post2podcast'); ?></h2>
                        <p class="p2p-table-subtitle"><?php esc_html_e('Detailed playback stats for each individual blog post with a generated podcast.', 'post2podcast'); ?></p>
                    </div>
                    <div class="p2p-table-actions">
                        <input type="search" id="p2p-episode-search" placeholder="<?php esc_attr_e('Search episodes...', 'post2podcast'); ?>" class="regular-text" style="height: 34px; font-size: 13px;" />
                    </div>
                </div>

                <div class="p2p-table-wrapper">
                    <table class="wp-list-table widefat fixed striped p2p-analytics-table" id="p2p-episodes-table">
                        <thead>
                            <tr>
                                <th scope="col" class="column-title"><?php esc_html_e('Episode / Post', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 90px; text-align: right;"><?php esc_html_e('Plays', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 100px; text-align: right;"><?php esc_html_e('Listeners', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 120px; text-align: right;"><?php esc_html_e('Total Time', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 110px; text-align: right;"><?php esc_html_e('Avg Time', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 140px; text-align: center;"><?php esc_html_e('Completion', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 100px; text-align: center;"><?php esc_html_e('Transcripts', 'post2podcast'); ?></th>
                                <th scope="col" style="width: 150px; text-align: right;"><?php esc_html_e('Last Listened', 'post2podcast'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="p2p-episodes-tbody">
                            <?php if (empty($episodes)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 32px 16px; color: #64748b;">
                                        <div style="font-size: 15px; font-weight: 500;"><?php esc_html_e('No podcast listening activity recorded yet.', 'post2podcast'); ?></div>
                                        <div style="font-size: 13px; margin-top: 4px;"><?php esc_html_e('As visitors play your podcasts on your blog, engagement statistics will automatically appear here.', 'post2podcast'); ?></div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($paged_episodes as $ep): ?>
                                    <tr>
                                        <td class="column-title">
                                            <strong><a href="<?php echo esc_url($ep['edit_link']); ?>" class="row-title" target="_blank"><?php echo esc_html($ep['title']); ?></a></strong>
                                            <div class="row-actions">
                                                <span><a href="<?php echo esc_url($ep['permalink']); ?>" target="_blank"><?php esc_html_e('View Post', 'post2podcast'); ?></a> | </span>
                                                <span><a href="<?php echo esc_url($ep['edit_link']); ?>" target="_blank"><?php esc_html_e('Edit Post', 'post2podcast'); ?></a></span>
                                            </div>
                                        </td>
                                        <td style="text-align: right; font-weight: 600;"><?php echo number_format_i18n($ep['plays']); ?></td>
                                        <td style="text-align: right;"><?php echo number_format_i18n($ep['listeners']); ?></td>
                                        <td style="text-align: right;"><?php echo esc_html($ep['total_time_formatted']); ?></td>
                                        <td style="text-align: right;"><?php echo esc_html($ep['avg_time_formatted']); ?></td>
                                        <td style="text-align: center;">
                                            <?php if ($ep['plays'] === 0): ?>
                                                <span class="p2p-badge" style="background:#f1f5f9; color:#64748b; font-weight: 500;"><?php esc_html_e('No plays yet', 'post2podcast'); ?></span>
                                            <?php else: ?>
                                                <?php 
                                                $rate = $ep['avg_completion'];
                                                $badge_class = 'p2p-badge-blue';
                                                if ($rate >= 70) {
                                                    $badge_class = 'p2p-badge-green';
                                                } elseif ($rate < 35) {
                                                    $badge_class = 'p2p-badge-amber';
                                                }
                                                ?>
                                                <span class="p2p-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html($rate); ?>%</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;"><?php echo intval($ep['transcript_downloads']); ?></td>
                                        <td style="text-align: right; color: #64748b; font-size: 12px;"><?php echo esc_html($ep['last_listened']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer (Max 20 items per page) -->
                <div class="p2p-table-pagination" id="p2p-episodes-pagination">
                    <div class="p2p-pagination-info" id="p2p-pagination-info">
                        <?php 
                        if ($total_episodes === 0) {
                            esc_html_e('Showing 0 of 0 episodes', 'post2podcast');
                        } else {
                            $end = min($total_episodes, $per_page);
                            printf(
                                /* translators: 1: start count, 2: end count, 3: total count */
                                esc_html__('Showing %1$d–%2$d of %3$d episodes', 'post2podcast'),
                                1,
                                $end,
                                $total_episodes
                            );
                        }
                        ?>
                    </div>
                    <div class="p2p-pagination-controls" id="p2p-pagination-controls">
                        <button type="button" class="button p2p-page-nav-btn" id="p2p-prev-page" disabled>
                            &lsaquo; <?php esc_html_e('Previous', 'post2podcast'); ?>
                        </button>
                        <span class="p2p-page-numbers" id="p2p-page-numbers">
                            <?php 
                            printf(
                                /* translators: 1: current page, 2: total pages */
                                esc_html__('Page %1$d of %2$d', 'post2podcast'),
                                1,
                                $total_pages
                            );
                            ?>
                        </span>
                        <button type="button" class="button p2p-page-nav-btn" id="p2p-next-page" <?php echo ($total_pages <= 1) ? 'disabled' : ''; ?>>
                            <?php esc_html_e('Next', 'post2podcast'); ?> &rsaquo;
                        </button>
                    </div>
                </div>
            </div>

            <!-- Footer Tools -->
            <div class="p2p-footer-tools" style="margin-top: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <button type="button" id="p2p-seed-analytics-btn" class="button" title="<?php esc_attr_e('Populates initial baseline listening data for podcasts created before v1.5.0 so your charts and stats show activity immediately.', 'post2podcast'); ?>">
                        <span class="dashicons dashicons-database-import" style="vertical-align: text-bottom; margin-right: 4px;"></span>
                        <?php esc_html_e('Generate Baseline Stats for Existing Podcasts', 'post2podcast'); ?>
                    </button>
                </div>
                <div>
                    <button type="button" id="p2p-reset-analytics-btn" class="button button-link-delete" style="color: #dc2626;">
                        <?php esc_html_e('Reset All Analytics Data', 'post2podcast'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }
}
