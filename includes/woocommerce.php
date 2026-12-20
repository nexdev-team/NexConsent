<?php
/** Current, public WooCommerce screen data for a first analytics grant. */
defined('ABSPATH') || exit;

// Only stores with an enabled Tag Pilot screen event need this adapter. Never
// save the event, its extensions, coupons, customer details or transaction IDs.
add_filter('gtm_ecommerce_woo_event_after_processing', function ($message) {
    $name = is_array($message) ? ($message['event'] ?? '') : '';
    if (!in_array($name, ['view_item', 'begin_checkout'], true) || empty($message['ecommerce']['items'])
        || is_admin() || wp_doing_ajax() || !function_exists('is_product')
        || !in_array('analytics', nexconsent_categories(), true)) return $message;
    if (($name === 'view_item' && is_product()) || ($name === 'begin_checkout' && is_checkout())) {
        add_action('wp_footer', 'nexconsent_woo_screen', 90);
    }
    return $message;
});

// Build a minimal model from the displayed product or current cart, independently
// of any previous dataLayer message. No new endpoint, cookie or background request.
function nexconsent_woo_screen() {
    if (is_order_received_page() || is_wc_endpoint_url('order-pay')) return;
    $items = [];
    if (is_product()) {
        $product = wc_get_product(get_queried_object_id());
        if (!$product || $product->get_price() === '') return;
        $name = 'view_item';
        $value = (float) wc_get_price_excluding_tax($product);
        $items[] = ['item_id' => $product->get_id(), 'item_name' => $product->get_name(),
            'price' => round($value, 2), 'quantity' => 1];
    } elseif (is_checkout() && WC()->cart) {
        $name = 'begin_checkout';
        $value = 0;
        foreach (WC()->cart->get_cart() as $row) {
            $quantity = (int) ($row['quantity'] ?? 0);
            if ($quantity < 1 || empty($row['data']) || !is_numeric($row['line_subtotal'] ?? null)) return;
            $subtotal = (float) $row['line_subtotal'];
            $value += $subtotal;
            $items[] = ['item_id' => $row['data']->get_id(), 'item_name' => $row['data']->get_name(),
                'price' => round($subtotal / $quantity, 6), 'quantity' => $quantity];
        }
    }
    if (!$items) return;
    $json = wp_json_encode(['event' => $name, 'currency' => get_woocommerce_currency(),
        'value' => round($value, 2), 'items' => $items], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json) echo '<script id="nxc-woo-screen" type="application/json">' . $json . '</script>' . "\n";
}
