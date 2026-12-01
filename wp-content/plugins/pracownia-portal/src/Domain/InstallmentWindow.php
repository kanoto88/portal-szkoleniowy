<?php
/**
 * Okno rezerwacji wniosku ratalnego. Punkt 2 §16.2: reservation_expires_at ≤ grace_expires_at < pierwsza sesja.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class InstallmentWindow {

	public const OK       = 'ok';
	public const CLOSED   = 'closed';
	public const TOO_NEAR = 'too_near';

	/**
	 * @param DateTimeImmutable $now               moment złożenia wniosku
	 * @param DateTimeImmutable $closesAt          `installment_request_closes_at`
	 * @param DateTimeImmutable $firstSessionStart początek pierwszej sesji
	 * @param list<string>      $holidays          święta `Y-m-d`
	 * @return array{status:string,reservation_expires_at:?DateTimeImmutable,grace_expires_at:?DateTimeImmutable}
	 */
	public static function compute(
		DateTimeImmutable $now,
		DateTimeImmutable $closesAt,
		DateTimeImmutable $firstSessionStart,
		int $reservationBusinessDays,
		int $graceBusinessDays,
		array $holidays,
		DateTimeZone $tz
	): array {
		$none = array( 'status' => self::CLOSED, 'reservation_expires_at' => null, 'grace_expires_at' => null );
		if ( $now > $closesAt || $now >= $firstSessionStart ) {
			return $none;
		}
		$byDays      = BusinessDays::endOfNth( $now, $reservationBusinessDays, $holidays, $tz );
		$reservation = $byDays < $closesAt ? $byDays : $closesAt;
		$grace       = $graceBusinessDays > 0 ? BusinessDays::endOfNth( $reservation, $graceBusinessDays, $holidays, $tz ) : $reservation;
		if ( $grace >= $firstSessionStart ) {
			// Nie mieści się rezerwacja z okresem ochronnym przed pierwszą sesją: formularz zamknięty wcześniej.
			return array( 'status' => self::TOO_NEAR, 'reservation_expires_at' => null, 'grace_expires_at' => null );
		}
		return array( 'status' => self::OK, 'reservation_expires_at' => $reservation, 'grace_expires_at' => $grace );
	}
}
