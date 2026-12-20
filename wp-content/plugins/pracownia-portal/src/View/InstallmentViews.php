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
		$f     = $e['fields'];
		$cur   = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'PLN';
		$items = array_values( (array) ( ( (array) $f['installment_schedule_template'] )['items'] ?? array() ) );
		$days  = (int) $f['installment_reservation_business_days'];
		$total = 0;
		$amts  = array();
		foreach ( $items as $item ) {
			$total += (int) $item['amount_minor'];
			$amts[] = (int) $item['amount_minor'];
		}
		$count = count( $items );
		$same  = $count > 0 && count( array_unique( $amts ) ) === 1;
		$place = $e['is_online'] ? 'Online' : (string) ( $e['location']['city'] ?? '' );

		$h  = '<section class="psz-installments psz-inst">';
		$h .= '<p class="psz-inst__eyebrow">' . esc_html( implode( ' · ', array_filter( array( (string) $e['title'], (string) $e['range'], $place ) ) ) ) . '</p>';
		$h .= '<h1 class="psz-inst__title">Jak chcesz zapłacić za szkolenie?</h1>';
		if ( '' !== $statusCode && isset( self::STATUS[ $statusCode ] ) ) {
			$h .= '<p class="psz-notice" role="alert">' . esc_html( self::STATUS[ $statusCode ] ) . '</p>';
		}

		// Wybór sposobu płatności: jednorazowo (zwykły zakup) albo raty (ta strona).
		$h .= '<div class="psz-inst__choice">';
		if ( ! empty( $e['can_buy'] ) && '' !== (string) $e['price_html'] && '' !== (string) $e['buy_url'] ) {
			$h .= '<a class="psz-inst__option" href="' . esc_url( (string) $e['buy_url'] ) . '"><span class="psz-inst__option-label">Jednorazowo</span>'
				. '<span class="psz-inst__option-price">' . wp_kses_post( (string) $e['price_html'] ) . '</span>'
				. '<span class="psz-inst__option-note">Płatność online od razu, bez wniosku.</span><span class="psz-inst__option-link">Kup miejsce →</span></a>';
		}
		$h .= '<div class="psz-inst__option psz-inst__option--on"><span class="psz-inst__badge">Wybrane</span><span class="psz-inst__option-label">W ' . (int) $count . ' ' . self::plural( $count, 'racie', 'ratach', 'ratach' ) . '</span>'
			. '<span class="psz-inst__option-price">' . esc_html( $same ? self::short( $amts[0], $cur ) : self::short( $total, $cur ) ) . ( $same ? ' <small>/ rata</small>' : ' <small>razem</small>' ) . '</span>'
			. '<span class="psz-inst__option-note">' . ( $same ? 'Razem ' . esc_html( self::short( $total, $cur ) ) . '. ' : '' ) . 'Miejsce rezerwujemy od razu po wysłaniu wniosku.</span></div>';
		$h .= '</div>';

		$h .= self::calendar( $items, $cur, $days );

		$h .= '<div class="psz-inst__box">';
		$h .= '<aside class="psz-inst__next" aria-label="Co dalej"><h3>Co dalej?</h3><ul>'
			. '<li>Miejsce jest dla Ciebie zarezerwowane od złożenia wniosku. Potwierdzenie z harmonogramem wyślemy e-mailem.</li>'
			. '<li>Pierwszą ratę wpłacasz w ciągu ' . (int) $days . ' dni roboczych. Rezerwacja nie wygasa automatycznie; jeśli wpłata nie wpłynie w terminie, odezwiemy się.</li>'
			. '<li>Przed każdą kolejną ratą przypomnimy Ci e-mailem tydzień wcześniej.</li></ul>'
			. '<p class="psz-inst__bank">Rachunek do wpłat<strong>' . esc_html( Iban::format( InstallmentOptions::bank() ) ) . '</strong></p></aside>';
		$h .= '<form method="post" class="psz-form psz-inst__form" action="' . esc_url( $actionUrl ) . '">';
		$h .= '<input type="hidden" name="action" value="psz_installment_request"><input type="hidden" name="event_id" value="' . (int) $e['id'] . '">';
		$h .= '<input type="hidden" name="request_key" value="' . esc_attr( $requestKey ) . '"><input type="hidden" name="form_token" value="' . esc_attr( $token ) . '"><input type="hidden" name="schedule_digest" value="' . esc_attr( PaymentPlanService::digest( $e ) ) . '">';
		$h .= wp_nonce_field( 'psz_installment_request_' . (int) $e['id'], '_psz_nonce', true, false );
		$h .= '<div class="psz-hp" aria-hidden="true" style="position:absolute;left:-9999px"><label>Nie wypełniaj <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
		$h .= '<h2>Uczestnik</h2><div class="psz-inst__grid">';
		foreach ( array( 'first_name' => 'Imię', 'last_name' => 'Nazwisko', 'email' => 'E-mail', 'phone' => 'Telefon (opcjonalnie)' ) as $k => $label ) {
			$h .= self::field( $k, $label, $values, $errors, 'email' === $k ? 'email' : ( 'phone' === $k ? 'tel' : 'text' ) );
		}
		$type = $values['payer_type'] ?? 'self';
		$h   .= '</div><h2>Płatnik</h2><fieldset class="psz-inst__payer"><legend>Kto płaci?</legend>';
		foreach ( array( 'self' => 'Płacę sam(a)', 'other' => 'Inna osoba', 'company' => 'Firma (faktura)' ) as $k => $label ) {
			$h .= '<label class="psz-inst__tile"><input type="radio" name="payer_type" value="' . esc_attr( $k ) . '"' . checked( $type, $k, false ) . '> <span>' . esc_html( $label ) . '</span></label>';
		}
		$h   .= '</fieldset>' . self::err( 'payer_type', $errors );
		$h   .= '<div class="psz-inst__grid psz-inst__payer-fields" data-payer="' . esc_attr( $type ) . '">';
		$h   .= self::field( 'payer_name', 'Imię i nazwisko lub nazwa firmy płatnika', $values, $errors );
		$h   .= self::field( 'payer_email', 'E-mail płatnika', $values, $errors, 'email' );
		$h   .= self::field( 'payer_tax_id', 'NIP firmy', $values, $errors );
		$h   .= self::field( 'payer_address', 'Adres do rozliczenia', $values, $errors );
		$h   .= '</div>';
		$h   .= '<p class="psz-inst__accept"><label><input type="checkbox" name="accept" value="1"' . checked( ! empty( $values['accept'] ) && PaymentPlanService::SCHEDULE_CHANGED !== $statusCode, true, false ) . '> Akceptuję powyższy harmonogram rat i warunki płatności ratalnej.</label>' . self::err( 'accept', $errors ) . '</p>';
		$h   .= '<button type="submit" class="psz-btn psz-btn--red">Wyślij wniosek o raty</button></form></div>';
		$h   .= '<script>(function(){var b=document.querySelector(".psz-inst__payer-fields");if(!b){return;}var f=b.closest("form");function u(){var r=f.querySelector("input[name=payer_type]:checked");b.setAttribute("data-payer",r?r.value:"self");}f.addEventListener("change",function(e){if(e.target.name==="payer_type"){u();}});u();})();</script>';
		return $h . '</section>';
	}

	/** Kalendarz rat: każda rata jako kartka kalendarza z dniem, miesiącem, kwotą i sumą narastającą. @param list<array<string,mixed>> $items */
	private static function calendar( array $items, string $cur, int $days ): string {
		$months = array( 1 => 'sty', 'lut', 'mar', 'kwi', 'maj', 'cze', 'lip', 'sie', 'wrz', 'paź', 'lis', 'gru' );
		$h      = '<h2 class="psz-inst__h2">Kalendarz rat</h2><ol class="psz-cal" aria-label="Harmonogram rat">';
		$sum    = 0;
		foreach ( $items as $i => $item ) {
			$sum += (int) $item['amount_minor'];
			$due  = (string) ( $item['due'] ?? '' );
			if ( 0 === $i || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $due, $m ) ) {
				$top = 0 === $i ? 'Na start' : 'Rata';
				$big = 0 === $i ? (string) $days : '—';
				$sub = 0 === $i ? 'dni roboczych od wniosku' : $due;
			} else {
				$top = $months[ (int) $m[2] ] . ' ' . $m[1];
				$big = (string) (int) $m[3];
				$sub = 'termin wpłaty';
			}
			$h .= '<li class="psz-cal__page' . ( 0 === $i ? ' psz-cal__page--first' : '' ) . '"><span class="psz-cal__top">' . esc_html( $top ) . '</span>'
				. '<span class="psz-cal__day">' . esc_html( $big ) . '</span><span class="psz-cal__sub">' . esc_html( $sub ) . '</span>'
				. '<span class="psz-cal__amt">' . esc_html( self::short( (int) $item['amount_minor'], $cur ) ) . '</span>'
				. '<span class="psz-cal__n">Rata ' . (int) ( $i + 1 ) . ' · razem ' . esc_html( self::short( $sum, $cur ) ) . '</span></li>';
		}
		return $h . '</ol>';
	}

	/** Kwota bez groszy, gdy są zerowe; złotówki jako „zł”. */
	private static function short( int $minor, string $cur ): string {
		$unit = 'PLN' === $cur ? 'zł' : $cur;
		return ( 0 === $minor % 100 ? number_format( $minor / 100, 0, ',', ' ' ) : number_format( $minor / 100, 2, ',', ' ' ) ) . ' ' . $unit;
	}

	private static function plural( int $n, string $one, string $few, string $many ): string {
		if ( 1 === $n ) {
			return $one;
		}
		return ( $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 10 || $n % 100 >= 20 ) ) ? $few : $many;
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
