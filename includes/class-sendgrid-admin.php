<?php
/**
 * SendGrid Admin Interface
 */

if (!defined('ABSPATH')) {
    exit;
}

class LTL_SendGrid_Admin {
    
    private $logger;
    private $api;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new LTL_SendGrid_Logger();
        $this->api = new LTL_SendGrid_API();
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('add_meta_boxes', array($this, 'add_post_meta_box'));
        add_action('admin_notices', array($this, 'settings_admin_notices'));
        
        // Register AJAX handlers
        add_action('wp_ajax_ltl_test_sendgrid_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_ltl_load_sendgrid_senders', array($this, 'ajax_load_senders'));
        add_action('wp_ajax_ltl_load_sendgrid_lists', array($this, 'ajax_load_lists'));
        add_action('wp_ajax_ltl_load_sendgrid_segments', array($this, 'ajax_load_segments'));
        add_action('wp_ajax_ltl_load_sendgrid_suppression_groups', array($this, 'ajax_load_suppression_groups'));
        add_action('wp_ajax_ltl_load_sendgrid_designs', array($this, 'ajax_load_designs'));
        add_action('wp_ajax_ltl_get_sendgrid_design', array($this, 'ajax_get_design'));
        add_action('wp_ajax_ltl_send_test_email', array($this, 'ajax_send_test_email'));
        add_action('wp_ajax_ltl_send_test_email_settings', array($this, 'ajax_send_test_email_settings'));
        add_action('wp_ajax_ltl_clear_sendgrid_flag', array($this, 'ajax_clear_sendgrid_flag'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('SendGrid Campaigns', 'ltl-wp-post-sendgrid'),
            __('SendGrid', 'ltl-wp-post-sendgrid'),
            'manage_options',
            'ltl-sendgrid',
            array($this, 'render_settings_page'),
            'dashicons-email-alt',
            30
        );
        
        add_submenu_page(
            'ltl-sendgrid',
            __('Settings', 'ltl-wp-post-sendgrid'),
            __('Settings', 'ltl-wp-post-sendgrid'),
            'manage_options',
            'ltl-sendgrid',
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            'ltl-sendgrid',
            __('Campaign Logs', 'ltl-wp-post-sendgrid'),
            __('Logs', 'ltl-wp-post-sendgrid'),
            'manage_options',
            'ltl-sendgrid-logs',
            array($this, 'render_logs_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_api_key', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_sandbox_mode', array('sanitize_callback' => 'absint'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_sender_id', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_which_list', array('sanitize_callback' => array($this, 'sanitize_which_list')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_list_ids', array('sanitize_callback' => array($this, 'sanitize_list_ids')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_segment_ids', array('sanitize_callback' => array($this, 'sanitize_segment_ids')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_send_time', array('sanitize_callback' => array($this, 'sanitize_send_time')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_batch_sending', array('sanitize_callback' => 'absint'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_batch_delay', array('sanitize_callback' => array($this, 'sanitize_batch_delay')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_suppression_group_id', array('sanitize_callback' => 'absint'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_custom_unsubscribe_url', array('sanitize_callback' => 'esc_url_raw'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_email_subject', array('sanitize_callback' => array($this, 'sanitize_email_subject')));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_email_design_id', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('ltl_sendgrid_settings', 'ltl_sendgrid_email_template', array('sanitize_callback' => 'wp_kses_post'));
        
        add_settings_section(
            'ltl_sendgrid_main_section',
            __('SendGrid Configuration', 'ltl-wp-post-sendgrid'),
            array($this, 'settings_section_callback'),
            'ltl-sendgrid'
        );
        
        add_settings_field(
            'ltl_sendgrid_api_key',
            __('API Key', 'ltl-wp-post-sendgrid'),
            array($this, 'api_key_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_sandbox_mode',
            __('API Mode', 'ltl-wp-post-sendgrid'),
            array($this, 'sandbox_mode_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_sender_id',
            __('Sender ID', 'ltl-wp-post-sendgrid'),
            array($this, 'sender_id_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_which_list',
            __('Audience Source', 'ltl-wp-post-sendgrid'),
            array($this, 'which_list_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );

        add_settings_field(
            'ltl_sendgrid_list_ids',
            __('List IDs', 'ltl-wp-post-sendgrid'),
            array($this, 'list_ids_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );

        add_settings_field(
            'ltl_sendgrid_segment_ids',
            __('Segment IDs', 'ltl-wp-post-sendgrid'),
            array($this, 'segment_ids_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );

        add_settings_field(
            'ltl_sendgrid_send_time',
            __('Send Time', 'ltl-wp-post-sendgrid'),
            array($this, 'send_time_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );

        add_settings_field(
            'ltl_sendgrid_batch_sending',
            __('Batch Sending', 'ltl-wp-post-sendgrid'),
            array($this, 'batch_sending_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );

        add_settings_field(
            'ltl_sendgrid_batch_delay',
            __('Batch Delay (minutes)', 'ltl-wp-post-sendgrid'),
            array($this, 'batch_delay_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_suppression_group_id',
            __('Suppression Group ID', 'ltl-wp-post-sendgrid'),
            array($this, 'suppression_group_id_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_custom_unsubscribe_url',
            __('Custom Unsubscribe URL', 'ltl-wp-post-sendgrid'),
            array($this, 'custom_unsubscribe_url_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_main_section'
        );
        
        add_settings_section(
            'ltl_sendgrid_template_section',
            __('Email Template', 'ltl-wp-post-sendgrid'),
            array($this, 'template_section_callback'),
            'ltl-sendgrid'
        );
        
        add_settings_field(
            'ltl_sendgrid_email_subject',
            __('Email Subject', 'ltl-wp-post-sendgrid'),
            array($this, 'email_subject_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_template_section'
        );
        
        add_settings_field(
            'ltl_sendgrid_email_design_id',
            __('Email Design', 'ltl-wp-post-sendgrid'),
            array($this, 'email_design_id_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_template_section'
        );

        add_settings_field(
            'ltl_sendgrid_email_template',
            __('Email Template', 'ltl-wp-post-sendgrid'),
            array($this, 'email_template_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_template_section'
        );
        
        add_settings_section(
            'ltl_sendgrid_test_section',
            __('Test Email', 'ltl-wp-post-sendgrid'),
            array($this, 'test_section_callback'),
            'ltl-sendgrid'
        );
        
        add_settings_field(
            'ltl_sendgrid_test_email',
            __('Send Test Email', 'ltl-wp-post-sendgrid'),
            array($this, 'test_email_field_callback'),
            'ltl-sendgrid',
            'ltl_sendgrid_test_section'
        );
    }
    
    /**
     * Sanitize list IDs
     */
    public function sanitize_list_ids($input) {
        if (!is_array($input)) {
            return array();
        }
        $sanitized = array_map('sanitize_text_field', $input);
        return array_filter($sanitized); // Remove empty values
    }

    /**
     * Sanitize segment IDs
     */
    public function sanitize_segment_ids($input) {
        if (!is_array($input)) {
            return array();
        }
        $sanitized = array_map('sanitize_text_field', $input);
        return array_filter($sanitized);
    }

    /**
     * Sanitize which_list option
     */
    public function sanitize_which_list($input) {
        $input = sanitize_text_field($input);
        return in_array($input, array('lists', 'segments'), true) ? $input : 'lists';
    }

    /**
     * Sanitize batch delay (minutes): min 15 max 30, default 30
     */
    public function sanitize_batch_delay($input) {
        $val = absint($input);
        if ($val < 15) {
            $val = 15;
        }
        if ($val > 30) {
            $val = 30;
        }
        return $val;
    }
    
    /**
     * Sanitize email subject with success message
     */
    public function sanitize_email_subject($input) {
        static $message_shown = false;
        
        if (!$message_shown && isset($_POST['submit'])) {
            add_settings_error(
                'ltl_sendgrid_settings',
                'settings_updated',
                __('Settings saved successfully.', 'ltl-wp-post-sendgrid'),
                'updated'
            );
            $message_shown = true;
        }
        
        return sanitize_text_field($input);
    }
    
    /**
     * Display admin notices for settings
     */
    public function settings_admin_notices() {
        // This will be handled by settings_errors() in the render function
    }
    
    /**
     * Settings section callback
     */
    public function settings_section_callback() {
        echo '<p>' . __('Configure your SendGrid API settings below.', 'ltl-wp-post-sendgrid') . '</p>';
    }
    
    /**
     * Template section callback
     */
    public function template_section_callback() {
        echo '<p>' . __('Customize your email template. Use variables in double curly brackets like {{post_title}}.', 'ltl-wp-post-sendgrid') . '</p>';
        echo '<div style="margin: 15px 0; padding: 10px; background: #f0f0f1; border-left: 4px solid #2271b1;">';
        echo '<strong>' . __('Available Variables:', 'ltl-wp-post-sendgrid') . '</strong><br>';
        echo '<code>{{post_title}}</code> - ' . __('The blog post title', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_excerpt}}</code> - ' . __('The blog post excerpt', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_content}}</code> - ' . __('The full blog post content', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_permalink}}</code> - ' . __('The blog post permalink URL', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_publish_date}}</code> - ' . __('The blog post publish date', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_categories}}</code> - ' . __('The blog post categories (comma-separated)', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{post_author}}</code> - ' . __('The blog post author name', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{current_year}}</code> - ' . __('The current year', 'ltl-wp-post-sendgrid') . '<br>';
        echo '<code>{{unsubscribe_link}}</code> - ' . __('Full unsubscribe URL with the recipient\'s email pre-filled (requires Custom Unsubscribe URL to be set)', 'ltl-wp-post-sendgrid');
        echo '</div>';
    }
    
    /**
     * Email subject field callback
     */
    public function email_subject_field_callback() {
        $subject = get_option('ltl_sendgrid_email_subject', '{{post_title}}');
        ?>
        <input type="text" id="ltl_sendgrid_email_subject" name="ltl_sendgrid_email_subject" value="<?php echo esc_attr($subject); ?>" class="regular-text" />
        <div style="margin-top: 5px;">
            <button type="button" class="button button-small insert-variable" data-variable="post_title" data-target="ltl_sendgrid_email_subject">Insert {{post_title}}</button>
            <button type="button" class="button button-small insert-variable" data-variable="post_permalink" data-target="ltl_sendgrid_email_subject">Insert {{post_permalink}}</button>
            <button type="button" class="button button-small insert-variable" data-variable="post_publish_date" data-target="ltl_sendgrid_email_subject">Insert {{post_publish_date}}</button>
            <button type="button" class="button button-small insert-variable" data-variable="post_categories" data-target="ltl_sendgrid_email_subject">Insert {{post_categories}}</button>
            <button type="button" class="button button-small insert-variable" data-variable="post_author" data-target="ltl_sendgrid_email_subject">Insert {{post_author}}</button>
            <button type="button" class="button button-small insert-variable" data-variable="current_year" data-target="ltl_sendgrid_email_subject">Insert {{current_year}}</button>
        </div>
        <p class="description"><?php _e('Email subject line. You can use variables here.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }

    /**
     * Email design ID field callback
     *
     * Loads SendGrid Designs via GET /v3/designs and allows loading a design's HTML
     * via GET /v3/designs/{id} into the Email Template editor.
     */
    public function email_design_id_field_callback() {
        $design_id = get_option('ltl_sendgrid_email_design_id', '');
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <div id="designs-container" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <select name="ltl_sendgrid_email_design_id" id="ltl_sendgrid_email_design_id" class="regular-text" style="max-width: 420px;">
                <option value=""><?php _e('-- Select a Design --', 'ltl-wp-post-sendgrid'); ?></option>
            </select>
            <input type="hidden" id="email_design_id_value" value="<?php echo esc_attr($design_id); ?>" />
            <?php if (!empty($api_key)): ?>
                <button type="button" class="button" id="load-designs"><?php _e('Load Designs', 'ltl-wp-post-sendgrid'); ?></button>
                <button type="button" class="button button-secondary" id="load-selected-design"><?php _e('Load Selected Design into Template', 'ltl-wp-post-sendgrid'); ?></button>
                <span id="design-load-result" style="margin-left: 6px;"></span>
            <?php else: ?>
                <span style="color:#646970;"><?php _e('Enter API key to load designs.', 'ltl-wp-post-sendgrid'); ?></span>
            <?php endif; ?>
        </div>
        <p class="description">
            <?php _e('Select a SendGrid Design. Use "Load Selected Design into Template" to fetch the design HTML and overwrite the Email Template editor (you must click Save Changes to persist).', 'ltl-wp-post-sendgrid'); ?>
        </p>
        <?php
    }
    
    /**
     * Email template field callback (merged header, body, footer)
     */
    public function email_template_field_callback() {
        // Get merged template (no legacy header/body/footer fallback)
        $template = get_option('ltl_sendgrid_email_template', '');
        ?>
        <div class="template-editor-container">
            <div class="template-variables" style="margin-bottom: 10px;">
                <button type="button" class="button button-small insert-variable" data-variable="post_title" data-target="ltl_sendgrid_email_template">Insert {{post_title}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_excerpt" data-target="ltl_sendgrid_email_template">Insert {{post_excerpt}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_content" data-target="ltl_sendgrid_email_template">Insert {{post_content}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_permalink" data-target="ltl_sendgrid_email_template">Insert {{post_permalink}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_publish_date" data-target="ltl_sendgrid_email_template">Insert {{post_publish_date}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_categories" data-target="ltl_sendgrid_email_template">Insert {{post_categories}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="post_author" data-target="ltl_sendgrid_email_template">Insert {{post_author}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="current_year" data-target="ltl_sendgrid_email_template">Insert {{current_year}}</button>
                <button type="button" class="button button-small insert-variable" data-variable="unsubscribe_link" data-target="ltl_sendgrid_email_template">Insert {{unsubscribe_link}}</button>
            </div>
            <?php
            wp_editor(
                $template,
                'ltl_sendgrid_email_template',
                array(
                    'textarea_name' => 'ltl_sendgrid_email_template',
                    'textarea_rows' => 20,
                    'media_buttons' => true,
                    'teeny' => false,
                    'tinymce' => array(
                        'toolbar1' => 'bold,italic,underline,bullist,numlist,link,unlink,image,code,fullscreen',
                        'toolbar2' => 'formatselect,fontselect,fontsizeselect,forecolor,backcolor,alignleft,aligncenter,alignright,alignjustify',
                    ),
                )
            );
            ?>
        </div>
        <p class="description"><?php _e('Complete HTML email template. You can use the visual editor and insert images from the media library. This replaces the previous header/body/footer sections.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }
    
    /**
     * Test section callback
     */
    public function test_section_callback() {
        echo '<p>' . __('Send a test email to verify your template and SendGrid configuration. Select a blog post to use as sample content.', 'ltl-wp-post-sendgrid') . '</p>';
    }
    
    /**
     * Test email field callback
     */
    public function test_email_field_callback() {
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <div id="test-email-container">
            <?php if (empty($api_key)): ?>
                <p style="color: #d63638;"><?php _e('Please configure your SendGrid API key first.', 'ltl-wp-post-sendgrid'); ?></p>
            <?php else: ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="test_email_address"><?php _e('Email Address', 'ltl-wp-post-sendgrid'); ?></label>
                        </th>
                        <td>
                            <input type="email" id="test_email_address" class="regular-text" placeholder="test@example.com" />
                            <p class="description"><?php _e('Enter the email address to send the test email to.', 'ltl-wp-post-sendgrid'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="test_email_post_id"><?php _e('Sample Post', 'ltl-wp-post-sendgrid'); ?></label>
                        </th>
                        <td>
                            <?php
                            $args = array(
                                'post_type' => 'post',
                                'post_status' => 'publish',
                                'posts_per_page' => 20,
                                'orderby' => 'date',
                                'order' => 'DESC'
                            );
                            $posts = get_posts($args);
                            ?>
                            <select id="test_email_post_id" class="regular-text">
                                <option value=""><?php _e('-- Select a Post --', 'ltl-wp-post-sendgrid'); ?></option>
                                <?php foreach ($posts as $post): ?>
                                    <option value="<?php echo esc_attr($post->ID); ?>"><?php echo esc_html($post->post_title); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php _e('Select a blog post to use as sample content for the test email.', 'ltl-wp-post-sendgrid'); ?></p>
                        </td>
                    </tr>
                </table>
                <p>
                    <button type="button" class="button button-primary" id="send-test-email-settings"><?php _e('Send Test Email', 'ltl-wp-post-sendgrid'); ?></button>
                    <span id="test-email-settings-result" style="margin-left: 10px;"></span>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * API key field callback
     */
    public function api_key_field_callback() {
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <input type="password" name="ltl_sendgrid_api_key" value="<?php echo esc_attr($api_key); ?>" class="regular-text" />
        <p class="description"><?php _e('Enter your SendGrid API key. You can create one in your SendGrid account settings.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php if (!empty($api_key)): ?>
            <button type="button" class="button" id="test-connection"><?php _e('Test Connection', 'ltl-wp-post-sendgrid'); ?></button>
            <span id="connection-result"></span>
        <?php endif; ?>
        <?php
    }
    
    /**
     * Sandbox mode field callback
     */
    public function sandbox_mode_field_callback() {
        $sandbox_mode = get_option('ltl_sendgrid_sandbox_mode', 0);
        ?>
        <label>
            <input type="checkbox" name="ltl_sendgrid_sandbox_mode" value="1" <?php checked($sandbox_mode, 1); ?> />
            <?php _e('Enable Sandbox Mode', 'ltl-wp-post-sendgrid'); ?>
        </label>
        <p class="description"><?php _e('When enabled, emails will not be sent. Use this for testing without sending actual emails.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }
    
    /**
     * Sender ID field callback
     */
    public function sender_id_field_callback() {
        $sender_id = get_option('ltl_sendgrid_sender_id', '');
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <select name="ltl_sendgrid_sender_id" id="ltl_sendgrid_sender_id" class="regular-text">
            <option value=""><?php _e('-- Select Sender --', 'ltl-wp-post-sendgrid'); ?></option>
        </select>
        <input type="hidden" id="sender_id_value" value="<?php echo esc_attr($sender_id); ?>" />
        <p class="description"><?php _e('Select the email sender from your SendGrid verified senders.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php if (!empty($api_key)): ?>
            <button type="button" class="button" id="load-senders"><?php _e('Load Senders', 'ltl-wp-post-sendgrid'); ?></button>
            <div id="senders-list"></div>
        <?php endif; ?>
        <?php
    }
    
    /**
     * List IDs field callback
     */
    public function list_ids_field_callback() {
        $list_ids = get_option('ltl_sendgrid_list_ids', array());
        if (!is_array($list_ids)) {
            $list_ids = array();
        }
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <div id="lists-container">
            <select name="ltl_sendgrid_list_ids[]" id="ltl_sendgrid_list_ids" class="regular-text" multiple style="min-height: 100px;">
                <option value=""><?php _e('-- Select Lists --', 'ltl-wp-post-sendgrid'); ?></option>
            </select>
            <input type="hidden" id="list_ids_value" value="<?php echo esc_attr(implode(',', $list_ids)); ?>" />
        </div>
        <p class="description"><?php _e('Select one or more contact lists to send campaigns to. Hold Ctrl/Cmd to select multiple.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php if (!empty($api_key)): ?>
            <button type="button" class="button" id="load-lists"><?php _e('Load Lists', 'ltl-wp-post-sendgrid'); ?></button>
            <div id="lists-list"></div>
        <?php endif; ?>
        <?php
    }

    /**
     * Which list field callback (lists vs segments)
     */
    public function which_list_field_callback() {
        $which = get_option('ltl_sendgrid_which_list', 'lists');
        ?>
        <select name="ltl_sendgrid_which_list" id="ltl_sendgrid_which_list" class="regular-text" style="max-width: 240px;">
            <option value="lists" <?php selected($which, 'lists'); ?>><?php _e('Send to Lists', 'ltl-wp-post-sendgrid'); ?></option>
            <option value="segments" <?php selected($which, 'segments'); ?>><?php _e('Send to Segments', 'ltl-wp-post-sendgrid'); ?></option>
        </select>
        <p class="description"><?php _e('Choose whether campaigns should be sent to Contact Lists or Segments. The unused field will be disabled.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }

    /**
     * Segment IDs field callback (multi-select)
     */
    public function segment_ids_field_callback() {
        $segment_ids = get_option('ltl_sendgrid_segment_ids', array());
        if (!is_array($segment_ids)) {
            $segment_ids = array();
        }
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <div id="segments-container">
            <select name="ltl_sendgrid_segment_ids[]" id="ltl_sendgrid_segment_ids" class="regular-text" multiple style="min-height: 100px;">
                <option value=""><?php _e('-- Select Segments --', 'ltl-wp-post-sendgrid'); ?></option>
            </select>
            <input type="hidden" id="segment_ids_value" value="<?php echo esc_attr(implode(',', $segment_ids)); ?>" />
        </div>
        <p class="description"><?php _e('Select one or more segments to send campaigns to. Hold Ctrl/Cmd to select multiple.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php if (!empty($api_key)): ?>
            <button type="button" class="button" id="load-segments"><?php _e('Load Segments', 'ltl-wp-post-sendgrid'); ?></button>
            <div id="segments-list"></div>
        <?php endif; ?>
        <?php
    }

    /**
     * Sanitize send time (HH:MM format, 24-hour)
     */
    public function sanitize_send_time($value) {
        $value = sanitize_text_field($value);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value)) {
            return $value;
        }
        return '09:00';
    }

    /**
     * Send Time (hour and minute for daily cron)
     */
    public function send_time_field_callback() {
        $send_time = get_option('ltl_sendgrid_send_time', '09:00');
        $tz_string = wp_timezone_string();
        ?>
        <input type="time" id="ltl_sendgrid_send_time" name="ltl_sendgrid_send_time" value="<?php echo esc_attr($send_time); ?>" />
        <p class="description"><?php
            printf(
                __('Daily time to check for new posts and send campaigns. Uses site timezone: %s.', 'ltl-wp-post-sendgrid'),
                esc_html($tz_string ?: __('UTC', 'ltl-wp-post-sendgrid'))
            );
        ?></p>
        <?php
    }

    /**
     * Batch sending checkbox
     */
    public function batch_sending_field_callback() {
        $batch = get_option('ltl_sendgrid_batch_sending', 0);
        ?>
        <label>
            <input type="checkbox" id="ltl_sendgrid_batch_sending" name="ltl_sendgrid_batch_sending" value="1" <?php checked($batch, 1); ?> />
            <?php _e('Enable batch sending (one Single Send per selected list/segment)', 'ltl-wp-post-sendgrid'); ?>
        </label>
        <p class="description"><?php _e('If enabled, multiple Single Sends are created and scheduled in intervals per selected List ID or Segment ID.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }

    /**
     * Batch delay (minutes)
     */
    public function batch_delay_field_callback() {
        $delay = get_option('ltl_sendgrid_batch_delay', 30);
        $batch = get_option('ltl_sendgrid_batch_sending', 0);
        ?>
        <input type="number" min="15" max="30" step="1" id="ltl_sendgrid_batch_delay" name="ltl_sendgrid_batch_delay" value="<?php echo esc_attr($delay); ?>" style="max-width: 120px;" <?php disabled(!$batch); ?> />
        <p class="description"><?php _e('Minutes between each batch send. Min 15, Max 30, Default 30. Enabled only when Batch Sending is checked.', 'ltl-wp-post-sendgrid'); ?></p>
        <?php
    }
    
    /**
     * Suppression Group ID field callback
     */
    public function suppression_group_id_field_callback() {
        $suppression_group_id = get_option('ltl_sendgrid_suppression_group_id', '');
        $api_key = get_option('ltl_sendgrid_api_key', '');
        ?>
        <select name="ltl_sendgrid_suppression_group_id" id="ltl_sendgrid_suppression_group_id" class="regular-text">
            <option value=""><?php _e('-- Select Suppression Group --', 'ltl-wp-post-sendgrid'); ?></option>
        </select>
        <input type="hidden" id="suppression_group_id_value" value="<?php echo esc_attr($suppression_group_id); ?>" />
        <p class="description"><?php _e('Select a suppression group for unsubscribe handling. Required for scheduling Single Sends (or provide Custom Unsubscribe URL below).', 'ltl-wp-post-sendgrid'); ?></p>
        <?php if (!empty($api_key)): ?>
            <button type="button" class="button" id="load-suppression-groups"><?php _e('Load Suppression Groups', 'ltl-wp-post-sendgrid'); ?></button>
            <div id="suppression-groups-list"></div>
        <?php endif; ?>
        <?php
    }
    
    /**
     * Custom Unsubscribe URL field callback
     */
    public function custom_unsubscribe_url_field_callback() {
        $custom_unsubscribe_url = get_option('ltl_sendgrid_custom_unsubscribe_url', '');
        ?>
        <input type="url" name="ltl_sendgrid_custom_unsubscribe_url" value="<?php echo esc_attr($custom_unsubscribe_url); ?>" class="regular-text" placeholder="https://example.com/unsubscribe" />
        <p class="description">
            <?php _e('URL of the page containing the <code>[ltl_sendgrid_unsubscribe]</code> shortcode. Required for scheduling Single Sends if Suppression Group ID is not provided.', 'ltl-wp-post-sendgrid'); ?>
            <br />
            <?php _e('In your Email Template, use <code>{{unsubscribe_link}}</code> to insert a full unsubscribe link with the contact\'s email pre-filled (e.g. <code><a href="{{unsubscribe_link}}">Unsubscribe</a></code>).', 'ltl-wp-post-sendgrid'); ?>
        </p>
        <?php
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'ltl-sendgrid') === false && $hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }
        
        wp_enqueue_script('jquery');
        
        if (strpos($hook, 'ltl-sendgrid') !== false) {
            // Store hook for later use
            $this->current_hook = $hook;
            // Add inline script after jQuery is loaded
            add_action('admin_footer', array($this, 'output_admin_js'), 999);
            wp_add_inline_style('wp-admin', $this->get_admin_css());
        }
    }
    
    private $current_hook = '';
    
    /**
     * Output admin JavaScript in footer
     */
    public function output_admin_js() {
        // Only output on the correct page
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'ltl-sendgrid') === false) {
            return;
        }
        ?>
        <script type="text/javascript">
        <?php echo $this->get_admin_js(); ?>
        </script>
        <?php
    }
    
    /**
     * Get admin CSS
     */
    private function get_admin_css() {
        return "
        .template-editor-container {
            margin-bottom: 15px;
        }
        .template-variables {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .template-variables .button {
            margin: 0;
        }
        .template-editor {
            font-family: 'Courier New', Courier, monospace;
            font-size: 13px;
            line-height: 1.5;
        }
        .template-editor-container .description {
            margin-top: 5px;
        }
        ";
    }
    
    /**
     * Get admin JavaScript
     */
    private function get_admin_js() {
        $nonce = wp_create_nonce('ltl_sendgrid_ajax');
        return "
        jQuery(document).ready(function($) {
            function updateWhichListUI() {
                var which = $('#ltl_sendgrid_which_list').val() || 'lists';
                var useLists = which === 'lists';

                $('#ltl_sendgrid_list_ids').prop('disabled', !useLists);
                $('#load-lists').prop('disabled', !useLists);

                $('#ltl_sendgrid_segment_ids').prop('disabled', useLists);
                $('#load-segments').prop('disabled', useLists);
            }

            function updateBatchUI() {
                var enabled = $('#ltl_sendgrid_batch_sending').is(':checked');
                $('#ltl_sendgrid_batch_delay').prop('disabled', !enabled);
            }

            // Auto-load senders and lists on page load if API key exists
            var apiKey = $('input[name=\"ltl_sendgrid_api_key\"]').val();
            if (apiKey) {
                // Load senders automatically
                var senderSelect = $('#ltl_sendgrid_sender_id');
                if (senderSelect.length) {
                    // Use a small delay to ensure DOM is ready
                    setTimeout(function() {
                        if ($('#load-senders').length) {
                            $('#load-senders').trigger('click');
                        }
                    }, 100);
                }
                
                // Load lists automatically
                var listSelect = $('#ltl_sendgrid_list_ids');
                if (listSelect.length) {
                    // Use a small delay to ensure DOM is ready
                    setTimeout(function() {
                        if ($('#load-lists').length) {
                            $('#load-lists').trigger('click');
                        }
                    }, 500); // Delay lists loading slightly after senders
                }

                // Load segments automatically
                var segmentSelect = $('#ltl_sendgrid_segment_ids');
                if (segmentSelect.length) {
                    setTimeout(function() {
                        if ($('#load-segments').length) {
                            $('#load-segments').trigger('click');
                        }
                    }, 650);
                }
                
                // Load suppression groups automatically
                var suppressionGroupSelect = $('#ltl_sendgrid_suppression_group_id');
                if (suppressionGroupSelect.length) {
                    // Use a small delay to ensure DOM is ready
                    setTimeout(function() {
                        if ($('#load-suppression-groups').length) {
                            $('#load-suppression-groups').trigger('click');
                        }
                    }, 800); // Delay suppression groups loading after lists
                }

                // Load designs automatically
                var designSelect = $('#ltl_sendgrid_email_design_id');
                if (designSelect.length) {
                    setTimeout(function() {
                        if ($('#load-designs').length) {
                            $('#load-designs').trigger('click');
                        }
                    }, 1000); // Delay designs loading after suppression groups
                }
            }

            // Init UI states
            updateWhichListUI();
            updateBatchUI();
            $('#ltl_sendgrid_which_list').on('change', updateWhichListUI);
            $('#ltl_sendgrid_batch_sending').on('change', updateBatchUI);
            
            $('#test-connection').on('click', function() {
                var button = $(this);
                var result = $('#connection-result');
                button.prop('disabled', true).text('Testing...');
                result.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_test_sendgrid_connection',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        if (response.success) {
                            result.html('<span style=\"color: green;\">✓ ' + response.data.message + '</span>');
                        } else {
                            result.html('<span style=\"color: red;\">✗ ' + response.data.error + '</span>');
                        }
                    },
                    error: function() {
                        result.html('<span style=\"color: red;\">✗ Connection test failed</span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Test Connection');
                    }
                });
            });
            
            $('#load-senders').on('click', function() {
                var button = $(this);
                var container = $('#senders-list');
                var select = $('#ltl_sendgrid_sender_id');
                button.prop('disabled', true).text('Loading...');
                container.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_load_sendgrid_senders',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        console.log('Senders response:', response);
                        
                        // Check if select element exists
                        if (!select.length) {
                            console.error('Select element #ltl_sendgrid_sender_id not found');
                            container.html('<p style=\"color: red;\">Error: Select element not found.</p>');
                            return;
                        }
                        
                        if (response && response.success && response.data && Array.isArray(response.data) && response.data.length > 0) {
                            // Clear all existing options
                            select.empty();
                            
                            // Add default option
                            select.append('<option value=\"\">-- Select Sender --</option>');
                            
                            var currentSenderId = $('#sender_id_value').val();
                            var optionsAdded = 0;
                            
                            response.data.forEach(function(sender) {
                                if (sender && sender.id) {
                                    var selected = (String(sender.id) === String(currentSenderId)) ? ' selected' : '';
                                    var displayText = '';
                                    
                                    // Build display text - concatenate nickname and from_email
                                    var nickname = sender.nickname || '';
                                    var fromEmail = '';
                                    
                                    if (sender.from && sender.from.email) {
                                        fromEmail = sender.from.email;
                                    } else if (sender.email) {
                                        fromEmail = sender.email;
                                    }
                                    
                                    if (nickname && fromEmail) {
                                        displayText = nickname + ' (' + fromEmail + ')';
                                    } else if (fromEmail) {
                                        displayText = fromEmail;
                                    } else if (nickname) {
                                        displayText = nickname;
                                    } else {
                                        displayText = 'Sender ID: ' + sender.id;
                                    }
                                    
                                    // Escape HTML in display text
                                    displayText = $('<div>').text(displayText).html();
                                    
                                    // Create and append option
                                    var option = $('<option></option>')
                                        .attr('value', String(sender.id))
                                        .text(displayText);
                                    
                                    if (selected) {
                                        option.attr('selected', 'selected');
                                    }
                                    
                                    select.append(option);
                                    optionsAdded++;
                                }
                            });
                            
                            // Update the select value if a sender was previously selected
                            if (currentSenderId) {
                                select.val(currentSenderId);
                            }
                            
                            if (optionsAdded > 0) {
                                container.html('<p style=\"color: green; margin-top: 10px;\">✓ ' + optionsAdded + ' sender(s) loaded</p>');
                            } else {
                                container.html('<p style=\"color: orange; margin-top: 10px;\">Warning: No valid senders found in response.</p>');
                            }
                        } else {
                            var errorMsg = 'No senders found or error loading senders.';
                            if (response && response.data) {
                                if (response.data.error) {
                                    errorMsg = response.data.error;
                                } else if (!Array.isArray(response.data)) {
                                    errorMsg = 'Invalid response format. Expected array.';
                                    console.error('Invalid response data:', response.data);
                                } else if (response.data.length === 0) {
                                    errorMsg = 'No senders found in your SendGrid account.';
                                }
                            }
                            container.html('<p style=\"color: red;\">' + errorMsg + '</p>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error loading senders:', status, error);
                        container.html('<p style=\"color: red;\">Error loading senders: ' + error + '</p>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Senders');
                    }
                });
            });
            
            $('#load-lists').on('click', function() {
                var button = $(this);
                var container = $('#lists-list');
                var select = $('#ltl_sendgrid_list_ids');
                button.prop('disabled', true).text('Loading...');
                container.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_load_sendgrid_lists',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        if (response.success && response.data.length > 0) {
                            select.html('<option value=\"\">-- Select Lists --</option>');
                            var currentListIds = $('#list_ids_value').val().split(',');
                            response.data.forEach(function(list) {
                                var selected = currentListIds.indexOf(list.id.toString()) !== -1 ? ' selected' : '';
                                var displayText = list.name + ' (' + (list.contact_count || 0) + ' contacts)';
                                select.append('<option value=\"' + list.id + '\"' + selected + '>' + displayText + '</option>');
                            });
                            container.html('<p style=\"color: green; margin-top: 10px;\">✓ ' + response.data.length + ' list(s) loaded</p>');
                        } else {
                            container.html('<p style=\"color: red;\">No lists found or error loading lists.</p>');
                        }
                    },
                    error: function() {
                        container.html('<p style=\"color: red;\">Error loading lists.</p>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Lists');
                    }
                });
            });

            $('#load-segments').on('click', function() {
                var button = $(this);
                var container = $('#segments-list');
                var select = $('#ltl_sendgrid_segment_ids');
                button.prop('disabled', true).text('Loading...');
                container.html('');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_load_sendgrid_segments',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        // Expect response.data to be array or object with results/result
                        var data = response && response.success ? response.data : null;
                        var segments = data;
                        if (segments && segments.result && Array.isArray(segments.result)) {
                            segments = segments.result;
                        } else if (segments && segments.results && Array.isArray(segments.results)) {
                            segments = segments.results;
                        }

                        if (Array.isArray(segments) && segments.length > 0) {
                            select.html('<option value=\"\">-- Select Segments --</option>');
                            var current = ($('#segment_ids_value').val() || '').split(',').map(function(s){ return s.trim(); }).filter(Boolean);

                            segments.forEach(function(seg) {
                                var id = seg && (seg.id || seg.segment_id);
                                var name = seg && (seg.name || seg.title || ('Segment ' + id));
                                if (id) {
                                    var selected = current.indexOf(String(id)) !== -1 ? ' selected' : '';
                                    select.append('<option value=\"' + id + '\"' + selected + '>' + name + ' (ID: ' + id + ')</option>');
                                }
                            });

                            container.html('<p style=\"color: green; margin-top: 10px;\">✓ ' + segments.length + ' segment(s) loaded</p>');
                        } else {
                            var msg = (response && response.data && response.data.error) ? response.data.error : 'No segments found or failed to load';
                            container.html('<p style=\"color: red;\">✗ ' + msg + '</p>');
                        }

                        // Re-apply disable state after load
                        updateWhichListUI();
                    },
                    error: function() {
                        container.html('<p style=\"color: red;\">✗ Failed to load segments</p>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Segments');
                    }
                });
            });
            
            $('#load-suppression-groups').on('click', function() {
                var button = $(this);
                var container = $('#suppression-groups-list');
                var select = $('#ltl_sendgrid_suppression_group_id');
                button.prop('disabled', true).text('Loading...');
                container.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_load_sendgrid_suppression_groups',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        if (response.success && response.data && Array.isArray(response.data) && response.data.length > 0) {
                            select.html('<option value=\"\">-- Select Suppression Group --</option>');
                            var currentGroupId = $('#suppression_group_id_value').val();
                            response.data.forEach(function(group) {
                                if (group && group.id) {
                                    var selected = (String(group.id) === String(currentGroupId)) ? ' selected' : '';
                                    var displayText = (group.name || 'Group') + ' (ID: ' + group.id + ')';
                                    select.append('<option value=\"' + group.id + '\"' + selected + '>' + displayText + '</option>');
                                }
                            });
                            if (currentGroupId) {
                                select.val(currentGroupId);
                            }
                            container.html('<p style=\"color: green; margin-top: 10px;\">✓ ' + response.data.length + ' suppression group(s) loaded</p>');
                        } else {
                            var errorMsg = 'No suppression groups found.';
                            if (response && response.data && response.data.error) {
                                errorMsg = response.data.error;
                            } else if (response && !response.success && response.data && response.data.error) {
                                errorMsg = response.data.error;
                            }
                            container.html('<p style=\"color: orange; margin-top: 10px;\">⚠ ' + errorMsg + ' You can still use a Custom Unsubscribe URL instead.</p>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error loading suppression groups:', status, error, xhr);
                        var errorMsg = 'Error loading suppression groups.';
                        if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
                            errorMsg = xhr.responseJSON.data.error;
                        }
                        container.html('<p style=\"color: red; margin-top: 10px;\">✗ ' + errorMsg + ' You can use a Custom Unsubscribe URL instead.</p>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Suppression Groups');
                    }
                });
            });

            $('#load-designs').on('click', function() {
                var button = $(this);
                var result = $('#design-load-result');
                var select = $('#ltl_sendgrid_email_design_id');
                button.prop('disabled', true).text('Loading...');
                result.html('');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_load_sendgrid_designs',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        if (response && response.success && response.data) {
                            // response.data may be {result: []} or []
                            var designs = response.data;
                            if (designs && designs.result && Array.isArray(designs.result)) {
                                designs = designs.result;
                            } else if (designs && designs.results && Array.isArray(designs.results)) {
                                designs = designs.results;
                            }

                            if (!Array.isArray(designs)) {
                                result.html('<span style=\"color: red;\">✗ Unexpected designs response</span>');
                                return;
                            }

                            select.html('<option value=\"\">-- Select a Design --</option>');
                            var currentDesignId = $('#email_design_id_value').val();

                            designs.forEach(function(d) {
                                var id = d && (d.id || d.design_id);
                                var name = d && (d.name || d.title || ('Design ' + id));
                                if (id) {
                                    var selected = (String(id) === String(currentDesignId)) ? ' selected' : '';
                                    select.append('<option value=\"' + id + '\"' + selected + '>' + name + ' (ID: ' + id + ')</option>');
                                }
                            });

                            if (currentDesignId) {
                                select.val(currentDesignId);
                            }

                            result.html('<span style=\"color: green;\">✓ Designs loaded</span>');
                        } else {
                            var errorMsg = (response && response.data && response.data.error) ? response.data.error : 'Failed to load designs';
                            result.html('<span style=\"color: red;\">✗ ' + errorMsg + '</span>');
                        }
                    },
                    error: function() {
                        result.html('<span style=\"color: red;\">✗ Failed to load designs</span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Designs');
                    }
                });
            });

            $('#load-selected-design').on('click', function() {
                var button = $(this);
                var result = $('#design-load-result');
                var designId = $('#ltl_sendgrid_email_design_id').val();

                if (!designId) {
                    result.html('<span style=\"color: red;\">✗ Please select a design</span>');
                    return;
                }

                if (!confirm('This will load the selected design HTML into the Email Template editor. If you click Save Changes afterwards, it will overwrite your current Email Template. Continue?')) {
                    return;
                }

                button.prop('disabled', true).text('Loading...');
                result.html('');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_get_sendgrid_design',
                        api_key: $('input[name=\"ltl_sendgrid_api_key\"]').val(),
                        design_id: designId,
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        if (response && response.success && response.data && response.data.html) {
                            var html = response.data.html;
                            var targetId = 'ltl_sendgrid_email_template';

                            if (typeof tinyMCE !== 'undefined' && tinyMCE.get(targetId)) {
                                var editor = tinyMCE.get(targetId);
                                if (editor) {
                                    editor.setContent(html);
                                }
                            }

                            // Also set textarea value (WP keeps it in sync on submit)
                            $('#' + targetId).val(html);

                            result.html('<span style=\"color: green;\">✓ Design loaded into template (remember to Save Changes)</span>');
                        } else {
                            var errorMsg = (response && response.data && response.data.error) ? response.data.error : 'Failed to load design HTML';
                            result.html('<span style=\"color: red;\">✗ ' + errorMsg + '</span>');
                        }
                    },
                    error: function() {
                        result.html('<span style=\"color: red;\">✗ Failed to load design</span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Load Selected Design into Template');
                    }
                });
            });
            
            // Test email from settings page
            console.log('Setting up test email handler...');
            console.log('Button exists:', $('#send-test-email-settings').length);
            
            // Use both direct binding and delegation to ensure it works
            $('#send-test-email-settings').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Test email button clicked (direct binding)');
                handleTestEmailClick($(this));
                return false;
            });
            
            $(document).on('click', '#send-test-email-settings', function(e) {
                e.preventDefault();
                e.stopPropagation();
                console.log('Test email button clicked (delegation)');
                handleTestEmailClick($(this));
                return false;
            });
            
            function handleTestEmailClick(button) {
                var result = $('#test-email-settings-result');
                var email = $('#test_email_address').val();
                var postId = $('#test_email_post_id').val();
                
                console.log('Test email handler called', {email: email, postId: postId, ajaxurl: typeof ajaxurl !== 'undefined' ? ajaxurl : 'NOT DEFINED'});
                
                if (!email || !email.match(/^[^\s@]+@[^\s@]+\.[^\s@]+$/)) {
                    result.html('<span style=\"color: red;\">✗ Please enter a valid email address</span>');
                    return;
                }
                
                if (!postId) {
                    result.html('<span style=\"color: red;\">✗ Please select a blog post</span>');
                    return;
                }
                
                if (typeof ajaxurl === 'undefined') {
                    console.error('ajaxurl is not defined!');
                    result.html('<span style=\"color: red;\">✗ Error: ajaxurl not defined. Please refresh the page.</span>');
                    return;
                }
                
                button.prop('disabled', true).text('Sending...');
                result.html('');
                
                // Get the selected sender ID from the dropdown
                var senderId = $('#ltl_sendgrid_sender_id').val();
                
                console.log('Sending AJAX request to:', ajaxurl, 'with sender_id:', senderId);
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_send_test_email_settings',
                        post_id: postId,
                        email: email,
                        sender_id: senderId,
                        nonce: '" . esc_js($nonce) . "'
                    },
                    success: function(response) {
                        console.log('Test email response:', response);
                        if (response && response.success) {
                            var message = response.data && response.data.message ? response.data.message : 'Test email sent successfully!';
                            result.html('<span style=\"color: green;\">✓ ' + message + '</span>');
                            $('#test_email_address').val('');
                        } else {
                            var errorMsg = 'Failed to send test email';
                            if (response && response.data && response.data.error) {
                                errorMsg = response.data.error;
                            }
                            result.html('<span style=\"color: red;\">✗ ' + errorMsg + '</span>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error:', status, error, xhr);
                        var errorMsg = 'Failed to send test email';
                        if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) {
                            errorMsg = xhr.responseJSON.data.error;
                        }
                        result.html('<span style=\"color: red;\">✗ ' + errorMsg + '</span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Send Test Email');
                    }
                });
            }
            
            // Variable insertion for template editors (works with text inputs, textareas, and TinyMCE)
            $('.insert-variable').on('click', function() {
                var variable = $(this).data('variable');
                var targetId = $(this).data('target');
                var variableText = '{{' + variable + '}}';
                
                // Check if it's a TinyMCE editor
                if (typeof tinyMCE !== 'undefined' && tinyMCE.get(targetId)) {
                    var editor = tinyMCE.get(targetId);
                    if (editor) {
                        editor.insertContent(variableText);
                        return;
                    }
                }
                
                // Check if it's a text input or textarea
                var input = $('#' + targetId);
                if (input.length) {
                    var currentValue = input.val();
                    var cursorPos = input[0].selectionStart || 0;
                    var textBefore = currentValue.substring(0, cursorPos);
                    var textAfter = currentValue.substring(cursorPos);
                    input.val(textBefore + variableText + textAfter);
                    input.focus();
                    // Set cursor position after inserted variable
                    var newPos = cursorPos + variableText.length;
                    if (input[0].setSelectionRange) {
                        input[0].setSelectionRange(newPos, newPos);
                    }
                }
            });
            
            
        });
        ";
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Show settings errors/success messages
        settings_errors('ltl_sendgrid_settings');
        
        ?>
        <div class="wrap">
            <h1><?php _e('SendGrid Campaign Settings', 'ltl-wp-post-sendgrid'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('ltl_sendgrid_settings');
                do_settings_sections('ltl-sendgrid');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * AJAX: Test connection
     */
    public function ajax_test_connection() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }
        
        $result = $this->api->test_connection($api_key);
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }
    
    /**
     * AJAX: Load senders
     */
    public function ajax_load_senders() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }
        
        $senders = $this->api->get_senders($api_key);
        wp_send_json_success($senders);
    }
    
    /**
     * AJAX: Load lists
     */
    public function ajax_load_lists() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }
        
        $lists = $this->api->get_lists($api_key);
        wp_send_json_success($lists);
    }

    /**
     * AJAX: Load segments (GET /v3/marketing/segments/2.0)
     */
    public function ajax_load_segments() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';

        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }

        $segments = $this->api->get_segments($api_key);
        wp_send_json_success($segments);
    }
    
    /**
     * AJAX: Load suppression groups
     */
    public function ajax_load_suppression_groups() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }
        
        $suppression_groups = $this->api->get_suppression_groups($api_key);
        wp_send_json_success($suppression_groups);
    }

    /**
     * AJAX: Load designs
     */
    public function ajax_load_designs() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';

        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }

        $designs = $this->api->get_designs($api_key);
        wp_send_json_success($designs);
    }

    /**
     * AJAX: Fetch a design and return HTML content
     */
    public function ajax_get_design() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';
        $design_id = isset($_POST['design_id']) ? sanitize_text_field($_POST['design_id']) : '';

        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'API key is required'));
        }

        if (empty($design_id)) {
            wp_send_json_error(array('error' => 'Design ID is required'));
        }

        $design = $this->api->get_design($api_key, $design_id);

        if (empty($design) || !is_array($design)) {
            wp_send_json_error(array('error' => 'Failed to load design'));
        }

        $html = '';
        if (isset($design['html_content'])) {
            $html = $design['html_content'];
        } elseif (isset($design['html'])) {
            $html = $design['html'];
        } elseif (isset($design['design']) && is_array($design['design']) && isset($design['design']['html_content'])) {
            $html = $design['design']['html_content'];
        }

        if (empty($html)) {
            wp_send_json_error(array('error' => 'Design HTML content not found'));
        }

        wp_send_json_success(array(
            'design_id' => $design_id,
            'html' => $html
        ));
    }
    
    /**
     * AJAX: Send test email
     */
    public function ajax_send_test_email() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $to_email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        
        if (empty($post_id)) {
            wp_send_json_error(array('error' => 'Post ID is required'));
        }
        
        if (empty($to_email) || !is_email($to_email)) {
            wp_send_json_error(array('error' => 'Valid email address is required'));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('error' => 'Post not found'));
        }
        
        $api_key = get_option('ltl_sendgrid_api_key', '');
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'SendGrid API key not configured'));
        }
        
        // Get sender information
        $sender_id = get_option('ltl_sendgrid_sender_id', '');
        $senders = $this->api->get_senders($api_key);
        $sender = null;
        
        if (!empty($sender_id)) {
            foreach ($senders as $s) {
                if ($s['id'] == $sender_id) {
                    $sender = $s;
                    break;
                }
            }
        }
        
        // If no sender found, use first available sender
        if (!$sender && !empty($senders)) {
            $sender = $senders[0];
        }
        
        if (!$sender) {
            wp_send_json_error(array('error' => 'No verified sender found. Please configure a sender in settings.'));
        }
        
        $from_email = isset($sender['from_email']) ? $sender['from_email'] : get_bloginfo('admin_email');
        $from_name = isset($sender['nickname']) ? $sender['nickname'] : get_bloginfo('name');

        if (empty($from_email)) {
            wp_send_json_error(array('error' => 'Sender email not found'));
        }
        
        // Get email content using template
        $html_content = $this->get_email_content_from_template($post);
        $plain_content = $this->get_plain_content_from_template($post);
        
        // Get email subject
        $subject = $this->get_email_subject_from_template($post);
        
        // Send test email
        $result = $this->api->send_test_email(
            $api_key,
            $to_email,
            $from_email,
            $from_name,
            $subject,
            $html_content,
            $plain_content
        );
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }
    
    /**
     * AJAX: Send test email from settings page
     */
    public function ajax_send_test_email_settings() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $to_email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        
        if (empty($post_id)) {
            wp_send_json_error(array('error' => 'Post ID is required'));
        }
        
        if (empty($to_email) || !is_email($to_email)) {
            wp_send_json_error(array('error' => 'Valid email address is required'));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('error' => 'Post not found'));
        }
        
        $api_key = get_option('ltl_sendgrid_api_key', '');
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'SendGrid API key not configured'));
        }
        
        // Get sender information - use sender_id from POST if provided, otherwise use saved option
        $sender_id = isset($_POST['sender_id']) ? sanitize_text_field($_POST['sender_id']) : get_option('ltl_sendgrid_sender_id', '');
        $senders = $this->api->get_senders($api_key);
        $sender = null;
        
        if (!empty($sender_id)) {
            foreach ($senders as $s) {
                if ($s['id'] == $sender_id) {
                    $sender = $s;
                    break;
                }
            }
        }
        
        // If no sender found with the provided ID, use first available sender
        if (!$sender && !empty($senders)) {
            $sender = $senders[0];
        }
        
        if (!$sender) {
            wp_send_json_error(array('error' => 'No verified sender found. Please select a sender from the dropdown.'));
        }
        
        $from_email = isset($sender['from_email']) ? $sender['from_email'] : get_bloginfo('admin_email');
        $from_name = isset($sender['nickname']) ? $sender['nickname'] : get_bloginfo('name');
        
        if (empty($from_email)) {
            wp_send_json_error(array('error' => 'Sender email not found', 'senders' => $senders, 'api_key' => $api_key));
        }
        
        // Get email content using template
        $html_content = $this->get_email_content_from_template($post);
        $plain_content = $this->get_plain_content_from_template($post);
        
        // Get email subject
        $subject = $this->get_email_subject_from_template($post);
        
        // Send test email
        $result = $this->api->send_test_email(
            $api_key,
            $to_email,
            $from_email,
            $from_name,
            $subject,
            $html_content,
            $plain_content
        );
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            $result['from'] = 'ajax_send_test_email_settings';
            wp_send_json_error($result);
        }
    }
    
    /**
     * Render logs page
     */
    public function render_logs_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Handle clear logs
        if (isset($_POST['clear_logs']) && check_admin_referer('ltl_clear_logs')) {
            $this->logger->clear_logs();
            echo '<div class="notice notice-success"><p>' . __('Logs cleared.', 'ltl-wp-post-sendgrid') . '</p></div>';
        }
        
        // Pagination
        $per_page = 50;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $per_page;
        
        $type_filter = isset($_GET['type']) ? sanitize_text_field($_GET['type']) : null;
        
        $logs = $this->logger->get_logs($per_page, $offset, $type_filter);
        $total_logs = $this->logger->get_log_count($type_filter);
        $total_pages = ceil($total_logs / $per_page);
        
        ?>
        <div class="wrap">
            <h1><?php _e('SendGrid Campaign Logs', 'ltl-wp-post-sendgrid'); ?></h1>
            
            <div style="margin-bottom: 20px;">
                <form method="get" style="display: inline-block;">
                    <input type="hidden" name="page" value="ltl-sendgrid-logs">
                    <select name="type">
                        <option value=""><?php _e('All Types', 'ltl-wp-post-sendgrid'); ?></option>
                        <option value="success" <?php selected($type_filter, 'success'); ?>><?php _e('Success', 'ltl-wp-post-sendgrid'); ?></option>
                        <option value="error" <?php selected($type_filter, 'error'); ?>><?php _e('Error', 'ltl-wp-post-sendgrid'); ?></option>
                    </select>
                    <input type="submit" class="button" value="<?php _e('Filter', 'ltl-wp-post-sendgrid'); ?>">
                </form>
                
                <form method="post" style="display: inline-block; margin-left: 10px;">
                    <?php wp_nonce_field('ltl_clear_logs'); ?>
                    <input type="submit" name="clear_logs" class="button" value="<?php _e('Clear Logs', 'ltl-wp-post-sendgrid'); ?>" onclick="return confirm('<?php _e('Are you sure you want to clear all logs?', 'ltl-wp-post-sendgrid'); ?>');">
                </form>
            </div>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 50px;"><?php _e('ID', 'ltl-wp-post-sendgrid'); ?></th>
                        <th style="width: 80px;"><?php _e('Type', 'ltl-wp-post-sendgrid'); ?></th>
                        <th style="width: 300px;"><?php _e('Message', 'ltl-wp-post-sendgrid'); ?></th>
                        <th style="width: 180px;"><?php _e('Date', 'ltl-wp-post-sendgrid'); ?></th>
                        <th><?php _e('Details', 'ltl-wp-post-sendgrid'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="5"><?php _e('No logs found.', 'ltl-wp-post-sendgrid'); ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo esc_html($log['id']); ?></td>
                                <td>
                                    <span style="padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; 
                                        <?php 
                                        if ($log['log_type'] === 'success') {
                                            echo 'background-color: #46b450; color: white;';
                                        } else {
                                            echo 'background-color: #dc3232; color: white;';
                                        }
                                        ?>">
                                        <?php echo esc_html(strtoupper($log['log_type'])); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html($log['message']); ?></td>
                                <td><?php echo esc_html($log['created_at']); ?></td>
                                <td>
                                    <?php
                                    $data = json_decode($log['data'], true);
                                    if ($data && !empty($data)):
                                        ?>
                                        <a href="#" class="view-log-details" data-log-id="<?php echo esc_attr($log['id']); ?>"><?php _e('View', 'ltl-wp-post-sendgrid'); ?></a>
                                        <div id="log-details-<?php echo esc_attr($log['id']); ?>" style="display: none; margin-top: 10px; padding: 10px; background: #f5f5f5; border: 1px solid #ddd;">
                                            <pre><?php echo esc_html(print_r($data, true)); ?></pre>
                                        </div>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <?php if ($total_pages > 1): ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links(array(
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;'),
                            'next_text' => __('&raquo;'),
                            'total' => $total_pages,
                            'current' => $current_page
                        ));
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('.view-log-details').on('click', function(e) {
                e.preventDefault();
                var logId = $(this).data('log-id');
                $('#log-details-' + logId).toggle();
            });
        });
        </script>
        <?php
    }
    
    /**
     * Add meta box to post edit screen
     */
    public function add_post_meta_box() {
        add_meta_box(
            'ltl_sendgrid_campaign_status',
            __('SendGrid Campaign Status', 'ltl-wp-post-sendgrid'),
            array($this, 'render_post_meta_box'),
            'post',
            'side',
            'default'
        );
    }
    
    /**
     * Render post meta box
     */
    public function render_post_meta_box($post) {
        $triggered = get_post_meta($post->ID, '_sendgrid_campaign_triggered', true);
        $campaign_id = get_post_meta($post->ID, '_sendgrid_campaign_id', true);
        $triggered_at = get_post_meta($post->ID, '_sendgrid_campaign_triggered_at', true);
        $api_key = get_option('ltl_sendgrid_api_key', '');
        
        ?>
        <div style="padding: 10px 0;">
            <?php if ($triggered): ?>
                <p style="color: #46b450; font-weight: bold;">
                    ✓ <?php _e('Campaign Triggered', 'ltl-wp-post-sendgrid'); ?>
                </p>
                <?php if ($campaign_id): ?>
                    <p>
                        <strong><?php _e('Campaign ID:', 'ltl-wp-post-sendgrid'); ?></strong><br>
                        <?php echo esc_html($campaign_id); ?>
                    </p>
                <?php endif; ?>
                <?php if ($triggered_at): ?>
                    <p>
                        <strong><?php _e('Triggered At:', 'ltl-wp-post-sendgrid'); ?></strong><br>
                        <?php echo esc_html($triggered_at); ?>
                    </p>
                <?php endif; ?>
                <p>
                    <button type="button" class="button button-secondary" id="clear-sendgrid-flag" data-post-id="<?php echo esc_attr($post->ID); ?>">
                        Clear SendGrid Flag
                    </button>
                    <span id="clear-flag-result" style="margin-left: 10px;"></span>
                </p>
            <?php else: ?>
                <p style="color: #666;">
                    <?php _e('Campaign not yet triggered. It will be triggered automatically when this post is published.', 'ltl-wp-post-sendgrid'); ?>
                </p>
            <?php endif; ?>
            
            <?php if (!empty($api_key)): ?>
                <hr style="margin: 15px 0;">
                <h4><?php _e('Test Email', 'ltl-wp-post-sendgrid'); ?></h4>
                <p class="description"><?php _e('Send a test email of this post without updating post meta.', 'ltl-wp-post-sendgrid'); ?></p>
                <p>
                    <label for="test_email_address">
                        <strong><?php _e('Email Address:', 'ltl-wp-post-sendgrid'); ?></strong><br>
                        <input type="email" id="test_email_address" class="regular-text" placeholder="test@example.com" style="margin-top: 5px;" />
                    </label>
                </p>
                <p>
                    <button type="button" class="button button-secondary" id="send-test-email" data-post-id="<?php echo esc_attr($post->ID); ?>">
                        <?php _e('Send Test Email', 'ltl-wp-post-sendgrid'); ?>
                    </button>
                    <span id="test-email-result" style="margin-left: 10px;"></span>
                </p>
            <?php endif; ?>
        </div>
        
        <?php if (!empty($api_key)): ?>
        <script>
        jQuery(document).ready(function($) {
            $('#send-test-email').on('click', function() {
                var button = $(this);
                var result = $('#test-email-result');
                var email = $('#test_email_address').val();
                var postId = button.data('post-id');
                
                if (!email || !email.match(/^[^\s@]+@[^\s@]+\.[^\s@]+$/)) {
                    result.html('<span style="color: red;">✗ Please enter a valid email address</span>');
                    return;
                }
                
                button.prop('disabled', true).text('Sending...');
                result.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_send_test_email',
                        post_id: postId,
                        email: email,
                        nonce: '<?php echo esc_js(wp_create_nonce('ltl_sendgrid_ajax')); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            result.html('<span style="color: green;">✓ ' + response.data.message + '</span>');
                            $('#test_email_address').val('');
                        } else {
                            result.html('<span style="color: red;">✗ ' + response.data.error + '</span>');
                        }
                    },
                    error: function() {
                        result.html('<span style="color: red;">✗ Failed to send test email</span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Send Test Email');
                    }
                });
            });
            
            // Clear SendGrid flag
            $('#clear-sendgrid-flag').on('click', function() {
                var button = $(this);
                var result = $('#clear-flag-result');
                var postId = button.data('post-id');
                
                if (!confirm('Are you sure you want to clear the SendGrid campaign flag? This will allow the campaign to be triggered again when the post is republished.')) {
                    return;
                }
                
                button.prop('disabled', true).text('Clearing...');
                result.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ltl_clear_sendgrid_flag',
                        post_id: postId,
                        nonce: '<?php echo esc_js(wp_create_nonce('ltl_sendgrid_ajax')); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            result.html('<span style="color: green;">✓ Flag cleared successfully</span>');
                            // Reload the page after a short delay to show updated status
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else {
                            var errorMsg = response.data && response.data.error ? response.data.error : 'Failed to clear flag';
                            result.html('<span style="color: red;">✗ ' + errorMsg + '</span>');
                            button.prop('disabled', false).text('Clear SendGrid Flag');
                        }
                    },
                    error: function() {
                        result.html('<span style="color: red;">✗ Failed to clear flag</span>');
                        button.prop('disabled', false).text('Clear SendGrid Flag');
                    }
                });
            });
        });
        </script>
        <?php endif; ?>
        <?php
    }
    
    /**
     * AJAX: Clear SendGrid flag
     */
    public function ajax_clear_sendgrid_flag() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('error' => 'Unauthorized'));
        }
        
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'ltl_sendgrid_ajax')) {
            wp_send_json_error(array('error' => 'Invalid nonce'));
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (empty($post_id)) {
            wp_send_json_error(array('error' => 'Post ID is required'));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('error' => 'Post not found'));
        }
        
        // Check if user can edit this post
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('error' => 'You do not have permission to edit this post'));
        }
        
        // Clear the SendGrid flag and related meta
        delete_post_meta($post_id, '_sendgrid_campaign_triggered');
        delete_post_meta($post_id, '_sendgrid_campaign_id');
        delete_post_meta($post_id, '_sendgrid_campaign_triggered_at');
        
        wp_send_json_success(array('message' => 'SendGrid flag cleared successfully'));
    }
    
    /**
     * Get email content from template
     */
    private function get_email_content_from_template($post) {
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
<body style="margin: 0; padding: 20px; font-family: Arial, sans-serif;">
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
        );
        
        $processed = str_replace(array_keys($replacements), array_values($replacements), $template);
        
        return $processed;
    }
    
    /**
     * Get plain text content from template
     */
    private function get_plain_content_from_template($post) {
        // Get merged template (no legacy header/body/footer fallback)
        $template = get_option('ltl_sendgrid_email_template', '');

        // If still no template, derive plain text from default email content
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
     * Get email subject from template
     */
    private function get_email_subject_from_template($post) {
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
    
}

