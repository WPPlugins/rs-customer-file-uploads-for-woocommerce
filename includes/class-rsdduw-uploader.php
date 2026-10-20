<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Uploader {

    public static function init() {
        add_action('wp_ajax_rsdduw_upload_file', array(__CLASS__, 'handle_upload'));
        add_action('wp_ajax_nopriv_rsdduw_upload_file', array(__CLASS__, 'handle_upload'));
        add_action('wp_ajax_rsdduw_delete_temp_file', array(__CLASS__, 'handle_delete_temp'));
        add_action('wp_ajax_nopriv_rsdduw_delete_temp_file', array(__CLASS__, 'handle_delete_temp'));
        add_action('rsdduw_daily_temp_cleanup', array(__CLASS__, 'clean_orphaned_temp_files'));
    }

    public static function handle_upload() {
        check_ajax_referer('rsdduw_frontend_nonce', 'nonce');
        self::rate_limit();

        $product_id = isset($_POST['product_id']) && is_scalar($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        if (!$product_id) {
            self::error(__('Invalid product specified.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $session_id = self::post_string('upload_session_id');
        $session_token = self::post_string('upload_session_token');
        $session = RSDDUW_Security::get_upload_session($session_id, $session_token);

        // Auto-recover if session is missing, expired, or served from a page-cached static HTML
        if (!$session || (int) $session['product_id'] !== $product_id) {
            $new_session = RSDDUW_Security::create_upload_session($product_id);
            $session_id = $new_session['id'];
            $session_token = $new_session['token'];
            $session = RSDDUW_Security::get_upload_session($session_id, $session_token);
        }

        $variation_id = isset($_POST['variation_id']) && is_scalar($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $options = RSDDUW_WooCommerce::get_effective_product_options($product_id, $variation_id);
        if (empty($options['is_enabled_for_product'])) {
            self::error(__('File uploads are not enabled for this product.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $allowed_exts = array_map('trim', explode(',', strtolower($options['allowed_extensions'])));
        $max_bytes = max(1, absint($options['max_file_size_mb'])) * 1024 * 1024;
        $max_files = $options['enable_multi_file'] === 'yes' ? max(1, absint($options['max_files'])) : 1;
        $file_count = !empty($session['files']) && is_array($session['files']) ? count($session['files']) : 0;

        if ($file_count >= $max_files && empty($_POST['file_id'])) {
            /* translators: %d: maximum number of files */
            self::error(sprintf(__('You can upload a maximum of %d file(s).', 'rs-customer-file-uploads-for-woocommerce'), $max_files));
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $uploaded_file = !empty($_FILES['file']) ? $_FILES['file'] : (!empty($_FILES['chunk']) ? $_FILES['chunk'] : array());
        if (!is_array($uploaded_file) || !isset($uploaded_file['tmp_name'], $uploaded_file['error'], $uploaded_file['size']) || !is_string($uploaded_file['tmp_name']) || empty($uploaded_file['tmp_name']) || $uploaded_file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($uploaded_file['tmp_name'])) {
            self::error(__('No valid file was uploaded.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $is_chunked = self::post_string('is_chunked') === '1';
        $chunk_index = is_scalar(isset($_POST['chunk_index']) ? $_POST['chunk_index'] : null) ? absint($_POST['chunk_index']) : 0;
        $total_chunks = is_scalar(isset($_POST['total_chunks']) ? $_POST['total_chunks'] : null) ? absint($_POST['total_chunks']) : 1;
        $client_file_name = self::post_string('file_name');
        $file_id = self::post_string('file_id');

        if ($is_chunked && $options['enable_chunking'] !== 'yes') {
            self::error(__('Chunked uploads are disabled for this store.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        if (!$is_chunked && (int) $uploaded_file['size'] > $max_bytes) {
            /* translators: %d: maximum file size in megabytes */
            self::error(sprintf(__('File size exceeds the limit of %d MB.', 'rs-customer-file-uploads-for-woocommerce'), $options['max_file_size_mb']));
        }

        if ($is_chunked && ($total_chunks < 1 || $total_chunks > 2048 || $chunk_index >= $total_chunks)) {
            self::error(__('Invalid upload chunk.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        if ($is_chunked) {
            $result = self::handle_chunk($uploaded_file, $session, $session_id, $product_id, $options, $allowed_exts, $max_bytes, $max_files, $file_id, $client_file_name, $chunk_index, $total_chunks);
            $result['session_id'] = $session_id;
            $result['session_token'] = $session_token;
            if ($result['status'] === 'chunk_received') {
                wp_send_json_success($result);
            }
            $file_data = $result;
        } else {
            $original_name = $client_file_name !== '' ? $client_file_name : sanitize_text_field($uploaded_file['name']);
            $clean_name = RSDDUW_Security::sanitize_file_name($original_name);
            $ext = strtolower(pathinfo($clean_name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_exts, true)) {
                /* translators: %s: file extension */
                self::error(sprintf(__('File type .%s is not allowed.', 'rs-customer-file-uploads-for-woocommerce'), $ext));
            }

            if (!function_exists('wp_handle_upload')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $file_id = 'rsdduw_' . self::random_hex(16);
            $temp_filename = $file_id . '_' . $clean_name;
            $temp_dir = RSDDUW_Security::get_temp_dir();
            RSDDUW_Security::init_directories();

            $upload_overrides = array(
                'test_form' => false,
                'test_type' => false,
                'unique_filename_callback' => function( $dir, $name, $ext ) use ( $temp_filename ) {
                    return $temp_filename;
                },
            );

            $temp_dir_filter = function( $dirs ) use ( $temp_dir ) {
                $dirs['path']    = untrailingslashit($temp_dir);
                $dirs['basedir'] = untrailingslashit($temp_dir);
                $dirs['subdir']  = '';
                return $dirs;
            };

            add_filter('upload_dir', $temp_dir_filter);
            $file_array = array(
                'name'     => $temp_filename,
                'type'     => !empty($uploaded_file['type']) ? $uploaded_file['type'] : 'application/octet-stream',
                'tmp_name' => $uploaded_file['tmp_name'],
                'error'    => $uploaded_file['error'],
                'size'     => $uploaded_file['size'],
            );
            $upload_result = wp_handle_upload($file_array, $upload_overrides);
            remove_filter('upload_dir', $temp_dir_filter);

            if (!empty($upload_result['error']) || empty($upload_result['file'])) {
                self::error(!empty($upload_result['error']) ? $upload_result['error'] : __('Could not save the uploaded file.', 'rs-customer-file-uploads-for-woocommerce'));
            }

            $target_path = $upload_result['file'];
            $temp_filename = basename($target_path);

            if (!RSDDUW_Security::validate_file_mime($target_path, $allowed_exts) || filesize($target_path) > $max_bytes) {
                wp_delete_file($target_path);
                self::error(__('Security verification failed: invalid file format, corrupted header, or oversized file.', 'rs-customer-file-uploads-for-woocommerce'));
            }

            RSDDUW_Security::strip_exif_metadata($target_path);

            $session['files'][$file_id] = array(
                'status'        => 'complete',
                'temp_filename' => $temp_filename,
                'original_name' => $original_name,
                'size'          => filesize($target_path),
                'ext'           => $ext
            );
            RSDDUW_Security::save_upload_session($session_id, $session);
            $file_data = self::format_file_data($session['files'][$file_id], $file_id);
            $file_data['session_id'] = $session_id;
            $file_data['session_token'] = $session_token;
        }

        do_action('rsdduw_file_uploaded', $file_data, $session_id, $product_id);

        wp_send_json_success($file_data);
    }

    private static function handle_chunk($uploaded_file, $session, $session_id, $product_id, $options, $allowed_exts, $max_bytes, $max_files, $file_id, $client_file_name, $chunk_index, $total_chunks) {
        $chunk_limit = max(1, absint($options['chunk_size_mb'])) * 1024 * 1024;
        if ((int) $uploaded_file['size'] > $chunk_limit) {
            self::error(__('Upload chunk exceeds the configured chunk size.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        if ($file_id === '') {
            if ($chunk_index !== 0 || count($session['files']) >= $max_files) {
                self::error(__('Invalid upload sequence.', 'rs-customer-file-uploads-for-woocommerce'));
            }

            $original_name = $client_file_name !== '' ? $client_file_name : sanitize_text_field($uploaded_file['name']);
            $clean_name = RSDDUW_Security::sanitize_file_name($original_name);
            $ext = strtolower(pathinfo($clean_name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_exts, true)) {
                /* translators: %s: file extension */
                self::error(sprintf(__('File type .%s is not allowed.', 'rs-customer-file-uploads-for-woocommerce'), $ext));
            }

            $file_id = 'rsdduw_' . self::random_hex(16);
            $session['files'][$file_id] = array(
                'status'        => 'in_progress',
                'temp_filename' => $file_id . '_' . $clean_name,
                'original_name' => $original_name,
                'ext'           => $ext,
                'next_chunk'    => 0,
                'total_chunks'  => $total_chunks,
                'size'          => 0
            );
        }

        if (!preg_match('/^(?:rs)?dduw_[a-f0-9]{32}$/', $file_id) || empty($session['files'][$file_id])) {
            self::error(__('Invalid upload sequence.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $record =& $session['files'][$file_id];
        if ($record['status'] !== 'in_progress' || (int) $record['next_chunk'] !== $chunk_index || (int) $record['total_chunks'] !== $total_chunks) {
            self::error(__('Invalid or duplicate upload chunk.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $new_size = (int) $record['size'] + (int) $uploaded_file['size'];
        if ($new_size > $max_bytes) {
            self::discard_file($record['temp_filename']);
            unset($session['files'][$file_id]);
            RSDDUW_Security::save_upload_session($session_id, $session);
            /* translators: %d: maximum file size in megabytes */
            self::error(sprintf(__('File size exceeds the limit of %d MB.', 'rs-customer-file-uploads-for-woocommerce'), $options['max_file_size_mb']));
        }

        RSDDUW_Security::init_directories();
        $target_path = RSDDUW_Security::get_temp_dir() . $record['temp_filename'];
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $out = @fopen($target_path, $chunk_index === 0 ? 'wb' : 'ab');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $in = @fopen($uploaded_file['tmp_name'], 'rb');
        if (!$out || !$in) {
            if (is_resource($out)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                fclose($out);
            }
            if (is_resource($in)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                fclose($in);
            }
            self::error(__('Could not save the upload chunk.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $written = 0;
        while (!feof($in)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
            $buffer = fread($in, 8192);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            if ($buffer === false || ($buffer !== '' && fwrite($out, $buffer) !== strlen($buffer))) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                fclose($in);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                fclose($out);
                self::discard_file($record['temp_filename']);
                self::error(__('Could not save the upload chunk.', 'rs-customer-file-uploads-for-woocommerce'));
            }
            $written += strlen($buffer);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($in);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($out);

        if ($written !== (int) $uploaded_file['size']) {
            self::discard_file($record['temp_filename']);
            self::error(__('The uploaded chunk was incomplete.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $record['size'] = $new_size;
        $record['next_chunk']++;
        if ($chunk_index + 1 < $total_chunks) {
            RSDDUW_Security::save_upload_session($session_id, $session);
            return array('status' => 'chunk_received', 'file_id' => $file_id, 'chunk_index' => $chunk_index, 'total_chunks' => $total_chunks);
        }

        $record['status'] = 'complete';
        if ($record['size'] <= 0 || !RSDDUW_Security::validate_file_mime($target_path, $allowed_exts) || filesize($target_path) > $max_bytes) {
            self::discard_file($record['temp_filename']);
            unset($session['files'][$file_id]);
            RSDDUW_Security::save_upload_session($session_id, $session);
            self::error(__('Security verification failed: invalid file format, corrupted header, or oversized file.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        RSDDUW_Security::strip_exif_metadata($target_path);

        RSDDUW_Security::save_upload_session($session_id, $session);
        return self::format_file_data($record, $file_id);
    }

    private static function format_file_data($record, $file_id) {
        $is_image = in_array($record['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp'), true);
        return array(
            'status'         => 'complete',
            'file_id'        => $file_id,
            'temp_filename'  => $record['temp_filename'],
            'original_name'  => $record['original_name'],
            'file_url'       => RSDDUW_Security::get_secure_download_url('temp/' . $record['temp_filename'], defined('RSDDUW_TEMP_TTL') ? RSDDUW_TEMP_TTL : (7 * DAY_IN_SECONDS)),
            'is_image'       => $is_image,
            'size_formatted' => size_format($record['size'])
        );
    }

    public static function handle_delete_temp() {
        check_ajax_referer('rsdduw_frontend_nonce', 'nonce');
        $session_id = self::post_string('upload_session_id');
        $session_token = self::post_string('upload_session_token');
        $temp_filename = self::post_string('temp_filename');
        $session = RSDDUW_Security::get_upload_session($session_id, $session_token);

        if (!$session || !preg_match('/^(?:rs)?dduw_[a-f0-9]{32}_[a-z0-9_-]+\.[a-z0-9]+$/i', basename($temp_filename))) {
            wp_send_json_error(array('message' => __('Invalid upload session.', 'rs-customer-file-uploads-for-woocommerce')), 403);
        }

        foreach ($session['files'] as $file_id => $record) {
            if (!empty($record['temp_filename']) && hash_equals($record['temp_filename'], basename($temp_filename))) {
                self::discard_file($record['temp_filename']);
                unset($session['files'][$file_id]);
                RSDDUW_Security::save_upload_session($session_id, $session);
                break;
            }
        }
        wp_send_json_success();
    }

    public static function clean_orphaned_temp_files() {
        $temp_dir = RSDDUW_Security::get_temp_dir();
        if (!is_dir($temp_dir)) {
            return;
        }

        $limit = defined('RSDDUW_TEMP_TTL') ? RSDDUW_TEMP_TTL : (7 * DAY_IN_SECONDS);
        $files = glob($temp_dir . '*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file) && !in_array(basename($file), array('index.php', '.htaccess', 'web.config'), true) && time() - filemtime($file) > $limit) {
                    wp_delete_file($file);
                }
            }
        }
    }

    private static function discard_file($temp_filename) {
        if (preg_match('/^(?:rs)?dduw_[a-f0-9]{32}_[a-z0-9_-]+\.[a-z0-9]+$/i', basename($temp_filename))) {
            $path = RSDDUW_Security::get_temp_dir() . basename($temp_filename);
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }
    }

    private static function rate_limit() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if (!rest_is_ip_address($ip)) {
            $ip = '127.0.0.1';
        }
        $key = 'rsdduw_rate_' . md5($ip);
        $count = get_transient($key);
        if ($count !== false && (int) $count >= 240) {
            self::error(__('Too many upload requests. Please wait a moment and try again.', 'rs-customer-file-uploads-for-woocommerce'));
        }
        set_transient($key, ((int) $count) + 1, MINUTE_IN_SECONDS);
    }

    private static function random_hex($bytes) {
        return function_exists('random_bytes') ? bin2hex(random_bytes($bytes)) : md5(uniqid((string) wp_rand(), true));
    }

    private static function error($message) {
        wp_send_json_error(array('message' => $message), 400);
    }

    private static function post_string($key) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : '';
    }
}
