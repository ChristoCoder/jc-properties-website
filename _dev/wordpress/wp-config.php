<?php
// Local development config (SQLite via the SQLite Database Integration drop-in).
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY',         'jc-local-dev-auth-key-1f8a7c' );
define( 'SECURE_AUTH_KEY',  'jc-local-dev-secure-auth-key-29bd' );
define( 'LOGGED_IN_KEY',    'jc-local-dev-logged-in-key-77e1' );
define( 'NONCE_KEY',        'jc-local-dev-nonce-key-c04f' );
define( 'AUTH_SALT',        'jc-local-dev-auth-salt-5a2e' );
define( 'SECURE_AUTH_SALT', 'jc-local-dev-secure-auth-salt-91c3' );
define( 'LOGGED_IN_SALT',   'jc-local-dev-logged-in-salt-e6d0' );
define( 'NONCE_SALT',       'jc-local-dev-nonce-salt-3b7f' );

$table_prefix = 'wp_';

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'AUTOMATIC_UPDATER_DISABLED', true );

// Answer on whichever address the site was reached by: 127.0.0.1 locally, or a
// Cloudflare quick-tunnel address (*.trycloudflare.com) when shared online.
$jc_host = isset( $_SERVER['HTTP_X_FORWARDED_HOST'] ) ? $_SERVER['HTTP_X_FORWARDED_HOST'] : ( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '' );
$jc_host = strtolower( preg_replace( '/[^A-Za-z0-9.\-:]/', '', (string) $jc_host ) );
if ( ! preg_match( '/^([a-z0-9-]+\.trycloudflare\.com|127\.0\.0\.1:8088|localhost:8088)$/', $jc_host ) ) {
	$jc_host = '127.0.0.1:8088';
}
$jc_https = ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) )
	|| ( isset( $_SERVER['HTTP_CF_VISITOR'] ) && false !== strpos( $_SERVER['HTTP_CF_VISITOR'], 'https' ) )
	|| false !== strpos( $jc_host, 'trycloudflare.com' );
if ( $jc_https ) {
	$_SERVER['HTTPS'] = 'on';
}
define( 'WP_HOME', ( $jc_https ? 'https://' : 'http://' ) . $jc_host );
define( 'WP_SITEURL', WP_HOME );
unset( $jc_host, $jc_https );

// Use the photos scraped from the old site instead of re-downloading them.
define( 'JCR_LEGACY_IMAGES', dirname( __DIR__ ) . '/legacy/images' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
