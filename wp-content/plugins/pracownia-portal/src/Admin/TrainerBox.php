<?php
/**
 * Dodatkowe pola prowadzącego do strony profilu: etykiety „w skrócie” i publikacje.
 * Wprowadzenie pod nazwiskiem to zajawka wpisu (excerpt), biogram to treść wpisu.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Content\Fields;
use Pracownia\Portal\Content\PostTypes;

final class TrainerBox {

	public static function register(): void {
		add_action( 'add_meta_boxes_' . PostTypes::TRAINER, array( self::class, 'add' ) );
		add_action( 'save_post_' . PostTypes::TRAINER, array( self::class, 'save' ), 10, 1 );
	}

	public static function add(): void {
		add_meta_box( 'psz_trainer_box', 'Strona prowadzącego', array( self::class, 'render' ), PostTypes::TRAINER, 'normal', 'high' );
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'psz_trainer_box_' . $post->ID, 'psz_trainer_nonce' );
		$tags  = (string) get_post_meta( $post->ID, Fields::PREFIX . 'tags', true );
		$books = (string) get_post_meta( $post->ID, Fields::PREFIX . 'publications', true );
		echo '<p class="description">Krótkie wprowadzenie pod nazwiskiem wpisz w polu „Zajawka” (Wypis), biogram w treści wpisu.</p>';
		echo '<p><label for="psz-trainer-tags"><strong>Etykiety</strong></label><br><textarea id="psz-trainer-tags" class="large-text" rows="3" name="psz_trainer[tags]">' . esc_textarea( $tags ) . '</textarea><span class="description">Jedna w wierszu, np. „dr hab., prof. IFiS PAN”.</span></p>';
		echo '<p><label for="psz-trainer-books"><strong>Publikacje</strong></label><br><textarea id="psz-trainer-books" class="large-text" rows="5" name="psz_trainer[publications]">' . esc_textarea( $books ) . '</textarea><span class="description">Jedna w wierszu: <code>rok | tytuł | miejsce</code>, np. <code>2024 | Papierowy nos literatury | Kraków</code>.</span></p>';
	}

	public static function save( int $postId ): void {
		if ( ! isset( $_POST['psz_trainer_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['psz_trainer_nonce'] ) ), 'psz_trainer_box_' . $postId ) ) {
			return;
		}
		if ( wp_is_post_autosave( $postId ) || wp_is_post_revision( $postId ) || ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}
		$in = isset( $_POST['psz_trainer'] ) && is_array( $_POST['psz_trainer'] ) ? wp_unslash( $_POST['psz_trainer'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( array( 'tags', 'publications' ) as $key ) {
			$value = sanitize_textarea_field( (string) ( $in[ $key ] ?? '' ) );
			if ( '' === trim( $value ) ) {
				delete_post_meta( $postId, Fields::PREFIX . $key );
			} else {
				update_post_meta( $postId, Fields::PREFIX . $key, $value );
			}
		}
	}
}
