<?php
/**
 * Plugin Name: LTL WP Post SendGrid
 * Plugin URI: https://example.com/ltl-wp-post-sendgrid
 * Description: Automatically sends SendGrid campaigns when new blog posts are published
 * Version: 3.0
 * Author: Wordie
 * Author URI: https://www.wordie.com.au
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ltl-wp-post-sendgrid
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('LTL_SENDGRID_VERSION', '3.0');
define('LTL_SENDGRID_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LTL_SENDGRID_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include required files
require_once LTL_SENDGRID_PLUGIN_DIR . 'includes/class-sendgrid-api.php';
require_once LTL_SENDGRID_PLUGIN_DIR . 'includes/class-sendgrid-logger.php';
require_once LTL_SENDGRID_PLUGIN_DIR . 'includes/class-sendgrid-admin.php';

/**
 * Main plugin class
 */
class LTL_WP_Post_SendGrid {
    
    private static $instance = null;
    private $sendgrid_api;
    private $logger;
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->init();
    }
    
    /**
     * Initialize plugin
     */
    private function init() {
        // Initialize components
        $this->sendgrid_api = new LTL_SendGrid_API();
        $this->logger = new LTL_SendGrid_Logger();
        
        // Initialize admin
        if (is_admin()) {
            new LTL_SendGrid_Admin();
        }
        
        // Daily cron: check for new posts and send campaigns
        add_action('ltl_sendgrid_daily_send', array($this, 'cron_daily_send'));
        add_action('init', array($this, 'maybe_schedule_cron'));
        add_action('updated_option', array($this, 'maybe_reschedule_on_option_update'), 10, 3);

        // Unsubscribe shortcode
        add_shortcode('ltl_sendgrid_unsubscribe', array($this, 'render_unsubscribe_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_unsubscribe_assets'));

        // AJAX: unsubscribe (public — no login required)
        add_action('wp_ajax_ltl_unsubscribe_contact', array($this, 'ajax_unsubscribe_contact'));
        add_action('wp_ajax_nopriv_ltl_unsubscribe_contact', array($this, 'ajax_unsubscribe_contact'));
    }
    
    /**
     * Schedule cron if not already scheduled
     */
    public function maybe_schedule_cron() {
        if (defined('DOING_CRON') && DOING_CRON) {
            return;
        }
        if (wp_next_scheduled('ltl_sendgrid_daily_send')) {
            return;
        }
        ltl_sendgrid_schedule_daily_cron();
    }
    
    /**
     * Reschedule cron when Send Time option changes
     */
    public function maybe_reschedule_on_option_update($option, $old_value, $value) {
        if ($option === 'ltl_sendgrid_send_time' && $old_value !== $value) {
            ltl_sendgrid_clear_daily_cron();
            ltl_sendgrid_schedule_daily_cron();
        }
    }
    
    /**
     * Cron callback: find posts published in past 24 hours and trigger campaigns
     */
    public function cron_daily_send() {
        $posts = get_posts(array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'date_query'     => array(
                array(
                    'after' => '24 hours ago',
                    'inclusive' => true,
                ),
            ),
            'posts_per_page' => 1,
            'orderby'       => 'date',
            'order'         => 'DESC',
            'meta_query'    => array(
                array(
                    'key'     => '_sendgrid_campaign_triggered',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        ));

        foreach ($posts as $post) {
            $this->trigger_sendgrid_campaign($post);
        }
    }
    
    /**
     * Trigger SendGrid campaign for a post (no delay - send at now)
     */
    private function trigger_sendgrid_campaign($post) {
        $api_key = get_option('ltl_sendgrid_api_key');
        
        if (empty($api_key)) {
            $this->logger->log('error', 'SendGrid API key not configured', array('post_id' => $post->ID));
            return;
        }

        // Build a campaign title capped at 100 chars (incl. ellipsis)
        $campaign_title = 'LTL in focus | ' . wp_date('j F Y', strtotime($post->post_date)) . ' - ' . $post->post_title;
        $max_title_len = 100;
        $ellipsis = '...';
        $strlen = function_exists('mb_strlen') ? 'mb_strlen' : 'strlen';
        $substr = function_exists('mb_substr') ? 'mb_substr' : 'substr';
        if ($strlen($campaign_title) > $max_title_len) {
            $campaign_title = $substr($campaign_title, 0, $max_title_len - $strlen($ellipsis)) . $ellipsis;
        }
        
        // Audience selection
        $which_list = get_option('ltl_sendgrid_which_list', 'lists');
        $list_ids = get_option('ltl_sendgrid_list_ids', array());
        $segment_ids = get_option('ltl_sendgrid_segment_ids', array());
        if (!is_array($list_ids)) {
            $list_ids = array();
        }
        if (!is_array($segment_ids)) {
            $segment_ids = array();
        }
        $list_ids = array_values(array_filter(array_map('sanitize_text_field', $list_ids)));
        $segment_ids = array_values(array_filter(array_map('sanitize_text_field', $segment_ids)));

        $batch_enabled = absint(get_option('ltl_sendgrid_batch_sending', 0)) === 1;
        $batch_delay = absint(get_option('ltl_sendgrid_batch_delay', 30));
        if ($batch_delay < 15) {
            $batch_delay = 15;
        }
        if ($batch_delay > 30) {
            $batch_delay = 30;
        }

        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(date_default_timezone_get());
        $base_dt = new DateTimeImmutable('now', $tz);

        // No delay: daily cron runs at Send Time, campaigns send immediately
        $base_send_at = 'now';

        $base_campaign = array(
            'title' => $campaign_title,
            'subject' => $this->get_email_subject($post),
            'sender_id' => get_option('ltl_sendgrid_sender_id', ''),
            'suppression_group_id' => get_option('ltl_sendgrid_suppression_group_id', ''),
            'custom_unsubscribe_url' => get_option('ltl_sendgrid_custom_unsubscribe_url', ''),
            'categories' => array('blog-post'),
            'html_content' => $this->get_email_content($post),
            'plain_content' => $this->get_plain_content($post),
            'send_at' => $base_send_at,
        );

        $results = array();

        if ($batch_enabled) {
            $targets = ($which_list === 'segments') ? $segment_ids : $list_ids;

            foreach ($targets as $idx => $target_id) {
                if ($idx === 0) {
                    $send_at = 'now';
                } else {
                    $dt = $base_dt->add(new DateInterval('PT' . ($idx * $batch_delay) . 'M'));
                    $send_at = $dt->format('Y-m-d H:i:s');
                }

                $campaign_data = $base_campaign;
                $campaign_data['send_at'] = $send_at;
                $campaign_data['list_ids'] = array();
                $campaign_data['segment_ids'] = array();

                if ($which_list === 'segments') {
                    $campaign_data['segment_ids'] = array($target_id);
                } else {
                    $campaign_data['list_ids'] = array($target_id);
                }

                $r = $this->sendgrid_api->create_campaign($api_key, $campaign_data);
                $results[] = $r;
                if (empty($r['success'])) {
                    break;
                }
            }
        } else {
            $campaign_data = $base_campaign;
            $campaign_data['list_ids'] = ($which_list === 'lists') ? $list_ids : array();
            $campaign_data['segment_ids'] = ($which_list === 'segments') ? $segment_ids : array();

            $results[] = $this->sendgrid_api->create_campaign($api_key, $campaign_data);
        }

        $all_ok = true;
        $campaign_ids = array();
        foreach ($results as $r) {
            if (empty($r['success'])) {
                $all_ok = false;
            } else {
                if (!empty($r['campaign_id'])) {
                    $campaign_ids[] = $r['campaign_id'];
                }
            }
        }

        if ($all_ok && !empty($campaign_ids)) {
            // Mark as triggered
            update_post_meta($post->ID, '_sendgrid_campaign_triggered', true);
            update_post_meta($post->ID, '_sendgrid_campaign_id', $campaign_ids[0]);
            if (count($campaign_ids) > 1) {
                update_post_meta($post->ID, '_sendgrid_campaign_ids', wp_json_encode($campaign_ids));
            }
            update_post_meta($post->ID, '_sendgrid_campaign_triggered_at', current_time('mysql'));
            
            // Log success
            $this->logger->log('success', 'Campaign triggered successfully', array(
                'post_id' => $post->ID,
                'post_title' => $post->post_title,
                'campaign_id' => $campaign_ids[0],
                'campaign_ids' => $campaign_ids,
                'batch_sending' => $batch_enabled,
                'which_list' => $which_list,
                'batch_delay_minutes' => $batch_delay,
            ));
        } else {
            $first_error = null;
            foreach ($results as $r) {
                if (empty($r['success']) && isset($r['error'])) {
                    $first_error = $r['error'];
                    break;
                }
            }
            // Log error
            $this->logger->log('error', 'Failed to trigger campaign', array(
                'post_id' => $post->ID,
                'post_title' => $post->post_title,
                'campaign_data' => $base_campaign,
                'results' => $results,
                'error' => $first_error ? $first_error : 'Unknown error'
            ));
        }
    }
    
    /**
     * Get email content for the post using custom template
     */
    private function get_email_content($post) {
        // Get merged template (no legacy header/body/footer fallback)
        $template = get_option('ltl_sendgrid_email_template', '');
        
        // If still no template, use default
        if (empty(trim($template))) {
            return $this->get_default_email_content($post);
        }
        
        // Process template with variables
        $processed = $this->process_template($template, $post);
        
        // Wrap in HTML structure if not already wrapped
        if (strpos($processed, '<!DOCTYPE') === false && strpos($processed, '<html') === false) {
            $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . esc_html($post->post_title) . '</title>
</head>
<body>
' . $processed . '
</body>
</html>';
        } else {
            $html = $processed;
        }
        
        return $html;
    }
    
    /**
     * Get default email content (fallback)
     */
    private function get_default_email_content($post) {
        $permalink = get_permalink($post->ID);
        $excerpt = has_excerpt($post->ID) ? get_the_excerpt($post->ID) : wp_trim_words($post->post_content, 55);
        
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . esc_html($post->post_title) . '</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h1 style="color: #2c3e50;">' . esc_html($post->post_title) . '</h1>
    <p style="font-size: 16px; color: #666;">' . wp_kses_post($excerpt) . '</p>
    <a href="' . esc_url($permalink) . '" style="display: inline-block; background-color: #3498db; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; margin-top: 20px;">Read More</a>
</body>
</html>';
        
        return $html;
    }
    
    /**
     * Process template and replace variables
     */
    private function process_template($template, $post) {
        if (empty($template)) {
            return '';
        }
        
        $permalink = get_permalink($post->ID);
        $excerpt = has_excerpt($post->ID) ? get_the_excerpt($post->ID) : wp_trim_words($post->post_content, 55);
        $content = apply_filters('the_content', $post->post_content);
        
        // Get publish date in format: dd Month YYYY H:m AM/PM
        $publish_date = get_the_date('j F Y g:i A', $post->ID);
        
        // Get post author name
        $author = get_the_author_meta('display_name', $post->post_author);
        
        // Get current year
        $current_year = date('Y');
        
        // Get categories
        $categories = get_the_category($post->ID);
        $category_names = array();
        if (!empty($categories)) {
            foreach ($categories as $category) {
                $category_names[] = $category->name;
            }
        }
        $categories_text = implode(', ', $category_names);
        
        // Build unsubscribe link: custom_unsubscribe_url?ce={{email}}
        $custom_unsub_url = get_option('ltl_sendgrid_custom_unsubscribe_url', '');
        $unsubscribe_link = '';
        if (!empty($custom_unsub_url)) {
            $separator = (strpos($custom_unsub_url, '?') !== false) ? '&' : '?';
            $unsubscribe_link = esc_url($custom_unsub_url) . $separator . 'ce={{email}}';
        }

        // Replace variables
        $replacements = array(
            '{{post_title}}' => esc_html($post->post_title),
            '{{post_excerpt}}' => wp_kses_post($excerpt),
            '{{post_content}}' => wp_kses_post($content),
            '{{post_permalink}}' => esc_url($permalink),
            '{{post_publish_date}}' => esc_html($publish_date),
            '{{post_categories}}' => esc_html($categories_text),
            '{{post_author}}' => esc_html($author),
            '{{current_year}}' => esc_html($current_year),
            '{{unsubscribe_link}}' => $unsubscribe_link,
        );
        
        $processed = str_replace(array_keys($replacements), array_values($replacements), $template);
        
        return $processed;
    }
    
    
    /**
     * Get plain text content for email
     */
    private function get_plain_content($post) {
        // Get merged template (no legacy header/body/footer fallback)
        $template = get_option('ltl_sendgrid_email_template', '');

        if (empty(trim($template))) {
            $processed = $this->get_default_email_content($post);
        } else {
            // Process template
            $processed = $this->process_template($template, $post);
        }
        
        // Strip HTML tags for plain text
        $plain = wp_strip_all_tags($processed);
        
        // Replace [Unsubscribe] with plain text version
        $plain = str_replace('[Unsubscribe]', 'Unsubscribe: [Unsubscribe]', $plain);
        
        return $plain;
    }
    
    /**
     * Get email subject with variables replaced
     */
    private function get_email_subject($post) {
        $subject_template = get_option('ltl_sendgrid_email_subject', '{{post_title}}');
        
        $permalink = get_permalink($post->ID);
        $publish_date = get_the_date('j F Y g:i A', $post->ID);
        $author = get_the_author_meta('display_name', $post->post_author);
        $current_year = date('Y');
        $categories = get_the_category($post->ID);
        $category_names = array();
        if (!empty($categories)) {
            foreach ($categories as $category) {
                $category_names[] = $category->name;
            }
        }
        $categories_text = implode(', ', $category_names);
        
        $replacements = array(
            '{{post_title}}' => $post->post_title,
            '{{post_excerpt}}' => wp_trim_words($post->post_content, 20),
            '{{post_permalink}}' => $permalink,
            '{{post_publish_date}}' => $publish_date,
            '{{post_categories}}' => $categories_text,
            '{{post_author}}' => $author,
            '{{current_year}}' => $current_year,
        );
        
        $subject = str_replace(array_keys($replacements), array_values($replacements), $subject_template);
        
        return sanitize_text_field($subject);
    }

    // -------------------------------------------------------------------------
    // Unsubscribe shortcode
    // -------------------------------------------------------------------------

    /**
     * Enqueue unsubscribe form assets.
     * Loaded on every frontend page so the script is always available regardless
     * of how the shortcode is embedded (Gutenberg blocks, page builders, etc.).
     * The CSS/JS only activates when #ltl-unsub-btn exists in the DOM.
     */
    public function enqueue_unsubscribe_assets() {
        if (is_admin()) {
            return;
        }
        wp_enqueue_style(
            'ltl-sendgrid-unsubscribe',
            LTL_SENDGRID_PLUGIN_URL . 'assets/css/unsubscribe.css',
            array(),
            LTL_SENDGRID_VERSION
        );
        wp_enqueue_script(
            'ltl-sendgrid-unsubscribe',
            LTL_SENDGRID_PLUGIN_URL . 'assets/js/unsubscribe.js',
            array('jquery'),
            LTL_SENDGRID_VERSION,
            true
        );
        wp_localize_script('ltl-sendgrid-unsubscribe', 'ltlUnsubscribe', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('ltl_unsubscribe_nonce'),
            'home_url' => home_url('/'),
            'i18n'     => array(
                'loading'       => __('Processing…', 'ltl-wp-post-sendgrid'),
                'invalid_email' => __('Please enter a valid email address.', 'ltl-wp-post-sendgrid'),
                'error'         => __('Something went wrong. Please try again.', 'ltl-wp-post-sendgrid'),
            ),
        ));
    }

    /**
     * Render [ltl_sendgrid_unsubscribe] shortcode
     */
    public function render_unsubscribe_shortcode($atts) {
        $email = '';
        if (isset($_GET['ce'])) {
            $email = sanitize_email(wp_unslash($_GET['ce']));
        }

        ob_start();
        ?>
        <div class="ltl-unsub-wrap" id="ltl-unsub-wrap">
            <div class="ltl-unsub-card" id="ltl-unsub-card">
                <div class="ltl-unsub-icon">&#9993;</div>
                <h2 class="ltl-unsub-heading"><?php esc_html_e('Unsubscribe', 'ltl-wp-post-sendgrid'); ?></h2>

                <div id="ltl-unsub-form-area">
                    <?php if ($email) : ?>
                        <p class="ltl-unsub-email-label">
                            <?php
                            printf(
                                esc_html__('You are about to unsubscribe: %s', 'ltl-wp-post-sendgrid'),
                                '<strong>' . esc_html($email) . '</strong>'
                            );
                            ?>
                        </p>
                        <input type="hidden" id="ltl-unsub-email" value="<?php echo esc_attr($email); ?>" />
                    <?php else : ?>
                        <p class="ltl-unsub-email-label"><?php esc_html_e('Enter your email address to unsubscribe:', 'ltl-wp-post-sendgrid'); ?></p>
                        <input type="email" id="ltl-unsub-email" class="ltl-unsub-email-input" placeholder="<?php esc_attr_e('you@example.com', 'ltl-wp-post-sendgrid'); ?>" required />
                    <?php endif; ?>

                    <div class="ltl-unsub-notice" id="ltl-unsub-notice" style="display:none;"></div>

                    <div class="ltl-unsub-actions">
                        <button type="button" id="ltl-unsub-btn" class="ltl-btn ltl-btn-unsub">
                            <?php esc_html_e('Unsubscribe', 'ltl-wp-post-sendgrid'); ?>
                        </button>
                        <a href="<?php echo esc_url(home_url('/')); ?>" class="ltl-btn ltl-btn-home">
                            <?php esc_html_e('Go to Homepage', 'ltl-wp-post-sendgrid'); ?>
                        </a>
                    </div>
                </div>

                <div id="ltl-unsub-success-area" style="display:none;">
                    <div class="ltl-unsub-success-icon">&#10003;</div>
                    <p class="ltl-unsub-success-msg">
                        <?php esc_html_e('You have been successfully unsubscribed. You will no longer receive emails from us.', 'ltl-wp-post-sendgrid'); ?>
                    </p>
                    <a href="<?php echo esc_url(home_url('/')); ?>" class="ltl-btn ltl-btn-home">
                        <?php esc_html_e('Go to Homepage', 'ltl-wp-post-sendgrid'); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX: process unsubscription request (public, no login required)
     */
    public function ajax_unsubscribe_contact() {
        check_ajax_referer('ltl_unsubscribe_nonce', 'nonce');

        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';

        if (!is_email($email)) {
            wp_send_json_error(array('message' => __('Invalid email address.', 'ltl-wp-post-sendgrid')));
        }

        $api_key  = get_option('ltl_sendgrid_api_key', '');
        $group_id = absint(get_option('ltl_sendgrid_suppression_group_id', 0));

        if (empty($api_key)) {
            wp_send_json_error(array('message' => __('SendGrid is not configured.', 'ltl-wp-post-sendgrid')));
        }

        if (!$group_id) {
            wp_send_json_error(array('message' => __('No suppression group configured.', 'ltl-wp-post-sendgrid')));
        }

        $result = $this->sendgrid_api->unsubscribe_contact($api_key, $group_id, $email);

        if ($result['success']) {
            $this->logger->log('success', 'Contact unsubscribed', array(
                'email'    => $email,
                'group_id' => $group_id,
            ));
            wp_send_json_success(array('message' => __('You have been successfully unsubscribed.', 'ltl-wp-post-sendgrid')));
        } else {
            $this->logger->log('error', 'Unsubscribe failed', array(
                'email'    => $email,
                'group_id' => $group_id,
                'error'    => isset($result['error']) ? $result['error'] : 'unknown',
            ));
            wp_send_json_error(array('message' => isset($result['error']) ? $result['error'] : __('Unsubscribe failed.', 'ltl-wp-post-sendgrid')));
        }
    }
}

// Initialize plugin
function ltl_wp_post_sendgrid_init() {
    return LTL_WP_Post_SendGrid::get_instance();
}

/**
 * Schedule daily cron at Send Time (uses site timezone from WP settings)
 */
function ltl_sendgrid_schedule_daily_cron() {
    $send_time = get_option('ltl_sendgrid_send_time', '09:00');
    $parts = array_map('intval', explode(':', $send_time));
    $hour = isset($parts[0]) ? $parts[0] : 9;
    $min  = isset($parts[1]) ? $parts[1] : 0;

    $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
    $now = new DateTime('now', $tz);
    $target = clone $now;
    $target->setTime($hour, $min, 0);
    if ($now >= $target) {
        $target->modify('+1 day');
    }
    wp_schedule_event($target->getTimestamp(), 'daily', 'ltl_sendgrid_daily_send');
}

/**
 * Clear scheduled daily cron
 */
function ltl_sendgrid_clear_daily_cron() {
    wp_clear_scheduled_hook('ltl_sendgrid_daily_send');
}

// Register activation/deactivation hooks
register_activation_hook(__FILE__, 'ltl_sendgrid_activate');
register_deactivation_hook(__FILE__, 'ltl_sendgrid_deactivate');

/**
 * Activation hook
 */
function ltl_sendgrid_activate() {
    require_once LTL_SENDGRID_PLUGIN_DIR . 'includes/class-sendgrid-logger.php';
    $logger = new LTL_SendGrid_Logger();
    $logger->create_log_table();
    ltl_sendgrid_schedule_daily_cron();
}

/**
 * Deactivation hook - clear cron
 */
function ltl_sendgrid_deactivate() {
    ltl_sendgrid_clear_daily_cron();
}

// Start the plugin
add_action('plugins_loaded', 'ltl_wp_post_sendgrid_init');

