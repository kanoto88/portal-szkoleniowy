<?php
/**
 * Szablony maili WooCommerce z wtyczki (wariant C): wspólny nagłówek i stopka dla wszystkich maili sklepu,
 * własna treść maila „zamówienie przyjęte – czeka na wpłatę” i „płatność przyjęta”.
 * Filtr ma pierwszeństwo przed kopiami w motywie, bo zapisane w bazie ustawienia motywu tu nie sięgają.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Mail;

final class OrderEmails {

	public const TEMPLATES = array(
		'emails/email-header.php',
		'emails/email-footer.php',
		'emails/customer-on-hold-order.php',
		'emails/customer-processing-order.php',
		'emails/customer-completed-order.php',
		'emails/customer-cancelled-order.php',
		'emails/admin-new-order.php',
		'emails/admin-cancelled-order.php',
		'emails/email-addresses.php',
	);

	public static function register(): void {
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate' ), 20, 2 );
		add_filter( 'woocommerce_email_subject_customer_on_hold_order', array( self::class, 'subject_on_hold' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_customer_processing_order', array( self::class, 'subject_processing' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_customer_completed_order', array( self::class, 'subject_completed' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_customer_cancelled_order', array( self::class, 'subject_cancelled' ), 10, 2 );
		add_filter( 'woocommerce_email_subject_cancelled_order', array( self::class, 'subject_cancelled_admin' ), 10, 2 );
		add_action( 'woocommerce_email', array( self::class, 'no_mobile_promo' ) );
		// Rezygnacja po realizacji: WooCommerce wysyła maile o anulowaniu tylko z „wstrzymane” i „w trakcie realizacji”.
		add_filter( 'woocommerce_email_actions', array( self::class, 'email_actions' ) );
		add_action( 'woocommerce_email', array( self::class, 'cancel_after_completed' ) );
	}

	/** Bez reklamy aplikacji mobilnej WooCommerce w stopce maili dla sklepu. */
	public static function no_mobile_promo( $mailer ): void {
		// Callback rejestruje każda klasa maila (np. WC_Email_New_Order), nie WC_Emails.
		if ( is_object( $mailer ) && method_exists( $mailer, 'get_emails' ) ) {
			foreach ( (array) $mailer->get_emails() as $email ) {
				remove_action( 'woocommerce_email_footer', array( $email, 'mobile_messaging' ), 9 );
			}
		}
	}

	public static function dir(): string {
		return dirname( __DIR__, 2 ) . '/templates/';
	}

	public static function locate( string $template, string $name ): string {
		if ( in_array( $name, self::TEMPLATES, true ) && is_readable( self::dir() . $name ) ) {
			return self::dir() . $name;
		}
		return $template;
	}

	/** Temat jak w makiecie; własny temat ustawiony w WooCommerce (inny niż domyślny) ma pierwszeństwo. */
	public static function subject_on_hold( string $subject, $order ): string {
		if ( ! $order instanceof \WC_Order || self::customized( 'customer_on_hold_order' ) ) {
			return $subject;
		}
		return 'Zamówienie nr ' . $order->get_order_number() . ' przyjęte – dane do przelewu';
	}

	public static function subject_processing( string $subject, $order ): string {
		if ( ! $order instanceof \WC_Order || self::customized( 'customer_processing_order' ) ) {
			return $subject;
		}
		$t = OrderMailView::item( $order );
		return 'Płatność przyjęta – zamówienie nr ' . $order->get_order_number() . ( null !== $t ? ': ' . $t['title'] : '' );
	}

	public static function subject_completed( string $subject, $order ): string {
		if ( ! $order instanceof \WC_Order || self::customized( 'customer_completed_order' ) ) {
			return $subject;
		}
		$t = OrderMailView::item( $order );
		return 'Zamówienie nr ' . $order->get_order_number() . ' zrealizowane' . ( null !== $t ? ': ' . $t['title'] : '' );
	}

	public static function subject_cancelled( string $subject, $order ): string {
		if ( ! $order instanceof \WC_Order || self::customized( 'customer_cancelled_order' ) ) {
			return $subject;
		}
		return 'Zamówienie nr ' . $order->get_order_number() . ' anulowane';
	}

	public static function subject_cancelled_admin( string $subject, $order ): string {
		if ( ! $order instanceof \WC_Order || self::customized( 'cancelled_order' ) ) {
			return $subject;
		}
		return 'Anulowane zamówienie nr ' . $order->get_order_number() . ' (' . $order->get_formatted_billing_full_name() . ')';
	}

	/** @param array<int,string> $actions */
	public static function email_actions( array $actions ): array {
		$actions[] = 'woocommerce_order_status_completed_to_cancelled';
		return array_values( array_unique( $actions ) );
	}

	public static function cancel_after_completed( $mailer ): void {
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'get_emails' ) ) {
			return;
		}
		$emails = (array) $mailer->get_emails();
		foreach ( array( 'WC_Email_Cancelled_Order', 'WC_Email_Customer_Cancelled_Order' ) as $class ) {
			if ( isset( $emails[ $class ] ) && is_object( $emails[ $class ] ) && ! has_action( 'woocommerce_order_status_completed_to_cancelled_notification', array( $emails[ $class ], 'trigger' ) ) ) {
				add_action( 'woocommerce_order_status_completed_to_cancelled_notification', array( $emails[ $class ], 'trigger' ), 10, 2 );
			}
		}
	}

	private static function customized( string $id ): bool {
		$settings = get_option( 'woocommerce_' . $id . '_settings', array() );
		return is_array( $settings ) && '' !== trim( (string) ( $settings['subject'] ?? '' ) );
	}
}
