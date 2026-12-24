<?php
/**
 * Zapis formularza terminu: pola, sesje, prowadzący i produkt. Punkt 2 §5, §6, §8, §9.
 *
 * Najpierw waliduje całość i dopiero potem zapisuje, więc błąd w polu nie zostawia terminu
 * częściowo zmienionego. Zwraca kody błędów (pusta lista = zapisano). Uprawnienia i nonce
 * sprawdza wywołujący (metabox); ta klasa nie czyta `$_POST`.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\ContentGuard;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\ProductService;
use Pracownia\Portal\Content\SessionRepository;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\Domain\EventRules;
use Pracownia\Portal\Domain\EventSlug;
use Pracownia\Portal\Domain\InstallmentSchedule;
use Pracownia\Portal\Domain\StoreTimezone;
use Pracownia\Portal\Seat\Wp\MysqlEventLock;
use RuntimeException;

final class EventForm {

	/**
	 * @param array<string,mixed> $in           surowe dane formularza
	 * @param bool|null           $wasPublished czy termin był opublikowany przed tym zapisem (null = wg bieżącego statusu).
	 *                                          Opublikowany termin jest walidowany jak do publikacji i odrzucany w całości,
	 *                                          żeby zostać w ostatniej poprawnej wersji; nieopublikowany zapisuje się,
	 *                                          a publikację cofa ContentGuard.
	 * @return array<string,string>
	 */
	public static function save( int $eventId, array $in, ?bool $wasPublished = null ): array {
		try {
			return self::run( $eventId, $in, $wasPublished );
		} catch ( RuntimeException $ex ) {
			// Odczyt lub zapis bazy się nie powiódł: kończymy bez zmian, błąd trafia do edytora.
			return array( 'save' => 'save_failed' );
		}
	}

	/** @param array<string,mixed> $in @return array<string,string> */
	private static function run( int $eventId, array $in, ?bool $wasPublished ): array {
		if ( PostTypes::EVENT !== get_post_type( $eventId ) ) {
			return array( 'event' => 'not_an_event' );
		}
		$tz = wp_timezone_string();
		if ( ! StoreTimezone::isIana( $tz ) ) {
			return array( 'timezone' => 'store_timezone_must_be_iana' );
		}

		$e = array();

		$trainingId = FormInput::int( $in['training_id'] ?? null );
		if ( ! is_int( $trainingId ) || PostTypes::TRAINING !== get_post_type( $trainingId ) ) {
			$e['training_id'] = 'training_required';
		}
		$locationId = FormInput::int( $in['location_id'] ?? null );
		if ( false === $locationId || ( is_int( $locationId ) && $locationId > 0 && PostTypes::LOCATION !== get_post_type( $locationId ) ) ) {
			$e['location_id'] = 'invalid';
		}
		$status = FormInput::text( $in['domain_status'] ?? 'normal', 16 );
		if ( ! in_array( $status, EventRules::DOMAIN_STATUSES, true ) ) {
			$e['domain_status'] = 'invalid';
		}
		// Po utworzeniu produktu ustawienie „bez limitu” jest zablokowane jak liczba miejsc (pole wyłączone nie przychodzi).
		$unlimited = (int) get_post_meta( $eventId, Fields::PREFIX . 'product_id', true ) > 0 ? Fields::isUnlimited( $eventId ) : ! empty( $in['capacity_unlimited'] );
		$capacity  = $unlimited ? Fields::UNLIMITED_CAPACITY : FormInput::int( $in['capacity_total'] ?? null );
		if ( ! is_int( $capacity ) || $capacity < 1 ) {
			$e['capacity_total'] = 'positive_integer_required';
		}
		$price = FormInput::price( $in['price'] ?? null );
		if ( false === $price ) {
			$e['price'] = 'invalid_price';
		}

		$inst = self::installments( $eventId, $in, $price, $tz, $e );

		$sale = array();
		foreach ( array( 'sale_start', 'sale_end' ) as $k ) {
			$local = FormInput::localDateTime( $in[ $k . '_local' ] ?? null );
			if ( false === $local ) {
				$e[ $k . '_utc' ] = 'invalid_local_time';
			} elseif ( null === $local ) {
				$sale[ $k ] = null;
			} else {
				$r = StoreTimezone::localToUtc( $local, $tz );
				if ( null !== $r['error'] ) {
					$e[ $k . '_utc' ] = $r['error'];
				} else {
					$sale[ $k ] = $r['utc'];
				}
			}
		}

		$sessions = self::sessionsWithTimezones( $eventId, FormInput::sessions( $in['sessions'] ?? array(), $tz ), $tz, ! empty( $in['confirm_timezone'] ) );
		foreach ( $sessions as $i => $s ) {
			foreach ( EventRules::validateSession( $s ) as $field => $code ) {
				$e[ "sessions.$i.$field" ] = $code;
			}
			if ( null !== $s['location_id'] && PostTypes::LOCATION !== get_post_type( $s['location_id'] ) ) {
				$e[ "sessions.$i.location_id" ] = 'invalid';
			}
		}

		// Id sesji z przestarzałego formularza (np. usuniętej przez inną osobę) odrzucamy przed jakimkolwiek zapisem.
		$known = array_map( static fn( array $r ): int => (int) $r['id'], SessionRepository::list( $eventId ) );
		foreach ( $sessions as $i => $s ) {
			if ( null !== $s['id'] && ! in_array( (int) $s['id'], $known, true ) ) {
				$e[ "sessions.$i.id" ] = 'stale_session';
			}
		}

		$trainers = FormInput::trainers( $in['trainers'] ?? array() );
		foreach ( $trainers as $t ) {
			if ( PostTypes::TRAINER !== get_post_type( $t['trainer_id'] ) ) {
				$e['trainers'] = 'not_a_trainer';
			}
		}

		// Stan zmienia wyłącznie serwis miejsc (§12): pojemności istniejącego produktu nie edytujemy tutaj.
		$productId = (int) get_post_meta( $eventId, Fields::PREFIX . 'product_id', true );
		if ( $productId > 0 && is_int( $capacity ) && $capacity !== (int) get_post_meta( $eventId, Fields::PREFIX . 'capacity_total', true ) ) {
			$e['capacity_total'] = 'capacity_locked_after_product';
		}

		if ( array() !== $e ) {
			return $e;
		}

		// Reguły dotyczące całego terminu sprawdzamy na proponowanych danych przed zapisem (§6).
		$wasPublished ??= in_array( get_post_status( $eventId ), array( 'publish', 'future' ), true );
		$e             = self::crossFieldErrors( $eventId, (int) $trainingId, $locationId, $status, (int) $capacity, $sale, $sessions, null !== $price || $productId > 0, $wasPublished, $inst );
		if ( array() !== $e ) {
			return $e;
		}

		try {
			self::persist( $eventId, (int) $trainingId, $locationId, $status, (int) $capacity, $in, $sale, $sessions, $trainers, $wasPublished, $inst );
		} catch ( RuntimeException $ex ) {
			return array( 'save' => 'save_failed' );
		}

		$errors = array();
		if ( null !== $price ) {
			try {
				( new ProductService( new MysqlEventLock( 5 ) ) )->ensureForEvent( $eventId, $price );
			} catch ( RuntimeException $ex ) {
				$errors['product'] = 'product_failed';
			}
		}
		return $errors + ContentGuard::enforce( $eventId );
	}

	/**
	 * Istniejące sesje zachowują swoją strefę, dopóki edytor jawnie nie potwierdzi przeliczenia
	 * na strefę sklepu (§8); nowe sesje dostają strefę sklepu.
	 *
	 * @param list<array<string,mixed>> $sessions
	 * @return list<array<string,mixed>>
	 */
	private static function sessionsWithTimezones( int $eventId, array $sessions, string $storeTz, bool $confirmChange ): array {
		if ( $confirmChange ) {
			return $sessions;
		}
		$stored = array();
		foreach ( SessionRepository::list( $eventId ) as $row ) {
			$stored[ (int) $row['id'] ] = (string) $row['timezone'];
		}
		foreach ( $sessions as $i => $s ) {
			if ( null !== $s['id'] && isset( $stored[ (int) $s['id'] ] ) ) {
				$sessions[ $i ]['timezone'] = $stored[ (int) $s['id'] ];
			}
		}
		return $sessions;
	}

	/**
	 * @param array<string,?DateTimeImmutable> $sale
	 * @param list<array<string,mixed>>        $sessions
	 * @return array<string,string>
	 */
	private static function crossFieldErrors( int $eventId, int $trainingId, int|null|false $locationId, string $status, int $capacity, array $sale, array $sessions, bool $hasProduct, bool $publishing, array $inst ): array {
		$event = Fields::read( $eventId, Fields::EVENT );
		$event = array_merge(
			$event,
			array(
				'training_id'    => $trainingId,
				'location_id'    => is_int( $locationId ) ? $locationId : null,
				'domain_status'  => $status,
				'capacity_total' => $capacity,
				'sale_start_utc' => $sale['sale_start'] ?? null,
				'sale_end_utc'   => $sale['sale_end'] ?? null,
			),
			$inst
		);
		if ( $hasProduct && empty( $event['product_id'] ) ) {
			$event['product_id'] = 1; // produkt powstanie z podanej ceny po zapisie
		}
		$training = Fields::read( $trainingId, Fields::TRAINING );
		$errors   = EventRules::validate( $training, $event, $sessions, $publishing );
		unset( $errors['training_id'] ); // „szkolenie musi być terminowe” zgłasza ContentGuard przy publikacji
		return $errors;
	}

	/**
	 * @param array<string,mixed>                $in
	 * @param array<string,?DateTimeImmutable>   $sale
	 * @param list<array<string,mixed>>          $sessions
	 * @param list<array<string,mixed>>          $trainers
	 * @param array<string,mixed>                $inst
	 */
	private static function persist( int $eventId, int $trainingId, int|null|false $locationId, string $status, int $capacity, array $in, array $sale, array $sessions, array $trainers, bool $wasPublished, array $inst ): void {
		// Najpierw tabele własne w jednej transakcji (sesje i prowadzący); dopiero po jej zatwierdzeniu pola.
		// Błąd cofa całość, więc nieudany zapis nie zostawia częściowo zmienionego terminu.
		global $wpdb;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'Nie udało się rozpocząć transakcji terminu.' );
		}
		try {
			SessionRepository::sync( $eventId, $sessions, false );
			TrainerRelations::setForEvent( $eventId, $trainers, false );
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Nie udało się zatwierdzić terminu.' );
			}
		} catch ( \Throwable $ex ) {
			$wpdb->query( 'ROLLBACK' );
			throw $ex instanceof RuntimeException ? $ex : new RuntimeException( $ex->getMessage(), 0, $ex );
		}

		self::assignSlug( $eventId, $trainingId, $locationId, $sessions, $wasPublished );

		self::set( $eventId, 'training_id', $trainingId );
		self::set( $eventId, 'location_id', is_int( $locationId ) && $locationId > 0 ? $locationId : null );
		self::set( $eventId, 'domain_status', $status );
		self::set( $eventId, 'capacity_total', $capacity );
		$unlimited = Fields::UNLIMITED_CAPACITY === $capacity && ( ! empty( $in['capacity_unlimited'] ) || Fields::isUnlimited( $eventId ) );
		self::set( $eventId, 'capacity_unlimited', $unlimited ? '1' : null );
		$label = FormInput::text( $in['invoice_label'] ?? '' );
		self::set( $eventId, 'invoice_label', '' === $label ? null : $label );
		foreach ( array( 'sale_start' => 'sale_start_utc', 'sale_end' => 'sale_end_utc' ) as $k => $meta ) {
			$dt = $sale[ $k ] ?? null;
			self::set( $eventId, $meta, $dt instanceof DateTimeImmutable ? $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : null );
		}
		self::set( $eventId, 'installments_enabled', ! empty( $inst['installments_enabled'] ) ? '1' : null );
		if ( ! empty( $inst['installments_enabled'] ) ) {
			// Przy wyłączonych ratach zostawiamy zapisaną konfigurację (przypadkowe odznaczenie jej nie kasuje).
			self::set( $eventId, 'installment_reservation_business_days', $inst['installment_reservation_business_days'] );
			self::set( $eventId, 'installment_reservation_cap_count', $inst['installment_reservation_cap_count'] );
			$closes = $inst['installment_request_closes_at'] ?? null;
			self::set( $eventId, 'installment_request_closes_at', $closes instanceof DateTimeImmutable ? $closes->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : null );
			self::set( $eventId, 'installment_schedule_template', wp_json_encode( $inst['installment_schedule_template'] ) );
		}
	}

	/**
	 * Konfiguracja rat z formularza (Punkt 2 §6). Gdy raty są wyłączone, zwraca tylko flagę — reszta nie jest
	 * walidowana ani zapisywana. Suma rat musi równać się cenie terminu (formularz albo istniejący produkt).
	 *
	 * @param array<string,mixed>  $in
	 * @param array<string,string> $e   błędy (uzupełniane)
	 * @return array<string,mixed> pola do połączenia z danymi terminu w EventRules
	 */
	private static function installments( int $eventId, array $in, string|null|false $price, string $tz, array &$e ): array {
		if ( empty( $in['installments_enabled'] ) ) {
			return array( 'installments_enabled' => false );
		}
		$out = array( 'installments_enabled' => true );

		$days = FormInput::int( $in['installment_reservation_business_days'] ?? null );
		$out['installment_reservation_business_days'] = is_int( $days ) ? $days : null;
		if ( ! is_int( $days ) || $days < 1 || $days > 60 ) {
			$e['installment_reservation_business_days'] = 'positive_integer_required';
		}
		$cap = FormInput::int( $in['installment_reservation_cap_count'] ?? null );
		$out['installment_reservation_cap_count'] = is_int( $cap ) ? $cap : null;
		if ( ! is_int( $cap ) || $cap < 1 ) {
			$e['installment_reservation_cap_count'] = 'positive_integer_required';
		}

		$out['installment_request_closes_at'] = null;
		$local = FormInput::localDateTime( $in['installment_request_closes_local'] ?? null );
		if ( false === $local ) {
			$e['installment_request_closes_at'] = 'invalid_local_time';
		} elseif ( null !== $local ) {
			$r = StoreTimezone::localToUtc( $local, $tz );
			if ( null !== $r['error'] ) {
				$e['installment_request_closes_at'] = $r['error'];
			} else {
				$out['installment_request_closes_at'] = $r['utc'];
			}
		}

		$parsed = InstallmentSchedule::parseLines( (string) ( $in['installment_schedule_text'] ?? '' ) );
		if ( null !== $parsed['error'] ) {
			$e['installment_schedule_template'] = $parsed['error'];
			return $out;
		}
		$out['installment_schedule_template'] = $parsed['template'];
		$productId = (int) get_post_meta( $eventId, Fields::PREFIX . 'product_id', true );
		$priceStr  = is_string( $price ) ? $price : ( $productId > 0 && function_exists( 'wc_get_product' ) && wc_get_product( $productId ) ? (string) wc_get_product( $productId )->get_regular_price() : '' );
		$total     = '' === $priceStr ? null : InstallmentSchedule::minor( $priceStr );
		if ( null === $total ) {
			$e['installment_schedule_template'] = 'price_required_for_installments';
			return $out;
		}
		$errors = InstallmentSchedule::validate( $parsed['template'], $total );
		if ( array() !== $errors ) {
			$e['installment_schedule_template'] = $errors['installment_schedule_template'];
		}
		return $out;
	}

	/**
	 * Adres terminu `{szkolenie}-{miejsce-lub-online}-{data}` (Punkt 3 §4) ustawiamy tylko dla terminu,
	 * który jeszcze nie jest opublikowany: zmiana opublikowanego adresu wymaga przekierowania 301.
	 *
	 * @param list<array<string,mixed>> $sessions
	 */
	private static function assignSlug( int $eventId, int $trainingId, int|null|false $locationId, array $sessions, bool $wasPublished ): void {
		// Pierwsza publikacja (zapis ze statusem publish, ale wcześniej nieopublikowany) też generuje adres.
		if ( $wasPublished || in_array( get_post_status( $eventId ), array( 'private', \Pracownia\Portal\Content\LifecycleGuard::ARCHIVED ), true ) ) {
			return;
		}
		$first = null;
		foreach ( $sessions as $s ) {
			if ( 'scheduled' === $s['session_status'] && ( null === $first || $s['starts_local'] < $first ) ) {
				$first = (string) $s['starts_local'];
			}
		}
		if ( null === $first ) {
			return;
		}
		$city = is_int( $locationId ) && $locationId > 0 ? (string) get_post_meta( $locationId, Fields::PREFIX . 'city', true ) : '';
		$slug = EventSlug::build( get_the_title( $trainingId ), '' === $city ? null : $city, substr( $first, 0, 10 ) );
		if ( '' === $slug ) {
			return;
		}
		$unique = wp_unique_post_slug( $slug, $eventId, (string) get_post_status( $eventId ), PostTypes::EVENT, 0 );
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->posts, array( 'post_name' => $unique ), array( 'ID' => $eventId ) ) ) {
			throw new RuntimeException( 'Nie udało się ustawić adresu terminu.' );
		}
		clean_post_cache( $eventId );
	}

	private static function set( int $postId, string $field, mixed $value ): void {
		if ( null === $value ) {
			delete_post_meta( $postId, Fields::PREFIX . $field );
		} else {
			update_post_meta( $postId, Fields::PREFIX . $field, $value );
		}
	}
}
