<?php
/**
 * Zapytania o nadchodzące terminy dla list publicznych. Punkt 3 §8.
 *
 * Czyta z tabel źródłowych (wpis, sesje, status domenowy). Odbudowywalny model odczytu
 * `psz_event_index` (Punkt 2 §14) przejmie to zadanie, gdy lista urośnie.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class EventQuery {

	/**
	 * Opublikowane, normalne terminy z pierwszą sesją w przyszłości, od najbliższego.
	 *
	 * @return list<int>
	 */
	public static function upcoming( int $limit = 6, int $trainingId = 0, int $offset = 0, int $trainerId = 0 ): array {
		global $wpdb;
		$limit = max( 1, min( 100, $limit ) );

		$join  = '';
		$args  = array();
		if ( $trainingId > 0 ) {
			$join   = " INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = 'psz_training_id' AND t.meta_value = %d";
			$args[] = $trainingId;
		}
		$where = '';
		if ( $trainerId > 0 ) {
			// Efektywne przypisanie (Punkt 2 §5): własna lista terminu zastępuje listę szkolenia.
			$where  = " AND ( EXISTS ( SELECT 1 FROM {$wpdb->prefix}psz_event_trainers et WHERE et.event_id = p.ID AND et.trainer_id = %d )
				OR ( NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}psz_event_trainers et2 WHERE et2.event_id = p.ID )
					AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} tm WHERE tm.post_id = p.ID AND tm.meta_key = 'psz_training_id'
						AND EXISTS ( SELECT 1 FROM {$wpdb->prefix}psz_training_trainers tt WHERE tt.training_id = CAST( tm.meta_value AS UNSIGNED ) AND tt.trainer_id = %d ) ) ) )";
			$args[] = $trainerId;
			$args[] = $trainerId;
		}
		$args[] = $limit;
		$args[] = max( 0, $offset );

		// Tabela i prefiksy pochodzą z $wpdb, wartości przechodzą przez prepare().
		$sql = "SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}psz_sessions s ON s.event_id = p.ID AND s.session_status = 'scheduled'
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = 'psz_domain_status'
			{$join}
			WHERE p.post_type = 'psz_event' AND p.post_status = 'publish' AND (d.meta_value IS NULL OR d.meta_value = 'normal'){$where}
			GROUP BY p.ID
			HAVING MIN(s.starts_at_utc) > UTC_TIMESTAMP()
			ORDER BY MIN(s.starts_at_utc) ASC, p.ID ASC
			LIMIT %d OFFSET %d";

		$ids = $wpdb->get_col( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( '' !== (string) $wpdb->last_error ) {
			return array();
		}
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Porządkuje podane id terminów wg najwcześniejszej sesji.
	 *
	 * @param list<int> $ids
	 * @return list<int>
	 */
	public static function sortByStart( array $ids ): array {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql = "SELECT event_id FROM {$wpdb->prefix}psz_sessions WHERE session_status = 'scheduled' AND event_id IN ({$in}) GROUP BY event_id ORDER BY MIN(starts_at_utc), event_id";
		$out = $wpdb->get_col( $wpdb->prepare( $sql, ...$ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return '' !== (string) $wpdb->last_error ? array() : array_map( 'intval', (array) $out );
	}
}
