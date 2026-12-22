<?php
/**
 * Adresy w mailach (wariant C) jako zwykły tekst: bez niebieskich linków, które poczta (np. Gmail)
 * sama dodaje do adresu, telefonu i e-maila.
 *
 * @var WC_Order $order
 * @var bool     $sent_to_admin
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$billing  = V::addressLines( $order, 'billing' );
$shipping = ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() ? V::addressLines( $order, 'shipping' ) : array();
$admin = (bool) ( $sent_to_admin ?? false );
echo V::addressBlock( 'Dane do faktury', $billing ); // phpcs:ignore
// Dodatkowe pola adresowe z checkoutu (WooCommerce podpina je do tego hooka).
do_action( 'woocommerce_email_customer_address_section', 'billing', $order, $admin, false );
if ( array() !== $shipping ) {
	echo V::addressBlock( 'Adres dostawy', $shipping ); // phpcs:ignore
	do_action( 'woocommerce_email_customer_address_section', 'shipping', $order, $admin, false );
}
