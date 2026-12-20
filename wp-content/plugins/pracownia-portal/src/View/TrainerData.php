<?php
/**
 * Dane prowadzących do widoków publicznych. Punkt 3 §11.
 * Profil nie zawiera danych prywatnych ani formy kontaktu; pokazujemy tylko opublikowane wpisy.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;

final class TrainerData {

	/**
	 * @param list<array{trainer_id:int,role_label:?string}> $rows
	 * @return list<array{id:int,name:string,role:string,url:string,photo:string,intro:string}>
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
				'intro' => trim( (string) get_post_field( 'post_excerpt', $id ) ),
			);
		}
		return $out;
	}

	/** @return array{id:int,name:string,url:string,photo:string,bio:string,intro:string,roles:list<string>}|null */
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
			'intro' => $post instanceof \WP_Post ? trim( (string) $post->post_excerpt ) : '',
			'roles' => self::roles( $id ),
			'tags'  => self::lines( (string) get_post_meta( $id, Fields::PREFIX . 'tags', true ) ),
			'books' => self::books( (string) get_post_meta( $id, Fields::PREFIX . 'publications', true ) ),
		);
	}

	/** @return list<string> niepuste wiersze */
	private static function lines( string $text ): array {
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/[\r\n]+/', $text ) ), static fn( string $l ): bool => '' !== $l ) );
	}

	/**
	 * Publikacje: jedna w wierszu, „rok | tytuł | miejsce” (rok i miejsce opcjonalne).
	 *
	 * @return list<array{year:string,title:string,place:string}>
	 */
	private static function books( string $text ): array {
		$out = array();
		foreach ( self::lines( $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) >= 2 && 1 === preg_match( '/^\d{4}$/', $parts[0] ) ) {
				$out[] = array( 'year' => $parts[0], 'title' => $parts[1], 'place' => (string) ( $parts[2] ?? '' ) );
			} else {
				$out[] = array( 'year' => '', 'title' => $parts[0], 'place' => (string) ( $parts[1] ?? '' ) );
			}
		}
		return $out;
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

	/** Najbliższe terminy, które prowadzi (efektywne przypisanie z uwzględnieniem list własnych terminu). @return list<int> */
	public static function upcomingEventIds( int $trainerId, int $limit = 6 ): array {
		return EventQuery::upcoming( $limit, 0, 0, $trainerId );
	}
}
