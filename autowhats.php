<?php
/**
 * Plugin Name: AutoWA WhatsApp Integration
 * Plugin URI: https://autowhats.com.mx
 * Description: Plugin to integrate WhatsApp with session, chat, and contact management.
 * Version: 1.5.3
 * Author: FCM Causer Consulting
 * License: GPL v2 or later
 * Text Domain: autowa-whatsapp
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Forzar limpieza de cache de este archivo específicamente si es posible
if (function_exists('opcache_invalidate')) {
    @opcache_invalidate(__FILE__, true);
}
// Plugin constants
define('AUTWA_PLUGIN_VERSION', '1.5.3');
define('AUTWA_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('AUTWA_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once(AUTWA_PLUGIN_PATH . 'autowhats-admin-pages.php');
require_once(AUTWA_PLUGIN_PATH . 'autowhats-api-updates.php');
require_once(AUTWA_PLUGIN_PATH . 'autowhats-security.php');

if (in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    require_once(AUTWA_PLUGIN_PATH . 'autowhats-woocommerce.php');
}
 #[\AllowDynamicProperties]
class AutoWAWhatsAppPlugin {
    
    private $admin_pages;
    private $security_module;
    private $woo_module;
     
    public function __construct() {
        // Initialization and menu hooks
        add_action('init', array($this, 'init'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
         add_action('plugins_loaded', array($this, 'load_textdomain'));
        // Plugin lifecycle hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        register_uninstall_hook(__FILE__, array('AutoWAWhatsAppPlugin', 'uninstall'));

        // Hooks for the WordPress Cron system
        add_filter('cron_schedules', array($this, 'add_custom_cron_interval'));
        add_action('autwa_send_scheduled_messages_cron', array($this, 'send_scheduled_messages'));
        
        // Cron auto-repair hook
        add_action('admin_init', array($this, 'ensure_cron_is_scheduled'));

        // AJAX request hooks
        add_action('wp_ajax_autwa_create_session', array($this, 'ajax_create_session'));
        add_action('wp_ajax_autwa_get_qr', array($this, 'ajax_get_qr'));
        add_action('wp_ajax_autwa_check_session_status', array($this, 'ajax_check_session_status'));
        add_action('wp_ajax_autwa_get_contacts', array($this, 'ajax_get_contacts'));
        add_action('wp_ajax_autwa_get_chats', array($this, 'ajax_get_chats'));
        add_action('wp_ajax_autwa_send_message', array($this, 'ajax_send_message'));
        add_action('wp_ajax_autwa_get_chat_messages', array($this, 'ajax_get_chat_messages'));
        add_action('wp_ajax_autwa_cleanup_data', array($this, 'ajax_cleanup_data'));
        add_action('wp_ajax_autwa_reset_plugin', array($this, 'ajax_reset_plugin'));
        add_action('wp_ajax_autwa_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_autwa_get_recent_logs', array($this, 'ajax_get_recent_logs'));
        add_action('wp_ajax_autwa_get_current_config', array($this, 'ajax_get_current_config'));
        add_action('wp_ajax_autwa_get_groups', array($this, 'ajax_get_groups'));
        add_action('wp_ajax_autwa_get_picture', array($this, 'ajax_get_picture'));
        add_action('wp_ajax_autwa_get_media_file', array($this, 'ajax_get_media_file'));
        add_action('wp_ajax_autwa_clear_cache', array($this, 'ajax_clear_cache'));
        add_action('wp_ajax_autwa_start_session', array($this, 'ajax_start_session'));
        add_action('wp_ajax_autwa_restart_session', array($this, 'ajax_restart_session'));
        add_action('plugins_loaded', array($this, 'setup_ajax_filters')); 
        add_action('wp_ajax_autwa_delete_session', array($this, 'ajax_delete_session'));
         add_action('wp_enqueue_scripts', array($this, 'fix_ie_conditional_error'), 999);
        
        // Hooks for scheduler and cron
        add_action('wp_ajax_autwa_schedule_message', array($this, 'ajax_schedule_message'));
        add_action('wp_ajax_autwa_get_scheduled_messages', array($this, 'ajax_get_scheduled_messages'));
        add_action('wp_ajax_autwa_delete_scheduled_message', array($this, 'ajax_delete_scheduled_message'));
        add_action('wp_ajax_autwa_manual_cron_trigger', array($this, 'ajax_manual_cron_trigger'));
        add_action('wp_ajax_autwa_reschedule_cron', array($this, 'ajax_reschedule_cron'));
           add_action('wp_ajax_autwa_clear_scheduler_history', array($this, 'ajax_clear_scheduler_history'));
        
        // Hooks for Broadcast Lists
        add_action('wp_ajax_autwa_get_broadcast_lists', array($this, 'ajax_get_broadcast_lists'));
        add_action('wp_ajax_autwa_create_broadcast_list', array($this, 'ajax_create_broadcast_list'));
        add_action('wp_ajax_autwa_delete_broadcast_list', array($this, 'ajax_delete_broadcast_list'));
        add_action('wp_ajax_autwa_get_list_recipients', array($this, 'ajax_get_list_recipients'));
        add_action('wp_ajax_autwa_update_list_recipients', array($this, 'ajax_update_list_recipients'));
        add_action('wp_ajax_autwa_get_broadcast_schedules', array($this, 'ajax_get_broadcast_schedules'));
        add_action('wp_ajax_autwa_delete_broadcast_schedule', array($this, 'ajax_delete_broadcast_schedule'));
        add_action('wp_ajax_autwa_manage_license', array($this, 'ajax_manage_license'));
        
        $this->add_ajax_hooks();
        $this->admin_pages = new AutoWA_Admin_Pages($this);
        
        // Módulo de Seguridad
        if (class_exists('AutoWA_Security')) {
            $this->security_module = new AutoWA_Security($this);
            $this->security_module->init();
        }

        // Módulo de WooCommerce
        if (class_exists('AutoWA_WooCommerce')) {
            $this->woo_module = new AutoWA_WooCommerce($this);
            $this->woo_module->init();
        }
        
        add_action('plugins_loaded', array($this, 'setup_ajax_filters')); 
        register_shutdown_function(array($this, 'autwa_shutdown_error_handler'));
    }
    
    public function fix_ie_conditional_error() {
        global $wp_scripts, $wp_styles;
        
        // Limpiar scripts
        if (isset($wp_scripts->registered)) {
            foreach ($wp_scripts->registered as $handle => $data) {
                if (isset($data->extra['conditional'])) {
                    unset($wp_scripts->registered[$handle]->extra['conditional']);
                }
            }
        }
        
        // Limpiar estilos
        if (isset($wp_styles->registered)) {
            foreach ($wp_styles->registered as $handle => $data) {
                if (isset($data->extra['conditional'])) {
                    unset($wp_styles->registered[$handle]->extra['conditional']);
                }
            }
        }
    }
    
     private function add_ajax_hooks() {
        $ajax_actions = [
            'create_session', 'get_qr', 'check_session_status', 'get_contacts', 
            'get_chats', 'send_message', 'get_chat_messages', 'cleanup_data', 
            'reset_plugin', 'test_connection', 'get_recent_logs', 'get_current_config', 
            'get_groups', 'get_picture', 'get_media_file', 'clear_cache', 
            'start_session', 'restart_session', 'schedule_message', 
            'get_scheduled_messages', 'delete_scheduled_message', 'manual_cron_trigger', 
            'reschedule_cron', 'get_broadcast_lists', 'create_broadcast_list', 
            'delete_broadcast_list', 'get_list_recipients', 'update_list_recipients', 
            'get_broadcast_schedules', 'delete_broadcast_schedule'
        ];
        foreach ($ajax_actions as $action) {
            add_action('wp_ajax_autwa_' . $action, array($this, 'ajax_' . $action));
        }
    }

    public function ensure_cron_is_scheduled() {
        if (!wp_next_scheduled('autwa_send_scheduled_messages_cron')) {
            wp_schedule_event(time(), 'every_minute', 'autwa_send_scheduled_messages_cron');
        }
    }
    
    
 private function call_n8n_proxy($target_endpoint, $payload = [], $method = 'POST') {
    $n8n_webhook_url ='https://n8n.autowhats.com.mx/webhook/84ccc3da-be97-4fc8-b9e1-7845b09e88a1';
    $license_key = get_option('autwa_edd_license_key'); // Asegúrate que esta key sea la correcta

    if (empty($n8n_webhook_url)) {
        return new WP_Error('not_configured', __('The Webhook URL is not configured.', 'autowa-whatsapp'));
    }

    $body_for_n8n = [
        'license_key'     => $license_key,
        'site_url'        => home_url(),
        'target_endpoint' => $target_endpoint, // Ej: /sendText
        'method_for_waha' => $method,          // Ej: POST
        'payload'         => $payload          // Aquí van chatId, text, session, etc.
    ];

    $args = [
        'method'    => 'POST', 
        'body'      => json_encode($body_for_n8n),
        'headers'   => ['Content-Type' => 'application/json'],
        'timeout'   => 45,
    ];
    
    $response = wp_remote_request($n8n_webhook_url, $args);
    return $response;
}

     public function send_immediate_whatsapp_message($phone, $message) {
        if (empty($phone) || empty($message)) {
            return new WP_Error('missing_data', __('Phone or message empty.', 'autowa-whatsapp'));
        }

        $session_name = get_option('autwa_session_name', 'default');
        
        // Construimos el payload directo para el endpoint /sendText de WAHA
        $payload = [
            'chatId'  => $phone . '@c.us',
            'text'    => $message,
            'session' => $session_name
        ];

        // Usamos el proxy existente para n8n
        return $this->call_n8n_proxy('/sendText', $payload, 'POST');
    }

    public function load_textdomain() {
        load_plugin_textdomain('autowa-whatsapp', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    
    private function get_directory_size($directory){$size=0;if(is_dir($directory)){foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory,RecursiveDirectoryIterator::SKIP_DOTS))as $file){$size+=$file->getSize();}}return $size;}
    private function format_bytes($size,$precision=2){if($size===0){return '0 B';}$units=array('B','KB','MB','GB','TB');$base=log($size,1024);return round(pow(1024,$base-floor($base)),$precision).' '.$units[floor($base)];}
    public function ajax_cleanup_data(){check_ajax_referer('autwa_nonce','nonce');if(!current_user_can('manage_options')){wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));}$cleanup_type=sanitize_text_field($_POST['cleanup_type']);switch($cleanup_type){case 'logs':$result=$this->cleanup_logs();break;case 'sessions':$result=$this->cleanup_inactive_sessions();break;case 'files':$result=$this->cleanup_files();break;case 'reset':$result=$this->reset_plugin_data();break;case 'all':$result=$this->cleanup_all_data();break;default:wp_send_json_error(array('message'=>__('Invalid type', 'autowa-whatsapp')));return;}if($result){wp_send_json_success(array('message'=>$result));}else{wp_send_json_error(array('message'=>__('Error during cleanup.', 'autowa-whatsapp')));}}
    public function ajax_clear_cache() {
        check_ajax_referer('autwa_nonce', 'nonce');
        if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); }
        
        global $wpdb;
        
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_autwa_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_autwa_%'");
        
        $clear_tables = isset($_POST['clear_tables']) && $_POST['clear_tables'] === 'true';
        if ($clear_tables) {
            $chats_table = $wpdb->prefix . 'autwa_chats';
            $contacts_table = $wpdb->prefix . 'autwa_contacts';
            
            $wpdb->query("TRUNCATE TABLE $chats_table");
            $wpdb->query("TRUNCATE TABLE $contacts_table");
        }
        
        wp_send_json_success(array('message' => __('Cache cleared successfully.', 'autowa-whatsapp')));
    }
    
public function setup_ajax_filters() {
    // Si es una petición AJAX de nuestro plugin...
    if (wp_doing_ajax() && isset($_REQUEST['action']) && strpos($_REQUEST['action'], 'autwa_') === 0) {
        
        // Desactivamos filtros de contenido Kses que pueden alterar el HTML.
        remove_filter('content_save_pre', 'wp_filter_post_kses');
        remove_filter('content_filtered_save_pre', 'wp_filter_post_kses');
        remove_filter('the_content', 'make_clickable');
        remove_filter('the_excerpt', 'make_clickable');
        remove_filter('widget_text_content', 'make_clickable');
        remove_filter('comment_text', 'make_clickable');
        add_filter('clean_url', array($this, 'preserve_url'), 99, 3);
    }
}

public function preserve_url($url, $original_url = '', $context = '') {
   
    $action = $_REQUEST['action'] ?? '';

    
    if (strpos($action, 'autwa_') === 0) {
        return $original_url ?: $url;
    }
    return $url;
}
 
   public function ajax_test_connection(){
    check_ajax_referer('autwa_nonce','nonce');
    if(!current_user_can('manage_options')){
        wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));
    }

    $waha_payload = []; // No se necesita payload para esta petición
    $target_endpoint = '/sessions';
    
    $response = $this->call_n8n_proxy($target_endpoint, $waha_payload, 'GET');

    if (is_wp_error($response)) {
        wp_send_json_error(array('message'=> sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message())));
        return;
    }
    
    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    
    if($response_code === 200){
        $data = json_decode($response_body,true);
        $session_count=is_array($data)?count($data):0;
        wp_send_json_success(array('message'=>sprintf(__('✅ Connection successful. Found %d sessions.', 'autowa-whatsapp'), $session_count)));
    } elseif ($response_code === 401) { // Error de licencia desde n8n
        $error_data = json_decode($response_body, true);
        $error_message = isset($error_data['data']['message']) ? $error_data['data']['message'] : __('Authentication error. Check your License Key.', 'autowa-whatsapp');
        wp_send_json_error(array('message' => '❌ ' . $error_message));
    } else {
        wp_send_json_error(array('message'=>sprintf(__('❌ Connection error via proxy. HTTP Code: %1$s.', 'autowa-whatsapp'), $response_code)));
    }
}
    public function ajax_get_recent_logs(){check_ajax_referer('autwa_nonce','nonce');if(!current_user_can('manage_options')){wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));}global $wpdb;$logs_table=$wpdb->prefix.'autwa_logs';$logs=$wpdb->get_results("SELECT session_name, event_type, message, created_at FROM $logs_table ORDER BY created_at DESC LIMIT 50");if($wpdb->last_error){wp_send_json_error(array('message'=>sprintf(__('Database error: %s', 'autowa-whatsapp'), $wpdb->last_error)));return;}wp_send_json_success(array('logs'=>$logs));}
    public function ajax_get_current_config(){
        check_ajax_referer('autwa_nonce','nonce');
        if(!current_user_can('edit_posts')){wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));}
        $config = array(
            'api_url' => get_option('autwa_api_url', ''),
            'api_key_set' => !empty(get_option('autwa_api_key', '')),
            'webhook_url' => get_option('autwa_webhook_url', ''),
            'session_name' => get_option('autwa_session_name', 'default')
        );
        wp_send_json_success(array('config' => $config));
    }
    private function cleanup_logs(){global $wpdb;$logs_table=$wpdb->prefix.'autwa_logs';$deleted=$wpdb->query("DELETE FROM $logs_table");return sprintf(_n('%d log record deleted.', '%d log records deleted.', $deleted, 'autowa-whatsapp'), $deleted);}
    private function cleanup_inactive_sessions(){global $wpdb;$sessions_table=$wpdb->prefix.'autwa_sessions';$deleted=$wpdb->query("DELETE FROM $sessions_table WHERE status NOT IN ('WORKING')");return sprintf(_n('%d inactive session deleted.', '%d inactive sessions deleted.', $deleted, 'autowa-whatsapp'), $deleted);}
    private function cleanup_files(){$upload_dir=wp_upload_dir();$autwa_dir=$upload_dir['basedir'].'/autwa-whatsapp/';if(is_dir($autwa_dir)){$this->recursive_rmdir($autwa_dir);$this->create_plugin_directories();}return __('Temporary files deleted.', 'autowa-whatsapp');}
    private function reset_plugin_data(){$this->stop_all_sessions();$this->cleanup_logs();global $wpdb;$sessions_table=$wpdb->prefix.'autwa_sessions';$wpdb->query("DELETE FROM $sessions_table");update_option('autwa_api_url','https://autowhats.com.mx/api');update_option('autwa_api_key','');update_option('autwa_webhook_url','');update_option('autwa_session_name','default');$this->cleanup_files();return __('Plugin completely reset.', 'autowa-whatsapp');}
    private function cleanup_all_data(){$this->stop_all_sessions();self::drop_tables();self::delete_plugin_options();self::cleanup_plugin_files();return __('All plugin data has been deleted.', 'autowa-whatsapp');}
    public function delete_backup_file($backup_file){if(file_exists($backup_file)){unlink($backup_file);}}
    public function log_event($session_name,$event_type,$message,$data=null){global $wpdb;$logs_table=$wpdb->prefix.'autwa_logs';if($wpdb->get_var("SHOW TABLES LIKE '$logs_table'")!=$logs_table){return false;}$result=$wpdb->insert($logs_table,array('session_name'=>$session_name,'event_type'=>$event_type,'message'=>$message,'data'=>is_array($data)?json_encode($data):$data,'created_at'=>current_time('mysql')));if($result===false){error_log("AutoWA: Error saving log: ".$wpdb->last_error);}return $result;}
    public function verify_plugin_integrity(){
        global $wpdb;
        $issues=array();
        $required_tables=array(
            $wpdb->prefix.'autwa_sessions',
            $wpdb->prefix.'autwa_logs',
            $wpdb->prefix.'autwa_contacts',
            $wpdb->prefix.'autwa_chats'
        );
        foreach($required_tables as $table){
            if($wpdb->get_var("SHOW TABLES LIKE '$table'")!=$table){
                $issues[]=sprintf(__('Missing table: %s', 'autowa-whatsapp'), $table);
            }
        }
        $upload_dir=wp_upload_dir();
        $autwa_dir=$upload_dir['basedir'].'/autwa-whatsapp/';
        if(!is_dir($autwa_dir)){
            $issues[]=sprintf(__('File directory does not exist: %s', 'autowa-whatsapp'), $autwa_dir);
        }
        if(empty(get_option('autwa_api_url'))){
            $issues[]=__('API URL not configured', 'autowa-whatsapp');
        }
        return $issues;
    }
    public function repair_plugin(){
        $this->create_tables();
        $this->create_plugin_directories();
        $this->set_default_options();
        $this->log_event('system','repair',__('Plugin automatically repaired', 'autowa-whatsapp'));
    }
    public function init(){
        $this->fix_broadcast_recipients_table();
        $issues=$this->verify_plugin_integrity();
        if(!empty($issues)){
            $this->repair_plugin();
        }
        $current_version=get_option('autwa_plugin_version');
        if($current_version!==AUTWA_PLUGIN_VERSION){
            $this->update_plugin($current_version);
        }
    }
    
    private function fix_broadcast_recipients_table() {
    global $wpdb;
    $table = $wpdb->prefix . 'autwa_broadcast_recipients';
    
    // Check if the table exists to avoid errors on first activation
    if($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) {
        return;
    }

    // Check if the incorrect index exists
    $index_exists = $wpdb->get_var("SHOW INDEX FROM $table WHERE Key_name = 'list_contact'");
    
    if ($index_exists) {
        // Drop incorrect index
        $wpdb->query("ALTER TABLE $table DROP INDEX `list_contact`");
        
        // Add correct index
        $wpdb->query("ALTER TABLE $table ADD UNIQUE KEY `list_recipient` (`list_id`, `recipient_id`)");
        
        error_log('AutoWA: Fixed broadcast_recipients table index');
    }
}
    
    private function update_plugin($old_version){
        $this->create_tables();
        $this->set_default_options();
        update_option('autwa_plugin_version',AUTWA_PLUGIN_VERSION);
        $this->log_event('system','update',sprintf(__('Plugin updated from %1$s to %2$s', 'autowa-whatsapp'), $old_version, AUTWA_PLUGIN_VERSION));
    }
    
    public function activate(){
        $this->create_tables();
        $this->set_default_options();
        $this->create_plugin_directories();
        add_option('autwa_plugin_version',AUTWA_PLUGIN_VERSION);
        add_option('autwa_plugin_activated_time',current_time('mysql'));
          
        if (!wp_next_scheduled('autwa_send_scheduled_messages_cron')) {
            wp_schedule_event(time(), 'every_minute', 'autwa_send_scheduled_messages_cron');
        }
       
        if(ob_get_level()){ob_clean();}
    }
    
    public function deactivate(){
        $this->stop_all_sessions();
        wp_clear_scheduled_hook('autwa_cleanup_sessions');
        wp_clear_scheduled_hook('autwa_send_scheduled_messages_cron');
    }

    public static function uninstall(){
        self::drop_tables();
        self::delete_plugin_options();
        self::cleanup_plugin_files();
    }
    
    private function set_default_options(){add_option('autwa_api_url','https://autowhats.com.mx/api');add_option('autwa_api_key','');add_option('autwa_webhook_url','');add_option('autwa_session_name','default');add_option('autwa_debug_mode',false);add_option('autwa_auto_restart',false);add_option('autwa_min_delay', 1); // Delay mínimo en segundos
    add_option('autwa_max_delay', 5); // Delay máximo en segundos
    }
    private function create_plugin_directories(){$upload_dir=wp_upload_dir();$autwa_dir=$upload_dir['basedir'].'/autwa-whatsapp/';$logs_dir=$autwa_dir.'logs/';if(!file_exists($autwa_dir)){wp_mkdir_p($autwa_dir);}if(!file_exists($logs_dir)){wp_mkdir_p($logs_dir);}$htaccess_file=$autwa_dir.'.htaccess';if(!file_exists($htaccess_file)){file_put_contents($htaccess_file,"Order deny,allow\nDeny from all");}}
    private function stop_all_sessions(){global $wpdb;$table_name=$wpdb->prefix.'autwa_sessions';$active_sessions=$wpdb->get_results("SELECT session_name FROM $table_name WHERE status IN ('WORKING', 'STARTING', 'SCAN_QR_CODE')");foreach($active_sessions as $session){$this->stop_session_api($session->session_name);}}
    private function stop_session_api($session_name){
    if(empty($session_name)){
        return false;
    }
    $waha_payload = []; 
    $target_endpoint = '/sessions/'.$session_name.'/stop';
    $this->call_n8n_proxy($target_endpoint, $waha_payload, 'POST');

    return true;
}
    private static function drop_tables(){
        global $wpdb;
        $tables=array(
            $wpdb->prefix.'autwa_sessions',
            $wpdb->prefix.'autwa_logs',
            $wpdb->prefix.'autwa_contacts',
            $wpdb->prefix.'autwa_chats',
            $wpdb->prefix.'autwa_scheduled_messages',
            $wpdb->prefix.'autwa_broadcast_lists',
            $wpdb->prefix.'autwa_broadcast_recipients',
            $wpdb->prefix.'autwa_broadcast_schedules'
        );
        foreach($tables as $table){
            $wpdb->query("DROP TABLE IF EXISTS $table");
        }
    }
    public function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. Tabla de Sesiones (Sin cambios)
        $table_name_sessions = $wpdb->prefix . 'autwa_sessions';
        $sql_sessions = "CREATE TABLE $table_name_sessions (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            session_name varchar(100) NOT NULL,
            status varchar(50) DEFAULT 'STOPPED' NOT NULL,
            qr_code text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY session_name (session_name)
        ) $charset_collate;";

        // 2. Tabla de Mensajes Programados (ACTUALIZADA)
        $table_name_scheduled = $wpdb->prefix . 'autwa_scheduled_messages';
        $sql_scheduled = "CREATE TABLE $table_name_scheduled (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            phone varchar(20) NOT NULL,
            message text NOT NULL,
            media_url text DEFAULT NULL,           -- NUEVO: URL pública del archivo
            media_filename varchar(255) DEFAULT NULL, -- NUEVO: Nombre del archivo
            message_type varchar(20) DEFAULT 'text',  -- NUEVO: 'text', 'image', 'document'
            status varchar(20) DEFAULT 'pending' NOT NULL,
            sent_at datetime DEFAULT NULL,
            scheduled_at datetime NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        // 3. Tabla de Chats (Sin cambios - si la usas)
        $table_name_chats = $wpdb->prefix . 'autwa_chats';
        $sql_chats = "CREATE TABLE $table_name_chats (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            chat_id varchar(100) NOT NULL,
            name varchar(255),
            last_message text,
            timestamp bigint,
            unread_count int DEFAULT 0,
            profile_pic_url text,
            is_group boolean DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY chat_id (chat_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // dbDelta es mágico: si la tabla ya existe, la compara y agrega SOLO las columnas que faltan.
        dbDelta($sql_sessions);
        dbDelta($sql_scheduled);
        dbDelta($sql_chats);
    }

    private static function delete_plugin_options(){$options=array('autwa_api_url','autwa_api_key','autwa_webhook_url','autwa_session_name','autwa_debug_mode','autwa_auto_restart','autwa_plugin_version','autwa_plugin_activated_time');foreach($options as $option){delete_option($option);}global $wpdb;$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'autwa_%'");}
    private static function cleanup_plugin_files(){$upload_dir=wp_upload_dir();$autwa_dir=$upload_dir['basedir'].'/autwa-whatsapp/';if(is_dir($autwa_dir)){self::recursive_rmdir($autwa_dir);}}
    private static function recursive_rmdir($dir){if(is_dir($dir)){$objects=scandir($dir);foreach($objects as $object){if($object!="."&&$object!=".."){if(is_dir($dir."/".$object)){self::recursive_rmdir($dir."/".$object);}else{unlink($dir."/".$object);}}}rmdir($dir);}}
    
    public function add_admin_menu() {
        // The base permission is changed to 'edit_posts' so roles like Editor can see it.
        $base_capability = 'edit_posts';
    
        add_menu_page(
            __('AutoWA WhatsApp', 'autowa-whatsapp'),
            __('AutoWA WhatsApp', 'autowa-whatsapp'),
            $base_capability, // <--- KEY CHANGE
            'autwa-whatsapp',
            array($this->admin_pages, 'render_config_page'), 
            'dashicons-smartphone',
            30
        );
        add_submenu_page(
            'autwa-whatsapp',
            __('Settings', 'autowa-whatsapp'),
            __('Settings', 'autowa-whatsapp'),
            $base_capability, // <--- KEY CHANGE: Allows non-admins to see the tab
            'autwa-whatsapp', // This is the slug for the main/settings page
            array($this->admin_pages, 'render_config_page') 
        );
        add_submenu_page(
            'autwa-whatsapp',
            __('Manage Chats', 'autowa-whatsapp'),
            __('Manage Chats', 'autowa-whatsapp'),
            $base_capability, // <--- Permission for non-admins
            'autwa-chats',
            array($this->admin_pages, 'admin_page_chats')
        );
        add_submenu_page(
            'autwa-whatsapp',
            __('Contacts', 'autowa-whatsapp'),
            __('Contacts', 'autowa-whatsapp'),
            $base_capability, // <--- Permission for non-admins
            'autwa-contacts',
            array($this->admin_pages, 'admin_page_contacts')
        );
        add_submenu_page(
            'autwa-whatsapp',
            __('Scheduler', 'autowa-whatsapp'),
            __('Scheduler', 'autowa-whatsapp'),
            $base_capability, // <--- Permission for non-admins
            'autwa-scheduler',
            array($this->admin_pages, 'admin_page_scheduler')
        );
       
    }
    
       public function enqueue_admin_scripts($hook) {
        // Load styles on all plugin pages
        if (strpos($hook, 'autwa-') !== false || $hook === 'toplevel_page_autwa-whatsapp') {
            wp_enqueue_style('autwa-styles', AUTWA_PLUGIN_URL . 'assets/css/autowhats-styles.css', array(), AUTWA_PLUGIN_VERSION);
            
        }

        // Load scripts only on the specific page where they are needed
        if ($hook === 'toplevel_page_autwa-whatsapp') { // Settings Page
            wp_enqueue_script('autwa-config-js', AUTWA_PLUGIN_URL . 'assets/js/autowhats-config-page.js', array('jquery', 'wp-i18n'), AUTWA_PLUGIN_VERSION, true);

            wp_enqueue_script('autwa-debug-cron-js', AUTWA_PLUGIN_URL . 'assets/js/autowhats-debug-cron.js', array('jquery', 'wp-i18n'), AUTWA_PLUGIN_VERSION, true);

            wp_localize_script('autwa-config-js', 'autwa_ajax', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('autwa_nonce')]);
            wp_set_script_translations('autwa-config-js', 'autowa-whatsapp');
        }

        if ($hook === 'autowa-whatsapp_page_autwa-chats') { // Chats Page
            wp_enqueue_script('autwa-chats-js', AUTWA_PLUGIN_URL . 'assets/js/autowhats-chats.js', array('jquery', 'wp-i18n'), AUTWA_PLUGIN_VERSION, true);
            wp_localize_script('autwa-chats-js', 'autwa_ajax', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('autwa_nonce')]);
            wp_set_script_translations('autwa-chats-js', 'autowa-whatsapp');
        }

        if ($hook === 'autowa-whatsapp_page_autwa-scheduler') { // Scheduler Page
            wp_enqueue_script('autwa-scheduler-js', AUTWA_PLUGIN_URL . 'assets/js/autowhats-scheduler.js', array('jquery', 'wp-i18n'), AUTWA_PLUGIN_VERSION, true);
            wp_localize_script('autwa-scheduler-js', 'autwa_ajax', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('autwa_nonce')]);
            wp_set_script_translations('autwa-scheduler-js', 'autowa-whatsapp');
            wp_enqueue_media();
        }
        
        if ($hook === 'autowa-whatsapp_page_autwa-contacts') { // Contacts Page
            wp_enqueue_script('autwa-contacts-js', AUTWA_PLUGIN_URL . 'assets/js/autowhats-contacts.js', array('jquery', 'wp-i18n'), AUTWA_PLUGIN_VERSION, true);
            wp_localize_script('autwa-contacts-js', 'autwa_ajax', ['ajax_url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('autwa_nonce')]);
            wp_set_script_translations('autwa-contacts-js', 'autowa-whatsapp');
        }
    }
    
 public function ajax_create_session() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    if (!current_user_can('manage_options')) { 
        wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); 
    } 
    
    $session_name = get_option('autwa_session_name', 'default'); 
    

    $waha_payload = array('name' => $session_name); 

   
    $target_endpoint = '/sessions';

 
    $response = $this->call_n8n_proxy($target_endpoint, $waha_payload, 'POST');

    if (is_wp_error($response)) { 
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message()))); 
        return; 
    } 
    
    $response_code = wp_remote_retrieve_response_code($response); 
    $response_body = wp_remote_retrieve_body($response);
    
    if ($response_code === 201 || $response_code === 200) { 
        wp_send_json_success(array('message' => sprintf(__('Session "%s" created successfully.', 'autowa-whatsapp'), esc_html($session_name)))); 
    } elseif ($response_code === 409) { 
        wp_send_json_success(array('message' => sprintf(__('Session "%s" already exists.', 'autowa-whatsapp'), esc_html($session_name)))); 
    } elseif ($response_code === 401) { // Error de licencia desde n8n
        $error_data = json_decode($response_body, true);
        $error_message = isset($error_data['data']['message']) ? $error_data['data']['message'] : __('Authentication error. Check your License Key.', 'autowa-whatsapp');
        wp_send_json_error(array('message' => $error_message));
    } else { 
        $error_data = json_decode($response_body, true); 
        $error_message = isset($error_data['message']) ? $error_data['message'] : __('Unknown error', 'autowa-whatsapp'); 
        wp_send_json_error(array('message' => sprintf(__('API Error (%1$s): %2$s', 'autowa-whatsapp'), $response_code, $error_message))); 
    } 
}
    
   public function ajax_start_session() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); } 
    
    $session_name = get_option('autwa_session_name', 'default'); 
    $target_endpoint = '/sessions/' . $session_name . '/start';
    
    $response = $this->call_n8n_proxy($target_endpoint, [], 'POST');

    if (is_wp_error($response)) { 
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message()))); 
    } 
    
    $response_code = wp_remote_retrieve_response_code($response); 
    if ($response_code === 200 || $response_code === 201) { 
        wp_send_json_success(array('message' => sprintf(__('Session "%s" started successfully.', 'autowa-whatsapp'), esc_html($session_name)))); 
    } else { 
        $response_body = wp_remote_retrieve_body($response); 
        $error_data = json_decode($response_body, true); 
        $error_message = isset($error_data['message']) ? $error_data['message'] : __('Unknown error', 'autowa-whatsapp'); 
        wp_send_json_error(array('message' => sprintf(__('Error starting session \'%1$s\' (%2$s): %3$s', 'autowa-whatsapp'), esc_html($session_name), $response_code, $error_message))); 
    } 
}
    
   public function ajax_restart_session() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); } 
    
    $session_name = get_option('autwa_session_name', 'default'); 
    $target_endpoint = '/sessions/' . $session_name . '/restart';

    $response = $this->call_n8n_proxy($target_endpoint, [], 'POST');
    
    if (is_wp_error($response)) { 
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message()))); 
    } 
    
    $response_code = wp_remote_retrieve_response_code($response); 
    if ($response_code === 200 || $response_code === 201) { 
        wp_send_json_success(array('message' => __('Session restarted.', 'autowa-whatsapp'))); 
    } else { 
        $response_body = wp_remote_retrieve_body($response); 
        $error_data = json_decode($response_body, true); 
        $error_message = isset($error_data['message']) ? $error_data['message'] : __('Unknown error', 'autowa-whatsapp'); 
        wp_send_json_error(array('message' => sprintf(__('Error restarting (%1$s): %2$s', 'autowa-whatsapp'), $response_code, $error_message))); 
    } 
}
    
    public function ajax_get_qr() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); } 
    
    $session_name = get_option('autwa_session_name', 'default'); 
    $target_endpoint = '/' . $session_name . '/auth/qr';
    
    $response = $this->call_n8n_proxy($target_endpoint, [], 'GET');

    if (is_wp_error($response)) { 
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message()))); 
        return; 
    } 
    
    $response_code = wp_remote_retrieve_response_code($response); 
    $response_body = wp_remote_retrieve_body($response); 
    $response_headers = wp_remote_retrieve_headers($response); 
    
    if ($response_code === 200) { 
        
        $content_type = isset($response_headers['content-type']) ? strtolower($response_headers['content-type']) : ''; 
        if (strpos($content_type, 'image/') === 0) { 
            $base64_image = base64_encode($response_body); 
            $qr_data = "data:$content_type;base64,$base64_image"; 
            wp_send_json_success(array('qr_image' => $qr_data, 'debug_info' => array('format' => 'binary_image'))); 
            return; 
        } 
        
        $data = json_decode($response_body, true); 
        if (json_last_error() === JSON_ERROR_NONE) { 
            $possible_fields = ['qrCode', 'qr', 'base64', 'image', 'data', 'code']; 
            $qr_data = null; 
            foreach ($possible_fields as $field) { 
                if (isset($data[$field]) && !empty($data[$field])) { 
                    $qr_data = $data[$field]; 
                    break; 
                } 
            } 
            if ($qr_data) { 
                if (strpos($qr_data, 'data:image') !== 0)  { 
                    $qr_data = 'data:image/png;base64,' . $qr_data; 
                } 
                wp_send_json_success(array('qr_image' => $qr_data)); 
            } else { 
                wp_send_json_error(array('message' => __('No QR data found.', 'autowa-whatsapp'))); 
            } 
        } else { 
            wp_send_json_error(array('message' => __('Unrecognized response format.', 'autowa-whatsapp'))); 
        } 
    } else { 
        $error_data = json_decode($response_body, true); 
        $error_message = isset($error_data['message']) ? $error_data['message'] : __('Error', 'autowa-whatsapp'); 
        wp_send_json_error(array('message' => sprintf(__('QR Error (%1$s): %2$s', 'autowa-whatsapp'), $response_code, $error_message))); 
    } 
}
    
    public function ajax_check_session_status() {
        check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));
    }

    $session_name = get_option('autwa_session_name', 'default');

    // Este es un chequeo de estado directo, no la orquestación completa.
    // Le damos a n8n el endpoint y el payload que necesita para encontrar la sesión.
    $target_endpoint = '/sessions/' . $session_name; 
    $waha_payload = ['name' => $session_name];

    $response = $this->call_n8n_proxy($target_endpoint, $waha_payload, 'GET');

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => $response->get_error_message()));
        return;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code === 200) {
        $data = json_decode($response_body, true);
        $status = isset($data['status']) ? $data['status'] : 'UNKNOWN';
        wp_send_json_success(array('status' => $status, 'raw' => $data, 'session_name' => $session_name));
    } elseif ($response_code === 404) {
        wp_send_json_success(array('status' => 'NOT_FOUND', 'raw' => json_decode($response_body, true), 'session_name' => $session_name));
    } else {
        wp_send_json_error(array('message' => 'API Error via proxy.', 'raw' => json_decode($response_body, true)));
    }
}
    
     public function ajax_get_contacts() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('edit_posts')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); }

    $session_name = get_option('autwa_session_name', 'default');
    $force_refresh = isset($_POST['force_refresh']) && $_POST['force_refresh'] === 'true';
    $transient_key = 'autwa_contacts_' . $session_name;

    if ($force_refresh) {
        delete_transient($transient_key);
    }

    $cached_contacts = get_transient($transient_key);
    if (false !== $cached_contacts) {
        wp_send_json_success(array('contacts' => $cached_contacts, 'source' => 'cache'));
        return;
    }

    $target_endpoint = '/' . $session_name . '/contacts/all';
    $response = $this->call_n8n_proxy($target_endpoint, [], 'GET');

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message())));
        return;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code === 200) {
        $raw_data = json_decode($response_body, true);
        $contacts_from_api = [];

        // LÓGICA ROBUSTA IDENTICA A CHATS
        if (isset($raw_data['data']) && is_array($raw_data['data'])) {
            // Formato n8n con nodo Code: {"data": [...]}
            $contacts_from_api = $raw_data['data'];
        } elseif (is_array($raw_data)) {
            // Array directo o simple
            $contacts_from_api = $raw_data;
        }

        $filtered_contacts = [];
        $processed_ids = [];

        foreach ($contacts_from_api as $contact) {
            $raw_id = $contact['id'] ?? null;
            $contact_id = is_string($raw_id) ? $raw_id : ($raw_id['_serialized'] ?? null);
            
            if (!$contact_id) continue;
            if (in_array($contact_id, $processed_ids)) continue;
            if (strpos($contact_id, '@g.us') !== false || strpos($contact_id, '@broadcast') !== false) continue;

            $processed_ids[] = $contact_id;
            
            $contact['id'] = $contact_id;
            if (empty($contact['name']) && !empty($contact['pushname'])) {
                $contact['name'] = $contact['pushname'];
            }
            if (empty($contact['shortName']) && !empty($contact['name'])) {
                $contact['shortName'] = $contact['name'];
            }

            $filtered_contacts[] = $this->fix_media_urls($contact);
        }
        
        set_transient($transient_key, $filtered_contacts, 12 * HOUR_IN_SECONDS);
        wp_send_json_success(array('contacts' => $filtered_contacts, 'source' => 'api'));
    } else {
        wp_send_json_error(array('message' => sprintf(__('Error fetching contacts (%s)', 'autowa-whatsapp'), $response_code), 'details' => $response_body));
    }
}

public function ajax_get_groups() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));
    }

    $session_name = get_option('autwa_session_name', 'default');
    $force_refresh = isset($_POST['force_refresh']) && $_POST['force_refresh'] === 'true';
    $transient_key = 'autwa_groups_final_' . $session_name;

    if ($force_refresh) {
        delete_transient($transient_key);
    }

    $cached_groups = get_transient($transient_key);
    if (false !== $cached_groups) {
        wp_send_json_success(array('groups' => $cached_groups, 'source' => 'cache'));
        return;
    }
    
    $target_endpoint = '/' . $session_name . '/groups';
    $response = $this->call_n8n_proxy($target_endpoint, [], 'GET');

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error(array('message' => __('Could not fetch groups from API via proxy.', 'autowa-whatsapp')));
        return;
    }
    
    $response_body = wp_remote_retrieve_body($response);
    
    // FIX: Reparar JSON concatenado
    $trimmed_body = trim($response_body);
    if (substr($trimmed_body, 0, 1) === '{' && preg_match('/}\s*{/', $trimmed_body)) {
         $response_body = '[' . preg_replace('/}\s*{/', '},{', $trimmed_body) . ']';
    }

    $groups_from_api = [];
    if (!empty($response_body)) {
        $raw_data = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
             $raw_data = json_decode('['.$response_body.']', true);
        }

        if (isset($raw_data['data']) && is_array($raw_data['data'])) {
            $groups_from_api = $raw_data['data'];
        } elseif (isset($raw_data['groupMetadata']) || (isset($raw_data['id']) || isset($raw_data['JID']))) {
            $item = isset($raw_data['groupMetadata']) ? $raw_data['groupMetadata'] : $raw_data;
            // Normalizar al vuelo
            if(isset($item['creation']) && !isset($item['JID'])) {
                 $item['JID'] = $item['id'];
                 $item['Name'] = $item['subject'];
                 $item['Participants'] = $item['participants'];
            }
            $groups_from_api = [$item];
        } elseif (is_array($raw_data)) {
            $groups_from_api = $raw_data;
        }
    }

    $processed_groups = [];
    if (is_array($groups_from_api)) {
        foreach ($groups_from_api as $group) {
            $raw_id = $group['JID'] ?? $group['id'] ?? null;
            $group_id = null;

            // --- LÓGICA DE EXTRACCIÓN DE ID MEJORADA ---
            if (is_string($raw_id)) {
                $group_id = $raw_id;
            } elseif (is_array($raw_id)) {
                if (isset($raw_id['_serialized'])) {
                    $group_id = $raw_id['_serialized'];
                } elseif (isset($raw_id['user']) && isset($raw_id['server'])) {
                    // Reconstrucción manual si falta _serialized
                    $group_id = $raw_id['user'] . '@' . $raw_id['server'];
                }
            }
            
            // Si después de todo no hay ID, saltamos
            if (!$group_id) continue;
            
            // Aseguramos que sea un grupo
            if (strpos($group_id, '@g.us') === false) {
                // Algunos sistemas usan @temp, lo permitimos si tiene participantes
                if (!isset($group['participants'])) continue;
            }
            
            $raw_name = $group['Name'] ?? $group['subject'] ?? $group['name'] ?? __('Unnamed Group', 'autowa-whatsapp');
            $participants = $group['Participants'] ?? $group['participants'] ?? [];
            $participant_count = is_array($participants) ? count($participants) : 0;
            
            // Pasamos profile_pic_url si existe
            $pic = $group['profile_pic_url'] ?? $group['picture'] ?? null;

            $processed_groups[] = [
                'id' => $group_id,
                'subject' => $raw_name,
                'isGroup' => true,
                'participantCount' => $participant_count,
                'profile_pic_url' => $pic
            ];
        }
    }
    
    // Debug Log (opcional, para ver cuántos procesó)
    error_log("AutoWA: Processed " . count($processed_groups) . " groups.");

    set_transient($transient_key, $processed_groups, HOUR_IN_SECONDS);
    wp_send_json_success(array('groups' => $processed_groups, 'source' => 'api'));
}

public function ajax_get_chats() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    if (!current_user_can('edit_posts')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); } 

    $session_name = get_option('autwa_session_name', 'default');
    $force_refresh = isset($_POST['force_refresh']) && $_POST['force_refresh'] === 'true';
    $transient_key = 'autwa_chats_overview_' . md5($session_name);
    
    if (!$force_refresh) {
        $cached_chats = get_transient($transient_key);
        if ($cached_chats !== false) {
            wp_send_json_success(array('chats' => $cached_chats, 'source' => 'transient_cache'));
            return;
        }
    }

    $target_endpoint = '/' . $session_name . '/chats/overview';
    
    // Debug para ver si entra a la función
    error_log("AutoWA: Pidiendo chats a " . $target_endpoint);

    $response = $this->call_n8n_proxy($target_endpoint, [], 'GET');
    
    if (is_wp_error($response)) { 
        wp_send_json_error(array('message' => sprintf(__('Connection error: %s', 'autowa-whatsapp'), $response->get_error_message()))); 
        return; 
    } 
    
    $response_code = wp_remote_retrieve_response_code($response); 
    $response_body = wp_remote_retrieve_body($response);

    // Debug para ver qué llega exactamente
    error_log("AutoWA Chats Raw Response: " . substr($response_body, 0, 500));

    if ($response_code === 200) { 
        $raw_data = json_decode($response_body, true);
        $chats_data = [];

        // LÓGICA ROBUSTA PARA DETECTAR EL FORMATO
        if (is_array($raw_data)) {
            // Caso A: Usaste el nodo Code en n8n -> Recibimos {"data": [...]}
            if (isset($raw_data['data']) && is_array($raw_data['data'])) {
                $chats_data = $raw_data['data'];
            } 
            // Caso B: n8n envía un Array directo (configuración antigua)
            elseif (isset($raw_data[0]) && (isset($raw_data[0]['id']) || isset($raw_data[0]['name']))) {
                $chats_data = $raw_data;
            }
            // Caso C: Un solo chat suelto
            elseif (isset($raw_data['id']) || isset($raw_data['name'])) {
                $chats_data = [$raw_data];
            }
        }

        $filtered_chats = [];
        foreach ($chats_data as $chat) {
            // Extraer ID (soporta string directo o _serialized)
            $chat_id = $chat['id'] ?? null;
            if (is_array($chat_id) && isset($chat_id['_serialized'])) {
                $chat_id = $chat_id['_serialized'];
            }

            if (!$chat_id) continue;
            
            // Filtros de limpieza
            if (strpos($chat_id, '@status') !== false || strpos($chat_id, '@broadcast') !== false) continue;

            // Aseguramos estructura plana para el JS
            $chat['id'] = $chat_id;
            
            // Normalizar Nombre
            if (empty($chat['name']) && !empty($chat['pushname'])) {
                $chat['name'] = $chat['pushname'];
            }

            $filtered_chats[] = $chat;
        }

        if (!empty($filtered_chats)) {
            set_transient($transient_key, $filtered_chats, 300); 
        }
        
        wp_send_json_success(array('chats' => $filtered_chats, 'source' => 'api')); 

    } else {
        wp_send_json_error(array( 
            'message' => sprintf(__('Error fetching chats (%s)', 'autowa-whatsapp'), $response_code), 
            'details' => substr($response_body, 0, 200) 
        )); 
    } 
}
    
public function ajax_get_chat_messages() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp'));
    }

    $chat_id = sanitize_text_field($_POST['chat_id']);
    $session_name = get_option('autwa_session_name', 'default');

    if (empty($chat_id)) {
        wp_send_json_error(array('message' => 'Invalid Chat ID'));
        return;
    }

    // Endpoint simplificado para n8n
    $target_endpoint = '/' . $session_name . '/chat-messages';
    
    // Enviamos chatId y limit
    $payload = [
        'chatId' => $chat_id,
        'limit' => 50,
        'downloadMedia' => true
    ];

    $response = $this->call_n8n_proxy($target_endpoint, $payload, 'GET');

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => $response->get_error_message()));
        return;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    if ($response_code === 200) {
        $raw_data = json_decode($response_body, true);
        $messages_data = [];

        // 1. DETECCIÓN DE FORMATO (Igual que en chats)
        if (isset($raw_data['data']) && is_array($raw_data['data'])) {
            $messages_data = $raw_data['data']; // Formato normalizado con nodo Code
        } elseif (is_array($raw_data)) {
            $messages_data = $raw_data; // Formato array directo
        }

        // 2. NORMALIZACIÓN DE MENSAJES (NOWEB vs WEBJS)
        $clean_messages = [];
        foreach ($messages_data as $msg) {
            // NOWEB a veces devuelve el timestamp en milisegundos, JS lo espera en segundos
            // O viceversa. Lo normalizamos a SEGUNDOS para JS.
            $ts = $msg['timestamp'] ?? time();
            if ($ts > 10000000000) { // Si es milisegundos (ej: 162...)
                $ts = floor($ts / 1000);
            }

            // Normalizar cuerpo del mensaje
            $body = $msg['body'] ?? '';
            // Si es media y no tiene body, intentamos ponerle un texto descriptivo
            if (empty($body) && ($msg['hasMedia'] ?? false)) {
                $body = ''; // Se dejará vacío para que JS ponga el icono
            }

            // Reconstruimos el objeto para JS
            $clean_messages[] = [
                'id' => $msg['id']['_serialized'] ?? $msg['id'] ?? uniqid(),
                'fromMe' => $msg['fromMe'] ?? false,
                'body' => $body,
                'timestamp' => $ts,
                'hasMedia' => $msg['hasMedia'] ?? false,
                'media' => $msg['media'] ?? [
                    'mimetype' => $msg['_data']['mimetype'] ?? null,
                    'filename' => $msg['_data']['filename'] ?? null
                ],
                'type' => $msg['type'] ?? 'chat',
                // Datos extra para media
                'mimetype' => $msg['_data']['mimetype'] ?? null,
                'filename' => $msg['_data']['filename'] ?? null
            ];
        }

        // Ordenamos cronológicamente (más viejo arriba para el chat)
        usort($clean_messages, function($a, $b) {
            return $a['timestamp'] - $b['timestamp'];
        });

        wp_send_json_success(array('messages' => $clean_messages));
    } else {
        wp_send_json_error(array(
            'message' => sprintf(__('Error fetching messages (%s)', 'autowa-whatsapp'), $response_code),
            'details' => substr($response_body, 0, 200)
        ));
    }
}

public function ajax_send_message() { 
    check_ajax_referer('autwa_nonce', 'nonce'); 
    
    // Verificación de permisos
    if (!current_user_can('edit_posts')) { 
        wp_send_json_error(array('message' => __('Permission denied.', 'autowa-whatsapp'))); 
        return;
    } 
    
    $chat_id = sanitize_text_field($_POST['chat_id']); 
    // Usamos wp_unslash para permitir caracteres especiales en el mensaje
    $message = isset($_POST['message']) ? wp_unslash($_POST['message']) : '';
    
    // Recibimos datos del adjunto
    $attachment = isset($_POST['attachment']) ? $_POST['attachment'] : null;
    $attachment_type = isset($_POST['attachment_type']) ? sanitize_text_field($_POST['attachment_type']) : null;
    $attachment_filename = isset($_POST['attachment_filename']) ? sanitize_text_field($_POST['attachment_filename']) : 'file';

    if (!empty($attachment) && strpos($attachment, 'data:') === 0) {
        // 1. Extraer la data binaria del Base64
        // Formato esperado: data:image/png;base64,iVBORw0KGgo...
        $parts = explode(',', $attachment);
        if (count($parts) >= 2) {
            $base64_data = $parts[1];
            $decoded_data = base64_decode($base64_data);
            
            if ($decoded_data !== false) {
                // 2. Asegurar un nombre de archivo
                if (empty($attachment_filename) || $attachment_filename === 'file') {
                    // Intentar deducir extensión
                    $ext = 'jpg';
                    if (strpos($attachment_type, 'png') !== false) $ext = 'png';
                    elseif (strpos($attachment_type, 'pdf') !== false) $ext = 'pdf';
                    $attachment_filename = 'autowa-' . time() . '.' . $ext;
                }

                // 3. Usar wp_upload_bits para guardar el archivo en la carpeta uploads
                // Esto maneja permisos y rutas automáticamente
                $upload = wp_upload_bits($attachment_filename, null, $decoded_data);

                if (empty($upload['error'])) {
                    // 4. ¡ÉXITO! Reemplazamos el Base64 gigante con la URL pública
                    $attachment = $upload['url'];
                    
                    // Opcional: Log para depurar
                    // error_log('AutoWA: Imagen convertida a URL: ' . $attachment);
                } else {
                    wp_send_json_error(array('message' => 'Error saving image on server: ' . $upload['error']));
                    return;
                }
            }
        }
    }
   
    
    if ((empty($message) && empty($attachment)) || empty($chat_id)) {
        wp_send_json_error(array('message' => __('Invalid chat ID or empty content.', 'autowa-whatsapp'))); 
        return;
    }
    
    $session_name = get_option('autwa_session_name', 'default');
    
    // Construimos el Payload EXACTO para WAHA
    $waha_payload = [
        'chatId' => $chat_id,
        'session' => $session_name, // WAHA requiere esto si usas el endpoint global
    ];
    
    $target_endpoint = '/sendText';

    if (!empty($attachment)) {
        // MENSAJE MULTIMEDIA
        // WAHA espera: caption (opcional), file (objeto con url/mimetype/filename)
        if (!empty($message)) {
            $waha_payload['caption'] = $message;
        }
        
        $waha_payload['file'] = [
            'url' => $attachment, // DataURI base64
            'mimetype' => $attachment_type,
            'filename' => $attachment_filename
        ];

        // Decidir endpoint basado en tipo MIME
        if (strpos($attachment_type, 'image') !== false) {
            $target_endpoint = '/sendImage';
        } else {
            $target_endpoint = '/sendFile';
        }
    } else {
        // MENSAJE DE TEXTO
        $waha_payload['text'] = $message;
        $target_endpoint = '/sendText';
    }
    
    // Llamamos al proxy que envuelve esto en 'payload' y lo manda a n8n
    $response = $this->call_n8n_proxy($target_endpoint, $waha_payload);

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => $response->get_error_message()));
        return;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $decoded = json_decode($response_body, true);

    // Si n8n devuelve 200, asumimos éxito para la UI, pero mostramos el body por si trae error de WAHA
    if ($response_code >= 200 && $response_code < 300) {
        wp_send_json_success($decoded);
    } else {
        wp_send_json_error($decoded ? $decoded : ['message' => 'Error ' . $response_code]);
    }
}

private function fix_media_urls($data) {
    if (is_array($data)) {
        foreach ($data as $key => &$value) {
      
            // Si la clave es 'body', 'caption', o 'text', no la modificamos y continuamos.
            if (in_array($key, ['body', 'caption', 'text'], true)) {
                continue;
            }
   

            if (is_array($value)) {
                $value = $this->fix_media_urls($value);
            } elseif (is_string($value) && (strpos($value, 'http://') === 0 || strpos($value, 'https://') === 0)) {
                $parsed_url = parse_url($value);

                if (isset($parsed_url['host'])) {
                    $api_url_setting = get_option('autwa_api_url', 'https://autowhats.com.mx/api');
                    $correct_host_parts = parse_url($api_url_setting);
                    $correct_host = $correct_host_parts['host'] ?? 'autowhats.com.mx';

                    if ($parsed_url['host'] !== $correct_host || isset($parsed_url['port'])) {

                        $new_url = ($parsed_url['scheme'] ?? 'https') . '://' . $correct_host;

                        if (isset($parsed_url['path'])) {
                            $new_url .= $parsed_url['path'];
                        }
                        if (isset($parsed_url['query'])) {
                            $new_url .= '?' . $parsed_url['query'];
                        }
                        if (isset($parsed_url['fragment'])) {
                            $new_url .= '#' . $parsed_url['fragment'];
                        }

                        $value = $new_url;
                    }
                }
            }
        }
        unset($value); 
    }
    return $data;
}
   
   public function ajax_get_media_file() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('edit_posts')) {
        status_header(403);
        wp_die('Access denied.');
    }

    // 1. Receive data from frontend (JS)
    $message_id = isset($_REQUEST['message_id']) ? sanitize_text_field($_REQUEST['message_id']) : '';
    $chat_id = isset($_REQUEST['chat_id']) ? sanitize_text_field($_REQUEST['chat_id']) : '';
    
    // 2. Get session configured in WordPress
    $session_name = get_option('autwa_session_name', 'default');

    if (empty($message_id)) {
        status_header(400);
        wp_die('Message ID not provided.');
    }

    // 3. Prepare payload for n8n to get the file URL/Metadata
    $target_endpoint = '/proxy-chat-media';
    
    $payload = [
        'name' => $session_name,   
        'chatId' => $chat_id,      
        'messageId' => $message_id,   
        'download' => true
    ];

    // 4. Send POST request to n8n to get the file info
    $response = $this->call_n8n_proxy($target_endpoint, $payload, 'POST');

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        status_header(404);
        error_log('AutoWA Media Error: ' . print_r($response, true));
        echo 'File not found.';
        wp_die();
    }

    // 5. Process the response from n8n
    $response_body = wp_remote_retrieve_body($response);
    $content_type = wp_remote_retrieve_header($response, 'content-type');

    // Check if n8n returned JSON (which contains the URL) instead of the binary file directly
    if (strpos($content_type, 'application/json') !== false) {
        $json_data = json_decode($response_body, true);
        $file_url = null;

        // LÓGICA DE BÚSQUEDA ROBUSTA (Actualizada para todas las variantes de WAHA)
        if (isset($json_data['url'])) {
            // Caso 1: URL en la raíz
            $file_url = $json_data['url'];
        } elseif (isset($json_data['media']['url'])) {
            // Caso 2: URL dentro de objeto media (Objeto simple)
            $file_url = $json_data['media']['url'];
        } elseif (isset($json_data['data'][0]['media']['url'])) {
            // Caso 3: Estructura envuelta en 'data'
            $file_url = $json_data['data'][0]['media']['url'];
        } elseif (is_array($json_data) && isset($json_data[0]['media']['url'])) {
            // Caso 4: Array directo en la raíz (Tu caso actual: [ { media: { url: ... } } ])
            $file_url = $json_data[0]['media']['url'];
        }

        // Si encontramos una URL, intentamos descargar el archivo real
        if ($file_url) {
            // Nota: Si tu servidor WordPress no resuelve 'autowhats.com.mx' o el puerto 3000 está bloqueado,
            // podrías necesitar reemplazar el dominio aquí o ajustar el firewall.
            
            $file_response = wp_remote_get($file_url, array('timeout' => 45, 'sslverify' => false));
            
            if (!is_wp_error($file_response) && wp_remote_retrieve_response_code($file_response) === 200) {
                // ÉXITO: Reemplazamos el cuerpo JSON con el binario de la imagen
                $response_body = wp_remote_retrieve_body($file_response);
                $content_type = wp_remote_retrieve_header($file_response, 'content-type');
            } else {
                error_log('AutoWA Media Download Failed from: ' . $file_url . ' | Error: ' . (is_wp_error($file_response) ? $file_response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($file_response)));
            }
        } elseif (isset($json_data['data']) && $json_data['type'] == 'Buffer') {
             // Handle Buffer type if n8n returns that
             $response_body = $json_data['data']; 
        }
    }

    // 6. Serve the file to the browser
    
    // Generate a clean filename
    $filename = 'media-' . substr($message_id, 0, 8);
    
    // Basic extensions based on MIME type
    if (strpos($content_type, 'image') !== false) {
        if (strpos($content_type, 'jpeg') !== false || strpos($content_type, 'jpg') !== false) $filename .= '.jpg';
        elseif (strpos($content_type, 'png') !== false) $filename .= '.png';
        elseif (strpos($content_type, 'gif') !== false) $filename .= '.gif';
        elseif (strpos($content_type, 'webp') !== false) $filename .= '.webp';
    } elseif (strpos($content_type, 'pdf') !== false) {
        $filename .= '.pdf';
    } elseif (strpos($content_type, 'audio') !== false) {
        $filename .= '.mp3'; // Fallback for audio
    } elseif (strpos($content_type, 'video') !== false) {
        $filename .= '.mp4'; // Fallback for video
    }

    $visualize = isset($_REQUEST['visualize']) && $_REQUEST['visualize'] === 'true';
    
    // Force correct headers
    if ($visualize) {
        header('Content-Type: ' . $content_type);
        header('Content-Disposition: inline; filename="' . $filename . '"');
    } else {
        header('Content-Type: ' . $content_type);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    }

    echo $response_body;
    exit;
}
    
public function ajax_get_picture() {
        check_ajax_referer('autwa_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            status_header(403);
            wp_die();
        }

        $chat_id = isset($_REQUEST['chat_id']) ? sanitize_text_field($_REQUEST['chat_id']) : '';
        if (empty($chat_id)) {
            status_header(400);
            wp_die('Chat ID required');
        }

        // Limpieza de ID (si viene serializado incorrectamente)
        if (strpos($chat_id, '_') !== false && strpos($chat_id, '@') !== false) {
            $parts = explode('_', $chat_id);
            foreach ($parts as $p) {
                if (strpos($p, '@') !== false) {
                    $chat_id = $p;
                    break;
                }
            }
        }

        $session_name = get_option('autwa_session_name', 'default');

        // Usamos el endpoint personalizado proxy
        $target_endpoint = '/proxy-media-by-chat-id';

        // Construimos el payload exactamente como se ve en tu imagen de n8n
        $payload = [
            'name'       => $session_name, // usa 'name' en lugar de 'session'
            'chatId'     => $chat_id,
            'media_type' => 'picture'      // Indicador para tu switch en n8n
        ];

        // Enviamos la petición por POST (requerido por tu nodo Webhook)
        $response = $this->call_n8n_proxy($target_endpoint, $payload, 'POST');

        if (is_wp_error($response)) {
            status_header(404);
            wp_die();
        }

        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code !== 200) {
            status_header(404);
            wp_die();
        }

        $body = wp_remote_retrieve_body($response);
        $content_type = wp_remote_retrieve_header($response, 'content-type');

        // Opción A: n8n devuelve la imagen binaria directamente
        if (strpos($content_type, 'image') !== false) {
            header('Content-Type: ' . $content_type);
            header('Content-Length: ' . strlen($body));
            header('Cache-Control: public, max-age=3600'); // Cache de 1 hora
            echo $body;
        } 
        // Opción B: n8n devuelve un JSON con la URL de la imagen
        else {
            $json = json_decode($body, true);
            // Buscamos la URL en propiedades comunes
            $url = null;
            if (isset($json['url'])) $url = $json['url'];
            elseif (isset($json['profilePicUrl'])) $url = $json['profilePicUrl'];
            
            if ($url) {
                wp_redirect($url);
            } else {
                // Si no hay imagen, devolvemos 404 para que JS ponga el placeholder gris
                status_header(404);
            }
        }
        wp_die();
    }
 
   // ... dentro de la clase AutoWAWhatsAppPlugin ...

    public function ajax_schedule_message() {
        check_ajax_referer('autwa_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Permissions denied.', 'autowa-whatsapp')]);
            return;
        }

        global $wpdb;
        $table_individual = $wpdb->prefix . 'autwa_scheduled_messages';
        
        // 1. Recibir y validar JSON de destinatarios
        $recipients_raw = isset($_POST['recipients']) ? stripslashes($_POST['recipients']) : '[]';
        $decoded = json_decode($recipients_raw, true);
        
        if (empty($decoded) || !is_array($decoded)) {
            wp_send_json_error(['message' => __('No valid recipients selected.', 'autowa-whatsapp')]);
            return;
        }

        // 2. Sanitización de campos
        $message = isset($_POST['message']) ? sanitize_textarea_field($_POST['message']) : '';
        
        // Helper para limpiar strings 'undefined' o 'null' que a veces manda JS
        $clean_val = function($k) { 
            $v = isset($_POST[$k]) ? sanitize_text_field($_POST[$k]) : '';
            return ($v === 'undefined' || $v === 'null') ? '' : $v;
        };
        
        $media_url = isset($_POST['attachment_url']) ? esc_url_raw($_POST['attachment_url']) : '';
        if ($media_url === 'undefined' || $media_url === 'null') $media_url = '';
        
        $media_filename = $clean_val('attachment_filename');
        
        // Recibimos el tipo calculado por JS (image, video, audio, document, text)
        $msg_type = $clean_val('message_type');
        
        // Fallback de seguridad: Si hay URL pero no tipo, deducir por extensión
        if (!empty($media_url) && (empty($msg_type) || $msg_type === 'text')) {
            $ext = strtolower(pathinfo($media_url, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) $msg_type = 'image';
            elseif (in_array($ext, ['mp4', 'mov', 'avi'])) $msg_type = 'video';
            elseif (in_array($ext, ['mp3', 'ogg', 'wav'])) $msg_type = 'audio';
            else $msg_type = 'document';
        }
        
        if (empty($msg_type)) $msg_type = 'text';

        // 3. Procesar Fecha
        $date = isset($_POST['date']) ? sanitize_text_field($_POST['date']) : '';
        $time = isset($_POST['time']) ? sanitize_text_field($_POST['time']) : '';
        
        // Validar fecha válida
        $scheduled_ts = strtotime("$date $time");
        if (!$scheduled_ts) {
             wp_send_json_error(['message' => __('Invalid date or time format.', 'autowa-whatsapp')]);
             return;
        }
        
        $formatted_date = date('Y-m-d H:i:s', $scheduled_ts);

        // 4. Insertar en Base de Datos
        // Guardamos 'bulk_task' en el teléfono porque es una tarea que contiene múltiples destinatarios en el JSON
        $inserted = $wpdb->insert(
            $table_individual,
            [
                'recipients'     => $recipients_raw, 
                'phone'          => 'bulk_task',     
                'message'        => $message,
                'media_url'      => $media_url,
                'media_filename' => $media_filename,
                'message_type'   => $msg_type,
                'status'         => 'pending',
                'scheduled_at'   => $formatted_date,
                'created_at'     => current_time('mysql')
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($inserted) {
            wp_send_json_success(['message' => __('Message scheduled successfully.', 'autowa-whatsapp')]);
        } else {
            wp_send_json_error(['message' => 'Database Error: ' . $wpdb->last_error]);
        }
    }

    // ... (otras funciones intermedias) ...

    public function send_scheduled_messages() {
        global $wpdb;
        $session_name = get_option('autwa_session_name');

        // ==========================================
        // 1. PROCESAR MENSAJES INDIVIDUALES (BULK)
        // ==========================================
        $table_individual = $wpdb->prefix . 'autwa_scheduled_messages';
        
        // Obtenemos mensajes pendientes cuya hora ya pasó
        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_individual WHERE status = 'pending' AND scheduled_at <= %s", 
            current_time('mysql', 1)
        ));

        if (!empty($messages)) {
            foreach ($messages as $job) {
                // Validación básica de sesión
                if (empty($session_name)) {
                    $wpdb->update($table_individual, ['status' => 'failed', 'api_response' => 'Error: No active Session configured'], ['id' => $job->id]);
                    continue;
                }

                // Parsear destinatarios
                $recipients_data = json_decode($job->recipients, true);
                if (!is_array($recipients_data) || empty($recipients_data)) {
                    // Intento de recuperación legacy
                    if (!empty($job->phone) && $job->phone !== 'bulk_task') {
                        $recipients_data = [[
                            'id' => $job->phone,
                            'text' => 'Recovered Contact',
                            'type' => (strpos($job->phone, '@g.us') !== false) ? 'group' : 'contact'
                        ]];
                    } else {
                        $wpdb->update($table_individual, ['status' => 'failed', 'api_response' => 'Error: Invalid Recipients JSON'], ['id' => $job->id]);
                        continue;
                    }
                }

                // Limpieza de datos
                $media_url = ($job->media_url === 'undefined' || $job->media_url === 'null') ? '' : $job->media_url;
                $media_filename = ($job->media_filename === 'undefined' || $job->media_filename === 'null') ? '' : $job->media_filename;
                $msg_type = $job->message_type ?: 'text';

                // CONSTRUIR PAYLOAD PARA N8N
                // La estructura debe coincidir con lo que espera tu nodo "Split in Batches" o "Function" en n8n
                $payload = [
                    'wp_task_id'      => (int)$job->id,
                    'session'         => $session_name,
                    'recipients'      => $recipients_data, // Array de {id, text, type}
                    'message'         => $job->message,
                    'media_url'       => $media_url,
                    'media_filename'  => $media_filename,
                    'message_type'    => $msg_type,
                    'scheduled_at'    => $job->scheduled_at,
                    'source'          => 'scheduler_individual',
                    'callback_url'    => get_rest_url(null, 'autowa/v1/update-task-status')
                ];

                // Enviamos al Webhook de n8n encargado del dispatching
                $this->process_n8n_dispatch($table_individual, $job->id, $payload);
            }
        }
        
        // ==========================================
        // 2. PROCESAR LISTAS DE DIFUSIÓN (BROADCASTS)
        // ==========================================
        $table_broadcast = $wpdb->prefix . 'autwa_broadcast_schedules';
        $table_recipients = $wpdb->prefix . 'autwa_broadcast_recipients';
        
        $broadcasts = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_broadcast WHERE status = 'pending' AND scheduled_at <= %s", 
            current_time('mysql', 1)
        ));

        if (!empty($broadcasts)) {
            foreach ($broadcasts as $job) {
                if (empty($session_name)) {
                    $wpdb->update($table_broadcast, ['status' => 'failed', 'api_response' => 'Error: No active Session'], ['id' => $job->id]);
                    continue;
                }

                // Obtener destinatarios desde la tabla relacional
                $raw_recipients = $wpdb->get_results($wpdb->prepare(
                    "SELECT recipient_id as id, recipient_name as text, recipient_type as type 
                     FROM $table_recipients WHERE list_id = %d", 
                    $job->list_id
                ), ARRAY_A);

                if (empty($raw_recipients)) {
                    $wpdb->update($table_broadcast, ['status' => 'failed', 'api_response' => 'Error: Empty Broadcast List'], ['id' => $job->id]);
                    continue;
                }

                $media_url = ($job->media_url === 'undefined' || $job->media_url === 'null') ? '' : $job->media_url;
                $media_filename = ($job->media_filename === 'undefined' || $job->media_filename === 'null') ? '' : $job->media_filename;
                $msg_type = $job->message_type ?: 'text';

                // Payload Difusión
                $payload = [
                    'wp_task_id'      => (int)$job->id,
                    'session'         => $session_name,
                    'recipients'      => $raw_recipients,
                    'message'         => $job->message,
                    'media_url'       => $media_url,
                    'media_filename'  => $media_filename,
                    'message_type'    => $msg_type,
                    'scheduled_at'    => $job->scheduled_at,
                    'is_broadcast'    => true,
                    'list_id'         => $job->list_id,
                    'source'          => 'scheduler_broadcast',
                    'callback_url'    => get_rest_url(null, 'autowa/v1/update-task-status')
                ];

                $this->process_n8n_dispatch($table_broadcast, $job->id, $payload);
            }
        }
    }
    
    public function ajax_get_scheduled_messages() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); }

        global $wpdb;
        $table_name = $wpdb->prefix . 'autwa_scheduled_messages';
        
        $pending = $wpdb->get_results("SELECT * FROM $table_name WHERE status = 'pending' ORDER BY scheduled_at ASC");
        
        $ten_days_ago = (new DateTime('-10 days'))->format('Y-m-d H:i:s');
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE status IN ('sent', 'failed') AND sent_at >= %s ORDER BY sent_at DESC",
            $ten_days_ago
        ));

        wp_send_json_success(['pending' => $pending, 'history' => $history]);
    }

    public function ajax_delete_scheduled_message() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(esc_html__('You do not have permission to do this.', 'autowa-whatsapp')); }
        
        global $wpdb;
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($id > 0) {
            $table_name = $wpdb->prefix . 'autwa_scheduled_messages';
            $wpdb->delete($table_name, ['id' => $id, 'status' => 'pending']);
            wp_send_json_success(['message' => __('Dispatch canceled successfully.', 'autowa-whatsapp')]);
        } else {
            wp_send_json_error(['message' => __('Invalid dispatch ID.', 'autowa-whatsapp')]);
        }
    }
     
    

    /**
     * Helper privado para envío (Sin cambios, solo para referencia)
     */
    private function process_n8n_dispatch($table, $id, $payload) {
        global $wpdb;
        
        // Nota: Asegúrate que call_n8n_proxy apunte a la URL correcta
        // Si tu target_endpoint en n8n es "/scheduler", aquí pásalo igual.
        $response = $this->call_n8n_proxy('/scheduler', $payload);
        
        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code >= 200 && $code < 300) {
            $wpdb->update($table, ['status' => 'sent', 'sent_at' => current_time('mysql', 1), 'api_response' => 'Sent to n8n'], ['id' => $id]);
        } else {
            $err = is_wp_error($response) ? $response->get_error_message() : substr($body, 0, 255);
            $wpdb->update($table, ['status' => 'failed', 'sent_at' => current_time('mysql', 1), 'api_response' => $err], ['id' => $id]);
        }
    }
    
    public function ajax_manual_cron_trigger() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_send_json_error(['message' => __('You do not have permission.', 'autowa-whatsapp')]); }

        $this->send_scheduled_messages();
        wp_send_json_success(['message' => __('Sending task executed. Check the history on the Scheduler page to see the results.', 'autowa-whatsapp')]);
    }

    public function ajax_reschedule_cron() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_send_json_error(['message' => __('You do not have permission.', 'autowa-whatsapp')]); }

        wp_clear_scheduled_hook('autwa_send_scheduled_messages_cron');
        wp_schedule_event(time(), 'every_minute', 'autwa_send_scheduled_messages_cron');

        wp_send_json_success(['message' => __('Task rescheduled successfully! Refresh the page to see the new status.', 'autowa-whatsapp')]);
    }
    
    public function add_custom_cron_interval($schedules) {
        $schedules['every_minute'] = array(
            'interval' => 60,
            'display'  => esc_html__('Every Minute', 'autowa-whatsapp'),
        );
        return $schedules;
    }

    /* --- START: FUNCTIONS FOR BROADCAST LISTS --- */
    public function ajax_get_broadcast_lists() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }
        
        global $wpdb;
        $lists_table = $wpdb->prefix . 'autwa_broadcast_lists';
        $recipients_table = $wpdb->prefix . 'autwa_broadcast_recipients';
        
        $lists = $wpdb->get_results("SELECT l.id, l.name, COUNT(r.id) as recipient_count FROM $lists_table l LEFT JOIN $recipients_table r ON l.id = r.list_id GROUP BY l.id ORDER BY l.name ASC");

        wp_send_json_success(['lists' => $lists]);
    }

    public function ajax_create_broadcast_list() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }
        
        $list_name = isset($_POST['list_name']) ? sanitize_text_field($_POST['list_name']) : '';
        if (empty($list_name)) { wp_send_json_error(['message' => __('List name cannot be empty.', 'autowa-whatsapp')]); }

        global $wpdb;
        $table = $wpdb->prefix . 'autwa_broadcast_lists';
        $result = $wpdb->insert($table, ['name' => $list_name, 'created_at' => current_time('mysql', 1)]);

        if ($result) {
            wp_send_json_success(['message' => __('List created successfully.', 'autowa-whatsapp'), 'list_id' => $wpdb->insert_id]);
        } else {
            wp_send_json_error(['message' => __('A list with this name already exists.', 'autowa-whatsapp')]);
        }
    }

    public function ajax_delete_broadcast_list() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }
        
        $list_id = isset($_POST['list_id']) ? intval($_POST['list_id']) : 0;
        if ($list_id > 0) {
            global $wpdb;
            $table = $wpdb->prefix . 'autwa_broadcast_lists';
            $wpdb->delete($table, ['id' => $list_id]);
            wp_send_json_success(['message' => __('List deleted successfully.', 'autowa-whatsapp')]);
        } else {
            wp_send_json_error(['message' => __('Invalid list ID.', 'autowa-whatsapp')]);
        }
    }

    public function ajax_get_list_recipients() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }

        $list_id = isset($_POST['list_id']) ? intval($_POST['list_id']) : 0;
        if ($list_id > 0) {
            global $wpdb;
            $table = $wpdb->prefix . 'autwa_broadcast_recipients';
            $recipients = $wpdb->get_results($wpdb->prepare("SELECT recipient_id, recipient_name, recipient_type FROM $table WHERE list_id = %d", $list_id));
            wp_send_json_success(['recipients' => $recipients]);
        } else {
            wp_send_json_error(['message' => __('Invalid list ID.', 'autowa-whatsapp')]);
        }
    }

    public function ajax_update_list_recipients() {
    check_ajax_referer('autwa_nonce', 'nonce');
    // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
    if (!current_user_can('edit_posts')) { 
        wp_send_json_error(['message' => __('Permission denied.', 'autowa-whatsapp')]); 
        return;
    }

    $list_id = isset($_POST['list_id']) ? intval($_POST['list_id']) : 0;
    $recipients = isset($_POST['recipients']) ? json_decode(stripslashes($_POST['recipients']), true) : [];

    if ($list_id <= 0) { 
        wp_send_json_error(['message' => __('Invalid list ID.', 'autowa-whatsapp')]); 
        return; 
    }

    global $wpdb;
    $table = $wpdb->prefix . 'autwa_broadcast_recipients';
    
    $wpdb->suppress_errors();
    $wpdb->query('START TRANSACTION');
    
    try {
        $delete_result = $wpdb->delete($table, ['list_id' => $list_id]);
        
        if ($delete_result === false) {
            throw new Exception($wpdb->last_error);
        }
        
        if (!empty($recipients)) {
            foreach ($recipients as $recipient) {
                if (empty($recipient['id']) || empty($recipient['type'])) {
                    continue;
                }
                
                $insert_result = $wpdb->insert($table, [
                    'list_id' => $list_id,
                    'recipient_id' => sanitize_text_field($recipient['id']),
                    'recipient_name' => sanitize_text_field($recipient['text']),
                    'recipient_type' => sanitize_text_field($recipient['type'])
                ]);
                
                if ($insert_result === false) {
                    if (strpos($wpdb->last_error, 'Duplicate entry') !== false) {
                        continue;
                    } else {
                        throw new Exception($wpdb->last_error);
                    }
                }
            }
        }
        
        $wpdb->query('COMMIT');
        $wpdb->show_errors();
        wp_send_json_success(['message' => __('Recipient list updated successfully.', 'autowa-whatsapp')]);
        
    } catch (Exception $e) {
        $wpdb->query('ROLLBACK');
        $wpdb->show_errors();
        error_log('AutoWA Error updating recipients: ' . $e->getMessage());
        wp_send_json_error(['message' => __('Error updating recipient list. Please try again.', 'autowa-whatsapp')]);
    }
}
    
    public function ajax_get_broadcast_schedules() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }

        global $wpdb;
        $schedules_table = $wpdb->prefix . 'autwa_broadcast_schedules';
        $lists_table = $wpdb->prefix . 'autwa_broadcast_lists';
        
        $pending = $wpdb->get_results("SELECT s.*, l.name as list_name FROM $schedules_table s LEFT JOIN $lists_table l ON s.list_id = l.id WHERE s.status = 'pending' ORDER BY s.scheduled_at ASC");
        
        $ten_days_ago = (new DateTime('-10 days'))->format('Y-m-d H:i:s');
        $history = $wpdb->get_results($wpdb->prepare("SELECT s.*, l.name as list_name FROM $schedules_table s LEFT JOIN $lists_table l ON s.list_id = l.id WHERE s.status IN ('sent', 'failed') AND s.sent_at >= %s ORDER BY s.sent_at DESC", $ten_days_ago));

        wp_send_json_success(['pending' => $pending, 'history' => $history]);
    }
    
    public function ajax_delete_broadcast_schedule() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) { wp_die(__('Permission denied.', 'autowa-whatsapp')); }
        
        global $wpdb;
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($id > 0) {
            $table_name = $wpdb->prefix . 'autwa_broadcast_schedules';
            $wpdb->delete($table_name, ['id' => $id, 'status' => 'pending']);
            wp_send_json_success(['message' => __('Broadcast canceled successfully.', 'autowa-whatsapp')]);
        } else {
            wp_send_json_error(['message' => __('Invalid broadcast ID.', 'autowa-whatsapp')]);
        }
    }
    
    /* --- END: FUNCTIONS FOR BROADCAST LISTS --- */
    /* --- FUNCTIONS FOR HISTORY CLEANUP --- */
    public function ajax_clear_scheduler_history() {
        check_ajax_referer('autwa_nonce', 'nonce');
        // <-- KEY CHANGE: Changed from 'manage_options' to 'edit_posts'.
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Permission denied.', 'autowa-whatsapp')]);
        }

        global $wpdb;
        $table_individual = $wpdb->prefix . 'autwa_scheduled_messages';
        $table_broadcast = $wpdb->prefix . 'autwa_broadcast_schedules';

        $wpdb->query("DELETE FROM $table_individual WHERE status IN ('sent', 'failed')");
        $wpdb->query("DELETE FROM $table_broadcast WHERE status IN ('sent', 'failed')");

        if ($wpdb->last_error) {
            wp_send_json_error(['message' => sprintf(__('Database error: %s', 'autowa-whatsapp'), $wpdb->last_error)]);
        } else {
            wp_send_json_success(['message' => __('Sending history has been cleared successfully.', 'autowa-whatsapp')]);
        }
    }
    /* --- END HISTORY CLEANUP --- */
    
    /**
 * Cazador de errores fatales.
 * Se ejecuta al final de cada script para capturar errores que detienen la ejecución.
 */
public function autwa_shutdown_error_handler() {
    $error = error_get_last();
    // Verificamos si hubo un error y si fue un error fatal
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
        // Limpiamos el buffer de salida para evitar respuestas corruptas
        ob_get_clean();
        // Formateamos el mensaje de error para que sea legible
        $error_message = "Tipo: " . $error['type'] . "\n";
        $error_message .= "Mensaje: " . $error['message'] . "\n";
        $error_message .= "Archivo: " . $error['file'] . "\n";
        $error_message .= "Línea: " . $error['line'];

        // Guardamos el error en un "post-it" temporal de WordPress (transient)
        // que expira en 60 segundos.
        set_transient('autwa_last_fatal_error', $error_message, 60);
    }
}
    
 
    /**
     Maneja activar, desactivar Y verificar la licencia de EDD.
    **/
public function ajax_manage_license() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to do this.', 'autowa-whatsapp')]);
    }

    // Para la acción 'check', la clave viene de las opciones guardadas. Para otras, del POST.
    $action_type = isset($_POST['license_action']) ? sanitize_key($_POST['license_action']) : '';
    $license_key = ($action_type === 'check') 
                    ? get_option('autwa_edd_license_key', '')
                    : (isset($_POST['license_key']) ? sanitize_text_field(trim($_POST['license_key'])) : '');

    if (empty($license_key) || empty($action_type)) {
        wp_send_json_error(['message' => __('Missing license key or action.', 'autowa-whatsapp')]);
    }

    // Determina la acción correcta para la API de EDD
    $edd_api_action = ($action_type === 'check') ? 'check_license' : $action_type . '_license';

    $store_url = 'https://landing.autowhats.com.mx/';
    $api_params = [
        'edd_action' => $edd_api_action,
        'license'    => $license_key,
        'item_name'  => 'AutoWhats',
        'url'        => home_url()
    ];

    $response = wp_remote_post($store_url, ['body' => $api_params, 'timeout' => 15]);

    if (is_wp_error($response)) {
        wp_send_json_error(['message' => $response->get_error_message()]);
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);

    if (empty($body) || !isset($body['success'])) {
        wp_send_json_error(['message' => __('Empty or invalid response from the license server.', 'autowa-whatsapp')]);
    }

    // Si la acción fue exitosa, devolvemos la respuesta completa de EDD
    if ($body['success'] === true) {
        wp_send_json_success($body);
    } else {
        $error_message = isset($body['error']) ? $body['error'] : 'unknown_error';
        wp_send_json_error(['message' => sprintf(__('License error: %s', 'autowa-whatsapp'), $error_message), 'license_data' => $body]);
    }
}

   /**
 * Maneja la eliminación de una sesión a través del proxy n8n.
 */
public function ajax_delete_session() {
    check_ajax_referer('autwa_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('You do not have permission to do this.', 'autowa-whatsapp')]);
    }

    $session_name = get_option('autwa_session_name', 'default');
    if (empty($session_name)) {
        wp_send_json_error(['message' => __('Session name not configured.', 'autowa-whatsapp')]);
    }

    // El endpoint es el mismo que para obtener el estado, pero usaremos el método DELETE.
    $target_endpoint = '/sessions/' . $session_name;

    $response = $this->call_n8n_proxy($target_endpoint, [], 'DELETE');

    if (is_wp_error($response)) {
        wp_send_json_error(['message' => $response->get_error_message()]);
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    // WAHA a menudo devuelve 200 OK con un JSON de éxito en la eliminación.
    if ($response_code === 200 && isset($body['success']) && $body['success'] === true) {
        wp_send_json_success($body);
    } else {
        wp_send_json_error($body);
    }
}

}
new AutoWAWhatsAppPlugin();