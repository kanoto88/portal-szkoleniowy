<?php
/**
 * Lista terminów w panelu: wyraźna kolumna „Termin” (daty sesji), miejsce i status.
 * Tytuły terminów powtarzają tytuły szkoleń, więc o rozróżnieniu decyduje data.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Content\SessionRepository;

final class EventColumns {

	public const COL = 'psz_term';

	public static function register(): void {
		add_filter( 'manage_' . PostTypes::EVENT . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . PostTypes::EVENT . '_posts_custom_column', array( self::class, 'render' ), 10, 2 );
		add_filter( 'manage_edit-' . PostTypes::EVENT . '_sortable_columns', array( self::class, 'sortable' ) );
		add_filter( 'posts_clauses', array( self::class, 'order_by_date' ), 10, 2 );
		add_action( 'admin_head-edit.php', array( self::class, 'styles' ) );
	}

	/** @param array<string,string> $cols @return array<string,string> */
	public static function columns( array $cols ): array {
		$out = array();
		foreach ( $cols as $k => $label ) {
			$out[ $k ] = $label;
			if ( 'cb' === $k ) {
				$out[ self::COL ] = 'Termin';
			}
		}
		$title_at = array_search( 'title', array_keys( $out ), true );
		$out      = array_slice( $out, 0, (int) $title_at + 1, true )
			+ array( 'psz_regs' => 'Zapisani', 'psz_place' => 'Miejsce', 'psz_state' => 'Status' )
			+ array_slice( $out, (int) $title_at + 1, null, true );
		return $out;
	}

	/** @param array<string,mixed> $cols @return array<string,mixed> */
	public static function sortable( array $cols ): array {
		$cols[ self::COL ] = array( self::COL, true );
		return $cols;
	}

	/** Domyślnie (i po kliknięciu kolumny) terminy idą według pierwszej sesji. */
	public static function order_by_date( array $clauses, \WP_Query $query ): array {
		if ( ! is_admin() || ! $query->is_main_query() || PostTypes::EVENT !== $query->get( 'post_type' ) ) {
			return $clauses;
		}
		$orderby = (string) $query->get( 'orderby' );
		if ( '' !== $orderby && self::COL !== $orderby ) {
			return $clauses;
		}
		// Bez jawnego sortowania WordPress podstawia order=DESC; domyślnie chcemy najbliższy termin na górze.
		$order = self::COL === $orderby && 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
		return self::with_date_order( $clauses, $order );
	}

	/** @param array<string,string> $clauses @return array<string,string> */
	public static function with_date_order( array $clauses, string $order ): array {
		global $wpdb;
		$order              = 'DESC' === $order ? 'DESC' : 'ASC';
		$clauses['join']    = ( $clauses['join'] ?? '' ) . " LEFT JOIN (SELECT event_id, MIN(starts_at_utc) AS first_at FROM {$wpdb->prefix}psz_sessions GROUP BY event_id) psz_s ON psz_s.event_id = {$wpdb->posts}.ID";
		$clauses['orderby'] = "(psz_s.first_at IS NULL) ASC, psz_s.first_at {$order}, {$wpdb->posts}.ID {$order}";
		return $clauses;
	}

	public static function render( string $column, int $postId ): void {
		if ( self::COL === $column ) {
			echo self::dates( $postId ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dates() zwraca zabezpieczony HTML
		} elseif ( 'psz_regs' === $column ) {
			echo self::registrations( $postId ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registrations() zwraca zabezpieczony HTML
		} elseif ( 'psz_place' === $column ) {
			$loc = (int) get_post_meta( $postId, Fields::PREFIX . 'location_id', true );
			echo esc_html( $loc > 0 ? ( get_the_title( $loc ) ?: '—' ) : 'Online' );
		} elseif ( 'psz_state' === $column ) {
			echo esc_html( self::state( $postId ) );
		}
	}

	/** @var array<int,array{active:int,confirmed:int,overdue:int}>|null */
	private static ?array $counts = null;

	/** „8 / 12” zajętych miejsc (z licznikiem oczekujących i zaległości); liczone jednym zapytaniem dla całej strony listy. */
	public static function registrations( int $postId ): string {
		if ( null === self::$counts ) {
			global $wp_query;
			$ids          = $wp_query instanceof \WP_Query ? array_map( static fn( $p ): int => (int) ( is_object( $p ) ? $p->ID : $p ), (array) $wp_query->posts ) : array( $postId );
			self::$counts = RegistrationList::counts( array() === $ids ? array( $postId ) : $ids );
		}
		$c   = self::$counts[ $postId ] ?? array( 'active' => 0, 'confirmed' => 0, 'overdue' => 0 );
		$cap = (int) get_post_meta( $postId, Fields::PREFIX . 'capacity_total', true );
		$unl = Fields::isUnlimited( $postId );
		$out = '<strong>' . esc_html( (string) $c['active'] ) . ( $unl ? ' / bez limitu' : ( $cap > 0 ? ' / ' . esc_html( (string) $cap ) : '' ) ) . '</strong>';
		if ( ! $unl && $cap > 0 && $c['active'] >= $cap ) {
			$out .= ' <span class="psz-term__meta" style="color:#b32d2e">komplet</span>';
		}
		$pending = $c['active'] - $c['confirmed'];
		if ( $pending > 0 ) {
			$out .= '<br><span class="psz-term__meta">w tym ' . esc_html( (string) $pending ) . ' niepotwierdzonych</span>';
		}
		if ( $c['overdue'] > 0 ) {
			$out .= '<br><span class="psz-term__meta" style="color:#b32d2e">' . esc_html( (string) $c['overdue'] ) . ' z zaległością</span>';
		}
		return $out;
	}

	private static function state( int $postId ): string {
		$map = array( 'postponed' => 'Przełożony', 'cancelled' => 'Odwołany' );
		$s   = (string) get_post_meta( $postId, Fields::PREFIX . 'domain_status', true );
		return $map[ $s ] ?? 'Normalny';
	}

	/** Daty sesji: jeden dzień „9 gru 2026, 10:00–17:00”, kilka dni „12–13 gru 2026 · 2 sesje”. */
	public static function dates( int $postId ): string {
		try {
			$rows = SessionRepository::list( $postId );
		} catch ( \Throwable $e ) {
			return '<em>—</em>';
		}
		if ( array() === $rows ) {
			return '<em>brak sesji</em>';
		}
		$ts   = static fn( string $v ): int => (int) strtotime( $v . ' UTC' );
		$fmt  = static fn( string $f, int $t ): string => wp_date( $f, $t, new \DateTimeZone( 'UTC' ) );
		// Sesje nie muszą być wpisane chronologicznie: zakres to najwcześniejszy początek i najpóźniejszy koniec.
		$a = min( array_map( static fn( array $r ): int => $ts( (string) $r['starts_local'] ), $rows ) );
		$b = max( array_map( static fn( array $r ): int => $ts( (string) $r['ends_local'] ), $rows ) );
		$n    = count( $rows );
		if ( 1 === $n && $fmt( 'Y-m-d', $a ) === $fmt( 'Y-m-d', $b ) ) {
			$text = $fmt( 'j M Y', $a ) . ', ' . $fmt( 'H:i', $a ) . '–' . $fmt( 'H:i', $b );
		} elseif ( $fmt( 'Y-m', $a ) === $fmt( 'Y-m', $b ) ) {
			$text = $fmt( 'j', $a ) . '–' . $fmt( 'j M Y', $b );
		} else {
			$text = $fmt( 'j M Y', $a ) . ' – ' . $fmt( 'j M Y', $b );
		}
		$meta = $n > 1 ? '<br><span class="psz-term__meta">' . esc_html( (string) $n ) . ' ' . ( $n < 5 ? 'sesje' : 'sesji' ) . '</span>' : '';
		$past = $b < $ts( wp_date( 'Y-m-d H:i:s' ) ) ? ' psz-term--past' : '';
		return '<strong class="psz-term' . $past . '">' . esc_html( $text ) . '</strong>' . $meta;
	}

	public static function styles(): void {
		global $typenow;
		if ( PostTypes::EVENT !== (string) $typenow ) {
			return;
		}
		echo '<style>.column-psz_term{width:19%}.psz-term{font-size:14px;color:#1d2327}.psz-term--past{color:#8c8f94;font-weight:500}.psz-term__meta{color:#646970;font-size:12px}</style>';
	}
}
