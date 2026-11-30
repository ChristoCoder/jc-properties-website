<?php
// Local setup: activate theme + plugins, create pages, import legacy listings.  php setup.php
$_SERVER['HTTP_HOST']   = '127.0.0.1:8088';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
define( 'WP_ADMIN', true );
require __DIR__ . '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user( 1 );

foreach ( array( 'elementor/elementor.php', 'jc-rentals/jc-rentals.php' ) as $plugin ) {
	if ( ! is_plugin_active( $plugin ) ) {
		$r = activate_plugin( $plugin );
		echo $plugin . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'activated' ) . "\n";
	}
}
if ( 'jc-properties' !== get_stylesheet() ) {
	switch_theme( 'jc-properties' );
	echo "Theme switched\n";
}
// Plugin classes are loaded now (activate_plugin includes the file), but init hooks for this request already ran.
if ( ! post_type_exists( JCR_PT ) ) {
	JCR_Post_Types::register();
}
JCR_Bookings::maybe_install();

$ids = JCR_Importer::create_starter_pages();
echo 'Pages: ' . json_encode( $ids ) . "\n";

$cursor = '';
$guard  = 0;
do {
	$req = new WP_REST_Request( 'POST', '/jcr/v1/admin/import' );
	$req->set_param( 'cursor', $cursor );
	$res = JCR_Importer::rest_step( $req );
	if ( is_wp_error( $res ) ) {
		echo 'ERROR: ' . $res->get_error_message() . "\n";
		break;
	}
	echo sprintf( "[%3d%%] %s\n", round( $res['progress'] * 100 ), $res['message'] );
	$cursor = $res['cursor'];
} while ( empty( $res['done'] ) && ++$guard < 200 );

flush_rewrite_rules();
echo "Done\n";
