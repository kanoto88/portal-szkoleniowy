<?php
use Pracownia\Portal\Installments\PaymentReceiptService as S;
use Pracownia\Portal\Installments\PlanCancellation as C;

function ra_reg( int $plan ): array {
	global $wpdb;
	return (array) $wpdb->get_row( $wpdb->prepare( "SELECT r.* FROM {$wpdb->prefix}psz_registrations r JOIN {$wpdb->prefix}psz_payment_plans p ON p.registration_id = r.id WHERE p.id = %d", $plan ), ARRAY_A );
}

test( 'anulowanie planu: zwalnia miejsce, anuluje zapis, plan i raty, wysyła wiadomość, jest idempotentne', static function (): void {
	global $wpdb;
	$plan  = rp_plan( 'can1@example.com' );
	$event = rd_event( $plan );
	$held  = rd_stock( $event ); // miejsce już zajęte przez plan
	assert_same( 'installment_requested', ra_reg( $plan )['status'] );

	assert_same( C::INVALID, C::cancel( $plan, 'x', 1 )['status'], 'powód obowiązkowy' );
	assert_same( C::NO_PLAN, C::cancel( 999999, 'Rezygnacja klienta', 1 )['status'] );

	$mails = rp_capture( static function () use ( $plan, &$res ) {
		$res = C::cancel( $plan, 'Rezygnacja klienta', 7 );
	} );
	assert_same( C::CANCELLED, $res['status'] );
	assert_same( 0, $res['paid_minor'] );
	assert_same( $held + 1, rd_stock( $event ), 'miejsce wróciło do puli' );
	assert_same( 'cancelled', ra_reg( $plan )['status'] );
	assert_same( 'cancelled', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) ) );
	foreach ( rv_inst( $plan ) as $i ) {
		assert_same( 'cancelled', $i['status'] );
	}
	assert_true( count( array_filter( $mails, static fn( $m ) => 'can1@example.com' === $m['to'] && false !== strpos( (string) $m['subject'], 'Anulowano plan' ) ) ) >= 1, 'wiadomość do klienta' );
	assert_same( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_plan_cancelled:' . $plan ) ) );
	assert_same( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_refund_due:' . $plan ) ), 'bez wpłat nie ma zwrotu' );

	assert_same( C::REPLAY, C::cancel( $plan, 'Rezygnacja klienta', 7 )['status'] );
	assert_same( $held + 1, rd_stock( $event ), 'ponowne anulowanie nie zwalnia drugi raz' );
	assert_same( S::PLAN_CANCELLED, S::record( rv_in( $plan, 'op-can1-' . $plan, 100 ) )['status'], 'po anulowaniu wpłat nie księgujemy' );
} );

test( 'anulowanie planu: plan po pierwszej wpłacie — zwrot dla Finansów, dokument WooCommerce anulowany', static function (): void {
	global $wpdb;
	$plan  = rp_plan( 'can2@example.com' );
	$event = rd_event( $plan );
	$held  = rd_stock( $event );
	$inst  = rv_inst( $plan );
	S::record( rv_in( $plan, 'op-can2-' . $plan, (int) $inst[0]['amount_minor'] ) );
	$order = rd_order_of( $plan );
	assert_same( 'inst-active', $order->get_status() );

	$mails = rp_capture( static function () use ( $plan, &$res ) {
		$res = C::cancel( $plan, 'Rezygnacja po pierwszej racie', 7 );
	} );
	assert_same( C::CANCELLED, $res['status'] );
	assert_same( (int) $inst[0]['amount_minor'], $res['paid_minor'] );
	assert_same( 'cancelled', ra_reg( $plan )['status'] );
	assert_same( $held + 1, rd_stock( $event ) );
	assert_same( 'inst-cancelled', wc_get_order( $order->get_id() )->get_status() );
	assert_same( 'paid', rv_inst( $plan )[0]['status'], 'opłacona rata zostaje w historii' );
	assert_same( 'cancelled', rv_inst( $plan )[1]['status'] );
	assert_same( 'needs_reconciliation', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_refund_due:' . $plan ) ) );
	assert_true( count( array_filter( $mails, static fn( $m ) => false !== strpos( (string) $m['subject'], 'zwrot po anulowaniu planu ' . $plan ) ) ) >= 1, 'zadanie zwrotu dla Finansów' );
	assert_same( 'unchanged', \Pracownia\Portal\Installments\InstallmentOrderService::sync( $plan ) );
} );

test( 'anulowanie planu: plan w pełni spłacony nie jest anulowany, ekran Finansów pokazuje anulowanie', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'can3@example.com' );
	$sum  = array_sum( array_map( static fn( $i ) => (int) $i['amount_minor'], rv_inst( $plan ) ) );
	S::record( rv_in( $plan, 'op-can3-' . $plan, $sum ) );
	assert_same( 'paid', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) ) );
	assert_same( C::NOT_CANCELLABLE, C::cancel( $plan, 'Próba anulowania spłaconego', 1 )['status'] );

	$plan2 = rp_plan( 'can4@example.com' );
	$prev  = get_current_user_id();
	$kses  = false !== has_filter( 'title_save_pre', 'wp_filter_kses' );
	wp_set_current_user( 1 );
	ob_start();
	\Pracownia\Portal\Admin\InstallmentPayments::render();
	$html = (string) ob_get_clean();
	wp_set_current_user( $prev );
	if ( $kses ) {
		kses_init_filters();
	} else {
		kses_remove_filters();
	}
	assert_true( false !== strpos( $html, 'Anuluj plan' ) && false !== strpos( $html, 'name="plan_id" value="' . $plan2 . '"' ), 'formularz anulowania przy planie' );
} );
