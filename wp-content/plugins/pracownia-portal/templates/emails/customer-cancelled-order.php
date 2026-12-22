<?php
/**
 * Zamówienie anulowane (do klienta). Wariant C: plakietka, bilet, informacja o zwolnionym miejscu i wpłacie.
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$name = trim( (string) $order->get_billing_first_name() );
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Zamówienie nr ' . $order->get_order_number() . ' zostało anulowane.' ); // phpcs:ignore
echo V::status( 'Zamówienie anulowane', false ); // phpcs:ignore
echo V::heading( 'Zamówienie anulowane' ); // phpcs:ignore
echo V::para( ( '' !== $name ? 'Dzień dobry ' . esc_html( $name ) . ', z' : 'Z' ) . 'amówienie nr ' . esc_html( (string) $order->get_order_number() ) . ' zostało anulowane, a miejsce na szkoleniu zwolnione.' ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
}
if ( null !== $order->get_date_paid() ) {
	echo V::para( 'Wpłata za to zamówienie została zaksięgowana. Jej zwrot rozliczamy zgodnie z regulaminem; w razie pytań odpowiedz na tę wiadomość.', true ); // phpcs:ignore
} else {
	echo V::para( 'Jeśli to pomyłka albo chcesz zapisać się ponownie, odpowiedz na tę wiadomość.', true ); // phpcs:ignore
}
echo V::orderDetails( $order, (bool) ( $sent_to_admin ?? false ), (bool) ( $plain_text ?? false ), $email ); // phpcs:ignore
$extra = isset( $additional_content ) ? trim( (string) $additional_content ) : '';
if ( '' !== $extra && $extra !== trim( (string) $email->get_default_additional_content() ) ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( $extra ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
