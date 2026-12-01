<?php
/**
 * Termin pierwszej wpłaty wniosku ratalnego. Decyzja właściciela produktu (1 grudnia 2026): rezerwacja miejsca
 * ratalnego NIE wygasa — na program wielomiesięczny nikt nie dołączy w trakcie, więc zwolnione miejsce nie
 * miałoby nabywcy. Po terminie pierwszej wpłaty system tylko alarmuje Finanse, a decyzję podejmuje człowiek.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class InstallmentWindow {

	public const OK     = 'ok';
	public const CLOSED = 'closed';

	/**
	 * @param DateTimeImmutable $now               moment złożenia wniosku
	 * @param DateTimeImmutable $closesAt          `installment_request_closes_at`
	 * @param DateTimeImmutable $firstSessionStart początek pierwszej sesji
	 * @param list<string>      $holidays          święta `Y-m-d`
	 * @return array{status:string,first_payment_due_at:?DateTimeImmutable}
	 */
	public static function compute(
		DateTimeImmutable $now,
		DateTimeImmutable $closesAt,
		DateTimeImmutable $firstSessionStart,
		int $firstPaymentBusinessDays,
		array $holidays,
		DateTimeZone $tz
	): array {
		if ( $now > $closesAt || $now >= $firstSessionStart ) {
			return array( 'status' => self::CLOSED, 'first_payment_due_at' => null );
		}
		return array(
			'status'               => self::OK,
			'first_payment_due_at' => BusinessDays::endOfNth( $now, $firstPaymentBusinessDays, $holidays, $tz ),
		);
	}
}
