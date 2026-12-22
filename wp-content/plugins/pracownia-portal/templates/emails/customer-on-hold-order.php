<?php
/**
 * Przyjęcie zamówienia, czeka na wpłatę (przelew). Wariant C: plakietka stanu, bilet, kwota, dane przelewu.
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$name = trim( (string) $order->get_billing_first_name() );
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Zamówienie nr ' . $order->get_order_number() . ' przyjęte. Zapis potwierdzimy po zaksięgowaniu wpłaty.' ); // phpcs:ignore
echo V::status( 'Czeka na wpłatę', false ); // phpcs:ignore
echo V::heading( 'Twoje miejsce jest zarezerwowane' ); // phpcs:ignore
echo V::para( ( '' !== $name ? 'Dzień dobry ' . esc_html( $name ) . ', z' : 'Z' ) . 'amówienie nr ' . esc_html( (string) $order->get_order_number() ) . ' zostało przyjęte. Zapis potwierdzimy, gdy wpłata dotrze na nasze konto.' ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
	if ( array() !== $t['sessions'] ) {
		echo V::rows( array( array( count( $t['sessions'] ) > 1 ? 'Spotkania' : 'Kiedy', implode( '<br>', array_map( 'esc_html', $t['sessions'] ) ) ) ) ); // phpcs:ignore
		echo '<div style="height:20px"></div>';
	}
}
echo V::amount( 'Do zapłaty', wp_kses_post( $order->get_formatted_order_total() ) ); // phpcs:ignore
if ( 'bacs' === $order->get_payment_method() ) {
	echo V::rows( V::bankRows( $order ) ); // phpcs:ignore
}
echo V::orderDetails( $order, (bool) ( $sent_to_admin ?? false ), (bool) ( $plain_text ?? false ), $email ); // phpcs:ignore
if ( $additional_content ?? '' ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( (string) $additional_content ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
