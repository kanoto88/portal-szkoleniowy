<?php
/**
 * Walidacja pól wniosku ratalnego (Punkt 3 §12.4). Czysta: nie dotyka bazy ani żądania.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Domain;

final class InstallmentRequestValidator {

	public const PAYER_TYPES = array( 'self', 'other', 'company' );

	/**
	 * @param array<string,mixed> $in
	 * @return array{errors:array<string,string>,clean:array<string,string>}
	 */
	public static function validate( array $in ): array {
		$e = array();
		$c = array();

		foreach ( array( 'first_name' => 100, 'last_name' => 100 ) as $f => $max ) {
			$c[ $f ] = self::text( $in[ $f ] ?? '', $max );
			if ( '' === $c[ $f ] ) {
				$e[ $f ] = 'required';
			}
		}
		$c['email'] = self::email( $in['email'] ?? '' );
		if ( '' === $c['email'] ) {
			$e['email'] = 'invalid_email';
		}
		$c['phone'] = self::text( $in['phone'] ?? '', 40 );
		if ( '' !== $c['phone'] && 1 !== preg_match( '/^[0-9 +().-]{6,40}$/', $c['phone'] ) ) {
			$e['phone'] = 'invalid_phone';
		}

		$type = is_string( $in['payer_type'] ?? null ) ? $in['payer_type'] : '';
		if ( ! in_array( $type, self::PAYER_TYPES, true ) ) {
			$e['payer_type'] = 'required';
			$type            = 'self';
		}
		$c['payer_type'] = $type;

		if ( 'self' === $type ) {
			$c['payer_name']    = trim( $c['first_name'] . ' ' . $c['last_name'] );
			$c['payer_email']   = $c['email'];
			$c['payer_address'] = self::text( $in['payer_address'] ?? '', 400 );
			$c['payer_tax_id']  = '';
		} else {
			$c['payer_name']    = self::text( $in['payer_name'] ?? '', 190 );
			$c['payer_email']   = self::email( $in['payer_email'] ?? '' );
			$c['payer_address'] = self::text( $in['payer_address'] ?? '', 400 );
			$c['payer_tax_id']  = (string) preg_replace( '/[\s-]+/', '', self::text( $in['payer_tax_id'] ?? '', 32 ) );
			if ( '' === $c['payer_name'] ) {
				$e['payer_name'] = 'required';
			}
			if ( '' === $c['payer_email'] ) {
				$e['payer_email'] = 'invalid_email';
			}
			if ( 'company' === $type && ! self::nip( $c['payer_tax_id'] ) ) {
				$e['payer_tax_id'] = 'invalid_nip';
			}
		}
		if ( '' === $c['payer_address'] ) {
			$e['payer_address'] = 'required';
		}

		if ( empty( $in['accept'] ) ) {
			$e['accept'] = 'must_accept_schedule';
		}
		return array( 'errors' => $e, 'clean' => $c );
	}

	public static function nip( string $nip ): bool {
		if ( 1 !== preg_match( '/^\d{10}$/', $nip ) ) {
			return false;
		}
		$w   = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
		$sum = 0;
		foreach ( $w as $i => $weight ) {
			$sum += $weight * (int) $nip[ $i ];
		}
		$check = $sum % 11;
		return 10 !== $check && $check === (int) $nip[9];
	}

	private static function text( mixed $v, int $max ): string {
		$s = is_scalar( $v ) ? trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]+/', '', (string) $v ) ) : '';
		return mb_strlen( $s ) > $max ? mb_substr( $s, 0, $max ) : $s;
	}

	/** Mała litera, bez znaków sterujących; pusty ciąg przy niepoprawnym adresie. */
	private static function email( mixed $v ): string {
		$s = is_scalar( $v ) ? strtolower( trim( (string) $v ) ) : '';
		return strlen( $s ) <= 190 && false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : '';
	}
}
