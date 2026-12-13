<?php
/**
 * Plugin Name:       JC Rentals
 * Description:       Rental listings, availability calendars, booking requests and property maps for JC Property Management &amp; Sales.
 * Version:           1.0.0
 * Author:            JC Property Management &amp; Sales
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       jc-rentals
 */

defined( 'ABSPATH' ) || exit;

define( 'JCR_VERSION', '1.0.0' );
define( 'JCR_DB_VERSION', '3' );
define( 'JCR_FILE', __FILE__ );
define( 'JCR_DIR', plugin_dir_path( __FILE__ ) );
define( 'JCR_URL', plugin_dir_url( __FILE__ ) );
define( 'JCR_PT', 'jc_property' );

require_once JCR_DIR . 'includes/helpers.php';
require_once JCR_DIR . 'includes/class-post-types.php';
require_once JCR_DIR . 'includes/class-bookings.php';
require_once JCR_DIR . 'includes/class-viewings.php';
require_once JCR_DIR . 'includes/class-schedule.php';
require_once JCR_DIR . 'includes/class-emails.php';
require_once JCR_DIR . 'includes/class-rest.php';
require_once JCR_DIR . 'includes/class-frontend.php';
require_once JCR_DIR . 'includes/class-ical.php';
require_once JCR_DIR . 'includes/class-importer.php';
require_once JCR_DIR . 'includes/class-elementor.php';

if ( is_admin() ) {
	require_once JCR_DIR . 'includes/class-meta-boxes.php';
	require_once JCR_DIR . 'includes/class-admin.php';
}

final class JCR_Plugin {

	public static function init() {
		JCR_Bookings::maybe_install();
		JCR_Post_Types::init();
		JCR_Emails::init();
		JCR_Rest::init();
		JCR_Frontend::init();
		JCR_Ical::init();
		JCR_Schedule::init();
		JCR_Importer::init();
		JCR_Elementor::init();
		if ( is_admin() ) {
			JCR_Meta_Boxes::init();
			JCR_Admin::init();
		}
	}

	public static function activate() {
		JCR_Post_Types::register();
		JCR_Bookings::install();
		JCR_Ical::schedule();

		// Let Elementor edit property pages out of the box.
		$cpts = get_option( 'elementor_cpt_support', array( 'page', 'post' ) );
		if ( is_array( $cpts ) && ! in_array( JCR_PT, $cpts, true ) ) {
			$cpts[] = JCR_PT;
			update_option( 'elementor_cpt_support', $cpts );
		}
		flush_rewrite_rules();
	}

	public static function deactivate() {
		JCR_Ical::unschedule();
		JCR_Schedule::unschedule();
		flush_rewrite_rules();
	}
}

register_activation_hook( __FILE__, array( 'JCR_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'JCR_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'JCR_Plugin', 'init' ) );
