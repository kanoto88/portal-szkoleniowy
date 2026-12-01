<?php
/**
 * Zapytania o nadchodzące terminy dla list publicznych i kalendarza. Punkt 3 §8.
 *
 * Czyta z tabel źródłowych (wpis, sesje, status domenowy, lokalizacja). Odbudowywalny model odczytu
 * `psz_event_index` (Punkt 2 §14) przejmie to zadanie, gdy lista urośnie.
 *
 * Filtry (`$filters`): `city` — dokładna nazwa miasta lokalizacji terminu; `format` — `online`
 * (termin bez lokalizacji) albo `stacjonarne` (z lokalizacją).
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class EventQuery {

	public const FORMATS = array( 'stacjonarne', 'online' );

	/**
	 * Opublikowane, normalne terminy z pierwszą sesją w przyszłości, od najbliższego.
	 *
	 * @param array{city?:string,format?:string} $filters
	 * @return list<int>
	 */
	public static function upcoming( int $limit = 6, int $trainingId = 0, int $offset = 0, int $trainerId = 0, array $filters = array() ): array {
		global $wpdb;
		$limit = max( 1, min( 100, $limit ) );

		$join  = '';
		$args  = array();
		if ( $trainingId > 0 ) {
			$join   = " INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = 'psz_training_id' AND t.meta_value = %d";
			$args[] = $trainingId;
		}
		$join .= self::locationJoin();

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
		$where .= self::filterWhere( $filters, $args );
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
	 * Sesje (zaplanowane) nadchodzących terminów w danym miesiącu — do kalendarza.
	 *
	 * @param array{city?:string,format?:string} $filters
	 * @return list<array{event_id:int,starts_local:string}> posortowane chronologicznie
	 */
	public static function sessionsInMonth( int $year, int $month, array $filters = array() ): array {
		global $wpdb;
		$from = sprintf( '%04d-%02d-01 00:00:00', $year, $month );
		$to   = gmdate( 'Y-m-d H:i:s', (int) strtotime( $from . ' +1 month' ) );

		$args  = array( $from, $to );
		$where = self::filterWhere( $filters, $args );

		$sql = "SELECT s.event_id, s.starts_local FROM {$wpdb->prefix}psz_sessions s
			INNER JOIN {$wpdb->posts} p ON p.ID = s.event_id
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = 'psz_domain_status'
			" . self::locationJoin() . "
			WHERE s.session_status = 'scheduled' AND s.starts_local >= %s AND s.starts_local < %s
			AND p.post_type = 'psz_event' AND p.post_status = 'publish' AND (d.meta_value IS NULL OR d.meta_value = 'normal'){$where}
			AND p.ID IN ( SELECT u.event_id FROM {$wpdb->prefix}psz_sessions u WHERE u.session_status = 'scheduled' GROUP BY u.event_id HAVING MIN(u.starts_at_utc) > UTC_TIMESTAMP() )
			ORDER BY s.starts_local, s.event_id";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( '' !== (string) $wpdb->last_error ) {
			return array();
		}
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array( 'event_id' => (int) $r['event_id'], 'starts_local' => (string) $r['starts_local'] );
		}
		return $out;
	}

	/** Miesiąc (Y-m) pierwszego nadchodzącego terminu — miesiąc startowy kalendarza. */
	public static function firstUpcomingMonth( array $filters = array() ): ?string {
		$ids = self::upcoming( 1, 0, 0, 0, $filters );
		if ( array() === $ids ) {
			return null;
		}
		global $wpdb;
		$min = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(starts_local) FROM {$wpdb->prefix}psz_sessions WHERE event_id = %d AND session_status = 'scheduled'", $ids[0] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $min ? substr( (string) $min, 0, 7 ) : null;
	}

	/** Miasta lokalizacji nadchodzących terminów (do filtra), alfabetycznie. @return list<string> */
	public static function cities(): array {
		global $wpdb;
		$sql = "SELECT DISTINCT cm.meta_value FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}psz_sessions s ON s.event_id = p.ID AND s.session_status = 'scheduled'
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = 'psz_domain_status'
			" . self::locationJoin() . "
			WHERE p.post_type = 'psz_event' AND p.post_status = 'publish' AND (d.meta_value IS NULL OR d.meta_value = 'normal')
			AND cm.meta_value IS NOT NULL AND cm.meta_value <> ''
			AND p.ID IN ( SELECT u.event_id FROM {$wpdb->prefix}psz_sessions u WHERE u.session_status = 'scheduled' GROUP BY u.event_id HAVING MIN(u.starts_at_utc) > UTC_TIMESTAMP() )
			ORDER BY cm.meta_value";
		$out = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return '' !== (string) $wpdb->last_error ? array() : array_values( array_map( 'strval', (array) $out ) );
	}

	/** Id szkoleń mających nadchodzący termin spełniający filtry (np. w danym mieście). @return list<int> */
	public static function trainingIds( array $filters ): array {
		global $wpdb;
		$args  = array();
		$where = self::filterWhere( $filters, $args );
		$sql   = "SELECT DISTINCT t.meta_value FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = 'psz_training_id'
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = 'psz_domain_status'
			" . self::locationJoin() . "
			WHERE p.post_type = 'psz_event' AND p.post_status = 'publish' AND (d.meta_value IS NULL OR d.meta_value = 'normal'){$where}
			AND p.ID IN ( SELECT u.event_id FROM {$wpdb->prefix}psz_sessions u WHERE u.session_status = 'scheduled' GROUP BY u.event_id HAVING MIN(u.starts_at_utc) > UTC_TIMESTAMP() )";
		$prepared = array() === $args ? $sql : $wpdb->prepare( $sql, ...$args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$ids      = $wpdb->get_col( $prepared ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return '' !== (string) $wpdb->last_error ? array() : array_values( array_map( 'intval', (array) $ids ) );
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

	/** Dołącza lokalizację terminu (lm) i jej miasto (cm). */
	private static function locationJoin(): string {
		global $wpdb;
		return " LEFT JOIN {$wpdb->postmeta} lm ON lm.post_id = p.ID AND lm.meta_key = 'psz_location_id'
			LEFT JOIN {$wpdb->postmeta} cm ON cm.post_id = CAST( lm.meta_value AS UNSIGNED ) AND cm.meta_key = 'psz_city'";
	}

	/** @param array{city?:string,format?:string} $filters @param list<mixed> $args */
	private static function filterWhere( array $filters, array &$args ): string {
		$w    = '';
		$city = isset( $filters['city'] ) ? trim( (string) $filters['city'] ) : '';
		if ( '' !== $city ) {
			$w     .= ' AND cm.meta_value = %s';
			$args[] = $city;
		}
		$format = (string) ( $filters['format'] ?? '' );
		if ( 'online' === $format ) {
			$w .= " AND ( lm.meta_value IS NULL OR lm.meta_value = '' OR lm.meta_value = '0' )";
		} elseif ( 'stacjonarne' === $format ) {
			$w .= " AND lm.meta_value IS NOT NULL AND lm.meta_value <> '' AND lm.meta_value <> '0'";
		}
		return $w;
	}
}
