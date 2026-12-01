<?php
/**
 * Punkt końcowy wniosku ratalnego (Punkt 2 §16.2): osobny formularz wtyczki, nie bramka płatności ani checkout.
 * Adresy: `/raty/{id-terminu}/` (formularz) i `/raty/{id-planu}/potwierdzenie/?k=…` (wynik). Wysłanie idzie
 * przez `admin-post.php`, a pola po błędzie wracają przez krótkotrwały transient (bez danych w adresie).
 */

declare(strict_types=1);

namespace Pracownia\Portal\Installments;

use DateTimeImmutable;
use DateTimeZone;
use Pracownia\Portal\Content\PostTypes;
use Pracownia\Portal\Domain\InstallmentRequestValidator;
use Pracownia\Portal\View\EventData;
use Pracownia\Portal\View\InstallmentViews;

final class Endpoint {

	public const ACTION        = 'psz_installment_request';
	public const DRAFT_COOKIE  = 'psz_ir_draft';
	private const DRAFT_TTL    = 600;

	public static function register(): void {
		add_filter( 'query_vars', static function ( array $vars ): array {
			$vars[] = 'psz_raty';
			return $vars;
		} );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'template_redirect', array( self::class, 'headers' ) );
		add_filter( 'wp_robots', static function ( array $robots ): array {
			return self::isInstallmentView() ? array_merge( $robots, array( 'noindex' => true, 'nofollow' => true ) ) : $robots;
		} );
	}

	public static function isInstallmentView(): bool {
		return in_array( get_query_var( 'psz_view' ), array( 'installments', 'installment_result' ), true );
	}

	public static function headers(): void {
		if ( self::isInstallmentView() ) {
			nocache_headers();
		}
	}

	public static function formUrl( int $eventId ): string {
		return home_url( '/raty/' . $eventId . '/' );
	}

	public static function resultUrl( int $planId ): string {
		return add_query_arg( 'k', PaymentPlanService::accessKey( $planId ), home_url( '/raty/' . $planId . '/potwierdzenie/' ) );
	}

	/** Treść strony: formularz albo wynik, wg zmiennej zapytania `psz_view`. */
	public static function render(): string {
		$id = (int) get_query_var( 'psz_raty' );
		if ( 'installment_result' === get_query_var( 'psz_view' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$k = isset( $_GET['k'] ) && is_scalar( $_GET['k'] ) ? (string) $_GET['k'] : '';
			$plan = $id > 0 && hash_equals( PaymentPlanService::accessKey( $id ), $k ) ? PaymentPlanService::load( $id ) : null;
			if ( null === $plan ) {
				return InstallmentViews::unavailable( 'Nie znaleziono tego wniosku. Sprawdź adres z wiadomości e-mail.' );
			}
			$e = EventData::load( (int) $plan['event_id'] );
			return InstallmentViews::result( $plan, null === $e ? '' : (string) $e['title'] );
		}

		$e = $id > 0 ? EventData::load( $id ) : null;
		if ( null === $e || null !== PaymentPlanService::closedReason( $e, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) ) ) {
			return InstallmentViews::unavailable( 'Raty nie są dostępne dla tego terminu: wniosek nie jest możliwy albo przyjmowanie wniosków się zakończyło.' );
		}
		$values = array();
		$errors = array();
		$status = '';
		$saved = self::takeDraft( isset( $_COOKIE[ self::DRAFT_COOKIE ] ) && is_scalar( $_COOKIE[ self::DRAFT_COOKIE ] ) ? (string) $_COOKIE[ self::DRAFT_COOKIE ] : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( null !== $saved ) {
			$values = (array) $saved['values'];
			$errors = (array) $saved['errors'];
			$status = (string) $saved['status'];
		}
		return InstallmentViews::form( $e, admin_url( 'admin-post.php' ), self::newKey(), RequestGuard::token(), $values, $errors, $status );
	}

	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$in      = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$eventId = (int) ( $in['event_id'] ?? 0 );
		// phpcs:enable
		$back = static function ( string $status, array $values = array(), array $errors = array() ) use ( $eventId ): void {
			// Wartości wracają do formularza tylko tej przeglądarce (cookie) i tylko raz; w adresie nie ma danych.
			unset( $values['website'], $values['form_token'], $values['_psz_nonce'], $values['schedule_digest'] );
			$token = self::saveDraft( array( 'values' => $values, 'errors' => $errors, 'status' => $status ) );
			setcookie( self::DRAFT_COOKIE, $token, array( 'expires' => time() + self::DRAFT_TTL, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			wp_safe_redirect( self::formUrl( $eventId ) );
			exit;
		};

		$nonce = isset( $in['_psz_nonce'] ) ? sanitize_text_field( (string) $in['_psz_nonce'] ) : '';
		if ( $eventId < 1 || ! wp_verify_nonce( $nonce, 'psz_installment_request_' . $eventId ) || ! RequestGuard::honeypotClean( $in ) || ! RequestGuard::tokenOk( (string) ( $in['form_token'] ?? '' ) ) ) {
			$back( 'bot', is_array( $in ) ? $in : array() );
		}

		$v     = InstallmentRequestValidator::validate( $in );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( RequestGuard::limited( $ip, $v['clean']['email'], $v['clean']['payer_email'] ) ) {
			$back( 'rate_limited', $in, array() );
		}
		if ( array() !== $v['errors'] ) {
			$back( '', $in, $v['errors'] );
		}
		RequestGuard::hit( $ip, $v['clean']['email'], $v['clean']['payer_email'] );

		$res = PaymentPlanService::submit( $eventId, (string) ( $in['request_key'] ?? '' ), $v['clean'], (string) ( $in['schedule_digest'] ?? '' ) );
		if ( in_array( $res['status'], array( PaymentPlanService::CREATED, PaymentPlanService::REPLAY ), true ) && null !== $res['plan_id'] ) {
			if ( PaymentPlanService::CREATED === $res['status'] ) {
				$e = EventData::load( $eventId );
				PlanMailer::sendRequestMails( (int) $res['plan_id'], null === $e ? '' : (string) $e['title'], self::resultUrl( (int) $res['plan_id'] ) );
			}
			wp_safe_redirect( self::resultUrl( (int) $res['plan_id'] ) );
			exit;
		}
		$back( $res['status'], $in, $res['errors'] );
	}

	/** Zapisuje szkic po błędzie i zwraca losowy token przypięty do przeglądarki (cookie). @param array<string,mixed> $draft */
	public static function saveDraft( array $draft ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'psz_ir_form_' . hash( 'sha256', $token ), $draft, self::DRAFT_TTL );
		return $token;
	}

	/** Jednorazowy odczyt szkicu: po odczycie znika. @return array<string,mixed>|null */
	public static function takeDraft( string $token ): ?array {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$key   = 'psz_ir_form_' . hash( 'sha256', $token );
		$draft = get_transient( $key );
		delete_transient( $key );
		return is_array( $draft ) ? $draft : null;
	}

	private static function newKey(): string {
		return bin2hex( random_bytes( 12 ) );
	}
}
