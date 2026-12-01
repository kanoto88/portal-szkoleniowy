<?php
/**
 * Formularz wniosku ratalnego i strona wyniku (Punkt 3 §12.4, §13). Dane osobowe nie trafiają do adresu strony.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\InstallmentOptions;
use Pracownia\Portal\Domain\Iban;
use Pracownia\Portal\Installments\PaymentPlanService;
use Pracownia\Portal\Installments\PlanMailer;

final class InstallmentViews {

	private const MESSAGES = array(
		'required'            => 'To pole jest wymagane.',
		'invalid_email'       => 'Podaj poprawny adres e-mail.',
		'invalid_phone'       => 'Podaj poprawny numer telefonu.',
		'invalid_nip'         => 'Niepoprawny NIP.',
		'must_accept_schedule' => 'Zaakceptuj harmonogram, aby złożyć wniosek.',
	);

	private const STATUS = array(
		PaymentPlanService::ACTIVE_EXISTS => 'Na ten adres e-mail jest już złożony wniosek o raty na ten termin.',
		PaymentPlanService::POOL_FULL     => 'Pula miejsc dostępnych na raty jest wyczerpana. Możesz zapłacić za całość w zwykłym zakupie.',
		PaymentPlanService::NO_SEAT       => 'Wszystkie miejsca są zajęte lub chwilowo zarezerwowane.',
		PaymentPlanService::CLOSED        => 'Przyjmowanie wniosków o raty na ten termin jest zamknięte.',
		PaymentPlanService::SCHEDULE_CHANGED => 'Harmonogram rat zmienił się, zanim wysłałeś wniosek. Sprawdź go poniżej i zaakceptuj ponownie.',
		PaymentPlanService::BUSY          => 'System jest chwilowo zajęty. Spróbuj ponownie za chwilę.',
		PaymentPlanService::FAILED        => 'Nie udało się zapisać wniosku. Spróbuj ponownie lub skontaktuj się z nami.',
		'rate_limited'                    => 'Zbyt wiele prób. Spróbuj ponownie później.',
		'bot'                             => 'Nie udało się zweryfikować formularza. Odśwież stronę i spróbuj ponownie.',
	);

	/**
	 * @param array<string,mixed>  $e        EventData
	 * @param array<string,string> $values   wartości pól (po błędzie)
	 * @param array<string,string> $errors   kody błędów pól
	 */
	public static function form( array $e, string $actionUrl, string $requestKey, string $token, array $values = array(), array $errors = array(), string $statusCode = '' ): string {
		$f      = $e['fields'];
		$cur    = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'PLN';
		$h      = '<section class="psz-installments"><h1>Raty: ' . esc_html( (string) $e['title'] ) . '</h1>';
		$h     .= '<p>' . esc_html( (string) $e['range'] ) . ( $e['is_online'] ? ' · Online' : ' · ' . esc_html( (string) ( $e['location']['city'] ?? '' ) ) ) . '</p>';
		if ( '' !== $statusCode && isset( self::STATUS[ $statusCode ] ) ) {
			$h .= '<p class="psz-notice" role="alert">' . esc_html( self::STATUS[ $statusCode ] ) . '</p>';
		}
		$h     .= self::scheduleBlock( (array) $f['installment_schedule_template'], $cur, (int) $f['installment_reservation_business_days'], InstallmentOptions::bank() );
		$h     .= '<form method="post" class="psz-form" action="' . esc_url( $actionUrl ) . '">';
		$h     .= '<input type="hidden" name="action" value="psz_installment_request"><input type="hidden" name="event_id" value="' . (int) $e['id'] . '">';
		$h     .= '<input type="hidden" name="request_key" value="' . esc_attr( $requestKey ) . '"><input type="hidden" name="form_token" value="' . esc_attr( $token ) . '"><input type="hidden" name="schedule_digest" value="' . esc_attr( PaymentPlanService::digest( $e ) ) . '">';
		$h     .= wp_nonce_field( 'psz_installment_request_' . (int) $e['id'], '_psz_nonce', true, false );
		$h     .= '<div class="psz-hp" aria-hidden="true" style="position:absolute;left:-9999px"><label>Nie wypełniaj <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
		$h     .= '<h2>Uczestnik</h2>';
		foreach ( array( 'first_name' => 'Imię', 'last_name' => 'Nazwisko', 'email' => 'E-mail', 'phone' => 'Telefon (opcjonalnie)' ) as $k => $label ) {
			$h .= self::field( $k, $label, $values, $errors, 'email' === $k ? 'email' : ( 'phone' === $k ? 'tel' : 'text' ) );
		}
		$type = $values['payer_type'] ?? 'self';
		$h   .= '<h2>Płatnik</h2><fieldset><legend>Kto płaci</legend>';
		foreach ( array( 'self' => 'Uczestnik płaci sam', 'other' => 'Inna osoba', 'company' => 'Firma' ) as $k => $label ) {
			$h .= '<label><input type="radio" name="payer_type" value="' . esc_attr( $k ) . '"' . checked( $type, $k, false ) . '> ' . esc_html( $label ) . '</label> ';
		}
		$h   .= '</fieldset>' . self::err( 'payer_type', $errors );
		$h   .= self::field( 'payer_name', 'Imię i nazwisko lub nazwa firmy płatnika (gdy płaci inny podmiot)', $values, $errors );
		$h   .= self::field( 'payer_email', 'E-mail płatnika (gdy płaci inny podmiot)', $values, $errors, 'email' );
		$h   .= self::field( 'payer_tax_id', 'NIP (firma)', $values, $errors );
		$h   .= self::field( 'payer_address', 'Adres do rozliczenia', $values, $errors );
		$h   .= '<p><label><input type="checkbox" name="accept" value="1"' . checked( ! empty( $values['accept'] ) && PaymentPlanService::SCHEDULE_CHANGED !== $statusCode, true, false ) . '> Akceptuję powyższy harmonogram rat i warunki płatności ratalnej.</label>' . self::err( 'accept', $errors ) . '</p>';
		$h   .= '<button type="submit" class="psz-btn psz-btn--red">Złóż wniosek o raty</button></form></section>';
		return $h;
	}

	/** @param array<string,mixed> $template */
	private static function scheduleBlock( array $template, string $cur, int $days, string $bank ): string {
		$h = '<h2>Harmonogram</h2><ol class="psz-schedule">';
		foreach ( (array) ( $template['items'] ?? array() ) as $i => $item ) {
			$when = 0 === $i ? 'w ciągu ' . $days . ' dni roboczych od wniosku' : 'do ' . esc_html( (string) $item['due'] );
			$h   .= '<li>' . esc_html( PlanMailer::money( (int) $item['amount_minor'], $cur ) ) . ' — ' . $when . '</li>';
		}
		return $h . '</ol><p>Rachunek do wpłat: <strong>' . esc_html( Iban::format( $bank ) ) . '</strong></p><p>Miejsce jest dla Ciebie zarezerwowane od złożenia wniosku. Rezerwacja nie wygasa automatycznie; jeśli pierwsza wpłata nie wpłynie w terminie, odezwiemy się do Ciebie.</p>';
	}

	/** @param array<string,string> $values @param array<string,string> $errors */
	private static function field( string $name, string $label, array $values, array $errors, string $type = 'text' ): string {
		$tag = 'payer_address' === $name
			? '<textarea id="psz-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="3">' . esc_textarea( $values[ $name ] ?? '' ) . '</textarea>'
			: '<input id="psz-' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $values[ $name ] ?? '' ) . '">';
		return '<p><label for="psz-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><br>' . $tag . self::err( $name, $errors ) . '</p>';
	}

	/** @param array<string,string> $errors */
	private static function err( string $name, array $errors ): string {
		return isset( $errors[ $name ] ) ? '<span class="psz-field-error" role="alert">' . esc_html( self::MESSAGES[ $errors[ $name ] ] ?? 'Popraw to pole.' ) . '</span>' : '';
	}

	/** Strona wyniku: harmonogram, rachunek, tytuły przelewów. Bez adresu i NIP-u. @param array<string,mixed> $plan */
	public static function result( array $plan, string $eventTitle ): string {
		$cur = (string) $plan['currency'];
		if ( in_array( (string) $plan['status'], array( 'cancelled', 'cancelling' ), true ) ) {
			// Anulowany plan: bez harmonogramu, rachunku i tytułów przelewów, żeby raty nie wyglądały na płatne.
			return '<section class="psz-installments"><h1>Plan ratalny anulowany</h1><p>' . esc_html( $eventTitle ) . '. Miejsce zostało zwolnione, a raty nie są już do zapłaty. Nie dokonuj wpłat. W sprawie zaksięgowanych wcześniej wpłat skontaktujemy się z Tobą; w razie pytań odpowiedz na wiadomość e-mail od nas.</p></section>';
		}
		$h   = '<section class="psz-installments"><h1>Wniosek o raty złożony</h1><p>' . esc_html( $eventTitle ) . '. Miejsce jest zarezerwowane. Wysłaliśmy potwierdzenie na podane adresy e-mail.</p>';
		$h  .= '<h2>Harmonogram i tytuły przelewów</h2><table class="psz-schedule-table"><thead><tr><th>Rata</th><th>Kwota</th><th>Termin</th><th>Tytuł przelewu</th></tr></thead><tbody>';
		foreach ( (array) $plan['installments'] as $i ) {
			$h .= '<tr><td>' . (int) $i['installment_number'] . '</td><td>' . esc_html( PlanMailer::money( (int) $i['amount_minor'], $cur ) ) . '</td><td>' . esc_html( (string) $i['due_date'] ) . '</td><td>' . esc_html( PaymentPlanService::transferTitle( (int) $plan['id'], (int) $i['installment_number'] ) ) . '</td></tr>';
		}
		$h .= '</tbody></table><p>Rachunek do wpłat: <strong>' . esc_html( Iban::format( (string) $plan['bank_account_snapshot'] ) ) . '</strong></p>';
		$h .= '<p>Przypomnienie o kolejnej racie wyślemy e-mailem na tydzień przed jej terminem.</p></section>';
		return $h;
	}

	public static function unavailable( string $text ): string {
		return '<section class="psz-installments"><h1>Raty</h1><p class="psz-notice">' . esc_html( $text ) . '</p></section>';
	}
}
