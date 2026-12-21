<?php
/**
 * Wąski czarny pas nagłówka (makieta „Ujednolicenie C”) na stronach: Terminy (lista i kalendarz), FAQ, Kontakt.
 * Zamieniamy nagłówek H1 strony przy renderowaniu, bo szablony mogą mieć zapisaną w bazie kopię.
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Installments\Endpoint;

final class PageBand {

	private static bool $done = false;

	public static function register(): void {
		add_filter( 'render_block_core/heading', array( self::class, 'heading' ), 10, 2 );
		add_filter( 'render_block_core/post-title', array( self::class, 'heading' ), 10, 2 );
	}

	/** @param array<string,mixed> $block */
	public static function heading( string $html, array $block ): string {
		if ( self::$done || is_admin() || false === stripos( $html, '<h1' ) ) {
			return $html;
		}
		$cfg = self::config();
		if ( null === $cfg ) {
			return $html;
		}
		self::$done = true;
		$title      = trim( wp_strip_all_tags( $html ) );
		return self::band( $cfg['eyebrow'], '' !== $title ? $title : $cfg['title'], $cfg['lead'], $cfg['count'] );
	}

	/** @param array{0:string,1:string}|null $count liczba i podpis */
	public static function band( string $eyebrow, string $title, string $lead, ?array $count ): string {
		$h  = '<section class="psz-page-band"><div class="psz-page-band__in"><div class="psz-page-band__text">';
		$h .= '<p class="psz-page-band__eyebrow">' . esc_html( $eyebrow ) . '</p><h1 class="psz-page-band__title">' . esc_html( $title ) . '</h1>';
		$h .= '' !== $lead ? '<p class="psz-page-band__lead">' . esc_html( $lead ) . '</p>' : '';
		$h .= '</div>';
		if ( null !== $count ) {
			$h .= '<p class="psz-page-band__count"><span>' . esc_html( $count[0] ) . '</span>' . esc_html( $count[1] ) . '</p>';
		}
		return $h . '</div></section>';
	}

	/** @return array{eyebrow:string,title:string,lead:string,count:array{0:string,1:string}|null}|null */
	private static function config(): ?array {
		if ( is_post_type_archive( PostTypes::EVENT ) && ! Endpoint::isInstallmentView() ) {
			$n = count( EventQuery::upcoming( 500 ) );
			return array(
				'eyebrow' => 'Kalendarz',
				'title'   => 'Terminy',
				'lead'    => 'Najbliższe terminy szkoleń w kolejności chronologicznej.',
				'count'   => array( (string) $n, self::plural( $n, 'termin', 'terminy', 'terminów' ) ),
			);
		}
		if ( is_page( array( 'faq', 'kontakt' ) ) ) {
			$post = get_post();
			if ( is_page( 'faq' ) ) {
				$n = $post ? substr_count( (string) $post->post_content, '<details' ) : 0;
				return array( 'eyebrow' => 'Pomoc', 'title' => 'Najczęstsze pytania', 'lead' => 'Zapisy, płatności, raty, zaświadczenia i dostęp do kursów.', 'count' => $n > 0 ? array( (string) $n, self::plural( $n, 'pytanie', 'pytania', 'pytań' ) ) : null );
			}
			return array( 'eyebrow' => 'Kontakt', 'title' => 'Kontakt', 'lead' => 'Masz pytanie o szkolenie, zapisy lub płatności? Napisz albo zadzwoń.', 'count' => null );
		}
		return null;
	}

	private static function plural( int $n, string $one, string $few, string $many ): string {
		if ( 1 === $n ) {
			return $one;
		}
		return ( $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 12 || $n % 100 > 14 ) ) ? $few : $many;
	}
}
