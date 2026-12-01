<?php
/**
 * Dni robocze: poniedziałek–piątek bez świąt z listy, liczone w strefie sklepu. Punkt 2 §16.2.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class BusinessDays {

	/** @param list<string> $holidays daty `Y-m-d` */
	public static function isBusinessDay( DateTimeImmutable $day, array $holidays ): bool {
		return (int) $day->format( 'N' ) <= 5 && ! in_array( $day->format( 'Y-m-d' ), $holidays, true );
	}

	/**
	 * Koniec (23:59:59, czas lokalny) dnia roboczego numer `$days` po dniu `$from`. Dzień złożenia nie liczy się.
	 * Przy `$days = 0` zwraca koniec dnia `$from`.
	 *
	 * @param list<string> $holidays
	 */
	public static function endOfNth( DateTimeImmutable $from, int $days, array $holidays, DateTimeZone $tz ): DateTimeImmutable {
		if ( $days < 0 || $days > 366 ) {
			throw new InvalidArgumentException( 'Liczba dni roboczych poza zakresem.' );
		}
		$day = $from->setTimezone( $tz )->setTime( 0, 0, 0 );
		$n   = 0;
		while ( $n < $days ) {
			$day = $day->modify( '+1 day' );
			if ( self::isBusinessDay( $day, $holidays ) ) {
				++$n;
			}
		}
		return $day->setTime( 23, 59, 59 );
	}
}
