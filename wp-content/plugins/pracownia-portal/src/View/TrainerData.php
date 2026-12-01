<?php
/**
 * Dane prowadzących do widoków publicznych. Punkt 3 §11.
 * Profil nie zawiera danych prywatnych ani formy kontaktu; pokazujemy tylko opublikowane wpisy.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\PostTypes;
use Throwable;

final class TrainerData {

	/**
	 * @param list<array{trainer_id:int,role_label:?string}> $rows
	 * @return list<array{id:int,name:string,role:string,url:string,photo:string}>
	 */
	public static function fromRows( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$id = (int) $r['trainer_id'];
			if ( PostTypes::TRAINER !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'name'  => get_the_title( $id ),
				'role'  => (string) ( $r['role_label'] ?? '' ),
				'url'   => (string) get_permalink( $id ),
				'photo' => (string) get_the_post_thumbnail_url( $id, 'medium' ),
			);
		}
		return $out;
	}

	/** @return array{id:int,name:string,url:string,photo:string,bio:string,roles:list<string>}|null */
	public static function load( int $id ): ?array {
		if ( PostTypes::TRAINER !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return null;
		}
		$post = get_post( $id );
		return array(
			'id'    => $id,
			'name'  => get_the_title( $id ),
			'url'   => (string) get_permalink( $id ),
			'photo' => (string) get_the_post_thumbnail_url( $id, 'large' ),
			'bio'   => $post instanceof \WP_Post ? (string) $post->post_content : '',
			'roles' => self::roles( $id ),
		);
	}

	/** Role (specjalizacje) z przypisań do szkoleń, bez powtórzeń. @return list<string> */
	private static function roles( int $trainerId ): array {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT role_label FROM {$wpdb->prefix}psz_training_trainers WHERE trainer_id = %d AND role_label IS NOT NULL AND role_label <> '' ORDER BY role_label", $trainerId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return '' !== (string) $wpdb->last_error ? array() : array_values( array_map( 'strval', (array) $rows ) );
	}

	/** Opublikowane szkolenia, w których prowadzi (przypisanie na poziomie szkolenia). @return list<int> */
	public static function trainingIds( int $trainerId ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->prefix}psz_training_trainers t INNER JOIN {$wpdb->posts} p ON p.ID = t.training_id WHERE t.trainer_id = %d AND p.post_type = 'psz_training' AND p.post_status = 'publish' ORDER BY p.post_title", $trainerId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return '' !== (string) $wpdb->last_error ? array() : array_map( 'intval', (array) $ids );
	}

	/** Najbliższe terminy szkoleń prowadzącego, chronologicznie. @return list<int> */
	public static function upcomingEventIds( int $trainerId, int $limit = 6 ): array {
		$all = array();
		try {
			foreach ( self::trainingIds( $trainerId ) as $trainingId ) {
				foreach ( EventQuery::upcoming( $limit, $trainingId ) as $eventId ) {
					$all[ $eventId ] = true;
				}
			}
		} catch ( Throwable $e ) {
			return array();
		}
		$ids = array_keys( $all );
		return array_slice( EventQuery::sortByStart( $ids ), 0, $limit );
	}
}
