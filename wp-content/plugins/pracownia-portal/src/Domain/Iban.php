<?php
/**
 * Numer rachunku do wpłat ratalnych: polski NRB/IBAN (26 cyfr, opcjonalnie prefiks PL) z sumą kontrolną mod 97.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class Iban {

	/** @return string|null 26 cyfr lub null, gdy niepoprawny */
	public static function normalizePl( string $input ): ?string {
		$s = strtoupper( (string) preg_replace( '/[\s-]+/', '', $input ) );
		if ( 0 === strpos( $s, 'PL' ) ) {
			$s = substr( $s, 2 );
		}
		if ( 1 !== preg_match( '/^\d{26}$/', $s ) ) {
			return null;
		}
		// Przeniesienie „PL00” na koniec jako 252100 + sprawdzenie reszty z dzielenia.
		$moved = substr( $s, 2 ) . '2521' . substr( $s, 0, 2 );
		$rem   = 0;
		foreach ( str_split( $moved ) as $d ) {
			$rem = ( $rem * 10 + (int) $d ) % 97;
		}
		return 1 === $rem ? $s : null;
	}

	/** Postać do wyświetlania: „12 3456 7890 …”. */
	public static function format( string $nrb ): string {
		return trim( substr( $nrb, 0, 2 ) . ' ' . implode( ' ', str_split( substr( $nrb, 2 ), 4 ) ) );
	}
}
