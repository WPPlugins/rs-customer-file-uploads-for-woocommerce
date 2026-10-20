<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Settings {

    private static $option_key = 'rsdduw_options';

    public static function get_options() {
        $defaults = array(
            'allowed_extensions'    => 'jpg, jpeg, png, pdf',
            'max_file_size_mb'      => 32,
            'is_required'           => 'no',
            'dropzone_title'        => 'Drag & Drop files here or click to browse',
            'dropzone_subtitle'     => 'Supports JPG, PNG, PDF up to 32MB',
            'dropzone_accent_color' => '#2563eb',
            'category_ids'          => array(),
            'enable_cropper'        => 'no',
            'cropper_aspect_ratio'  => '1:1',
            'cropper_max_width'     => 2048,
            'cropper_max_height'    => 2048,
            'cropper_output_format' => 'image/jpeg',
            'cropper_quality'       => 0.90,
            'enable_multi_file'     => 'yes',
            'min_files'             => 1,
            'max_files'             => 3,
            'enable_surcharge'      => 'no',
            'surcharge_type'        => 'flat', // 'flat' or 'percent'
            'surcharge_amount'      => 0.00,
            'surcharge_label'       => 'Custom File Upload Fee',
            'enable_chunking'       => 'yes',
            'chunk_size_mb'         => 2
        );

        $saved = get_option(self::$option_key);
        if ($saved === false) {
            // Check legacy option during migration window
            $saved = get_option('dduw_options', array());
        }
        $options = wp_parse_args(is_array($saved) ? $saved : array(), $defaults);
        $options['allowed_extensions'] = RSDDUW_Security::normalize_allowed_extensions($options['allowed_extensions']);
        $options['category_ids'] = !empty($options['category_ids']) && is_array($options['category_ids']) ? array_values(array_filter(array_map('absint', $options['category_ids']))) : array();
        $options['dropzone_accent_color'] = sanitize_hex_color($options['dropzone_accent_color']) ?: '#2563eb';
        $options['max_file_size_mb'] = max(1, absint($options['max_file_size_mb']));
        $options['is_required'] = $options['is_required'] === 'yes' ? 'yes' : 'no';
        $options['enable_cropper'] = ($options['enable_cropper'] === 'yes') ? 'yes' : 'no';
        $options['enable_multi_file'] = $options['enable_multi_file'] === 'yes' ? 'yes' : 'no';
        $options['enable_surcharge'] = ($options['enable_surcharge'] === 'yes') ? 'yes' : 'no';
        $options['enable_chunking'] = $options['enable_chunking'] === 'yes' ? 'yes' : 'no';
        $options['min_files'] = max(1, absint($options['min_files']));
        $options['max_files'] = min(50, max($options['min_files'], absint($options['max_files'])));
        $options['surcharge_type'] = in_array($options['surcharge_type'], array('flat', 'percent'), true) ? $options['surcharge_type'] : 'flat';
        $options['surcharge_amount'] = max(0, floatval($options['surcharge_amount']));
        $options['cropper_output_format'] = in_array($options['cropper_output_format'], array('image/jpeg', 'image/png', 'image/webp'), true) ? $options['cropper_output_format'] : 'image/jpeg';
        $options['cropper_quality'] = max(0.1, min(1.0, (float) $options['cropper_quality']));

        return apply_filters('rsdduw_settings_options', $options);
    }

    /**
     * Return a sanitized, frontend-safe subset of options.
     */
    public static function get_public_options($options = null) {
        if ($options === null) {
            $options = self::get_options();
        }

        $public_keys = array(
            'allowed_extensions',
            'max_file_size_mb',
            'is_required',
            'dropzone_title',
            'dropzone_subtitle',
            'dropzone_accent_color',
            'enable_cropper',
            'cropper_aspect_ratio',
            'cropper_max_width',
            'cropper_max_height',
            'cropper_output_format',
            'cropper_quality',
            'enable_multi_file',
            'min_files',
            'max_files',
            'enable_chunking',
            'chunk_size_mb'
        );

        $public = array();
        foreach ($public_keys as $key) {
            if (array_key_exists($key, $options)) {
                $public[$key] = $options[$key];
            }
        }

        return apply_filters('rsdduw_public_frontend_options', $public, $options);
    }

    public static function register_menu() {
        add_submenu_page(
            'woocommerce',
            __('File Upload Settings', 'rs-customer-file-uploads-for-woocommerce'),
            __('File Uploads', 'rs-customer-file-uploads-for-woocommerce'),
            'manage_woocommerce',
            'rsdduw-settings',
            array(__CLASS__, 'render_settings_page')
        );
    }

    public static function init_settings() {
        register_setting('rsdduw_settings_group', self::$option_key, array(
            'type'              => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize_options'),
        ));
    }

    public static function sanitize_options($input) {
        if (!is_array($input)) {
            return self::get_options();
        }

        $current   = self::get_options();
        $tab       = isset($input['rsdduw_tab']) ? sanitize_key($input['rsdduw_tab']) : '';
        $sanitized = $current;

        // General Tab
        if ($tab === 'general' || empty($tab)) {
            if (isset($input['allowed_extensions'])) {
                $sanitized['allowed_extensions'] = RSDDUW_Security::normalize_allowed_extensions(sanitize_text_field($input['allowed_extensions']));
            }
            if (isset($input['max_file_size_mb'])) {
                $sanitized['max_file_size_mb'] = max(1, min(1024, absint($input['max_file_size_mb'])));
            }
            if ($tab === 'general' || isset($input['is_required'])) {
                $sanitized['is_required'] = (!empty($input['is_required']) && in_array($input['is_required'], array('yes', '1', 1, true), true)) ? 'yes' : 'no';
            }
            if (isset($input['dropzone_title'])) {
                $sanitized['dropzone_title'] = sanitize_text_field($input['dropzone_title']);
            }
            if (isset($input['dropzone_subtitle'])) {
                $sanitized['dropzone_subtitle'] = sanitize_text_field($input['dropzone_subtitle']);
            }
            if (isset($input['dropzone_accent_color'])) {
                $color = sanitize_hex_color($input['dropzone_accent_color']);
                $sanitized['dropzone_accent_color'] = $color ? $color : '#2563eb';
            }
            if ($tab === 'general' || isset($input['category_ids'])) {
                $sanitized['category_ids'] = (!empty($input['category_ids']) && is_array($input['category_ids'])) ? array_values(array_filter(array_map('absint', $input['category_ids']))) : array();
            }
        }

        // Features Tab (Cropper, Multi-file, Surcharge, Chunking)
        if ($tab === 'features' || empty($tab)) {
            if ($tab === 'features' || isset($input['enable_cropper'])) {
                $sanitized['enable_cropper'] = (!empty($input['enable_cropper']) && in_array($input['enable_cropper'], array('yes', '1', 1, true), true)) ? 'yes' : 'no';
            }
            if (isset($input['cropper_aspect_ratio'])) {
                $aspect = sanitize_text_field($input['cropper_aspect_ratio']);
                $sanitized['cropper_aspect_ratio'] = in_array($aspect, array('1:1', '4:3', '16:9', 'free'), true) ? $aspect : '1:1';
            }
            if (isset($input['cropper_max_width'])) {
                $sanitized['cropper_max_width'] = max(100, min(10000, absint($input['cropper_max_width'])));
            }
            if (isset($input['cropper_max_height'])) {
                $sanitized['cropper_max_height'] = max(100, min(10000, absint($input['cropper_max_height'])));
            }
            if (isset($input['cropper_output_format'])) {
                $fmt = sanitize_mime_type($input['cropper_output_format']);
                $sanitized['cropper_output_format'] = in_array($fmt, array('image/jpeg', 'image/png', 'image/webp'), true) ? $fmt : 'image/jpeg';
            }
            if (isset($input['cropper_quality'])) {
                $sanitized['cropper_quality'] = max(0.1, min(1.0, floatval($input['cropper_quality'])));
            }
            if ($tab === 'features' || isset($input['enable_multi_file'])) {
                $sanitized['enable_multi_file'] = (!empty($input['enable_multi_file']) && in_array($input['enable_multi_file'], array('yes', '1', 1, true), true)) ? 'yes' : 'no';
            }
            if (isset($input['min_files'])) {
                $sanitized['min_files'] = max(1, absint($input['min_files']));
            }
            if (isset($input['max_files'])) {
                $sanitized['max_files'] = min(50, max(1, absint($input['max_files'])));
            }
            if ($tab === 'features' || isset($input['enable_surcharge'])) {
                $sanitized['enable_surcharge'] = (!empty($input['enable_surcharge']) && in_array($input['enable_surcharge'], array('yes', '1', 1, true), true)) ? 'yes' : 'no';
            }
            if (isset($input['surcharge_type'])) {
                $type = sanitize_key($input['surcharge_type']);
                $sanitized['surcharge_type'] = in_array($type, array('flat', 'percent'), true) ? $type : 'flat';
            }
            if (isset($input['surcharge_amount'])) {
                $sanitized['surcharge_amount'] = max(0, floatval($input['surcharge_amount']));
            }
            if (isset($input['surcharge_label'])) {
                $sanitized['surcharge_label'] = sanitize_text_field($input['surcharge_label']);
            }
            if ($tab === 'features' || isset($input['enable_chunking'])) {
                $sanitized['enable_chunking'] = (!empty($input['enable_chunking']) && in_array($input['enable_chunking'], array('yes', '1', 1, true), true)) ? 'yes' : 'no';
            }
            if (isset($input['chunk_size_mb'])) {
                $sanitized['chunk_size_mb'] = max(1, min(100, absint($input['chunk_size_mb'])));
            }
        }

        return $sanitized;
    }

    public static function render_settings_page() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'rs-customer-file-uploads-for-woocommerce'));
        }

        if (isset($_POST['rsdduw_save_settings'])) {
            check_admin_referer('rsdduw_save_options_nonce');
            if (!current_user_can('manage_woocommerce')) {
                wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'rs-customer-file-uploads-for-woocommerce'));
            }
            $options = self::sanitize_options(wp_unslash($_POST));
            update_option(self::$option_key, $options);

            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully!', 'rs-customer-file-uploads-for-woocommerce') . '</p></div>';
        }

        $opts = self::get_options();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
        if (!in_array($active_tab, array('general', 'features'), true)) {
            $active_tab = 'general';
        }

        // Check checklist steps
        $step1_done = !empty($opts['allowed_extensions']) && !empty($opts['max_file_size_mb']);
        $step2_done = !empty($opts['dropzone_title']) && !empty($opts['dropzone_accent_color']);
        $step3_done = ($opts['enable_cropper'] === 'yes' || $opts['enable_surcharge'] === 'yes');
        ?>
        <div class="wrap rsdduw-settings-wrap">
            <h1><?php esc_html_e('RS Customer File Uploads for WooCommerce', 'rs-customer-file-uploads-for-woocommerce'); ?></h1>
            <p class="description"><?php esc_html_e('High-performance drag-and-drop uploader with chunked transfers, image cropping, and dynamic artwork fees.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>

            <!-- 3-Step Setup Checklist -->
            <div class="rsdduw-checklist-card">
                <div class="rsdduw-checklist-header">
                    <h3>🚀 <?php esc_html_e('Getting Started Checklist', 'rs-customer-file-uploads-for-woocommerce'); ?></h3>
                    <?php /* translators: %d: number of completed steps */ ?>
                    <span style="font-size:12px; color:#64748b;"><?php printf(esc_html__('%d of 3 completed', 'rs-customer-file-uploads-for-woocommerce'), ($step1_done ? 1 : 0) + ($step2_done ? 1 : 0) + ($step3_done ? 1 : 0)); ?></span>
                </div>
                <div class="rsdduw-checklist-grid">
                    <div class="rsdduw-check-step <?php echo $step1_done ? 'completed' : ''; ?>">
                        <span class="rsdduw-check-icon"><?php echo $step1_done ? '✅' : '⚪'; ?></span>
                        <div>
                            <strong><?php esc_html_e('1. File Types & Limits', 'rs-customer-file-uploads-for-woocommerce'); ?></strong>
                            <span><?php esc_html_e('JPG, PNG, PDF allowed up to 32MB', 'rs-customer-file-uploads-for-woocommerce'); ?></span>
                        </div>
                    </div>
                    <div class="rsdduw-check-step <?php echo $step2_done ? 'completed' : ''; ?>">
                        <span class="rsdduw-check-icon"><?php echo $step2_done ? '✅' : '⚪'; ?></span>
                        <div>
                            <strong><?php esc_html_e('2. Dropzone Styling', 'rs-customer-file-uploads-for-woocommerce'); ?></strong>
                            <span><?php esc_html_e('Custom title and store accent color', 'rs-customer-file-uploads-for-woocommerce'); ?></span>
                        </div>
                    </div>
                    <div class="rsdduw-check-step <?php echo $step3_done ? 'completed' : ''; ?>">
                        <span class="rsdduw-check-icon"><?php echo $step3_done ? '✅' : '⚪'; ?></span>
                        <div>
                            <strong><?php esc_html_e('3. Cropper & Surcharges', 'rs-customer-file-uploads-for-woocommerce'); ?></strong>
                            <span><?php echo $step3_done ? esc_html__('Cropper or Surcharges Enabled', 'rs-customer-file-uploads-for-woocommerce') : esc_html__('Configure Image Cropper & Surcharges', 'rs-customer-file-uploads-for-woocommerce'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <h2 class="nav-tab-wrapper">
                <a href="?page=rsdduw-settings&tab=general" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('General Settings', 'rs-customer-file-uploads-for-woocommerce'); ?></a>
                <a href="?page=rsdduw-settings&tab=features" class="nav-tab <?php echo $active_tab === 'features' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Cropper & Surcharges', 'rs-customer-file-uploads-for-woocommerce'); ?></a>
            </h2>

            <form method="post" action="">
                <?php wp_nonce_field('rsdduw_save_options_nonce'); ?>
                <input type="hidden" name="rsdduw_tab" value="<?php echo esc_attr($active_tab); ?>" />

                <?php if ($active_tab === 'general'): ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="allowed_extensions"><?php esc_html_e('Allowed Extensions', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="allowed_extensions" name="allowed_extensions" value="<?php echo esc_attr($opts['allowed_extensions']); ?>" class="regular-text" />
                                <p class="description"><?php esc_html_e('Comma-separated list (e.g. jpg, png, pdf, psd, ai, zip).', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="max_file_size_mb"><?php esc_html_e('Max File Size (MB)', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                            <input type="number" id="max_file_size_mb" name="max_file_size_mb" value="<?php echo esc_attr($opts['max_file_size_mb']); ?>" min="1" class="small-text" /> <?php echo esc_html__('MB', 'rs-customer-file-uploads-for-woocommerce'); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Mandatory Upload', 'rs-customer-file-uploads-for-woocommerce'); ?></th>
                            <td>
                                <label for="is_required">
                                    <input type="checkbox" id="is_required" name="is_required" value="1" <?php checked($opts['is_required'], 'yes'); ?> />
                                    <?php esc_html_e('Require customers to upload a file before adding to cart by default', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dropzone_title"><?php esc_html_e('Dropzone Main Title', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="dropzone_title" name="dropzone_title" value="<?php echo esc_attr($opts['dropzone_title']); ?>" class="large-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dropzone_subtitle"><?php esc_html_e('Dropzone Subtitle', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="dropzone_subtitle" name="dropzone_subtitle" value="<?php echo esc_attr($opts['dropzone_subtitle']); ?>" class="large-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="dropzone_accent_color"><?php esc_html_e('Primary Accent Color', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="color" id="dropzone_accent_color" name="dropzone_accent_color" value="<?php echo esc_attr($opts['dropzone_accent_color']); ?>" />
                                <p class="description"><?php esc_html_e('Controls dropzone focus state, hover borders, and progress bar fill.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="category_ids"><?php esc_html_e('Product Categories', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <select id="category_ids" name="category_ids[]" multiple size="6" class="regular-text">
                                    <?php
                                    $categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
                                    if (!is_wp_error($categories)) :
                                        foreach ($categories as $category) :
                                    ?>
                                        <option value="<?php echo esc_attr($category->term_id); ?>" <?php selected(in_array((int) $category->term_id, $opts['category_ids'], true), true); ?>><?php echo esc_html($category->name); ?></option>
                                    <?php
                                        endforeach;
                                    endif;
                                    ?>
                                </select>
                                <p class="description"><?php esc_html_e('Limit the uploader to selected categories. Leave empty to enable it for all products unless disabled per product.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Chunked Uploads (Large Files)', 'rs-customer-file-uploads-for-woocommerce'); ?></th>
                            <td>
                                <label for="enable_chunking">
                                    <input type="checkbox" id="enable_chunking" name="enable_chunking" value="1" <?php checked($opts['enable_chunking'], 'yes'); ?> />
                                    <?php
                                    /* translators: %d: chunk size in megabytes */
                                    printf(esc_html__('Slice large files into chunks of up to %d MB to prevent server timeouts', 'rs-customer-file-uploads-for-woocommerce'), absint($opts['chunk_size_mb']));
                                    ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Storage & Privacy', 'rs-customer-file-uploads-for-woocommerce'); ?></th>
                            <td>
                                <?php
                                $storage_dir = RSDDUW_Security::get_upload_dir();
                                $is_outside  = RSDDUW_Security::is_storage_outside_webroot();
                                ?>
                                <p style="margin-top:0; margin-bottom:8px;">
                                    <?php if ($is_outside) : ?>
                                        <span style="display:inline-block; padding:4px 10px; background:#dcfce7; color:#15803d; border:1px solid #86efac; border-radius:6px; font-weight:600; font-size:12px;">
                                            🛡️ <?php esc_html_e('Protected Storage: Outside Web Root (Safe on Nginx, Apache & IIS)', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                        </span>
                                    <?php else : ?>
                                        <span style="display:inline-block; padding:4px 10px; background:#fef3c7; color:#92400e; border:1px solid #fde68a; border-radius:6px; font-weight:600; font-size:12px;">
                                            🔒 <?php esc_html_e('Protected Storage: Cryptographically Salted Private Directory', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                        </span>
                                    <?php endif; ?>
                                </p>
                                <code style="display:inline-block; padding:6px 10px; background:#f1f5f9; border:1px solid #cbd5e1; border-radius:4px;"><?php echo esc_html($storage_dir); ?></code>
                                <p class="description">
                                    <?php esc_html_e('Customer uploads are isolated from direct HTTP access and can only be downloaded through authorized, cryptographically signed URLs or by store administrators.', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>

                <?php else: ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <?php esc_html_e('Enable Image Cropper', 'rs-customer-file-uploads-for-woocommerce'); ?>
                            </th>
                            <td>
                                <label for="enable_cropper">
                                    <input type="checkbox" id="enable_cropper" name="enable_cropper" value="1" <?php checked($opts['enable_cropper'], 'yes'); ?> />
                                    <?php esc_html_e('Allow customers to crop, rotate, and zoom uploaded images in browser before uploading', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cropper_aspect_ratio"><?php esc_html_e('Default Aspect Ratio', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="cropper_aspect_ratio" name="cropper_aspect_ratio" value="<?php echo esc_attr($opts['cropper_aspect_ratio']); ?>" class="small-text" placeholder="1:1" />
                                <p class="description"><?php esc_html_e('Default aspect ratio preset (e.g. 1:1, 4:3, 16:9, or free).', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cropper_max_width"><?php esc_html_e('Max Cropped Dimensions', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="number" id="cropper_max_width" name="cropper_max_width" value="<?php echo esc_attr($opts['cropper_max_width']); ?>" class="small-text" placeholder="2048" /> <?php echo esc_html__('W', 'rs-customer-file-uploads-for-woocommerce'); ?> &times; 
                                <input type="number" id="cropper_max_height" name="cropper_max_height" value="<?php echo esc_attr($opts['cropper_max_height']); ?>" class="small-text" placeholder="2048" /> <?php echo esc_html__('H (px)', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                <p class="description"><?php esc_html_e('Automatically resizes exported canvas images to save server disk space.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Multi-File Uploads', 'rs-customer-file-uploads-for-woocommerce'); ?></th>
                            <td>
                                <label for="enable_multi_file">
                                    <input type="checkbox" id="enable_multi_file" name="enable_multi_file" value="1" <?php checked($opts['enable_multi_file'], 'yes'); ?> />
                                    <?php esc_html_e('Allow customers to upload multiple files per item', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="max_files"><?php esc_html_e('Max Files Allowed', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="number" id="max_files" name="max_files" value="<?php echo esc_attr($opts['max_files']); ?>" min="1" max="50" class="small-text" />
                                <p class="description"><?php esc_html_e('Maximum number of simultaneous files customers can upload per product.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php esc_html_e('Upload Surcharge Fee', 'rs-customer-file-uploads-for-woocommerce'); ?>
                            </th>
                            <td>
                                <label for="enable_surcharge">
                                    <input type="checkbox" id="enable_surcharge" name="enable_surcharge" value="1" <?php checked($opts['enable_surcharge'], 'yes'); ?> />
                                    <?php esc_html_e('Add custom surcharge fee to cart when files are uploaded (monetize file preparation)', 'rs-customer-file-uploads-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="surcharge_amount"><?php esc_html_e('Fee Amount & Type', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="number" step="0.01" id="surcharge_amount" name="surcharge_amount" value="<?php echo esc_attr($opts['surcharge_amount']); ?>" class="small-text" />
                                <select name="surcharge_type" id="surcharge_type">
                                    <option value="flat" <?php selected($opts['surcharge_type'], 'flat'); ?>><?php esc_html_e('Flat Amount ($)', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                                    <option value="percent" <?php selected($opts['surcharge_type'], 'percent'); ?>><?php esc_html_e('Percentage (%)', 'rs-customer-file-uploads-for-woocommerce'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Note: Flat fee is applied per uploaded file across all cart items.', 'rs-customer-file-uploads-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="surcharge_label"><?php esc_html_e('Fee Label in Cart', 'rs-customer-file-uploads-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="surcharge_label" name="surcharge_label" value="<?php echo esc_attr($opts['surcharge_label']); ?>" class="regular-text" />
                            </td>
                        </tr>
                    </table>
                <?php endif; ?>

                <?php submit_button(__('Save Changes', 'rs-customer-file-uploads-for-woocommerce'), 'primary', 'rsdduw_save_settings'); ?>
            </form>
        </div>
        <?php
    }
}
