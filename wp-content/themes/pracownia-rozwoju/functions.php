<?php
/**
 * Motyw Pracownia Rozwoju: ładowanie stylów. Logika domenowa jest we wtyczce `pracownia-portal`.
 */

declare(strict_types=1);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'pracownia-rozwoju', get_stylesheet_uri(), array(), (string) ( filemtime( get_stylesheet_directory() . '/style.css' ) ?: wp_get_theme()->get( 'Version' ) ) ); // wersja z daty pliku, żeby po wdrożeniu nie zostawał stary CSS w przeglądarce
	}
);

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'editor-styles' );
		add_editor_style( 'style.css' );
	}
);

/**
 * Szablony używają adresów względem korzeni witryny (np. /terminy/). Przy instalacji w podkatalogu
 * (https://example.com/portal) przepisujemy je na adres strony głównej WordPressa.
 */
add_filter(
	'render_block',
	static function ( string $html ): string {
		if ( false === strpos( $html, 'href="/' ) ) {
			return $html;
		}
		$home = untrailingslashit( home_url() );
		$path = (string) wp_parse_url( $home, PHP_URL_PATH );
		if ( '' === $path ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'#href="(/(?!/)[^"]*)"#',
			static fn( array $m ): string => 0 === strpos( $m[1], $path . '/' ) || $m[1] === $path ? $m[0] : 'href="' . esc_url( $home . $m[1] ) . '"',
			$html
		);
	}
);
