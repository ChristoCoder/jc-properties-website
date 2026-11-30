<?php
// Router for `php -S` so WordPress pretty permalinks work locally.
// php -S ignores .htaccess, so private files are blocked here (the site can be exposed through a tunnel).
$root = __DIR__ . '/wordpress';
$path = urldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$norm = strtolower( str_replace( '\\', '/', $path ) );

$blocked = array(
	'#/\.#',                              // dotfiles and dot-folders (.ht.sqlite, .git, .htaccess …)
	'#\.(sqlite|sqlite3|db|log|sql|bak|ini)$#',
	'#^/wp-content/database(/|$)#',       // SQLite database
	'#^/wp-content/mail-log(/|$)#',       // locally saved emails (guest details)
	'#^/wp-content/upgrade(/|$)#',
	'#^/wp-config\.php$#',
	'#^/xmlrpc\.php$#',
	'#^/(readme\.html|license\.txt|wp-config-sample\.php)$#',
);
foreach ( $blocked as $re ) {
	if ( preg_match( $re, $norm ) ) {
		http_response_code( 404 );
		header( 'Content-Type: text/plain' );
		echo 'Not found';
		return true;
	}
}

$file = $root . $path;
if ( is_file( $file ) && ! preg_match( '/\.php$/i', $file ) ) {
	return false; // Plain files are served by php -S itself, uncompressed (php -S breaks them when zlib is on).
}
// Compress pages WordPress generates (much faster over a slow upload link).
ini_set( 'zlib.output_compression', '1' );
if ( is_file( $file ) ) {
	return false;
}
if ( is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) ) {
	if ( substr( $path, -1 ) !== '/' ) {
		header( 'Location: ' . $path . '/' );
		exit;
	}
	$_SERVER['SCRIPT_NAME']     = rtrim( $path, '/' ) . '/index.php';
	$_SERVER['SCRIPT_FILENAME'] = rtrim( $file, '/' ) . '/index.php';
	chdir( dirname( $_SERVER['SCRIPT_FILENAME'] ) );
	require $_SERVER['SCRIPT_FILENAME'];
	return true;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
chdir( $root );
require $root . '/index.php';
