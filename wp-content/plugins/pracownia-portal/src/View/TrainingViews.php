<?php
/**
 * HTML stron szkolenia, katalogu i prowadzących. Punkt 3 §7, §9, §11.
 * Cała treść pochodząca z bazy przechodzi przez escapowanie; opisy długie przez wp_kses_post.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Domain\PolishDate;

final class TrainingViews {

	/** Nagłówek strony szkolenia: okruszki, rodzaj, tytuł, streszczenie, fakty, zdjęcie (makieta 5). @param array<string,mixed> $t */
	public static function summary( array $t ): string {
		$h  = '<nav class="psz-breadcrumbs" aria-label="Okruszki"><a href="' . esc_url( home_url( $t['is_course'] ? '/szkolenia/?rodzaj=self_paced' : '/szkolenia/' ) ) . '">' . esc_html( $t['is_course'] ? 'Kursy online' : 'Szkolenia' ) . '</a> › ' . esc_html( (string) $t['title'] ) . '</nav>';
		$h .= '<header class="psz-training-summary">';
		$h .= '<p class="psz-tag psz-tag--red">' . esc_html( $t['is_course'] ? 'Kurs online' : 'Szkolenie' ) . '</p>';
		$h .= '<h1 class="psz-event-title">' . esc_html( (string) $t['title'] ) . '</h1>';
		if ( '' !== $t['summary'] ) {
			$h .= '<p class="psz-lead">' . esc_html( (string) $t['summary'] ) . '</p>';
		}
		if ( '' !== (string) $t['photo'] ) {
			$h .= '<span class="psz-photo-frame"><img class="psz-event-banner" src="' . esc_url( (string) $t['photo'] ) . '" alt="" width="780" height="340"></span>';
		}
		$facts = array();
		if ( '' !== $t['kind_label'] ) {
			$facts[] = (string) $t['kind_label'];
		}
		foreach ( (array) $t['formats'] as $f ) {
			$facts[] = (string) $f;
		}
		if ( $t['is_course'] && '' !== $t['access_label'] ) {
			$facts[] = 'Dostęp: ' . $t['access_label'];
		}
		if ( $t['is_course'] ) {
			$facts[] = 'bez certyfikatu i śledzenia postępu';
		}
		if ( array() !== $facts ) {
			$h .= '<ul class="psz-pills">' . implode( '', array_map( static fn( string $f ): string => '<li>' . esc_html( $f ) . '</li>', $facts ) ) . '</ul>';
		}
		if ( $t['is_course'] || array() !== $t['events'] ) {
			$h .= '<p class="psz-training-summary__cta"><a class="psz-btn psz-btn--red" href="#oferta">' . esc_html( $t['is_course'] ? 'Kup dostęp' : 'Zobacz terminy' ) . '</a></p>';
		}
		return $h . '</header>';
	}

	/** Grupa docelowa i wymagania, cele, program. @param array<string,mixed> $t */
	public static function body( array $t ): string {
		$h = '';
		if ( '' !== trim( (string) ( $t['about'] ?? '' ) ) ) {
			$h .= '<section class="psz-section psz-about"><h2>O szkoleniu</h2>' . wp_kses_post( wpautop( (string) $t['about'] ) ) . '</section>';
		}
		$h .= EventViews::arrowsSection( 'Dla kogo', (string) ( $t['goals'] ?? '' ) )
			. EventViews::arrowsSection( 'Wymagania', (string) ( $t['requirements'] ?? '' ) )
			. EventViews::textSection( 'Zajęcia', (string) ( $t['classes'] ?? '' ) )
			. EventViews::rowsSection( 'Program', (string) ( $t['program'] ?? '' ) );
		return $h;
	}

	/** Terminy albo panel zakupu kursu. @param array<string,mixed> $t */
	public static function offer( array $t ): string {
		return $t['is_course'] ? self::coursePanel( $t ) : self::events( $t );
	}

	/** @param array<string,mixed> $t */
	private static function events( array $t ): string {
		if ( array() === $t['events'] ) {
			// Prawa kolumna jak przy terminie w sprzedaży, ale z informacją o zakończonej sprzedaży.
			return '<div class="psz-course-panel psz-offer-col" id="oferta"><p class="psz-offer-col__label">Terminy</p>'
				. '<div class="psz-buy-panel psz-buy-panel--ended"><p class="psz-tag psz-tag--red">Sprzedaż zakończona</p>'
				. '<p class="psz-buy-panel__ended-title">Brak terminów w sprzedaży</p>'
				. '<p class="psz-price__note">Obecnie nie prowadzimy zapisów na to szkolenie. Napisz do nas, a damy znać o kolejnej edycji.</p>'
				. '<a class="psz-btn psz-btn--black" href="' . esc_url( home_url( '/kontakt/' ) ) . '">Napisz do nas</a></div>'
				. '<p class="psz-offer-col__details"><a href="' . esc_url( home_url( '/szkolenia/' ) ) . '">Zobacz inne szkolenia →</a></p></div>';
		}
		// Prawa kolumna: panel zakupu najbliższego dostępnego terminu (jak na stronie terminu) i kolejne terminy.
		$primary = $t['events'][0];
		foreach ( $t['events'] as $e ) {
			if ( $e['can_buy'] ) {
				$primary = $e;
				break;
			}
		}
		$others = array_values( array_filter( $t['events'], static fn( array $e ): bool => (int) $e['id'] !== (int) $primary['id'] ) );
		$h      = '<div class="psz-course-panel psz-offer-col" id="oferta"><p class="psz-offer-col__label">' . ( (int) $primary['id'] === (int) $t['events'][0]['id'] ? 'Najbliższy termin' : 'Najbliższy dostępny termin' ) . '</p>'
			. EventViews::purchasePanel( $primary )
			. '<p class="psz-offer-col__details"><a href="' . esc_url( (string) $primary['url'] ) . '">Szczegóły tego terminu →</a></p>';
		$h .= self::moreEvents( $others, 'Kolejne terminy' );
		return $h . '</div>';
	}

	/** Lista kolejnych terminów do prawej kolumny (strona szkolenia i terminu). @param list<array<string,mixed>> $events */
	public static function moreEvents( array $events, string $heading ): string {
		if ( array() === $events ) {
			return '';
		}
		$h = '<section class="psz-more-events" aria-label="' . esc_attr( $heading ) . '"><h2>' . esc_html( $heading ) . '</h2><ul>';
		foreach ( $events as $e ) {
			$h .= '<li><a href="' . esc_url( (string) $e['url'] ) . '"><span class="psz-more-events__date">' . esc_html( (string) $e['range'] ) . '</span>'
				. '<span class="psz-more-events__meta">' . esc_html( ( $e['is_online'] ? 'Online' : (string) $e['location']['city'] ) . ( '' !== $e['price_html'] ? ' · ' . wp_strip_all_tags( (string) $e['price_html'] ) : '' ) ) . '</span>'
				. EventViews::seats( $e ) . '</a></li>';
		}
		return $h . '</ul></section>';
	}

	/** Panel zakupu kursu w ramce (makieta 5). @param array<string,mixed> $t */
	private static function coursePanel( array $t ): string {
		$h = '<aside class="psz-course-panel psz-buy-panel" id="oferta" aria-label="Zakup dostępu do kursu"><p class="psz-tag psz-tag--red">Kurs online</p>';
		if ( '' !== $t['price_html'] ) {
			$h .= '<p class="psz-price">' . wp_kses_post( (string) $t['price_html'] ) . '<span class="psz-price__note">brutto · jednorazowa opłata</span></p>';
		}
		$h .= '<dl class="psz-buy-panel__rows">';
		if ( '' !== $t['access_label'] ) {
			$h .= '<dt>Dostęp</dt><dd>' . esc_html( (string) $t['access_label'] ) . '</dd>';
		}
		$h .= '<dt>Certyfikat</dt><dd>nie wystawiamy</dd></dl>';
		if ( $t['can_buy'] ) {
			$h .= '<a class="psz-btn psz-btn--red" href="' . esc_url( (string) $t['buy_url'] ) . '">Kup dostęp</a>';
		} else {
			$h .= '<p class="psz-unavailable">Zakup tego kursu jest chwilowo niedostępny.</p>';
		}
		$h .= '<p class="psz-price__note">' . ( '' !== $t['access_label'] && 'bezterminowo' !== $t['access_label'] ? 'Czas dostępu liczony od potwierdzenia płatności. ' : '' )
			. 'Kurs nie śledzi postępu i nie wystawia certyfikatu.</p>';
		return $h . '</aside>';
	}

	/**
	 * Karta szkolenia w katalogu (§7.3): bez dokładnej liczby miejsc.
	 *
	 * @param list<array<string,mixed>> $trainings
	 * @param bool                      $compact     układ strony głównej: pastylka dostępu zamiast przycisku (Punkt 3 §7.3 wymaga przycisku w katalogu)
	 */
	public static function cards( array $trainings, bool $compact = false, bool $prices = true ): string {
		if ( array() === $trainings ) {
			return '<p class="psz-empty">Nie znaleziono szkoleń. Zmień wyszukiwanie lub <a href="' . esc_url( home_url( '/szkolenia/' ) ) . '">wyczyść filtry</a>.</p>';
		}
		$h = '<ul class="psz-training-list">';
		foreach ( $trainings as $t ) {
			$h .= '<li class="psz-training-card"><a class="psz-training-card__link" href="' . esc_url( (string) $t['url'] ) . '">';
			if ( '' !== $t['photo'] ) {
				$h .= '<img class="psz-training-card__photo" src="' . esc_url( (string) $t['photo'] ) . '" alt="" loading="lazy">';
			} elseif ( ! $compact ) {
				$h .= '<span class="psz-training-card__photo psz-training-card__photo--empty" aria-hidden="true"></span>'; // widoczny tylko w katalogu (CSS)
			}
			$h .= '<span class="psz-training-card__body"><span class="psz-tag">' . esc_html( $t['is_course'] ? 'Kurs online' : ( implode( ' · ', (array) $t['formats'] ) ?: 'Szkolenie' ) ) . '</span>';
			$h .= '<span class="psz-training-card__title">' . esc_html( (string) $t['title'] ) . '</span>';
			if ( '' !== $t['summary'] ) {
				$h .= '<span class="psz-training-card__summary">' . esc_html( (string) $t['summary'] ) . '</span>';
			}
			if ( array() !== $t['trainers'] ) {
				$h .= '<span class="psz-training-card__meta psz-training-card__trainers">Prowadzi: ' . esc_html( implode( ', ', array_column( $t['trainers'], 'name' ) ) ) . '</span>';
			}
			$h .= $compact && $t['is_course']
				? '<span class="psz-status">' . esc_html( self::availability( $t, true ) ) . '</span></span>'
				: '<span class="psz-training-card__meta">' . esc_html( self::availability( $t ) ) . '</span></span>';
			$price = ! $prices ? '' : ( $t['is_course'] ? $t['price_html'] : ( '' !== $t['price_from'] ? $t['price_from'] : '' ) );
			$h    .= '<span class="psz-training-card__side">'
				. ( '' !== $price ? '<span class="psz-event-card__price">' . ( $t['is_course'] || '' === $t['price_from'] ? '' : 'od ' ) . wp_kses_post( (string) $price ) . '</span>' : '' )
				. ( $compact ? '' : '<span class="psz-btn psz-btn--ghost">' . esc_html( $t['is_course'] ? 'Zobacz kurs' : 'Zobacz szkolenie' ) . '</span>' ) . '</span>';
			$h .= '</a></li>';
		}
		return $h . '</ul>';
	}

	/** @param array<string,mixed> $t */
	private static function availability( array $t, bool $compact = false ): string {
		if ( $t['is_course'] ) {
			if ( $compact ) {
				return '' !== $t['access_label'] ? 'Dostęp ' . $t['access_label'] : 'Dostęp po zakupie';
			}
			return 'Dostęp po zakupie' . ( '' !== $t['access_label'] ? ' · ' . $t['access_label'] : '' );
		}
		$e = $t['next_event'];
		if ( null === $e || '' === $e['range'] ) {
			return 'Brak zaplanowanych terminów';
		}
		return 'Najbliższy termin: ' . $e['range'] . ' · ' . ( $e['is_online'] ? 'Online' : (string) ( $e['location']['city'] ?? '' ) );
	}

	private const LABELS = array( 'temat' => 'Temat', 'format' => 'Format', 'grupa' => 'Grupa docelowa', 'poziom' => 'Poziom', 'miasto' => 'Miasto' );

	/**
	 * Formularz wyszukiwania i filtrów (GET, bez JS), liczba wyników i aktywne filtry z możliwością
	 * pojedynczego usunięcia (Punkt 3 §7.1–7.2).
	 *
	 * @param array<string,string>                              $filters temat, format, grupa, poziom, miasto
	 * @param array<string,list<array{slug:string,name:string}>> $options
	 * @param list<string>                                      $cities
	 */
	public static function filters( string $q, string $model, int $total, array $filters = array(), array $options = array(), array $cities = array() ): string {
		return self::filterForm( $q, $model, $filters, $options, $cities ) . self::activeFilters( $q, $model, $total, $filters, $options );
	}

	/**
	 * Formularz: pole wyszukiwania na wierzchu, pozostałe filtry w rozwijanym bloku (otwartym, gdy któryś jest aktywny).
	 *
	 * @param array<string,string>                              $filters
	 * @param array<string,list<array{slug:string,name:string}>> $options
	 * @param list<string>                                      $cities
	 */
	public static function filterForm( string $q, string $model, array $filters = array(), array $options = array(), array $cities = array() ): string {
		$action = home_url( '/szkolenia/' );
		$active = '' !== $model || array() !== array_filter( $filters, static fn( $v ): bool => '' !== (string) $v );
		$h      = '<form class="psz-filters" method="get" action="' . esc_url( $action ) . '" role="search">';
		$h     .= '<div class="psz-filters__search"><label><span class="psz-sr">Szukaj</span><input type="search" name="szukaj" value="' . esc_attr( $q ) . '" placeholder="Szukaj szkolenia lub kursu"></label>'
			. '<button class="psz-btn" type="submit">Szukaj</button></div>';
		$h     .= '<details class="psz-filters__more"' . ( $active ? ' open' : '' ) . '><summary>Więcej filtrów</summary><div class="psz-filters__grid">';
		$h     .= '<label>Rodzaj <select name="rodzaj"><option value="">Wszystkie</option>'
			. '<option value="scheduled"' . selected( $model, 'scheduled', false ) . '>Szkolenia z terminami</option>'
			. '<option value="self_paced"' . selected( $model, 'self_paced', false ) . '>Kursy online</option></select></label> ';
		foreach ( $options as $param => $list ) {
			if ( array() === $list ) {
				continue;
			}
			$h .= '<label>' . esc_html( self::LABELS[ $param ] ?? $param ) . ' <select name="' . esc_attr( $param ) . '"><option value="">Wszystkie</option>';
			foreach ( $list as $o ) {
				$h .= '<option value="' . esc_attr( $o['slug'] ) . '"' . selected( $filters[ $param ] ?? '', $o['slug'], false ) . '>' . esc_html( $o['name'] ) . '</option>';
			}
			$h .= '</select></label> ';
		}
		if ( array() !== $cities ) {
			$h .= '<label>Miasto <select name="miasto"><option value="">Wszystkie</option>';
			foreach ( $cities as $c ) {
				$h .= '<option value="' . esc_attr( $c ) . '"' . selected( $filters['miasto'] ?? '', $c, false ) . '>' . esc_html( $c ) . '</option>';
			}
			$h .= '</select></label> ';
		}
		return $h . '</div></details></form>';
	}

	/**
	 * Liczba wyników i aktywne filtry z możliwością pojedynczego usunięcia (Punkt 3 §7.1–7.2).
	 *
	 * @param array<string,string>                              $filters
	 * @param array<string,list<array{slug:string,name:string}>> $options
	 */
	public static function activeFilters( string $q, string $model, int $total, array $filters = array(), array $options = array() ): string {
		$action = home_url( '/szkolenia/' );
		$h      = '<p class="psz-results" aria-live="polite">' . esc_html( self::count( $total ) ) . '</p>';
		// Aktywne filtry: każdy usuwa się osobno, pozostałe zostają.
		$current = array_filter( array( 'szukaj' => $q, 'rodzaj' => $model ) + $filters, static fn( $v ): bool => '' !== (string) $v );
		$chips   = '';
		$names   = array( 'szukaj' => 'Szukaj', 'rodzaj' => 'Rodzaj' ) + self::LABELS;
		foreach ( $current as $param => $value ) {
			$label = (string) $value;
			if ( 'rodzaj' === $param ) {
				$label = 'self_paced' === $value ? 'Kursy online' : 'Szkolenia z terminami';
			} elseif ( isset( $options[ $param ] ) ) {
				foreach ( $options[ $param ] as $o ) {
					if ( $o['slug'] === $value ) {
						$label = $o['name'];
					}
				}
			}
			$chips .= '<li><a href="' . esc_url( add_query_arg( array_diff_key( array_map( 'strval', $current ), array( $param => 1 ) ), $action ) ) . '" aria-label="Usuń filtr: ' . esc_attr( ( $names[ $param ] ?? $param ) . ' ' . $label ) . '">'
				. esc_html( ( $names[ $param ] ?? $param ) . ': ' . $label ) . ' ×</a></li>';
		}
		if ( '' !== $chips ) {
			$h .= '<ul class="psz-chips" aria-label="Aktywne filtry">' . $chips . '</ul><p><a class="psz-link" href="' . esc_url( $action ) . '">Wyczyść wszystkie filtry</a></p>';
		}
		return $h;
	}

	public static function countLabel( int $n ): string {
		return self::count( $n );
	}

	private static function count( int $n ): string {
		if ( 1 === $n ) {
			return '1 wynik';
		}
		return $n . ( $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 12 || $n % 100 > 14 ) ? ' wyniki' : ' wyników' );
	}

	/** Lista prowadzących (siatka). @param list<array<string,mixed>> $trainers */
	public static function trainerGrid( array $trainers ): string {
		if ( array() === $trainers ) {
			return '<p class="psz-empty">Brak opublikowanych prowadzących.</p>';
		}
		$h = '<ul class="psz-trainer-list psz-trainer-list--grid">';
		foreach ( $trainers as $t ) {
			$h .= '<li class="psz-trainer"><a href="' . esc_url( (string) $t['url'] ) . '" class="psz-trainer__link">';
			$h .= '' !== $t['photo']
				? '<img class="psz-trainer__photo" src="' . esc_url( (string) $t['photo'] ) . '" alt="" loading="lazy">'
				: '<span class="psz-trainer__initials" aria-hidden="true">' . esc_html( self::initials( (string) $t['name'] ) ) . '</span>';
			$h .= '<span class="psz-trainer__name">' . esc_html( (string) $t['name'] ) . '</span>';
			$h .= array() !== $t['roles'] ? '<span class="psz-trainer__role">' . esc_html( implode( ', ', $t['roles'] ) ) . '</span>' : '';
			$h .= '</a></li>';
		}
		return $h . '</ul>';
	}

	/**
	 * Strona /prowadzacy/ wg makiety C: ciemny pasek z wyróżnioną osobą, zespół w trzech kolumnach z krótkim opisem
	 * i linkiem „Zobacz profil”, zaproszenie do kontaktu. Wyróżniona jest pierwsza osoba ze zdjęciem (inaczej pierwsza).
	 *
	 * @param list<array<string,mixed>> $trainers
	 */
	public static function trainerDirectory( array $trainers ): string {
		$h = '<div class="psz-team alignfull"><section class="psz-team-hero"><div class="psz-team__in"><div class="psz-team-hero__text">'
			. '<p class="psz-eyebrow">Prowadzący</p><h1>Ludzie, od których się uczysz</h1>'
			. '<p class="psz-team-hero__lead">Poznaj ekspertów, którzy prowadzą szkolenia i kursy.</p>'
			. '<a class="psz-btn" href="' . esc_url( home_url( '/szkolenia/' ) ) . '">Zobacz wszystkie szkolenia →</a></div>';
		if ( array() !== $trainers ) {
			$featured = $trainers[0];
			foreach ( $trainers as $t ) {
				if ( '' !== (string) $t['photo'] ) {
					$featured = $t;
					break;
				}
			}
			$h .= '<a class="psz-team-featured" href="' . esc_url( (string) $featured['url'] ) . '">'
				. self::trainerAvatar( $featured, 'psz-team-featured__photo' )
				. '<span class="psz-team-featured__body"><span class="psz-team-featured__eyebrow">Poznaj prowadzącego</span>'
				. '<span class="psz-team-featured__name">' . esc_html( (string) $featured['name'] ) . '</span>'
				. ( array() !== $featured['roles'] ? '<span class="psz-team-featured__role">' . esc_html( implode( ', ', $featured['roles'] ) ) . '</span>' : '' )
				. ( '' !== (string) ( $featured['intro'] ?? '' ) ? '<span class="psz-team-featured__intro">' . esc_html( (string) $featured['intro'] ) . '</span>' : '' )
				. '<span class="psz-team__more">Zobacz profil →</span></span></a>';
		}
		$h .= '</div></section>';
		if ( array() === $trainers ) {
			return $h . '<div class="psz-team__in"><p class="psz-empty">Brak opublikowanych prowadzących.</p></div></div>';
		}
		$n  = count( $trainers );
		$h .= '<section class="psz-team-all"><div class="psz-team__in"><div class="psz-cat-head"><h2>Cały zespół</h2><span class="psz-results">' . esc_html( $n . ( 1 === $n ? ' osoba' : ( $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 12 || $n % 100 > 14 ) ? ' osoby' : ' osób' ) ) ) . '</span></div><ul class="psz-team-list">';
		foreach ( $trainers as $t ) {
			$h .= '<li><a class="psz-team-card" href="' . esc_url( (string) $t['url'] ) . '">' . self::trainerAvatar( $t, 'psz-team-card__photo' )
				. '<span class="psz-team-card__body"><span class="psz-team-card__name">' . esc_html( (string) $t['name'] ) . '</span>'
				. ( array() !== $t['roles'] ? '<span class="psz-team-card__role">' . esc_html( implode( ', ', $t['roles'] ) ) . '</span>' : '' )
				. ( '' !== (string) ( $t['intro'] ?? '' ) ? '<span class="psz-team-card__intro">' . esc_html( (string) $t['intro'] ) . '</span>' : '' )
				. '<span class="psz-team__more">Zobacz profil →</span></span></a></li>';
		}
		$h .= '</ul></div></section><section class="psz-team-cta"><div class="psz-team__in"><div class="psz-cat-cta"><p>Chcesz poprowadzić szkolenie z nami?</p><a class="psz-btn" href="' . esc_url( home_url( '/kontakt/' ) ) . '">Napisz do nas →</a></div></div></section></div>';
		return $h;
	}

	/** Zdjęcie albo inicjały w kółku. @param array<string,mixed> $t */
	private static function trainerAvatar( array $t, string $class ): string {
		return '' !== (string) $t['photo']
			? '<img class="' . esc_attr( $class ) . '" src="' . esc_url( (string) $t['photo'] ) . '" alt="" loading="lazy">'
			: '<span class="' . esc_attr( $class ) . ' psz-team__initials" aria-hidden="true">' . esc_html( self::initials( (string) $t['name'] ) ) . '</span>';
	}

	/** Profil prowadzącego (§11, makieta „Prowadzący A” w stylu D): portret, wprowadzenie, etykiety, biogram i publikacje. @param array<string,mixed> $t */
	public static function trainerProfile( array $t ): string {
		$h  = '<header class="psz-trainer-hero">';
		$h .= '<span class="psz-photo-frame psz-trainer-hero__frame">' . ( '' !== $t['photo']
			? '<img class="psz-trainer-hero__photo" src="' . esc_url( (string) $t['photo'] ) . '" alt="' . esc_attr( (string) $t['name'] ) . '">'
			: '<span class="psz-trainer-hero__photo psz-trainer__initials" aria-hidden="true">' . esc_html( self::initials( (string) $t['name'] ) ) . '</span>' ) . '</span>';
		$h .= '<div class="psz-trainer-hero__text"><p class="psz-trainer-hero__eyebrow">Prowadzący</p><h1 class="psz-trainer-hero__name">' . esc_html( (string) $t['name'] ) . '</h1>';
		if ( '' !== (string) ( $t['intro'] ?? '' ) ) {
			$h .= '<p class="psz-trainer-hero__lead">' . esc_html( (string) $t['intro'] ) . '</p>';
		} elseif ( array() !== $t['roles'] ) {
			$h .= '<p class="psz-trainer-hero__lead">' . esc_html( implode( ', ', $t['roles'] ) ) . '</p>';
		}
		if ( array() !== (array) ( $t['tags'] ?? array() ) ) {
			$h .= '<ul class="psz-trainer-hero__tags">' . implode( '', array_map( static fn( string $x ): string => '<li>' . esc_html( $x ) . '</li>', (array) $t['tags'] ) ) . '</ul>';
		}
		if ( array() !== TrainerData::trainingIds( (int) $t['id'] ) ) {
			$h .= '<p><a class="psz-btn psz-btn--red" href="#szkolenia">Zobacz prowadzone szkolenia</a></p>';
		}
		$h    .= '</div></header>';
		$bio   = trim( (string) $t['bio'] );
		$books = (array) ( $t['books'] ?? array() );
		if ( '' === $bio && array() === $books ) {
			return $h;
		}
		$h .= '<div class="psz-trainer-about' . ( array() !== $books ? ' psz-trainer-about--books' : '' ) . '">';
		if ( '' !== $bio ) {
			// Biogram zapisany w edytorze blokowym ma komentarze bloków; wpautop zrobiłby z nich puste akapity.
			$html = has_blocks( $bio ) ? do_blocks( $bio ) : wpautop( $bio );
			$h   .= '<section class="psz-section psz-trainer-bio"><h2>O prowadzącym</h2>' . wp_kses_post( $html ) . '</section>';
		}
		if ( array() !== $books ) {
			$h .= '<section class="psz-section psz-trainer-books"><h2>Publikacje</h2><ol>';
			foreach ( $books as $b ) {
				$h .= '<li><span class="psz-trainer-books__year">' . esc_html( (string) $b['year'] ) . '</span><span><span class="psz-trainer-books__title">' . esc_html( (string) $b['title'] ) . '</span>'
					. ( '' !== (string) $b['place'] ? '<span class="psz-trainer-books__place">' . esc_html( (string) $b['place'] ) . '</span>' : '' ) . '</span></li>';
			}
			$h .= '</ol></section>';
		}
		return $h . '</div>';
	}

	/** @param list<array<string,mixed>> $trainings */
	public static function trainerTrainings( array $trainings ): string {
		if ( array() === $trainings ) {
			return '';
		}
		return '<section class="psz-section" id="szkolenia"><h2>Prowadzone szkolenia</h2>' . self::cards( $trainings ) . '</section>';
	}

	/** @param list<array<string,mixed>> $events */
	public static function trainerEvents( array $events ): string {
		if ( array() === $events ) {
			return '';
		}
		return '<section class="psz-section"><h2>Najbliższe terminy</h2>' . EventViews::cards( $events ) . '</section>';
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
