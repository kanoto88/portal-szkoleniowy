<?php
/**
 * Przeglądarka terminów: przełącznik lista/kalendarz, filtry, aktywne filtry i kalendarz miesiąca.
 * Punkt 3 §8.2: siatka miesiąca na szerokim ekranie, lista chronologiczna na telefonie, filtry zgodne
 * z listą, tekstowa alternatywa siatki (lista terminów miesiąca pod siatką).
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Domain\PolishDate;

final class CalendarViews {

	private const WEEKDAYS = array( 'pon.', 'wt.', 'śr.', 'czw.', 'pt.', 'sob.', 'niedz.' );

	/** Przełącznik widoku: lista / kalendarz, z zachowaniem filtrów. @param array<string,string> $filters */
	public static function tabs( string $view, array $filters ): string {
		$list = self::withQuery( get_post_type_archive_link( 'psz_event' ) ?: home_url( '/terminy/' ), $filters );
		$cal  = self::withQuery( trailingslashit( (string) ( get_post_type_archive_link( 'psz_event' ) ?: home_url( '/terminy/' ) ) ) . 'kalendarz/', $filters );
		return '<nav class="psz-view-tabs" aria-label="Widok terminów">'
			. '<a href="' . esc_url( $list ) . '"' . ( 'list' === $view ? ' aria-current="page" class="is-active"' : '' ) . '>Lista</a>'
			. '<a href="' . esc_url( $cal ) . '"' . ( 'calendar' === $view ? ' aria-current="page" class="is-active"' : '' ) . '>Kalendarz</a></nav>';
	}

	/** Formularz filtrów (miasto, format) i aktywne filtry. @param array<string,string> $filters @param list<string> $cities */
	public static function filters( string $action, array $filters, array $cities, ?string $month ): string {
		$h  = '<form class="psz-filters" method="get" action="' . esc_url( $action ) . '">';
		$h .= '<label>Miasto <select name="miasto"><option value="">Wszystkie</option>';
		foreach ( $cities as $c ) {
			$h .= '<option value="' . esc_attr( $c ) . '"' . selected( $filters['miasto'] ?? '', $c, false ) . '>' . esc_html( $c ) . '</option>';
		}
		$h .= '</select></label> <label>Format <select name="format"><option value="">Wszystkie</option>'
			. '<option value="stacjonarne"' . selected( $filters['format'] ?? '', 'stacjonarne', false ) . '>Na żywo</option>'
			. '<option value="online"' . selected( $filters['format'] ?? '', 'online', false ) . '>Online</option></select></label> ';
		if ( null !== $month ) {
			$h .= '<input type="hidden" name="miesiac" value="' . esc_attr( $month ) . '">';
		}
		$h .= '<button class="psz-btn" type="submit">Pokaż</button></form>';

		$chips = array();
		foreach ( array( 'miasto' => 'Miasto', 'format' => 'Format' ) as $key => $label ) {
			if ( '' !== ( $filters[ $key ] ?? '' ) ) {
				$value   = 'format' === $key ? ( 'online' === $filters[ $key ] ? 'Online' : 'Na żywo' ) : $filters[ $key ];
				$chips[] = '<li><a href="' . esc_url( remove_query_arg( $key, self::withQuery( $action, $filters + ( null !== $month ? array( 'miesiac' => $month ) : array() ) ) ) ) . '" aria-label="Usuń filtr: ' . esc_attr( $label . ' ' . $value ) . '">' . esc_html( $label . ': ' . $value ) . ' ×</a></li>';
			}
		}
		if ( array() !== $chips ) {
			$h .= '<ul class="psz-chips" aria-label="Aktywne filtry">' . implode( '', $chips ) . '</ul>';
		}
		return $h;
	}

	/**
	 * Kalendarz miesiąca. Siatka jest dodatkiem wizualnym; pełne dane są w liście pod nią.
	 *
	 * @param list<array{event_id:int,starts_local:string}> $sessions
	 * @param array<int,array<string,mixed>>                $events   dane terminów wg id (EventData)
	 * @param array<string,string>                          $filters
	 */
	public static function calendar( int $year, int $month, array $sessions, array $events, array $filters, string $base ): string {
		$title = PolishDate::monthTitle( $year, $month );
		$prev  = ( new DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), new DateTimeZone( 'UTC' ) ) )->modify( '-1 month' );
		$next  = $prev->modify( '+2 month' );
		$cur   = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$minM  = $cur->format( 'Y-m' );
		$maxM  = $cur->modify( '+36 month' )->format( 'Y-m' );

		$h  = '<section class="psz-calendar" aria-labelledby="psz-cal-title">';
		$h .= '<div class="psz-calendar__nav">';
		$h .= $prev->format( 'Y-m' ) >= $minM ? '<a rel="prev" href="' . esc_url( self::withQuery( $base, $filters + array( 'miesiac' => $prev->format( 'Y-m' ) ) ) ) . '">← ' . esc_html( PolishDate::monthTitle( (int) $prev->format( 'Y' ), (int) $prev->format( 'n' ) ) ) . '</a>' : '<span></span>';
		$h .= '<h2 id="psz-cal-title">' . esc_html( $title ) . '</h2>';
		$h .= $next->format( 'Y-m' ) <= $maxM ? '<a rel="next" href="' . esc_url( self::withQuery( $base, $filters + array( 'miesiac' => $next->format( 'Y-m' ) ) ) ) . '">' . esc_html( PolishDate::monthTitle( (int) $next->format( 'Y' ), (int) $next->format( 'n' ) ) ) . ' →</a>' : '<span></span>';
		$h .= '</div>';

		$byDay = array();
		foreach ( $sessions as $s ) {
			$byDay[ (int) substr( $s['starts_local'], 8, 2 ) ][ $s['event_id'] ] = true;
		}

		// Siatka (ukrywana na telefonie).
		$first   = new DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), new DateTimeZone( 'UTC' ) );
		$offset  = (int) $first->format( 'N' ) - 1;
		$days    = (int) $first->format( 't' );
		$h      .= '<table class="psz-calendar__grid"><caption class="screen-reader-text">' . esc_html( $title ) . '</caption><thead><tr>';
		foreach ( self::WEEKDAYS as $w ) {
			$h .= '<th scope="col">' . esc_html( $w ) . '</th>';
		}
		$h .= '</tr></thead><tbody><tr>';
		for ( $i = 0; $i < $offset; $i++ ) {
			$h .= '<td class="is-empty"></td>';
		}
		for ( $d = 1; $d <= $days; $d++ ) {
			if ( 0 === ( $offset + $d - 1 ) % 7 && $d > 1 ) {
				$h .= '</tr><tr>';
			}
			$h .= '<td' . ( isset( $byDay[ $d ] ) ? ' class="has-events"' : '' ) . '><span class="psz-calendar__day">' . $d . '</span>';
			foreach ( array_keys( $byDay[ $d ] ?? array() ) as $eventId ) {
				if ( isset( $events[ $eventId ] ) ) {
					$e  = $events[ $eventId ];
					$h .= '<a class="psz-calendar__event" href="' . esc_url( (string) $e['url'] ) . '">' . esc_html( (string) $e['title'] ) . self::status( $e ) . '</a>';
				}
			}
			$h .= '</td>';
		}
		$rest = ( $offset + $days ) % 7;
		for ( $i = 0; 0 !== $rest && $i < 7 - $rest; $i++ ) {
			$h .= '<td class="is-empty"></td>';
		}
		$h .= '</tr></tbody></table>';

		// Alternatywa tekstowa i widok telefonu: chronologiczna lista terminów miesiąca.
		$h .= '<h3 class="psz-calendar__list-title">Terminy: ' . esc_html( $title ) . '</h3>';
		$shown = array();
		$days  = array();
		foreach ( $sessions as $s ) {
			$days[ $s['event_id'] ][] = PolishDate::dayMonthShort( $s['starts_local'] );
		}
		$list = '';
		foreach ( $sessions as $s ) {
			$id = $s['event_id'];
			if ( isset( $shown[ $id ] ) || ! isset( $events[ $id ] ) ) {
				continue;
			}
			$shown[ $id ] = true;
			$e            = $events[ $id ];
			// Konkretne dni sesji w tym miesiącu (program może mieć sesje nieciągłe), a pełny zakres w nawiasie.
			$when         = implode( ', ', array_unique( $days[ $id ] ) );
			$list        .= '<li><a href="' . esc_url( (string) $e['url'] ) . '"><span class="psz-calendar__when">' . esc_html( $when ) . '</span> '
				. '<span class="psz-calendar__what">' . esc_html( (string) $e['title'] ) . '</span> '
				. '<span class="psz-calendar__where">' . esc_html( $e['is_online'] ? 'Online' : (string) ( $e['location']['city'] ?? '' ) ) . '</span> '
				. '<span class="psz-calendar__range">(' . esc_html( (string) $e['range'] ) . ')</span>' . self::status( $e ) . '</a></li>';
		}
		$h .= '' === $list ? '<p class="psz-empty">Brak terminów w tym miesiącu.</p>' : '<ul class="psz-calendar__list">' . $list . '</ul>';
		return $h . '</section>';
	}

	/** Stan sprzedaży terminu (wyprzedany, sprzedaż zakończona itd.); bez stanu — nic. @param array<string,mixed> $e */
	private static function status( array $e ): string {
		if ( null === ( $e['state'] ?? null ) || '' === (string) $e['state_label'] ) {
			return '';
		}
		return ' <span class="psz-status psz-status--' . esc_attr( (string) $e['state'] ) . '">' . esc_html( (string) $e['state_label'] ) . '</span>';
	}

	/** @param array<string,string> $args */
	public static function withQuery( string $url, array $args ): string {
		$args = array_filter( $args, static fn( $v ): bool => '' !== (string) $v );
		return array() === $args ? $url : add_query_arg( array_map( 'strval', $args ), $url );
	}
}
