<?php
use Pracownia\Portal\Admin\InstallmentPayments;
use Pracownia\Portal\Installments\PaymentReceiptService as S;

function rv_plan( string $email ): int {
	return rp_plan( $email );
}

function rv_row( string $table, string $where, int $id ): array {
	global $wpdb;
	return (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}{$table} WHERE {$where} = %d", $id ), ARRAY_A ); // phpcs:ignore
}

function rv_inst( int $plan ): array {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT installment_number AS n, amount_minor, status FROM {$wpdb->prefix}psz_payment_installments WHERE plan_id = %d ORDER BY installment_number", $plan ), ARRAY_A );
}

function rv_in( int $plan, string $op, int $amount, ?string $date = null ): array {
	return array( 'plan_id' => $plan, 'bank_operation_id' => $op, 'amount_minor' => $amount, 'booked_on' => $date ?? gmdate( 'Y-m-d' ), 'reference' => 'PSZ-' . $plan . '-R1', 'operator_id' => 1 );
}

test( 'wpłaty rat: pierwsza pełna wpłata aktywuje plan i potwierdza zapis, ponowienie nic nie zmienia', static function (): void {
	global $wpdb;
	$plan  = rv_plan( 'wp1@example.com' );
	$first = (int) rv_inst( $plan )[0]['amount_minor'];
	$reg   = (int) rv_row( 'psz_payment_plans', 'id', $plan )['registration_id'];

	$part = S::record( rv_in( $plan, 'op-part-' . $plan, $first - 100 ) );
	assert_same( S::RECORDED, $part['status'] );
	assert_same( 'reserved', $part['plan_status'], 'częściowa pierwsza wpłata nie aktywuje planu' );
	assert_same( 'partially_paid', rv_inst( $plan )[0]['status'] );
	assert_same( 'installment_requested', rv_row( 'psz_registrations', 'id', $reg )['status'] );

	$rest = S::record( rv_in( $plan, 'op-rest-' . $plan, 100 ) );
	assert_same( 'active', $rest['plan_status'] );
	assert_same( 'paid', rv_inst( $plan )[0]['status'] );
	assert_same( 'confirmed', rv_row( 'psz_registrations', 'id', $reg )['status'] );

	$again = S::record( rv_in( $plan, 'op-rest-' . $plan, 100 ) );
	assert_same( S::REPLAY, $again['status'] );
	assert_same( $rest['receipt_id'], $again['receipt_id'] );
	assert_same( 2, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_payment_receipts WHERE plan_id = %d", $plan ) ) );

	$conflict = S::record( rv_in( $plan, 'op-rest-' . $plan, 999 ) );
	assert_same( S::DUPLICATE_CONFLICT, $conflict['status'], 'ta sama operacja z inną kwotą' );
} );

test( 'wpłaty rat: jedna wpłata na kilka rat, nadpłata zostaje nieprzypisana, spłata całości', static function (): void {
	$plan  = rv_plan( 'wp2@example.com' );
	$inst  = rv_inst( $plan );
	$total = array_sum( array_map( static fn( $i ) => (int) $i['amount_minor'], $inst ) );

	$a = S::record( rv_in( $plan, 'op-multi-' . $plan, (int) $inst[0]['amount_minor'] + (int) $inst[1]['amount_minor'] + 50 ) );
	assert_same( 'active', $a['plan_status'] );
	assert_same( 0, $a['unallocated_minor'] );
	$now = rv_inst( $plan );
	assert_same( 'paid', $now[0]['status'] );
	assert_same( 'paid', $now[1]['status'] );
	assert_same( 'partially_paid', $now[2]['status'], 'nadwyżka trafia na kolejną ratę' );

	$rest = $total - ( (int) $inst[0]['amount_minor'] + (int) $inst[1]['amount_minor'] + 50 );
	$b    = S::record( rv_in( $plan, 'op-last-' . $plan, $rest + 700 ) );
	assert_same( 'paid', $b['plan_status'] );
	assert_same( 700, $b['unallocated_minor'], 'nadpłata ponad całość' );
	foreach ( rv_inst( $plan ) as $i ) {
		assert_same( 'paid', $i['status'] );
	}
} );

test( 'wpłaty rat: odwrócenie pierwszej wpłaty cofa plan i kieruje zapis do kontroli, miejsce zostaje zajęte', static function (): void {
	global $wpdb;
	$plan  = rv_plan( 'wp3@example.com' );
	$first = (int) rv_inst( $plan )[0]['amount_minor'];
	$row   = rv_row( 'psz_payment_plans', 'id', $plan );
	$reg   = (int) $row['registration_id'];
	$stock = rw_stock( (int) $row['event_id'] );
	$rec   = S::record( rv_in( $plan, 'op-rev-' . $plan, $first ) );
	assert_same( 'active', $rec['plan_status'] );

	assert_same( S::INVALID, S::reverse( (int) $rec['receipt_id'], 'x', 1 )['status'], 'uzasadnienie obowiązkowe' );
	$rev = S::reverse( (int) $rec['receipt_id'], 'Zwrot środków przez bank', 7 );
	assert_same( S::REVERSED, $rev['status'] );
	assert_same( 'reserved', $rev['plan_status'] );
	assert_same( 'payment_review', rv_row( 'psz_registrations', 'id', $reg )['status'] );
	$dueUtc   = (string) rv_row( 'psz_registrations', 'id', $reg )['review_due_at'];
	$expected = \Pracownia\Portal\Domain\BusinessDays::endOfNth( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ), 5, \Pracownia\Portal\Content\InstallmentOptions::holidays(), wp_timezone() )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	assert_same( substr( $expected, 0, 10 ), substr( $dueUtc, 0, 10 ), 'termin decyzji: 5 dni roboczych od odwrócenia' );
	assert_same( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}psz_events WHERE entity_type = 'registration' AND entity_id = %d AND event_type = 'installment_mismatch' AND status = 'needs_reconciliation'", $reg ) ), 'sprawa installment_mismatch' );
	assert_same( 'scheduled', rv_inst( $plan )[0]['status'] );
	$r = rv_row( 'psz_payment_receipts', 'id', (int) $rec['receipt_id'] );
	assert_same( 'reversed', $r['status'] );
	assert_same( 'Zwrot środków przez bank', $r['reverse_reason'] );
	assert_same( 7, (int) $r['reversed_by'] );
	assert_same( $first, (int) $r['amount_minor'], 'kwota wpływu niezmieniona' );
	assert_same( $stock, rw_stock( (int) $row['event_id'] ), 'miejsce nadal zajęte' );
	assert_same( S::REPLAY, S::reverse( (int) $rec['receipt_id'], 'Zwrot środków przez bank', 7 )['status'] );

	// Ponowna wpłata przywraca potwierdzenie.
	$again = S::record( rv_in( $plan, 'op-rev2-' . $plan, $first ) );
	assert_same( 'active', $again['plan_status'] );
	assert_same( 'confirmed', rv_row( 'psz_registrations', 'id', $reg )['status'] );
	assert_same( null, rv_row( 'psz_registrations', 'id', $reg )['review_due_at'], 'termin decyzji zdjęty po ponownej wpłacie' );
} );

test( 'wpłaty rat: walidacja, brak planu, plan anulowany i ekran Finansów', static function (): void {
	global $wpdb;
	$plan = rv_plan( 'wp4@example.com' );
	assert_same( S::INVALID, S::record( rv_in( $plan, '', 100 ) )['status'] );
	assert_same( S::INVALID, S::record( rv_in( $plan, 'op-bad-date', 100, '2026-02-30' ) )['status'] );
	assert_same( S::INVALID, S::record( rv_in( $plan, 'op-future', 100, '2099-01-01' ) )['status'] );
	assert_same( S::INVALID, S::record( rv_in( $plan, 'op-zero', 0 ) )['status'] );
	assert_same( S::NO_PLAN, S::record( rv_in( 999999, 'op-noplan', 100 ) )['status'] );
	$wpdb->update( $wpdb->prefix . 'psz_payment_plans', array( 'status' => 'cancelled' ), array( 'id' => $plan ) );
	assert_same( S::PLAN_CANCELLED, S::record( rv_in( $plan, 'op-cancelled', 100 ) )['status'] );
	assert_same( S::NOT_FOUND, S::reverse( 999999, 'Brak takiego wpływu', 1 )['status'] );

	assert_same( 12, InstallmentPayments::parsePlan( 'PSZ-12-R3' ) );
	assert_same( 12, InstallmentPayments::parsePlan( ' 12 ' ) );
	assert_same( null, InstallmentPayments::parsePlan( 'abc' ) );
	assert_same( null, InstallmentPayments::parsePlan( '0' ) );

	$plan2 = rv_plan( 'wp5@example.com' );
	$ui    = InstallmentPayments::record( array( 'plan' => 'PSZ-' . $plan2 . '-R1', 'amount' => '1,00', 'booked_on' => gmdate( 'Y-m-d' ), 'bank_operation_id' => 'op-ui-' . $plan2, 'reference' => 'test' ), 1 );
	assert_same( S::RECORDED, $ui['status'] );
	assert_same( 100, $ui['allocated_minor'] );
	assert_same( array( 'plan', 'amount' ), InstallmentPayments::record( array( 'plan' => 'x', 'amount' => 'zł' ), 1 )['fields'] );

	$prev = get_current_user_id();
	$kses = false !== has_filter( 'title_save_pre', 'wp_filter_kses' );
	wp_set_current_user( 1 );
	ob_start();
	InstallmentPayments::render();
	$html = (string) ob_get_clean();
	$_GET['psz_q'] = 'op-ui-' . $plan2;
	ob_start();
	InstallmentPayments::render();
	$found = (string) ob_get_clean();
	$_GET['psz_q'] = 'nie-ma-takiej-operacji-xyz';
	ob_start();
	InstallmentPayments::render();
	$none = (string) ob_get_clean();
	unset( $_GET['psz_q'] );
	assert_true( false !== strpos( $found, 'op-ui-' . $plan2 ) && false === strpos( $none, 'op-ui-' . $plan2 . '</td>' ), 'wyszukiwanie wpływu' );
	assert_true( false !== strpos( $html, 'Zaksięguj wpłatę' ) && false !== strpos( $html, 'PSZ-' . $plan2 . '-R1' ) && false !== strpos( $html, 'op-ui-' . $plan2 ), 'ekran pokazuje plan i wpływ' );
	// Zmiana użytkownika przełącza filtry kses, na których polegają inne testy.
	wp_set_current_user( $prev );
	if ( $kses ) {
		kses_init_filters();
	} else {
		kses_remove_filters();
	}
} );
