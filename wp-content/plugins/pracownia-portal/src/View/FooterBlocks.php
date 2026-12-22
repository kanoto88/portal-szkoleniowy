<?php
/**
 * Stopka z edytowalnych bloków (nazwa, opis, kontakt, linki prawne jako akapity; skróty jako blok nawigacji
 * „Menu stopki”) zamiast jednego bloku Własny HTML. Formularz newslettera zostaje blokiem HTML.
 * Zapisana w bazie kopia stopki (stara, jednym blokiem HTML) jest raz przepisywana na bloki z zachowaniem jej treści.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Admin\FooterMenu;

final class FooterBlocks {

	public const FLAG   = 'psz_footer_blocks_v1';
	public const BACKUP = 'psz_footer_html_backup';

	public static function register(): void {
		add_action( 'init', array( self::class, 'migrate' ), 30 );
	}

	/** @param array{brand:string,about:string,contact:string,form:string,copy:string,legal:string} $p */
	public static function markup( array $p ): string {
		$para = static fn( string $class, string $html ): string => '<!-- wp:paragraph {"className":"' . $class . '"} -->' . "\n" . '<p class="' . $class . '">' . $html . '</p>' . "\n" . '<!-- /wp:paragraph -->';
		$legal = 1 === preg_match( '/<(button|script|form|input)\b/i', $p['legal'] )
			? "<!-- wp:html -->\n<span class=\"psz-site-footer__legal-links\">" . $p['legal'] . "</span>\n<!-- /wp:html -->"
			: $para( 'psz-site-footer__legal-links', $p['legal'] );
		return implode(
			"\n",
			array(
				'<!-- wp:group {"className":"psz-site-footer","layout":{"type":"default"}} -->',
				'<div class="wp-block-group psz-site-footer">',
				'<!-- wp:group {"className":"psz-site-footer__cols","layout":{"type":"default"}} -->',
				'<div class="wp-block-group psz-site-footer__cols">',
				'<!-- wp:group {"className":"psz-site-footer__brand","layout":{"type":"default"}} -->',
				'<div class="wp-block-group psz-site-footer__brand">',
				$para( 'psz-site-footer__name', $p['brand'] ),
				'<!-- wp:navigation {"className":"psz-site-footer__shortcuts ' . FooterMenu::CLASS_NAME . '","overlayMenu":"never","layout":{"type":"flex","flexWrap":"wrap"}} /-->',
				'</div>',
				'<!-- /wp:group -->',
				$para( 'psz-site-footer__about', $p['about'] ),
				$para( 'psz-site-footer__contact', $p['contact'] ),
				"<!-- wp:html -->\n" . $p['form'] . "\n<!-- /wp:html -->",
				'</div>',
				'<!-- /wp:group -->',
				'<!-- wp:group {"className":"psz-site-footer__legal","layout":{"type":"default"}} -->',
				'<div class="wp-block-group psz-site-footer__legal">',
				$para( 'psz-site-footer__copy', $p['copy'] ),
				$legal,
				'</div>',
				'<!-- /wp:group -->',
				'</div>',
				'<!-- /wp:group -->',
			)
		) . "\n";
	}

	/**
	 * Stara stopka (jeden blok HTML) → bloki. Null, gdy to nie jest stara stopka albo brakuje części.
	 *
	 * @return array{0:string,1:array<int,array{0:string,1:string}>}|null treść stopki i linki skrótów
	 */
	public static function convert( string $old ): ?array {
		if ( false === strpos( $old, '<!-- wp:html -->' ) || false === strpos( $old, 'psz-site-footer__cols' ) ) {
			return null;
		}
		$m = array();
		$ok = preg_match( '/class="psz-site-footer__brand">(.*?)<nav\b[^>]*>(.*?)<\/nav>/s', $old, $brand )
			&& preg_match( '/<p class="psz-site-footer__about">(.*?)<\/p>/s', $old, $m['about'] )
			&& preg_match( '/<p class="psz-site-footer__contact">(.*?)<\/p>/s', $old, $m['contact'] )
			&& preg_match( '/<form\b.*?<\/form>/s', $old, $m['form'] )
			&& preg_match( '/class="psz-site-footer__legal">\s*<span>(.*?)<\/span>\s*<span>(.*)<\/span>\s*<\/div>/s', $old, $legal );
		if ( ! $ok ) {
			return null;
		}
		preg_match_all( '/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/s', $brand[2], $links, PREG_SET_ORDER );
		$shortcuts = array();
		foreach ( $links as $l ) {
			$shortcuts[] = array( trim( wp_strip_all_tags( $l[2] ) ), html_entity_decode( $l[1] ) );
		}
		$markup = self::markup(
			array(
				'brand'   => trim( $brand[1] ),
				'about'   => trim( $m['about'][1] ),
				'contact' => trim( $m['contact'][1] ),
				'form'    => trim( $m['form'][0] ),
				'copy'    => trim( $legal[1] ),
				'legal'   => trim( (string) preg_replace( '/\s*<i\b[^>]*>\s*\|\s*<\/i>\s*/', ' ', $legal[2] ) ),
			)
		);
		return array( $markup, $shortcuts );
	}

	/** Raz: przepisuje zapisaną w bazie kopię stopki na bloki; zostawia kopię zapasową starej treści. */
	public static function migrate(): void {
		if ( get_option( self::FLAG ) ) {
			return;
		}
		$posts = get_posts(
			array(
				'post_type'      => 'wp_template_part',
				'post_status'    => array( 'publish', 'draft' ),
				'name'           => 'footer',
				'posts_per_page' => 5,
				'no_found_rows'  => true,
				'tax_query'      => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => get_stylesheet() ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $posts as $post ) {
			$res = self::convert( (string) $post->post_content );
			if ( null === $res ) {
				continue;
			}
			update_option( self::BACKUP, $post->post_content, false );
			if ( array() !== $res[1] ) {
				FooterMenu::ensure( FooterMenu::content( $res[1] ) );
			}
			wp_update_post( array( 'ID' => $post->ID, 'post_content' => $res[0] ) );
		}
		update_option( self::FLAG, 1, false );
	}
}
