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
		return self::isProtected( $post ) ? false : $check;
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
