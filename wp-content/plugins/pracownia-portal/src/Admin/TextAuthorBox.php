<?php
/**
 * Metabox „Autor i szkolenie” przy tekstach (wpisach): prowadzący z listy albo autor spoza listy, opis autora,
 * szkolenie powiązane pokazywane na końcu tekstu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\View\Texts;

final class TextAuthorBox {

	public static function register(): void {
		add_action( 'add_meta_boxes_post', array( self::class, 'add' ) );
		add_action( 'save_post_post', array( self::class, 'save' ), 10, 2 );
	}

	public static function add(): void {
		add_meta_box( 'psz-text-author', 'Autor i szkolenie powiązane', array( self::class, 'render' ), 'post', 'side', 'high' );
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'psz_text_author', 'psz_text_author_nonce' );
		$trainer  = (int) get_post_meta( $post->ID, Texts::META_TRAINER, true );
		$training = (int) get_post_meta( $post->ID, Texts::META_TRAINING, true );
		$opt      = static function ( string $type, int $selected, string $empty ): string {
			$h = '<option value="0">' . esc_html( $empty ) . '</option>';
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
				$h .= '<option value="' . (int) $p->ID . '"' . selected( $selected, (int) $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
			}
			return $h;
		};
		echo '<p><label for="psz-text-trainer"><b>Prowadzący</b></label><br><select id="psz-text-trainer" name="psz_text_trainer" style="width:100%">' . $opt( PostTypes::TRAINER, $trainer, '— autor spoza listy —' ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><label for="psz-text-name"><b>Autor spoza listy</b></label><br><input id="psz-text-name" name="psz_text_author_name" type="text" style="width:100%" value="' . esc_attr( (string) get_post_meta( $post->ID, Texts::META_NAME, true ) ) . '" placeholder="Imię i nazwisko"><br><small>Używane, gdy nie wybrano prowadzącego.</small></p>';
		echo '<p><label for="psz-text-role"><b>Opis autora</b></label><br><input id="psz-text-role" name="psz_text_author_role" type="text" style="width:100%" value="' . esc_attr( (string) get_post_meta( $post->ID, Texts::META_ROLE, true ) ) . '" placeholder="np. psychoterapeutka"></p>';
		echo '<p><label for="psz-text-training"><b>Szkolenie powiązane</b></label><br><select id="psz-text-training" name="psz_text_training" style="width:100%">' . $opt( PostTypes::TRAINING, $training, '— brak —' ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function save( int $postId, \WP_Post $post ): void {
		if ( ! isset( $_POST['psz_text_author_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['psz_text_author_nonce'] ) ), 'psz_text_author' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}
		$trainer  = absint( $_POST['psz_text_trainer'] ?? 0 );
		$training = absint( $_POST['psz_text_training'] ?? 0 );
		self::set( $postId, Texts::META_TRAINER, $trainer > 0 && PostTypes::TRAINER === get_post_type( $trainer ) ? (string) $trainer : '' );
		self::set( $postId, Texts::META_TRAINING, $training > 0 && PostTypes::TRAINING === get_post_type( $training ) ? (string) $training : '' );
		self::set( $postId, Texts::META_NAME, sanitize_text_field( wp_unslash( (string) ( $_POST['psz_text_author_name'] ?? '' ) ) ) );
		self::set( $postId, Texts::META_ROLE, sanitize_text_field( wp_unslash( (string) ( $_POST['psz_text_author_role'] ?? '' ) ) ) );
	}

	private static function set( int $id, string $key, string $value ): void {
		'' === $value ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, $value );
	}
}
