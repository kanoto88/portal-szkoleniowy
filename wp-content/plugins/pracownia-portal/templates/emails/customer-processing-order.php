<?php
/**
 * Potwierdzenie płatności. Wariant C: plakietka „Płatność przyjęta”, bilet, przyciski, szczegóły.
 * Nie ogłasza potwierdzonego zapisu: zwykły checkout nie tworzy jeszcze zapisu uczestnika (osobne zadanie).
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$name = trim( (string) $order->get_billing_first_name() );
$when = null !== $t && '' !== $t['first'] ? ' Do zobaczenia: ' . $t['first'] . '.' : '';
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Płatność za zamówienie nr ' . $order->get_order_number() . ' przyjęta.' . $when ); // phpcs:ignore
echo V::status( 'Płatność przyjęta', true ); // phpcs:ignore
echo V::heading( 'Dziękujemy za płatność' ); // phpcs:ignore
echo V::para( ( '' !== $name ? 'Dzień dobry ' . esc_html( $name ) . ', p' : 'P' ) . 'łatność za zamówienie nr ' . esc_html( (string) $order->get_order_number() ) . ' została przyjęta. Szczegóły szkolenia znajdziesz poniżej, zachowaj tę wiadomość.' ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
	echo '<p style="margin:0 0 16px">' . V::button( 'event' === $t['kind'] ? 'Szczegóły terminu' : 'Zobacz kurs', (string) $t['url'] ) . V::button( 'Panel uczestnika', wc_get_page_permalink( 'myaccount' ), true ) . '</p>'; // phpcs:ignore
}
$rows = array();
if ( null !== $t && array() !== $t['sessions'] ) {
	$rows[] = array( count( $t['sessions'] ) > 1 ? 'Spotkania' : 'Kiedy', implode( '<br>', array_map( 'esc_html', $t['sessions'] ) ) );
}
$rows[] = array( 'Zamówienie', 'nr ' . esc_html( (string) $order->get_order_number() ) );
$rows[] = array( 'Zapłacono', wp_kses_post( $order->get_formatted_order_total() ) );
echo V::rows( $rows ); // phpcs:ignore
echo V::orderDetails( $order, (bool) ( $sent_to_admin ?? false ), (bool) ( $plain_text ?? false ), $email ); // phpcs:ignore
if ( $additional_content ?? '' ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( (string) $additional_content ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
