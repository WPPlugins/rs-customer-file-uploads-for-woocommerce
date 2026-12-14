<?php
/**
 * Plugin Name: RS Customer File Uploads for WooCommerce
 * Plugin URI:  https://wordpress.org/plugins/rs-customer-file-uploads-for-woocommerce/
 * Description: Sleek, high-performance drag and drop file uploader for WooCommerce product pages with instant AJAX uploading, file chunking, cropping, and admin ZIP exports.
 * Version:     1.1.1
 * Author:      The RS Software
 * Author URI:  https://therssoftware.com/
 * Text Domain: rs-customer-file-uploads-for-woocommerce
 * Domain Path: /languages
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 5.0
 * WC tested up to: 9.7
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('RSDDUW_VERSION', '1.1.1');
define('RSDDUW_TEMP_TTL', 7 * DAY_IN_SECONDS);
define('RSDDUW_PLUGIN_FILE', __FILE__);
define('RSDDUW_PATH', plugin_dir_path(__FILE__));
define('RSDDUW_URL', plugin_dir_url(__FILE__));

// Declare WooCommerce HPOS (High-Performance Order Storage) Compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', RSDDUW_PLUGIN_FILE, true);
    }
});

// Require Core Files
require_once RSDDUW_PATH . 'includes/class-rsdduw-security.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-settings.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-uploader.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-woocommerce.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-surcharge.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-admin-order.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-workflow.php';
require_once RSDDUW_PATH . 'includes/class-rsdduw-core.php';

/**
 * Activation / Deactivation hooks
 */
register_activation_hook(__FILE__, function() {
    RSDDUW_Security::init_directories();
    // Schedule cron for cleaning orphaned temp files
    if (!wp_next_scheduled('rsdduw_daily_temp_cleanup')) {
        wp_schedule_event(time(), 'daily', 'rsdduw_daily_temp_cleanup');
    }
});

register_deactivation_hook(__FILE__, function() {
    wp_clear_scheduled_hook('rsdduw_daily_temp_cleanup');
});

// Boot only when WooCommerce is available.
add_action('plugins_loaded', function() {
    if (!class_exists('WooCommerce')) {
        if (is_admin()) {
            add_action('admin_notices', function() {
                if (current_user_can('activate_plugins')) {
                    echo '<div class="notice notice-error"><p>' . esc_html__('RS Customer File Uploads for WooCommerce requires WooCommerce to be active.', 'rs-customer-file-uploads-for-woocommerce') . '</p></div>';
                }
            });
        }
        return;
    }

    RSDDUW_Core::get_instance();
}, 20);
