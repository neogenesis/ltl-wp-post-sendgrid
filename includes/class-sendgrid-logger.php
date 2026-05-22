<?php
/**
 * SendGrid Logger
 */

if (!defined('ABSPATH')) {
    exit;
}

class LTL_SendGrid_Logger {
    
    private $log_table_name;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->log_table_name = $wpdb->prefix . 'ltl_sendgrid_logs';
    }
    
    /**
     * Create log table
     */
    public function create_log_table() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS {$this->log_table_name} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            log_type varchar(20) NOT NULL,
            message text NOT NULL,
            data longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY log_type (log_type),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    /**
     * Log an event
     */
    public function log($type, $message, $data = array()) {
        global $wpdb;
        
        $wpdb->insert(
            $this->log_table_name,
            array(
                'log_type' => sanitize_text_field($type),
                'message' => sanitize_text_field($message),
                'data' => json_encode($data),
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s')
        );
    }
    
    /**
     * Get logs
     */
    public function get_logs($limit = 50, $offset = 0, $type = null) {
        global $wpdb;
        
        $where = '';
        if ($type) {
            $where = $wpdb->prepare('WHERE log_type = %s', $type);
        }
        
        $query = "SELECT * FROM {$this->log_table_name} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $query = $wpdb->prepare($query, $limit, $offset);
        
        return $wpdb->get_results($query, ARRAY_A);
    }
    
    /**
     * Get log count
     */
    public function get_log_count($type = null) {
        global $wpdb;
        
        $where = '';
        if ($type) {
            $where = $wpdb->prepare('WHERE log_type = %s', $type);
        }
        
        $query = "SELECT COUNT(*) FROM {$this->log_table_name} {$where}";
        return (int) $wpdb->get_var($query);
    }
    
    /**
     * Clear logs
     */
    public function clear_logs() {
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE {$this->log_table_name}");
    }
    
    /**
     * Get table name
     */
    public function get_table_name() {
        return $this->log_table_name;
    }
}

