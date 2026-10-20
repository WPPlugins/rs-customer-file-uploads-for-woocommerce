<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_WooCommerce {

    public static function init() {
        // Render field on product page
        add_action('woocommerce_before_add_to_cart_button', array(__CLASS__, 'render_product_uploader_field'));

        // Product Data Tab & Panel
        add_filter('woocommerce_product_data_tabs', array(__CLASS__, 'add_product_data_tab'));
        add_action('woocommerce_product_data_panels', array(__CLASS__, 'render_product_data_panel'));
        add_action('woocommerce_process_product_meta', array(__CLASS__, 'save_product_meta'));

        // Variation Settings & Data
        add_action('woocommerce_product_after_variable_attributes', array(__CLASS__, 'render_variation_data_fields'), 10, 3);
        add_action('woocommerce_save_product_variation', array(__CLASS__, 'save_variation_data'), 10, 2);
        add_filter('woocommerce_available_variation', array(__CLASS__, 'add_variation_upload_data'), 10, 3);

        // Cart validation
        add_filter('woocommerce_add_to_cart_validation', array(__CLASS__, 'validate_add_to_cart'), 10, 5);

        // Save file data to cart session
        add_filter('woocommerce_add_cart_item_data', array(__CLASS__, 'add_cart_item_data'), 10, 3);

        // Display in cart & checkout
        add_filter('woocommerce_get_item_data', array(__CLASS__, 'display_cart_item_data'), 10, 2);

        // Save file data to order item meta upon checkout
        add_action('woocommerce_checkout_create_order_line_item', array(__CLASS__, 'save_order_line_item_meta'), 10, 4);

        // Display in order emails
        add_filter('woocommerce_order_item_name', array(__CLASS__, 'display_order_item_file_in_emails'), 10, 2);

        // Immediate cleanup when customer removes item from cart
        add_action('woocommerce_remove_cart_item', array(__CLASS__, 'on_remove_cart_item'), 10, 2);

        // GDPR Personal Data Privacy (Exporter & Eraser)
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_privacy_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_privacy_eraser'));
    }

    public static function add_product_data_tab($tabs) {
        $tabs['rsdduw_upload_tab'] = array(
            'label'    => __('File Uploads', 'rs-customer-file-uploads-for-woocommerce'),
            'target'   => 'rsdduw_upload_data_panel',
            'class'    => array('show_if_simple', 'show_if_variable'),
            'priority' => 70
        );
        return $tabs;
    }

    public static function render_product_data_panel() {
        ?>
        <div id="rsdduw_upload_data_panel" class="panel woocommerce_options_panel hidden">
            <div class="options_group">
                <p class="form-field" style="padding:10px 12px; margin:0;">
                    <strong><?php esc_html_e('Per-Product File Upload Rules', 'rs-customer-file-uploads-for-woocommerce'); ?></strong><br>
                    <span class="description"><?php esc_html_e('Configure custom upload rules for this product or use global store defaults.', 'rs-customer-file-uploads-for-woocommerce'); ?></span>
                </p>

                <?php
                woocommerce_wp_select(array(
                    'id'          => '_rsdduw_enable_upload',
                    'label'       => __('Enable Uploads', 'rs-customer-file-uploads-for-woocommerce'),
                    'description' => __('Enable or disable customer file uploads for this specific product.', 'rs-customer-file-uploads-for-woocommerce'),
                    'desc_tip'    => true,
                    'options'     => array(
                        'default' => __('Use Global Default', 'rs-customer-file-uploads-for-woocommerce'),
                        'yes'     => __('Yes (Enable Uploads)', 'rs-customer-file-uploads-for-woocommerce'),
                        'no'      => __('No (Disable Uploads)', 'rs-customer-file-uploads-for-woocommerce')
                    )
                ));

                woocommerce_wp_select(array(
                    'id'          => '_rsdduw_is_required',
                    'label'       => __('Mandatory Upload', 'rs-customer-file-uploads-for-woocommerce'),
                    'description' => __('Require file upload before adding this product to cart.', 'rs-customer-file-uploads-for-woocommerce'),
                    'desc_tip'    => true,
                    'options'     => array(
                        'default' => __('Use Global Default', 'rs-customer-file-uploads-for-woocommerce'),
                        'yes'     => __('Required', 'rs-customer-file-uploads-for-woocommerce'),
                        'no'      => __('Optional', 'rs-customer-file-uploads-for-woocommerce')
                    )
                ));

                woocommerce_wp_text_input(array(
                    'id'          => '_rsdduw_max_files',
                    'label'       => __('Max Files Allowed', 'rs-customer-file-uploads-for-woocommerce'),
                    'placeholder' => __('Global default', 'rs-customer-file-uploads-for-woocommerce'),
                    'type'        => 'number',
                    'custom_attributes' => array('step' => '1', 'min' => '1')
                ));

                woocommerce_wp_text_input(array(
                    'id'          => '_rsdduw_allowed_extensions',
                    'label'       => __('Allowed Extensions', 'rs-customer-file-uploads-for-woocommerce'),
                    'placeholder' => __('e.g. jpg, png, pdf (leave blank for global default)', 'rs-customer-file-uploads-for-woocommerce')
                ));

                woocommerce_wp_select(array(
                    'id'          => '_rsdduw_cropper_aspect_ratio',
                    'label'       => __('Cropper Aspect Ratio', 'rs-customer-file-uploads-for-woocommerce'),
                    'options'     => array(
                        'default' => __('Use Global Default', 'rs-customer-file-uploads-for-woocommerce'),
                        '1:1'     => __('1:1 (Square)', 'rs-customer-file-uploads-for-woocommerce'),
                        '4:3'     => __('4:3 Standard', 'rs-customer-file-uploads-for-woocommerce'),
                        '16:9'    => __('16:9 Widescreen', 'rs-customer-file-uploads-for-woocommerce'),
                        'free'    => __('Free Unconstrained', 'rs-customer-file-uploads-for-woocommerce')
                    )
                ));
                ?>
            </div>
        </div>
        <?php
    }

    public static function render_variation_data_fields($loop, $variation_data, $variation) {
        $variation_id = is_object($variation) && isset($variation->ID) ? $variation->ID : 0;
        $enable = $variation_id ? (get_post_meta($variation_id, '_rsdduw_enable_upload', true) ?: get_post_meta($variation_id, '_dduw_enable_upload', true)) : 'default';
        $required = $variation_id ? (get_post_meta($variation_id, '_rsdduw_is_required', true) ?: get_post_meta($variation_id, '_dduw_is_required', true)) : 'default';
        ?>
        <div class="rsdduw-variation-options" style="border-top:1px solid #eee; padding-top:8px; margin-top:8px;">
            <p class="form-row form-row-first">
                <label><?php esc_html_e('Uploads for this Variation', 'rs-customer-file-uploads-for-woocommerce'); ?></label>
                <select name="_rsdduw_var_enable_upload[<?php echo esc_attr($loop); ?>]">
                    <option value="default" <?php selected($enable ?: 'default', 'default'); ?>><?php esc_html_e('Use Product Default', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="yes" <?php selected($enable, 'yes'); ?>><?php esc_html_e('Enable Uploads', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="no" <?php selected($enable, 'no'); ?>><?php esc_html_e('Disable Uploads', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                </select>
            </p>
            <p class="form-row form-row-last">
                <label><?php esc_html_e('Mandatory for this Variation', 'rs-customer-file-uploads-for-woocommerce'); ?></label>
                <select name="_rsdduw_var_is_required[<?php echo esc_attr($loop); ?>]">
                    <option value="default" <?php selected($required ?: 'default', 'default'); ?>><?php esc_html_e('Use Product Default', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="yes" <?php selected($required, 'yes'); ?>><?php esc_html_e('Required', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                    <option value="no" <?php selected($required, 'no'); ?>><?php esc_html_e('Optional', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                </select>
            </p>
        </div>
        <?php
    }

    public static function save_variation_data($variation_id, $i) {
        if (!isset($_POST['woocommerce_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])), 'woocommerce_save_data')) {
            return;
        }

        if (!current_user_can('edit_post', $variation_id)) {
            return;
        }

        if (isset($_POST['_rsdduw_var_enable_upload'][$i])) {
            $enable = sanitize_text_field(wp_unslash($_POST['_rsdduw_var_enable_upload'][$i]));
            if (in_array($enable, array('default', 'yes', 'no'), true)) {
                update_post_meta($variation_id, '_rsdduw_enable_upload', $enable);
            }
        }
        if (isset($_POST['_rsdduw_var_is_required'][$i])) {
            $required = sanitize_text_field(wp_unslash($_POST['_rsdduw_var_is_required'][$i]));
            if (in_array($required, array('default', 'yes', 'no'), true)) {
                update_post_meta($variation_id, '_rsdduw_is_required', $required);
            }
        }
    }

    public static function add_variation_upload_data($data, $product, $variation) {
        $opts = self::get_effective_product_options($product->get_id(), $variation->get_id());
        $data['rsdduw_options'] = array(
            'is_enabled'         => !empty($opts['is_enabled_for_product']),
            'is_required'        => $opts['is_required'] === 'yes',
            'max_files'          => !empty($opts['max_files']) ? intval($opts['max_files']) : 1,
            'allowed_extensions' => $opts['allowed_extensions'],
            'aspect_ratio'       => !empty($opts['cropper_aspect_ratio']) ? $opts['cropper_aspect_ratio'] : '1:1'
        );
        return $data;
    }

    public static function save_product_meta($post_id) {
        if (!isset($_POST['woocommerce_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])), 'woocommerce_save_data')) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $enable     = isset($_POST['_rsdduw_enable_upload']) && is_scalar($_POST['_rsdduw_enable_upload']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_enable_upload'])) : 'default';
        $required   = isset($_POST['_rsdduw_is_required']) && is_scalar($_POST['_rsdduw_is_required']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_is_required'])) : 'default';
        $max_files  = isset($_POST['_rsdduw_max_files']) && is_scalar($_POST['_rsdduw_max_files']) ? max(1, absint($_POST['_rsdduw_max_files'])) : 0;
        $extensions = isset($_POST['_rsdduw_allowed_extensions']) && is_scalar($_POST['_rsdduw_allowed_extensions']) ? RSDDUW_Security::normalize_allowed_extensions(sanitize_text_field(wp_unslash($_POST['_rsdduw_allowed_extensions']))) : '';
        $ratio      = isset($_POST['_rsdduw_cropper_aspect_ratio']) && is_scalar($_POST['_rsdduw_cropper_aspect_ratio']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_cropper_aspect_ratio'])) : 'default';

        if (in_array($enable, array('default', 'yes', 'no'), true)) {
            update_post_meta($post_id, '_rsdduw_enable_upload', $enable);
        }
        if (in_array($required, array('default', 'yes', 'no'), true)) {
            update_post_meta($post_id, '_rsdduw_is_required', $required);
        }
        if ($max_files > 0) {
            update_post_meta($post_id, '_rsdduw_max_files', $max_files);
        } else {
            delete_post_meta($post_id, '_rsdduw_max_files');
        }
        if ($extensions !== '') {
            update_post_meta($post_id, '_rsdduw_allowed_extensions', $extensions);
        } else {
            delete_post_meta($post_id, '_rsdduw_allowed_extensions');
        }
        if (in_array($ratio, array('default', '1:1', '4:3', '16:9', 'free'), true)) {
            update_post_meta($post_id, '_rsdduw_cropper_aspect_ratio', $ratio);
        }
    }

    public static function get_effective_product_options($product_id, $variation_id = 0) {
        $options = RSDDUW_Settings::get_options();

        $meta_enable   = get_post_meta($product_id, '_rsdduw_enable_upload', true) ?: get_post_meta($product_id, '_dduw_enable_upload', true);
        $meta_required = get_post_meta($product_id, '_rsdduw_is_required', true) ?: get_post_meta($product_id, '_dduw_is_required', true);
        $meta_max      = get_post_meta($product_id, '_rsdduw_max_files', true) ?: get_post_meta($product_id, '_dduw_max_files', true);
        $meta_ext      = get_post_meta($product_id, '_rsdduw_allowed_extensions', true) ?: get_post_meta($product_id, '_dduw_allowed_extensions', true);
        $meta_ratio    = get_post_meta($product_id, '_rsdduw_cropper_aspect_ratio', true) ?: get_post_meta($product_id, '_dduw_cropper_aspect_ratio', true);

        // Check variation-level overrides
        if (!empty($variation_id)) {
            $var_enable   = get_post_meta($variation_id, '_rsdduw_enable_upload', true) ?: get_post_meta($variation_id, '_dduw_enable_upload', true);
            $var_required = get_post_meta($variation_id, '_rsdduw_is_required', true) ?: get_post_meta($variation_id, '_dduw_is_required', true);

            if (!empty($var_enable) && $var_enable !== 'default') {
                $meta_enable = $var_enable;
            }
            if (!empty($var_required) && $var_required !== 'default') {
                $meta_required = $var_required;
            }
        }

        if ($meta_enable === 'no') {
            $options['is_enabled_for_product'] = false;
        } elseif ($meta_enable === 'yes') {
            $options['is_enabled_for_product'] = true;
        } elseif (!empty($options['category_ids'])) {
            $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
            $options['is_enabled_for_product'] = !is_wp_error($product_categories) && (bool) array_intersect($options['category_ids'], array_map('absint', $product_categories));
        } else {
            $options['is_enabled_for_product'] = true;
        }

        if ($meta_required === 'yes') {
            $options['is_required'] = 'yes';
        } elseif ($meta_required === 'no') {
            $options['is_required'] = 'no';
        }

        if (!empty($meta_max) && intval($meta_max) > 0) {
            $options['max_files'] = intval($meta_max);
        }

        if (!empty($meta_ext)) {
            $options['allowed_extensions'] = RSDDUW_Security::normalize_allowed_extensions($meta_ext);
        }

        if (!empty($meta_ratio) && $meta_ratio !== 'default') {
            $options['cropper_aspect_ratio'] = sanitize_text_field($meta_ratio);
        }

        return apply_filters('rsdduw_effective_product_options', $options, $product_id, $variation_id);
    }

    public static function render_product_uploader_field() {
        global $product;
        if (!$product) {
            return;
        }

        $options = self::get_effective_product_options($product->get_id());

        // Do not render if disabled for this product
        if (isset($options['is_enabled_for_product']) && !$options['is_enabled_for_product']) {
            return;
        }

        $upload_session = RSDDUW_Security::create_upload_session($product->get_id());
        include RSDDUW_PATH . 'templates/uploader-field.php';
    }

    public static function validate_add_to_cart($passed, $product_id, $quantity, $variation_id = 0, $variations = array()) {
        $options = self::get_effective_product_options($product_id, $variation_id);
        
        if (isset($options['is_enabled_for_product']) && !$options['is_enabled_for_product']) {
            return $passed;
        }

        $required = $options['is_required'] === 'yes';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_files = isset($_POST['_rsdduw_uploaded_files']) ? wp_unslash($_POST['_rsdduw_uploaded_files']) : (isset($_POST['_dduw_uploaded_files']) ? wp_unslash($_POST['_dduw_uploaded_files']) : '');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $session_id = isset($_POST['_rsdduw_upload_session']) && is_scalar($_POST['_rsdduw_upload_session']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_upload_session'])) : (isset($_POST['_dduw_upload_session']) && is_scalar($_POST['_dduw_upload_session']) ? sanitize_text_field(wp_unslash($_POST['_dduw_upload_session'])) : '');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $session_token = isset($_POST['_rsdduw_upload_token']) && is_scalar($_POST['_rsdduw_upload_token']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_upload_token'])) : (isset($_POST['_dduw_upload_token']) && is_scalar($_POST['_dduw_upload_token']) ? sanitize_text_field(wp_unslash($_POST['_dduw_upload_token'])) : '');
        $max_files = $options['enable_multi_file'] === 'yes' ? max(1, absint($options['max_files'])) : 1;
        $uploaded = RSDDUW_Security::get_canonical_files($session_id, $session_token, $raw_files, $max_files);

        if ($uploaded === false) {
            wc_add_notice(__('One or more uploaded files are invalid or have expired. Please upload them again.', 'rs-customer-file-uploads-for-woocommerce'), 'error');
            return false;
        }

        $minimum = $required ? max(1, absint($options['min_files'])) : 0;
        if (count($uploaded) < $minimum) {
            wc_add_notice(__('Please upload a file before adding this item to your cart.', 'rs-customer-file-uploads-for-woocommerce'), 'error');
            return false;
        }

        return $passed;
    }

    public static function add_cart_item_data($cart_item_data, $product_id, $variation_id) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_files = isset($_POST['_rsdduw_uploaded_files']) ? wp_unslash($_POST['_rsdduw_uploaded_files']) : (isset($_POST['_dduw_uploaded_files']) ? wp_unslash($_POST['_dduw_uploaded_files']) : '');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $session_id = isset($_POST['_rsdduw_upload_session']) && is_scalar($_POST['_rsdduw_upload_session']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_upload_session'])) : (isset($_POST['_dduw_upload_session']) && is_scalar($_POST['_dduw_upload_session']) ? sanitize_text_field(wp_unslash($_POST['_dduw_upload_session'])) : '');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $session_token = isset($_POST['_rsdduw_upload_token']) && is_scalar($_POST['_rsdduw_upload_token']) ? sanitize_text_field(wp_unslash($_POST['_rsdduw_upload_token'])) : (isset($_POST['_dduw_upload_token']) && is_scalar($_POST['_dduw_upload_token']) ? sanitize_text_field(wp_unslash($_POST['_dduw_upload_token'])) : '');
        $options = self::get_effective_product_options($product_id, $variation_id);
        $max_files = $options['enable_multi_file'] === 'yes' ? max(1, absint($options['max_files'])) : 1;
        $uploaded = RSDDUW_Security::get_canonical_files($session_id, $session_token, $raw_files, $max_files);

        if ($uploaded !== false && !empty($uploaded)) {
            $cart_item_data['rsdduw_files']               = $uploaded;
            $cart_item_data['rsdduw_upload_session_id']    = $session_id;
            $cart_item_data['rsdduw_upload_session_token'] = $session_token;
            $cart_item_data['rsdduw_unique_key']           = wp_generate_uuid4();
        }

        return $cart_item_data;
    }

    public static function display_cart_item_data($item_data, $cart_item) {
        $files = !empty($cart_item['rsdduw_files']) && is_array($cart_item['rsdduw_files'])
            ? $cart_item['rsdduw_files']
            : (!empty($cart_item['dduw_files']) && is_array($cart_item['dduw_files']) ? $cart_item['dduw_files'] : array());

        if (!empty($files)) {
            $links = array();
            foreach ($files as $file) {
                if (empty($file['file_url']) || empty($file['original_name'])) {
                    continue;
                }
                $url  = esc_url($file['file_url']);
                $name = esc_html($file['original_name']);
                $links[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', $url, $name);
            }

            $item_data[] = array(
                'key'     => __('Uploaded File(s)', 'rs-customer-file-uploads-for-woocommerce'),
                'value'   => implode('<br>', $links),
                'display' => ''
            );
        }
        return $item_data;
    }

    public static function save_order_line_item_meta($item, $cart_item_key, $values, $order) {
        $files = !empty($values['rsdduw_files']) && is_array($values['rsdduw_files'])
            ? $values['rsdduw_files']
            : (!empty($values['dduw_files']) && is_array($values['dduw_files']) ? $values['dduw_files'] : array());

        if (!empty($files)) {
            $session_id = !empty($values['rsdduw_upload_session_id']) ? $values['rsdduw_upload_session_id'] : (!empty($values['dduw_upload_session_id']) ? $values['dduw_upload_session_id'] : '');
            $session_token = !empty($values['rsdduw_upload_session_token']) ? $values['rsdduw_upload_session_token'] : (!empty($values['dduw_upload_session_token']) ? $values['dduw_upload_session_token'] : '');
            $product_id = $item->get_product_id();
            $product_options = self::get_effective_product_options($product_id);
            $max_files = $product_options['enable_multi_file'] === 'yes' ? max(1, absint($product_options['max_files'])) : 1;
            $verified_files = RSDDUW_Security::get_canonical_files($session_id, $session_token, $files, $max_files);
            if ($verified_files === false) {
                return;
            }

            $temp_dir   = RSDDUW_Security::get_temp_dir();
            $orders_dir = RSDDUW_Security::get_orders_dir() . $order->get_id() . '/';

            if (!file_exists($orders_dir) && !wp_mkdir_p($orders_dir)) {
                return;
            }
            RSDDUW_Security::init_directories();
            @file_put_contents($orders_dir . 'index.php', "<?php // Silence is golden\n");

            $final_files = array();
            foreach ($verified_files as $file) {
                $temp_filename = basename($file['temp_filename']);
                $src_path      = $temp_dir . $temp_filename;

                if (RSDDUW_Security::is_safe_temp_filename($temp_filename) && is_file($src_path)) {
                    $dest_filename = wp_unique_filename($orders_dir, RSDDUW_Security::sanitize_file_name($file['original_name']));
                    $dest_path     = $orders_dir . $dest_filename;

                    global $wp_filesystem;
                    if (empty($wp_filesystem)) {
                        require_once ABSPATH . 'wp-admin/includes/file.php';
                        WP_Filesystem();
                    }

                    $moved = false;
                    if (!empty($wp_filesystem)) {
                        $moved = $wp_filesystem->move($src_path, $dest_path, true);
                    }
                    if (!$moved && is_file($src_path)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, Generic.PHP.NoSilencedErrors.Discouraged
                        $moved = @rename($src_path, $dest_path);
                        if (!$moved) {
                            // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
                            $moved = @copy($src_path, $dest_path);
                            if ($moved) {
                                wp_delete_file($src_path);
                            }
                        }
                    }

                    if ($moved && is_file($dest_path)) {
                        $final_files[] = array(
                            'original_name' => $file['original_name'],
                            'filename'      => $dest_filename,
                            'file_url'      => RSDDUW_Security::get_secure_download_url('orders/' . $order->get_id() . '/' . $dest_filename),
                            'file_path'     => 'orders/' . $order->get_id() . '/' . $dest_filename,
                            'size_formatted'=> size_format(filesize($dest_path)),
                            'status'        => 'pending',
                            'admin_note'    => '',
                            'updated_at'    => time()
                        );
                    }
                }
            }

            if (!empty($final_files)) {
                $item->add_meta_data('_rsdduw_order_files', $final_files, true);

                $display_links = array();
                foreach ($final_files as $f) {
                    $display_links[] = $f['original_name'] . ' (' . $f['file_url'] . ')';
                }
                $item->add_meta_data(__('Uploaded Customer File', 'rs-customer-file-uploads-for-woocommerce'), implode(', ', $display_links));
                RSDDUW_Security::delete_upload_session($session_id);
                delete_transient('rsdduw_pending_artwork_count');

                do_action('rsdduw_files_attached_to_order', $order, $item, $final_files);
            }
        }
    }

    public static function display_order_item_file_in_emails($item_name, $item) {
        $files = $item->get_meta('_rsdduw_order_files');
        if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
            $files = $item->get_meta('_dduw_order_files');
        }
        if (!empty($files) && is_array($files)) {
            $html = '<br><small><strong>' . __('Uploaded Files:', 'rs-customer-file-uploads-for-woocommerce') . '</strong><br>';
            foreach ($files as $f) {
                $html .= sprintf('&bull; <a href="%s" target="_blank">%s</a><br>', esc_url($f['file_url']), esc_html($f['original_name']));
            }
            $html .= '</small>';
            $item_name .= $html;
        }
        return $item_name;
    }

    public static function on_remove_cart_item($cart_item_key, $cart) {
        $removed = isset($cart->removed_cart_contents[$cart_item_key]) ? $cart->removed_cart_contents[$cart_item_key] : array();
        $files = !empty($removed['rsdduw_files']) ? $removed['rsdduw_files'] : (!empty($removed['dduw_files']) ? $removed['dduw_files'] : array());

        if (!empty($files) && is_array($files)) {
            $temp_dir = RSDDUW_Security::get_temp_dir();
            foreach ($files as $file) {
                if (!empty($file['temp_filename'])) {
                    $filename = basename($file['temp_filename']);
                    $path = $temp_dir . $filename;
                    if (RSDDUW_Security::is_safe_temp_filename($filename) && file_exists($path)) {
                        wp_delete_file($path);
                    }
                }
            }
            $session_id = !empty($removed['rsdduw_upload_session_id']) ? $removed['rsdduw_upload_session_id'] : (!empty($removed['dduw_upload_session_id']) ? $removed['dduw_upload_session_id'] : '');
            if (!empty($session_id)) {
                RSDDUW_Security::delete_upload_session($session_id);
            }
        }
    }

    public static function register_privacy_exporter($exporters) {
        $exporters['rsdduw-customer-uploads'] = array(
            'exporter_friendly_name' => __('Customer File Uploads', 'rs-customer-file-uploads-for-woocommerce'),
            'callback'               => array(__CLASS__, 'privacy_exporter_callback'),
        );
        return $exporters;
    }

    public static function privacy_exporter_callback($email_address, $page = 1) {
        $data_to_export = array();
        if (!function_exists('wc_get_orders')) {
            return array('data' => array(), 'done' => true);
        }

        $orders = wc_get_orders(array(
            'billing_email' => $email_address,
            'limit'         => 10,
            'page'          => $page,
        ));

        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $files = $item->get_meta('_rsdduw_order_files');
                if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
                    $files = $item->get_meta('_dduw_order_files');
                }
                if (!empty($files) && is_array($files)) {
                    $file_names = array();
                    foreach ($files as $f) {
                        $file_names[] = $f['original_name'] . ' (' . $f['file_url'] . ')';
                    }
                    $data_to_export[] = array(
                        'group_id'    => 'rsdduw_uploads',
                        'group_label' => __('Customer File Uploads', 'rs-customer-file-uploads-for-woocommerce'),
                        'item_id'     => 'order-' . $order->get_id() . '-item-' . $item->get_id(),
                        'data'        => array(
                            array(
                                /* translators: %s: order number */
                                'name'  => sprintf(__('Order #%s File Uploads', 'rs-customer-file-uploads-for-woocommerce'), $order->get_order_number()),
                                'value' => implode('; ', $file_names),
                            ),
                        ),
                    );
                }
            }
        }

        return array(
            'data' => $data_to_export,
            'done' => count($orders) < 10,
        );
    }

    public static function register_privacy_eraser($erasers) {
        $erasers['rsdduw-customer-uploads'] = array(
            'eraser_friendly_name' => __('Customer File Uploads', 'rs-customer-file-uploads-for-woocommerce'),
            'callback'             => array(__CLASS__, 'privacy_eraser_callback'),
        );
        return $erasers;
    }

    public static function privacy_eraser_callback($email_address, $page = 1) {
        $items_removed = 0;
        if (!function_exists('wc_get_orders')) {
            return array('items_removed' => 0, 'items_retained' => false, 'messages' => array(), 'done' => true);
        }

        $orders = wc_get_orders(array(
            'billing_email' => $email_address,
            'limit'         => 10,
            'page'          => $page,
        ));

        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $files = $item->get_meta('_rsdduw_order_files');
                if (empty($files) && is_array($item->get_meta('_dduw_order_files'))) {
                    $files = $item->get_meta('_dduw_order_files');
                }
                if (!empty($files) && is_array($files)) {
                    foreach ($files as $f) {
                        $resolved_path = RSDDUW_Security::resolve_stored_file_path($f);
                        if ($resolved_path && is_file($resolved_path)) {
                            wp_delete_file($resolved_path);
                        }
                    }
                    $item->delete_meta_data('_rsdduw_order_files');
                    $item->delete_meta_data('_dduw_order_files');
                    $item->save();
                    $items_removed++;
                }
            }
        }

        return array(
            'items_removed'  => $items_removed,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => count($orders) < 10,
        );
    }
}
