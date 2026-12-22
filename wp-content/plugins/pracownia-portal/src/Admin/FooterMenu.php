<?php
/**
 * Menu stopki (skróty pod nazwą serwisu) edytowalne z panelu: post `wp_navigation` „Menu stopki”,
 * edycja w Wygląd → Menu strony. Blok nawigacji w stopce (klasa psz-footer-nav, bez własnych linków) dostaje to menu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

final class FooterMenu {

	public const OPTION = 'psz_footer_nav_id';
	public const TITLE  = 'Menu stopki';
	public const CLASS_NAME = 'psz-footer-nav';

	public static function register(): void {
		add_filter( 'render_block_data', array( self::class, 'bind' ) );
		add_action( 'admin_init', array( self::class, 'ensure' ) );
	}

	/** @param array<int,array{0:string,1:string}> $links etykieta, adres */
	public static function content( array $links ): string {
		$out = '';
		foreach ( $links as $l ) {
			$out .= '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => $l[0], 'url' => $l[1], 'kind' => 'custom' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' /-->' . "\n";
		}
		return $out;
	}

	public static function default_content(): string {
		return self::content( array( array( 'Szkolenia', '/szkolenia/' ), array( 'Terminy', '/terminy/' ), array( 'Prowadzący', '/prowadzacy/' ) ) );
	}

	/** Id menu stopki; tworzy je (z podanymi linkami albo domyślnymi), gdy go nie ma. Idempotentne. */
	public static function ensure( string $content = '' ): int {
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
				'post_name'    => 'menu-stopki',
				'post_content' => '' !== $content ? $content : self::default_content(),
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
	 * @param array<string,mixed> $block
	 * @return array<string,mixed>
	 */
	public static function bind( array $block ): array {
		if ( 'core/navigation' !== ( $block['blockName'] ?? '' ) || ! empty( $block['attrs']['ref'] ) || ! empty( $block['innerBlocks'] ) ) {
			return $block;
		}
		if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), self::CLASS_NAME ) ) {
			return $block;
		}
		$id = self::ensure();
		if ( $id > 0 ) {
			$block['attrs']['ref'] = $id;
		}
		return $block;
	}
}
