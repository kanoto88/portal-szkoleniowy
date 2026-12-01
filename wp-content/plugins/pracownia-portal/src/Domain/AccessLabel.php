<?php
/**
 * Czytelny opis czasu dostępu do kursu: „6 miesięcy”, „1 rok”, „bezterminowo”. Punkt 2 §9, Punkt 3 §7.3.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class AccessLabel {

	private const FORMS = array(
		'day'   => array( 'dzień', 'dni', 'dni' ),
		'month' => array( 'miesiąc', 'miesiące', 'miesięcy' ),
		'year'  => array( 'rok', 'lata', 'lat' ),
	);

	/** Pusty tekst, gdy ustawienia dostępu są niepoprawne (wtedy nie zgadujemy). */
	public static function label( ?string $mode, ?int $value, ?string $unit ): string {
		if ( AccessDuration::MODE_INDEFINITE === $mode ) {
			return 'bezterminowo';
		}
		if ( AccessDuration::MODE_FIXED !== $mode || null === $value || $value < 1 || ! isset( self::FORMS[ (string) $unit ] ) ) {
			return '';
		}
		$f = self::FORMS[ (string) $unit ];
		if ( 1 === $value ) {
			$form = $f[0];
		} elseif ( $value % 10 >= 2 && $value % 10 <= 4 && ( $value % 100 < 12 || $value % 100 > 14 ) ) {
			$form = $f[1];
		} else {
			$form = $f[2];
		}
		return $value . ' ' . $form;
	}
}
