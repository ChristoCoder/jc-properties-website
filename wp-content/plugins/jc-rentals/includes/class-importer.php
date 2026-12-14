<?php
/**
 * One-time migration of the listings from the old Webflow site, plus starter pages.
 *
 * Runs in small steps from the Settings screen (a few photos per request) so it
 * works on shared hosting with short time limits.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Importer {

	const PER_STEP = 4;

	public static function init() {
		add_action( 'admin_post_jcr_starter_pages', array( __CLASS__, 'starter_pages' ) );
	}

	private static function data() {
		$file = JCR_DIR . 'migration/legacy-listings.json';
		if ( ! file_exists( $file ) ) {
			return array();
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $data ) ? $data : array();
	}

	private static function existing( $key ) {
		$ids = get_posts(
			array(
				'post_type'   => JCR_PT,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_jcr_legacy_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	public static function rest_step( WP_REST_Request $req ) {
		$list  = self::data();
		$total = count( $list );
		if ( ! $total ) {
			return new WP_Error( 'jcr_import', __( 'No import data found.', 'jc-rentals' ), array( 'status' => 400 ) );
		}
		$parts = explode( ':', (string) $req->get_param( 'cursor' ) );
		$li    = isset( $parts[0] ) ? absint( $parts[0] ) : 0;
		$ii    = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Skip listings that were fully imported before.
		while ( $li < $total && 0 === $ii ) {
			$id = self::existing( $list[ $li ]['key'] );
			if ( $id && get_post_meta( $id, '_jcr_legacy_done', true ) ) {
				++$li;
				continue;
			}
			break;
		}
		if ( $li >= $total ) {
			return self::finish( $total );
		}

		$item    = $list[ $li ];
		$post_id = self::create_post( $item );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$images = isset( $item['images'] ) ? $item['images'] : array();
		$chunk  = array_slice( $images, $ii, self::PER_STEP );
		foreach ( $chunk as $img ) {
			self::attach_image( $post_id, $img, $item );
		}
		$ii += count( $chunk );

		if ( $ii >= count( $images ) ) {
			self::finalize( $post_id );
			++$li;
			$ii = 0;
		}

		if ( $li >= $total ) {
			return self::finish( $total );
		}
		$frac = $images ? min( 1, $ii / count( $images ) ) : 0;
		return array(
			'done'     => false,
			'cursor'   => $li . ':' . $ii,
			'progress' => ( $li + $frac ) / $total,
			/* translators: 1: listing title 2: number 3: total */
			'message'  => sprintf( __( 'Importing "%1$s" (%2$d of %3$d)…', 'jc-rentals' ), $list[ $li ]['title'], $li + 1, $total ),
		);
	}

	private static function finish( $total ) {
		flush_rewrite_rules();
		return array(
			'done'     => true,
			'cursor'   => $total . ':0',
			'progress' => 1,
			/* translators: %d: number of listings */
			'message'  => sprintf( __( 'Done! %d listings are in. Review each one and adjust the map pins marked as approximate.', 'jc-rentals' ), (int) get_option( 'jcr_legacy_imported', 0 ) ),
		);
	}

	/** @return int|WP_Error */
	private static function create_post( $item ) {
		$id = self::existing( $item['key'] );
		if ( $id ) {
			return $id;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => JCR_PT,
				'post_status'  => 'publish',
				'post_title'   => $item['title'],
				'post_name'    => $item['slug'],
				'post_content' => force_balance_tags( (string) $item['content'] ),
				'post_excerpt' => isset( $item['excerpt'] ) ? $item['excerpt'] : '',
				'menu_order'   => isset( $item['order'] ) ? (int) $item['order'] : 0,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( (array) $item['meta'] as $k => $v ) {
			update_post_meta( $id, '_jcr_' . $k, $v );
		}
		update_post_meta( $id, '_jcr_details', isset( $item['details'] ) ? $item['details'] : array() );
		update_post_meta( $id, '_jcr_legacy_key', $item['key'] );

		foreach ( array( 'jc_type' => 'types', 'jc_area' => 'areas', 'jc_amenity' => 'amenities' ) as $tax => $key ) {
			if ( ! empty( $item[ $key ] ) ) {
				wp_set_object_terms( $id, $item[ $key ], $tax );
			}
		}

		$today = jcr_today();
		foreach ( isset( $item['blocks'] ) ? $item['blocks'] : array() as $b ) {
			JCR_Bookings::create(
				array(
					'property_id' => $id,
					'start_date'  => ! empty( $b['start'] ) ? $b['start'] : $today,
					'end_date'    => ! empty( $b['end'] ) ? $b['end'] : '',
					'open_end'    => empty( $b['end'] ),
					'status'      => isset( $b['status'] ) ? $b['status'] : 'blocked',
					'source'      => 'admin',
					'guest_name'  => isset( $b['name'] ) ? $b['name'] : '',
					'admin_note'  => isset( $b['note'] ) ? $b['note'] : '',
				)
			);
		}
		return $id;
	}

	private static function local_file( $name ) {
		$dirs = array();
		if ( defined( 'JCR_LEGACY_IMAGES' ) ) {
			$dirs[] = JCR_LEGACY_IMAGES;
		}
		$up     = wp_upload_dir();
		$dirs[] = trailingslashit( $up['basedir'] ) . 'jc-legacy';
		foreach ( $dirs as $d ) {
			$f = trailingslashit( $d ) . $name;
			if ( $name && file_exists( $f ) ) {
				return $f;
			}
		}
		return '';
	}

	private static function attach_image( $post_id, $img, $item ) {
		$gallery = jcr_gallery_ids( $post_id );
		// Already imported?
		$found = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'fields'      => 'ids',
				'post_parent' => $post_id,
				'meta_key'    => '_jcr_legacy_src', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $img['url'], // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $found ) {
			$aid = (int) $found[0];
		} else {
			$ext   = strtolower( pathinfo( $img['file'], PATHINFO_EXTENSION ) );
			$ext   = $ext ? $ext : 'jpg';
			$name  = sanitize_file_name( $item['slug'] . '-' . ( count( $gallery ) + 1 ) . '.' . $ext );
			$local = self::local_file( $img['file'] );
			if ( $local ) {
				$tmp = wp_tempnam( $name );
				copy( $local, $tmp );
			} else {
				$big = preg_replace( '/(\.[A-Za-z]+)$/', '-p-1600$1', $img['url'] );
				$tmp = download_url( $big, 60 );
				if ( is_wp_error( $tmp ) ) {
					$tmp = download_url( $img['url'], 60 );
				}
				if ( is_wp_error( $tmp ) ) {
					return;
				}
			}
			$aid = media_handle_sideload(
				array(
					'name'     => $name,
					'tmp_name' => $tmp,
				),
				$post_id,
				$item['title']
			);
			if ( is_wp_error( $aid ) ) {
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				return;
			}
			update_post_meta( $aid, '_jcr_legacy_src', $img['url'] );
			update_post_meta( $aid, '_wp_attachment_image_alt', wp_strip_all_tags( $item['title'] ) );
		}
		if ( ! in_array( $aid, $gallery, true ) ) {
			$gallery[] = $aid;
			update_post_meta( $post_id, '_jcr_gallery', implode( ',', $gallery ) );
		}
	}

	private static function finalize( $post_id ) {
		$gallery = jcr_gallery_ids( $post_id );
		if ( $gallery && ! has_post_thumbnail( $post_id ) ) {
			set_post_thumbnail( $post_id, $gallery[0] );
		}
		if ( ! get_post_meta( $post_id, '_jcr_legacy_done', true ) ) {
			update_post_meta( $post_id, '_jcr_legacy_done', 1 );
			update_option( 'jcr_legacy_imported', (int) get_option( 'jcr_legacy_imported', 0 ) + 1 );
		}
	}

	/* Starter pages --------------------------------------------------------- */

	public static function starter_pages() {
		check_admin_referer( 'jcr_starter_pages' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jc-rentals' ) );
		}
		self::create_starter_pages();
		wp_safe_redirect( add_query_arg( array( 'post_type' => JCR_PT, 'page' => 'jcr-settings', 'jcr_msg' => 'pages' ), admin_url( 'edit.php' ) ) );
		exit;
	}

	public static function create_starter_pages() {
		$pages = array(
			'home'    => array(
				'title'   => __( 'Home', 'jc-rentals' ),
				'content' => '',
			),
			'about'   => array(
				'title'   => __( 'About Us', 'jc-rentals' ),
				'content' => "<!-- wp:heading -->\n<h2>Our history</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>JC Property Management &amp; Sales started with the idea to help friends and family living abroad with managing their investments in Belize. The service grew through referrals to other friends and Belizeans abroad, and over the years so did the need to formalize the business.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Today we manage a large portfolio of houses for rent, a growing list of properties for sale, and help customers find the right investment. Whether you are looking for a place to build, a ready-to-move-in house or trying to sell your property in Belize, we would be delighted to assist you.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2>Our vision: service &amp; relationships</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>We always do our best to get you the right returns for your investment and the property that best suits your family. Apart from being a customer, you will become part of our family. At JC Property Management &amp; Sales, <em>wih gat yuh!</em></p>\n<!-- /wp:paragraph -->",
			),
			'contact' => array(
				'title'   => __( 'Contact Us', 'jc-rentals' ),
				'content' => "<!-- wp:paragraph -->\n<p>Got a property to rent, sell or have managed? Call or WhatsApp us at " . esc_html( jcr_setting( 'phone' ) ) . ', email ' . esc_html( jcr_setting( 'email' ) ) . " or send us a message below.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[jcr_contact_form]\n<!-- /wp:shortcode -->",
			),
		);
		$ids   = array();
		foreach ( $pages as $slug => $p ) {
			$existing = get_page_by_path( $slug );
			if ( $existing ) {
				$ids[ $slug ] = $existing->ID;
				continue;
			}
			$ids[ $slug ] = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $p['title'],
					'post_name'    => $slug,
					'post_content' => $p['content'],
				)
			);
		}
		if ( ! empty( $ids['home'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $ids['home'] );
		}

		// Main menu.
		$menu_name = 'Main menu';
		$menu      = wp_get_nav_menu_object( $menu_name );
		if ( ! $menu ) {
			$menu_id = wp_create_nav_menu( $menu_name );
			if ( ! is_wp_error( $menu_id ) ) {
				wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-title' => __( 'Rentals', 'jc-rentals' ), 'menu-item-url' => jcr_listing_url( 'rent' ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
				wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-title' => __( 'For Sale', 'jc-rentals' ), 'menu-item-url' => jcr_listing_url( 'sale' ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
				foreach ( array( 'about', 'contact' ) as $slug ) {
					if ( ! empty( $ids[ $slug ] ) ) {
						wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-object-id' => (int) $ids[ $slug ], 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
					}
				}
				$locations            = get_theme_mod( 'nav_menu_locations', array() );
				$locations['primary'] = $menu_id;
				set_theme_mod( 'nav_menu_locations', $locations );
			}
		}
		flush_rewrite_rules();
		return $ids;
	}
}
