<?php
/**
 * Dane terminu potrzebne widokom publicznym: plakieta, sesje, lokalizacja, prowadzący, cena i stan sprzedaży.
 * Punkt 3 §8.1, §10. Stan sprzedaży liczy się z WooCommerce (stan i held stock) przy każdym odczycie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\SessionRepository;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\Domain\Capacity;
use Pracownia\Portal\Domain\PolishDate;
use Pracownia\Portal\Domain\SaleState;
use Pracownia\Portal\Seat\Wp\WooStockGateway;
use Throwable;

final class EventData {

	/**
	 * @return array<string,mixed>|null null, gdy to nie termin albo nie da się go pokazać publicznie
	 */
	public static function load( int $eventId ): ?array {
		$post = get_post( $eventId );
		if ( ! $post instanceof \WP_Post || PostTypes::EVENT !== $post->post_type ) {
			return null;
		}
		$f          = Fields::read( $eventId, Fields::EVENT );
		$trainingId = (int) ( $f['training_id'] ?? 0 );
		$training   = $trainingId > 0 && PostTypes::TRAINING === get_post_type( $trainingId ) ? get_post( $trainingId ) : null;

		try {
			$sessions = SessionRepository::list( $eventId );
		} catch ( Throwable $e ) {
			return null;
		}
		$scheduled = array_values( array_filter( $sessions, static fn( array $s ): bool => 'scheduled' === $s['session_status'] ) );
		// Kolejność wierszy to kolejność redakcyjna, nie chronologiczna (§8.1: pierwszy i ostatni dzień).
		$first = null;
		$last  = null;
		foreach ( $scheduled as $s ) {
			if ( null === $first || $s['starts_local'] < $first['starts_local'] ) {
				$first = $s;
			}
			if ( null === $last || $s['ends_local'] > $last['ends_local'] ) {
				$last = $s;
			}
		}
		usort( $sessions, static fn( array $a, array $b ): int => strcmp( (string) $a['starts_local'], (string) $b['starts_local'] ) );
		// Wyjątek lokalizacji sesji (Punkt 2 §7–8): pokazujemy go tylko, gdy różni się od lokalizacji terminu.
		foreach ( $sessions as $i => $s ) {
			$sid                      = (int) ( $s['location_id'] ?? 0 );
			$sessions[ $i ]['venue'] = $sid > 0 && $sid !== (int) ( $f['location_id'] ?? 0 ) ? self::location( $sid ) : null;
		}

		$firstUtc = null;
		if ( $first ) {
			global $wpdb;
			$min      = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(starts_at_utc) FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d AND session_status = 'scheduled'", $eventId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$firstUtc = $min ? new DateTimeImmutable( (string) $min, new DateTimeZone( 'UTC' ) ) : null;
		}

		$location = self::location( (int) ( $f['location_id'] ?? 0 ) );
		$productId = (int) ( $f['product_id'] ?? 0 );
		$product   = $productId > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $productId ) : null;

		$seats = self::seats( $eventId, $productId );
		$state = null;
		if ( null !== $seats ) {
			$state = SaleState::resolve(
				$post->post_status,
				(string) ( $f['domain_status'] ?? 'normal' ),
				$f['sale_start_utc'] instanceof DateTimeImmutable ? $f['sale_start_utc'] : null,
				$f['sale_end_utc'] instanceof DateTimeImmutable ? $f['sale_end_utc'] : null,
				$firstUtc,
				new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ),
				$seats['stock'],
				$seats['holds']
			);
		}

		$data = array(
			'id'            => $eventId,
			'url'           => get_permalink( $eventId ),
			'training_id'   => $trainingId,
			'title'         => $training ? $training->post_title : $post->post_title,
			'training_url'  => $training ? get_permalink( $trainingId ) : '',
			'fields'        => $f,
			'sessions'      => $sessions,
			'scheduled'     => $scheduled,
			'location'      => $location,
			'is_online'     => null === $location,
			'trainers'      => self::trainers( $eventId ),
			'product_id'    => $productId,
			'price'         => $product ? (string) $product->get_regular_price() : '',
			'price_html'    => $product && '' !== (string) $product->get_regular_price() ? wc_price( self::gross( $product ) ) : '',
			'capacity'      => (int) ( $f['capacity_total'] ?? 0 ),
			'seats_left'    => null === $seats ? null : Capacity::saleableNow( $seats['stock'], $seats['holds'] ),
			'state'         => $state,
			'state_label'   => null === $state ? '' : SaleState::label( $state ),
			'can_buy'       => null !== $state && SaleState::canBuy( $state ) && $productId > 0,
			'buy_url'       => $productId > 0 && function_exists( 'wc_get_checkout_url' ) ? add_query_arg( 'add-to-cart', $productId, wc_get_checkout_url() ) : '',
			'range'         => '',
			'plaque'        => null,
			'time_range'    => '',
			'training_post' => $training,
		);
		if ( $first && $last ) {
			$data['range']      = PolishDate::range( (string) $first['starts_local'], (string) $last['ends_local'] );
			$data['plaque']     = PolishDate::plaque( (string) $first['starts_local'], (string) $last['ends_local'] );
			$data['time_range'] = self::timeRange( $scheduled );
		}
		return $data;
	}

	/** Wspólne godziny sesji albo pusty tekst, gdy się różnią (wtedy widać je na liście sesji). */
	private static function timeRange( array $scheduled ): string {
		$ranges = array();
		foreach ( $scheduled as $s ) {
			$ranges[ PolishDate::timeRange( (string) $s['starts_local'], (string) $s['ends_local'] ) ] = true;
		}
		return 1 === count( $ranges ) ? (string) array_key_first( $ranges ) : '';
	}

	/** @return array{stock:int,holds:int}|null null, gdy nie da się wiarygodnie odczytać stanu (fail-closed) */
	private static function seats( int $eventId, int $productId ): ?array {
		if ( $productId < 1 || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		try {
			$gateway = new WooStockGateway( static fn( int $id ): int => $productId );
			return array( 'stock' => $gateway->productStock( $eventId ), 'holds' => $gateway->activeHolds( $eventId ) );
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/** @return array<string,string>|null null = termin online (brak lokalizacji) */
	/** Cena brutto liczona przez WooCommerce (podatki, ceny wpisywane netto lub brutto) — zgodna z kasą. */
	private static function gross( \WC_Product $product ): float {
		$regular = (float) $product->get_regular_price();
		if ( function_exists( 'wc_get_price_including_tax' ) ) {
			return (float) wc_get_price_including_tax( $product, array( 'qty' => 1, 'price' => $regular ) );
		}
		return $regular;
	}

	private static function location( int $locationId ): ?array {
		if ( $locationId < 1 || PostTypes::LOCATION !== get_post_type( $locationId ) ) {
			return null;
		}
		$l = Fields::read( $locationId, Fields::LOCATION );
		return array(
			'name'          => get_the_title( $locationId ),
			'address'       => (string) $l['address'],
			'city'          => (string) $l['city'],
			'directions'    => (string) $l['directions'],
			'accessibility' => (string) $l['accessibility'],
		);
	}

	/** @return list<array{id:int,name:string,role:string,url:string,photo:string}> */
	private static function trainers( int $eventId ): array {
		$out = array();
		try {
			$rows = TrainerRelations::forEvent( $eventId );
		} catch ( Throwable $e ) {
			return $out;
		}
		foreach ( $rows as $r ) {
			$id = $r['trainer_id'];
			if ( 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'name'  => get_the_title( $id ),
				'role'  => (string) $r['role_label'],
				'url'   => (string) get_permalink( $id ),
				'photo' => (string) get_the_post_thumbnail_url( $id, 'medium' ),
			);
		}
		return $out;
	}
}
