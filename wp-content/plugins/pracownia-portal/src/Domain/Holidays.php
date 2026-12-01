<?php
/**
 * Lista świąt do liczenia dni roboczych: jedna data `RRRR-MM-DD` w wierszu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class Holidays {

	/** @return array{dates:list<string>,invalid:list<string>} daty posortowane i bez duplikatów */
	public static function parse( string $text ): array {
		$dates   = array();
		$invalid = array();
		foreach ( preg_split( '/[\s,;]+/', trim( $text ) ) ?: array() as $token ) {
			if ( '' === $token ) {
				continue;
			}
			$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $token, new DateTimeZone( 'UTC' ) );
			if ( false !== $d && $d->format( 'Y-m-d' ) === $token ) {
				$dates[ $token ] = true;
			} else {
				$invalid[] = $token;
			}
		}
		$list = array_keys( $dates );
		sort( $list );
		return array( 'dates' => $list, 'invalid' => $invalid );
	}
}
