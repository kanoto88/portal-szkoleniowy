<?php
/**
 * Zamówienie anulowane (do sklepu). Wariant C: plakietka, bilet, kupujący, czy było opłacone, link do zamówienia.
 *
 * @var WC_Order $order
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;

$t    = V::item( $order );
$paid = null !== $order->get_date_paid();
do_action( 'woocommerce_email_header', '', $email );
echo V::preheader( 'Zamówienie nr ' . $order->get_order_number() . ' od ' . $order->get_formatted_billing_full_name() . ' zostało anulowane.' ); // phpcs:ignore
echo V::status( 'Anulowane', false ); // phpcs:ignore
echo V::heading( 'Anulowane zamówienie nr ' . $order->get_order_number() ); // phpcs:ignore
if ( null !== $t ) {
	echo V::ticket( $t ); // phpcs:ignore
}
echo V::rows( // phpcs:ignore
	array(
		array( 'Kupujący', V::plainText( (string) $order->get_formatted_billing_full_name() ) ),
		array( 'E-mail', V::plainText( (string) $order->get_billing_email() ) ),
		array( 'Kwota', wp_kses_post( $order->get_formatted_order_total() ) ),
		array( 'Wpłata', $paid ? '<b>była zaksięgowana – sprawdź zwrot</b>' : 'nie było wpłaty' ),
	)
);
echo '<p style="margin:20px 0 0">' . V::button( 'Otwórz zamówienie', $order->get_edit_order_url() ) . '</p>'; // phpcs:ignore
echo V::orderDetails( $order, true, false, $email ); // phpcs:ignore
$extra = isset( $additional_content ) ? trim( (string) $additional_content ) : '';
if ( '' !== $extra && $extra !== trim( (string) $email->get_default_additional_content() ) ) {
	echo '<div style="margin-top:22px">' . V::para( wp_kses_post( wpautop( wptexturize( $extra ) ) ), true ) . '</div>'; // phpcs:ignore
}
do_action( 'woocommerce_email_footer', $email );
