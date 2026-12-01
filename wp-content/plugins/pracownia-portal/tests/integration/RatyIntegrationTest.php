<?php
use Pracownia\Portal\Admin\EventForm;
use Pracownia\Portal\Admin\InstallmentSettings;
use Pracownia\Portal\Admin\Metaboxes;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Content\PostTypes;

function rt_input( int $training, array $over = array() ): array {
	return ed_event_input(
		$training,
		array_merge(
			array(
				'price'                                  => '1200,00',
				'installments_enabled'                   => '1',
				'installment_reservation_business_days'  => '5',
				'installment_reservation_cap_count'      => '3',
				'installment_request_closes_local'       => '2037-03-01T00:00',
				'installment_schedule_text'              => "400,00\n400,00 2037-05-15\n400,00 2037-06-15",
			),
			$over
		)
	);
}

test( 'raty: konfiguracja terminu zapisuje się, odczytuje i pokazuje w edytorze', static function (): void {
	ed_tz();
	$training = ct_training( 'Program roczny raty', array( 'schedule_kind' => 'long_program' ) );
	$event    = it_post( PostTypes::EVENT );
	assert_same( array(), EventForm::save( $event, rt_input( $training ) ) );

	$f = Fields::read( $event, Fields::EVENT );
	assert_true( true === $f['installments_enabled'] );
	assert_same( 5, $f['installment_reservation_business_days'] );
	assert_same( 3, $f['installment_reservation_cap_count'] );
	assert_same( '2037-02-28 23:00:00', $f['installment_request_closes_at']->format( 'Y-m-d H:i:s' ), 'północ czasu sklepu w UTC' );
	assert_same( 3, count( $f['installment_schedule_template']['items'] ) );
	assert_same( 40000, $f['installment_schedule_template']['items'][0]['amount_minor'] );

	ob_start();
	Metaboxes::render_event( get_post( $event ) );
	$html = (string) ob_get_clean();
	assert_true( false !== strpos( $html, '400,00 2037-05-15' ) && false !== strpos( $html, 'name="psz[installments_enabled]"' ), 'pola rat w edytorze' );
} );

test( 'raty: błędy konfiguracji — suma, wiersze, program, zamknięcie wniosków; wyłączenie zachowuje dane', static function (): void {
	ed_tz();
	$training = ct_training( 'Program roczny raty 2', array( 'schedule_kind' => 'long_program' ) );
	$event    = it_post( PostTypes::EVENT );

	assert_same( 'sum_must_equal_price', EventForm::save( $event, rt_input( $training, array( 'installment_schedule_text' => "400,00\n400,00 2037-05-15" ) ) )['installment_schedule_template'] );
	assert_same( 'invalid_installment_line', EventForm::save( $event, rt_input( $training, array( 'installment_schedule_text' => "abc\n400" ) ) )['installment_schedule_template'] );
	assert_same( 'due_dates_must_increase', EventForm::save( $event, rt_input( $training, array( 'installment_schedule_text' => "400\n400 2037-06-15\n400 2037-05-15" ) ) )['installment_schedule_template'] );
	assert_same( 'positive_integer_required', EventForm::save( $event, rt_input( $training, array( 'installment_reservation_business_days' => '0' ) ) )['installment_reservation_business_days'] );
	assert_same( 'must_be_before_first_session', EventForm::save( $event, rt_input( $training, array( 'installment_request_closes_local' => '2037-03-10T10:00' ) ) )['installment_request_closes_at'] );
	assert_same( 'price_required_for_installments', EventForm::save( $event, rt_input( $training, array( 'price' => '' ) ) )['installment_schedule_template'] );
	assert_same( '', (string) get_post_meta( $event, 'psz_installments_enabled', true ), 'błędny zapis nic nie zmienia' );

	$short = ct_training( 'Program krótki raty', array( 'schedule_kind' => 'short_program' ) );
	assert_same( 'allowed_only_for_long_program', EventForm::save( $event, rt_input( $short ) )['installments_enabled'] );

	assert_same( array(), EventForm::save( $event, rt_input( $training ) ) );
	assert_same( array(), EventForm::save( $event, rt_input( $training, array( 'installments_enabled' => '', 'installment_schedule_text' => '' ) ) ) );
	$f = Fields::read( $event, Fields::EVENT );
	assert_true( false === $f['installments_enabled'], 'wyłączone' );
	assert_same( 3, count( $f['installment_schedule_template']['items'] ), 'konfiguracja zachowana po wyłączeniu' );
} );

test( 'raty: ustawienia globalne — rachunek, święta, dni przypomnienia', static function (): void {
	$ok = InstallmentSettings::save( array( 'bank_account' => 'PL61 1090 1014 0000 0712 1981 2874', 'holidays' => "2037-12-25\n2037-01-01\n2037-12-25", 'reminder_days' => '7' ) );
	assert_same( array(), $ok );
	assert_same( '61109010140000071219812874', InstallmentOptions::bank() );
	assert_same( array( '2037-01-01', '2037-12-25' ), InstallmentOptions::holidays() );
	assert_same( 7, InstallmentOptions::reminderDays() );

	$bad = InstallmentSettings::save( array( 'bank_account' => '61109010140000071219812875', 'holidays' => 'jutro', 'reminder_days' => '90' ) );
	assert_same( array( 'bank_account', 'holidays', 'reminder_days' ), array_keys( $bad ) );
	assert_same( '61109010140000071219812874', InstallmentOptions::bank(), 'błąd nie zmienia zapisanych ustawień' );
} );
