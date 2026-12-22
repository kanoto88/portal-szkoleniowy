<?php
/**
 * Wysyłka wszystkich maili WordPressa i WooCommerce przez API Brevo (podpis DKIM domeny formaotwarta.org).
 *
 * Klucz: stała PSZ_BREVO_API_KEY w wp-config.php (wpisywana przez workflow wdrożenia z sekretu GitHuba).
 * Bez klucza albo przy błędzie Brevo mail idzie zwykłą drogą (serwer lh.pl, dozwolony w SPF), więc nie przepada.
 * Każda próba trafia do dziennika (bez treści maila), widocznego w Narzędzia → Wysłane maile.
 */

declare(strict_types=1);

namespace Pracownia\Portal\Mail;

final class BrevoMailer {

	public const ENDPOINT   = 'https://api.brevo.com/v3/smtp/email';
	public const LOG_OPTION = 'psz_mail_log';
	public const LOG_SIZE   = 300;
	public const CRON       = 'psz_mail_keepalive';
	public const FROM_EMAIL = 'poczta@formaotwarta.org';
	public const FROM_NAME  = 'Forma Otwarta';

	public static function register(): void {
		add_filter( 'pre_wp_mail', array( self::class, 'send' ), 10, 2 );
		add_filter( 'wp_mail_from', array( self::class, 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( self::class, 'from_name' ) );
		add_action( 'wp_mail_failed', array( self::class, 'log_fallback_failure' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::CRON, array( self::class, 'keepalive' ) );
	}

	public static function apiKey(): string {
		return defined( 'PSZ_BREVO_API_KEY' ) ? trim( (string) constant( 'PSZ_BREVO_API_KEY' ) ) : '';
	}

	public static function from_email( string $email ): string {
		return ( '' === $email || 0 === strpos( $email, 'wordpress@' ) ) ? self::FROM_EMAIL : $email;
	}

	public static function from_name( string $name ): string {
		return ( '' === $name || 'WordPress' === $name ) ? self::FROM_NAME : $name;
	}

	/**
	 * @param null|bool           $short
	 * @param array<string,mixed> $atts to, subject, message, headers, attachments
	 * @return null|bool null = wyślij zwykłą drogą
	 */
	public static function send( $short, array $atts ) {
		if ( null !== $short || '' === self::apiKey() ) {
			return $short;
		}
		$payload = self::payload( $atts );
		if ( null === $payload ) {
			return null;
		}
		$res = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'api-key' => self::apiKey(), 'content-type' => 'application/json', 'accept' => 'application/json' ),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$to   = implode( ', ', array_column( $payload['to'], 'email' ) );
		if ( $code >= 200 && $code < 300 ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			self::log( 'brevo', $to, (string) $payload['subject'], '', is_array( $body ) ? (string) ( $body['messageId'] ?? '' ) : '' );
			return true;
		}
		$err = is_wp_error( $res ) ? $res->get_error_message() : $code . ' ' . substr( (string) wp_remote_retrieve_body( $res ), 0, 300 );
		self::log( 'zapasowo', $to, (string) $payload['subject'], 'Brevo: ' . $err );
		return null;
	}

	/**
	 * @param array<string,mixed> $atts
	 * @return array<string,mixed>|null
	 */
	public static function payload( array $atts ): ?array {
		$to = self::addresses( $atts['to'] ?? array() );
		if ( array() === $to ) {
			return null;
		}
		$headers = $atts['headers'] ?? array();
		$headers = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$from    = array( 'email' => '', 'name' => '' );
		$cc      = array();
		$bcc     = array();
		$reply   = array();
		$html    = false;
		foreach ( $headers as $h ) {
			if ( false === strpos( (string) $h, ':' ) ) {
				continue;
			}
			list( $name, $value ) = array_map( 'trim', explode( ':', (string) $h, 2 ) );
			switch ( strtolower( $name ) ) {
				case 'from':
					$a    = self::addresses( $value );
					$from = $a[0] ?? $from;
					break;
				case 'cc':
					$cc = array_merge( $cc, self::addresses( $value ) );
					break;
				case 'bcc':
					$bcc = array_merge( $bcc, self::addresses( $value ) );
					break;
				case 'reply-to':
					$reply = self::addresses( $value );
					break;
				case 'content-type':
					$html = false !== stripos( $value, 'text/html' );
					break;
			}
		}
		$message = (string) ( $atts['message'] ?? '' );
		/** Te same filtry, co w wp_mail(): WooCommerce ustawia nimi HTML i nadawcę. */
		$html = 'text/html' === apply_filters( 'wp_mail_content_type', $html ? 'text/html' : 'text/plain' );
		// Nadawca zawsze z naszej domeny (inaczej DMARC odrzuci); inny adres idzie do Reply-To.
		$fromEmail = (string) apply_filters( 'wp_mail_from', '' !== $from['email'] ? $from['email'] : '' );
		$fromName  = (string) apply_filters( 'wp_mail_from_name', '' !== $from['name'] ? $from['name'] : '' );
		if ( ! str_ends_with( strtolower( $fromEmail ), '@formaotwarta.org' ) ) {
			if ( array() === $reply && is_email( $fromEmail ) ) {
				$reply = array( array( 'email' => $fromEmail, 'name' => $fromName ) );
			}
			$fromEmail = self::FROM_EMAIL;
		}
		$p = array(
			'sender'  => array( 'email' => $fromEmail, 'name' => '' !== $fromName ? $fromName : self::FROM_NAME ),
			'to'      => $to,
			'subject' => (string) ( $atts['subject'] ?? '' ),
		);
		$p[ $html ? 'htmlContent' : 'textContent' ] = '' !== $message ? $message : ' ';
		foreach ( array( 'cc' => $cc, 'bcc' => $bcc ) as $k => $list ) {
			if ( array() !== $list ) {
				$p[ $k ] = $list;
			}
		}
		if ( array() !== $reply ) {
			$p['replyTo'] = $reply[0];
		}
		$files = $atts['attachments'] ?? array();
		$files = is_array( $files ) ? $files : explode( "\n", (string) $files );
		foreach ( array_filter( $files ) as $file ) {
			if ( ! is_readable( (string) $file ) ) {
				return null;
			}
			$p['attachment'][] = array( 'name' => basename( (string) $file ), 'content' => base64_encode( (string) file_get_contents( (string) $file ) ) ); // phpcs:ignore
		}
		return $p;
	}

	/**
	 * @param string|array<int,string> $raw
	 * @return array<int,array{email:string,name?:string}>
	 */
	public static function addresses( $raw ): array {
		$list = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$out  = array();
		foreach ( $list as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			if ( preg_match( '/^(.*)<([^>]+)>$/', $item, $m ) ) {
				$email = trim( $m[2] );
				$name  = trim( trim( $m[1] ), '"\' ' );
			} else {
				$email = $item;
				$name  = '';
			}
			if ( ! is_email( $email ) ) {
				continue;
			}
			$out[] = '' !== $name ? array( 'email' => $email, 'name' => $name ) : array( 'email' => $email );
		}
		return $out;
	}

	public static function log( string $via, string $to, string $subject, string $error = '', string $id = '' ): void {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array( 't' => time(), 'via' => $via, 'to' => $to, 'subject' => mb_substr( $subject, 0, 160 ), 'error' => $error, 'id' => $id ) );
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	public static function log_fallback_failure( \WP_Error $error ): void {
		$data = (array) $error->get_error_data();
		self::log( 'błąd', implode( ', ', (array) ( $data['to'] ?? array() ) ), (string) ( $data['subject'] ?? '' ), $error->get_error_message() );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON );
		}
	}

	/** Cotygodniowy mail kontrolny: podtrzymuje klucz Brevo (wygasa po 90 dniach bezczynności) i sprawdza wysyłkę. */
	public static function keepalive(): void {
		if ( '' !== self::apiKey() ) {
			wp_mail( self::FROM_EMAIL, 'Test wysyłki maili – Forma Otwarta', "Cotygodniowy mail kontrolny: wysyłka przez Brevo działa.\nDziennik: " . admin_url( 'tools.php?page=psz-mail-log' ) );
		}
	}
}
