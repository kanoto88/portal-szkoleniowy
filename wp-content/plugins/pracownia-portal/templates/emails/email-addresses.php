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
echo V::addressBlock( 'Dane do faktury', $billing ); // phpcs:ignore
if ( array() !== $shipping ) {
	echo V::addressBlock( 'Adres dostawy', $shipping ); // phpcs:ignore
}
