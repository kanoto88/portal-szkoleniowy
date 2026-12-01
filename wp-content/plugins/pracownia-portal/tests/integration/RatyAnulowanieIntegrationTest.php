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

	$page = \Pracownia\Portal\View\InstallmentViews::result( \Pracownia\Portal\Installments\PaymentPlanService::load( $plan ), 'Szkolenie testowe' );
	assert_true( false !== strpos( $page, 'Plan ratalny anulowany' ) && false === strpos( $page, 'PSZ-' . $plan . '-R1' ) && false === strpos( $page, 'Rachunek do wpłat' ), 'strona potwierdzenia pokazuje anulowanie, nie raty' );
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

test( 'anulowanie planu: retencja bez wpłat, częściowo opłacona rata anulowana, plan „cancelling” blokuje wpłaty i jest dokańczany', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'can5@example.com' );
	$inst = rv_inst( $plan );
	S::record( rv_in( $plan, 'op-can5-' . $plan, (int) $inst[0]['amount_minor'] + 100 ) ); // rata 1 opłacona, rata 2 częściowo
	assert_same( 'partially_paid', rv_inst( $plan )[1]['status'] );
	$event = rd_event( $plan );
	$held  = rd_stock( $event );
	C::cancel( $plan, 'Rezygnacja z częściową wpłatą', 7 );
	assert_same( 'cancelled', rv_inst( $plan )[1]['status'], 'częściowo opłacona rata przestaje być płatna' );
	assert_same( null, $wpdb->get_var( $wpdb->prepare( "SELECT retention_until FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $plan ) ), 'przy wpłatach retencja nie startuje automatycznie' );

	$empty = rp_plan( 'can6@example.com' );
	C::cancel( $empty, 'Rezygnacja bez wpłat', 7, new DateTimeImmutable( '2037-03-01 10:00:00', new DateTimeZone( 'UTC' ) ) );
	assert_same( '2037-03-15 10:00:00', $wpdb->get_var( $wpdb->prepare( "SELECT retention_until FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $empty ) ), 'retencja 14 dni od anulowania' );

	// Przerwane anulowanie: plan w stanie „cancelling” nie przyjmuje wpłat, zadanie dokańcza i zwalnia miejsce.
	$stuck = rp_plan( 'can7@example.com' );
	$se    = rd_event( $stuck );
	$sheld = rd_stock( $se );
	$t     = gmdate( 'Y-m-d H:i:s' );
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'cancelling' ), array( 'id' => $stuck ) );
	$wpdb->insert( $wpdb->prefix . 'psz_events', array( 'entity_type' => 'payment_plan', 'entity_id' => $stuck, 'event_type' => 'installment_plan_cancelling', 'actor_type' => 'user', 'payload' => wp_json_encode( array( 'reason' => 'Przerwane anulowanie', 'operator_id' => 7 ) ), 'idempotency_key' => 'installment_plan_cancelling:' . $stuck, 'status' => 'needs_reconciliation', 'created_at' => $t, 'updated_at' => $t ) );
	assert_same( S::PLAN_CANCELLED, S::record( rv_in( $stuck, 'op-can7-' . $stuck, 100 ) )['status'], 'w trakcie anulowania wpłaty nie księgujemy' );
	\Pracownia\Portal\Installments\InstallmentJobs::run( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	assert_same( 'cancelled', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_payment_plans WHERE id = %d", $stuck ) ) );
	assert_same( $sheld + 1, rd_stock( $se ), 'miejsce zwolnione przez zadanie' );
	assert_same( 'done', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_plan_cancelling:' . $stuck ) ) );
} );

test( 'anulowanie planu: saldo do zwrotu obejmuje nadpłatę bez alokacji', static function (): void {
	global $wpdb;
	$plan  = rp_plan( 'can8@example.com' );
	$sum   = array_sum( array_map( static fn( $i ) => (int) $i['amount_minor'], rv_inst( $plan ) ) );
	$first = (int) rv_inst( $plan )[0]['amount_minor'];
	$a     = S::record( rv_in( $plan, 'op-can8a-' . $plan, $first ) );
	S::record( rv_in( $plan, 'op-can8b-' . $plan, $sum - $first + 500 ) ); // spłata całości + 500 nadpłaty
	S::reverse( (int) $a['receipt_id'], 'Korekta pierwszej wpłaty', 1 ); // plan znów do anulowania; nadwyżka bez alokacji
	$res = C::cancel( $plan, 'Rezygnacja po korekcie', 7 );
	assert_same( C::CANCELLED, $res['status'] );
	assert_same( $sum - $first + 500, $res['paid_minor'], 'saldo = wszystkie nieodwrócone wpływy' );
	assert_same( 'needs_reconciliation', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_refund_due:' . $plan ) ) );
} );

test( 'anulowanie planu: nieudane wiadomości są ponawiane, zadanie zwrotu widoczne na ekranie Finansów i zamykane', static function (): void {
	global $wpdb;
	$plan = rp_plan( 'can9@example.com' );
	S::record( rv_in( $plan, 'op-can9-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	rp_capture( static function () use ( $plan ) {
		C::cancel( $plan, 'Rezygnacja, poczta nie działa', 7 );
	}, false ); // wp_mail zwraca false
	assert_same( 'needs_reconciliation', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_cancel_mail:' . $plan ) ) );
	assert_same( 'needs_reconciliation', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_refund_mail:' . $plan ) ) );

	$mails = rp_capture( static fn() => \Pracownia\Portal\Installments\InstallmentJobs::run( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) ) );
	assert_true( count( array_filter( $mails, static fn( $m ) => 'can9@example.com' === $m['to'] && false !== strpos( (string) $m['subject'], 'Anulowano plan' ) ) ) >= 1, 'ponowiona wiadomość do klienta' );
	assert_same( 'done', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_cancel_mail:' . $plan ) ) );
	assert_same( 'done', (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_events WHERE idempotency_key = %s", 'installment_refund_mail:' . $plan ) ) );

	$prev = get_current_user_id();
	$kses = false !== has_filter( 'title_save_pre', 'wp_filter_kses' );
	wp_set_current_user( 1 );
	ob_start();
	\Pracownia\Portal\Admin\InstallmentPayments::render();
	$html = (string) ob_get_clean();
	assert_true( false !== strpos( $html, 'Do zwrotu po anulowaniu' ) && false !== strpos( $html, 'name="plan_id" value="' . $plan . '"' ), 'ekran pokazuje zadanie zwrotu' );
	assert_true( \Pracownia\Portal\Installments\PlanCancellation::markRefundDone( $plan ) );
	assert_true( ! \Pracownia\Portal\Installments\PlanCancellation::markRefundDone( $plan ), 'drugie oznaczenie nic nie robi' );
	ob_start();
	\Pracownia\Portal\Admin\InstallmentPayments::render();
	$after = (string) ob_get_clean();
	wp_set_current_user( $prev );
	if ( $kses ) {
		kses_init_filters();
	} else {
		kses_remove_filters();
	}
	assert_true( false === strpos( $after, 'name="plan_id" value="' . $plan . '"' ), 'po rozliczeniu plan znika z listy zwrotów' );
} );

test( 'anulowanie planu: ekran zwrotów pokazuje bieżące saldo po korekcie wpływu', static function (): void {
	$plan = rp_plan( 'can10@example.com' );
	$a    = S::record( rv_in( $plan, 'op-can10a-' . $plan, (int) rv_inst( $plan )[0]['amount_minor'] ) );
	S::record( rv_in( $plan, 'op-can10b-' . $plan, 12345 ) );
	C::cancel( $plan, 'Rezygnacja z korektą', 7 );
	S::reverse( (int) $a['receipt_id'], 'Błędny wpływ po anulowaniu', 1 );
	$prev = get_current_user_id();
	$kses = false !== has_filter( 'title_save_pre', 'wp_filter_kses' );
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
	assert_true( false !== strpos( $html, '123,45' ), 'saldo = pozostały wpływ 123,45, nie kwota z chwili anulowania' );
} );

