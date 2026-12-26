<?php
/**
 * Link „Wróć” nad zamówieniem: prowadzi do terminu (albo kursu) z koszyka zamiast do koszyka.
 * Szablon ma stały link do /koszyk/; podmieniamy go przy renderowaniu, bo zapisana w bazie kopia szablonu przykrywa plik.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\ProductService;

final class ShopBackLink {

	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'filter' ), 10, 2 );
		add_filter( 'render_block_core/heading', array( self::class, 'home_heading' ) );
		add_filter( 'render_block', array( self::class, 'footer_contact' ), 10, 1 );
	}

	/** @param array<string,mixed> $block */
	public static function filter( string $html, array $block ): string {
		// Link jest zwykłym HTML wewnątrz grupy szablonu (nie osobnym blokiem), więc szukamy samego akapitu.
		if ( false === strpos( $html, 'psz-shop-back' ) ) {
			return $html;
		}
		list( $url, $label ) = self::target();
		return (string) preg_replace_callback(
			'/(<p\b[^>]*class="[^"]*psz-shop-back[^"]*"[^>]*>\s*)<a\b[^>]*>.*?<\/a>/s',
			static fn( array $m ): string => $m[1] . '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>',
			$html
		);
	}

	public const HOME_SLOGAN = 'Szkolenia, które <em>zostają</em> w praktyce';
	public const HOME_SUB    = 'Szkolenia na żywo i online · dla psychologów, nauczycieli i wszystkich zainteresowanych rozwojem';

	/**
	 * H1 strony głównej: hasło i dopisek pod nim – także gdy szablon ma zapisaną w bazie kopię ze starym podpisem
	 * („Pracownia Rozwoju: …” albo „Forma Otwarta: szkolenia na żywo i online”).
	 */
	public static function home_heading( string $html ): string {
		if ( ! preg_match( '#<h1\b[^>]*psz-sr-only[^>]*>\s*(?:Pracownia Rozwoju|Forma Otwarta): szkolenia na żywo i online\s*</h1>#u', $html, $m ) ) {
			return $html;
		}
		$open = (string) preg_replace( '#>.*$#s', '>', $m[0] );
		return str_replace( $m[0], $open . self::HOME_SLOGAN . '</h1><p class="psz-home-sub">' . esc_html( self::HOME_SUB ) . '</p>', $html );
	}

	/**
	 * Stopka: przed telefonem, e-mailem i adresem małe ikony; telefon i e-mail jako linki.
	 * Wiersze rozdziela <br> w akapicie (treść jest edytowana w szablonie, więc zmieniamy ją przy renderowaniu).
	 */
	public static function footer_contact( string $html ): string {
		if ( false === strpos( $html, 'psz-site-footer__contact' ) || false !== strpos( $html, 'psz-contact-line' ) ) {
			return $html;
		}
		// Akapit bywa zwykłym HTML w grupie szablonu, więc szukamy go w całym wyjściu bloku.
		return (string) preg_replace_callback( '/(<p\b[^>]*class="[^"]*psz-site-footer__contact[^"]*"[^>]*>)(.*?)(<\/p>)/s', array( self::class, 'contact_lines' ), $html );
	}

	/** @param array<int,string> $m */
	private static function contact_lines( array $m ): string {
		$icons = array(
			'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
			'mail'  => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3 7 9 6 9-6"/>',
			'pin'   => '<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>',
		);
		$out = array();
		$pin = false;
		foreach ( preg_split( '/<br\s*\/?>/i', $m[2] ) as $line ) {
			$text = trim( $line );
			if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
				continue;
			}
			$plain = trim( wp_strip_all_tags( $text ) );
			if ( false !== strpos( $plain, '@' ) && 1 === preg_match( '/^\S+@\S+$/', $plain ) ) {
				$kind = 'mail';
				$text = false === strpos( $text, '<a' ) ? '<a href="mailto:' . esc_attr( $plain ) . '">' . esc_html( $plain ) . '</a>' : $text;
			} elseif ( 1 === preg_match( '/^\+?[\d\s\-()]{7,}$/', $plain ) ) {
				$kind = 'phone';
				$text = false === strpos( $text, '<a' ) ? '<a href="tel:' . esc_attr( (string) preg_replace( '/[^\d+]/', '', $plain ) ) . '">' . esc_html( $plain ) . '</a>' : $text;
			} else {
				$kind = 'pin';
				// Adres w kilku wierszach: ikona tylko przy pierwszym, kolejne wiersze wyrównane bez ikony.
				if ( $pin ) {
					$out[] = '<span class="psz-contact-line psz-contact-line--cont"><span class="psz-contact-line__icon" aria-hidden="true"></span><span>' . $text . '</span></span>';
					continue;
				}
				$pin = true;
			}
			$out[] = '<span class="psz-contact-line"><svg class="psz-contact-line__icon" aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $icons[ $kind ] . '</svg><span>' . $text . '</span></span>';
		}
		return array() === $out ? $m[0] : $m[1] . implode( '', $out ) . $m[3];
	}

	/** @return array{0:string,1:string} adres i tekst linku */
	public static function target(): array {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$product = (int) ( $item['product_id'] ?? 0 );
				$event   = (int) get_post_meta( $product, ProductService::EVENT_LINK, true );
				if ( $event > 0 && 'publish' === get_post_status( $event ) ) {
					return array( (string) get_permalink( $event ), '← Wróć do terminu' );
				}
				$training = (int) get_post_meta( $product, ProductService::TRAINING_LINK, true );
				if ( $training > 0 && 'publish' === get_post_status( $training ) ) {
					return array( (string) get_permalink( $training ), '← Wróć do kursu' );
				}
			}
		}
		return array( home_url( '/szkolenia/' ), '← Wróć do szkoleń' );
	}
}
