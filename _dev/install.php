<?php
// One-off local install: php install.php
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST']   = '127.0.0.1:8088';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
require __DIR__ . '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if ( is_blog_installed() ) {
	echo "Already installed\n";
	exit;
}
$pass = bin2hex( random_bytes( 8 ) );
wp_install( 'JC Property Management & Sales', 'admin', 'admin@example.test', true, '', $pass );
update_option( 'siteurl', 'http://127.0.0.1:8088' );
update_option( 'home', 'http://127.0.0.1:8088' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'blogdescription', 'Rentals in Belmopan, Belize' );
update_option( 'timezone_string', 'America/Belize' );
file_put_contents( __DIR__ . '/LOCAL-LOGIN.txt', "Local test site: http://127.0.0.1:8088/wp-admin\nuser: admin\npass: {$pass}\n" );
echo "Installed\n";
