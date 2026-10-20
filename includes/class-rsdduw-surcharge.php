<?php
if (!defined('ABSPATH')) {
    exit;
}

class RSDDUW_Surcharge {

    public static function init() {
        add_action('woocommerce_cart_calculate_fees', array(__CLASS__, 'apply_upload_surcharges'));
    }

    public static function apply_upload_surcharges($cart) {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }

        $options = RSDDUW_Settings::get_options();
        if ($options['enable_surcharge'] !== 'yes') {
            return;
        }

        $surcharge_amount = floatval($options['surcharge_amount']);
        if ($surcharge_amount <= 0) {
            return;
        }

        $surcharge_type  = $options['surcharge_type'];
        $label           = !empty($options['surcharge_label']) ? $options['surcharge_label'] : __('Custom File Upload Fee', 'rs-customer-file-uploads-for-woocommerce');
        $total_files     = 0;
        $total_item_cost = 0;

        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            $files = !empty($cart_item['rsdduw_files']) && is_array($cart_item['rsdduw_files'])
                ? $cart_item['rsdduw_files']
                : (!empty($cart_item['dduw_files']) && is_array($cart_item['dduw_files']) ? $cart_item['dduw_files'] : array());

            if (!empty($files)) {
                $count = count($files);
                $total_files += ($count * $cart_item['quantity']);
                $total_item_cost += ($cart_item['line_subtotal']);
            }
        }

        if ($total_files > 0) {
            if ($surcharge_type === 'percent') {
                $fee = ($total_item_cost * ($surcharge_amount / 100));
            } else {
                $fee = $surcharge_amount * $total_files;
            }

            if ($fee > 0) {
                $cart->add_fee($label, $fee, true, 'standard');
            }
        }
    }
}
