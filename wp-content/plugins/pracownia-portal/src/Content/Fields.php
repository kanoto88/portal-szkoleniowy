<?php
/**
 * Pola typów treści zapisane jako post meta (klucz = `psz_` + nazwa pola ze specyfikacji)
 * i odczyt z konwersją typów. Punkt 2 §4, §6, §7.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

use DateTimeImmutable;
use DateTimeZone;

final class Fields {

	public const PREFIX = 'psz_';

	/** Typy: int, bool, string, datetime (UTC `Y-m-d H:i:s`), json. */
	public const TRAINING = array(
		'delivery_model'        => 'string',
		'schedule_kind'         => 'string',
		'course_product_id'     => 'int',
		'access_duration_mode'  => 'string',
		'access_duration_value' => 'int',
		'access_duration_unit'  => 'string',
		'access_starts_on'      => 'string',
		'course_invoice_label'  => 'string',
		'completion_rule'       => 'string',
		'completion_threshold'  => 'int',
		'min_attended_sessions' => 'int',
		'excused_policy'        => 'string',
		'certificate_label'     => 'string',
		'program'               => 'string',
		'goals'                 => 'string',
		'requirements'          => 'string',
		'about'                 => 'string',
		'classes'               => 'string',
		'for_whom'              => 'string',
		'materials'             => 'string',
		'method'                => 'string',
		'recording'             => 'string',
		'check_before'          => 'string',
		'faq'                   => 'string',
		'buy_note'              => 'string',
	);

	/**
	 * „Bez limitu miejsc”: pula terminu to ta liczba, więc stan magazynu, rezerwacje, raty i audyt
	 * pojemności działają bez zmian, a widoki nie pokazują liczby miejsc.
	 */
	public const UNLIMITED_CAPACITY = 100000;

	public static function isUnlimited( int $eventId ): bool {
		return '1' === (string) get_post_meta( $eventId, self::PREFIX . 'capacity_unlimited', true );
	}

	public const EVENT = array(
		'training_id'                           => 'int',
		'product_id'                            => 'int',
		'location_id'                           => 'int',
		'domain_status'                         => 'string',
		'sale_start_utc'                        => 'datetime',
		'sale_end_utc'                          => 'datetime',
		'capacity_total'                        => 'int',
		'capacity_unlimited'                    => 'bool',
		'invoice_label'                         => 'string',
		'installments_enabled'                  => 'bool',
		'installment_reservation_business_days' => 'int',
		'installment_request_closes_at'         => 'datetime',
		'installment_reservation_cap_count'     => 'int',
		'installment_schedule_template'         => 'json',
	);

	public const LOCATION = array(
		'address'       => 'string',
		'city'          => 'string',
		'country'       => 'string',
		'directions'    => 'string',
		'accessibility' => 'string',
		'map_data'      => 'string',
		'is_active'     => 'bool',
	);

	public const TRAINER = array(
		'is_active'    => 'bool',
		'tags'         => 'string',
		'publications' => 'string',
	);

	public static function register(): void {
		$map = array(
			PostTypes::TRAINING => self::TRAINING,
			PostTypes::EVENT    => self::EVENT,
			PostTypes::LOCATION => self::LOCATION,
			PostTypes::TRAINER  => self::TRAINER,
		);
		foreach ( $map as $postType => $fields ) {
			foreach ( $fields as $name => $type ) {
				register_post_meta(
					$postType,
					self::PREFIX . $name,
					array(
						'single'       => true,
						'type'         => 'int' === $type ? 'integer' : ( 'bool' === $type ? 'boolean' : 'string' ),
						'show_in_rest' => true,
					)
				);
			}
		}
	}

	/**
	 * Odczyt pól o typach z mapy; brakująca lub pusta wartość daje null (bool: false dla zapisanego "0").
	 *
	 * @param array<string,string> $fields
	 * @return array<string,mixed>
	 */
	public static function read( int $postId, array $fields ): array {
		$out = array();
		foreach ( $fields as $name => $type ) {
			$raw = get_post_meta( $postId, self::PREFIX . $name, true );
			if ( '' === $raw || false === $raw || null === $raw ) {
				$out[ $name ] = 'bool' === $type ? false : null;
				continue;
			}
			$out[ $name ] = self::cast( $raw, $type );
		}
		return $out;
	}

	private static function cast( mixed $raw, string $type ): mixed {
		switch ( $type ) {
			case 'int':
				return is_numeric( $raw ) ? (int) $raw : null;
			case 'bool':
				return in_array( $raw, array( true, 1, '1', 'true' ), true );
			case 'datetime':
				// Niepoprawna lub „znormalizowana” data (np. 2027-02-30) zostaje tekstem, żeby walidacja
				// mogła ją odrzucić, a nie uznać za brak wartości.
				$dt = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $raw, new DateTimeZone( 'UTC' ) );
				return false !== $dt && $dt->format( 'Y-m-d H:i:s' ) === (string) $raw ? $dt : (string) $raw;
			case 'json':
				$decoded = json_decode( (string) $raw, true );
				return is_array( $decoded ) ? $decoded : null;
			default:
				return (string) $raw;
		}
	}
}
