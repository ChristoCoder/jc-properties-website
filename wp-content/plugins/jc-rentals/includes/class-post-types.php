<?php
/**
 * Property post type, taxonomies and visibility rules.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Post_Types {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'hide_from_queries' ) );
		add_action( 'template_redirect', array( __CLASS__, 'guard_hidden' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'post_type_archive_title', array( __CLASS__, 'archive_title' ), 10, 2 );

		// Amenity icon picker.
		add_action( 'jc_amenity_add_form_fields', array( __CLASS__, 'amenity_add_field' ) );
		add_action( 'jc_amenity_edit_form_fields', array( __CLASS__, 'amenity_edit_field' ) );
		add_action( 'created_jc_amenity', array( __CLASS__, 'save_amenity_icon' ) );
		add_action( 'edited_jc_amenity', array( __CLASS__, 'save_amenity_icon' ) );
	}

	public static function register() {
		// Card / map pop-up photo size: big enough for retina cards, a fraction of the full photo's weight.
		add_image_size( 'jcr_card', 640, 480, true );

		register_post_type(
			JCR_PT,
			array(
				'labels'        => array(
					'name'               => __( 'Properties', 'jc-rentals' ),
					'singular_name'      => __( 'Property', 'jc-rentals' ),
					'menu_name'          => __( 'Properties', 'jc-rentals' ),
					'all_items'          => __( 'All Properties', 'jc-rentals' ),
					'add_new'            => __( 'Add Property', 'jc-rentals' ),
					'add_new_item'       => __( 'Add New Property', 'jc-rentals' ),
					'edit_item'          => __( 'Edit Property', 'jc-rentals' ),
					'new_item'           => __( 'New Property', 'jc-rentals' ),
					'view_item'          => __( 'View Property', 'jc-rentals' ),
					'search_items'       => __( 'Search Properties', 'jc-rentals' ),
					'not_found'          => __( 'No properties found.', 'jc-rentals' ),
					'not_found_in_trash' => __( 'No properties in Trash.', 'jc-rentals' ),
					'featured_image'     => __( 'Cover photo', 'jc-rentals' ),
					'set_featured_image' => __( 'Set cover photo', 'jc-rentals' ),
				),
				'public'        => true,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-admin-home',
				'menu_position' => 5,
				'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'page-attributes' ),
				'has_archive'   => 'properties',
				'rewrite'       => array(
					'slug'       => 'properties',
					'with_front' => false,
				),
			)
		);

		// /rentals/ and /for-sale/: the same listing page, filtered.
		foreach ( jcr_purpose_slugs() as $purpose => $slug ) {
			add_rewrite_rule( '^' . preg_quote( $slug, '/' ) . '/?$', 'index.php?post_type=' . JCR_PT . '&jcr_purpose=' . $purpose, 'top' );
		}

		register_taxonomy(
			'jc_type',
			JCR_PT,
			array(
				'labels'            => array(
					'name'          => __( 'Property Types', 'jc-rentals' ),
					'singular_name' => __( 'Property Type', 'jc-rentals' ),
					'menu_name'     => __( 'Types', 'jc-rentals' ),
					'add_new_item'  => __( 'Add New Type', 'jc-rentals' ),
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => false,
				'rewrite'           => array( 'slug' => 'property-type' ),
			)
		);

		register_taxonomy(
			'jc_area',
			JCR_PT,
			array(
				'labels'            => array(
					'name'          => __( 'Areas', 'jc-rentals' ),
					'singular_name' => __( 'Area', 'jc-rentals' ),
					'menu_name'     => __( 'Areas', 'jc-rentals' ),
					'add_new_item'  => __( 'Add New Area', 'jc-rentals' ),
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'area' ),
			)
		);

		register_taxonomy(
			'jc_amenity',
			JCR_PT,
			array(
				'labels'             => array(
					'name'          => __( 'Amenities', 'jc-rentals' ),
					'singular_name' => __( 'Amenity', 'jc-rentals' ),
					'menu_name'     => __( 'Amenities', 'jc-rentals' ),
					'add_new_item'  => __( 'Add New Amenity', 'jc-rentals' ),
				),
				'hierarchical'       => true, // Checkbox UI in the editor.
				'show_in_rest'       => true,
				'public'             => false,
				'show_ui'            => true,
				'publicly_queryable' => false,
				'rewrite'            => false,
			)
		);
	}

	public static function query_vars( $vars ) {
		$vars[] = 'jcr_purpose';
		return $vars;
	}

	/** Browser tab title for /rentals/ and /for-sale/. */
	public static function archive_title( $title, $post_type ) {
		$purpose = jcr_current_purpose();
		return ( JCR_PT === $post_type && $purpose ) ? jcr_purpose_title( $purpose ) : $title;
	}

	/** Keep hidden properties out of archives and site search; sort the admin list by display order. */
	public static function hide_from_queries( $q ) {
		if ( ! $q->is_main_query() ) {
			return;
		}
		if ( is_admin() ) {
			if ( JCR_PT === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
				$q->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
			}
			return;
		}
		if ( $q->is_search() || $q->is_post_type_archive( JCR_PT ) || $q->is_tax( array( 'jc_type', 'jc_area' ) ) ) {
			$mq   = (array) $q->get( 'meta_query' );
			$mq[] = jcr_not_hidden_meta_query();
			$q->set( 'meta_query', $mq );
		}
	}

	/** Hidden properties 404 for visitors; editors can still preview them. */
	public static function guard_hidden() {
		if ( ! is_singular( JCR_PT ) ) {
			return;
		}
		$id = get_queried_object_id();
		if ( '1' === jcr_meta( $id, 'hidden' ) && ! current_user_can( 'edit_post', $id ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/* Amenity icons ------------------------------------------------------- */

	private static function icon_select( $current ) {
		$html = '<select name="jcr_icon" id="jcr_icon"><option value="">' . esc_html__( 'Automatic', 'jc-rentals' ) . '</option>';
		foreach ( jcr_icon_choices() as $key => $label ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function amenity_add_field() {
		wp_nonce_field( 'jcr_amenity_icon', 'jcr_amenity_nonce' );
		echo '<div class="form-field"><label for="jcr_icon">' . esc_html__( 'Icon', 'jc-rentals' ) . '</label>';
		echo self::icon_select( '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>' . esc_html__( 'Shown next to the amenity on property pages. "Automatic" picks one from the name.', 'jc-rentals' ) . '</p></div>';
	}

	public static function amenity_edit_field( $term ) {
		$current = get_term_meta( $term->term_id, 'jcr_icon', true );
		wp_nonce_field( 'jcr_amenity_icon', 'jcr_amenity_nonce' );
		echo '<tr class="form-field"><th scope="row"><label for="jcr_icon">' . esc_html__( 'Icon', 'jc-rentals' ) . '</label></th><td>';
		echo self::icon_select( $current ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo ' <span class="jcr-icon-preview">' . jcr_icon( $current ? $current : jcr_guess_icon( $term->name ) ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function save_amenity_icon( $term_id ) {
		if ( ! isset( $_POST['jcr_amenity_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['jcr_amenity_nonce'] ), 'jcr_amenity_icon' ) ) {
			return;
		}
		$icon = isset( $_POST['jcr_icon'] ) ? sanitize_key( $_POST['jcr_icon'] ) : '';
		if ( $icon && array_key_exists( $icon, jcr_icon_paths() ) ) {
			update_term_meta( $term_id, 'jcr_icon', $icon );
		} else {
			delete_term_meta( $term_id, 'jcr_icon' );
		}
	}
}
