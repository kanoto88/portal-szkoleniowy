<?php
/**
 * Usuwanie i archiwizacja. Punkt 2 §6, §5, §7, §28.
 *
 * Termin z produktem, zapisem lub historią, szkolenie z terminami lub produktem kursu,
 * prowadzący powiązany ze szkoleniem lub terminem oraz lokalizacja użyta w terminie lub sesji
 * nie są usuwane ani przenoszone do kosza. Zamiast tego wpis można zarchiwizować (status `psz_archived`).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Content;

final class LifecycleGuard {

	public const ARCHIVED = 'psz_archived';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_status' ) );
		add_filter( 'pre_trash_post', array( self::class, 'block_trash' ), 10, 2 );
		add_filter( 'pre_delete_post', array( self::class, 'block_delete' ), 10, 2 );
		add_filter( 'posts_results', array( self::class, 'show_archived_event' ), 10, 2 );
		add_filter( 'wp_robots', array( self::class, 'noindex_archived_event' ) );
	}

	/**
	 * Zarchiwizowany termin pozostaje dostępny informacyjnie pod swoim adresem (spec. §17), choć sam status
	 * jest niepubliczny (nie trafia do list, REST ani wyszukiwarki). Dla głównego zapytania pojedynczego terminu
	 * rdzeń zaczyna traktować status jako publiczny dopiero w tym żądaniu.
	 *
	 * @param array<int,\WP_Post> $posts
	 * @return array<int,\WP_Post>
	 */
	public static function show_archived_event( array $posts, \WP_Query $query ): array {
		if ( ! $query->is_main_query() || ! $query->is_singular() || 1 !== count( $posts ) ) {
			return $posts;
		}
		$post = $posts[0];
		if ( PostTypes::EVENT === $post->post_type && self::ARCHIVED === $post->post_status ) {
			global $wp_post_statuses;
			if ( isset( $wp_post_statuses[ self::ARCHIVED ] ) ) {
				$wp_post_statuses[ self::ARCHIVED ]->public = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
		return $posts;
	}

	/** @param array<string,mixed> $robots @return array<string,mixed> */
	public static function noindex_archived_event( array $robots ): array {
		if ( is_singular( PostTypes::EVENT ) && self::ARCHIVED === get_post_status() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
			unset( $robots['index'], $robots['follow'] );
		}
		return $robots;
	}

	public static function register_status(): void {
		register_post_status(
			self::ARCHIVED,
			array(
				'label'                     => 'Zarchiwizowany',
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of posts. */
				'label_count'               => _n_noop( 'Zarchiwizowany <span class="count">(%s)</span>', 'Zarchiwizowane <span class="count">(%s)</span>' ),
			)
		);
	}

	/** @param mixed $check */
	public static function block_trash( $check, \WP_Post $post ) {
		return self::isProtected( $post ) ? false : $check;
	}

	/** @param mixed $check */
	public static function block_delete( $check, \WP_Post $post ) {
		if ( self::$allowDelete === (int) $post->ID ) {
			return $check;
		}
		return self::isProtected( $post ) ? false : $check;
	}

	/** Wpis, którego trwałe usunięcie właśnie zatwierdzono (deletePermanently). */
	private static int $allowDelete = 0;

	/**
	 * Powód, dla którego zarchiwizowanego wpisu nie można trwale usunąć; pusty tekst = można.
	 * Historia to zapisy, raty, cykle miejsc i zamówienia sklepu; szkolenie dodatkowo nie może mieć żadnych terminów.
	 */
	public static function deleteBlocker( \WP_Post $post ): string {
		global $wpdb;
		if ( self::ARCHIVED !== $post->post_status ) {
			return 'wpis nie jest zarchiwizowany';
		}
		switch ( $post->post_type ) {
			case PostTypes::EVENT:
				foreach ( array( 'psz_registrations', 'psz_seat_cycles', 'psz_payment_plans' ) as $table ) {
					if ( self::exists( "SELECT 1 FROM {$wpdb->prefix}{$table} WHERE event_id = %d LIMIT 1", $post->ID ) ) {
						return 'termin ma zapisy lub raty';
					}
				}
				foreach ( self::eventProducts( $post->ID ) as $product ) {
					if ( self::productHasOrders( $product ) ) {
						return 'termin ma zamówienia w sklepie';
					}
				}
				return '';
			case PostTypes::TRAINING:
				if ( self::exists( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d LIMIT 1", Fields::PREFIX . 'training_id', $post->ID ) ) {
					return 'szkolenie ma terminy (najpierw usuń lub zostaw je w archiwum)';
				}
				if ( self::exists( "SELECT 1 FROM {$wpdb->prefix}psz_registrations WHERE training_id = %d LIMIT 1", $post->ID ) ) {
					return 'szkolenie ma zapisy';
				}
				$course = (int) get_post_meta( $post->ID, Fields::PREFIX . 'course_product_id', true );
				if ( $course > 0 && self::productHasOrders( $course ) ) {
					return 'kurs ma zamówienia w sklepie';
				}
				return '';
			case PostTypes::TRAINER:
				return self::trainerIsLinked( $post->ID ) ? 'prowadzący jest przypisany do szkoleń lub terminów' : '';
			case PostTypes::LOCATION:
				return self::locationIsUsed( $post->ID ) ? 'lokalizacja jest używana w terminach' : '';
			default:
				return 'nieobsługiwany typ wpisu';
		}
	}

	/** Trwałe usunięcie zarchiwizowanego wpisu bez historii razem z jego produktem i wierszami pomocniczymi. */
	public static function deletePermanently( int $id ): bool {
		global $wpdb;
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || '' !== self::deleteBlocker( $post ) ) {
			return false;
		}
		$products = PostTypes::EVENT === $post->post_type ? self::eventProducts( $id ) : array_filter( array( (int) get_post_meta( $id, Fields::PREFIX . 'course_product_id', true ) ) );
		self::$allowDelete = $id;
		try {
			$deleted = wp_delete_post( $id, true );
		} finally {
			self::$allowDelete = 0;
		}
		if ( ! $deleted ) {
			return false;
		}
		foreach ( $products as $product ) {
			wp_delete_post( (int) $product, true );
		}
		if ( PostTypes::EVENT === $post->post_type ) {
			foreach ( array( 'psz_sessions', 'psz_event_trainers', 'psz_event_index' ) as $table ) {
				$wpdb->delete( $wpdb->prefix . $table, array( 'event_id' => $id ), array( '%d' ) );
			}
		} elseif ( PostTypes::TRAINING === $post->post_type ) {
			$wpdb->delete( $wpdb->prefix . 'psz_training_trainers', array( 'training_id' => $id ), array( '%d' ) );
		}
		return true;
	}

	/** @return list<int> produkty terminu (z pola terminu i z powiązania odwrotnego) */
	private static function eventProducts( int $id ): array {
		global $wpdb;
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d", ProductService::EVENT_LINK, $id ) ) );
		$ids[] = (int) get_post_meta( $id, Fields::PREFIX . 'product_id', true );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/** Czy produkt występuje w jakimkolwiek zamówieniu (także zwrocie lub w koszu). Błąd bazy = tak. */
	private static function productHasOrders( int $product ): bool {
		global $wpdb;
		return self::exists( "SELECT 1 FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key IN ('_product_id','_variation_id') AND meta_value = %d LIMIT 1", $product );
	}

	/** Czy wpis ma powiązania, które wymagają archiwizacji zamiast usunięcia. */
	public static function isProtected( \WP_Post $post ): bool {
		switch ( $post->post_type ) {
			case PostTypes::EVENT:
				return self::eventHasHistory( $post->ID );
			case PostTypes::TRAINING:
				return self::trainingHasHistory( $post->ID );
			case PostTypes::TRAINER:
				return self::trainerIsLinked( $post->ID );
			case PostTypes::LOCATION:
				return self::locationIsUsed( $post->ID );
			default:
				return false;
		}
	}

	private static function eventHasHistory( int $id ): bool {
		global $wpdb;
		if ( (int) get_post_meta( $id, Fields::PREFIX . 'product_id', true ) > 0 ) {
			return true;
		}
		// Produkt powiązany odwrotnie (przerwana operacja) też jest historią.
		if ( self::exists( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d LIMIT 1", ProductService::EVENT_LINK, $id ) ) {
			return true;
		}
		foreach ( array( 'psz_registrations', 'psz_seat_cycles' ) as $table ) {
			if ( self::exists( "SELECT 1 FROM {$wpdb->prefix}{$table} WHERE event_id = %d LIMIT 1", $id ) ) {
				return true;
			}
		}
		return false;
	}

	private static function trainingHasHistory( int $id ): bool {
		global $wpdb;
		if ( (int) get_post_meta( $id, Fields::PREFIX . 'course_product_id', true ) > 0 ) {
			return true;
		}
		if ( self::exists( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d LIMIT 1", Fields::PREFIX . 'training_id', $id ) ) {
			return true;
		}
		return self::exists( "SELECT 1 FROM {$wpdb->prefix}psz_registrations WHERE training_id = %d LIMIT 1", $id );
	}

	private static function trainerIsLinked( int $id ): bool {
		global $wpdb;
		return self::exists( "SELECT 1 FROM {$wpdb->prefix}psz_training_trainers WHERE trainer_id = %d LIMIT 1", $id )
			|| self::exists( "SELECT 1 FROM {$wpdb->prefix}psz_event_trainers WHERE trainer_id = %d LIMIT 1", $id );
	}

	private static function locationIsUsed( int $id ): bool {
		global $wpdb;
		return self::exists( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d LIMIT 1", Fields::PREFIX . 'location_id', $id )
			|| self::exists( "SELECT 1 FROM {$wpdb->prefix}psz_sessions WHERE location_id = %d LIMIT 1", $id );
	}

	/**
	 * Zapytanie o istnienie rekordu. Błąd bazy traktujemy jak „istnieje”: przy braku pewności nie usuwamy.
	 */
	private static function exists( string $sql, mixed ...$args ): bool {
		global $wpdb;
		$result = $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( '' !== (string) $wpdb->last_error ) {
			return true;
		}
		return null !== $result;
	}
}
