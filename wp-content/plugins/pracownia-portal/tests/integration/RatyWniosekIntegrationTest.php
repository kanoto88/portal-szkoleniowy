<?php
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\InstallmentSettings;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Installments\Endpoint;
use Pracownia\Portal\Installments\PaymentPlanService;
use Pracownia\Portal\Installments\PlanMailer;
use Pracownia\Portal\Installments\RequestGuard;
use Pracownia\Portal\View\EventViews;

function rw_clean( string $email, array $over = array() ): array {
	return array_merge(
		array( 'first_name' => 'Anna', 'last_name' => 'Nowak', 'email' => $email, 'phone' => '', 'payer_type' => 'self', 'payer_name' => 'Anna Nowak', 'payer_email' => $email, 'payer_address' => 'ul. Prosta 1, 00-001 Warszawa', 'payer_tax_id' => '' ),
		$over
	);
}

/** Opublikowany termin z ratami (cena 1200, 3 raty po 400). */
function rw_event( int $cap = 3, array $over = array() ): int {
	ed_tz();
	InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812874', 'holidays' => '', 'reminder_days' => '7' ) );
	$training = ct_training( 'Program roczny wniosek ' . wp_generate_password( 6, false ), array( 'schedule_kind' => 'long_program' ) );
	$event    = it_post( PostTypes::EVENT );
	$errors   = EventForm::save( $event, rt_input( $training, array_merge( array( 'installment_reservation_cap_count' => (string) $cap ), $over ) ) );
	if ( array() !== $errors ) {
		throw new RuntimeException( json_encode( $errors ) );
	}
	wp_update_post( array( 'ID' => $event, 'post_status' => 'publish' ) );
	return $event;
}

function rw_stock( int $event ): int {
	return (int) wc_get_product( (int) get_post_meta( $event, 'psz_product_id', true ) )->get_stock_quantity();
}

test( 'wniosek ratalny: plan, raty, płatnik, miejsce domain i ponowienie tego samego wysłania', static function (): void {
	global $wpdb;
	$event = rw_event();
	$stock = rw_stock( $event );
	$res   = PaymentPlanService::submit( $event, 'klucz-testowy-0000001', rw_clean( 'ania@example.com' ) );
	assert_same( 'created', $res['status'], json_encode( $res ) );
	$plan = PaymentPlanService::load( (int) $res['plan_id'] );
	assert_same( 'reserved', $plan['status'] );
	assert_same( 120000, (int) $plan['total_minor'] );
	assert_same( 3, count( $plan['installments'] ) );
	assert_same( array( 40000, 40000, 40000 ), array_map( static fn( $i ) => (int) $i['amount_minor'], $plan['installments'] ) );
	assert_same( '2037-05-15', $plan['installments'][1]['due_date'] );
	assert_same( '61109010140000071219812874', $plan['bank_account_snapshot'] );
	assert_same( 'installment_requested', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}psz_registrations WHERE id = %d", (int) $plan['registration_id'] ) ) );
	assert_same( 'domain', $wpdb->get_var( $wpdb->prepare( "SELECT seat_owner FROM {$wpdb->prefix}psz_registrations WHERE id = %d", (int) $plan['registration_id'] ) ) );
	assert_same( $stock - 1, rw_stock( $event ), 'miejsce zajęte' );
	assert_true( strtotime( (string) $plan['first_payment_due_at'] ) > time(), 'termin pierwszej wpłaty w przyszłości' );
	assert_same( 'PSZ-' . $plan['id'] . '-R2', PaymentPlanService::transferTitle( (int) $plan['id'], 2 ) );

	$again = PaymentPlanService::submit( $event, 'klucz-testowy-0000001', rw_clean( 'ania@example.com' ) );
	assert_same( 'replay', $again['status'] );
	assert_same( $res['plan_id'], $again['plan_id'] );
	assert_same( $stock - 1, rw_stock( $event ), 'ponowienie nie zajmuje drugiego miejsca' );
} );

test( 'wniosek ratalny: duplikat e-maila, limit puli, konfiguracja niekompletna i wyłączone raty', static function (): void {
	$event = rw_event( 2 );
	assert_same( 'created', PaymentPlanService::submit( $event, 'klucz-dup-aaaaaaaaaa1', rw_clean( 'a@example.com' ) )['status'] );
	assert_same( 'active_exists', PaymentPlanService::submit( $event, 'klucz-dup-aaaaaaaaaa2', rw_clean( 'a@example.com' ) )['status'] );
	assert_same( 'created', PaymentPlanService::submit( $event, 'klucz-dup-aaaaaaaaaa3', rw_clean( 'b@example.com' ) )['status'] );
	assert_same( 'pool_full', PaymentPlanService::submit( $event, 'klucz-dup-aaaaaaaaaa4', rw_clean( 'c@example.com' ) )['status'] );
	assert_same( 'invalid', PaymentPlanService::submit( $event, 'krotki', rw_clean( 'd@example.com' ) )['status'] );

	$nobank = rw_event();
	update_option( InstallmentOptions::BANK, '', false );
	assert_same( 'closed', PaymentPlanService::submit( $nobank, 'klucz-bank-aaaaaaaaa1', rw_clean( 'e@example.com' ) )['status'], 'bez rachunku fail-closed' );
	InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812874', 'holidays' => '', 'reminder_days' => '7' ) );

	$off = rw_event();
	EventForm::save( $off, rt_input( (int) get_post_meta( $off, 'psz_training_id', true ), array( 'installments_enabled' => '', 'installment_schedule_text' => '' ) ) );
	assert_same( 'closed', PaymentPlanService::submit( $off, 'klucz-off-aaaaaaaaaa1', rw_clean( 'f@example.com' ) )['status'] );
} );

test( 'wniosek ratalny: e-maile dla uczestnika i innego płatnika, strona wyniku wymaga klucza', static function (): void {
	$event = rw_event();
	$sent  = array();
	$hook  = static function ( $short, $atts ) use ( &$sent ) {
		$sent[] = $atts;
		return true;
	};
	add_filter( 'pre_wp_mail', $hook, 10, 2 );
	try {
		$res = PaymentPlanService::submit( $event, 'klucz-mail-aaaaaaaaa1', rw_clean( 'u@example.com', array( 'payer_type' => 'company', 'payer_name' => 'Firma Sp. z o.o.', 'payer_email' => 'faktury@example.com', 'payer_tax_id' => '5260250995' ) ) );
		assert_same( 'created', $res['status'] );
		$to = PlanMailer::sendRequestMails( (int) $res['plan_id'], 'Tytuł szkolenia', Endpoint::resultUrl( (int) $res['plan_id'] ) );
	} finally {
		remove_filter( 'pre_wp_mail', $hook, 10 );
	}
	assert_same( array( 'u@example.com', 'faktury@example.com' ), $to );
	assert_same( 2, count( $sent ) );
	assert_true( false !== strpos( $sent[0]['message'], '61 1090 1014 0000 0712 1981 2874' ) && false !== strpos( $sent[0]['message'], 'PSZ-' . $res['plan_id'] . '-R1' ), 'rachunek i tytuł przelewu' );
	assert_true( false !== strpos( $sent[1]['message'], 'Anna Nowak' ) && false === strpos( $sent[1]['message'], 'u@example.com' ), 'płatnik widzi imię uczestnika, nie jego e-mail' );

	// Strona wyniku: poprawny klucz pokazuje harmonogram, zły — nic.
	set_query_var( 'psz_view', 'installment_result' );
	set_query_var( 'psz_raty', (int) $res['plan_id'] );
	$_GET = array( 'k' => PaymentPlanService::accessKey( (int) $res['plan_id'] ) );
	try {
		$ok = Endpoint::render();
		$_GET = array( 'k' => 'zly' );
		$bad = Endpoint::render();
	} finally {
		$_GET = array();
		set_query_var( 'psz_view', '' );
		set_query_var( 'psz_raty', 0 );
	}
	assert_true( false !== strpos( $ok, 'PSZ-' . $res['plan_id'] . '-R3' ) && false === strpos( $ok, 'Firma Sp.' ), 'wynik bez danych płatnika' );
	assert_true( false === strpos( $bad, 'PSZ-' ) && false !== strpos( $bad, 'Nie znaleziono' ) );
} );

test( 'wniosek ratalny: przycisk „Wybierz raty”, trasy adresów i zabezpieczenia formularza', static function (): void {
	$event = rw_event();
	assert_true( false !== strpos( EventViews::summary( \Pracownia\Portal\View\EventData::load( $event ) ), 'Wybierz raty' ), 'przycisk przy zakupie' );

	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	foreach ( array( PostTypes::TRAINING, PostTypes::EVENT, PostTypes::TRAINER ) as $type ) {
		unregister_post_type( $type );
	}
	PostTypes::register();
	flush_rewrite_rules( false );
	$rules = (array) get_option( 'rewrite_rules' );
	assert_same( 'index.php?post_type=psz_event&psz_view=installments&psz_raty=$matches[1]', $rules['^raty/([0-9]+)/?$'] ?? null );
	assert_same( 'index.php?post_type=psz_event&psz_view=installment_result&psz_raty=$matches[1]', $rules['^raty/([0-9]+)/potwierdzenie/?$'] ?? null );

	$now = 1800000000;
	assert_true( RequestGuard::tokenOk( RequestGuard::token( $now - 10 ), $now ) );
	assert_true( ! RequestGuard::tokenOk( RequestGuard::token( $now - 1 ), $now ), 'za szybko' );
	assert_true( ! RequestGuard::tokenOk( RequestGuard::token( $now - 8000 ), $now ), 'za stary' );
	assert_true( ! RequestGuard::tokenOk( ( $now - 10 ) . '.' . str_repeat( 'a', 24 ), $now ), 'zły podpis' );
	assert_true( RequestGuard::honeypotClean( array( 'website' => '' ) ) && ! RequestGuard::honeypotClean( array( 'website' => 'x' ) ) );

	for ( $i = 0; $i < RequestGuard::IP_LIMIT; $i++ ) {
		RequestGuard::hit( '203.0.113.9', 'limit' . $i . '@example.com' );
	}
	assert_true( RequestGuard::limited( '203.0.113.9', '' ), 'limit IP' );
	assert_true( ! RequestGuard::limited( '203.0.113.10', 'nowy@example.com' ) );
	for ( $i = 0; $i < RequestGuard::EMAIL_LIMIT; $i++ ) {
		RequestGuard::hit( '198.51.100.' . $i, 'ten@example.com' );
	}
	assert_true( RequestGuard::limited( '198.51.100.99', 'ten@example.com' ), 'limit e-maila' );
} );
