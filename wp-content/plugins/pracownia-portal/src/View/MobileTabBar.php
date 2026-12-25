<?php
/**
 * Menu mobilne (wariant C): dolny pasek nawigacji jak w aplikacji – Szkolenia, Kalendarz, Szukaj, Panel, Więcej –
 * oraz arkusze „Więcej” (karta panelu uczestnika, pozostałe strony, kontakt) i „Szukaj”.
 * Na stronie terminu przy przewijaniu w dół pasek nawigacji chowa się i zostaje sam pasek „Kup miejsce” (opcja 2).
 * Widoczny tylko na telefonie (CSS); na stronie zamówienia go nie ma, żeby nie odciągał od płatności.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class MobileTabBar {

	public const EMAIL = 'poczta@formaotwarta.org';

	public static function register(): void {
		add_action( 'wp_footer', array( self::class, 'render' ), 5 );
		add_filter( 'body_class', array( self::class, 'body_class' ) );
	}

	/** @param list<string> $classes @return list<string> */
	public static function body_class( array $classes ): array {
		if ( self::enabled() ) {
			$classes[] = 'psz-has-tabbar';
		}
		return $classes;
	}

	private static function enabled(): bool {
		return ! is_admin() && ! ( function_exists( 'is_checkout' ) && is_checkout() ) && ! is_embed();
	}

	private static function svg( string $paths ): string {
		return '<svg class="psz-tb-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
	}

	/** @return array<string,string> */
	private static function icons(): array {
		return array(
			'grid'   => '<rect x="4" y="4" width="7" height="7"/><rect x="13" y="4" width="7" height="7"/><rect x="4" y="13" width="7" height="7"/><rect x="13" y="13" width="7" height="7"/>',
			'cal'    => '<rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
			'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
			'menu'   => '<path d="M4 7h16M4 12h16M4 17h16"/>',
			'people' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.6 2.7-6 6-6s6 2.4 6 6M16 5.2a3 3 0 0 1 0 5.6M18 14.4c2 .7 3.4 2.6 3.4 5.6"/>',
			'doc'    => '<path d="M6 3h8l5 5v13H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/>',
			'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
			'mail'   => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="m3 7 9 6 9-6"/>',
			'x'      => '<path d="M6 6l12 12M18 6 6 18"/>',
		);
	}

	public static function render(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$i    = self::icons();
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$acc  = HeaderAccount::accountUrl();
		$accP = (string) wp_parse_url( $acc, PHP_URL_PATH );
		$on   = static fn( bool $b ): string => $b ? ' is-on" aria-current="page' : '';
		$user = is_user_logged_in() ? wp_get_current_user() : null;
		$name = null !== $user ? ( trim( (string) $user->first_name ) ?: (string) $user->display_name ) : '';

		$panelTab = null !== $user
			? '<span class="psz-tb-av" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>Mój panel'
			: self::svg( $i['user'] ) . 'Zaloguj';

		$h  = '<nav class="psz-tabbar" aria-label="Nawigacja na telefonie">';
		$h .= '<a class="psz-tb' . $on( 0 === strpos( $path, '/szkolenia' ) ) . '" href="' . esc_url( home_url( '/szkolenia/' ) ) . '">' . self::svg( $i['grid'] ) . 'Szkolenia</a>';
		$h .= '<a class="psz-tb' . $on( '/terminy/' === $path ) . '" href="' . esc_url( home_url( '/terminy/' ) ) . '">' . self::svg( $i['cal'] ) . 'Kalendarz</a>';
		$h .= '<button type="button" class="psz-tb" data-psz-sheet="psz-sheet-search" aria-expanded="false" aria-controls="psz-sheet-search">' . self::svg( $i['search'] ) . 'Szukaj</button>';
		$h .= '<a class="psz-tb' . $on( '' !== $accP && 0 === strpos( $path, $accP ) ) . '" href="' . esc_url( $acc ) . '">' . $panelTab . '</a>';
		$h .= '<button type="button" class="psz-tb" data-psz-sheet="psz-sheet-more" aria-expanded="false" aria-controls="psz-sheet-more">' . self::svg( $i['menu'] ) . 'Więcej</button>';
		$h .= '</nav>';

		// Arkusz „Szukaj”: wyszukiwarka katalogu.
		$h .= '<div class="psz-sheet" id="psz-sheet-search" role="dialog" aria-modal="true" aria-label="Szukaj szkolenia" hidden><div class="psz-sheet__grab" aria-hidden="true"></div>'
			. '<form class="psz-sheet__search" role="search" method="get" action="' . esc_url( home_url( '/szkolenia/' ) ) . '"><label class="psz-sr" for="psz-tb-q">Szukaj szkolenia</label>' . self::svg( $i['search'] )
			. '<input id="psz-tb-q" type="search" name="szukaj" placeholder="Szukaj szkolenia lub kursu" autocomplete="off"><button class="psz-btn psz-btn--red" type="submit">Szukaj</button></form></div>';

		// Arkusz „Więcej”: karta panelu uczestnika, pozostałe strony, kontakt.
		if ( null !== $user ) {
			$next = null;
			foreach ( AccountPanel::trainings( (int) $user->ID ) as $r ) {
				if ( ! $r['past'] ) {
					$next = $r;
					break;
				}
			}
			$sub  = null !== $next ? 'Najbliższe: ' . $next['title'] . ( '' !== $next['day'] && '∞' !== $next['day'] ? ' · ' . $next['day'] . ' ' . mb_strtolower( (string) $next['month_long'] ) : '' ) : 'Twoje szkolenia, zamówienia i dane';
			$card = '<a class="psz-sheet__acc" href="' . esc_url( $acc ) . '"><span class="psz-tb-av psz-tb-av--lg" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span><span><b>' . esc_html( AccountPanel::greeting() . ( '' !== $name ? ', ' . $name : '' ) ) . '</b><small>' . esc_html( $sub ) . '</small></span><span class="psz-sheet__acc-btn">Panel →</span></a>';
		} else {
			$card = '<a class="psz-sheet__acc" href="' . esc_url( $acc ) . '"><span class="psz-tb-av psz-tb-av--lg psz-tb-av--out" aria-hidden="true">' . self::svg( $i['user'] ) . '</span><span><b>Panel uczestnika</b><small>Twoje szkolenia, zamówienia i faktury</small></span><span class="psz-sheet__acc-btn">Zaloguj</span></a>';
		}
		$tiles = array(
			array( '/prowadzacy/', 'people', 'Prowadzący', 'kto prowadzi szkolenia' ),
			array( '/teksty/', 'doc', 'Teksty', 'artykuły i wywiady' ),
			array( '/faq/', 'help', 'FAQ', 'najczęstsze pytania' ),
			array( '/kontakt/', 'mail', 'Kontakt', 'napisz lub zadzwoń' ),
		);
		$h .= '<div class="psz-sheet" id="psz-sheet-more" role="dialog" aria-modal="true" aria-label="Więcej" hidden><div class="psz-sheet__grab" aria-hidden="true"></div>' . $card . '<div class="psz-sheet__grid">';
		foreach ( $tiles as $t ) {
			$h .= '<a href="' . esc_url( home_url( $t[0] ) ) . '"' . ( 0 === strpos( $path, $t[0] ) ? ' aria-current="page"' : '' ) . '>' . self::svg( $i[ $t[1] ] ) . '<b>' . esc_html( $t[2] ) . '</b><small>' . esc_html( $t[3] ) . '</small></a>';
		}
		$fb = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21z"/></svg>';
		$ig = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="17" height="17" rx="4.5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r=".9" fill="currentColor" stroke="none"/></svg>';
		$h .= '</div>';
		$extra = self::extra_links( array_merge( array( '/szkolenia/', '/terminy/', $accP ), array_column( $tiles, 0 ) ) );
		if ( array() !== $extra ) {
			$h .= '<ul class="psz-sheet__more">';
			foreach ( $extra as $l ) {
				$h .= '<li><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['label'] ) . ' <span aria-hidden="true">→</span></a></li>';
			}
			$h .= '</ul>';
		}
		$h .= '<div class="psz-sheet__row"><a href="mailto:' . esc_attr( self::EMAIL ) . '">' . esc_html( self::EMAIL ) . '</a><span class="psz-sheet__soc"><a href="' . esc_url( HeaderAccount::FACEBOOK ) . '" target="_blank" rel="noopener" aria-label="Facebook">' . $fb . '</a><a href="' . esc_url( HeaderAccount::INSTAGRAM ) . '" target="_blank" rel="noopener" aria-label="Instagram">' . $ig . '</a></span></div></div>';
		$h .= '<div class="psz-sheet-dim" hidden></div>';
		$h .= '<script>' . self::script() . '</script>';
		echo $h; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- zbudowane z esc_*()
	}

	/**
	 * Pozycje z menu głównego (Wygląd → Menu strony), których nie ma na pasku ani w kaflach „Więcej” –
	 * żeby zmiany w menu były widoczne także na telefonie.
	 *
	 * @param list<string> $known ścieżki już dostępne w menu mobilnym
	 * @return list<array{url:string,label:string}>
	 */
	public static function extra_links( array $known ): array {
		$id   = (int) get_option( \Pracownia\Portal\Admin\MainMenu::OPTION );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || 'wp_navigation' !== $post->post_type || 'publish' !== $post->post_status ) {
			return array();
		}
		$home  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$norm  = static function ( string $u ) use ( $home ): string {
			$p    = wp_parse_url( $u );
			$p    = is_array( $p ) ? $p : array();
			$host = strtolower( (string) ( $p['host'] ?? '' ) );
			$key  = '' !== $host && $host !== $home ? ( strtolower( (string) ( $p['scheme'] ?? 'https' ) ) . '://' . $host ) : '';
			$path = trim( (string) ( $p['path'] ?? '' ), '/' );
			$key .= '' === $path ? '/' : '/' . $path . '/';
			$key .= isset( $p['query'] ) && '' !== $p['query'] ? '?' . $p['query'] : '';
			$key .= isset( $p['fragment'] ) && '' !== $p['fragment'] ? '#' . $p['fragment'] : '';
			return $key;
		};
		$known = array_map( $norm, array_filter( $known ) );
		$out   = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$out, &$known, $norm ): void {
			foreach ( $blocks as $b ) {
				if ( in_array( $b['blockName'] ?? '', array( 'core/navigation-link', 'core/navigation-submenu' ), true ) ) {
					$url   = (string) ( $b['attrs']['url'] ?? '' );
					$label = trim( wp_strip_all_tags( (string) ( $b['attrs']['label'] ?? '' ) ) );
					if ( '' !== $url && '' !== $label && ! in_array( $norm( $url ), $known, true ) ) {
						$known[] = $norm( $url );
						$out[]   = array( 'url' => $url, 'label' => $label );
					}
				}
				if ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( (string) $post->post_content ) );
		return $out;
	}

	private static function script(): string {
		return <<<'JS'
(function(){var d=document,b=d.body,dim=d.querySelector('.psz-sheet-dim'),open=null;
function close(back){if(!open){return;}var s=d.getElementById(open);s.hidden=true;dim.hidden=true;b.classList.remove('psz-sheet-open');var t=d.querySelector('[data-psz-sheet="'+open+'"]');if(t){t.setAttribute('aria-expanded','false');t.classList.remove('is-on');if(back!==false){t.focus();}}open=null;}
function show(id){if(open===id){close();return;}close(false);var s=d.getElementById(id);if(!s){return;}s.hidden=false;dim.hidden=false;b.classList.add('psz-sheet-open');b.classList.remove('psz-tabbar-hidden');open=id;var t=d.querySelector('[data-psz-sheet="'+id+'"]');t.setAttribute('aria-expanded','true');t.classList.add('is-on');var f=s.querySelector('input,a');if(f){setTimeout(function(){f.focus();},60);}}
d.querySelectorAll('[data-psz-sheet]').forEach(function(t){t.addEventListener('click',function(){show(t.getAttribute('data-psz-sheet'));});});
dim.addEventListener('click',close);
/* Po obróceniu lub poszerzeniu ekranu ponad próg telefonu arkusz znika z widoku – zamykamy go, żeby nie trzymał fokusu. */
var mq=window.matchMedia('(max-width: 720px)'),mqf=function(){if(!mq.matches){close(false);}};if(mq.addEventListener){mq.addEventListener('change',mqf);}else if(mq.addListener){mq.addListener(mqf);}d.addEventListener('keydown',function(e){if(!open){return;}if(!d.getElementById(open).getClientRects().length){close(false);return;}if(e.key==='Escape'){close();return;}if(e.key!=='Tab'){return;}
/* Fokus zostaje w otwartym arkuszu (wraz z przyciskiem, który go otworzył – nim też można go zamknąć). */
var s=d.getElementById(open),t=d.querySelector('[data-psz-sheet="'+open+'"]'),f=[].slice.call(s.querySelectorAll('a[href],button,input,select,textarea'));f.push(t);var i=f.indexOf(d.activeElement);
e.preventDefault();var n=i<0?0:(i+(e.shiftKey?-1:1)+f.length)%f.length;f[n].focus();});
/* Opcja 2: na stronie z paskiem zakupu nawigacja chowa się przy przewijaniu w dół i wraca przy przewijaniu w górę. */
if(d.querySelector('.psz-buy-bar')){b.classList.add('psz-has-buybar');var y=window.scrollY;window.addEventListener('scroll',function(){var n=window.scrollY;if(Math.abs(n-y)<8&&n>=60){return;}if(!open){if(n>y&&n>120){b.classList.add('psz-tabbar-hidden');}else if(n<y||n<60){b.classList.remove('psz-tabbar-hidden');}}y=n;},{passive:true});}
})();
JS;
	}
}
