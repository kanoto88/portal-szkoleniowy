<?php
/**
 * Strona „Teksty” (wpisy WordPressa): lista w wariancie B (najnowszy tekst w czarnym pasie, tematy, siatka kart)
 * i pojedynczy tekst w wariancie A (pas z tytułem, autor, kolumna tekstu z inicjałem, szkolenie powiązane).
 * Autorem może być prowadzący (link do jego strony) albo osoba spoza listy (imię i opis wpisane ręcznie).
 */

declare(strict_types=1);

namespace Pracownia\Portal\View;

final class Texts {

	public const META_TRAINER  = '_psz_text_trainer';
	public const META_NAME     = '_psz_text_author_name';
	public const META_ROLE     = '_psz_text_author_role';
	public const META_TRAINING = '_psz_text_training';

	public static function register(): void {
		register_block_type( 'pracownia/texts', array( 'render_callback' => array( self::class, 'render_list' ) ) );
		register_block_type( 'pracownia/text', array( 'render_callback' => array( self::class, 'render_single' ) ) );
	}

	/** @return array{name:string,role:string,url:string,photo:string} */
	public static function author( int $postId ): array {
		$trainer = (int) get_post_meta( $postId, self::META_TRAINER, true );
		$t       = $trainer > 0 ? TrainerData::load( $trainer ) : null;
		if ( null !== $t ) {
			$role = trim( (string) get_post_meta( $postId, self::META_ROLE, true ) );
			return array( 'name' => (string) $t['name'], 'role' => '' !== $role ? $role : (string) ( $t['roles'][0] ?? 'prowadzący' ), 'url' => (string) $t['url'], 'photo' => (string) $t['photo'] );
		}
		$name = trim( (string) get_post_meta( $postId, self::META_NAME, true ) );
		if ( '' !== $name ) {
			return array( 'name' => $name, 'role' => trim( (string) get_post_meta( $postId, self::META_ROLE, true ) ), 'url' => '', 'photo' => '' );
		}
		$post = get_post( $postId );
		return array( 'name' => $post ? (string) get_the_author_meta( 'display_name', (int) $post->post_author ) : '', 'role' => '', 'url' => '', 'photo' => '' );
	}

	public static function minutes( int $postId ): int {
		$words = (int) preg_match_all( '/[\p{L}\p{N}]+/u', wp_strip_all_tags( (string) get_post_field( 'post_content', $postId ) ) );
		return max( 1, (int) round( $words / 200 ) );
	}

	public static function topic( int $postId ): string {
		$cats = get_the_category( $postId );
		foreach ( $cats as $c ) {
			if ( 'uncategorized' !== $c->slug && 1 !== (int) $c->term_id ) {
				return (string) $c->name;
			}
		}
		return '';
	}

	private static function meta( int $id ): string {
		$a = self::author( $id );
		return implode( ' · ', array_filter( array( $a['name'], get_the_date( 'j F Y', $id ), self::minutes( $id ) . ' min' ) ) );
	}

	private static function frame( string $photo, string $class = '' ): string {
		return '<span class="psz-photo-frame ' . $class . '">' . ( '' !== $photo ? '<img src="' . esc_url( $photo ) . '" alt="" loading="lazy">' : '<span class="psz-text-card__nophoto" aria-hidden="true"></span>' ) . '</span>';
	}

	public static function render_list(): string {
		global $wp_query;
		$posts = $wp_query instanceof \WP_Query ? $wp_query->posts : array();
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$cat   = is_category() ? get_queried_object() : null;
		$h     = '';
		$first = null;
		if ( 1 === $paged && array() !== $posts && null === $cat ) {
			$first = array_shift( $posts );
		}
		if ( null !== $first ) {
			$id = (int) $first->ID;
			$h .= '<section class="psz-texts-band"><div class="psz-texts-band__in"><a class="psz-texts-band__photo" href="' . esc_url( (string) get_permalink( $id ) ) . '">' . self::frame( (string) get_the_post_thumbnail_url( $id, 'large' ) ) . '</a>'
				. '<div class="psz-texts-band__text"><p class="psz-texts-band__eyebrow">Teksty · najnowszy</p><h1 class="psz-texts-band__title"><a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h1>'
				. ( '' !== trim( (string) get_the_excerpt( $id ) ) ? '<p class="psz-texts-band__lead">' . esc_html( wp_trim_words( (string) get_the_excerpt( $id ), 32, '…' ) ) . '</p>' : '' )
				. '<p class="psz-texts-band__meta">' . esc_html( self::meta( $id ) ) . '</p><a class="psz-btn psz-btn--red" href="' . esc_url( (string) get_permalink( $id ) ) . '">Czytaj tekst →</a></div></div></section>';
		} else {
			$title = $cat instanceof \WP_Term ? (string) $cat->name : 'Teksty';
			$h    .= PageBand::band( 'Teksty', $title, $cat instanceof \WP_Term ? trim( wp_strip_all_tags( (string) $cat->description ) ) : '', null );
		}
		$h .= '<div class="psz-texts">' . self::topics( $cat instanceof \WP_Term ? (int) $cat->term_id : 0 );
		if ( array() === $posts && null === $first ) {
			$h .= '<p class="psz-empty">Nie ma jeszcze tekstów.</p>';
		} elseif ( array() !== $posts ) {
			$h .= '<ul class="psz-text-grid">';
			foreach ( $posts as $p ) {
				$id    = (int) $p->ID;
				$topic = self::topic( $id );
				$h    .= '<li class="psz-text-card"><a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . self::frame( (string) get_the_post_thumbnail_url( $id, 'medium_large' ), 'psz-text-card__frame' )
					. ( '' !== $topic ? '<span class="psz-text-card__topic">' . esc_html( $topic ) . '</span>' : '' )
					. '<span class="psz-text-card__title">' . esc_html( get_the_title( $id ) ) . '</span><span class="psz-text-card__meta">' . esc_html( self::meta( $id ) ) . '</span></a></li>';
			}
			$h .= '</ul>';
		}
		$links = paginate_links( array( 'type' => 'list', 'prev_text' => '← Nowsze', 'next_text' => 'Starsze →', 'total' => (int) ( $wp_query->max_num_pages ?? 1 ) ) );
		return $h . ( is_string( $links ) ? '<nav class="psz-texts__pages" aria-label="Strony">' . $links . '</nav>' : '' ) . '</div>';
	}

	private static function topics( int $current ): string {
		$cats = get_categories( array( 'hide_empty' => true, 'exclude' => array( 1 ) ) );
		if ( array() === $cats ) {
			return '';
		}
		$blog = (int) get_option( 'page_for_posts' );
		$all  = $blog > 0 ? (string) get_permalink( $blog ) : home_url( '/' );
		$h    = '<nav class="psz-texts__topics" aria-label="Tematy"><a href="' . esc_url( $all ) . '"' . ( 0 === $current ? ' aria-current="page"' : '' ) . '>Wszystkie</a>';
		foreach ( $cats as $c ) {
			$h .= '<a href="' . esc_url( (string) get_category_link( $c ) ) . '"' . ( (int) $c->term_id === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $c->name ) . '</a>';
		}
		return $h . '</nav>';
	}

	public static function render_single(): string {
		$id = (int) get_the_ID();
		if ( $id <= 0 || 'post' !== get_post_type( $id ) ) {
			return '';
		}
		$topic = self::topic( $id );
		$a     = self::author( $id );
		$h     = PageBand::band( 'Teksty' . ( '' !== $topic ? ' · ' . $topic : '' ), get_the_title( $id ), '', null );
		$name  = '' !== $a['url'] ? '<a href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['name'] ) . '</a>' : esc_html( $a['name'] );
		$photo = '' !== $a['photo'] ? '<img class="psz-text__avatar" src="' . esc_url( $a['photo'] ) . '" alt="">' : '<span class="psz-text__avatar psz-text__avatar--empty" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $a['name'], 0, 1 ) ) ) . '</span>';
		$h    .= '<article class="psz-text"><p class="psz-text__byline">' . $photo . '<span><b>' . $name . '</b>' . ( '' !== $a['role'] ? ' · ' . esc_html( $a['role'] ) : '' ) . '<br>' . esc_html( get_the_date( 'j F Y', $id ) . ' · ' . self::minutes( $id ) . ' min czytania' ) . '</span></p>';
		$thumb = (string) get_the_post_thumbnail_url( $id, 'large' );
		if ( '' !== $thumb ) {
			$h .= '<figure class="psz-text__photo">' . self::frame( $thumb ) . '</figure>';
		}
		$content = apply_filters( 'the_content', (string) get_post_field( 'post_content', $id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$h      .= '<div class="psz-text__body">' . $content . '</div>' . self::related( $id );
		$blog    = (int) get_option( 'page_for_posts' );
		$h      .= '<p class="psz-text__foot"><a href="' . esc_url( $blog > 0 ? (string) get_permalink( $blog ) : home_url( '/' ) ) . '">← Wszystkie teksty</a>' . self::share( (string) get_permalink( $id ), get_the_title( $id ) ) . '</p></article>';
		return $h;
	}

	/**
	 * Udostępnianie: Facebook (okno udostępniania), Instagram (nie ma linku do udostępniania z przeglądarki:
	 * na telefonie systemowe „Udostępnij”, gdzie jest Instagram; na komputerze kopiujemy link) i „Kopiuj link”.
	 */
	public static function share( string $url, string $title ): string {
		$fb   = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21h3.1z"/></svg>';
		$ig   = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="17" height="17" rx="4.5"/><circle cx="12" cy="12" r="4"/></g><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor"/></svg>';
		$link = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></g></svg>';
		$data = ' data-url="' . esc_attr( $url ) . '" data-title="' . esc_attr( $title ) . '"';
		$js   = '<script>(function(){document.querySelectorAll("[data-psz-share]").forEach(function(b){b.addEventListener("click",function(){var u=b.dataset.url,t=b.dataset.title,msg=b.parentNode.querySelector(".psz-share__msg");function copied(x){if(msg){msg.textContent=x;setTimeout(function(){msg.textContent="";},4000);}}if(b.dataset.pszShare==="ig"&&navigator.share){navigator.share({title:t,url:u}).catch(function(){});return;}if(navigator.clipboard){navigator.clipboard.writeText(u).then(function(){copied(b.dataset.pszShare==="ig"?"Skopiowano link – wklej go na Instagramie.":"Skopiowano link.");});}else{window.prompt("Skopiuj link:",u);}});});})();</script>';
		return '<span class="psz-share"><span class="psz-share__label">Udostępnij:</span>'
			. '<a class="psz-share__btn" href="' . esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ) ) . '" target="_blank" rel="noopener" aria-label="Udostępnij na Facebooku">' . $fb . '</a>'
			. '<button type="button" class="psz-share__btn" data-psz-share="ig"' . $data . ' aria-label="Udostępnij na Instagramie">' . $ig . '</button>'
			. '<button type="button" class="psz-share__btn" data-psz-share="copy"' . $data . ' aria-label="Kopiuj link">' . $link . '</button>'
			. '<span class="psz-share__msg" role="status" aria-live="polite"></span></span>' . $js;
	}

	private static function related( int $postId ): string {
		$tid = (int) get_post_meta( $postId, self::META_TRAINING, true );
		$t   = $tid > 0 && 'publish' === get_post_status( $tid ) ? TrainingData::load( $tid ) : null;
		if ( null === $t ) {
			return '';
		}
		$next = is_array( $t['next_event'] ?? null ) ? $t['next_event'] : null;
		$meta = $t['is_course'] ? trim( 'Kurs online · ' . wp_strip_all_tags( (string) $t['price_html'] ), ' ·' ) : ( null !== $next ? implode( ' · ', array_filter( array( (string) $next['range'], $next['is_online'] ? 'Online' : (string) ( $next['location']['city'] ?? '' ) ) ) ) : 'Nowe terminy wkrótce' );
		$url  = null !== $next ? (string) $next['url'] : (string) $t['url'];
		return '<aside class="psz-text__related"><div><p class="psz-text__related-eyebrow">Szkolenie powiązane</p><a class="psz-text__related-title" href="' . esc_url( (string) $t['url'] ) . '">' . esc_html( (string) $t['title'] ) . '</a><p class="psz-text__related-meta">' . esc_html( $meta ) . '</p></div>'
			. '<a class="psz-btn psz-btn--red" href="' . esc_url( $url ) . '">' . ( null !== $next ? 'Zobacz termin →' : ( $t['is_course'] ? 'Zobacz kurs →' : 'Zobacz szkolenie →' ) ) . '</a></aside>';
	}
}
