<?php
/**
 * Nagłówek maili WooCommerce w stylu Forma Otwarta (wariant C). Pusty $email_heading = szablon sam rysuje nagłówek.
 *
 * @var string $email_heading
 */

defined( 'ABSPATH' ) || exit;
use Pracownia\Portal\Mail\OrderMailView as V;
?><!DOCTYPE html>
<html lang="pl"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="format-detection" content="telephone=no,address=no,email=no,date=no"><style>a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important}</style><title><?php echo esc_html( get_bloginfo( 'name', 'display' ) ); ?></title></head>
<body style="margin:0;padding:0;background:#ece9e4">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ece9e4"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#fff"><tr><td>
<?php echo V::top(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</td></tr><tr><td style="padding:28px 32px 32px;font:15px/1.6 <?php echo esc_attr( V::SANS ); ?>;color:#141414">
<?php if ( ! empty( $email_heading ) ) : ?>
<?php echo V::heading( (string) $email_heading ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<?php endif; ?>
