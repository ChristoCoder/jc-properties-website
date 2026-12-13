<?php
/**
 * Plugin Name:       JC Rentals
 * Description:       Rental listings, availability calendars, booking requests and property maps for JC Property Management &amp; Sales.
 * Version:           1.1.0
 * Author:            JC Property Management &amp; Sales
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       jc-rentals
 */

defined( 'ABSPATH' ) || exit;

define( 'JCR_VERSION', '1.1.0' );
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
		if ( get_option( 'jcr_version' ) !== JCR_VERSION ) {
			add_action( 'init', array( __CLASS__, 'upgrade' ), 99 );
		}
	}

	/** Runs once after the plugin is updated (post types are registered by now). */
	public static function upgrade() {
		$from = (string) get_option( 'jcr_version', '1.0.0' ); // 1.0.0 didn't record its version.
		update_option( 'jcr_version', JCR_VERSION );
		if ( version_compare( $from, '1.1.0', '<' ) ) {
			self::split_properties_menu();
		}
		flush_rewrite_rules();
	}

	/**
	 * 1.1.0 adds separate Rentals and For Sale pages: swap the "Properties" link that the starter
	 * pages put in menus for those two. Menus the owner has customised are left alone.
	 */
	private static function split_properties_menu() {
		$archive = untrailingslashit( (string) get_post_type_archive_link( JCR_PT ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'any' ) );
			foreach ( (array) $items as $item ) {
				$links_archive = ( 'post_type_archive' === $item->type && JCR_PT === $item->object )
					|| ( 'custom' === $item->type && untrailingslashit( $item->url ) === $archive );
				if ( ! $links_archive || __( 'Properties', 'jc-rentals' ) !== $item->title ) {
					continue;
				}
				foreach ( $items as $other ) {
					if ( (int) $other->menu_order > (int) $item->menu_order ) {
						wp_update_post( array( 'ID' => $other->ID, 'menu_order' => (int) $other->menu_order + 1 ) );
					}
				}
				$common = array(
					'menu-item-type'      => 'custom',
					'menu-item-status'    => 'publish',
					'menu-item-parent-id' => (int) $item->menu_item_parent,
				);
				wp_update_nav_menu_item( $menu->term_id, $item->ID, $common + array( 'menu-item-title' => __( 'Rentals', 'jc-rentals' ), 'menu-item-url' => jcr_listing_url( 'rent' ), 'menu-item-position' => (int) $item->menu_order ) );
				wp_update_nav_menu_item( $menu->term_id, 0, $common + array( 'menu-item-title' => __( 'For Sale', 'jc-rentals' ), 'menu-item-url' => jcr_listing_url( 'sale' ), 'menu-item-position' => (int) $item->menu_order + 1 ) );
				break;
			}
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
		if ( ! get_option( 'jcr_version' ) ) {
			update_option( 'jcr_version', JCR_VERSION ); // Fresh install: nothing to upgrade.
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
