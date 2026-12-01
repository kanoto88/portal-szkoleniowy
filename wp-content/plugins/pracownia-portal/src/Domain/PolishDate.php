<?php
/**
 * Polskie daty do plakiety i list terminów. Punkt 3 §10.1 (plakieta daty), §8.1.
 *
 * Pracuje na czasie lokalnym sesji (`Y-m-d H:i:s`), więc nie zależy od strefy serwera.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class PolishDate {

	private const WEEKDAYS      = array( 1 => 'poniedziałek', 2 => 'wtorek', 3 => 'środa', 4 => 'czwartek', 5 => 'piątek', 6 => 'sobota', 7 => 'niedziela' );
	private const WEEKDAYS_SHORT = array( 1 => 'pon.', 2 => 'wt.', 3 => 'śr.', 4 => 'czw.', 5 => 'pt.', 6 => 'sob.', 7 => 'niedz.' );
	private const MONTHS_GEN    = array( 1 => 'stycznia', 2 => 'lutego', 3 => 'marca', 4 => 'kwietnia', 5 => 'maja', 6 => 'czerwca', 7 => 'lipca', 8 => 'sierpnia', 9 => 'września', 10 => 'października', 11 => 'listopada', 12 => 'grudnia' );

	private const MONTHS_NOM    = array( 1 => 'styczeń', 2 => 'luty', 3 => 'marzec', 4 => 'kwiecień', 5 => 'maj', 6 => 'czerwiec', 7 => 'lipiec', 8 => 'sierpień', 9 => 'wrzesień', 10 => 'październik', 11 => 'listopad', 12 => 'grudzień' );

	private static function parse( string $local ): DateTimeImmutable {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $local, new DateTimeZone( 'UTC' ) );
		if ( false === $d ) {
			throw new \InvalidArgumentException( 'Niepoprawny czas lokalny.' );
		}
		return $d;
	}

	/** „13–14 marca 2027”, „30 marca – 2 kwietnia 2027”, „30 grudnia 2027 – 2 stycznia 2028”, „13 marca 2027”. */
	public static function range( string $startLocal, string $endLocal ): string {
		$a = self::parse( $startLocal );
		$b = self::parse( $endLocal );
		$da = (int) $a->format( 'j' );
		$db = (int) $b->format( 'j' );
		$ma = (int) $a->format( 'n' );
		$mb = (int) $b->format( 'n' );
		$ya = $a->format( 'Y' );
		$yb = $b->format( 'Y' );

		if ( $a->format( 'Y-m-d' ) === $b->format( 'Y-m-d' ) ) {
			return "{$da} " . self::MONTHS_GEN[ $ma ] . " {$ya}";
		}
		if ( $ya === $yb && $ma === $mb ) {
			return "{$da}–{$db} " . self::MONTHS_GEN[ $ma ] . " {$ya}";
		}
		if ( $ya === $yb ) {
			return "{$da} " . self::MONTHS_GEN[ $ma ] . " – {$db} " . self::MONTHS_GEN[ $mb ] . " {$ya}";
		}
		return "{$da} " . self::MONTHS_GEN[ $ma ] . " {$ya} – {$db} " . self::MONTHS_GEN[ $mb ] . " {$yb}";
	}

	/**
	 * Części plakiety daty (A1): dzień tygodnia lub zakres dni, dzień lub zakres, miesiąc z rokiem.
	 * Dla terminu rozciągniętego na więcej niż jeden miesiąc plakieta pokazuje pierwszy dzień,
	 * a pełny zakres jest w nagłówku obok.
	 *
	 * @return array{weekday: string, day: string, month_year: string}
	 */
	public static function plaque( string $startLocal, string $endLocal ): array {
		$a  = self::parse( $startLocal );
		$b  = self::parse( $endLocal );
		$wa = (int) $a->format( 'N' );
		$wb = (int) $b->format( 'N' );

		$sameDay   = $a->format( 'Y-m-d' ) === $b->format( 'Y-m-d' );
		$sameMonth = $a->format( 'Y-m' ) === $b->format( 'Y-m' );

		if ( $sameDay || ! $sameMonth ) {
			return array(
				'weekday'    => self::WEEKDAYS_SHORT[ $wa ],
				'day'        => (string) (int) $a->format( 'j' ),
				'month_year' => self::MONTHS_GEN[ (int) $a->format( 'n' ) ] . ' ' . $a->format( 'Y' ),
			);
		}
		return array(
			'weekday'    => self::WEEKDAYS_SHORT[ $wa ] . '–' . self::WEEKDAYS_SHORT[ $wb ],
			'day'        => (int) $a->format( 'j' ) . '–' . (int) $b->format( 'j' ),
			'month_year' => self::MONTHS_GEN[ (int) $a->format( 'n' ) ] . ' ' . $a->format( 'Y' ),
		);
	}

	/** „sobota, 13 marca 2027” dla jednej daty. */
	public static function full( string $local ): string {
		$d = self::parse( $local );
		return self::WEEKDAYS[ (int) $d->format( 'N' ) ] . ', ' . (int) $d->format( 'j' ) . ' ' . self::MONTHS_GEN[ (int) $d->format( 'n' ) ] . ' ' . $d->format( 'Y' );
	}

	/** „9:00–16:00”. */
	public static function timeRange( string $startLocal, string $endLocal ): string {
		$a = self::parse( $startLocal );
		$b = self::parse( $endLocal );
		return (int) $a->format( 'G' ) . $a->format( ':i' ) . '–' . (int) $b->format( 'G' ) . $b->format( ':i' );
	}

	/** Krótka data do list: „13 mar”. */
	public static function dayMonthShort( string $local ): string {
		$d = self::parse( $local );
		return (int) $d->format( 'j' ) . ' ' . mb_substr( self::MONTHS_GEN[ (int) $d->format( 'n' ) ], 0, 3 );
	}

	/** „marzec 2027”. */
	public static function monthTitle( int $year, int $month ): string {
		if ( $month < 1 || $month > 12 ) {
			throw new \InvalidArgumentException( 'Niepoprawny miesiąc.' );
		}
		return self::MONTHS_NOM[ $month ] . ' ' . $year;
	}
}
