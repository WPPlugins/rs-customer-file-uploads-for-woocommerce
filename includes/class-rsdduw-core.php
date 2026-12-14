<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Core {

    private static $instance = null;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Init Security & Proxy Handler
        RSDDUW_Security::init_directories();
        add_action('init', array('RSDDUW_Security', 'handle_secure_download'));

        // Init Components
        RSDDUW_Uploader::init();
        RSDDUW_WooCommerce::init();
        RSDDUW_Surcharge::init();
        RSDDUW_Admin_Order::init();
        RSDDUW_Workflow::init();

        if (is_admin()) {
            add_action('admin_menu', array('RSDDUW_Settings', 'register_menu'));
            add_action('admin_init', array('RSDDUW_Settings', 'init_settings'));
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
            add_filter('plugin_action_links_' . plugin_basename(RSDDUW_PLUGIN_FILE), array($this, 'add_plugin_action_links'));
        }

        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
    }

    public function add_plugin_action_links($links) {
        $upgrade_url = add_query_arg(array(
            'utm_source'   => 'free_plugin',
            'utm_medium'   => 'plugin_row',
            'utm_campaign' => 'upgrade',
        ), 'https://wp.therssoftware.com/plugins/drag-drop-file-upload/');

        $custom_links = array(
            '<a href="' . esc_url(admin_url('admin.php?page=rsdduw-settings')) . '">' . esc_html__('Settings', 'rs-customer-file-uploads-for-woocommerce') . '</a>',
            '<a href="' . esc_url($upgrade_url) . '" target="_blank" rel="noopener noreferrer" style="color:#16a34a;font-weight:700;">⭐ ' . esc_html__('Upgrade to Pro', 'rs-customer-file-uploads-for-woocommerce') . '</a>',
        );
        return array_merge($custom_links, $links);
    }

    public function enqueue_frontend_assets() {
        $is_upload_page = (function_exists('is_product') && is_product())
            || (function_exists('is_cart') && is_cart())
            || (function_exists('is_checkout') && is_checkout());
        $is_account_page = function_exists('is_account_page') && is_account_page();
        if (!$is_upload_page && !$is_account_page) {
            return;
        }

        global $product;
        if (function_exists('is_product') && is_product() && is_a($product, 'WC_Product')) {
            $opts = RSDDUW_WooCommerce::get_effective_product_options($product->get_id());
            if (isset($opts['is_enabled_for_product']) && !$opts['is_enabled_for_product']) {
                return;
            }
        } else {
            $opts = RSDDUW_Settings::get_options();
        }

        // Enqueue Styles & Scripts
        wp_enqueue_style('rsdduw-frontend-style', RSDDUW_URL . 'assets/css/rsdduw-frontend.css', array(), RSDDUW_VERSION);
        
        $accent = !empty($opts['dropzone_accent_color']) ? esc_attr($opts['dropzone_accent_color']) : '#2563eb';
        $custom_css = ":root { --rsdduw-accent: {$accent}; }";
        wp_add_inline_style('rsdduw-frontend-style', $custom_css);

        // Enqueue cropper only if feature is enabled
        if ($opts['enable_cropper'] === 'yes') {
            wp_enqueue_script('rsdduw-cropper-js', RSDDUW_URL . 'assets/js/rsdduw-cropper.min.js', array(), RSDDUW_VERSION, array('strategy' => 'defer', 'in_footer' => true));
        }

        wp_enqueue_script('rsdduw-frontend-js', RSDDUW_URL . 'assets/js/rsdduw-frontend.js', array('jquery'), RSDDUW_VERSION, array('strategy' => 'defer', 'in_footer' => true));

        $public_opts = RSDDUW_Settings::get_public_options($opts);

        wp_localize_script('rsdduw-frontend-js', 'rsdduw_params', array(
            'ajax_url'            => admin_url('admin-ajax.php'),
            'nonce'               => wp_create_nonce('rsdduw_frontend_nonce'),
            'options'             => $public_opts,
            'i18n'                => array(
                'uploading'       => __('Uploading...', 'rs-customer-file-uploads-for-woocommerce'),
                'upload_complete' => __('Upload Complete!', 'rs-customer-file-uploads-for-woocommerce'),
                'file_too_large'  => __('File exceeds maximum allowed size.', 'rs-customer-file-uploads-for-woocommerce'),
                'invalid_type'    => __('Invalid file extension.', 'rs-customer-file-uploads-for-woocommerce'),
                /* translators: %d: maximum number of files */
                'maximum_files'   => __('Maximum %d file(s) allowed.', 'rs-customer-file-uploads-for-woocommerce'),
                'upload_failed'   => __('Upload failed.', 'rs-customer-file-uploads-for-woocommerce'),
                'request_failed'  => __('Upload request failed. Retrying...', 'rs-customer-file-uploads-for-woocommerce'),
                'retrying'        => __('Retrying...', 'rs-customer-file-uploads-for-woocommerce'),
                'chunk_failed'    => __('Chunked upload failed. Please try again.', 'rs-customer-file-uploads-for-woocommerce'),
                'draw_box'        => __('✂️ Draw box', 'rs-customer-file-uploads-for-woocommerce'),
                'pan_image'       => __('🖐️ Pan image', 'rs-customer-file-uploads-for-woocommerce'),
                'uploaded'        => __('Uploaded', 'rs-customer-file-uploads-for-woocommerce'),
                'crop_title'      => __('Crop & Rotate Image', 'rs-customer-file-uploads-for-woocommerce'),
                'apply_crop'      => __('Apply & Upload', 'rs-customer-file-uploads-for-woocommerce'),
                'cancel'          => __('Cancel', 'rs-customer-file-uploads-for-woocommerce'),
                'replacing'       => __('Uploading replacement...', 'rs-customer-file-uploads-for-woocommerce'),
                'replace_success' => __('Replacement uploaded! Pending review.', 'rs-customer-file-uploads-for-woocommerce'),
                'replace_error'   => __('Could not upload replacement file.', 'rs-customer-file-uploads-for-woocommerce')
            )
        ));

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('rsdduw-frontend-js', 'rs-customer-file-uploads-for-woocommerce', RSDDUW_PATH . 'languages');
        }
    }

    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'rsdduw-settings') !== false || $hook === 'post.php' || $hook === 'woocommerce_page_wc-orders' || $hook === 'plugins.php') {
            wp_enqueue_style('rsdduw-admin-style', RSDDUW_URL . 'assets/css/rsdduw-admin.css', array(), RSDDUW_VERSION);
            wp_enqueue_script('rsdduw-admin-workflow', RSDDUW_URL . 'assets/js/rsdduw-admin.js', array('jquery'), RSDDUW_VERSION, true);
            wp_localize_script('rsdduw-admin-workflow', 'rsdduw_admin_workflow', array(
                'ajax_url'   => admin_url('admin-ajax.php'),
                'nonce'      => wp_create_nonce('rsdduw_file_workflow'),
                'save_error' => __('Could not save the review.', 'rs-customer-file-uploads-for-woocommerce')
            ));
        }
    }
}
