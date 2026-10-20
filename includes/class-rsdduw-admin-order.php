<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Admin_Order {

    public static function init() {
        add_action('add_meta_boxes', array(__CLASS__, 'add_order_meta_box'));
        add_action('wp_ajax_rsdduw_download_order_zip', array(__CLASS__, 'handle_download_zip'));
        add_action('admin_menu', array(__CLASS__, 'add_pending_review_menu_badge'), 99);
    }

    public static function get_pending_files_count() {
        $count = get_transient('rsdduw_pending_artwork_count');
        if ($count !== false) {
            return (int) $count;
        }

        if (!function_exists('wc_get_orders')) {
            return 0;
        }

        $orders = wc_get_orders(array(
            'limit'  => 50,
            'status' => array('processing', 'on-hold', 'pending'),
        ));

        $pending = 0;
        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $files = $item->get_meta('_rsdduw_order_files');
                if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
                    $files = $item->get_meta('_dduw_order_files');
                }
                if (is_array($files)) {
                    foreach ($files as $file) {
                        if (empty($file['status']) || $file['status'] === 'pending') {
                            $pending++;
                        }
                    }
                }
            }
        }

        set_transient('rsdduw_pending_artwork_count', $pending, 5 * MINUTE_IN_SECONDS);
        return $pending;
    }

    public static function add_pending_review_menu_badge() {
        global $submenu;
        if (!isset($submenu['woocommerce'])) {
            return;
        }

        $pending_count = self::get_pending_files_count();
        if ($pending_count <= 0) {
            return;
        }

        foreach ($submenu['woocommerce'] as $key => $item) {
            if (isset($item[2]) && ($item[2] === 'wc-orders' || $item[2] === 'edit.php?post_type=shop_order')) {
                $badge = sprintf(' <span class="update-plugins count-%1$d"><span class="plugin-count" style="background:#d97706; color:#fff; font-weight:700; border-radius:10px; padding:0 6px;">%1$d</span></span>', $pending_count);
                $submenu['woocommerce'][$key][0] .= $badge;
                break;
            }
        }
    }

    public static function add_order_meta_box() {
        $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') &&
                  wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
                  ? wc_get_page_screen_id('shop-order') : 'shop_order';

        add_meta_box(
            'rsdduw_customer_files_meta_box',
            __('Customer Uploaded Files', 'rs-customer-file-uploads-for-woocommerce'),
            array(__CLASS__, 'render_order_meta_box'),
            $screen,
            'side',
            'high'
        );
    }

    public static function render_order_meta_box($post_or_order) {
        $order = is_a($post_or_order, 'WC_Order') ? $post_or_order : wc_get_order($post_or_order->ID);
        if (!$order) {
            return;
        }

        $all_files = array();
        foreach ($order->get_items() as $item_id => $item) {
            $files = $item->get_meta('_rsdduw_order_files');
            if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
                $files = $item->get_meta('_dduw_order_files');
            }
            if (!empty($files) && is_array($files)) {
                foreach ($files as $file_index => $f) {
                    $f['product_name'] = $item->get_name();
                    $f['item_id'] = $item_id;
                    $f['file_index'] = $file_index;
                    $all_files[] = $f;
                }
            }
        }

        if (empty($all_files)) {
            echo '<p style="color:#666;">' . esc_html__('No files uploaded for this order.', 'rs-customer-file-uploads-for-woocommerce') . '</p>';
            return;
        }

        echo '<div class="rsdduw-admin-files-list" style="margin-bottom:12px;">';
        $image_exts = array('jpg', 'jpeg', 'png', 'gif', 'webp');
        foreach ($all_files as $file) {
            $url  = esc_url($file['file_url']);
            $name = esc_html($file['original_name']);
            $size = !empty($file['size_formatted']) ? ' (' . esc_html($file['size_formatted']) . ')' : '';
            $ext  = strtolower(pathinfo(!empty($file['filename']) ? $file['filename'] : $file['original_name'], PATHINFO_EXTENSION));
            $is_image = in_array($ext, $image_exts, true);
            $status = !empty($file['status']) ? sanitize_key($file['status']) : 'pending';
            $badge_class = 'rsdduw-badge-' . $status;

            echo '<div style="padding:10px 0; border-bottom:1px solid #eee;">';
            echo '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">';
            echo '<strong style="color:#1e293b; font-size:12px;">' . esc_html($file['product_name']) . '</strong>';
            echo sprintf('<span class="rsdduw-badge-pill %s">%s</span>', esc_attr($badge_class), esc_html(RSDDUW_Workflow::get_status_label($file)));
            echo '</div>';
            echo '<div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">';
            if ($is_image) {
                echo sprintf('<a href="%s" target="_blank" style="flex-shrink:0;"><img src="%s" alt="%s" style="width:48px; height:48px; object-fit:cover; border-radius:6px; border:1px solid #cbd5e1; display:block;" /></a>', esc_url($url), esc_url($url), esc_attr($name));
            } else {
                echo sprintf('<div style="width:48px; height:48px; background:#e0f2fe; color:#0284c7; border-radius:6px; display:flex; align-items:center; justify-content:center; font-weight:bold; font-size:11px; text-transform:uppercase; flex-shrink:0;">%s</div>', esc_html($ext ?: 'file'));
            }
            echo '<div style="min-width:0; flex-grow:1;">';
            echo sprintf('<a href="%s" target="_blank" class="button button-secondary button-small" style="word-break:break-all; max-width:100%%; text-overflow:ellipsis; overflow:hidden;">📥 %s%s</a>', esc_url($url), esc_html($name), esc_html($size));
            echo '</div>';
            echo '</div>';
            RSDDUW_Workflow::render_admin_controls($order, $file['item_id'], $file['file_index'], $file);
            echo '</div>';
        }
        echo '</div>';

        // Bulk ZIP Download Button
        if (class_exists('ZipArchive')) {
            $zip_url = wp_nonce_url(admin_url('admin-ajax.php?action=rsdduw_download_order_zip&order_id=' . $order->get_id()), 'rsdduw_zip_nonce');
            echo sprintf('<a href="%s" class="button button-primary" style="width:100%%; text-align:center;">📦 %s</a>', esc_url($zip_url), esc_html__('Download All as ZIP', 'rs-customer-file-uploads-for-woocommerce'));
        }
    }

    public static function handle_download_zip() {
        check_admin_referer('rsdduw_zip_nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
        $order    = wc_get_order($order_id);
        if (!$order) {
            wp_die(esc_html__('Invalid order ID.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $all_files = array();
        foreach ($order->get_items() as $item) {
            $files = $item->get_meta('_rsdduw_order_files');
            if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
                $files = $item->get_meta('_dduw_order_files');
            }
            if (!empty($files) && is_array($files)) {
                foreach ($files as $f) {
                    $real_path = RSDDUW_Security::resolve_stored_file_path($f);
                    if ($real_path && is_file($real_path)) {
                        $f['file_path'] = $real_path;
                        $all_files[] = $f;
                    }
                }
            }
        }

        if (empty($all_files)) {
            wp_die(esc_html__('No local file assets found for this order.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        if (!class_exists('ZipArchive')) {
            wp_die(esc_html__('ZipArchive extension is not enabled on server.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $zip = new ZipArchive();
        $zip_filename = 'order_' . $order_id . '_uploads.zip';
        $temp_zip_path = RSDDUW_Security::get_temp_dir() . $zip_filename;

        if ($zip->open($temp_zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            wp_die(esc_html__('Could not create ZIP archive.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        foreach ($all_files as $f) {
            $entry_name = RSDDUW_Security::sanitize_file_name($f['original_name']);
            $zip->addFile($f['file_path'], $entry_name);
        }
        $zip->close();

        if (!file_exists($temp_zip_path)) {
            wp_die(esc_html__('ZIP creation failed.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        $safe_zip_filename = sanitize_file_name($zip_filename);
        $safe_zip_filename = str_replace(array('"', "\r", "\n"), '', $safe_zip_filename);

        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safe_zip_filename . '"');
        header('Content-Length: ' . filesize($temp_zip_path));
        header('Pragma: no-cache');
        header('Expires: 0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($temp_zip_path);
        wp_delete_file($temp_zip_path);
        exit;
    }
}
