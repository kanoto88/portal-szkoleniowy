<?php
/**
 * Osobna zakładka „Kursy” w panelu: kursy samodzielne (delivery_model = self_paced) to te same wpisy
 * co szkolenia, ale mają własne menu, listę i przycisk dodawania. Lista „Szkolenia” pokazuje tylko
 * pozostałe wpisy, więc kursy nie mieszają się z terminowymi szkoleniami.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;

final class CoursesMenu {

	public const PARAM = 'psz_model';
	public const VALUE = 'self_paced';
	public const SLUG  = 'psz-courses';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_list' ) );
		add_filter( 'parent_file', array( self::class, 'parent_file' ) );
		add_filter( 'submenu_file', array( self::class, 'submenu_file' ) );
		add_filter( 'views_edit-' . PostTypes::TRAINING, array( self::class, 'views' ) );
		add_action( 'admin_footer', array( self::class, 'headings' ) );
		add_action( 'admin_head', array( self::class, 'force_highlight' ) );
		add_action( 'admin_footer', array( self::class, 'highlight_script' ) );
	}

	/**
	 * Ostateczne zabezpieczenie: gdy rdzeń mimo filtrów podświetli „Szkolenia”, przenosimy klasy „bieżący” na „Kursy”.
	 */
	public static function highlight_script(): void {
		global $pagenow;
		if ( ! in_array( $pagenow, array( 'edit.php', 'post-new.php', 'post.php' ), true ) || PostTypes::TRAINING !== self::request_type() || ! self::is_courses_request() ) {
			return;
		}
		echo '<script>(function(){var d=document,k=d.getElementById("toplevel_page_' . esc_js( self::SLUG ) . '"),s=d.getElementById("menu-posts-' . esc_js( PostTypes::TRAINING ) . '");if(!k||!s){return;}'
			. 'var cur=["wp-has-current-submenu","wp-menu-open"];'
			. 'function sw(li,on){var els=[li,li.querySelector(":scope>a")];els.forEach(function(e){if(!e){return;}cur.forEach(function(c){e.classList.toggle(c,on);});e.classList.toggle("wp-not-current-submenu",!on);});}'
			. 'sw(s,false);sw(k,true);})();</script>';
	}

	/**
	 * edit.php i post.php ustawiają $parent_file po filtrze, więc samo parent_file bywa nadpisane.
	 * Menu rysowane jest po admin_head, więc tu ustawiamy zmienne globalne ostatecznie.
	 */
	public static function force_highlight(): void {
		global $pagenow, $parent_file, $submenu_file;
		if ( ! in_array( $pagenow, array( 'edit.php', 'post-new.php', 'post.php' ), true ) || PostTypes::TRAINING !== self::request_type() || ! self::is_courses_request() ) {
			return;
		}
		$parent_file  = self::SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu_file = 'post-new.php' === $pagenow ? self::new_url() : self::SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public static function list_url(): string {
		return 'edit.php?post_type=' . PostTypes::TRAINING . '&' . self::PARAM . '=' . self::VALUE;
	}

	public static function new_url(): string {
		return 'post-new.php?post_type=' . PostTypes::TRAINING . '&' . self::PARAM . '=' . self::VALUE;
	}

	public static function menu(): void {
		$cap = 'edit_posts';
		// Zwykły slug (nie adres z zapytaniem), by WordPress poprawnie podświetlał pozycję menu; kliknięcie przekierowuje na listę.
		add_menu_page( 'Kursy', 'Kursy', $cap, self::SLUG, '__return_null', 'dashicons-video-alt3', 26 );
		add_submenu_page( self::SLUG, 'Wszystkie kursy', 'Wszystkie kursy', $cap, self::SLUG );
		add_submenu_page( self::SLUG, 'Dodaj kurs', 'Dodaj kurs', $cap, self::new_url() );
		add_action(
			'load-toplevel_page_' . self::SLUG,
			static function (): void {
				wp_safe_redirect( admin_url( self::list_url() ) );
				exit;
			}
		);
	}

	/** Typ wpisu z żądania — filtr parent_file działa, zanim WordPress ustawi $typenow i $post. */
	private static function request_type(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post_type'] ) && is_scalar( $_GET['post_type'] ) ) {
			return (string) $_GET['post_type'];
		}
		if ( isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) {
			return (string) get_post_type( (int) $_GET['post'] );
		}
		// phpcs:enable
		return '';
	}

	/** Czy bieżące żądanie dotyczy kursów (lista, nowy wpis albo edycja kursu). */
	public static function is_courses_request(): bool {
		global $pagenow;
		if ( self::VALUE === ( isset( $_GET[ self::PARAM ] ) && is_scalar( $_GET[ self::PARAM ] ) ? (string) $_GET[ self::PARAM ] : '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( 'post.php' === $pagenow && isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$id = (int) $_GET['post']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return PostTypes::TRAINING === get_post_type( $id ) && self::VALUE === get_post_meta( $id, Fields::PREFIX . 'delivery_model', true );
		}
		return false;
	}

	/** @return array<string|int,mixed> Warunek meta: tylko kursy samodzielne albo wszystko poza nimi. */
	private static function model_clause( bool $courses ): array {
		$key = Fields::PREFIX . 'delivery_model';
		return $courses
			? array( 'key' => $key, 'value' => self::VALUE ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			: array(
				'relation' => 'OR',
				array( 'key' => $key, 'compare' => 'NOT EXISTS' ),
				array( 'key' => $key, 'value' => self::VALUE, 'compare' => '!=' ),
			);
	}

	/** Liczba wpisów danej zakładki (kursy albo szkolenia) w widoku `$view` listy. */
	public static function count_for( string $view, bool $courses ): int {
		$args = array(
			'post_type'              => PostTypes::TRAINING,
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( self::model_clause( $courses ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);
		if ( 'mine' === $view ) {
			$args['post_status'] = array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) );
			$args['author']      = get_current_user_id();
		} elseif ( 'all' === $view ) {
			$args['post_status'] = array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) );
		} else {
			$args['post_status'] = $view;
		}
		return (int) ( new \WP_Query( $args ) )->found_posts;
	}

	/** Lista „Kursy” pokazuje tylko kursy samodzielne, lista „Szkolenia” — wszystko poza nimi. */
	public static function filter_list( \WP_Query $query ): void {
		global $pagenow;
		if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow || PostTypes::TRAINING !== $query->get( 'post_type' ) ) {
			return;
		}
		$only = self::VALUE === ( isset( $_GET[ self::PARAM ] ) && is_scalar( $_GET[ self::PARAM ] ) ? (string) $_GET[ self::PARAM ] : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$meta = $query->get( 'meta_query' );
		$meta = is_array( $meta ) ? $meta : array();
		$meta[] = self::model_clause( $only );
		$query->set( 'meta_query', $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	public static function parent_file( string $parent ): string {
		global $pagenow;
		if ( in_array( $pagenow, array( 'edit.php', 'post-new.php', 'post.php' ), true ) && PostTypes::TRAINING === self::request_type() && self::is_courses_request() ) {
			return self::SLUG;
		}
		return $parent;
	}

	/** @param string|null $submenu */
	public static function submenu_file( $submenu ) {
		global $pagenow;
		if ( PostTypes::TRAINING === self::request_type() && self::is_courses_request() ) {
			return 'post-new.php' === $pagenow ? self::new_url() : self::SLUG;
		}
		return $submenu;
	}

	/**
	 * Liczniki w widokach (Wszystkie/Opublikowane…) liczymy osobno dla kursów i szkoleń;
	 * na liście kursów odnośniki zachowują filtr kursów.
	 *
	 * @param array<string,string> $views
	 * @return array<string,string>
	 */
	public static function views( array $views ): array {
		$courses = self::VALUE === ( isset( $_GET[ self::PARAM ] ) && is_scalar( $_GET[ self::PARAM ] ) ? (string) $_GET[ self::PARAM ] : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( $views as $k => $html ) {
			// Własne liczniki: WordPress liczy kursy i szkolenia razem, a zakładki są rozdzielone.
			$html = (string) preg_replace( '#\s*<span class="count">.*?</span>#', '', $html );
			if ( 'trash' !== (string) $k ) {
				$html = (string) preg_replace( '#</a>#', ' <span class="count">(' . self::count_for( (string) $k, $courses ) . ')</span></a>', $html, 1 );
			}
			// Każdy odnośnik dostaje jawnie typ wpisu (i filtr kursów), by „Zarchiwizowane” nie wracało do zwykłych wpisów.
			$html        = (string) preg_replace_callback(
				'#href=(["\'])([^"\']*)\1#',
				static function ( array $m ) use ( $courses ): string {
					$url  = html_entity_decode( $m[2] );
					$args = array();
					wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
					$args['post_type'] = PostTypes::TRAINING;
					if ( $courses ) {
						$args[ self::PARAM ] = self::VALUE;
					}
					return 'href=' . $m[1] . esc_url( add_query_arg( $args, 'edit.php' ) ) . $m[1];
				},
				$html
			);
			$views[ $k ] = $html;
		}
		return $views;
	}

	/** Nagłówek i przycisk dodawania pokazują „kurs”, gdy jesteśmy w zakładce Kursy. */
	public static function headings(): void {
		global $pagenow, $typenow;
		if ( PostTypes::TRAINING !== (string) $typenow || ! in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) || ! self::is_courses_request() ) {
			return;
		}
		$list = 'edit.php' === $pagenow;
		echo '<script>(function(){var h=document.querySelector(".wrap .wp-heading-inline");if(h){h.textContent=' . wp_json_encode( $list ? 'Kursy' : 'Dodaj kurs' ) . ';}';
		if ( $list ) {
			echo 'var a=document.querySelector(".wrap .page-title-action");if(a){a.textContent="Dodaj kurs";a.setAttribute("href",' . wp_json_encode( admin_url( self::new_url() ) ) . ');}';
		}
		echo '})();</script>';
	}
}
