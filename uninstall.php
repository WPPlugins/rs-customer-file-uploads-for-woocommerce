<?php
/**
 * RS Customer File Uploads for WooCommerce — Uninstall Handler
 *
 * Cleans up options and transients when the plugin is deleted via WP Admin.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1. Delete Options
delete_option('rsdduw_options');
delete_option('dduw_options');

// 2. Delete Transients
delete_transient('rsdduw_pending_artwork_count');
