<?php
/**
 * HTML widoków terminu. Punkt 3 §8.1, §10. Wszystkie wartości są escapowane tutaj;
 * klasy `psz-*` stylizuje motyw. Widok nie podejmuje decyzji sprzedażowych: bierze je z EventData.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Domain\PolishDate;
use Pracownia\Portal\Domain\SaleState;

final class EventViews {

	/** Plakieta daty, fakty i panel zakupu (A1, A2, A5), układ wg makiet 8, 9, 11, 12. @param array<string,mixed> $e */
	public static function summary( array $e ): string {
		$h  = self::breadcrumbs( $e );
		$h .= '<section class="psz-event-summary">';
		$h .= '<div class="psz-event-main"><p class="psz-tag psz-tag--red">' . esc_html( self::kindLine( $e ) ) . '</p>';
		$h .= '<h1 class="psz-event-title">' . esc_html( (string) $e['title'] ) . '</h1>';

		$post = $e['training_post'] ?? null;
		if ( $post instanceof \WP_Post && '' !== trim( (string) $post->post_excerpt ) ) {
			$h .= '<p class="psz-lead">' . esc_html( (string) $post->post_excerpt ) . '</p>';
		}

		if ( is_array( $e['plaque'] ) ) {
			$p  = $e['plaque'];
			$h .= '<div class="psz-date-row"><div class="psz-plaque' . ( mb_strlen( (string) $p['day'] ) > 2 ? ' psz-plaque--range' : '' ) . '"><span class="psz-plaque__weekday">' . esc_html( $p['weekday'] ) . '</span>'
				. '<span class="psz-plaque__day">' . esc_html( $p['day'] ) . '</span>'
				. '<span class="psz-plaque__month">' . esc_html( $p['month_year'] ) . '</span></div>';
			// Data jest na plakietce obok – tu bez powtórzenia: liczba dni z kalendarzem, godziny z zegarem.
			$h .= '<div class="psz-facts"><ul class="psz-facts__list">';
			if ( '' !== $e['time_range'] ) {
				$h .= '<li class="psz-fact psz-fact--days">' . HeroViews::icon( 'calendar' ) . esc_html( self::duration( $e ) ) . '</li>';
				$h .= '<li class="psz-fact psz-fact--time">' . HeroViews::icon( 'clock' ) . esc_html( (string) $e['time_range'] ) . '</li>';
			} else {
				$h .= '<li class="psz-fact psz-fact--time">' . HeroViews::icon( 'clock' ) . 'Godziny według harmonogramu sesji</li>';
			}
			$h .= '<li class="psz-fact psz-fact--place">' . HeroViews::icon( 'pin' ) . esc_html( self::place( $e ) ) . '</li>';
			$h .= '<li class="psz-fact psz-fact--cert">' . HeroViews::icon( 'cert' ) . 'Certyfikat uczestnictwa</li></ul></div></div>';
		} else {
			$h .= '<p class="psz-notice">Harmonogram tego terminu nie jest jeszcze dostępny.</p>';
		}

		$banner = $e['training_id'] > 0 ? (string) get_the_post_thumbnail_url( (int) $e['training_id'], 'large' ) : '';
		if ( '' !== $banner ) {
			$h .= '<span class="psz-photo-frame"><img class="psz-event-banner" src="' . esc_url( $banner ) . '" alt="" width="780" height="280"></span>';
		}
		$others = self::otherEvents( $e );
		$side   = array() === $others ? self::buyPanel( $e ) : '<div class="psz-offer-col psz-event-side">' . self::buyPanel( $e ) . TrainingViews::moreEvents( $others, 'Inne terminy tego szkolenia' ) . '</div>';
		$h     .= '</div>' . $side . '</section>';
		return $h . self::mobileBar( $e );
	}

	/** Okruszki: Szkolenia › szkolenie. @param array<string,mixed> $e */
	private static function breadcrumbs( array $e ): string {
		$h = '<nav class="psz-breadcrumbs" aria-label="Okruszki"><a href="' . esc_url( home_url( '/szkolenia/' ) ) . '">Szkolenia</a>';
		if ( '' !== $e['training_url'] ) {
			$h .= ' › <a href="' . esc_url( (string) $e['training_url'] ) . '">' . esc_html( (string) $e['title'] ) . '</a>';
		}
		return $h . '</nav>';
	}

	/** Rodzaj z faktycznego harmonogramu (nie z rodzaju szkolenia, który nie mówi o liczbie dni). @param array<string,mixed> $e */
	private static function kindLine( array $e ): string {
		$days = self::days( $e );
		$n    = count( $days );
		if ( 1 === $n ) {
			$base = 'Szkolenie jednodniowe';
		} elseif ( 2 === $n ) {
			$base = 'Szkolenie dwudniowe';
		} elseif ( $n <= 7 ) {
			$base = 'Szkolenie kilkudniowe';
		} else {
			$keys = array_keys( $days );
			$span = (int) ( new \DateTimeImmutable( (string) reset( $keys ) ) )->diff( new \DateTimeImmutable( (string) end( $keys ) ) )->days;
			$base = $span > 60 ? 'Program kilkumiesięczny' : 'Program wielosesyjny';
		}
		return $e['is_online'] ? $base . ' · online' : $base;
	}

	/** Dni kalendarzowe objęte zaplanowanymi sesjami, rosnąco i bez powtórzeń. @param array<string,mixed> $e @return array<string,true> */
	private static function days( array $e ): array {
		$days = array();
		foreach ( $e['scheduled'] as $s ) {
			// Sesja może obejmować kilka dat: liczymy wszystkie dni od początku do końca.
			$d   = new \DateTimeImmutable( substr( (string) $s['starts_local'], 0, 10 ) );
			$end = new \DateTimeImmutable( substr( (string) $s['ends_local'], 0, 10 ) );
			for ( $i = 0; $d <= $end && $i < 366; ++$i, $d = $d->modify( '+1 day' ) ) {
				$days[ $d->format( 'Y-m-d' ) ] = true;
			}
		}
		ksort( $days );
		return $days;
	}

	/** „1 dzień” albo „2 dni” z liczby dni z zaplanowanymi sesjami. @param array<string,mixed> $e */
	private static function duration( array $e ): string {
		$n = max( 1, count( self::days( $e ) ) );
		return 1 === $n ? '1 dzień' : $n . ' dni';
	}

	/** Miejsce w plakiecie: miasto i obiekt albo „Online” ze strefą czasową. @param array<string,mixed> $e */
	private static function place( array $e ): string {
		if ( $e['is_online'] ) {
			$tz = (string) ( $e['scheduled'][0]['timezone'] ?? '' );
			if ( '' === $tz ) {
				return 'Online';
			}
			// Krótko, żeby plakietka mieściła się w linii: „czas polski” albo samo miasto strefy.
			return 'Europe/Warsaw' === $tz ? 'Online · czas polski' : 'Online · czas ' . str_replace( '_', ' ', (string) substr( (string) strrchr( '/' . $tz, '/' ), 1 ) );
		}
		$l = $e['location'];
		return trim( $l['city'] . ( '' !== $l['name'] ? ', ' . $l['name'] : '' ), ', ' );
	}

	/** Nadchodzące terminy tego samego szkolenia poza bieżącym. @param array<string,mixed> $e @return list<array<string,mixed>> */
	private static function otherEvents( array $e ): array {
		$training = (int) ( $e['training_id'] ?? 0 );
		if ( $training < 1 ) {
			return array();
		}
		$out = array();
		foreach ( EventQuery::upcoming( 6, $training ) as $id ) {
			if ( (int) $id === (int) $e['id'] ) {
				continue;
			}
			$other = EventData::load( (int) $id );
			if ( null !== $other ) {
				$out[] = $other;
			}
		}
		return array_slice( $out, 0, 5 );
	}

	/** @param array<string,mixed> $e */
	private static function buyPanel( array $e ): string {
		$h  = '<aside class="psz-buy-panel" aria-label="Zakup miejsca"><p class="psz-tag psz-tag--red">' . esc_html( $e['is_online'] ? 'Szkolenie online' : 'Szkolenie na żywo' ) . '</p>';
		if ( '' !== $e['price_html'] ) {
			$h .= '<p class="psz-price">' . wp_kses_post( (string) $e['price_html'] ) . '<span class="psz-price__note">brutto · cena za jedno miejsce</span></p>';
		}
		if ( '' !== $e['range'] ) {
			$h .= '<dl class="psz-buy-panel__rows"><dt>Termin</dt><dd>' . esc_html( (string) $e['range'] ) . '</dd>'
				. ( '' !== $e['time_range'] ? '<dt>Godziny</dt><dd>' . esc_html( (string) $e['time_range'] ) . '</dd>' : '' )
				. '<dt>Miejsce</dt><dd>' . esc_html( self::place( $e ) ) . '</dd></dl>';
		}
		if ( null === $e['state'] ) {
			return $h . '<p class="psz-notice">Stan miejsc jest chwilowo niedostępny. Spróbuj ponownie za chwilę.</p></aside>';
		}
		$h .= self::seats( $e, true );
		if ( $e['can_buy'] ) {
			$h .= '<a class="psz-btn psz-btn--red" href="' . esc_url( (string) $e['buy_url'] ) . '">Kup miejsce</a>';
			if ( null === \Pracownia\Portal\Installments\PaymentPlanService::closedReason( $e, new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) ) ) {
				$h .= '<a class="psz-btn psz-btn--outline" href="' . esc_url( \Pracownia\Portal\Installments\Endpoint::formUrl( (int) $e['id'] ) ) . '">Wybierz raty</a>';
			}
		} else {
			$h .= '<p class="psz-notice">' . esc_html( self::unavailableMessage( (string) $e['state'] ) ) . '</p>';
			if ( '' !== $e['training_url'] ) {
				$h .= '<a class="psz-btn psz-btn--outline" href="' . esc_url( (string) $e['training_url'] ) . '">Zobacz inne terminy</a>';
			}
		}
		$note = self::trainingText( $e, 'buy_note' );
		if ( '' !== $note ) {
			$h .= '<p class="psz-buy-panel__note">' . esc_html( $note ) . '</p>';
		}
		return $h . '</aside>';
	}

	/** Panel zakupu miejsca (ten sam co na stronie terminu), do użycia na stronie szkolenia. @param array<string,mixed> $e */
	public static function purchasePanel( array $e ): string {
		return self::buyPanel( $e );
	}

	/** Pole tekstowe szkolenia (meta) bez białych znaków na brzegach; pusty tekst, gdy brak szkolenia. @param array<string,mixed> $e */
	private static function trainingText( array $e, string $key ): string {
		$id = (int) $e['training_id'];
		return $id > 0 ? trim( (string) get_post_meta( $id, 'psz_' . $key, true ) ) : '';
	}

	/** Przyklejony pasek zakupu na telefonie (A4); tylko gdy zakup jest możliwy. @param array<string,mixed> $e */
	private static function mobileBar( array $e ): string {
		if ( ! $e['can_buy'] || '' === $e['price_html'] ) {
			return '';
		}
		return '<div class="psz-buy-bar"><span class="psz-buy-bar__price">' . wp_kses_post( (string) $e['price_html'] ) . '</span>'
			. '<a class="psz-btn psz-btn--red" href="' . esc_url( (string) $e['buy_url'] ) . '">Kup miejsce</a></div>';
	}

	private static function unavailableMessage( string $state ): string {
		switch ( $state ) {
			case SaleState::CANCELLED:
				return 'Ten termin został odwołany.';
			case SaleState::POSTPONED:
				return 'Ten termin został przełożony. Nowy termin podamy tutaj i mailowo osobom zapisanym.';
			case SaleState::ARCHIVED:
				return 'Ten termin jest archiwalny.';
			case SaleState::NOT_STARTED:
				return 'Sprzedaż tego terminu jeszcze się nie rozpoczęła.';
			case SaleState::ENDED:
				return 'Sprzedaż tego terminu została zakończona.';
			case SaleState::RESERVED:
				return 'Ostatnie miejsca są chwilowo zarezerwowane przez innych kupujących. Spróbuj ponownie za kilka minut.';
			case SaleState::SOLD_OUT:
				return 'Wszystkie miejsca są zajęte.';
			default:
				return '';
		}
	}

	/** Wszystkie sesje w kolejności (§10.2), w wierszach jak program dnia na makiecie. @param array<string,mixed> $e */
	public static function sessions( array $e ): string {
		if ( array() === $e['sessions'] ) {
			return '';
		}
		$h = '<section class="psz-section psz-section--main psz-sessions"><h2>Sesje</h2><ol class="psz-rows psz-session-list">';
		foreach ( $e['sessions'] as $i => $s ) {
			$cancelled = 'scheduled' !== $s['session_status'];
			$h        .= '<li class="psz-rows__row psz-session' . ( $cancelled ? ' psz-session--cancelled' : '' ) . '"><strong class="psz-session__no">Sesja ' . ( (int) $i + 1 ) . '</strong><div>'
				. '<span class="psz-session__date">' . esc_html( PolishDate::full( (string) $s['starts_local'] ) ) . '</span>, '
				. '<span class="psz-session__time">' . esc_html( self::sessionTime( (string) $s['starts_local'], (string) $s['ends_local'] ) ) . '</span>'
				. ( $cancelled ? ' <strong>(odwołana)</strong>' : '' )
				. self::venue( $s['venue'] ?? null ) . '</div></li>';
		}
		return $h . '</ol></section>';
	}

	/** Godziny sesji; gdy kończy się innego dnia, podajemy datę zakończenia. */
	private static function sessionTime( string $start, string $end ): string {
		if ( substr( $start, 0, 10 ) === substr( $end, 0, 10 ) ) {
			return PolishDate::timeRange( $start, $end );
		}
		return substr( PolishDate::timeRange( $start, $start ), 0, strpos( PolishDate::timeRange( $start, $start ), '–' ) )
			. ' – ' . PolishDate::full( $end ) . ', ' . substr( PolishDate::timeRange( $end, $end ), 0, strpos( PolishDate::timeRange( $end, $end ), '–' ) );
	}

	/** Miejsce inne niż w terminie, przy konkretnej sesji. @param array<string,string>|null $v */
	private static function venue( ?array $v ): string {
		if ( null === $v ) {
			return '';
		}
		$parts = array_filter( array( $v['name'], $v['address'], $v['city'] ), static fn( mixed $x ): bool => is_string( $x ) && '' !== $x );
		return ' <span class="psz-session__venue">Miejsce: ' . esc_html( implode( ', ', $parts ) ) . '</span>';
	}

	/** Program i cele (§10.2): cele jako lista ze strzałkami, program w wierszach (godzina lub etykieta, opis). @param array<string,mixed> $e */
	public static function program( array $e ): string {
		$id = (int) $e['training_id'];
		if ( $id < 1 ) {
			return '';
		}
		$program = (string) get_post_meta( $id, 'psz_program', true );
		$goals   = (string) get_post_meta( $id, 'psz_goals', true );
		$about   = self::trainingText( $e, 'about' );
		$h       = '';
		if ( '' !== $about ) {
			$h .= '<section class="psz-section psz-section--main psz-about"><h2>O szkoleniu</h2>' . wp_kses_post( wpautop( $about ) ) . '</section>';
		}
		$h .= self::arrowsSection( 'Dla kogo', $goals, 'psz-section--main' ) . self::textSection( 'Zajęcia', self::trainingText( $e, 'classes' ), 'psz-section--main' ) . self::rowsSection( 'Program', $program, 'psz-section--main' );
		return $h . self::checkBefore( $e );
	}

	/** „Sprawdź przed szkoleniem”: ramka z etykietą i kolumnami „Tytuł: opis” (makieta). @param array<string,mixed> $e */
	private static function checkBefore( array $e ): string {
		$text = self::trainingText( $e, 'check_before' );
		if ( '' === $text ) {
			return '';
		}
		$open = '<section class="psz-section psz-section--main psz-check" aria-label="Sprawdź przed szkoleniem"><p class="psz-check__label">Sprawdź przed szkoleniem</p>';
		if ( self::hasBlockHtml( $text ) ) {
			return $open . '<div class="psz-check__text">' . wp_kses_post( wpautop( $text ) ) . '</div></section>';
		}
		$h = $open . '<div class="psz-check__grid">';
		foreach ( self::lines( $text ) as $line ) {
			if ( 1 === preg_match( '/^([^:<>]{1,40}):\s+(.+)$/u', $line, $m ) ) {
				$h .= '<div class="psz-check__item"><h3>' . esc_html( $m[1] ) . '</h3><p>' . wp_kses_post( $m[2] ) . '</p></div>';
			} else {
				$h .= '<div class="psz-check__item"><p>' . wp_kses_post( $line ) . '</p></div>';
			}
		}
		return $h . '</div></section>';
	}

	/** Najczęstsze pytania (§10.2): pytanie w pierwszym wierszu bloku, odpowiedź w pozostałych; bloki oddzielone pustym wierszem. @param array<string,mixed> $e */
	public static function faq( array $e ): string {
		$text = self::trainingText( $e, 'faq' );
		if ( '' === $text ) {
			return '';
		}
		$h = '';
		foreach ( (array) preg_split( '/(?:\r?\n[ \t]*){2,}/', $text ) as $block ) {
			$rows = self::lines( (string) $block );
			if ( count( $rows ) < 2 ) {
				continue;
			}
			$question = (string) array_shift( $rows );
			$h       .= '<details class="psz-faq__item"><summary>' . esc_html( wp_strip_all_tags( $question ) ) . '</summary>' . wp_kses_post( wpautop( implode( "\n", $rows ) ) ) . '</details>';
		}
		return '' === $h ? '' : '<section class="psz-section psz-section--main psz-faq"><h2>Najczęstsze pytania</h2>' . $h . '</section>';
	}

	/** Sekcja z akapitami (wpautop). */
	public static function textSection( string $heading, string $text, string $mod = '' ): string {
		if ( '' === trim( $text ) ) {
			return '';
		}
		return '<section class="psz-section' . ( '' !== $mod ? ' ' . esc_attr( $mod ) : '' ) . '"><h2>' . esc_html( $heading ) . '</h2>' . wp_kses_post( wpautop( $text ) ) . '</section>';
	}

	/** Sekcja z listą ze strzałkami (jeden punkt w wierszu); blokowy HTML zostaje bez zmian. */
	public static function arrowsSection( string $heading, string $text, string $mod = '' ): string {
		$open = '<section class="psz-section' . ( '' !== $mod ? ' ' . esc_attr( $mod ) : '' ) . '"><h2>' . esc_html( $heading ) . '</h2>';
		if ( self::hasBlockHtml( $text ) ) {
			return $open . wp_kses_post( wpautop( $text ) ) . '</section>';
		}
		$lines = self::lines( $text );
		if ( array() === $lines ) {
			return '';
		}
		$h = $open . '<ul class="psz-arrows">';
		foreach ( $lines as $line ) {
			$h .= '<li>' . wp_kses_post( $line ) . '</li>';
		}
		return $h . '</ul></section>';
	}

	/** Sekcja w wierszach (godzina lub krótka etykieta, opis); blokowy HTML zostaje bez zmian. */
	public static function rowsSection( string $heading, string $text, string $mod = '' ): string {
		$open = '<section class="psz-section' . ( '' !== $mod ? ' ' . esc_attr( $mod ) : '' ) . '"><h2>' . esc_html( $heading ) . '</h2>';
		if ( self::hasBlockHtml( $text ) ) {
			return $open . wp_kses_post( wpautop( $text ) ) . '</section>';
		}
		$lines = self::lines( $text );
		if ( array() === $lines ) {
			return '';
		}
		$h = $open . '<div class="psz-rows">';
		foreach ( $lines as $line ) {
			if ( 1 === preg_match( '/^(\\d{1,2}[:.]\\d{2})\\s*[–-]?\\s+(.+)$/u', $line, $m ) || 1 === preg_match( '/^([^:<>]{1,24}):\\s+(.+)$/u', $line, $m ) ) {
				$h .= '<div class="psz-rows__row"><strong>' . esc_html( $m[1] ) . '</strong><div>' . wp_kses_post( $m[2] ) . '</div></div>';
			} else {
				$h .= '<div class="psz-rows__row psz-rows__row--plain"><div>' . wp_kses_post( $line ) . '</div></div>';
			}
		}
		return $h . '</div></section>';
	}

	/** Pole z blokowym HTML (akapity, listy): zostaje w dotychczasowej postaci zamiast zamiany na wiersze. */
	private static function hasBlockHtml( string $text ): bool {
		return 1 === preg_match( '/<(p|ul|ol|li|div|br|h[1-6]|table|blockquote)\b/i', $text );
	}

	/** Niepuste wiersze tekstu z pola długiego. Dzielimy po CR/LF, nie po \R: bez flagi /u \R łamie wiersz na bajcie 0x85 (część litery „ą”). @return list<string> */
	private static function lines( string $text ): array {
		$out = array();
		foreach ( (array) preg_split( '/[\r\n]+/', $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/** Prowadzący pod programem (A3). @param array<string,mixed> $e */
	public static function trainers( array $e ): string {
		if ( array() === $e['trainers'] ) {
			return '';
		}
		$h = '<section class="psz-section psz-trainers"><h2>Prowadzący</h2><ul class="psz-trainer-list">';
		foreach ( $e['trainers'] as $t ) {
			$h .= '<li class="psz-trainer">';
			$h .= '' !== $t['photo']
				? '<img class="psz-trainer__photo" src="' . esc_url( $t['photo'] ) . '" alt="' . esc_attr( $t['name'] ) . '" loading="lazy">'
				: '<span class="psz-trainer__initials" aria-hidden="true">' . esc_html( self::initials( $t['name'] ) ) . '</span>';
			$h .= '<span class="psz-trainer__name"><a href="' . esc_url( $t['url'] ) . '">' . esc_html( $t['name'] ) . '</a></span>';
			$h .= '' !== $t['role'] ? '<span class="psz-trainer__role">' . esc_html( $t['role'] ) . '</span>' : '';
			$h .= '' !== ( $t['intro'] ?? '' ) ? '<span class="psz-trainer__intro">' . esc_html( (string) $t['intro'] ) . '</span>' : '';
			$h .= '</li>';
		}
		return $h . '</ul></section>';
	}

	/** Praktyczne informacje jako karty z ikonami na beżowym pasie (makieta 18). @param array<string,mixed> $e */
	public static function practical( array $e ): string {
		$cards = array();
		if ( $e['is_online'] ) {
			$cards[] = array( 'pin', 'Miejsce', esc_html( 'Online. Dane połączenia otrzymasz po zakupie.' ) );
		} else {
			$l       = $e['location'];
			$cards[] = array( 'pin', 'Adres', esc_html( trim( $l['name'] . ', ' . $l['address'] . ', ' . $l['city'], ', ' ) ) );
			if ( '' !== $l['directions'] ) {
				$cards[] = array( 'pin', 'Jak dojechać', wp_kses_post( wpautop( $l['directions'] ) ) );
			}
			if ( '' !== $l['accessibility'] ) {
				$cards[] = array( 'people', 'Dostępność', wp_kses_post( wpautop( $l['accessibility'] ) ) );
			}
		}
		$extra = array(
			'for_whom'     => array( 'people', 'Dla kogo' ),
			'requirements' => array( 'book', 'Wymagania wstępne' ),
			'materials'    => array( 'doc', 'Materiały' ),
			'method'       => array( 'book', 'Metoda pracy' ),
		);
		foreach ( $extra as $key => $meta ) {
			$text = self::trainingText( $e, $key );
			if ( '' !== $text ) {
				$cards[] = array( $meta[0], $meta[1], wp_kses_post( wpautop( $text ) ) );
			}
		}
		$cards[] = array( 'cert', 'Certyfikat', esc_html( 'Certyfikat uczestnictwa po spełnieniu warunków ukończenia.' ) );
		$recording = self::trainingText( $e, 'recording' );
		if ( '' !== $recording ) {
			$cards[] = array( 'doc', 'Nagranie', wp_kses_post( wpautop( $recording ) ) );
		}
		$cards[] = array( 'doc', 'Anulowanie i transfer', 'Zasady opisuje <a href="' . esc_url( home_url( '/regulamin/' ) ) . '">regulamin</a>.' );

		$h = '<section class="psz-section psz-practical alignfull"><div class="psz-practical__in"><h2>Praktyczne informacje</h2><div class="psz-info-cards">';
		foreach ( $cards as $c ) {
			$h .= '<div class="psz-info-card"><span class="psz-info-card__icon">' . HeroViews::icon( $c[0], 26 ) . '</span><h3>' . esc_html( $c[1] ) . '</h3><div class="psz-info-card__text">' . $c[2] . '</div></div>';
		}
		$h .= '</div>';
		if ( '' !== $e['training_url'] ) {
			$h .= '<p><a class="psz-link" href="' . esc_url( (string) $e['training_url'] ) . '">← Wróć do strony szkolenia</a></p>';
		}
		return $h . '</div></section>';
	}

	/**
	 * Karty terminów na listach (§8.1): bez dokładnej liczby miejsc, tylko stan tekstowy.
	 *
	 * @param list<array<string,mixed>> $events
	 */
	public static function cards( array $events, bool $prices = true, bool $photos = false ): string {
		if ( array() === $events ) {
			return '<p class="psz-empty">Brak zaplanowanych terminów.</p>';
		}
		$h = '<ul class="psz-event-list">';
		foreach ( $events as $e ) {
			$first = null;
			foreach ( $e['scheduled'] as $sc ) {
				if ( null === $first || $sc['starts_local'] < $first ) {
					$first = $sc['starts_local'];
				}
			}
			$day   = is_array( $e['plaque'] ) ? (string) $e['plaque']['day'] : ( null === $first ? '' : (string) (int) substr( (string) $first, 8, 2 ) );
			$month = is_array( $e['plaque'] ) ? mb_strtoupper( mb_substr( (string) strtok( (string) $e['plaque']['month_year'], ' ' ), 0, 3 ) ) : '';
			$meta  = ( $e['is_online'] ? 'Online' : (string) $e['location']['city'] ) . ( $prices && '' !== $e['price_html'] ? ' · ' . wp_strip_all_tags( (string) $e['price_html'] ) : '' );
			$h    .= '<li class="psz-event-card"><a class="psz-event-card__link" href="' . esc_url( (string) $e['url'] ) . '">';
			$photo = $photos ? (string) get_the_post_thumbnail_url( (int) ( $e['training_id'] ?? 0 ), 'large' ) : '';
			if ( $photos ) {
				$h .= '' !== $photo
					? '<span class="psz-event-card__frame"><img class="psz-event-card__photo" src="' . esc_url( $photo ) . '" alt="" loading="lazy"></span>'
					: '<span class="psz-event-card__frame"><span class="psz-event-card__photo psz-event-card__photo--empty" aria-hidden="true"></span></span>';
			} else {
				$h .= '<span class="psz-event-card__date"><span class="psz-event-card__day">' . esc_html( $day ) . '</span><span class="psz-event-card__mon">' . esc_html( $month ) . '</span></span>';
			}
			$h    .= '<span class="psz-event-card__body"><span class="psz-tag">' . esc_html( $e['is_online'] ? 'Online' : 'Na żywo' ) . '</span>';
			$h    .= '<span class="psz-event-card__title">' . esc_html( (string) $e['title'] ) . '</span>';
			$h    .= '<span class="psz-event-card__meta">' . esc_html( (string) $e['range'] ) . ' · ' . esc_html( $meta ) . '</span>'
				. ( array() !== $e['trainers'] ? '<span class="psz-event-card__trainers">Prowadzi: ' . esc_html( implode( ', ', array_column( $e['trainers'], 'name' ) ) ) . '</span>' : '' )
				. ( $photos ? self::seats( $e ) : '<span class="psz-status psz-status--' . esc_attr( (string) ( $e['state'] ?? 'unknown' ) ) . '">' . esc_html( null === $e['state'] ? 'Stan niedostępny' : (string) $e['state_label'] ) . '</span>' ) . '</span>';
			$h    .= '</a></li>';
		}
		return $h . '</ul>';
	}

	/**
	 * Wyraźny stan miejsc (makieta „Żywsza D”): kolorowa plakietka; w panelu zakupu także pasek i liczba wolnych.
	 *
	 * @param array<string,mixed> $e
	 */
	public static function seats( array $e, bool $detail = false ): string {
		$state = $e['state'] ?? null;
		if ( null === $state ) {
			return '<span class="psz-seats-badge psz-seats-badge--full"><i aria-hidden="true"></i>Stan niedostępny</span>';
		}
		$tone = SaleState::LAST_SEATS === $state ? 'last' : ( in_array( $state, array( SaleState::AVAILABLE, SaleState::RESERVED ), true ) ? 'ok' : 'full' );
		$h    = '<span class="psz-seats"><span class="psz-seats-badge psz-seats-badge--' . $tone . '"><i aria-hidden="true"></i>' . esc_html( (string) $e['state_label'] ) . '</span>';
		$cap  = (int) ( $e['capacity'] ?? 0 );
		$left = max( 0, min( $cap, (int) ( $e['seats_left'] ?? 0 ) ) );
		// Dokładna liczba miejsc tylko na stronie terminu (panel zakupu); na listach sam stan (Punkt 3 §8.1).
		if ( $detail && $cap > 0 && $cap <= 60 && 'full' !== $tone ) {
			$h .= '<span class="psz-seats-bar" aria-hidden="true">' . str_repeat( '<span class="is-taken"></span>', $cap - $left ) . str_repeat( '<span></span>', $left ) . '</span>';
			$h .= '<span class="psz-seats-left">Zostało ' . $left . ' z ' . $cap . ' miejsc</span>';
		}
		return $h . '</span>';
	}

	/** Lista terminów w układzie tabeli, pogrupowana w miesiące (strona /terminy/). */
	public static function table( array $events ): string {
		if ( array() === $events ) {
			return '<p class="psz-empty">Brak zaplanowanych terminów.</p>';
		}
		$groups = array();
		foreach ( $events as $e ) {
			$first = null;
			foreach ( $e['scheduled'] as $sc ) {
				if ( null === $first || $sc['starts_local'] < $first ) {
					$first = $sc['starts_local'];
				}
			}
			$key = null === $first ? '' : substr( (string) $first, 0, 7 );
			$groups[ $key ][] = array( $e, $first );
		}
		$h = '<div class="psz-terms"><div class="psz-terms__head" aria-hidden="true"><span>Data</span><span>Szkolenie</span><span>Prowadzi</span><span>Miejsce</span><span>Cena</span><span>Dostępność</span><span></span></div>';
		foreach ( $groups as $key => $rows ) {
			$label = '' === (string) $key ? 'Termin do ustalenia' : PolishDate::monthTitle( (int) substr( (string) $key, 0, 4 ), (int) substr( (string) $key, 5, 2 ) );
			$n     = count( $rows );
			$h    .= '<section class="psz-terms__month"><h2 class="psz-terms__month-title">' . esc_html( mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 ) )
				. '<span>' . esc_html( 1 === $n ? '1 termin' : ( $n < 5 ? $n . ' terminy' : $n . ' terminów' ) ) . '</span></h2><ul class="psz-event-list psz-terms__list">';
			foreach ( $rows as list( $e, $first ) ) {
				$day   = is_array( $e['plaque'] ) ? (string) $e['plaque']['day'] : ( null === $first ? '' : (string) (int) substr( (string) $first, 8, 2 ) );
				$month = is_array( $e['plaque'] ) ? mb_strtoupper( mb_substr( (string) strtok( (string) $e['plaque']['month_year'], ' ' ), 0, 3 ) ) : '';
				$place = $e['is_online'] ? 'Online' : (string) $e['location']['city'];
				$price = '' !== $e['price_html'] ? wp_strip_all_tags( (string) $e['price_html'] ) : '';
				$h    .= '<li class="psz-event-card psz-terms__row"><a class="psz-terms__link" href="' . esc_url( (string) $e['url'] ) . '">'
					. '<span class="psz-terms__date"><span class="psz-event-card__day">' . esc_html( $day ) . '</span> <span class="psz-event-card__mon">' . esc_html( $month ) . '</span></span>'
					. '<span class="psz-terms__title"><span class="psz-event-card__title">' . esc_html( (string) $e['title'] ) . '</span><span class="psz-event-card__meta">' . esc_html( (string) $e['range'] ) . '</span></span>'
					. '<span class="psz-terms__who">' . esc_html( implode( ', ', array_column( $e['trainers'], 'name' ) ) ) . '</span>'
					. '<span class="psz-terms__place">' . esc_html( $place ) . '</span>'
					. '<span class="psz-terms__price">' . esc_html( $price ) . '</span>'
					. '<span class="psz-terms__state"><span class="psz-status psz-status--' . esc_attr( (string) ( $e['state'] ?? 'unknown' ) ) . '">' . esc_html( null === $e['state'] ? 'Stan niedostępny' : (string) $e['state_label'] ) . '</span></span>'
					. '<span class="psz-terms__cta">Szczegóły →</span></a></li>';
			}
			$h .= '</ul></section>';
		}
		return $h . '</div>';
	}

	private static function initials( string $name ): string {
		$parts = preg_split( '/\s+/u', trim( $name ) ) ?: array();
		$out   = '';
		foreach ( array_slice( $parts, 0, 2 ) as $p ) {
			$out .= mb_strtoupper( mb_substr( $p, 0, 1 ) );
		}
		return $out;
	}
}
