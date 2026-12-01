<?php
/**
 * E-mail po wniosku ratalnym: kwoty, terminy, numer rachunku i tytuły przelewów (Punkt 1 §4.3 pkt 4).
 * Uczestnik i płatnik (jeśli to inny adres) dostają tylko dane potrzebne do swojej roli.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use Pracownia\Portal\Domain\Iban;
use Pracownia\Portal\Domain\PolishDate;

final class PlanMailer {

	public static function money( int $minor, string $currency ): string {
		return number_format( $minor / 100, 2, ',', ' ' ) . ' ' . $currency;
	}

	/** @return list<string> adresy, do których wysłano wiadomość */
	public static function sendRequestMails( int $planId, string $eventTitle, string $confirmUrl ): array {
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan || ! is_array( $plan['registration'] ) || ! is_array( $plan['payer'] ) ) {
			return array();
		}
		$reg   = $plan['registration'];
		$payer = $plan['payer'];
		$sent  = array();

		$schedule = self::scheduleText( $plan );
		$bank     = Iban::format( (string) $plan['bank_account_snapshot'] );
		$due      = PolishDate::dayMonthShort( substr( (string) $plan['first_payment_due_at'], 0, 10 ) . ' 00:00:00' );

		$common = "Wniosek o płatność ratalną za: {$eventTitle}\n\nHarmonogram:\n{$schedule}\nRachunek do wpłat: {$bank}\n"
			. "Pierwszą ratę wpłać do {$due}. Miejsce jest zarezerwowane do czasu księgowania wpłaty.\n"
			. "Tytuł przelewu podany przy każdej racie pozwala nam przypisać wpłatę, prosimy o jego użycie.\n";

		$participant = (string) $reg['participant_email'];
		$body        = 'Dzień dobry ' . $reg['participant_first_name'] . ",\n\n" . $common . "\nPodgląd wniosku: {$confirmUrl}\n\nPracownia Rozwoju";
		if ( wp_mail( $participant, 'Wniosek o raty: ' . $eventTitle, $body ) ) {
			$sent[] = $participant;
		}

		$payerEmail = (string) $payer['email'];
		if ( strtolower( $payerEmail ) !== strtolower( $participant ) ) {
			$body = 'Dzień dobry ' . $payer['display_name'] . ",\n\nZłożono wniosek o raty, w którym jesteś płatnikiem (uczestnik: {$reg['participant_first_name']} {$reg['participant_last_name']}).\n\n" . $common . "\nPracownia Rozwoju";
			if ( wp_mail( $payerEmail, 'Raty za szkolenie: ' . $eventTitle, $body ) ) {
				$sent[] = $payerEmail;
			}
		}
		return $sent;
	}

	/** @param array<string,mixed> $plan */
	private static function scheduleText( array $plan ): string {
		$cur = (string) $plan['currency'];
		$out = '';
		foreach ( (array) $plan['installments'] as $i ) {
			$out .= sprintf( "  Rata %d: %s do %s, tytuł przelewu: %s\n", (int) $i['installment_number'], self::money( (int) $i['amount_minor'], $cur ), (string) $i['due_date'], PaymentPlanService::transferTitle( (int) $plan['id'], (int) $i['installment_number'] ) );
		}
		return $out;
	}
}
