<?php
/**
 * JC Properties theme.
 */

defined( 'ABSPATH' ) || exit;

define( 'JCT_VERSION', '1.1.0' );

add_action(
	'after_setup_theme',
	function () {
		load_theme_textdomain( 'jc-properties', get_template_directory() . '/languages' );
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'align-wide' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
		add_theme_support(
			'custom-logo',
			array(
				'height'      => 120,
				'width'       => 220,
				'flex-height' => true,
				'flex-width'  => true,
			)
		);
		register_nav_menus(
			array(
				'primary' => __( 'Main menu', 'jc-properties' ),
				'footer'  => __( 'Footer menu', 'jc-properties' ),
			)
		);
		$GLOBALS['content_width'] = 1240;
	}
);

/* Assets ----------------------------------------------------------------------- */

add_action(
	'wp_enqueue_scripts',
	function () {
		$dir = get_template_directory();
		$uri = get_template_directory_uri();
		wp_enqueue_style( 'jct-fonts', 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		wp_enqueue_style( 'jct-theme', $uri . '/assets/css/theme.css', array(), JCT_VERSION . '.' . filemtime( $dir . '/assets/css/theme.css' ) );
		wp_enqueue_script( 'jct-theme', $uri . '/assets/js/theme.js', array(), JCT_VERSION . '.' . filemtime( $dir . '/assets/js/theme.js' ), true );
	}
);

add_filter(
	'wp_resource_hints',
	function ( $urls, $type ) {
		if ( 'preconnect' === $type ) {
			$urls[] = array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' );
		}
		return $urls;
	},
	10,
	2
);

/* Helpers -------------------------------------------------------------------------- */

/** Contact details: from the JC Rentals settings when the plugin is active. */
function jct_contact( $key ) {
	$defaults = array(
		'phone'         => '+501-610-3398',
		'phone_alt'     => '+501-604-9834',
		'whatsapp'      => '5016103398',
		'email'         => 'sales@jcpropertiesbelize.com',
		'business_name' => 'JC Property Management & Sales',
	);
	if ( function_exists( 'jcr_setting' ) ) {
		$v = jcr_setting( $key );
		if ( '' !== $v ) {
			return $v;
		}
	}
	return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
}

function jct_tel( $phone ) {
	return 'tel:' . preg_replace( '/[^\d+]/', '', (string) $phone );
}

function jct_whatsapp_url( $text = '' ) {
	$num = preg_replace( '/\D+/', '', (string) jct_contact( 'whatsapp' ) );
	return $num ? 'https://wa.me/' . $num . ( $text ? '?text=' . rawurlencode( $text ) : '' ) : '';
}

function jct_mod( $key ) {
	$defaults = jct_mod_defaults();
	return get_theme_mod( $key, isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
}

function jct_mod_defaults() {
	return array(
		'hero_eyebrow'     => __( 'Belmopan · Cayo District · Belize', 'jc-properties' ),
		'hero_title'       => __( 'Find your next home in Belmopan', 'jc-properties' ),
		'hero_subtitle'    => __( 'Nightly stays and long-term rentals, personally managed by a local team. Pick your dates and see what is free.', 'jc-properties' ),
		'hero_image'       => '',
		'explore_title'    => __( 'Homes available now', 'jc-properties' ),
		'show_why'         => true,
		'owners_title'     => __( 'Own a property in Belize?', 'jc-properties' ),
		'owners_text'      => __( 'We find tenants, collect rent and look after the house while you are away. Property management, building and sales, handled by professionals working for you.', 'jc-properties' ),
		'testimonial'      => __( 'I am greatly satisfied with the professionalism of Mr. Chacon in providing clients with guidance and assistance in finding a new home.', 'jc-properties' ),
		'testimonial_name' => 'Juan Sarabia',
		'tagline'          => __( 'Connecting people to the right property!', 'jc-properties' ),
		'facebook'         => 'https://www.facebook.com/JCPropertiesBelize',
		'instagram'        => 'https://www.instagram.com/jcpropertiesbelize/',
		'linkedin'         => 'https://www.linkedin.com/in/jose-amilcar-chacon/',
		'twitter'          => 'https://twitter.com/JCPropertiesBze',
	);
}

function jct_hero_image() {
	$id = (int) jct_mod( 'hero_image' );
	if ( $id ) {
		$src = wp_get_attachment_image_url( $id, 'full' );
		if ( $src ) {
			return $src;
		}
	}
	return get_template_directory_uri() . '/assets/images/hero.jpg';
}

/**
 * True when a page should show its Elementor design instead of the theme's layout.
 *
 * Elementor marks a page as "built with Elementor" as soon as its editor is opened, even if
 * nothing is saved. So only switch when the page really has Elementor content, or while the
 * Elementor editor itself is previewing it (it needs the content area to work).
 */
function jct_is_elementor( $post_id = null ) {
	$post_id = $post_id ? $post_id : get_the_ID();
	if ( ! $post_id || ! did_action( 'elementor/loaded' ) || 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
		return false;
	}
	if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return true;
	}
	$data = get_post_meta( $post_id, '_elementor_data', true );
	if ( is_string( $data ) ) {
		$data = json_decode( $data, true );
	}
	return ! empty( $data );
}

function jct_icon( $name ) {
	if ( function_exists( 'jcr_icon' ) ) {
		return jcr_icon( $name );
	}
	return '';
}

function jct_social_svg( $network ) {
	$icons = array(
		'facebook'  => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v6h4v-6h3l1-4h-4V8z"/>',
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
		'linkedin'  => '<path d="M4 9h4v11H4zM6 4a2 2 0 1 1 0 4 2 2 0 0 1 0-4zM10 9h4v1.6A4 4 0 0 1 20 13v7h-4v-6a2 2 0 0 0-4 0v6h-2z"/>',
		'twitter'   => '<path d="M4 4l16 16M20 4 4 20"/>',
	);
	return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( isset( $icons[ $network ] ) ? $icons[ $network ] : '' ) . '</svg>';
}

/** Rentals ('rent'), For Sale ('sale') or all-properties page (needs the JC Rentals plugin). */
function jct_listing_url( $purpose = '' ) {
	if ( function_exists( 'jcr_listing_url' ) ) {
		return jcr_listing_url( $purpose );
	}
	return post_type_exists( 'jc_property' ) ? get_post_type_archive_link( 'jc_property' ) : home_url( '/' );
}

/** Menu fallback when no menu is assigned yet. */
function jct_menu_fallback() {
	$items = array();
	if ( function_exists( 'jcr_listing_url' ) ) {
		$items[] = array( jcr_listing_url( 'rent' ), __( 'Rentals', 'jc-properties' ) );
		$items[] = array( jcr_listing_url( 'sale' ), __( 'For Sale', 'jc-properties' ) );
	} elseif ( post_type_exists( 'jc_property' ) ) {
		$items[] = array( get_post_type_archive_link( 'jc_property' ), __( 'Properties', 'jc-properties' ) );
	}
	foreach ( array( 'about' => __( 'About', 'jc-properties' ), 'contact' => __( 'Contact', 'jc-properties' ) ) as $slug => $label ) {
		$page = get_page_by_path( $slug );
		if ( $page ) {
			$items[] = array( get_permalink( $page ), $label );
		}
	}
	echo '<ul class="jct-menu">';
	foreach ( $items as $it ) {
		echo '<li><a href="' . esc_url( $it[0] ) . '">' . esc_html( $it[1] ) . '</a></li>';
	}
	echo '</ul>';
}

/* Customizer -------------------------------------------------------------------------- */

add_action(
	'customize_register',
	function ( $wp ) {
		$d = jct_mod_defaults();
		$wp->add_section( 'jct_home', array( 'title' => __( 'Home page', 'jc-properties' ), 'priority' => 30 ) );
		$wp->add_section( 'jct_social', array( 'title' => __( 'Footer & social links', 'jc-properties' ), 'priority' => 31 ) );

		$text = function ( $id, $label, $section, $type = 'text' ) use ( $wp, $d ) {
			$wp->add_setting( $id, array( 'default' => $d[ $id ], 'sanitize_callback' => 'textarea' === $type ? 'sanitize_textarea_field' : ( 'url' === $type ? 'esc_url_raw' : 'sanitize_text_field' ) ) );
			$wp->add_control( $id, array( 'label' => $label, 'section' => $section, 'type' => $type ) );
		};
		$text( 'hero_eyebrow', __( 'Small line above the heading', 'jc-properties' ), 'jct_home' );
		$text( 'hero_title', __( 'Main heading', 'jc-properties' ), 'jct_home' );
		$text( 'hero_subtitle', __( 'Sub-heading', 'jc-properties' ), 'jct_home', 'textarea' );
		$wp->add_setting( 'hero_image', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
		$wp->add_control( new WP_Customize_Media_Control( $wp, 'hero_image', array( 'label' => __( 'Header photo', 'jc-properties' ), 'section' => 'jct_home', 'mime_type' => 'image' ) ) );
		$text( 'explore_title', __( 'Heading above the listings', 'jc-properties' ), 'jct_home' );
		$wp->add_setting( 'show_why', array( 'default' => true, 'sanitize_callback' => 'wp_validate_boolean' ) );
		$wp->add_control( 'show_why', array( 'label' => __( 'Show "Why rent with us" section', 'jc-properties' ), 'section' => 'jct_home', 'type' => 'checkbox' ) );
		$text( 'owners_title', __( 'Owners section heading', 'jc-properties' ), 'jct_home' );
		$text( 'owners_text', __( 'Owners section text', 'jc-properties' ), 'jct_home', 'textarea' );
		$text( 'testimonial', __( 'Testimonial', 'jc-properties' ), 'jct_home', 'textarea' );
		$text( 'testimonial_name', __( 'Testimonial name', 'jc-properties' ), 'jct_home' );
		$text( 'tagline', __( 'Footer tagline', 'jc-properties' ), 'jct_social' );
		foreach ( array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'twitter' => 'X / Twitter' ) as $k => $label ) {
			$text( $k, $label . ' URL', 'jct_social', 'url' );
		}
	}
);

/* Small extras --------------------------------------------------------------------------- */

add_filter(
	'body_class',
	function ( $classes ) {
		if ( is_singular() && jct_is_elementor( get_queried_object_id() ) ) {
			$classes[] = 'jct-elementor';
		}
		return $classes;
	}
);

add_filter(
	'excerpt_length',
	function () {
		return 28;
	}
);
