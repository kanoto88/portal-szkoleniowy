<?php
/**
 * Koniec dostępu do kursu. Punkt 2 §4.
 *
 * Wszystkie jednostki kończą się o 23:59:59 ostatniego dnia w strefie IANA sklepu.
 * day: dzień aktywacji jest dniem pierwszym. month/year: odpowiadająca data kalendarzowa,
 * a przy jej braku ostatni dzień miesiąca (29 lutego + rok = 28 lutego).
 * Wynik jest utrwalany jako UTC i nie zmienia się po późniejszej edycji kursu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class AccessDuration {

	public const MODE_FIXED      = 'fixed';
	public const MODE_INDEFINITE = 'indefinite';
	public const UNITS           = array( 'day', 'month', 'year' );

	/** @return ?DateTimeImmutable koniec dostępu w UTC; null dla dostępu bezterminowego */
	public static function expiresAtUtc( DateTimeImmutable $activatedAt, string $mode, ?int $value, ?string $unit, string $storeTimezone ): ?DateTimeImmutable {
		if ( self::MODE_INDEFINITE === $mode ) {
			return null;
		}
		if ( self::MODE_FIXED !== $mode || null === $value || $value < 1 || ! in_array( $unit, self::UNITS, true ) ) {
			throw new InvalidArgumentException( 'Niepoprawne warunki dostępu.' );
		}
		if ( ! StoreTimezone::isIana( $storeTimezone ) ) {
			throw new InvalidArgumentException( 'Strefa sklepu musi być identyfikatorem IANA.' );
		}

		$zone  = new DateTimeZone( $storeTimezone );
		$local = $activatedAt->setTimezone( $zone );
		$y     = (int) $local->format( 'Y' );
		$m     = (int) $local->format( 'n' );
		$d     = (int) $local->format( 'j' );

		if ( 'day' === $unit ) {
			$last = $local->setDate( $y, $m, $d )->modify( '+' . ( $value - 1 ) . ' days' );
		} else {
			$months      = 'month' === $unit ? $value : $value * 12;
			$index       = ( $y * 12 + ( $m - 1 ) ) + $months;
			$ty          = intdiv( $index, 12 );
			$tm          = $index % 12 + 1;
			$daysInMonth = (int) ( new DateTimeImmutable( sprintf( '%04d-%02d-01', $ty, $tm ), $zone ) )->format( 't' );
			$last        = $local->setDate( $ty, $tm, min( $d, $daysInMonth ) );
		}

		// Konstrukcja z komponentów, bez setTime na istniejącym obiekcie, by nie zależeć od DST.
		$end = new DateTimeImmutable( $last->format( 'Y-m-d' ) . ' 23:59:59', $zone );
		return $end->setTimezone( new DateTimeZone( 'UTC' ) );
	}
}
