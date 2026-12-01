<?php
/**
 * Przewijane hero strony głównej (Punkt 3, B1): zdjęcie po lewej, krótki opis po prawej, pozycje pod hero.
 * Bez JavaScriptu wszystkie slajdy są widoczne jeden pod drugim; skrypt zamienia je w przewijany blok.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class HeroViews {

	/** @param list<array<string,mixed>> $trainings dane z TrainingData::load */
	public static function slider( array $trainings ): string {
		if ( array() === $trainings ) {
			return '';
		}
		$h  = '<section class="psz-hero-slider" aria-roledescription="karuzela" aria-label="Wybrane szkolenia i kursy" data-psz-hero>';
		$h .= '<div class="psz-hero-slider__slides">';
		foreach ( array_values( $trainings ) as $i => $t ) {
			$h .= self::slide( $t, $i, count( $trainings ) );
		}
		$h .= '</div><div class="psz-hero-slider__bar">';
		$h .= '<ol class="psz-hero-slider__items">';
		foreach ( array_values( $trainings ) as $i => $t ) {
			$h .= '<li><a class="psz-hero-slider__item" href="#psz-slide-' . ( $i + 1 ) . '" data-psz-slide="' . $i . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . '>'
				. '<span class="psz-hero-slider__kind">' . esc_html( self::kind( $t ) ) . '</span> ' . esc_html( (string) $t['title'] ) . '</a></li>';
		}
		$h .= '</ol><button type="button" class="psz-hero-slider__pause" data-psz-pause hidden aria-pressed="false">Wstrzymaj przewijanie</button>';
		$h .= '</div></section>';
		return $h;
	}

	/** @param array<string,mixed> $t */
	private static function slide( array $t, int $i, int $count ): string {
		$next  = is_array( $t['next_event'] ?? null ) ? $t['next_event'] : null;
		$url   = null !== $next ? (string) $next['url'] : (string) $t['url'];
		$label = null !== $next ? 'Zobacz najbliższy termin' : ( $t['is_course'] ? 'Zobacz kurs' : 'Zobacz szkolenie' );
		$photo = '' !== (string) $t['photo']
			? '<img src="' . esc_url( (string) $t['photo'] ) . '" alt="" width="640" height="470"' . ( 0 === $i ? '' : ' loading="lazy"' ) . '>'
			: '<span class="psz-hero-slide__art" aria-hidden="true"><span>' . esc_html( self::kind( $t ) ) . '</span></span>';

		$h  = '<article class="psz-hero-slide" id="psz-slide-' . ( $i + 1 ) . '" role="group" aria-roledescription="slajd" aria-label="' . esc_attr( ( $i + 1 ) . ' z ' . $count ) . '">';
		$h .= '<div class="psz-hero-slide__photo">' . $photo . '</div>';
		$h .= '<div class="psz-hero-slide__text"><span class="psz-tag">' . esc_html( self::kind( $t ) ) . '</span>';
		$h .= '<h2 class="psz-hero-slide__title">' . esc_html( (string) $t['title'] ) . '</h2>';
		if ( '' !== (string) $t['summary'] ) {
			$h .= '<p class="psz-hero-slide__summary">' . esc_html( wp_trim_words( (string) $t['summary'], 32, '…' ) ) . '</p>';
		}
		$h .= '<a class="wp-element-button psz-hero-slide__cta" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div></article>';
		return $h;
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
