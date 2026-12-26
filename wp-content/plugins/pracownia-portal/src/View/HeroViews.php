<?php
/**
 * Przewijane hero strony głównej (Punkt 3, B1): zdjęcie po lewej, krótki opis po prawej, pozycje pod hero.
 * Bez JavaScriptu wszystkie slajdy są widoczne jeden pod drugim; skrypt zamienia je w przewijany blok.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class HeroViews {

	/** @param list<array<string,mixed>> $trainings dane z TrainingData::load */
	public static function slider( array $trainings, bool $prices = true ): string {
		if ( array() === $trainings ) {
			return '';
		}
		$h  = '<section class="psz-hero-slider" aria-roledescription="karuzela" aria-label="Wybrane szkolenia i kursy" data-psz-hero>';
		$h .= '<div class="psz-hero-slider__slides">';
		foreach ( array_values( $trainings ) as $i => $t ) {
			$h .= self::slide( $t, $i, count( $trainings ), $prices );
		}
		$h .= '</div><div class="psz-hero-slider__bar">';
		$h .= '<ol class="psz-hero-slider__items">';
		foreach ( array_values( $trainings ) as $i => $t ) {
			$h .= '<li><a class="psz-hero-slider__item" href="#psz-slide-' . ( $i + 1 ) . '" data-psz-slide="' . $i . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . '>'
				. '<span class="psz-hero-slider__no" aria-hidden="true">' . sprintf( '%02d', $i + 1 ) . '</span><span class="psz-hero-slider__kind">' . esc_html( self::kind( $t ) ) . '</span> ' . esc_html( (string) $t['title'] ) . '</a></li>';
		}
		$h .= '</ol><button type="button" class="psz-hero-slider__pause" data-psz-pause hidden aria-pressed="false">Wstrzymaj przewijanie</button>';
		$h .= '</div></section>';
		return $h;
	}

	/** @param array<string,mixed> $t */
	private static function slide( array $t, int $i, int $count, bool $prices = true ): string {
		$next  = is_array( $t['next_event'] ?? null ) ? $t['next_event'] : null;
		$url   = null !== $next ? (string) $next['url'] : (string) $t['url'];
		$label = null !== $next ? 'Zobacz termin' : ( $t['is_course'] ? 'Zobacz kurs' : 'Zobacz szkolenie' );
		$photo = '' !== (string) $t['photo']
			? '<img src="' . esc_url( (string) $t['photo'] ) . '" alt="" width="640" height="470"' . ( 0 === $i ? '' : ' loading="lazy"' ) . '>'
			: '<span class="psz-hero-slide__art" aria-hidden="true"><span>' . esc_html( self::kind( $t ) ) . '</span></span>';

		$h  = '<article class="psz-hero-slide" id="psz-slide-' . ( $i + 1 ) . '" role="group" aria-roledescription="slajd" aria-label="' . esc_attr( ( $i + 1 ) . ' z ' . $count ) . '">';
		$plq = null !== $next && is_array( $next['plaque'] ?? null ) ? $next['plaque'] : null;
		// Plakietka z datą na zdjęciu – widoczna tylko na telefonie (karty przewijane palcem); data jest też w faktach.
		$date = null !== $plq ? '<span class="psz-hero-slide__date" aria-hidden="true"><b>' . esc_html( (string) $plq['day'] ) . '</b><small>' . esc_html( mb_strtoupper( mb_substr( (string) strtok( (string) $plq['month_year'], ' ' ), 0, 3 ) ) ) . '</small></span>' : '';
		$h .= '<div class="psz-hero-slide__photo">' . $photo . $date . '</div>';
		$h .= '<div class="psz-hero-slide__text"><p class="psz-hero-slide__kind"><span class="psz-kind psz-kind--' . ( $t['is_course'] ? 'online' : 'live' ) . '">' . esc_html( self::kind( $t ) ) . '</span></p>';
		$h .= '<h2 class="psz-hero-slide__title"><a href="' . esc_url( $url ) . '">' . esc_html( (string) $t['title'] ) . '</a></h2>';
		if ( '' !== (string) $t['summary'] ) {
			$h .= '<p class="psz-hero-slide__summary">' . esc_html( wp_trim_words( (string) $t['summary'], 32, '…' ) ) . '</p>';
		}
		$h .= self::facts( $t, $next );
		$price = ! $prices ? '' : ( null !== $next ? (string) ( $next['price_html'] ?? '' ) : (string) $t['price_html'] );
		$h    .= '<div class="psz-hero-slide__buy"><a class="psz-btn ' . ( $t['is_course'] ? 'psz-btn--black' : 'psz-btn--red' ) . ' psz-hero-slide__cta" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'
			. ( '' !== $price ? '<span class="psz-hero-slide__price">' . wp_kses_post( $price ) . '</span>' : '' ) . '</div></div></article>';
		return $h;
	}

	/**
	 * Trzy fakty z ikonami: termin, miejsce, stan miejsc (szkolenie) albo czas dostępu i materiały (kurs).
	 *
	 * @param array<string,mixed>      $t
	 * @param array<string,mixed>|null $next
	 */
	private static function facts( array $t, ?array $next ): string {
		$rows = array();
		if ( $t['is_course'] ) {
			if ( '' !== (string) $t['access_label'] ) {
				$rows[] = array( 'clock', 'Dostęp ' . $t['access_label'] );
			}
			$rows[] = array( 'people', 'Materiały w panelu uczestnika' );
		} elseif ( null !== $next ) {
			if ( '' !== (string) $next['range'] ) {
				$rows[] = array( 'calendar', (string) $next['range'] );
			}
			$rows[] = array( 'pin', $next['is_online'] ? 'Online' : (string) ( $next['location']['city'] ?? '' ) );
			if ( '' !== (string) ( $next['state_label'] ?? '' ) ) {
				$rows[] = array( 'people', (string) $next['state_label'] );
			}
		}
		$rows = array_filter( $rows, static fn( array $r ): bool => '' !== $r[1] );
		if ( array() === $rows ) {
			return '';
		}
		$h = '<ul class="psz-hero-slide__facts">';
		foreach ( $rows as $r ) {
			$h .= '<li>' . self::icon( $r[0] ) . esc_html( $r[1] ) . '</li>';
		}
		return $h . '</ul>';
	}

	public static function icon( string $name, int $size = 18 ): string {
		$paths = array(
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'pin'      => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'people'   => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.6 2.7-6 6-6s6 2.4 6 6M16 5.2a3 3 0 0 1 0 5.6M18 14.4c2 .7 3.4 2.6 3.4 5.6"/>',
			'cert'     => '<circle cx="12" cy="9" r="5"/><path d="M9 13.5 7.5 21l4.5-2.5 4.5 2.5-1.5-7.5"/>',
			'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'book'     => '<path d="M4 5h6a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H4zM20 5h-6a2 2 0 0 0-2 2v13a2 2 0 0 1 2-2h6z"/>',
			'doc'      => '<path d="M6 3h8l5 5v13H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/>',
		);
		return '<svg class="psz-icon" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/** Rodzaj: Kurs online, Online albo Na żywo. @param array<string,mixed> $t */
	private static function kind( array $t ): string {
		if ( $t['is_course'] ) {
			return 'Kurs online';
		}
		$formats = (array) $t['formats'];
		return in_array( 'Na żywo', $formats, true ) ? 'Na żywo' : ( in_array( 'Online', $formats, true ) ? 'Online' : 'Szkolenie' );
	}
}
