<?php
/**
 * Elementor integration: a "JC Properties" widget category with drag-and-drop versions of every shortcode.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Elementor {

	public static function init() {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
	}

	public static function category( $manager ) {
		$manager->add_category(
			'jc-rentals',
			array(
				'title' => __( 'JC Properties', 'jc-rentals' ),
				'icon'  => 'eicon-home',
			)
		);
	}

	public static function widgets( $manager ) {
		JCR_Frontend::register_assets();
		require_once JCR_DIR . 'includes/elementor-widgets.php';
		foreach ( array( 'JCR_EW_Explore', 'JCR_EW_Search', 'JCR_EW_Properties', 'JCR_EW_Map', 'JCR_EW_Booking', 'JCR_EW_Calendar', 'JCR_EW_Gallery', 'JCR_EW_Facts', 'JCR_EW_Amenities', 'JCR_EW_Contact' ) as $class ) {
			$manager->register( new $class() );
		}
	}
}
