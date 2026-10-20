<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Security {

    /**
     * Returns the absolute base directory where customer files are securely stored.
     *
     * To protect files on all web server architectures (including Nginx, which does not
     * process .htaccess or web.config), files are stored outside the publicly accessible
     * web root whenever supported by server permissions. On restricted environments (e.g.
     * strict open_basedir), a cryptographically randomized, unguessable private folder is used.
     *
     * @return string Trailing-slashed absolute directory path.
     */
    public static function get_upload_dir() {
        static $resolved_dir = null;
        if ($resolved_dir !== null) {
            return $resolved_dir;
        }

        // 1. Explicit constant override: RSDDUW_STORAGE_DIR
        if (defined('RSDDUW_STORAGE_DIR') && !empty(RSDDUW_STORAGE_DIR) && is_string(RSDDUW_STORAGE_DIR)) {
            $resolved_dir = trailingslashit(wp_normalize_path(RSDDUW_STORAGE_DIR));
            return $resolved_dir;
        }

        // 2. Filter override: rsdduw_storage_dir
        $filtered = apply_filters('rsdduw_storage_dir', null);
        if (!empty($filtered) && is_string($filtered)) {
            $resolved_dir = trailingslashit(wp_normalize_path($filtered));
            return $resolved_dir;
        }

        // 3. User-configured custom storage path from settings
        $configured = get_option('rsdduw_custom_storage_dir', '');
        if (!empty($configured) && is_string($configured)) {
            $custom_path = trailingslashit(wp_normalize_path($configured));
            if (self::can_write_dir($custom_path)) {
                $resolved_dir = $custom_path;
                return $resolved_dir;
            }
        }

        // 4. Default: Stored outside the publicly accessible web root
        $outside_dir = self::get_outside_webroot_dir();
        if ($outside_dir !== false && self::can_write_dir($outside_dir)) {
            $resolved_dir = $outside_dir;
            return $resolved_dir;
        }

        // 5. Fallback for restricted shared hosting: unguessable salted private directory
        $resolved_dir = self::get_fallback_private_dir();
        return $resolved_dir;
    }

    /**
     * Determines the default secure storage directory located outside the web root.
     *
     * @return string|false
     */
    public static function get_outside_webroot_dir() {
        $web_root = realpath(ABSPATH);
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $doc_root = realpath($_SERVER['DOCUMENT_ROOT']);
            if ($doc_root && is_dir($doc_root)) {
                $web_root = $doc_root;
            }
        }

        if (!$web_root || !is_dir($web_root)) {
            return false;
        }

        $parent = dirname(untrailingslashit($web_root));
        if (!$parent || !is_dir($parent)) {
            return false;
        }

        return trailingslashit(wp_normalize_path($parent)) . 'rsdduw-private-uploads/';
    }

    /**
     * Fallback unguessable private directory within wp-content/uploads.
     *
     * @return string
     */
    public static function get_fallback_private_dir() {
        $upload = wp_upload_dir();
        $basedir = trailingslashit(wp_normalize_path($upload['basedir']));

        $secret = get_option('rsdduw_private_salt');
        if (empty($secret) || strlen($secret) < 32) {
            $secret = wp_generate_password(48, false, false);
            update_option('rsdduw_private_salt', $secret, true);
        }

        return $basedir . 'rsdduw-private-' . $secret . '/';
    }

    /**
     * Checks if a directory exists or can be created, and is writable.
     *
     * @param string $dir Absolute directory path.
     * @return bool
     */
    public static function can_write_dir($dir) {
        if (!file_exists($dir)) {
            $created = @wp_mkdir_p($dir);
            if (!$created) {
                return false;
            }
        }

        if (!is_dir($dir)) {
            return false;
        }

        $test_file = trailingslashit($dir) . '.write_test_' . wp_generate_password(8, false, false);
        $written = @file_put_contents($test_file, 'ok');
        if ($written !== false) {
            @unlink($test_file);
            return true;
        }

        return false;
    }

    /**
     * Checks whether the current storage directory is located outside the web root.
     *
     * @return bool
     */
    public static function is_storage_outside_webroot() {
        $dir = realpath(self::get_upload_dir());
        if ($dir === false) {
            return false;
        }
        $dir = trailingslashit(wp_normalize_path($dir));

        $web_root = realpath(ABSPATH);
        if ($web_root !== false) {
            $web_root = trailingslashit(wp_normalize_path($web_root));
            if (strpos($dir, $web_root) === 0) {
                return false;
            }
        }

        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $doc_root = realpath($_SERVER['DOCUMENT_ROOT']);
            if ($doc_root !== false) {
                $doc_root = trailingslashit(wp_normalize_path($doc_root));
                if (strpos($dir, $doc_root) === 0) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Deprecated. Customer files are private and never exposed via direct URLs.
     * All downloads must go through self::get_secure_download_url().
     *
     * @return string Empty string to prevent direct static URL construction.
     */
    public static function get_upload_url() {
        return '';
    }

    public static function get_temp_dir() {
        return self::get_upload_dir() . 'temp/';
    }

    public static function get_orders_dir() {
        return self::get_upload_dir() . 'orders/';
    }

    public static function safe_extensions() {
        return array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'psd', 'ai', 'eps', 'stl', 'obj', 'mp4', 'wav', 'zip');
    }

    public static function normalize_allowed_extensions($extensions) {
        $extensions = is_array($extensions) ? $extensions : explode(',', (string) $extensions);
        $safe = array();

        foreach ($extensions as $extension) {
            $extension = strtolower(trim((string) $extension));
            $extension = ltrim($extension, '.');
            if ($extension !== '' && preg_match('/^[a-z0-9]+$/', $extension) && in_array($extension, self::safe_extensions(), true)) {
                $safe[] = $extension;
            }
        }

        $safe = array_values(array_unique($safe));
        return !empty($safe) ? implode(', ', $safe) : 'jpg, jpeg, png, pdf';
    }

    /**
     * Creates a signed URL. The upload directory itself is denied by the web
     * server rules, so every file must pass through this handler.
     */
    public static function get_secure_download_url($relative_path, $expires = 0) {
        $relative_path = self::normalize_relative_path($relative_path);
        if ($relative_path === false) {
            return '';
        }

        $expires = absint($expires);
        $payload = $relative_path . '|' . $expires;
        $token = hash_hmac('sha256', $payload, wp_salt('auth'));

        return add_query_arg(array(
            'rsdduw_download' => '1',
            'file'            => base64_encode($relative_path),
            'expires'         => $expires,
            'token'           => $token
        ), home_url('/'));
    }

    public static function handle_secure_download() {
        if ((empty($_GET['rsdduw_download']) || $_GET['rsdduw_download'] !== '1') && (empty($_GET['dduw_download']) || $_GET['dduw_download'] !== '1')) {
            return;
        }

        $raw_file = isset($_GET['file']) && is_scalar($_GET['file']) ? sanitize_text_field(wp_unslash($_GET['file'])) : '';
        $rel_path = base64_decode($raw_file, true);
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $expires = isset($_GET['expires']) ? absint($_GET['expires']) : 0;

        if ($rel_path === false || $rel_path === '' || $token === '') {
            wp_die(esc_html__('Invalid download link.', 'rs-customer-file-uploads-for-woocommerce'), '', array('response' => 403));
        }

        $rel_path = self::normalize_relative_path($rel_path);
        if ($rel_path === false || ($expires > 0 && $expires < time())) {
            wp_die(esc_html__('Invalid or expired download link.', 'rs-customer-file-uploads-for-woocommerce'), '', array('response' => 403));
        }

        $payload = $rel_path . '|' . $expires;
        $valid = hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $token);

        // Read legacy nonce URLs during migration window.
        if (!$valid && $expires === 0) {
            if (wp_verify_nonce($token, 'rsdduw_dl_' . $rel_path) || wp_verify_nonce($token, 'dduw_dl_' . $rel_path)) {
                $valid = true;
            }
        }

        if (!$valid) {
            wp_die(esc_html__('Invalid or expired download link.', 'rs-customer-file-uploads-for-woocommerce'), '', array('response' => 403));
        }

        $full_path = self::resolve_upload_path($rel_path);
        if ($full_path === false) {
            wp_die(esc_html__('File not found.', 'rs-customer-file-uploads-for-woocommerce'), '', array('response' => 404));
        }

        $mime = function_exists('mime_content_type') ? mime_content_type($full_path) : 'application/octet-stream';
        $filename = sanitize_file_name(basename($full_path));
        $download_mimes = array('text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml', 'application/javascript', 'text/javascript');
        $disposition = in_array($mime, $download_mimes, true) ? 'attachment' : 'inline';

        nocache_headers();
        header('Content-Type: ' . $mime);
        $filename = str_replace(array('"', "\r", "\n"), '', $filename);
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($full_path));
        header('X-Content-Type-Options: nosniff');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($full_path);
        exit;
    }

    public static function normalize_relative_path($relative_path) {
        $relative_path = str_replace('\\', '/', (string) $relative_path);
        if ($relative_path === '' || strpos($relative_path, "\0") !== false || preg_match('#(^|/)\.\.?(/|$)#', $relative_path)) {
            return false;
        }

        return ltrim($relative_path, '/');
    }

    public static function resolve_upload_path($relative_path) {
        $relative_path = self::normalize_relative_path($relative_path);
        if ($relative_path === false) {
            return false;
        }

        $base_dir = self::get_upload_dir();
        $base_path = realpath($base_dir);
        if ($base_path !== false) {
            $full_path = realpath($base_path . DIRECTORY_SEPARATOR . $relative_path);
            $base_prefix = trailingslashit($base_path);
            if ($full_path !== false && is_file($full_path) && strpos($full_path, $base_prefix) === 0) {
                return $full_path;
            }
        }

        // Backwards compatibility: check legacy upload directory if files were uploaded prior to upgrade
        $upload = wp_upload_dir();
        $legacy_base = realpath(trailingslashit($upload['basedir']) . 'rsdduw-customer-uploads/');
        if ($legacy_base !== false && $legacy_base !== $base_path) {
            $legacy_full = realpath($legacy_base . DIRECTORY_SEPARATOR . $relative_path);
            $legacy_prefix = trailingslashit($legacy_base);
            if ($legacy_full !== false && is_file($legacy_full) && strpos($legacy_full, $legacy_prefix) === 0) {
                return $legacy_full;
            }
        }

        // Also check fallback private directory if configured path changed
        $fallback_base = realpath(self::get_fallback_private_dir());
        if ($fallback_base !== false && $fallback_base !== $base_path) {
            $fallback_full = realpath($fallback_base . DIRECTORY_SEPARATOR . $relative_path);
            $fallback_prefix = trailingslashit($fallback_base);
            if ($fallback_full !== false && is_file($fallback_full) && strpos($fallback_full, $fallback_prefix) === 0) {
                return $fallback_full;
            }
        }

        return false;
    }

    /**
     * Resolves a stored file path (either relative or legacy absolute) safely.
     */
    public static function resolve_stored_file_path($file_or_path) {
        $path = is_array($file_or_path) ? (!empty($file_or_path['file_path']) ? $file_or_path['file_path'] : '') : (string) $file_or_path;
        if ($path === '') {
            return false;
        }

        // Try relative path resolution first
        $resolved = self::resolve_upload_path($path);
        if ($resolved !== false && is_file($resolved)) {
            return $resolved;
        }

        // Backwards compatibility: if it is a legacy absolute path, verify it sits inside an allowed upload base
        if (is_file($path)) {
            $real_path = realpath($path);
            $base_path = realpath(self::get_upload_dir());
            if ($real_path !== false && $base_path !== false && strpos($real_path, trailingslashit($base_path)) === 0) {
                return $real_path;
            }

            $upload = wp_upload_dir();
            $legacy_base = realpath(trailingslashit($upload['basedir']) . 'rsdduw-customer-uploads/');
            if ($real_path !== false && $legacy_base !== false && strpos($real_path, trailingslashit($legacy_base)) === 0) {
                return $real_path;
            }
        }

        return false;
    }

    public static function init_directories() {
        $dirs = array(self::get_upload_dir(), self::get_temp_dir(), self::get_orders_dir());
        $apache_rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order Allow,Deny\n    Deny from all\n</IfModule>\n";
        $iis_rules = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><requestFiltering><hiddenSegments><add segment=\".\" /></hiddenSegments></requestFiltering></security><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n";

        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
            }

            if (is_dir($dir)) {
                $index_file = $dir . 'index.php';
                if (!file_exists($index_file)) {
                    @file_put_contents($index_file, "<?php // Silence is golden\n");
                }
                if (!file_exists($dir . '.htaccess') || @file_get_contents($dir . '.htaccess') !== $apache_rules) {
                    @file_put_contents($dir . '.htaccess', $apache_rules);
                }
                if (!file_exists($dir . 'web.config') || @file_get_contents($dir . 'web.config') !== $iis_rules) {
                    @file_put_contents($dir . 'web.config', $iis_rules);
                }
            }
        }
    }

    public static function sanitize_file_name($filename) {
        $info = pathinfo((string) $filename);
        $ext = isset($info['extension']) ? strtolower($info['extension']) : '';
        $name = isset($info['filename']) ? $info['filename'] : 'file';
        $clean_name = sanitize_title($name);
        $clean_name = preg_replace('/[^a-z0-9_-]/i', '-', $clean_name);
        $clean_name = trim($clean_name, '-_');

        if ($clean_name === '') {
            $clean_name = 'upload_' . wp_generate_password(10, false, false);
        }

        $ext = preg_replace('/[^a-z0-9]/i', '', $ext);
        return $clean_name . ($ext ? '.' . $ext : '');
    }

    public static function validate_file_mime($file_path, $allowed_extensions = array()) {
        if (!is_file($file_path)) {
            return false;
        }

        $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        $allowed_extensions = array_map('strtolower', array_map('trim', (array) $allowed_extensions));
        if (!in_array($ext, $allowed_extensions, true) || !in_array($ext, self::safe_extensions(), true)) {
            return false;
        }

        if (!function_exists('finfo_open')) {
            return false;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = $finfo ? finfo_file($finfo, $file_path) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $image_exts = array('jpg', 'jpeg', 'png', 'gif', 'webp');
        $image_mimes = array('image/jpeg', 'image/pjpeg', 'image/jpg', 'image/png', 'image/x-png', 'image/webp', 'image/gif');
        if (in_array($ext, $image_exts, true)) {
            return in_array($mime_type, $image_mimes, true);
        }

        $mime_map = array(
            'pdf' => array('application/pdf', 'application/x-pdf', 'application/acrobat'),
            'zip' => array('application/zip', 'application/x-zip-compressed', 'application/x-zip'),
            'mp4' => array('video/mp4', 'video/x-m4v', 'application/octet-stream'),
            'wav' => array('audio/wav', 'audio/x-wav', 'audio/wave', 'audio/x-pn-wav'),
            'psd' => array('image/vnd.adobe.photoshop', 'image/photoshop', 'image/x-photoshop', 'image/psd', 'application/photoshop', 'application/psd', 'application/x-photoshop', 'application/octet-stream'),
            'ai'  => array('application/postscript', 'application/illustrator', 'application/pdf', 'application/vnd.adobe.illustrator', 'application/octet-stream'),
            'eps' => array('application/postscript', 'image/x-eps', 'image/eps', 'application/eps', 'application/octet-stream'),
            'stl' => array('application/sla', 'application/vnd.ms-pki.stl', 'application/x-stl', 'model/stl', 'text/plain', 'application/octet-stream'),
            'obj' => array('text/plain', 'application/octet-stream', 'model/obj', 'text/x-c')
        );

        return !isset($mime_map[$ext]) || in_array($mime_type, $mime_map[$ext], true);
    }

    public static function create_upload_session($product_id) {
        $session_id = str_replace('-', '', wp_generate_uuid4());
        $token = wp_generate_password(64, false, false);
        $session = array(
            'product_id' => absint($product_id),
            'user_id'    => get_current_user_id(),
            'token_hash' => hash_hmac('sha256', $token, wp_salt('auth')),
            'created'    => time(),
            'files'      => array()
        );
        self::save_upload_session($session_id, $session);

        return array('id' => $session_id, 'token' => $token);
    }

    public static function get_upload_session($session_id, $token) {
        $session_id = sanitize_text_field((string) $session_id);
        $token = sanitize_text_field((string) $token);
        if (!preg_match('/^[a-f0-9]{32}$/', $session_id) || $token === '') {
            return false;
        }

        $session = get_transient(self::get_session_key($session_id));
        if (!is_array($session) || empty($session['token_hash']) || !hash_equals($session['token_hash'], hash_hmac('sha256', $token, wp_salt('auth')))) {
            return false;
        }
        if (!empty($session['user_id']) && (int) $session['user_id'] !== get_current_user_id()) {
            return false;
        }

        return $session;
    }

    public static function save_upload_session($session_id, $session) {
        return set_transient(self::get_session_key($session_id), $session, defined('RSDDUW_TEMP_TTL') ? RSDDUW_TEMP_TTL : (7 * DAY_IN_SECONDS));
    }

    public static function delete_upload_session($session_id) {
        delete_transient(self::get_session_key($session_id));
    }

    public static function get_canonical_files($session_id, $token, $raw_files, $max_files) {
        if ($raw_files === '' || $raw_files === null) {
            return array();
        }
        $session = self::get_upload_session($session_id, $token);
        if (!$session) {
            return false;
        }
        $requested = is_array($raw_files) ? $raw_files : json_decode((string) $raw_files, true);
        if (!is_array($requested) || count($requested) > absint($max_files)) {
            return false;
        }

        $canonical = array();
        $seen = array();
        foreach ($requested as $file) {
            $temp_filename = is_array($file) && isset($file['temp_filename']) && is_scalar($file['temp_filename']) && $file['temp_filename'] !== '' ? basename(sanitize_text_field((string) $file['temp_filename'])) : '';
            if ($temp_filename === '' || isset($seen[$temp_filename])) {
                return false;
            }

            $matched = false;
            foreach (!empty($session['files']) && is_array($session['files']) ? $session['files'] : array() as $file_id => $record) {
                if (!empty($record['temp_filename']) && isset($record['status'], $record['ext'], $record['original_name']) && hash_equals((string) $record['temp_filename'], $temp_filename) && $record['status'] === 'complete') {
                    $path = self::get_temp_dir() . $record['temp_filename'];
                    if (!is_file($path) || !self::is_safe_temp_filename($record['temp_filename'])) {
                        return false;
                    }

                    $record['file_id'] = $file_id;
                    $record['file_url'] = self::get_secure_download_url('temp/' . $record['temp_filename'], defined('RSDDUW_TEMP_TTL') ? RSDDUW_TEMP_TTL : (7 * DAY_IN_SECONDS));
                    $record['is_image'] = in_array($record['ext'], array('jpg', 'jpeg', 'png', 'gif', 'webp'), true);
                    $record['size_formatted'] = size_format(filesize($path));
                    $canonical[] = $record;
                    $seen[$temp_filename] = true;
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                return false;
            }
        }

        return $canonical;
    }

    public static function strip_exif_metadata($file_path) {
        if (!is_file($file_path)) {
            return;
        }

        $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg'), true)) {
            return;
        }

        if (function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
            $img = @imagecreatefromjpeg($file_path);
            if ($img !== false) {
                @imagejpeg($img, $file_path, 95);
                imagedestroy($img);
            }
        }
    }

    public static function is_safe_temp_filename($filename) {
        return (bool) preg_match('/^(?:rs)?dduw_[a-f0-9]{32}_[a-z0-9_-]+\.[a-z0-9]+$/i', basename((string) $filename));
    }

    private static function get_session_key($session_id) {
        return 'rsdduw_upload_' . md5((string) $session_id);
    }
}
