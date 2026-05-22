<?php
/**
 * SendGrid API Integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class LTL_SendGrid_API {
    
    private $api_url = 'https://api.sendgrid.com/v3';
    
    /**
     * Create a Single Send in SendGrid
     * Uses the new Single Sends API instead of Legacy Campaigns API
     */
    public function create_campaign($api_key, $campaign_data) {
        // Sandbox mode note:
        // SendGrid "mail_settings.sandbox_mode" applies to the /mail/send endpoint (transactional mail),
        // not the Marketing Single Sends endpoints we use here. In sandbox mode we still create the
        // Single Send draft, but we do NOT schedule it (so nothing is delivered).
        $sandbox_mode = (int) get_option('ltl_sendgrid_sandbox_mode', 0);
        
        // Use Single Sends API endpoint
        $endpoint = $this->api_url . '/marketing/singlesends';
        
        // Build email_config object
        $email_config = array(
            'subject' => $campaign_data['subject'],
            'generate_plain_content' => true,
            'editor' => 'code'
        );
        
        // Add HTML content
        if (!empty($campaign_data['html_content'])) {
            $email_config['html_content'] = $campaign_data['html_content'];
        }
        
        // Add plain content if provided
        if (!empty($campaign_data['plain_content'])) {
            $email_config['plain_content'] = $campaign_data['plain_content'];
        }
        
        // Add sender ID if provided
        if (!empty($campaign_data['sender_id'])) {
            $email_config['sender_id'] = (int) $campaign_data['sender_id'];
        }
        
        // Add suppression group ID or custom unsubscribe URL (required for scheduling)
        if (!empty($campaign_data['suppression_group_id'])) {
            $email_config['suppression_group_id'] = (int) $campaign_data['suppression_group_id'];
        } elseif (!empty($campaign_data['custom_unsubscribe_url'])) {
            $email_config['custom_unsubscribe_url'] = $campaign_data['custom_unsubscribe_url'];
        }
        
        // Build send_to object
        $send_to = array();
        
        // Add list IDs if provided (convert to UUIDs if they're strings)
        if (!empty($campaign_data['list_ids']) && is_array($campaign_data['list_ids'])) {
            $send_to['list_ids'] = array_filter($campaign_data['list_ids']);
        }
        
        // Add segment IDs if provided
        if (!empty($campaign_data['segment_ids']) && is_array($campaign_data['segment_ids'])) {
            $send_to['segment_ids'] = array_filter($campaign_data['segment_ids']);
        }
        
        // If no lists or segments, set all to false (required)
        if (empty($send_to['list_ids']) && empty($send_to['segment_ids'])) {
            $send_to['all'] = false;
        }
        
        // Build request body
        $body = array(
            'name' => $campaign_data['title'],
            'email_config' => $email_config,
            'send_to' => $send_to
        );
        
        // Add categories if provided
        if (!empty($campaign_data['categories']) && is_array($campaign_data['categories'])) {
            $body['categories'] = $campaign_data['categories'];
        }
        
        // Create Single Send
        $response = $this->make_request($api_key, $endpoint, 'POST', $body);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code !== 201) {
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            $error_message = 'Failed to create Single Send';
            
            if (isset($response_body['errors']) && is_array($response_body['errors']) && !empty($response_body['errors'])) {
                $error_message = isset($response_body['errors'][0]['message']) ? $response_body['errors'][0]['message'] : $error_message;
            }
            
            return array(
                'success' => false,
                'error' => $error_message
            );
        }
        
        $response_body = json_decode(wp_remote_retrieve_body($response), true);
        $single_send_id = isset($response_body['id']) ? $response_body['id'] : null;
        
        if (!$single_send_id) {
            return array(
                'success' => false,
                'error' => 'Single Send created but no ID returned'
            );
        }
        
        // In sandbox mode, do not schedule (prevents delivery)
        if (!$sandbox_mode) {
            $send_at = isset($campaign_data['send_at']) ? $campaign_data['send_at'] : 'now';
            // Schedule Single Send
            $schedule_result = $this->schedule_single_send($api_key, $single_send_id, $send_at);
            
            if (!$schedule_result['success']) {
                return $schedule_result;
            }
        }
        
        return array(
            'success' => true,
            'campaign_id' => $single_send_id,
            'sandbox_mode' => (bool) $sandbox_mode,
            'message' => $sandbox_mode ? 'Sandbox mode: Single Send created but not scheduled (not delivered).' : null,
        );
    }
    
    /**
     * Schedule Single Send
     *
     * @param string $send_at PHP datetime string or 'now'. Defaults to 'now'.
     *                        When a datetime is provided, it must be in the future.
     *                        Converted to SendGrid format like: 3752-01-28T23:21:52.575Z
     */
    private function schedule_single_send($api_key, $single_send_id, $send_at = 'now') {
        // Check for sandbox mode
        $sandbox_mode = get_option('ltl_sendgrid_sandbox_mode', 0);
        if ($sandbox_mode || strpos($single_send_id, 'sandbox-') === 0) {
            // In sandbox mode, skip actual scheduling
            return array('success' => true);
        }
        
        $endpoint = $this->api_url . '/marketing/singlesends/' . $single_send_id . '/schedule';
        
        // Normalize send_at
        $send_at_value = 'now';
        if (is_string($send_at)) {
            $send_at = trim($send_at);
        }

        if (empty($send_at) || (is_string($send_at) && strtolower($send_at) === 'now')) {
            $send_at_value = 'now';
        } else {
            try {
                $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(date_default_timezone_get());
                $dt = new DateTimeImmutable((string) $send_at, $tz);
            } catch (Exception $e) {
                return array(
                    'success' => false,
                    'error' => 'Invalid send_at datetime format'
                );
            }

            $dt_utc = $dt->setTimezone(new DateTimeZone('UTC'));
            $now_utc = new DateTimeImmutable('now', new DateTimeZone('UTC'));

            // Must be in the future (or use 'now')
            if ($dt_utc <= $now_utc) {
                return array(
                    'success' => false,
                    'error' => 'send_at must be \"now\" or a future datetime'
                );
            }

            // Format like: 3752-01-28T23:21:52.575Z
            $ms = (int) floor(((int) $dt_utc->format('u')) / 1000);
            $send_at_value = $dt_utc->format('Y-m-d\TH:i:s') . '.' . str_pad((string) $ms, 3, '0', STR_PAD_LEFT) . 'Z';
        }

        $body = array('send_at' => $send_at_value);
        
        $response = $this->make_request($api_key, $endpoint, 'PUT', $body);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $code = wp_remote_retrieve_response_code($response);
        
        // 200 is success for scheduling
        if ($code !== 200) {
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            $error_message = 'Failed to schedule Single Send';
            
            if (isset($response_body['errors']) && is_array($response_body['errors']) && !empty($response_body['errors'])) {
                $error_message = isset($response_body['errors'][0]['message']) ? $response_body['errors'][0]['message'] : $error_message;
            }
            
            return array(
                'success' => false,
                'error' => $error_message
            );
        }
        
        return array(
            'success' => true
        );
    }
    
    /**
     * Make API request to SendGrid
     */
    private function make_request($api_key, $endpoint, $method = 'GET', $body = null) {
        $args = array(
            'method' => $method,
            'headers' => array(
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ),
            'timeout' => 30,
        );
        
        if ($body !== null) {
            $args['body'] = json_encode($body);
        }
        
        return wp_remote_request($endpoint, $args);
    }
    
    /**
     * Test API connection
     */
    public function test_connection($api_key) {
        $endpoint = $this->api_url . '/user/profile';
        $response = $this->make_request($api_key, $endpoint, 'GET');
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code === 200) {
            return array(
                'success' => true,
                'message' => 'Connection successful'
            );
        } else {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $error = isset($body['errors'][0]['message']) ? $body['errors'][0]['message'] : 'Connection failed';
            
            return array(
                'success' => false,
                'error' => $error
            );
        }
    }
    
    /**
     * Get senders list
     */
    public function get_senders($api_key) {
        $endpoint = $this->api_url . '/verified_senders';
        $response = $this->make_request($api_key, $endpoint, 'GET');
        
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return isset($body['results']) ? $body['results'] : array();
    }
    
    /**
     * Get lists
     */
    public function get_lists($api_key) {
        $endpoint = $this->api_url . '/marketing/lists';
        $response = $this->make_request($api_key, $endpoint, 'GET');
        
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        return isset($body['result']) ? $body['result'] : array();
    }

    /**
     * Get marketing segments (GET /v3/marketing/segments/2.0)
     */
    public function get_segments($api_key) {
        $endpoint = $this->api_url . '/marketing/segments/2.0';
        $response = $this->make_request($api_key, $endpoint, 'GET');

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) ? $body : array();
    }

    /**
     * Get designs list (GET /v3/designs)
     */
    public function get_designs($api_key) {
        $endpoint = $this->api_url . '/designs';
        $response = $this->make_request($api_key, $endpoint, 'GET');

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        // SendGrid may return { result: [...] } or { results: [...] } or an array directly
        if (isset($body['result']) && is_array($body['result'])) {
            return $body;
        }
        if (isset($body['results']) && is_array($body['results'])) {
            return $body;
        }
        if (is_array($body)) {
            return $body;
        }

        return array();
    }

    /**
     * Get a single design (GET /v3/designs/{id})
     */
    public function get_design($api_key, $design_id) {
        $design_id = sanitize_text_field($design_id);
        if (empty($design_id)) {
            return array();
        }

        $endpoint = $this->api_url . '/designs/' . rawurlencode($design_id);
        $response = $this->make_request($api_key, $endpoint, 'GET');

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) ? $body : array();
    }
    
    /**
     * Add an email address to a suppression group (unsubscribe the contact)
     *
     * POST /v3/asm/groups/{group_id}/suppressions
     *
     * @param string $api_key
     * @param int    $group_id
     * @param string $email
     * @return array { success: bool, error?: string }
     */
    public function unsubscribe_contact($api_key, $group_id, $email) {
        $group_id = absint($group_id);
        $email    = sanitize_email($email);

        if (!$group_id) {
            return array('success' => false, 'error' => 'No suppression group ID configured.');
        }
        if (!is_email($email)) {
            return array('success' => false, 'error' => 'Invalid email address.');
        }

        $endpoint = $this->api_url . '/asm/groups/' . $group_id . '/suppressions';
        $body     = array('recipient_emails' => array($email));

        $response = $this->make_request($api_key, $endpoint, 'POST', $body);

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code === 201) {
            return array('success' => true);
        }

        $body_decoded = json_decode(wp_remote_retrieve_body($response), true);
        $error = isset($body_decoded['errors'][0]['message'])
            ? $body_decoded['errors'][0]['message']
            : 'Unsubscribe request failed (HTTP ' . $code . ').';

        return array('success' => false, 'error' => $error);
    }

    /**
     * Get suppression groups
     */
    public function get_suppression_groups($api_key) {
        $endpoint = $this->api_url . '/asm/groups';
        $response = $this->make_request($api_key, $endpoint, 'GET');
        
        if (is_wp_error($response)) {
            return array();
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code !== 200) {
            // Log the error for debugging
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            error_log('SendGrid Suppression Groups API Error: ' . $response_code . ' - ' . print_r($response_body, true));
            return array();
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        // SendGrid returns suppression groups as an array directly
        // Each group has: id, name, description, is_default
        if (is_array($body)) {
            return $body;
        }
        
        return array();
    }
    
    /**
     * Send test email
     */
    public function send_test_email($api_key, $to_email, $from_email, $from_name, $subject, $html_content, $plain_content = '') {
        // Check for sandbox mode
        // Per SendGrid docs, sandbox mode is enabled by setting:
        // mail_settings.sandbox_mode.enable = true (boolean, not a string)
        $sandbox_mode = (int) get_option('ltl_sendgrid_sandbox_mode', 0);
        
        $endpoint = $this->api_url . '/mail/send';
        
        $body = array(
            'personalizations' => array(
                array(
                    'to' => array(
                        array('email' => $to_email)
                    )
                )
            ),
            'from' => array(
                'email' => $from_email,
                'name' => $from_name
            ),
            'subject' => $subject,
            'content' => array()
        );

        if ($sandbox_mode) {
            $body['mail_settings'] = array(
                'sandbox_mode' => array(
                    'enable' => true
                )
            );
        }
        
        // SendGrid requires: text/plain must be first, followed by text/html
        // Add plain text content first
        if (!empty($plain_content)) {
            $body['content'][] = array(
                'type' => 'text/plain',
                'value' => $plain_content
            );
        } elseif (!empty($html_content)) {
            // If no plain content provided, strip HTML tags to create plain text
            $body['content'][] = array(
                'type' => 'text/plain',
                'value' => wp_strip_all_tags($html_content)
            );
        }
        
        // Add HTML content after plain text
        if (!empty($html_content)) {
            $body['content'][] = array(
                'type' => 'text/html',
                'value' => $html_content
            );
        }
        
        $response = $this->make_request($api_key, $endpoint, 'POST', $body);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $code = wp_remote_retrieve_response_code($response);
        
        // Successful non-sandbox requests return 202 Accepted.
        // Successful sandbox requests return 200 OK.
        if ($code === 202 || ($sandbox_mode && $code === 200)) {
            return array(
                'success' => true,
                'message' => $sandbox_mode ? 'Sandbox mode: request validated successfully (email not delivered)' : 'Test email sent successfully'
            );
        } else {
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            $error_message = isset($response_body['errors'][0]['message']) ? $response_body['errors'][0]['message'] : 'Failed to send test email';
            
            return array(
                'success' => false,
                'error' => $error_message
            );
        }
    }
}

