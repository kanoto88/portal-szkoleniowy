<?php
/**
 * Rozwijane menu „Szkolenia” w nagłówku: tematy, formaty, najbliższe terminy i polecane szkolenie.
 * Panel jest ukryty (`hidden`), a skrypt megamenu.js dodaje przycisk otwierający przy pozycji menu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class MegaMenu {

	private const CACHE_KEY = 'psz_megamenu_v1';
	private const CACHE_TTL = 300;

	/** Czyści pamięć podręczną panelu po zmianie treści, z której jest zbudowany. */
	public static function register(): void {
		$flush = static function (): void {
			delete_transient( self::CACHE_KEY );
		};
		foreach ( array( 'save_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, $flush );
		}
	}

	public static function render(): string {
		$html = get_transient( self::CACHE_KEY );
		if ( ! is_string( $html ) ) {
			$html = self::build();
			set_transient( self::CACHE_KEY, $html, self::CACHE_TTL );
		}
		if ( '' !== $html ) {
			wp_enqueue_script( 'pracownia-megamenu', plugins_url( 'assets/megamenu.js', PRACOWNIA_PORTAL_FILE ), array(), (string) ( filemtime( dirname( PRACOWNIA_PORTAL_FILE ) . '/assets/megamenu.js' ) ?: PRACOWNIA_PORTAL_VERSION ), true );
		}
		return $html;
	}

	private static function build(): string {
		$catalog = home_url( '/szkolenia/' );

		$cols  = self::termColumn( 'Tematy', 'temat', $catalog, 6 );
		$cols .= self::termColumn( 'Formaty', 'format', $catalog, 6 );
		$cols .= self::eventsColumn();
		$cols .= self::featured();
		if ( '' === $cols ) {
			return '';
		}
		return '<div class="psz-mega" id="psz-mega" hidden><div class="psz-mega__inner">' . $cols . '</div>'
			. '<p class="psz-mega__all"><a href="' . esc_url( $catalog ) . '">Wszystkie szkolenia →</a></p></div>';
	}

	/** @param string $param parametr filtra katalogu (klucz TrainingQuery::TAXONOMIES) */
	private static function termColumn( string $title, string $param, string $catalog, int $limit ): string {
		$taxonomy = TrainingQuery::TAXONOMIES[ $param ] ?? '';
		if ( '' === $taxonomy ) {
			return '';
		}
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'name', 'number' => $limit ) );
		if ( is_wp_error( $terms ) || array() === $terms ) {
			return '';
		}
		$li = '';
		foreach ( $terms as $t ) {
			$li .= '<li><a href="' . esc_url( add_query_arg( $param, (string) $t->slug, $catalog ) ) . '">' . esc_html( (string) $t->name ) . '</a></li>';
		}
		return '<div class="psz-mega__col"><p class="psz-mega__h">' . esc_html( $title ) . '</p><ul>' . $li . '</ul></div>';
	}

	private static function eventsColumn(): string {
		$li = '';
		foreach ( EventQuery::upcoming( 4 ) as $id ) {
			$e = EventData::load( $id );
			if ( null === $e ) {
				continue;
			}
			$li .= '<li><a href="' . esc_url( (string) $e['url'] ) . '"><span class="psz-mega__date">' . esc_html( (string) $e['range'] ) . '</span>' . esc_html( (string) $e['title'] ) . '</a></li>';
		}
		if ( '' === $li ) {
			return '';
		}
		return '<div class="psz-mega__col psz-mega__col--events"><p class="psz-mega__h">Najbliższe terminy</p><ul>' . $li . '</ul>'
			. '<a class="psz-mega__more" href="' . esc_url( home_url( '/terminy/' ) ) . '">Wszystkie terminy →</a></div>';
	}

	private static function featured(): string {
		foreach ( TrainingQuery::hero( 1 ) as $id ) {
			$t = TrainingData::load( $id );
			if ( null === $t ) {
				continue;
			}
			$h  = '<div class="psz-mega__col"><div class="psz-mega__featured"><p class="psz-mega__h">Polecane</p>';
			$h .= '<p class="psz-mega__title">' . esc_html( (string) $t['title'] ) . '</p>';
			if ( '' !== (string) $t['summary'] ) {
				$h .= '<p class="psz-mega__text">' . esc_html( wp_trim_words( (string) $t['summary'], 18 ) ) . '</p>';
			}
			return $h . '<a class="psz-btn psz-mega__btn" href="' . esc_url( (string) $t['url'] ) . '">Szczegóły →</a></div></div>';
		}
		return '';
	}
}
