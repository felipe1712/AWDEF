<?php
/**
 * Notificaciones que n8n envía a WordPress (Webhooks).
 * Maneja tanto estados de sesión como mensajes entrantes.
 */

if (!defined('ABSPATH')) {
    exit; // Salir si se accede directamente.
}

add_action('rest_api_init', function () {
    // 1. Endpoint para mensajes entrantes (El que usa n8n)
    register_rest_route('autowa/v1', '/incoming-message', array(
        'methods' => 'POST',
        'callback' => 'autowa_handle_incoming_message_webhook',
        'permission_callback' => '__return_true'
    ));

    // 2. Endpoint para actualizaciones de estado (Legacy/QR)
    register_rest_route('autowa/v1', '/status-update', array(
        'methods' => 'POST',
        'callback' => 'autowa_handle_status_webhook',
        'permission_callback' => '__return_true'
    ));
    function autowa_handle_task_status_update(WP_REST_Request $request) {
    $params = $request->get_json_params();
    global $wpdb;
    
    $status = sanitize_text_field($params['status']); // 'sent' o 'failed'
    $task_id = intval($params['wp_task_id']);
    
    $wpdb->update(
        $wpdb->prefix . 'autwa_scheduled_messages',
        ['status' => $status, 'sent_at' => current_time('mysql', 1)],
        ['id' => $task_id]
    );

    return new WP_REST_Response(['success' => true], 200);
}
    
});

// Registrar la acción AJAX para el polling rápido desde JS
add_action('wp_ajax_autwa_get_recent_buffer', 'autwa_ajax_get_recent_buffer');

/**
 * Handler específico para el nodo WP -> Message de n8n

 */
function autowa_handle_incoming_message_webhook(WP_REST_Request $request) {
    $params = $request->get_json_params();

    // Guardamos lo que llega de n8n en el archivo de texto para verlo en Admin > RAW Debug
    // $log_file = plugin_dir_path(__FILE__) . 'autowa-raw-push-log.txt';
    //  $timestamp = current_time('mysql');
    // $log_content = "[$timestamp] [INCOMING WEBHOOK]\n" . 
    //              json_encode($params, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . 
    //               "\n--------------------------------------------------\n";
                   
    // Escribimos (FILE_APPEND para no borrar lo anterior)
    //   @file_put_contents($log_file, $log_content, FILE_APPEND | LOCK_EX);


    if (empty($params)) {
        return new WP_REST_Response(['success' => false, 'message' => 'Empty body'], 400);
    }

    return autowa_process_incoming_message($params);
}

/**
 * Handler para estados (QR, Session status)
 */
function autowa_handle_status_webhook(WP_REST_Request $request) {
    $params = $request->get_json_params();
    return autowa_process_session_status($params);
}


function autowa_process_incoming_message($data) {
    // Normalización básica
    $msg = isset($data['payload']) ? $data['payload'] : $data;
    if (isset($msg['payload'])) { $msg = $msg['payload']; }

    if (!isset($msg['from']) && !isset($msg['body'])) {
        return new WP_REST_Response(['success' => false, 'message' => 'Invalid message format'], 400);
    }

    if (!isset($msg['id']) || empty($msg['id'])) {
        $msg['id'] = 'n8n_' . md5(($msg['from'] ?? '') . ($msg['timestamp'] ?? time()) . ($msg['body'] ?? ''));
    }
    if (!isset($msg['timestamp'])) { $msg['timestamp'] = time(); }
    
    // Normalizar hasMedia
    if (isset($msg['hasMedia'])) {
         if ($msg['hasMedia'] === 'false') $msg['hasMedia'] = false;
         if ($msg['hasMedia'] === 'true') $msg['hasMedia'] = true;
    }

    // Identificar sesión
    $session_name = isset($data['session']) ? $data['session'] : 'default';

    // Buffer Key
    $buffer_key = 'autwa_msg_buffer_' . $session_name;
    $buffer = get_transient($buffer_key);
    
    if (!is_array($buffer)) { $buffer = []; }

    $msg['_received_at'] = microtime(true);
    array_unshift($buffer, $msg);

    if (count($buffer) > 50) { $buffer = array_slice($buffer, 0, 50); }

    $saved = set_transient($buffer_key, $buffer, 1 * HOUR_IN_SECONDS);

    // --- LOG DE GUARDADO ---
    //$log_file = plugin_dir_path(__FILE__) . 'autowa-raw-push-log.txt';
    //$log_msg = "[BUFFER SAVE] Session: $session_name | Key: $buffer_key | Saved: " . ($saved ? 'YES' : 'NO') . " | Msg ID: {$msg['id']}\n";
    //@file_put_contents($log_file, $log_msg, FILE_APPEND | LOCK_EX);
    // -----------------------

    return new WP_REST_Response([
        'success' => true, 
        'message' => 'Message buffered successfully', 
        'generated_id' => $msg['id']
    ], 200);
}

 /**
 * AJAX: Polling ligero para el Frontend
 */
function autwa_ajax_get_recent_buffer() {
    // 1. Obtener nombre de sesión (prioridad al POST, luego opción)
    $session_name = get_option('autwa_session_name', 'default');
    if(isset($_POST['session']) && !empty($_POST['session']) && $_POST['session'] !== 'undefined') {
        $session_name = sanitize_text_field($_POST['session']);
    }

    $buffer_key = 'autwa_msg_buffer_' . $session_name;
    $messages = get_transient($buffer_key);

    if (!$messages || !is_array($messages)) {
        wp_send_json_success(['messages' => []]);
        return;
    }

    // 2. Obtener Chat ID limpio
    $chat_id_raw = isset($_POST['chat_id']) ? sanitize_text_field($_POST['chat_id']) : null;
    $chat_id_clean = $chat_id_raw ? str_replace('@c.us', '', $chat_id_raw) : null;
    
    $filtered = [];
    if ($chat_id_clean) {
        foreach ($messages as $msg) {
            // Normalizar remitente y destinatario del mensaje en el buffer
            $msg_from = isset($msg['from']) ? str_replace('@c.us', '', $msg['from']) : '';
            $msg_to   = isset($msg['to'])   ? str_replace('@c.us', '', $msg['to'])   : '';
            
            // Comprobación robusta: ¿El mensaje pertenece a este chat?
            // A) Es un mensaje entrante DE este chat
            // B) Es un mensaje saliente HACIA este chat
            if (strpos($msg_from, $chat_id_clean) !== false || strpos($msg_to, $chat_id_clean) !== false) {
                // IMPORTANTE: Asegurar que el timestamp sea numérico para que el JS lo ordene bien
                if (isset($msg['timestamp'])) {
                    $msg['timestamp'] = (int)$msg['timestamp'];
                }
                $filtered[] = $msg;
            }
        }
    } else {
        // Si no hay chat_id, no devolvemos nada para no saturar, o devolvemos todo si es debug
        $filtered = []; 
    }

    // Re-indexar array para JSON
    wp_send_json_success(['messages' => array_values($filtered)]);
}

function autowa_process_session_status($params) {
    $session_name_param = isset($params['session']) ? $params['session'] : 'default';
    $configured_session = get_option('autwa_session_name', 'default');
    $session_name = ($session_name_param && $session_name_param !== 'default') ? $session_name_param : $configured_session;

    $transient_key = 'autwa_status_' . $session_name;

    $data_to_store = [
        'status' => sanitize_text_field($params['status'] ?? 'UNKNOWN'),
        'message' => sanitize_text_field($params['message'] ?? 'Update received'),
        'qr_image' => isset($params['qr_image']) ? $params['qr_image'] : null,
        'timestamp' => time()
    ];
    
    set_transient($transient_key, $data_to_store, 1 * HOUR_IN_SECONDS); 

    return new WP_REST_Response(['success' => true, 'message' => 'Status updated successfully.'], 200);
}

/*
 * Función Legacy para estados
 */
function ajax_get_session_update() {
    check_ajax_referer('autwa_nonce', 'nonce');
    $session_name = get_option('autwa_session_name', 'default');
    $transient_key = 'autwa_status_' . $session_name;
    $status_data = get_transient($transient_key);

    if ($status_data) {
        wp_send_json_success($status_data);
    } else {
        wp_send_json_error(['message' => 'No update found']);
    }
}
add_action('wp_ajax_autwa_get_session_update', 'ajax_get_session_update');