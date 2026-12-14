<?php
/**
 * Admin: menus, list-table toggles, booking calendar, requests inbox, settings, dashboard widget.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_jcr_request_action', array( __CLASS__, 'handle_request_action' ) );
		add_action( 'admin_post_jcr_duplicate', array( __CLASS__, 'handle_duplicate' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );

		add_filter( 'manage_' . JCR_PT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . JCR_PT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( JCR_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	private static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => JCR_PT, 'page' => $page ), $args ), admin_url( 'edit.php' ) );
	}

	public static function menus() {
		$parent = 'edit.php?post_type=' . JCR_PT;
		$count  = JCR_Bookings::count_open_requests();
		$bubble = $count ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . number_format_i18n( $count ) . '</span></span>' : '';

		add_submenu_page( $parent, __( 'Booking Calendar', 'jc-rentals' ), __( 'Booking Calendar', 'jc-rentals' ), 'edit_others_posts', 'jcr-calendar', array( __CLASS__, 'page_calendar' ), 1 );
		add_submenu_page( $parent, __( 'Schedule', 'jc-rentals' ), __( 'Schedule', 'jc-rentals' ), 'edit_others_posts', 'jcr-schedule', array( 'JCR_Schedule', 'page' ), 2 );
		add_submenu_page( $parent, __( 'Requests', 'jc-rentals' ), __( 'Requests', 'jc-rentals' ) . $bubble, 'edit_others_posts', 'jcr-requests', array( __CLASS__, 'page_requests' ), 3 );
		add_submenu_page( $parent, __( 'Rental Settings', 'jc-rentals' ), __( 'Settings', 'jc-rentals' ), 'manage_options', 'jcr-settings', array( __CLASS__, 'page_settings' ) );

		// Bubble on the top-level menu too.
		global $menu;
		if ( $count && is_array( $menu ) ) {
			foreach ( $menu as $k => $item ) {
				if ( isset( $item[2] ) && $parent === $item[2] ) {
					$menu[ $k ][0] .= $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
		}
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'jcr-settings' ) ) . '">' . esc_html__( 'Settings', 'jc-rentals' ) . '</a>' );
		return $links;
	}

	private static function ver( $rel ) {
		$file = JCR_DIR . $rel;
		return JCR_VERSION . '.' . ( file_exists( $file ) ? filemtime( $file ) : '0' );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$is_ours = JCR_PT === $screen->post_type || 'dashboard' === $screen->id || false !== strpos( $hook, 'jcr-' );
		if ( ! $is_ours ) {
			return;
		}
		wp_enqueue_style( 'jcr-admin', JCR_URL . 'assets/css/admin.css', array(), self::ver( 'assets/css/admin.css' ) );

		$needs_map = 'post' === $screen->base;
		if ( $needs_map ) {
			wp_enqueue_media();
			wp_enqueue_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
			wp_enqueue_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		}
		wp_enqueue_script( 'jcr-admin', JCR_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wp-api-fetch' ), self::ver( 'assets/js/admin.js' ), true );
		wp_enqueue_script( 'jcr-timeline', JCR_URL . 'assets/js/admin-calendar.js', array( 'wp-api-fetch' ), self::ver( 'assets/js/admin-calendar.js' ), true );

		$statuses = JCR_Bookings::statuses();
		wp_localize_script(
			'jcr-admin',
			'JCRAdmin',
			array(
				'today'    => jcr_today(),
				'openEnd'  => JCR_OPEN_END,
				'map'      => array(
					'lat'   => (float) jcr_setting( 'map_lat' ),
					'lng'   => (float) jcr_setting( 'map_lng' ),
					'zoom'  => (int) jcr_setting( 'map_zoom' ),
					'tiles' => jcr_setting( 'map_tiles' ),
				),
				'requests' => self::url( 'jcr-requests' ),
				'statuses' => array(
					'blocked'   => $statuses['blocked'],
					'confirmed' => $statuses['confirmed'],
					'pending'   => $statuses['pending'],
				),
				'i18n'     => array(
					'pickPhotos'  => __( 'Choose property photos', 'jc-rentals' ),
					'usePhotos'   => __( 'Add to gallery', 'jc-rentals' ),
					'notFound'    => __( 'Place not found. Try a street or area name, or click the map.', 'jc-rentals' ),
					'saved'       => __( 'Saved', 'jc-rentals' ),
					'error'       => __( 'Something went wrong.', 'jc-rentals' ),
					'confirmDel'  => __( 'Delete this booking/block? This cannot be undone.', 'jc-rentals' ),
					'newBooking'  => __( 'New booking or block', 'jc-rentals' ),
					'editBooking' => __( 'Edit booking', 'jc-rentals' ),
					'property'    => __( 'Property', 'jc-rentals' ),
					'from'        => __( 'From (check-in)', 'jc-rentals' ),
					'to'          => __( 'To (check-out)', 'jc-rentals' ),
					'openEnd'     => __( 'Until further notice (long-term tenant)', 'jc-rentals' ),
					'type'        => __( 'Type', 'jc-rentals' ),
					'guestName'   => __( 'Guest / tenant name', 'jc-rentals' ),
					'email'       => __( 'Email', 'jc-rentals' ),
					'phone'       => __( 'Phone', 'jc-rentals' ),
					'guests'      => __( 'Guests', 'jc-rentals' ),
					'message'     => __( 'Guest message', 'jc-rentals' ),
					'note'        => __( 'Private note', 'jc-rentals' ),
					'save'        => __( 'Save', 'jc-rentals' ),
					'cancel'      => __( 'Cancel', 'jc-rentals' ),
					'delete'      => __( 'Delete', 'jc-rentals' ),
					'approve'     => __( 'Approve booking', 'jc-rentals' ),
					'decline'     => __( 'Decline', 'jc-rentals' ),
					'today'       => __( 'Today', 'jc-rentals' ),
					'add'         => __( '+ Add booking / block', 'jc-rentals' ),
					'hidden'      => __( 'hidden', 'jc-rentals' ),
					'draft'       => __( 'draft', 'jc-rentals' ),
					'noProps'     => __( 'No properties yet. Add one under Properties → Add Property.', 'jc-rentals' ),
					'nights'      => __( 'nights', 'jc-rentals' ),
					'furtherNote' => __( 'until further notice', 'jc-rentals' ),
					'days'        => __( 'days', 'jc-rentals' ),
					'showing'     => __( 'Show', 'jc-rentals' ),
					'blockHint'   => __( 'Tip: drag across days in a row to block them.', 'jc-rentals' ),
					'syncing'     => __( 'Syncing…', 'jc-rentals' ),
					'importing'   => __( 'Importing…', 'jc-rentals' ),
					'rentDay'     => __( 'Rent due on day', 'jc-rentals' ),
					'rentAmount'  => __( 'Rent amount (each month)', 'jc-rentals' ),
					'rentHelp'    => __( 'For tenants paying monthly: shows on the Schedule and in reminders. Leave empty for short stays.', 'jc-rentals' ),
				),
			)
		);
	}

	/* Property list ------------------------------------------------------------ */

	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			if ( 'title' === $k ) {
				$new['jcr_thumb'] = '<span class="screen-reader-text">' . esc_html__( 'Photo', 'jc-rentals' ) . '</span>';
			}
			if ( 'date' === $k ) {
				continue;
			}
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['jcr_price']    = __( 'Price', 'jc-rentals' );
				$new['jcr_status']   = __( 'Availability', 'jc-rentals' );
				$new['jcr_visible']  = __( 'On website', 'jc-rentals' );
				$new['jcr_reduced']  = __( 'Price reduced', 'jc-rentals' );
				$new['jcr_featured'] = __( 'Featured', 'jc-rentals' );
			}
		}
		return $new;
	}

	private static function switch_html( $id, $field, $on, $label ) {
		return '<button type="button" class="jcr-toggle' . ( $on ? ' is-on' : '' ) . '" data-jcr-toggle="' . esc_attr( $field ) . '" data-id="' . (int) $id . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $label ) . '"><span></span></button>';
	}

	public static function column( $col, $id ) {
		switch ( $col ) {
			case 'jcr_thumb':
				$src = get_the_post_thumbnail_url( $id, 'thumbnail' );
				echo $src ? '<img class="jcr-thumb" src="' . esc_url( $src ) . '" alt="">' : '<span class="jcr-thumb jcr-thumb--empty dashicons dashicons-format-image"></span>';
				break;
			case 'jcr_price':
				$p = jcr_property( $id );
				echo $p ? jcr_price_html( $p ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'jcr_status':
				$st = JCR_Bookings::status( $id, jcr_meta( $id, 'purpose', 'rent' ) );
				echo '<span class="jcr-pill jcr-pill--' . esc_attr( $st['code'] ) . '">' . esc_html( $st['label'] ) . '</span>';
				break;
			case 'jcr_visible':
				echo self::switch_html( $id, 'hidden', '1' !== jcr_meta( $id, 'hidden' ), __( 'Show on website', 'jc-rentals' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'jcr_reduced':
				echo self::switch_html( $id, 'reduced', '1' === jcr_meta( $id, 'reduced' ), __( 'Price reduced', 'jc-rentals' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
			case 'jcr_featured':
				echo self::switch_html( $id, 'featured', '1' === jcr_meta( $id, 'featured' ), __( 'Featured', 'jc-rentals' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( JCR_PT !== $post->post_type ) {
			return $actions;
		}
		if ( current_user_can( 'edit_others_posts' ) ) {
			$actions['jcr_calendar'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) . '#jcr_availability' ) . '">' . esc_html__( 'Calendar', 'jc-rentals' ) . '</a>';
		}
		if ( self::can_duplicate( $post->ID ) ) {
			$actions['jcr_duplicate'] = '<a href="' . esc_url( self::duplicate_url( $post->ID ) ) . '" title="' . esc_attr__( 'Make a draft copy of this property to edit', 'jc-rentals' ) . '">' . esc_html__( 'Duplicate', 'jc-rentals' ) . '</a>';
		}
		return $actions;
	}

	/* Duplicate a property ------------------------------------------------------- */

	public static function can_duplicate( $post_id ) {
		$type = get_post_type_object( JCR_PT );
		return $type && current_user_can( 'edit_post', $post_id ) && current_user_can( $type->cap->create_posts );
	}

	public static function duplicate_url( $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'jcr_duplicate',
					'post'   => (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			'jcr_duplicate_' . (int) $post_id
		);
	}

	/**
	 * Creates a draft copy of a property: text, all listing details, photos, map pin, terms and
	 * any Elementor design. Bookings, calendar-sync links, "Featured" and import markers are not copied.
	 *
	 * @return int|WP_Error New post ID.
	 */
	public static function duplicate_property( $source_id ) {
		$src = get_post( $source_id );
		if ( ! $src || JCR_PT !== $src->post_type ) {
			return new WP_Error( 'jcr_missing', __( 'Property not found.', 'jc-rentals' ) );
		}
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => JCR_PT,
					'post_status'    => 'draft',
					/* translators: %s: original property title */
					'post_title'     => sprintf( __( '%s (copy)', 'jc-rentals' ), $src->post_title ),
					'post_content'   => $src->post_content,
					'post_excerpt'   => $src->post_excerpt,
					'menu_order'     => $src->menu_order,
					'post_author'    => get_current_user_id(),
					'comment_status' => $src->comment_status,
					'ping_status'    => $src->ping_status,
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		foreach ( get_object_taxonomies( JCR_PT ) as $tax ) {
			$terms = wp_get_object_terms( $source_id, $tax, array( 'fields' => 'ids' ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $new_id, $terms, $tax );
			}
		}

		$skip = array(
			'_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date',
			'_jcr_legacy_key', '_jcr_legacy_done', '_jcr_ical_import', '_jcr_ical_last', '_jcr_featured',
			'_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_elementor_screenshot',
		);
		foreach ( get_post_meta( $source_id ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		do_action( 'jcr_property_duplicated', $new_id, $source_id );
		return $new_id;
	}

	public static function handle_duplicate() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'jcr_duplicate_' . $id );
		if ( ! self::can_duplicate( $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to duplicate this property.', 'jc-rentals' ) );
		}
		$new_id = self::duplicate_property( $id );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'post'     => $new_id,
					'action'   => 'edit',
					'jcr_msg'  => 'duplicated',
				),
				admin_url( 'post.php' )
			)
		);
		exit;
	}

	/* Booking calendar page ------------------------------------------------------ */

	public static function page_calendar() {
		?>
		<div class="wrap jcr-wrap-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Booking Calendar', 'jc-rentals' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( self::url( 'jcr-requests' ) ); ?>"><?php esc_html_e( 'View requests', 'jc-rentals' ); ?></a>
			<hr class="wp-header-end">
			<p class="description"><?php esc_html_e( 'Every property, day by day. Drag across empty days to block them or add a booking. Click any bar to edit, approve or delete it. Visitors see these dates as unavailable straight away.', 'jc-rentals' ); ?></p>
			<div class="jcr-timeline" data-jcr-timeline data-days="35"></div>
		</div>
		<?php
	}

	/* Requests inbox ------------------------------------------------------------- */

	public static function page_requests() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs = array(
			'open'      => array( __( 'Needs reply', 'jc-rentals' ), array( 'pending', 'inquiry', 'viewing' ) ),
			'confirmed' => array( __( 'Confirmed', 'jc-rentals' ), array( 'confirmed', 'viewing_ok' ) ),
			'closed'    => array( __( 'Declined / handled', 'jc-rentals' ), array( 'declined', 'cancelled', 'archived' ) ),
			'all'       => array( __( 'All', 'jc-rentals' ), array( 'pending', 'inquiry', 'viewing', 'confirmed', 'viewing_ok', 'declined', 'cancelled', 'archived' ) ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'open';
		}
		$rows = JCR_Bookings::query(
			array(
				'status' => $tabs[ $tab ][1],
				'order'  => 'created_at DESC',
				'limit'  => 200,
			)
		);
		$rows = array_values(
			array_filter(
				$rows,
				function ( $r ) {
					return 'website' === $r['source'] || in_array( $r['status'], array( 'pending', 'inquiry', 'viewing' ), true );
				}
			)
		);
		$labels = JCR_Bookings::statuses();
		?>
		<div class="wrap jcr-wrap-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Booking requests & inquiries', 'jc-rentals' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( self::url( 'jcr-calendar' ) ); ?>"><?php esc_html_e( 'Open calendar', 'jc-rentals' ); ?></a>
			<hr class="wp-header-end">
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $t ) : ?>
					<a class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'jcr-requests', array( 'tab' => $key ) ) ); ?>"><?php echo esc_html( $t[0] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( ! $rows ) : ?>
				<div class="jcr-emptybox"><span class="dashicons dashicons-yes-alt"></span><p><?php esc_html_e( 'Nothing here. New requests from the website show up in this list and are emailed to you.', 'jc-rentals' ); ?></p></div>
			<?php else : ?>
				<div class="jcr-requests">
					<?php foreach ( $rows as $r ) : ?>
						<?php
						$p     = jcr_property( $r['property_id'] );
						$phone = preg_replace( '/\D+/', '', $r['guest_phone'] );
						?>
						<div class="jcr-request jcr-request--<?php echo esc_attr( $r['status'] ); ?>">
							<div class="jcr-request__main">
								<div class="jcr-request__top">
									<span class="jcr-pill jcr-pill--<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( isset( $labels[ $r['status'] ] ) ? $labels[ $r['status'] ] : $r['status'] ); ?></span>
									<span class="jcr-request__when"><?php echo esc_html( sprintf( /* translators: %s: time ago */ __( 'received %s ago', 'jc-rentals' ), human_time_diff( strtotime( $r['created_at'] ), current_time( 'timestamp' ) ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp ?></span>
								</div>
								<h3><?php echo esc_html( $r['guest_name'] ); ?> <span>&rarr; <?php echo $p ? '<a href="' . esc_url( get_edit_post_link( $p['id'] ) ) . '">' . esc_html( wp_strip_all_tags( $p['title'] ) ) . '</a>' : esc_html__( '(deleted property)', 'jc-rentals' ); ?></span></h3>
								<p class="jcr-request__dates">
									<?php if ( in_array( $r['status'], array( 'viewing', 'viewing_ok' ), true ) ) : ?>
										<span class="dashicons dashicons-visibility"></span>
										<?php
										/* translators: 1: date 2: time of day */
										echo esc_html( sprintf( __( 'Viewing on %1$s · %2$s', 'jc-rentals' ), jcr_format_date( $r['start_date'], 'l, M j, Y' ), $r['time_slot'] ? jcr_format_time( $r['time_slot'] ) : __( 'any time', 'jc-rentals' ) ) );
										?>
									<?php elseif ( $r['start_date'] ) : ?>
										<span class="dashicons dashicons-calendar-alt"></span>
										<?php echo esc_html( jcr_format_date( $r['start_date'], 'D, M j, Y' ) ); ?>
										<?php if ( $r['end_date'] ) : ?>
											&rarr; <?php echo esc_html( jcr_format_date( $r['end_date'], 'D, M j, Y' ) ); ?>
											<?php if ( $r['nights'] ) : ?>
												<em>(<?php echo esc_html( sprintf( /* translators: %d nights */ _n( '%d night', '%d nights', $r['nights'], 'jc-rentals' ), $r['nights'] ) ); ?>)</em>
											<?php endif; ?>
										<?php endif; ?>
									<?php else : ?>
										<span class="dashicons dashicons-email-alt"></span> <?php esc_html_e( 'General inquiry (no dates)', 'jc-rentals' ); ?>
									<?php endif; ?>
									<?php if ( $r['guests'] ) : ?>
										&nbsp;·&nbsp; <?php echo esc_html( sprintf( /* translators: %d guests */ _n( '%d guest', '%d guests', $r['guests'], 'jc-rentals' ), $r['guests'] ) ); ?>
									<?php endif; ?>
								</p>
								<?php if ( $r['message'] ) : ?>
									<blockquote><?php echo nl2br( esc_html( $r['message'] ) ); ?></blockquote>
								<?php endif; ?>
								<p class="jcr-request__contact">
									<a href="mailto:<?php echo esc_attr( $r['guest_email'] ); ?>"><span class="dashicons dashicons-email"></span><?php echo esc_html( $r['guest_email'] ); ?></a>
									<?php if ( $r['guest_phone'] ) : ?>
										<a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', $r['guest_phone'] ) ); ?>"><span class="dashicons dashicons-phone"></span><?php echo esc_html( $r['guest_phone'] ); ?></a>
										<?php if ( $phone ) : ?><a href="https://wa.me/<?php echo esc_attr( $phone ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-whatsapp"></span>WhatsApp</a><?php endif; ?>
									<?php endif; ?>
								</p>
							</div>
							<div class="jcr-request__actions">
								<?php if ( 'pending' === $r['status'] ) : ?>
									<?php $free = JCR_Bookings::is_available( $r['property_id'], $r['start_date'], $r['end_date'], $r['id'] ); ?>
									<?php if ( ! $free ) : ?>
										<p class="jcr-warn"><?php esc_html_e( 'These dates now overlap another booking.', 'jc-rentals' ); ?></p>
									<?php endif; ?>
									<?php self::action_button( $r['id'], 'confirmed', __( 'Approve & block dates', 'jc-rentals' ), 'button-primary', ! $free ); ?>
									<?php self::action_button( $r['id'], 'declined', __( 'Decline', 'jc-rentals' ), '' ); ?>
								<?php elseif ( 'viewing' === $r['status'] ) : ?>
									<?php self::action_button( $r['id'], 'viewing_ok', __( 'Confirm viewing', 'jc-rentals' ), 'button-primary' ); ?>
									<?php self::action_button( $r['id'], 'archived', __( 'Mark as handled', 'jc-rentals' ), '' ); ?>
								<?php elseif ( in_array( $r['status'], array( 'inquiry', 'viewing_ok' ), true ) ) : ?>
									<?php self::action_button( $r['id'], 'archived', __( 'Mark as handled', 'jc-rentals' ), 'viewing_ok' === $r['status'] ? '' : 'button-primary' ); ?>
								<?php elseif ( 'confirmed' === $r['status'] ) : ?>
									<?php self::action_button( $r['id'], 'cancelled', __( 'Cancel booking', 'jc-rentals' ), '' ); ?>
								<?php endif; ?>
								<?php self::action_button( $r['id'], 'delete', __( 'Delete', 'jc-rentals' ), 'button-link-delete' ); ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function action_button( $id, $do, $label, $class, $disabled = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo 'delete' === $do ? ' onsubmit="return confirm(\'' . esc_js( __( 'Delete this request permanently?', 'jc-rentals' ) ) . '\')"' : ''; ?>>
			<?php wp_nonce_field( 'jcr_request_' . $id ); ?>
			<input type="hidden" name="action" value="jcr_request_action">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
			<button type="submit" class="button <?php echo esc_attr( $class ); ?>"<?php disabled( $disabled ); ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function handle_request_action() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'jcr_request_' . $id );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jc-rentals' ) );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$back = wp_get_referer() ? wp_get_referer() : self::url( 'jcr-requests' );
		$back = remove_query_arg( array( 'jcr_msg', 'jcr_err' ), $back );
		if ( 'delete' === $do ) {
			JCR_Bookings::delete( $id );
			wp_safe_redirect( add_query_arg( 'jcr_msg', 'deleted', $back ) );
			exit;
		}
		if ( ! in_array( $do, array( 'confirmed', 'declined', 'archived', 'cancelled', 'viewing_ok' ), true ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$res = JCR_Bookings::update( $id, array( 'status' => $do ) );
		if ( is_wp_error( $res ) ) {
			wp_safe_redirect( add_query_arg( 'jcr_err', rawurlencode( $res->get_error_message() ), $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'jcr_msg', $do, $back ) );
		exit;
	}

	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['jcr_err'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['jcr_err'] ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['jcr_msg'] ) ) {
			$msgs = array(
				'confirmed' => __( 'Booking approved. The dates are now blocked on the website and the guest has been emailed.', 'jc-rentals' ),
				'declined'  => __( 'Request declined. The guest has been emailed.', 'jc-rentals' ),
				'archived'  => __( 'Marked as handled.', 'jc-rentals' ),
				'viewing_ok' => __( 'Viewing confirmed. The visitor has been emailed.', 'jc-rentals' ),
				'cancelled' => __( 'Booking cancelled. The dates are free again.', 'jc-rentals' ),
				'deleted'   => __( 'Deleted.', 'jc-rentals' ),
				'imported'  => __( 'Import finished.', 'jc-rentals' ),
				'pages'     => __( 'Starter pages and menu created.', 'jc-rentals' ),
				'duplicated' => __( 'Copy created as a draft. Change what is different (title, price, photos, map pin…), then click Publish. Its booking calendar starts empty.', 'jc-rentals' ),
				'hours'        => __( 'Viewing hours saved.', 'jc-rentals' ),
				'reminders'    => __( 'Reminder settings saved.', 'jc-rentals' ),
				'digest_sent'  => __( 'Test summary sent. Check your inbox (and spam folder).', 'jc-rentals' ),
			);
			$key  = sanitize_key( $_GET['jcr_msg'] );
			if ( 'digest_failed' === $key ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The test email could not be sent. Check the email address, and that this site can send email (an SMTP plugin is often needed).', 'jc-rentals' ) . '</p></div>';
			}
			if ( isset( $msgs[ $key ] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $key ] ) . '</p></div>';
			}
		}
		// phpcs:enable
	}

	/* Settings ------------------------------------------------------------------- */

	public static function register_settings() {
		register_setting(
			'jcr_settings_group',
			'jcr_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);
	}

	public static function sanitize_settings( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		foreach ( jcr_setting_defaults() as $k => $default ) {
			$v = isset( $in[ $k ] ) ? $in[ $k ] : '';
			switch ( $k ) {
				case 'notify_email':
				case 'email':
					$out[ $k ] = sanitize_email( $v );
					break;
				case 'map_lat':
				case 'map_lng':
					$out[ $k ] = is_numeric( $v ) ? (string) (float) $v : $default;
					break;
				case 'map_zoom':
					$out[ $k ] = (string) max( 3, min( 19, absint( $v ) ) );
					break;
				case 'map_tiles':
					$out[ $k ] = $v ? esc_url_raw( $v, array( 'https' ) ) : $default;
					$out[ $k ] = str_replace( array( '%7B', '%7D' ), array( '{', '}' ), $out[ $k ] );
					break;
				case 'map_attribution':
					$out[ $k ] = wp_kses( $v, array( 'a' => array( 'href' => array() ) ) );
					break;
				case 'success_message':
				case 'booking_note':
					$out[ $k ] = sanitize_textarea_field( $v );
					break;
				case 'email_guest_updates':
					$out[ $k ] = empty( $v ) ? '0' : '1';
					break;
				default:
					$out[ $k ] = sanitize_text_field( $v );
			}
		}
		return $out;
	}

	public static function page_settings() {
		$s     = jcr_settings();
		$field = function ( $key, $label, $type = 'text', $help = '' ) use ( $s ) {
			echo '<tr><th scope="row"><label for="jcr_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'textarea' === $type ) {
				echo '<textarea class="large-text" rows="3" id="jcr_' . esc_attr( $key ) . '" name="jcr_settings[' . esc_attr( $key ) . ']">' . esc_textarea( $s[ $key ] ) . '</textarea>';
			} elseif ( 'checkbox' === $type ) {
				echo '<label><input type="checkbox" id="jcr_' . esc_attr( $key ) . '" name="jcr_settings[' . esc_attr( $key ) . ']" value="1" ' . checked( $s[ $key ], '1', false ) . '> ' . esc_html( $help ) . '</label>';
				$help = '';
			} else {
				echo '<input class="regular-text" type="' . esc_attr( $type ) . '" id="jcr_' . esc_attr( $key ) . '" name="jcr_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '">';
			}
			if ( $help ) {
				echo '<p class="description">' . esc_html( $help ) . '</p>';
			}
			echo '</td></tr>';
		};
		$imported = (int) get_option( 'jcr_legacy_imported', 0 );
		?>
		<div class="wrap jcr-wrap-admin">
			<h1><?php esc_html_e( 'Rental settings', 'jc-rentals' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'jcr_settings_group' ); ?>
				<h2><?php esc_html_e( 'Contact & notifications', 'jc-rentals' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$field( 'business_name', __( 'Business name', 'jc-rentals' ) );
					$field( 'notify_email', __( 'Send booking requests to', 'jc-rentals' ), 'email', __( 'New requests and inquiries are emailed here.', 'jc-rentals' ) );
					$field( 'email', __( 'Public email', 'jc-rentals' ), 'email' );
					$field( 'phone', __( 'Phone', 'jc-rentals' ) );
					$field( 'phone_alt', __( 'Second phone', 'jc-rentals' ) );
					$field( 'whatsapp', __( 'WhatsApp number', 'jc-rentals' ), 'text', __( 'Country code + number, digits only, e.g. 5016103398. Used for all "WhatsApp" buttons.', 'jc-rentals' ) );
					$field( 'email_guest_updates', __( 'Guest emails', 'jc-rentals' ), 'checkbox', __( 'Email guests automatically when you approve or decline their request', 'jc-rentals' ) );
					?>
				</table>
				<h2><?php esc_html_e( 'Booking', 'jc-rentals' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$field( 'currency', __( 'Default currency', 'jc-rentals' ), 'text', __( 'e.g. BZ$ or US$. Each property can override this.', 'jc-rentals' ) );
					$field( 'booking_note', __( 'Note under the booking button', 'jc-rentals' ), 'textarea' );
					$field( 'success_message', __( 'Message after a request is sent', 'jc-rentals' ), 'textarea' );
					?>
				</table>
				<h2><?php esc_html_e( 'Map', 'jc-rentals' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$field( 'map_lat', __( 'Default centre latitude', 'jc-rentals' ) );
					$field( 'map_lng', __( 'Default centre longitude', 'jc-rentals' ) );
					$field( 'map_zoom', __( 'Default zoom', 'jc-rentals' ), 'number' );
					$field( 'map_tiles', __( 'Map tiles URL', 'jc-rentals' ), 'url', __( 'Advanced. Leave as is to use OpenStreetMap.', 'jc-rentals' ) );
					$field( 'map_attribution', __( 'Map credit', 'jc-rentals' ) );
					?>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Bring over listings from the old website', 'jc-rentals' ); ?></h2>
			<p><?php esc_html_e( 'Imports the listings from jcpropertiesbelize.com with their photos, descriptions, features and map pins (12 in total: Casa Franco is split into its 3 bookable units). Listings that were already imported are skipped, so it is safe to run again.', 'jc-rentals' ); ?></p>
			<?php if ( $imported ) : ?>
				<p><strong><?php echo esc_html( sprintf( /* translators: %d: number */ __( '%d listings imported so far.', 'jc-rentals' ), $imported ) ); ?></strong></p>
			<?php endif; ?>
			<div class="jcr-import" data-jcr-import>
				<button type="button" class="button button-primary"><?php esc_html_e( 'Import old listings', 'jc-rentals' ); ?></button>
				<div class="jcr-import__bar" hidden><span></span></div>
				<p class="jcr-import__status"></p>
			</div>

			<h2><?php esc_html_e( 'Starter pages', 'jc-rentals' ); ?></h2>
			<p><?php esc_html_e( 'Creates Home, About and Contact pages (if missing), sets Home as the front page and builds the main menu.', 'jc-rentals' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'jcr_starter_pages' ); ?>
				<input type="hidden" name="action" value="jcr_starter_pages">
				<?php submit_button( __( 'Create starter pages', 'jc-rentals' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Shortcodes', 'jc-rentals' ); ?></h2>
			<p><?php esc_html_e( 'Use these in any page (or the matching "JC" widgets in Elementor):', 'jc-rentals' ); ?></p>
			<table class="widefat striped jcr-codes">
				<tbody>
					<tr><td><code>[jcr_explore]</code></td><td><?php esc_html_e( 'Search bar, property list and map together (Airbnb-style).', 'jc-rentals' ); ?></td></tr>
					<tr><td><code>[jcr_search]</code></td><td><?php esc_html_e( 'Just the search bar.', 'jc-rentals' ); ?></td></tr>
					<tr><td><code>[jcr_properties limit="6" featured="yes"]</code></td><td><?php esc_html_e( 'A grid of property cards. Also: type="house" area="las-flores" columns="3".', 'jc-rentals' ); ?></td></tr>
					<tr><td><code>[jcr_map height="500"]</code></td><td><?php esc_html_e( 'Map of all properties with "Book" buttons in the pop-ups.', 'jc-rentals' ); ?></td></tr>
					<tr><td><code>[jcr_booking id="123"]</code> <code>[jcr_calendar id="123"]</code></td><td><?php esc_html_e( 'Booking box / availability calendar for one property.', 'jc-rentals' ); ?></td></tr>
					<tr><td><code>[jcr_contact_form]</code></td><td><?php esc_html_e( 'Contact form that emails you.', 'jc-rentals' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* Dashboard ------------------------------------------------------------------- */

	public static function dashboard_widget() {
		if ( current_user_can( 'edit_others_posts' ) ) {
			wp_add_dashboard_widget( 'jcr_dashboard', __( 'Rentals at a glance', 'jc-rentals' ), array( __CLASS__, 'render_dashboard' ) );
		}
	}

	public static function render_dashboard() {
		$open     = JCR_Bookings::count_open_requests();
		$today    = jcr_today();
		$upcoming = array_slice( JCR_Schedule::events( $today, jcr_add_days( $today, 14 ) ), 0, 8 );
		$props    = wp_count_posts( JCR_PT );
		?>
		<div class="jcr-dash">
			<div class="jcr-dash__stats">
				<a href="<?php echo esc_url( self::url( 'jcr-requests' ) ); ?>" class="<?php echo $open ? 'is-hot' : ''; ?>"><strong><?php echo (int) $open; ?></strong><span><?php esc_html_e( 'requests to answer', 'jc-rentals' ); ?></span></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . JCR_PT ) ); ?>"><strong><?php echo (int) ( isset( $props->publish ) ? $props->publish : 0 ); ?></strong><span><?php esc_html_e( 'published properties', 'jc-rentals' ); ?></span></a>
			</div>
			<h4><?php esc_html_e( 'Next 14 days', 'jc-rentals' ); ?></h4>
			<?php if ( $upcoming ) : ?>
				<ul class="jcr-dash__list">
					<?php foreach ( $upcoming as $e ) : ?>
						<li><span class="jcr-dot jcr-ev--<?php echo esc_attr( $e['type'] ); ?>"></span><strong><?php echo esc_html( jcr_format_date( $e['date'], 'M j' ) ); ?></strong> &middot; <a href="<?php echo esc_url( $e['url'] ); ?>"><?php echo esc_html( JCR_Schedule::event_text( $e ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing scheduled in the next two weeks.', 'jc-rentals' ); ?></p>
			<?php endif; ?>
			<p><a class="button button-primary" href="<?php echo esc_url( self::url( 'jcr-schedule' ) ); ?>"><?php esc_html_e( 'Open schedule', 'jc-rentals' ); ?></a> <a class="button" href="<?php echo esc_url( self::url( 'jcr-calendar' ) ); ?>"><?php esc_html_e( 'Booking calendar', 'jc-rentals' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . JCR_PT ) ); ?>"><?php esc_html_e( 'Add property', 'jc-rentals' ); ?></a></p>
		</div>
		<?php
	}
}
