<?php
/**
 * Elementor widgets. Each one wraps the matching shortcode so output is identical everywhere.
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

abstract class JCR_EW_Base extends Widget_Base {

	public function get_categories() {
		return array( 'jc-rentals' );
	}

	public function get_keywords() {
		return array( 'jc', 'property', 'rental', 'booking' );
	}

	public function get_script_depends() {
		return array( 'leaflet', 'jcr-calendar', 'jcr-frontend' );
	}

	public function get_style_depends() {
		return array( 'leaflet', 'jcr-frontend' );
	}

	protected function property_options( $with_current = true ) {
		$opts = $with_current ? array( '' => __( 'Current property (on a property page)', 'jc-rentals' ) ) : array();
		$ids  = get_posts(
			array(
				'post_type'      => JCR_PT,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$opts[ (string) $id ] = wp_strip_all_tags( get_the_title( $id ) );
		}
		return $opts;
	}

	protected function term_options( $tax, $all_label ) {
		$opts  = array( '' => $all_label );
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$opts[ $t->slug ] = $t->name;
			}
		}
		return $opts;
	}

	protected function property_control() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$this->add_control(
			'property',
			array(
				'label'   => __( 'Property', 'jc-rentals' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->property_options(),
				'default' => '',
			)
		);
	}
}

class JCR_EW_Explore extends JCR_EW_Base {
	public function get_name() { return 'jcr-explore'; }
	public function get_title() { return __( 'Property Search + Map', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-google-maps'; }
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$this->add_control( 'title', array( 'label' => __( 'Heading', 'jc-rentals' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_control( 'search', array( 'label' => __( 'Show search bar', 'jc-rentals' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control( 'map', array( 'label' => __( 'Show map', 'jc-rentals' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control( 'purpose', array( 'label' => __( 'Show', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => array( '' => __( 'Rentals and sales', 'jc-rentals' ), 'rent' => __( 'Rentals only', 'jc-rentals' ), 'sale' => __( 'For sale only', 'jc-rentals' ) ), 'default' => '' ) );
		$this->add_control( 'area', array( 'label' => __( 'Only this area', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => $this->term_options( 'jc_area', __( 'All areas', 'jc-rentals' ) ), 'default' => '' ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_explore( array( 'title' => $s['title'], 'search' => 'yes' === $s['search'] ? 'yes' : 'no', 'map' => 'yes' === $s['map'] ? 'yes' : 'no', 'area' => $s['area'], 'purpose' => isset( $s['purpose'] ) ? $s['purpose'] : '' ) ); // phpcs:ignore
	}
}

class JCR_EW_Search extends JCR_EW_Base {
	public function get_name() { return 'jcr-search'; }
	public function get_title() { return __( 'Property Search Bar', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-search'; }
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$this->add_control( 'note', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => esc_html__( 'Filters a "Property Search + Map" widget on the same page, or opens the Properties page.', 'jc-rentals' ) ) );
		$this->end_controls_section();
	}
	protected function render() {
		echo JCR_Frontend::sc_search( array() ); // phpcs:ignore
	}
}

class JCR_EW_Properties extends JCR_EW_Base {
	public function get_name() { return 'jcr-properties'; }
	public function get_title() { return __( 'Property Cards', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-posts-grid'; }
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$this->add_control( 'limit', array( 'label' => __( 'How many', 'jc-rentals' ), 'type' => Controls_Manager::NUMBER, 'default' => 6, 'min' => 1, 'max' => 48 ) );
		$this->add_control( 'columns', array( 'label' => __( 'Columns', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => array( '2' => '2', '3' => '3', '4' => '4' ), 'default' => '3' ) );
		$this->add_control( 'featured', array( 'label' => __( 'Featured only', 'jc-rentals' ), 'type' => Controls_Manager::SWITCHER, 'default' => '' ) );
		$this->add_control( 'purpose', array( 'label' => __( 'Show', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => array( '' => __( 'Rentals and sales', 'jc-rentals' ), 'rent' => __( 'Rentals only', 'jc-rentals' ), 'sale' => __( 'For sale only', 'jc-rentals' ) ), 'default' => '' ) );
		$this->add_control( 'type', array( 'label' => __( 'Type', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => $this->term_options( 'jc_type', __( 'All types', 'jc-rentals' ) ), 'default' => '' ) );
		$this->add_control( 'area', array( 'label' => __( 'Area', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => $this->term_options( 'jc_area', __( 'All areas', 'jc-rentals' ) ), 'default' => '' ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_properties( array( 'limit' => $s['limit'], 'columns' => $s['columns'], 'featured' => 'yes' === $s['featured'] ? 'yes' : '', 'purpose' => $s['purpose'], 'type' => $s['type'], 'area' => $s['area'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Map extends JCR_EW_Base {
	public function get_name() { return 'jcr-map'; }
	public function get_title() { return __( 'Property Map', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-map-pin'; }
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$opts = array( 'all' => __( 'All properties', 'jc-rentals' ) ) + $this->property_options();
		$this->add_control( 'property', array( 'label' => __( 'Show', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => $opts, 'default' => 'all' ) );
		$this->add_control( 'height', array( 'label' => __( 'Height (px)', 'jc-rentals' ), 'type' => Controls_Manager::NUMBER, 'default' => 520, 'min' => 200, 'max' => 1200 ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s  = $this->get_settings_for_display();
		$id = 'all' === $s['property'] ? '' : ( '' === $s['property'] ? 'current' : $s['property'] );
		echo JCR_Frontend::sc_map( array( 'id' => $id, 'height' => $s['height'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Booking extends JCR_EW_Base {
	public function get_name() { return 'jcr-booking'; }
	public function get_title() { return __( 'Booking Box', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-form-horizontal'; }
	protected function register_controls() {
		$this->property_control();
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_booking( array( 'id' => $s['property'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Calendar extends JCR_EW_Base {
	public function get_name() { return 'jcr-calendar'; }
	public function get_title() { return __( 'Availability Calendar', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-calendar'; }
	protected function register_controls() {
		$this->property_control();
		$this->add_control( 'months', array( 'label' => __( 'Months side by side', 'jc-rentals' ), 'type' => Controls_Manager::SELECT, 'options' => array( '1' => '1', '2' => '2', '3' => '3' ), 'default' => '2' ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_calendar( array( 'id' => $s['property'], 'months' => $s['months'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Gallery extends JCR_EW_Base {
	public function get_name() { return 'jcr-gallery'; }
	public function get_title() { return __( 'Property Photos', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-gallery-grid'; }
	protected function register_controls() {
		$this->property_control();
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_gallery( array( 'id' => $s['property'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Facts extends JCR_EW_Base {
	public function get_name() { return 'jcr-facts'; }
	public function get_title() { return __( 'Property Key Facts', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-bullet-list'; }
	protected function register_controls() {
		$this->property_control();
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_facts( array( 'id' => $s['property'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Amenities extends JCR_EW_Base {
	public function get_name() { return 'jcr-amenities'; }
	public function get_title() { return __( 'Property Amenities', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-check-circle'; }
	protected function register_controls() {
		$this->property_control();
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_amenities( array( 'id' => $s['property'] ) ); // phpcs:ignore
	}
}

class JCR_EW_Contact extends JCR_EW_Base {
	public function get_name() { return 'jcr-contact'; }
	public function get_title() { return __( 'Contact Form (JC)', 'jc-rentals' ); }
	public function get_icon() { return 'eicon-envelope'; }
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Content', 'jc-rentals' ) ) );
		$this->add_control( 'button', array( 'label' => __( 'Button text', 'jc-rentals' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Send message', 'jc-rentals' ) ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo JCR_Frontend::sc_contact_form( array( 'button' => $s['button'] ) ); // phpcs:ignore
	}
}
