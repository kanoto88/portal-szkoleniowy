<?php
/**
 * Zamówienie zrealizowane (status nadany ręcznie w sklepie). Wariant C: plakietka, bilet, przyciski, szczegóły.
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$name = trim( (string) $order->get_billing_first_name() );
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Zamówienie nr ' . $order->get_order_number() . ' zostało zrealizowane.' ); // phpcs:ignore
echo V::status( 'Zamówienie zrealizowane', true ); // phpcs:ignore
echo V::heading( 'Zamówienie zrealizowane' ); // phpcs:ignore
echo V::para( ( '' !== $name ? 'Dzień dobry ' . esc_html( $name ) . ', z' : 'Z' ) . 'amówienie nr ' . esc_html( (string) $order->get_order_number() ) . ' zostało zrealizowane. Szczegóły szkolenia znajdziesz poniżej.' ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
	echo '<p style="margin:0 0 16px">' . V::button( 'event' === $t['kind'] ? 'Szczegóły terminu' : 'Zobacz kurs', (string) $t['url'] ) . V::button( 'Panel uczestnika', wc_get_page_permalink( 'myaccount' ), true ) . '</p>'; // phpcs:ignore
	if ( array() !== $t['sessions'] ) {
		echo V::rows( array( array( count( $t['sessions'] ) > 1 ? 'Spotkania' : 'Kiedy', implode( '<br>', array_map( 'esc_html', $t['sessions'] ) ) ) ) ); // phpcs:ignore
	}
}
echo V::orderDetails( $order, (bool) ( $sent_to_admin ?? false ), (bool) ( $plain_text ?? false ), $email ); // phpcs:ignore
$extra = isset( $additional_content ) ? trim( (string) $additional_content ) : '';
if ( '' !== $extra && $extra !== trim( (string) $email->get_default_additional_content() ) ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( $extra ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
