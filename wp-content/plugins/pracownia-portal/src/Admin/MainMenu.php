<?php
/**
 * Menu główne edytowalne z panelu WordPressa (zamiast linków wpisanych w szablon nagłówka).
 *
 * Pozycje żyją w poście `wp_navigation` („Menu główne”) — edytuje się je w Edytorze witryny (Wygląd → Menu strony).
 * Blok nawigacji w nagłówku nie ma w pliku motywu własnych linków; wskazujemy mu to menu po jego identyfikatorze.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

final class MainMenu {

	public const OPTION = 'psz_main_nav_id';
	public const TITLE  = 'Menu główne';

	public static function register(): void {
		add_filter( 'render_block_data', array( self::class, 'bind_header_nav' ) );
		add_action( 'admin_init', array( self::class, 'ensure' ) );
		add_action( 'admin_menu', array( self::class, 'admin_link' ) );
	}

	/** Domyślne pozycje (te same, które były wpisane w szablon). */
	public static function default_content(): string {
		$items = array(
			array( 'szkolenia', '/szkolenia/', 'psz-nav__mega' ),
			array( 'prowadzący', '/prowadzacy/', '' ),
			array( 'kalendarz', '/terminy/', '' ),
			array( 'faq', '/faq/', '' ),
			array( 'kontakt', '/kontakt/', '' ),
			array( 'Panel uczestnika', '/moje-konto/', 'psz-nav__account' ),
		);
		$out = '';
		foreach ( $items as $i ) {
			$attrs = array( 'label' => $i[0], 'url' => $i[1], 'kind' => 'custom' );
			if ( '' !== $i[2] ) {
				$attrs['className'] = $i[2];
			}
			$out .= '<!-- wp:navigation-link ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' /-->' . "\n";
		}
		return $out;
	}

	/** Zwraca id menu głównego; tworzy je, gdy go nie ma (albo trafiło do kosza). Idempotentne. */
	public static function ensure(): int {
		$id   = (int) get_option( self::OPTION );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( $post instanceof \WP_Post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status ) {
			return $id;
		}
		$new = wp_insert_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_title'   => self::TITLE,
				'post_name'    => 'menu-glowne',
				'post_content' => self::default_content(),
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			return 0;
		}
		update_option( self::OPTION, (int) $new, false );
		return (int) $new;
	}

	/**
	 * Blok nawigacji z nagłówka (klasa psz-nav, bez własnych linków i bez ref) dostaje menu główne.
	 * Gdy ktoś w edytorze wskaże inne menu, `ref` jest zapisany w szablonie i ma pierwszeństwo.
	 *
	 * @param array<string,mixed> $block
	 * @return array<string,mixed>
	 */
	public static function bind_header_nav( array $block ): array {
		if ( 'core/navigation' !== ( $block['blockName'] ?? '' ) || ! empty( $block['attrs']['ref'] ) || ! empty( $block['innerBlocks'] ) ) {
			return $block;
		}
		if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'psz-nav' ) ) {
			return $block;
		}
		$id = self::ensure();
		if ( $id > 0 ) {
			$block['attrs']['ref'] = $id;
		}
		return $block;
	}

	/** Wygląd → Menu strony: skrót do edycji menu w Edytorze witryny. */
	public static function admin_link(): void {
		add_submenu_page( 'themes.php', 'Menu strony', 'Menu strony', 'edit_theme_options', 'site-editor.php?p=%2Fnavigation&path=%2Fnavigation' );
	}
}
