<?php
/**
 * Ochrona formularza rat przed automatami (Punkt 3 §12.4): podpisany znacznik czasu (zbyt szybkie i zbyt stare
 * wysłanie odpada), pole-pułapka oraz limity IP i e-maila. Limit e-maila jest pomocniczy (aliasy go omijają);
 * główną ochroną jest limit puli pod blokadą terminu. Brak zewnętrznego CAPTCHA — do decyzji.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

final class RequestGuard {

	public const MIN_SECONDS = 3;
	public const MAX_SECONDS = 7200;
	public const IP_LIMIT    = 5;     // wniosków na godzinę z jednego adresu
	public const EMAIL_LIMIT = 3;     // prób na dobę dla jednego e-maila
	public const PAYER_LIMIT = 5;     // prób na dobę dla jednego płatnika (znormalizowany e-mail płatnika)

	public static function token( ?int $now = null ): string {
		$ts = (string) ( $now ?? time() );
		return $ts . '.' . substr( hash_hmac( 'sha256', 'psz-form:' . $ts, wp_salt( 'nonce' ) ), 0, 24 );
	}

	public static function tokenOk( string $token, ?int $now = null ): bool {
		if ( 1 !== preg_match( '/^(\d{9,11})\.([a-f0-9]{24})$/', $token, $m ) || ! hash_equals( substr( hash_hmac( 'sha256', 'psz-form:' . $m[1], wp_salt( 'nonce' ) ), 0, 24 ), $m[2] ) ) {
			return false;
		}
		$age = ( $now ?? time() ) - (int) $m[1];
		return $age >= self::MIN_SECONDS && $age <= self::MAX_SECONDS;
	}

	/** Pole-pułapka musi zostać puste. @param array<string,mixed> $in */
	public static function honeypotClean( array $in ): bool {
		return '' === trim( (string) ( $in['website'] ?? '' ) );
	}

	public static function limited( string $ip, string $email, string $payerEmail = '' ): bool {
		return (int) get_transient( self::key( 'ip', $ip ) ) >= self::IP_LIMIT
			|| ( '' !== $email && (int) get_transient( self::key( 'em', $email ) ) >= self::EMAIL_LIMIT )
			|| ( '' !== $payerEmail && (int) get_transient( self::key( 'py', $payerEmail ) ) >= self::PAYER_LIMIT );
	}

	public static function hit( string $ip, string $email, string $payerEmail = '' ): void {
		self::bump( self::key( 'ip', $ip ), HOUR_IN_SECONDS );
		if ( '' !== $email ) {
			self::bump( self::key( 'em', $email ), DAY_IN_SECONDS );
		}
		if ( '' !== $payerEmail ) {
			self::bump( self::key( 'py', $payerEmail ), DAY_IN_SECONDS );
		}
	}

	private static function bump( string $key, int $ttl ): void {
		set_transient( $key, (int) get_transient( $key ) + 1, $ttl );
	}

	private static function key( string $kind, string $value ): string {
		return 'psz_ir_' . $kind . '_' . substr( md5( strtolower( $value ) ), 0, 20 );
	}
}
