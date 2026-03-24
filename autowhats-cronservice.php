<?php
/**
 * Handles all logic for the AutoWA External Cron Service.
 */

if (!defined('ABSPATH')) {
    exit; 
}

class AutoWA_Cron_Service {

    /**
     * Instance of the main plugin class.
     */
    private $plugin_instance;

    public function __construct($plugin_instance) {
        $this->plugin_instance = $plugin_instance;
    }


    public function init_hooks() {
        add_action('init', array($this, 'handle_external_cron_trigger'));
        add_action('wp_ajax_autwa_generate_cron_key', array($this, 'ajax_generate_cron_key'));
    }

    /**
     * Handles the external cron job call to execute scheduled sends.
     */
    public function handle_external_cron_trigger() {
        $secret_key = get_option('autwa_cron_key');

        if (!$secret_key) {
            return;
        }

        if (isset($_GET['autwa_cron_trigger']) && hash_equals($secret_key, $_GET['autwa_cron_trigger'])) {
            error_log('AutoWA: External cron call received and validated.');
            
            // Call the sending function in the main plugin class
            $this->plugin_instance->send_scheduled_messages();
            
            update_option('autwa_cron_last_run', time());
            
            wp_send_json_success(array('message' => __('AutoWA Cron Job executed successfully.', 'autowa-whatsapp')));
            exit;
        }
    }

    /**
     * AJAX function to generate a new secure cron key.
     */
    public function ajax_generate_cron_key() {
        check_ajax_referer('autwa_generate_cron_key_nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'autowa-whatsapp')));
        }

        $new_key = wp_generate_password(40, false);
        update_option('autwa_cron_key', $new_key);

        wp_send_json_success(array('message' => __('New key generated successfully.', 'autowa-whatsapp')));
    }
}