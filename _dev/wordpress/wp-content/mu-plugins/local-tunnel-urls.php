<?php
// With page compression on (see _dev/router.php), let PHP flush its own buffers at the end;
// WordPress' own flush only logs "Failed to send buffer of zlib output compression".
if ( ini_get( 'zlib.output_compression' ) ) {
	remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );
}

/**
 * Local dev only: a few links are stored with the local address (e.g. the "Properties" menu item).
 * When the site is opened through a tunnel, rewrite them to the address the visitor is using.
 */
if ( defined( 'WP_HOME' ) && 'http://127.0.0.1:8088' !== WP_HOME ) {
	ob_start(
		function ( $out ) {
			$from = array( 'http://127.0.0.1:8088', 'http:\/\/127.0.0.1:8088', 'http%3A%2F%2F127.0.0.1%3A8088' );
			$to   = array( WP_HOME, str_replace( '/', '\/', WP_HOME ), rawurlencode( WP_HOME ) );
			return str_replace( $from, $to, $out );
		}
	);
}
