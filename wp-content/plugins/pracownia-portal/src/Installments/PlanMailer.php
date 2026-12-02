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

	/**
	 * Przypomnienie o racie (na tydzień przed terminem). Uczestnik i płatnik (jeśli inny adres) dostają ten sam zestaw
	 * informacji potrzebnych do wpłaty: kwotę, termin, tytuł przelewu i rachunek.
	 *
	 * @return list<string> adresy, do których wysłano
	 */
	public static function sendReminder( int $planId, int $number, string $eventTitle ): array {
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan || ! is_array( $plan['registration'] ) || ! is_array( $plan['payer'] ) ) {
			return array();
		}
		$row = null;
		foreach ( (array) $plan['installments'] as $i ) {
			if ( (int) $i['installment_number'] === $number ) {
				$row = $i;
			}
		}
		if ( null === $row ) {
			return array();
		}
		$cur  = (string) $plan['currency'];
		$text = sprintf(
			"Przypominamy o racie %d za: %s\n\nKwota: %s\nTermin wpłaty: %s\nTytuł przelewu: %s\nRachunek: %s\n\nJeśli wpłata została już wykonana, prosimy zignorować tę wiadomość.\n\nPracownia Rozwoju",
			$number,
			$eventTitle,
			self::money( (int) $row['amount_minor'], $cur ),
			(string) $row['due_date'],
			PaymentPlanService::transferTitle( $planId, $number ),
			Iban::format( (string) $plan['bank_account_snapshot'] )
		);
		// Płatnik jest adresem rozstrzygającym (to on płaci): jeśli jego wiadomość nie wyjdzie, nie wysyłamy nic i zadanie
		// ponowi całość. Kopia dla uczestnika (gdy to inna osoba) jest dodatkiem i jej błąd nie blokuje przypomnienia.
		$subject     = sprintf( 'Rata %d: termin wpłaty %s', $number, (string) $row['due_date'] );
		$payer       = (string) $plan['payer']['email'];
		$participant = (string) $plan['registration']['participant_email'];
		if ( ! wp_mail( $payer, $subject, $text ) ) {
			return array();
		}
		$sent = array( $payer );
		if ( strtolower( $payer ) !== strtolower( $participant ) && wp_mail( $participant, $subject, $text ) ) {
			$sent[] = $participant;
		}
		return $sent;
	}

	/** Alert dla Finansów: pierwsza wpłata nie wpłynęła w terminie. Miejsce zostaje zajęte, decyzja należy do człowieka. */
	public static function sendFirstPaymentAlert( int $planId, string $eventTitle, string $to ): bool {
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan || ! is_array( $plan['registration'] ) ) {
			return false;
		}
		$r    = $plan['registration'];
		$text = sprintf(
			"Minął termin pierwszej wpłaty ratalnej.\n\nSzkolenie: %s\nUczestnik: %s %s <%s>\nPlan: %d (tytuł przelewu %s)\nTermin: %s UTC\nMiejsce pozostaje zajęte; zdecyduj, czy anulować wniosek, czy dać więcej czasu.",
			$eventTitle,
			$r['participant_first_name'],
			$r['participant_last_name'],
			$r['participant_email'],
			$planId,
			PaymentPlanService::transferTitle( $planId, 1 ),
			(string) $plan['first_payment_due_at']
		);
		return wp_mail( $to, 'Raty: brak pierwszej wpłaty (plan ' . $planId . ')', $text );
	}

	/** Wiadomość do płatnika (i uczestnika, jeśli to inna osoba) o anulowaniu planu. */
	public static function sendCancellation( int $planId, string $eventTitle, int $paidMinor ): bool {
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan || ! is_array( $plan['registration'] ) || ! is_array( $plan['payer'] ) ) {
			return false;
		}
		$text = sprintf(
			"Plan ratalny na szkolenie „%s” (plan %d) został anulowany, a miejsce zwolnione.\n%s\nW razie pytań odpowiedz na tę wiadomość.\n\nPracownia Rozwoju",
			$eventTitle,
			$planId,
			$paidMinor > 0 ? sprintf( "Zaksięgowane wpłaty (%s) zostaną rozliczone przez nasz dział finansów; skontaktujemy się w sprawie zwrotu.\n", self::money( $paidMinor, (string) $plan['currency'] ) ) : "Nie zaksięgowano żadnych wpłat.\n"
		);
		$payer = (string) $plan['payer']['email'];
		$ok    = wp_mail( $payer, 'Anulowano plan ratalny (plan ' . $planId . ')', $text );
		$part  = (string) $plan['registration']['participant_email'];
		if ( strtolower( $part ) !== strtolower( $payer ) ) {
			// Porażka któregokolwiek adresu = niedostarczone: zadanie ponowi całość (lepsza powtórka niż brak wiadomości).
			$ok = wp_mail( $part, 'Anulowano plan ratalny (plan ' . $planId . ')', $text ) && $ok;
		}
		return $ok;
	}

	/** Zadanie dla Finansów: anulowany plan ma zaksięgowane wpłaty do zwrotu (zwrot wykonuje człowiek). */
	public static function sendRefundDue( int $planId, string $eventTitle, int $paidMinor, string $to ): bool {
		$plan = PaymentPlanService::load( $planId );
		if ( null === $plan || ! is_array( $plan['registration'] ) ) {
			return false;
		}
		$r    = $plan['registration'];
		$text = sprintf(
			"Anulowano plan ratalny z zaksięgowanymi wpłatami.\n\nSzkolenie: %s\nUczestnik: %s %s <%s>\nPlan: %d\nDo rozliczenia: %s\n\nZwrot wykonaj ręcznie; system go nie zleca.",
			$eventTitle,
			$r['participant_first_name'],
			$r['participant_last_name'],
			$r['participant_email'],
			$planId,
			self::money( $paidMinor, (string) $plan['currency'] )
		);
		return wp_mail( $to, 'Raty: zwrot po anulowaniu planu ' . $planId, $text );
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
