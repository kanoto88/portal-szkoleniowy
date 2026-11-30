<?php
/**
 * Strefa sklepu i czas lokalny sesji. Punkt 2 §4 (strefa IANA sklepu), §8 (sesje).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class StoreTimezone {

	public const LOCAL_FORMAT = 'Y-m-d H:i:s';

	/** Tylko identyfikator IANA; stałe przesunięcie ("+01:00", "UTC+1") jest błędem (§4). */
	public static function isIana( string $name ): bool {
		return in_array( $name, DateTimeZone::listIdentifiers(), true );
	}

	/**
	 * Zamienia czas lokalny na UTC.
	 *
	 * @return array{utc: ?DateTimeImmutable, error: ?string} error: invalid_timezone, invalid_local_time, nonexistent_local_time, ambiguous_local_time
	 */
	public static function localToUtc( string $local, string $timezone ): array {
		if ( ! self::isIana( $timezone ) ) {
			return array( 'utc' => null, 'error' => 'invalid_timezone' );
		}
		$utcZone = new DateTimeZone( 'UTC' );
		$naive   = DateTimeImmutable::createFromFormat( '!' . self::LOCAL_FORMAT, $local, $utcZone );
		if ( false === $naive || $naive->format( self::LOCAL_FORMAT ) !== $local ) {
			return array( 'utc' => null, 'error' => 'invalid_local_time' );
		}

		$zone  = new DateTimeZone( $timezone );
		$asTs  = $naive->getTimestamp(); // lokalny zegar potraktowany jak UTC
		$found = array();
		// Przesunięcia obowiązujące dobę przed i po: obejmują każdą zmianę czasu w pobliżu.
		foreach ( array( $asTs - 86400, $asTs + 86400 ) as $probe ) {
			$offset = $zone->getOffset( ( new DateTimeImmutable( '@' . $probe ) ) );
			$ts     = $asTs - $offset;
			if ( $zone->getOffset( new DateTimeImmutable( '@' . $ts ) ) === $offset ) {
				$found[ $ts ] = true;
			}
		}
		if ( 0 === count( $found ) ) {
			return array( 'utc' => null, 'error' => 'nonexistent_local_time' );
		}
		if ( count( $found ) > 1 ) {
			return array( 'utc' => null, 'error' => 'ambiguous_local_time' );
		}
		$ts = (int) array_key_first( $found );
		return array( 'utc' => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $utcZone ), 'error' => null );
	}
}
