<?php
/**
 * Adres terminu: `{szkolenie}-{miejsce-lub-online}-{data}`. Punkt 3 §4.
 * Przykład: `praca-z-trauma-warszawa-2027-03-14`, `praca-z-trauma-online-2027-05-10`.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class EventSlug {

	private const MAP = array(
		'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
		'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n', 'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
	);

	/** @param ?string $place miasto stacjonarnego terminu; null lub pusty = online */
	public static function build( string $trainingTitle, ?string $place, string $firstSessionDate ): string {
		$parts = array(
			self::slugify( $trainingTitle ),
			null === $place || '' === trim( $place ) ? 'online' : self::slugify( $place ),
			$firstSessionDate,
		);
		return implode( '-', array_filter( $parts, static fn( string $p ): bool => '' !== $p ) );
	}

	public static function slugify( string $text ): string {
		$t = strtr( $text, self::MAP );
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t );
		$t = (string) preg_replace( '/[^a-z0-9]+/', '-', $t );
		return trim( $t, '-' );
	}
}
