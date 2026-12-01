<?php
/**
 * Normalizacja danych z formularzy edytora (bez WordPressa, testowana jednostkowo).
 * Nie waliduje reguł domenowych: zamienia surowe pola na typowane wartości, a niepoprawne
 * wartości zostawia w postaci tekstu, żeby walidacja domenowa mogła je odrzucić.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

final class FormInput {

	public static function text( mixed $v, int $max = 255 ): string {
		if ( ! is_scalar( $v ) ) {
			return '';
		}
		$s = trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', (string) $v ) ?? '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}

	/** @return int|null|false null = puste, false = niepoprawne */
	public static function int( mixed $v ): int|null|false {
		$s = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $s ) {
			return null;
		}
		return 1 === preg_match( '/^-?\d{1,12}$/', $s ) ? (int) $s : false;
	}

	/** Cena: `1200`, `1200.5`, `1200,50`; puste = null, niepoprawne = false. Zwraca postać `123.45`. */
	public static function price( mixed $v ): string|null|false {
		$s = is_scalar( $v ) ? str_replace( ',', '.', trim( (string) $v ) ) : '';
		if ( '' === $s ) {
			return null;
		}
		if ( 1 !== preg_match( '/^\d{1,9}(\.\d{1,2})?$/', $s ) ) {
			return false;
		}
		return number_format( (float) $s, 2, '.', '' );
	}

	/**
	 * Wartość pola datetime-local (`2027-03-10T09:00`) lub tekstu `2027-03-10 09:00[:00]` na `Y-m-d H:i:s`.
	 *
	 * @return string|null|false null = puste, false = niepoprawne
	 */
	public static function localDateTime( mixed $v ): string|null|false {
		$s = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $s ) {
			return null;
		}
		if ( 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', $s, $m ) ) {
			return false;
		}
		return $m[1] . ' ' . $m[2] . ':' . ( isset( $m[3] ) && '' !== $m[3] ? substr( $m[3], 1 ) : '00' );
	}

	/**
	 * Wiersze sesji z formularza. Puste wiersze bez id są pomijane; wiersz z id i zaznaczonym
	 * „usuń” jest pomijany (synchronizacja usunie go z bazy). Niepoprawne daty zostają jako tekst.
	 *
	 * @return list<array{id: ?int, starts_local: string, ends_local: string, timezone: string, session_status: string, is_required: bool, location_id: ?int}>
	 */
	public static function sessions( mixed $raw, string $timezone ): array {
		$out = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = self::int( $row['id'] ?? null );
			if ( ! empty( $row['delete'] ) && is_int( $id ) && $id > 0 ) {
				continue;
			}
			$from = self::localDateTime( $row['starts_local'] ?? null );
			$to   = self::localDateTime( $row['ends_local'] ?? null );
			if ( null === $from && null === $to && ( ! is_int( $id ) || $id < 1 ) ) {
				continue;
			}
			$loc   = self::int( $row['location_id'] ?? null );
			$out[] = array(
				'id'             => is_int( $id ) && $id > 0 ? $id : null,
				'starts_local'   => false === $from ? self::text( $row['starts_local'] ?? '' ) : (string) $from,
				'ends_local'     => false === $to ? self::text( $row['ends_local'] ?? '' ) : (string) $to,
				'timezone'       => $timezone,
				'session_status' => self::text( $row['session_status'] ?? 'scheduled', 16 ),
				'is_required'    => '0' !== (string) ( $row['is_required'] ?? '1' ),
				'location_id'    => is_int( $loc ) && $loc > 0 ? $loc : null,
			);
		}
		return $out;
	}

	/**
	 * @return list<array{trainer_id: int, role_label: string}> bez pustych i bez duplikatów (pierwszy wygrywa)
	 */
	public static function trainers( mixed $raw ): array {
		$out  = array();
		$seen = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $row ) {
			$id = is_array( $row ) ? self::int( $row['trainer_id'] ?? null ) : null;
			if ( ! is_int( $id ) || $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = array(
				'trainer_id' => $id,
				'role_label' => self::text( $row['role_label'] ?? '', 128 ),
			);
		}
		return $out;
	}
}
