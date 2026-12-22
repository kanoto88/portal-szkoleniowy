<?php
/**
 * Powiadomienie dla sklepu o nowym zamówieniu (wariant C): stan płatności, bilet, kupujący, kwota, link do zamówienia.
 * Bez domyślnego „Gratulujemy sprzedaży” (pokazujemy tylko własną treść dodatkową z ustawień).
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$paid = $order->is_paid();
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Nowe zamówienie nr ' . $order->get_order_number() . ' od ' . $order->get_formatted_billing_full_name() . '.' ); // phpcs:ignore
echo V::status( $paid ? 'Opłacone' : 'Czeka na wpłatę', $paid ); // phpcs:ignore
echo V::heading( 'Nowe zamówienie nr ' . $order->get_order_number() ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
}
$rows   = array();
$rows[] = array( 'Kupujący', V::plainText( trim( $order->get_formatted_billing_full_name() . ( $order->get_billing_company() ? ', ' . $order->get_billing_company() : '' ) ) ) );
$rows[] = array( 'E-mail', V::plainText( (string) $order->get_billing_email() ) );
if ( $order->get_billing_phone() ) {
	$rows[] = array( 'Telefon', V::plainText( (string) $order->get_billing_phone() ) );
}
$rows[] = array( 'Kwota', wp_kses_post( $order->get_formatted_order_total() ) );
$rows[] = array( 'Płatność', esc_html( (string) $order->get_payment_method_title() ) );
echo V::rows( $rows ); // phpcs:ignore
echo '<p style="margin:20px 0 0">' . V::button( 'Otwórz zamówienie', $order->get_edit_order_url() ) . '</p>'; // phpcs:ignore
echo V::orderDetails( $order, true, false, $email ); // phpcs:ignore
$extra = isset( $additional_content ) ? trim( (string) $additional_content ) : '';
if ( '' !== $extra && $extra !== trim( (string) $email->get_default_additional_content() ) ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( $extra ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
