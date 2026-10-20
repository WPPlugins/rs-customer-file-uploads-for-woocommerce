<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Workflow {

    public static function init() {
        add_action('wp_ajax_rsdduw_update_file_status', array(__CLASS__, 'update_file_status'));
        add_action('wp_ajax_rsdduw_customer_replace_file', array(__CLASS__, 'handle_customer_replace_file'));
        add_action('woocommerce_order_item_meta_end', array(__CLASS__, 'render_customer_status'), 20, 4);
    }

    public static function statuses() {
        return array(
            'pending'       => __('Pending review', 'rs-customer-file-uploads-for-woocommerce'),
            'approved'      => __('Approved', 'rs-customer-file-uploads-for-woocommerce'),
            'needs_changes' => __('Needs changes', 'rs-customer-file-uploads-for-woocommerce'),
            'rejected'      => __('Rejected', 'rs-customer-file-uploads-for-woocommerce')
        );
    }

    public static function get_status($file) {
        $status = !empty($file['status']) ? sanitize_key($file['status']) : 'pending';
        return array_key_exists($status, self::statuses()) ? $status : 'pending';
    }

    public static function get_status_label($file) {
        $status = self::get_status($file);
        $statuses = self::statuses();
        return $statuses[$status];
    }

    public static function render_admin_controls($order, $item_id, $file_index, $file) {
        $status = self::get_status($file);
        $note = !empty($file['admin_note']) ? $file['admin_note'] : '';
        $statuses = self::statuses();
        ?>
        <div class="rsdduw-file-workflow" data-order-id="<?php echo esc_attr($order->get_id()); ?>" data-item-id="<?php echo esc_attr($item_id); ?>" data-file-index="<?php echo esc_attr($file_index); ?>">
            <label>
                <span class="screen-reader-text"><?php echo esc_html__('File status', 'rs-customer-file-uploads-for-woocommerce'); ?></span>
                <select class="rsdduw-file-status">
                    <?php foreach ($statuses as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($status, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <textarea class="rsdduw-file-note" rows="2" placeholder="<?php echo esc_attr__('Optional note for the customer', 'rs-customer-file-uploads-for-woocommerce'); ?>"><?php echo esc_textarea($note); ?></textarea>
            <button type="button" class="button button-small rsdduw-save-file-status"><?php echo esc_html__('Save review', 'rs-customer-file-uploads-for-woocommerce'); ?></button>
            <span class="rsdduw-file-status-message" aria-live="polite"></span>
        </div>
        <?php
    }

    public static function update_file_status() {
        check_ajax_referer('rsdduw_file_workflow', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'rs-customer-file-uploads-for-woocommerce')), 403);
        }

        $order_id = isset($_POST['order_id']) && is_scalar($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $item_id = isset($_POST['item_id']) && is_scalar($_POST['item_id']) ? absint($_POST['item_id']) : 0;
        $file_index = isset($_POST['file_index']) && is_scalar($_POST['file_index']) ? absint($_POST['file_index']) : 0;
        $status = isset($_POST['status']) && is_scalar($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        $note = isset($_POST['note']) && is_scalar($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $statuses = self::statuses();
        $order = wc_get_order($order_id);
        $item = $order ? $order->get_item($item_id) : false;
        $files = $item ? $item->get_meta('_rsdduw_order_files') : array();
        if (empty($files) && $item) {
            $files = $item->get_meta('_dduw_order_files');
        }

        if (!$order || !$item || !is_array($files) || !isset($files[$file_index]) || !isset($statuses[$status])) {
            wp_send_json_error(array('message' => __('Invalid upload review request.', 'rs-customer-file-uploads-for-woocommerce')), 400);
        }

        $old_status = self::get_status($files[$file_index]);
        $old_note = !empty($files[$file_index]['admin_note']) ? $files[$file_index]['admin_note'] : '';
        $files[$file_index]['status'] = $status;
        $files[$file_index]['admin_note'] = $note;
        $files[$file_index]['updated_at'] = time();
        $item->update_meta_data('_rsdduw_order_files', $files);
        $item->save();

        if ($old_status !== $status || $old_note !== $note) {
            /* translators: 1: original file name, 2: file status */
            $order->add_order_note(sprintf(__('Uploaded file “%1$s” marked as %2$s.', 'rs-customer-file-uploads-for-woocommerce'), $files[$file_index]['original_name'], $statuses[$status]));
            $order->save();
            delete_transient('rsdduw_pending_artwork_count');

            self::notify_customer($order, $item, $files[$file_index], $statuses[$status], $note);

            do_action('rsdduw_file_status_changed', $order, $item, $files[$file_index], $old_status, $status, $note);
        }

        wp_send_json_success(array('message' => __('Review saved.', 'rs-customer-file-uploads-for-woocommerce')));
    }

    public static function handle_customer_replace_file() {
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Please log in to replace files.', 'rs-customer-file-uploads-for-woocommerce')), 403);
        }

        $order_id = isset($_POST['order_id']) && is_scalar($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        check_ajax_referer('rsdduw_replace_file_' . $order_id, 'nonce');

        $item_id = isset($_POST['item_id']) && is_scalar($_POST['item_id']) ? absint($_POST['item_id']) : 0;
        $file_index = isset($_POST['file_index']) && is_scalar($_POST['file_index']) ? absint($_POST['file_index']) : 0;

        $order = wc_get_order($order_id);
        if (!$order || (int) $order->get_user_id() !== get_current_user_id()) {
            wp_send_json_error(array('message' => __('Permission denied.', 'rs-customer-file-uploads-for-woocommerce')), 403);
        }

        $item = $order->get_item($item_id);
        $files = $item ? $item->get_meta('_rsdduw_order_files') : array();
        if (empty($files) && $item) {
            $files = $item->get_meta('_dduw_order_files');
        }
        if (!$item || !is_array($files) || !isset($files[$file_index])) {
            wp_send_json_error(array('message' => __('Invalid file selection.', 'rs-customer-file-uploads-for-woocommerce')), 400);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $uploaded_file = !empty($_FILES['file']) ? $_FILES['file'] : array();
        if (!is_array($uploaded_file) || !isset($uploaded_file['tmp_name'], $uploaded_file['error'], $uploaded_file['size']) || !is_string($uploaded_file['tmp_name']) || empty($uploaded_file['tmp_name']) || $uploaded_file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($uploaded_file['tmp_name'])) {
            wp_send_json_error(array('message' => __('No valid file was uploaded.', 'rs-customer-file-uploads-for-woocommerce')), 400);
        }

        $product_id = $item->get_product_id();
        $options = RSDDUW_WooCommerce::get_effective_product_options($product_id, $item->get_variation_id());
        $allowed_exts = array_map('trim', explode(',', strtolower($options['allowed_extensions'])));
        $max_bytes = max(1, absint($options['max_file_size_mb'])) * 1024 * 1024;

        $original_name = sanitize_text_field($uploaded_file['name']);
        $clean_name = RSDDUW_Security::sanitize_file_name($original_name);
        $ext = strtolower(pathinfo($clean_name, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed_exts, true)) {
            /* translators: %s: file extension */
            wp_send_json_error(array('message' => sprintf(__('File type .%s is not allowed.', 'rs-customer-file-uploads-for-woocommerce'), $ext)), 400);
        }

        if ((int) $uploaded_file['size'] > $max_bytes) {
            /* translators: %d: maximum file size in megabytes */
            wp_send_json_error(array('message' => sprintf(__('File size exceeds the limit of %d MB.', 'rs-customer-file-uploads-for-woocommerce'), $options['max_file_size_mb'])), 400);
        }

        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $orders_dir = RSDDUW_Security::get_orders_dir() . $order->get_id() . '/';
        if (!file_exists($orders_dir) && !wp_mkdir_p($orders_dir)) {
            wp_send_json_error(array('message' => __('Could not prepare order directory.', 'rs-customer-file-uploads-for-woocommerce')), 500);
        }

        RSDDUW_Security::init_directories();
        $dest_filename = wp_unique_filename($orders_dir, $clean_name);

        $upload_overrides = array(
            'test_form' => false,
            'test_type' => false,
            'unique_filename_callback' => function( $dir, $name, $ext ) use ( $dest_filename ) {
                return $dest_filename;
            },
        );

        $order_dir_filter = function( $dirs ) use ( $orders_dir ) {
            $dirs['path']    = untrailingslashit($orders_dir);
            $dirs['basedir'] = untrailingslashit($orders_dir);
            $dirs['subdir']  = '';
            return $dirs;
        };

        add_filter('upload_dir', $order_dir_filter);
        $file_array = array(
            'name'     => $dest_filename,
            'type'     => !empty($uploaded_file['type']) ? $uploaded_file['type'] : 'application/octet-stream',
            'tmp_name' => $uploaded_file['tmp_name'],
            'error'    => $uploaded_file['error'],
            'size'     => $uploaded_file['size'],
        );
        $upload_result = wp_handle_upload($file_array, $upload_overrides);
        remove_filter('upload_dir', $order_dir_filter);

        if (!empty($upload_result['error']) || empty($upload_result['file'])) {
            wp_send_json_error(array('message' => !empty($upload_result['error']) ? $upload_result['error'] : __('Could not save replacement file.', 'rs-customer-file-uploads-for-woocommerce')), 500);
        }

        $dest_path = $upload_result['file'];
        $dest_filename = basename($dest_path);

        if (!RSDDUW_Security::validate_file_mime($dest_path, $allowed_exts) || filesize($dest_path) > $max_bytes) {
            wp_delete_file($dest_path);
            wp_send_json_error(array('message' => __('Security verification failed: invalid file format or corrupted header.', 'rs-customer-file-uploads-for-woocommerce')), 400);
        }

        // Clean up previous file if safely located inside the order directory
        $resolved_old = RSDDUW_Security::resolve_stored_file_path($files[$file_index]);
        if ($resolved_old && is_file($resolved_old)) {
            wp_delete_file($resolved_old);
        }

        $files[$file_index]['original_name']  = $original_name;
        $files[$file_index]['filename']       = $dest_filename;
        $files[$file_index]['file_url']       = RSDDUW_Security::get_secure_download_url('orders/' . $order->get_id() . '/' . $dest_filename);
        $files[$file_index]['file_path']      = 'orders/' . $order->get_id() . '/' . $dest_filename;
        $files[$file_index]['size_formatted'] = size_format(filesize($dest_path));
        $files[$file_index]['status']         = 'pending';
        $files[$file_index]['updated_at']     = time();

        $item->update_meta_data('_rsdduw_order_files', $files);
        $item->save();

        /* translators: 1: original file name, 2: item name */
        $order->add_order_note(sprintf(__('Customer uploaded replacement file “%1$s” for item “%2$s”.', 'rs-customer-file-uploads-for-woocommerce'), $original_name, $item->get_name()));
        $order->save();
        delete_transient('rsdduw_pending_artwork_count');

        do_action('rsdduw_customer_replaced_file', $order, $item, $files[$file_index]);

        wp_send_json_success(array(
            'message'        => __('Replacement file uploaded successfully! Pending review.', 'rs-customer-file-uploads-for-woocommerce'),
            'original_name'  => $original_name,
            'file_url'       => $files[$file_index]['file_url'],
            'size_formatted' => $files[$file_index]['size_formatted'],
            'status_label'   => __('Pending review', 'rs-customer-file-uploads-for-woocommerce')
        ));
    }

    private static function notify_customer($order, $item, $file, $status_label, $note) {
        $email = $order->get_billing_email();
        if (!$email || !is_email($email)) {
            return;
        }

        /* translators: %s: order number */
        $subject = sprintf(__('Artwork update for order #%s', 'rs-customer-file-uploads-for-woocommerce'), $order->get_order_number());
        /* translators: 1: customer name, 2: file name, 3: item name, 4: status label */
        $message = sprintf(__("Hello %1\$s,\n\nYour uploaded file “%2\$s” for “%3\$s” is now marked: %4\$s.", 'rs-customer-file-uploads-for-woocommerce'), $order->get_billing_first_name(), $file['original_name'], $item->get_name(), $status_label);
        if ($note !== '') {
            $message .= "\n\n" . __('Message from the store:', 'rs-customer-file-uploads-for-woocommerce') . "\n" . $note;
        }
        $view_url = $order->get_view_order_url();
        if ($view_url) {
            /* translators: %s: order view URL */
            $message .= "\n\n" . sprintf(__('View your order: %s', 'rs-customer-file-uploads-for-woocommerce'), $view_url);
        }
        wp_mail($email, $subject, $message);
    }

    public static function render_customer_status($item_id, $item, $order, $plain_text) {
        if ($plain_text || !is_user_logged_in() || !is_a($order, 'WC_Order') || (int) $order->get_user_id() !== get_current_user_id()) {
            return;
        }
        $files = $item->get_meta('_rsdduw_order_files');
        if (empty($files) || !is_array($files)) {
            $files = $item->get_meta('_dduw_order_files');
        }
        if (empty($files) || !is_array($files)) {
            return;
        }

        $nonce = wp_create_nonce('rsdduw_replace_file_' . $order->get_id());

        echo '<div class="rsdduw-customer-file-status"><strong>' . esc_html__('Artwork review', 'rs-customer-file-uploads-for-woocommerce') . '</strong><ul>';
        foreach ($files as $file_index => $file) {
            $status = self::get_status($file);
            $status_label = self::get_status_label($file);
            $badge_color = ($status === 'approved') ? '#16a34a' : (($status === 'needs_changes') ? '#d97706' : (($status === 'rejected') ? '#dc2626' : '#2563eb'));

            echo '<li class="rsdduw-customer-file-row" id="rsdduw-file-row-' . esc_attr($item_id) . '-' . esc_attr($file_index) . '">';
            echo '<span class="rsdduw-customer-file-title">' . esc_html($file['original_name']) . '</span>: ';
            echo '<strong class="rsdduw-customer-file-status-tag" style="color:' . esc_attr($badge_color) . ';">' . esc_html($status_label) . '</strong>';
            if (!empty($file['admin_note'])) {
                echo '<br><small style="color:#475569;">' . esc_html($file['admin_note']) . '</small>';
            }

            if ($status === 'needs_changes' || $status === 'rejected') {
                echo '<div class="rsdduw-customer-replace-wrap" style="margin-top:6px;">';
                echo '<label class="button button-small rsdduw-customer-replace-btn" style="cursor:pointer; display:inline-block; font-size:12px; padding:3px 8px;">';
                echo '🔄 ' . esc_html__('Upload Replacement', 'rs-customer-file-uploads-for-woocommerce');
                echo '<input type="file" class="rsdduw-customer-replace-input" style="display:none;" data-order-id="' . esc_attr($order->get_id()) . '" data-item-id="' . esc_attr($item_id) . '" data-file-index="' . esc_attr($file_index) . '" data-nonce="' . esc_attr($nonce) . '" />';
                echo '</label>';
                echo '<span class="rsdduw-customer-replace-status" style="margin-left:8px; font-size:12px; color:#64748b;"></span>';
                echo '</div>';
            }

            echo '</li>';
        }
        echo '</ul></div>';
    }
}
