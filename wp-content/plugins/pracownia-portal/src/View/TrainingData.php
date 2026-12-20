<?php
/**
 * Dane szkolenia lub kursu do widoków publicznych. Punkt 3 §7.3, §9.
 *
 * Wariant `scheduled` pokazuje terminy; `self_paced` (kurs) pokazuje cenę, czas dostępu i zakup
 * bezpośrednio na stronie szkolenia — bez fikcyjnego terminu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\TrainerRelations;
use Pracownia\Portal\Domain\AccessLabel;
use Throwable;

final class TrainingData {

	private const KINDS = array(
		'single_session' => 'Jednodniowe',
		'short_program'  => 'Kilkudniowe',
		'long_program'   => 'Program kilkumiesięczny',
	);

	/**
	 * @return array<string,mixed>|null null, gdy to nie opublikowane szkolenie
	 */
	public static function load( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || PostTypes::TRAINING !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$f        = Fields::read( $id, Fields::TRAINING );
		$isCourse = 'self_paced' === ( $f['delivery_model'] ?? '' );

		try {
			$trainers = TrainerData::fromRows( TrainerRelations::forTraining( $id ) );
		} catch ( Throwable $e ) {
			$trainers = array();
		}

		$data = array(
			'id'           => $id,
			'title'        => get_the_title( $id ),
			'url'          => (string) get_permalink( $id ),
			'summary'      => (string) $post->post_excerpt,
			'is_course'    => $isCourse,
			'kind_label'   => $isCourse ? 'Kurs do samodzielnej pracy' : (string) ( self::KINDS[ (string) ( $f['schedule_kind'] ?? '' ) ] ?? '' ),
			'about'        => (string) ( $f['about'] ?? '' ),
			'classes'      => (string) ( $f['classes'] ?? '' ),
			'program'      => (string) ( $f['program'] ?? '' ),
			'goals'        => (string) ( $f['goals'] ?? '' ),
			'requirements' => (string) ( $f['requirements'] ?? '' ),
			'trainers'     => $trainers,
			'photo'        => (string) get_the_post_thumbnail_url( $id, 'large' ),
			'events'       => array(),
			'next_event'   => null,
			'formats'      => array(),
			'price_from'   => '',
			'access_label' => '',
			'price_html'   => '',
			'can_buy'      => false,
			'buy_url'      => '',
		);

		return $isCourse ? self::course( $data, $f ) : self::scheduled( $data );
	}

	/** @param array<string,mixed> $d @param array<string,mixed> $f @return array<string,mixed> */
	private static function course( array $d, array $f ): array {
		$d['access_label'] = AccessLabel::label(
			isset( $f['access_duration_mode'] ) ? (string) $f['access_duration_mode'] : null,
			isset( $f['access_duration_value'] ) ? (int) $f['access_duration_value'] : null,
			isset( $f['access_duration_unit'] ) ? (string) $f['access_duration_unit'] : null
		);
		$productId = (int) ( $f['course_product_id'] ?? 0 );
		$product   = $productId > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $productId ) : null;
		if ( $product instanceof \WC_Product ) {
			$d['price_html'] = Price::html( $product );
			// Sprzedaż tylko, gdy produkt jest kupowalny (PurchaseGuard) i ma ustawioną cenę.
			$d['can_buy'] = '' !== $d['price_html'] && $product->is_purchasable() && '' !== $d['access_label'];
			$d['buy_url'] = $d['can_buy'] && function_exists( 'wc_get_checkout_url' ) ? add_query_arg( 'add-to-cart', $productId, wc_get_checkout_url() ) : '';
		}
		return $d;
	}

	/** @param array<string,mixed> $d @return array<string,mixed> */
	private static function scheduled( array $d ): array {
		$events  = array();
		$prices  = array();
		$formats = array();
		foreach ( EventQuery::upcoming( 50, (int) $d['id'] ) as $eventId ) {
			$e = EventData::load( $eventId );
			if ( null === $e ) {
				continue;
			}
			$events[]                                                   = $e;
			$formats[ $e['is_online'] ? 'Online' : 'Na żywo' ]          = true;
			// Cena „od” bierzemy tylko z terminów, które da się kupić (§7.3).
			if ( $e['can_buy'] && '' !== (string) $e['price'] ) {
				$prices[ (string) $e['price'] ] = (float) $e['price'];
			}
		}
		$d['events']     = $events;
		$d['next_event'] = $events[0] ?? null;
		$d['formats']    = array_keys( $formats );
		// Cena „od” tylko wtedy, gdy terminy mają różne ceny (§7.3).
		if ( count( $prices ) > 1 ) {
			foreach ( $events as $e ) {
				if ( $e['can_buy'] && (float) $e['price'] === min( $prices ) ) {
					$d['price_from'] = (string) $e['price_html'];
					break;
				}
			}
		}
		return $d;
	}
}
