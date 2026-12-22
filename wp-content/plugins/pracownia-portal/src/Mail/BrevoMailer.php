<?php
/**
 * Wysyłka wszystkich maili WordPressa i WooCommerce przez API Brevo (podpis DKIM domeny formaotwarta.org).
 *
 * Klucz: stała PSZ_BREVO_API_KEY albo plik psz-brevo-key.php w katalogu WordPressa (zapisywany przez workflow
 * wdrożenia z sekretu GitHuba, bez umieszczania klucza w argumentach procesów).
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
	public const DOMAIN     = '@formaotwarta.org';
	public const KEY_FILE   = 'psz-brevo-key.php';

	/** Zewnętrzny adres From ostatniej wiadomości (zamieniony na nasz; trafia do Reply-To). */
	private static string $external = '';
	private static ?string $key = null;

	public static function register(): void {
		add_filter( 'pre_wp_mail', array( self::class, 'send' ), 10, 2 );
		add_filter( 'wp_mail', array( self::class, 'reset' ), 1 );
		// Na końcu, po filtrach WooCommerce: nadawca zawsze z naszej domeny (DMARC), także w drodze zapasowej.
		add_filter( 'wp_mail_from', array( self::class, 'from_email' ), 999 );
		add_filter( 'wp_mail_from_name', array( self::class, 'from_name' ), 999 );
		add_action( 'phpmailer_init', array( self::class, 'fallback_reply_to' ), 999 );
		add_action( 'wp_mail_succeeded', array( self::class, 'log_server_success' ) );
		add_action( 'wp_mail_failed', array( self::class, 'log_fallback_failure' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::CRON, array( self::class, 'keepalive' ) );
	}

	public static function apiKey(): string {
		if ( null === self::$key ) {
			$key = defined( 'PSZ_BREVO_API_KEY' ) ? (string) constant( 'PSZ_BREVO_API_KEY' ) : '';
			$file = ABSPATH . self::KEY_FILE;
			if ( '' === $key && is_readable( $file ) ) {
				$val = include $file;
				$key = is_string( $val ) ? $val : '';
			}
			self::$key = trim( $key );
		}
		return self::$key;
	}

	/**
	 * @param array<string,mixed> $atts
	 * @return array<string,mixed>
	 */
	public static function reset( array $atts ): array {
		self::$external = '';
		return $atts;
	}

	public static function from_email( string $email ): string {
		if ( '' === $email || str_ends_with( strtolower( $email ), self::DOMAIN ) ) {
			return '' === $email ? self::FROM_EMAIL : $email;
		}
		if ( is_email( $email ) && 0 !== strpos( $email, 'wordpress@' ) ) {
			self::$external = $email;
		}
		return self::FROM_EMAIL;
	}

	/** Droga zapasowa: zewnętrzny nadawca, zamieniony na nasz, trafia do Reply-To (jak w wysyłce przez Brevo). */
	public static function fallback_reply_to( $phpmailer ): void {
		if ( '' !== self::$external && is_object( $phpmailer ) && method_exists( $phpmailer, 'getReplyToAddresses' ) && array() === $phpmailer->getReplyToAddresses() ) {
			$phpmailer->addReplyTo( self::$external );
		}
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
		self::log( 'brevo_blad', $to, (string) $payload['subject'], 'Brevo: ' . $err . ' – wysyłka przez serwer' );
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
		$type = (string) apply_filters( 'wp_mail_content_type', $html ? 'text/html' : 'text/plain' );
		// WooCommerce „multipart”: treść jest HTML, wersję tekstową dopisuje dopiero przy PHPMailerze, więc robimy ją tu.
		$multipart = false !== stripos( $type, 'multipart/' );
		$html      = $multipart || false !== stripos( $type, 'text/html' );
		// Nadawca zawsze z naszej domeny (inaczej DMARC odrzuci); zewnętrzny adres idzie do Reply-To.
		self::$external = '';
		$fromEmail = (string) apply_filters( 'wp_mail_from', '' !== $from['email'] ? $from['email'] : '' );
		$fromName  = (string) apply_filters( 'wp_mail_from_name', '' !== $from['name'] ? $from['name'] : '' );
		if ( ! str_ends_with( strtolower( $fromEmail ), self::DOMAIN ) ) {
			$fromEmail = self::FROM_EMAIL;
		}
		if ( array() === $reply && '' !== self::$external ) {
			$reply = array( array( 'email' => self::$external ) );
		}
		$p = array(
			'sender'  => array( 'email' => $fromEmail, 'name' => '' !== $fromName ? $fromName : self::FROM_NAME ),
			'to'      => $to,
			'subject' => (string) ( $atts['subject'] ?? '' ),
		);
		$p[ $html ? 'htmlContent' : 'textContent' ] = '' !== $message ? $message : ' ';
		// Każdy mail HTML dostaje też wersję tekstową (filtry antyspamowe karzą maile tylko w HTML).
		if ( $html ) {
			$p['textContent'] = self::plain( $message );
		}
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

	/** Wersja tekstowa maila HTML: akapity i wiersze tabel w osobnych liniach, linki z adresem w nawiasie. */
	public static function plain( string $html ): string {
		$t = (string) preg_replace( '#<(head|style|script)\b.*?</\1>#si', '', $html );
		$t = (string) preg_replace_callback(
			'#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#si',
			static function ( array $m ): string {
				$label = trim( wp_strip_all_tags( $m[2] ) );
				$url   = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
				return ( '' === $label || $label === $url || 0 === strpos( $url, 'mailto:' ) || 0 === strpos( $url, 'tel:' ) ) ? ( '' !== $label ? $label : $url ) : $label . ' (' . $url . ')';
			},
			$t
		);
		$t = (string) preg_replace( '#<(br|/?p|/?div|/?tr|/?h[1-6]|/li|/?table)\b[^>]*>#i', "\n", $t );
		$t = (string) preg_replace( '#</td>#i', '  ', $t );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' );
		$t = (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t );
		$t = (string) preg_replace( '/ *\n */', "\n", $t );
		$t = (string) preg_replace( '/\n{3,}/', "\n\n", $t );
		return trim( $t );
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

	/** Wysyłka przez serwer (bez klucza, po błędzie Brevo albo gdy wiadomości nie dało się przekazać). */
	/** @param array<string,mixed> $data */
	public static function log_server_success( array $data ): void {
		self::log( 'serwer', implode( ', ', (array) ( $data['to'] ?? array() ) ), (string) ( $data['subject'] ?? '' ) );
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
