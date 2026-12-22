<?php
/**
 * Narzędzia → Wysłane maile: dziennik wysyłki (bez treści) i przycisk maila testowego.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Admin;

use Pracownia\Portal\Mail\BrevoMailer;

final class MailLog {

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_psz_mail_test', array( self::class, 'test' ) );
	}

	public static function menu(): void {
		add_management_page( 'Wysłane maile', 'Wysłane maile', 'manage_woocommerce', 'psz-mail-log', array( self::class, 'page' ) );
	}

	public static function test(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'psz_mail_test' ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		$to = sanitize_email( (string) wp_unslash( $_POST['to'] ?? '' ) );
		$ok = is_email( $to ) && wp_mail( $to, 'Mail testowy – Forma Otwarta', "To jest mail testowy z formaotwarta.org.\nJeśli go widzisz w skrzynce odbiorczej (nie w spamie), wysyłka działa." );
		wp_safe_redirect( admin_url( 'tools.php?page=psz-mail-log&psz_test=' . ( $ok ? '1' : '0' ) ) );
		exit;
	}

	public static function page(): void {
		$log  = get_option( BrevoMailer::LOG_OPTION, array() );
		$log  = is_array( $log ) ? $log : array();
		$via  = array( 'brevo' => 'Brevo', 'brevo_blad' => 'Brevo – błąd', 'zapasowo' => 'serwer (zapasowo)', 'serwer' => 'serwer', 'błąd' => 'BŁĄD' );
		echo '<div class="wrap"><h1>Wysłane maile</h1>';
		if ( isset( $_GET['psz_test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '1' === $_GET['psz_test'] ? '<div class="notice notice-success"><p>Mail testowy wysłany.</p></div>' : '<div class="notice notice-error"><p>Nie udało się wysłać maila testowego.</p></div>'; // phpcs:ignore
		}
		echo '<p>' . ( '' !== BrevoMailer::apiKey() ? 'Wysyłka: <strong>Brevo</strong> (nadawca ' . esc_html( BrevoMailer::FROM_NAME . ' <' . BrevoMailer::FROM_EMAIL . '>' ) . '). Gdy Brevo nie odpowie, mail idzie przez serwer.' : 'Brak klucza Brevo: maile idą przez serwer.' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="psz_mail_test">';
		wp_nonce_field( 'psz_mail_test' );
		echo '<input type="email" name="to" required value="' . esc_attr( (string) wp_get_current_user()->user_email ) . '" class="regular-text"> <button class="button button-primary">Wyślij mail testowy</button></form>';
		echo '<table class="widefat striped" style="margin-top:16px"><thead><tr><th>Kiedy</th><th>Do</th><th>Temat</th><th>Droga</th><th>Uwagi</th></tr></thead><tbody>';
		if ( array() === $log ) {
			echo '<tr><td colspan="5">Brak wpisów.</td></tr>';
		}
		foreach ( $log as $row ) {
			echo '<tr><td>' . esc_html( wp_date( 'j.m.Y H:i', (int) $row['t'] ) ) . '</td><td>' . esc_html( (string) $row['to'] ) . '</td><td>' . esc_html( (string) $row['subject'] ) . '</td><td>' . esc_html( $via[ $row['via'] ] ?? (string) $row['via'] ) . '</td><td>' . esc_html( (string) $row['error'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
