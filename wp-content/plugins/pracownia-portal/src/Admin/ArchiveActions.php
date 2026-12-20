<?php
/**
 * Archiwizacja w panelu. Wpisy z historią (produkt, zapisy, terminy…) nie mogą trafić do kosza
 * (LifecycleGuard), więc zamiast ogólnego błędu WordPressa dajemy akcję „Archiwizuj” i czytelny komunikat.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\LifecycleGuard;
use Pracownia\Portal\Content\PostTypes;

final class ArchiveActions {

	/** Archiwalny termin pozostaje publicznie dostępny informacyjnie (LifecycleGuard::show_archived_event), więc też można go archiwizować. */
	private const TYPES = array( PostTypes::TRAINING, PostTypes::EVENT, PostTypes::TRAINER, PostTypes::LOCATION );

	public static function register(): void {
		foreach ( self::TYPES as $type ) {
			add_filter( 'bulk_actions-edit-' . $type, array( self::class, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( self::class, 'handle_bulk' ), 10, 3 );
		}
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'load-edit.php', array( self::class, 'intercept_trash' ) );
		add_action( 'admin_action_psz_archive', array( self::class, 'archive_one' ) );
		add_action( 'admin_action_psz_restore', array( self::class, 'restore_one' ) );
		add_action( 'admin_action_psz_delete_forever', array( self::class, 'delete_one' ) );
		add_action( 'admin_footer-edit.php', array( self::class, 'confirm_bulk_delete' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/** @param array<string,string> $actions @return array<string,string> */
	public static function bulk_actions( array $actions ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post_status'] ) && LifecycleGuard::ARCHIVED === $_GET['post_status'] ) {
			// Widok archiwum: tylko przywracanie i trwałe usuwanie.
			unset( $actions['edit'], $actions['trash'] );
			$actions['psz_restore']        = 'Przywróć (opublikuj)';
			$actions['psz_delete_forever'] = 'Usuń trwale (tylko bez historii)';
			return $actions;
		}
		$actions['psz_archive'] = 'Archiwizuj';
		return $actions;
	}

	/** @param list<int|string> $ids */
	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		if ( 'psz_delete_forever' === $action ) {
			$ok = 0;
			$skipped = 0;
			foreach ( $ids as $id ) {
				if ( self::delete_forever( (int) $id ) ) {
					++$ok;
				} else {
					++$skipped;
				}
			}
			return add_query_arg( array( 'psz_deleted' => $ok, 'psz_kept' => $skipped ), $redirect );
		}
		if ( 'psz_restore' === $action ) {
			$pub   = 0;
			$draft = 0;
			foreach ( $ids as $id ) {
				$status = self::restore( (int) $id );
				$pub   += 'publish' === $status ? 1 : 0;
				$draft += 'draft' === $status ? 1 : 0;
			}
			return add_query_arg( array( 'psz_restored' => $pub, 'psz_restored_draft' => $draft ), $redirect );
		}
		if ( 'psz_archive' !== $action ) {
			return $redirect;
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$n += self::archive( (int) $id ) ? 1 : 0;
		}
		return add_query_arg( 'psz_archived', $n, $redirect );
	}

	private static function archive( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, self::TYPES, true ) || ! current_user_can( 'edit_post', $id ) || LifecycleGuard::ARCHIVED === $post->post_status ) {
			return false;
		}
		return 0 !== (int) wp_update_post( array( 'ID' => $id, 'post_status' => LifecycleGuard::ARCHIVED ) );
	}

	private static function delete_forever( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, self::TYPES, true ) || ! current_user_can( 'delete_post', $id ) ) {
			return false;
		}
		return LifecycleGuard::deletePermanently( $id );
	}

	public static function delete_one(): void {
		if ( ! self::single_request() ) {
			return; // akcja masowa z listy wpisów: obsługuje ją handle_bulk
		}
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'psz_delete_forever_' . $id );
		$ok   = self::delete_forever( $id );
		$back = wp_get_referer() ?: admin_url( 'edit.php' );
		wp_safe_redirect( add_query_arg( array( 'psz_deleted' => $ok ? 1 : 0, 'psz_kept' => $ok ? 0 : 1 ), remove_query_arg( array( 'psz_archived', 'psz_protected', 'psz_restored', 'psz_deleted', 'psz_kept' ), $back ) ) );
		exit;
	}

	/** Potwierdzenie przed masowym „Usuń trwale”. */
	public static function confirm_bulk_delete(): void {
		echo '<script>(function(){var f=document.getElementById("posts-filter");if(!f){return;}f.addEventListener("submit",function(e){var a=f.querySelector("[name=action]"),b=f.querySelector("[name=action2]");var v=(a&&a.value!=="-1")?a.value:(b?b.value:"");if(v==="psz_delete_forever"&&!confirm("Usunąć trwale zaznaczone wpisy bez historii? Tego nie da się cofnąć.")){e.preventDefault();}});})();</script>';
	}

	/**
	 * Przywrócony wpis wraca do opublikowanych. Walidacja publikacji (ContentGuard) cofa niepoprawny wpis
	 * do szkicu; bez prawa publikacji wpis wraca jako szkic.
	 *
	 * @return string 'publish', 'draft' albo '' (nic nie zrobiono)
	 */
	private static function restore( int $id ): string {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, self::TYPES, true ) || ! current_user_can( 'edit_post', $id ) || LifecycleGuard::ARCHIVED !== $post->post_status ) {
			return '';
		}
		$type   = get_post_type_object( $post->post_type );
		$target = $type && current_user_can( $type->cap->publish_posts ) ? 'publish' : 'draft';
		if ( 0 === (int) wp_update_post( array( 'ID' => $id, 'post_status' => $target ) ) ) {
			return '';
		}
		clean_post_cache( $id );
		return 'publish' === get_post_status( $id ) ? 'publish' : 'draft';
	}

	public static function restore_one(): void {
		if ( ! self::single_request() ) {
			return; // akcja masowa z listy wpisów: obsługuje ją handle_bulk
		}
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'psz_restore_' . $id );
		$status = self::restore( $id );
		$back   = wp_get_referer() ?: admin_url( 'edit.php' );
		wp_safe_redirect( add_query_arg( array( 'psz_restored' => 'publish' === $status ? 1 : 0, 'psz_restored_draft' => 'draft' === $status ? 1 : 0 ), remove_query_arg( array( 'psz_archived', 'psz_protected', 'psz_restored', 'psz_restored_draft' ), $back ) ) );
		exit;
	}

	/** @param array<string,string> $actions @return array<string,string> */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( in_array( $post->post_type, self::TYPES, true ) && LifecycleGuard::ARCHIVED === $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$url                    = wp_nonce_url( admin_url( 'post.php?action=psz_restore&post=' . $post->ID ), 'psz_restore_' . $post->ID );
			$actions['psz_restore'] = '<a href="' . esc_url( $url ) . '">Przywróć</a>';
			$blocker = LifecycleGuard::deleteBlocker( $post );
			if ( '' === $blocker && current_user_can( 'delete_post', $post->ID ) ) {
				$url                           = wp_nonce_url( admin_url( 'post.php?action=psz_delete_forever&post=' . $post->ID ), 'psz_delete_forever_' . $post->ID );
				$actions['psz_delete_forever'] = '<a href="' . esc_url( $url ) . '" style="color:#b32d2e" onclick="return confirm(\'Usunąć trwale „' . esc_js( $post->post_title ) . '”? Tego nie da się cofnąć.\');">Usuń trwale</a>';
			} else {
				$actions['psz_history'] = '<span style="color:#646970" title="' . esc_attr( 'Nie można usunąć: ' . $blocker ) . '">Ma historię</span>';
			}
		}
		if ( ! in_array( $post->post_type, self::TYPES, true ) || ! LifecycleGuard::isProtected( $post ) ) {
			return $actions;
		}
		unset( $actions['trash'] ); // i tak by się nie udało: wpis ma powiązania
		if ( LifecycleGuard::ARCHIVED !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$url                    = wp_nonce_url( admin_url( 'post.php?action=psz_archive&post=' . $post->ID ), 'psz_archive_' . $post->ID );
			$actions['psz_archive'] = '<a href="' . esc_url( $url ) . '">Archiwizuj</a>';
		}
		return $actions;
	}

	/** Zbiorcze „Przenieś do kosza” z wpisem chronionym kończy się komunikatem zamiast błędem WordPressa. */
	public static function intercept_trash(): void {
		global $typenow;
		if ( ! in_array( (string) $typenow, self::TYPES, true ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '-1';
		if ( '-1' === $action ) {
			$action = isset( $_REQUEST['action2'] ) && is_scalar( $_REQUEST['action2'] ) ? (string) $_REQUEST['action2'] : '-1';
		}
		$ids = isset( $_REQUEST['post'] ) && is_array( $_REQUEST['post'] ) ? array_map( 'intval', $_REQUEST['post'] ) : array();
		// phpcs:enable
		if ( 'trash' !== $action || array() === $ids ) {
			return;
		}
		$blocked = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post && LifecycleGuard::isProtected( $post ) ) {
				++$blocked;
			}
		}
		if ( 0 === $blocked ) {
			return;
		}
		$back = wp_get_referer() ?: admin_url( 'edit.php?post_type=' . $typenow );
		$back = remove_query_arg( array( 'action', 'action2', 'post', '_wpnonce', '_wp_http_referer', 'psz_archived', 'psz_protected', 'trashed', 'untrashed', 'deleted' ), $back );
		wp_safe_redirect( add_query_arg( 'psz_protected', $blocked, $back ) );
		exit;
	}

	public static function archive_one(): void {
		if ( ! self::single_request() ) {
			return; // akcja masowa z listy wpisów: obsługuje ją handle_bulk
		}
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'psz_archive_' . $id );
		$ok   = self::archive( $id );
		$back = wp_get_referer() ?: admin_url( 'edit.php' );
		wp_safe_redirect( add_query_arg( 'psz_archived', $ok ? 1 : 0, remove_query_arg( array( 'psz_archived', 'psz_protected' ), $back ) ) );
		exit;
	}

	/**
	 * WordPress woła admin_action_{akcja} także przy akcji masowej o tej samej nazwie na liście wpisów (edit.php).
	 * Pojedynczy link prowadzi do post.php z jednym identyfikatorem; tylko wtedy sprawdzamy jego nonce.
	 */
	private static function single_request(): bool {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'post.php' === $pagenow && isset( $_GET['post'] ) && is_scalar( $_GET['post'] );
	}

	public static function notices(): void {
		global $pagenow;
		if ( 'edit.php' !== $pagenow ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['psz_archived'] ) && (int) $_GET['psz_archived'] > 0 ) {
			echo '<div class="notice notice-success is-dismissible"><p>Zarchiwizowano: ' . (int) $_GET['psz_archived'] . '. Archiwalne wpisy znikają z witryny, a historia zostaje.</p></div>';
		}
		if ( isset( $_GET['psz_restored'] ) && (int) $_GET['psz_restored'] > 0 ) {
			echo '<div class="notice notice-success is-dismissible"><p>Przywrócono i opublikowano: ' . (int) $_GET['psz_restored'] . '.</p></div>';
		}
		if ( isset( $_GET['psz_restored_draft'] ) && (int) $_GET['psz_restored_draft'] > 0 ) {
			echo '<div class="notice notice-warning is-dismissible"><p>Przywrócono jako szkic: ' . (int) $_GET['psz_restored_draft'] . '. Te wpisy wymagają poprawek przed publikacją (np. brak sesji lub ceny) — otwórz je, żeby zobaczyć co poprawić.</p></div>';
		}
		if ( isset( $_GET['psz_deleted'] ) && (int) $_GET['psz_deleted'] > 0 ) {
			echo '<div class="notice notice-success is-dismissible"><p>Usunięto trwale: ' . (int) $_GET['psz_deleted'] . '.</p></div>';
		}
		if ( isset( $_GET['psz_kept'] ) && (int) $_GET['psz_kept'] > 0 ) {
			echo '<div class="notice notice-warning is-dismissible"><p>Nie usunięto: ' . (int) $_GET['psz_kept'] . ' — wpisy mają historię (zapisy, raty, zamówienia lub terminy) albo nie są zarchiwizowane. Zostają w archiwum.</p></div>';
		}
		if ( isset( $_GET['psz_protected'] ) && (int) $_GET['psz_protected'] > 0 ) {
			echo '<div class="notice notice-warning is-dismissible"><p>Nie przeniesiono do kosza: ' . (int) $_GET['psz_protected'] . ' zaznaczonych wpisów ma powiązania (produkt, zapisy lub terminy). Wybierz akcję „Archiwizuj” — ukryje je na stronie i zachowa historię.</p></div>';
		}
		// phpcs:enable
	}
}
