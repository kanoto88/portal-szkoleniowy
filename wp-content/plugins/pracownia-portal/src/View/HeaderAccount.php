<?php
/**
 * Nagłówek, wariant C (makieta Naglowek-Panel): ikonki Facebooka i Instagrama, kreska i okrągła ikona panelu
 * z podpisem („Panel / Zaloguj się”, po zalogowaniu inicjał i imię). Przycisk w nagłówku jest blokiem HTML
 * zapisanym w bazie, więc podmieniamy go przy renderowaniu. Na telefonie ikonki trafiają do rozwijanego menu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class HeaderAccount {

	public const FACEBOOK  = 'https://www.facebook.com/profile.php?id=61597782627542';
	public const INSTAGRAM = 'https://www.instagram.com/formaotwarta_org/';

	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'block' ), 20, 2 );
		add_action( 'init', array( self::class, 'account_slug' ), 40 );
		add_action( 'template_redirect', array( self::class, 'old_account_url' ), 1 );
	}

	public static function accountUrl(): string {
		$url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : '';
		return '' !== $url ? $url : home_url( '/konto/' );
	}

	/**
	 * Panel ma adres /konto/ (Punkt 3 §5, tabela adresów). Strona „Moje konto” WooCommerce dostaje raz slug
	 * „konto”; stary adres /moje-konto/ WordPress przekierowuje sam (zapamiętany poprzedni slug).
	 */
	public static function account_slug(): void {
		if ( get_option( 'psz_account_slug_v1' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		$id = (int) wc_get_page_id( 'myaccount' );
		if ( $id > 0 ) {
			$page  = get_post( $id );
			$taken = get_page_by_path( 'konto' );
			if ( $page instanceof \WP_Post && 'konto' !== $page->post_name && ! ( $taken instanceof \WP_Post && (int) $taken->ID !== $id ) && 0 === (int) $page->post_parent ) {
				wp_update_post( array( 'ID' => $id, 'post_name' => 'konto' ) );
			}
		}
		update_option( 'psz_account_slug_v1', 1, false );
	}

	/** Dawny adres /moje-konto/… (także z podstronami, np. lost-password) prowadzi do /konto/…. */
	public static function old_account_url(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( 'moje-konto' === $path || 0 === strpos( $path, 'moje-konto/' ) ) {
			wp_safe_redirect( home_url( '/konto/' . ltrim( substr( $path, strlen( 'moje-konto' ) ), '/' ) ), 301 );
			exit;
		}
	}

	/** @param array<string,mixed> $block */
	public static function block( string $html, array $block ): string {
		$name = (string) ( $block['blockName'] ?? '' );
		if ( false !== strpos( $html, 'psz-site-header__account' ) && 'core/navigation' !== $name ) {
			return (string) preg_replace( '#<a\b[^>]*psz-site-header__account[^>]*>.*?</a>#s', self::tools(), $html, 1 );
		}
		if ( 'core/navigation-link' === $name && false !== strpos( (string) ( $block['attrs']['className'] ?? '' ), 'psz-nav__account' ) ) {
			return (string) preg_replace( '#href="[^"]*"#', 'href="' . esc_url( self::accountUrl() ) . '"', $html, 1 );
		}
		if ( 'core/navigation' === $name && false !== strpos( (string) ( $block['attrs']['className'] ?? '' ), 'psz-nav' ) && false === strpos( $html, 'psz-nav__social' ) ) {
			$pos = strrpos( $html, '</ul>' );
			if ( false !== $pos ) {
				$li   = '<li class="wp-block-navigation-item psz-nav__social">' . self::social() . '</li>';
				$html = substr( $html, 0, $pos ) . $li . substr( $html, $pos );
			}
		}
		return $html;
	}

	public static function social(): string {
		$fb = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21h3.1z"/></svg>';
		$ig = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="17" height="17" rx="4.5"/><circle cx="12" cy="12" r="4"/></g><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor"/></svg>';
		return '<span class="psz-social"><a href="' . esc_url( self::FACEBOOK ) . '" target="_blank" rel="noopener" aria-label="Forma Otwarta na Facebooku">' . $fb . '</a>'
			. '<a href="' . esc_url( self::INSTAGRAM ) . '" target="_blank" rel="noopener" aria-label="Forma Otwarta na Instagramie">' . $ig . '</a></span>';
	}

	public static function tools(): string {
		$user = is_user_logged_in() ? wp_get_current_user() : null;
		if ( null !== $user ) {
			$name    = trim( (string) $user->first_name ) ?: (string) $user->display_name;
			$initial = mb_strtoupper( mb_substr( $name, 0, 1 ) );
			$account = '<a class="psz-account is-in" href="' . esc_url( self::accountUrl() ) . '"><span class="psz-account__av" aria-hidden="true">' . esc_html( $initial ) . '</span><span class="psz-account__txt">' . esc_html( $name ) . '<small>Mój panel</small></span></a>';
		} else {
			$icon    = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c1.2-3.6 4-5.4 7.5-5.4s6.3 1.8 7.5 5.4"/></g></svg>';
			$account = '<a class="psz-account" href="' . esc_url( self::accountUrl() ) . '"><span class="psz-account__av" aria-hidden="true">' . $icon . '</span><span class="psz-account__txt">Panel<small>Zaloguj się</small></span></a>';
		}
		// Na telefonie: lupa otwiera arkusz wyszukiwania z dolnego paska (MobileTabBar); bez paska (strona zamówienia) jej nie ma.
		$search = MobileTabBar::enabled()
			? '<button type="button" class="psz-hd-search" data-psz-sheet="psz-sheet-search" aria-expanded="false" aria-controls="psz-sheet-search" aria-label="Szukaj szkolenia"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></g></svg></button>'
			: '';
		return '<span class="psz-site-header__tools">' . self::social() . '<span class="psz-site-header__sep" aria-hidden="true"></span>' . $search . $account . '</span>';
	}
}
