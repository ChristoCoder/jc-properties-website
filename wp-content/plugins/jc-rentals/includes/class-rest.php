<?php
/**
 * REST API: public availability/search/requests + admin calendar endpoints.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Rest {

	const NS = 'jcr/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$public = '__return_true';

		register_rest_route( self::NS, '/availability/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'availability' ),
			'permission_callback' => $public,
		) );
		register_rest_route( self::NS, '/search', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'search' ),
			'permission_callback' => $public,
		) );
		register_rest_route( self::NS, '/request', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'request' ),
			'permission_callback' => $public,
		) );
		register_rest_route( self::NS, '/viewing-slots/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'viewing_slots' ),
			'permission_callback' => $public,
		) );
		register_rest_route( self::NS, '/viewing', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'viewing' ),
			'permission_callback' => $public,
		) );
		register_rest_route( self::NS, '/contact', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'contact' ),
			'permission_callback' => $public,
		) );

		// Admin.
		register_rest_route( self::NS, '/admin/calendar', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'admin_calendar' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
		) );
		register_rest_route( self::NS, '/admin/bookings', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'admin_create' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
		) );
		register_rest_route( self::NS, '/admin/bookings/(?P<id>\d+)', array(
			array(
				'methods'             => 'POST, PUT, PATCH',
				'callback'            => array( __CLASS__, 'admin_update' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'admin_delete' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
		) );
		register_rest_route( self::NS, '/admin/toggle/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'admin_toggle' ),
			'permission_callback' => function ( $req ) {
				return current_user_can( 'edit_post', (int) $req['id'] );
			},
		) );
		register_rest_route( self::NS, '/admin/import', array(
			'methods'             => 'POST',
			'callback'            => array( 'JCR_Importer', 'rest_step' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		) );
		register_rest_route( self::NS, '/admin/ical-sync/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => function ( $req ) {
				return JCR_Ical::sync_property( (int) $req['id'] );
			},
			'permission_callback' => function ( $req ) {
				return current_user_can( 'edit_post', (int) $req['id'] );
			},
		) );
	}

	public static function can_manage() {
		return current_user_can( 'edit_others_posts' );
	}

	/** Published + not hidden (or the current user can edit it). */
	private static function public_property( $id ) {
		$post = get_post( $id );
		if ( ! $post || JCR_PT !== $post->post_type ) {
			return false;
		}
		if ( current_user_can( 'edit_post', $id ) ) {
			return true;
		}
		return 'publish' === $post->post_status && '1' !== jcr_meta( $id, 'hidden' );
	}

	/* Public -------------------------------------------------------------- */

	public static function availability( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! self::public_property( $id ) ) {
			return new WP_Error( 'jcr_not_found', __( 'Property not found.', 'jc-rentals' ), array( 'status' => 404 ) );
		}
		$p = jcr_property( $id );
		return array(
			'id'       => $id,
			'today'    => jcr_today(),
			'booked'   => JCR_Bookings::public_ranges( $id ),
			'min_stay' => $p['min_stay'],
			'status'   => JCR_Bookings::status( $id, $p['purpose'] ),
		);
	}

	public static function search( WP_REST_Request $req ) {
		$props = jcr_get_properties(
			array(
				'checkin'  => (string) $req->get_param( 'checkin' ),
				'checkout' => (string) $req->get_param( 'checkout' ),
				'guests'   => absint( $req->get_param( 'guests' ) ),
				'area'     => sanitize_title( (string) $req->get_param( 'area' ) ),
				'type'     => sanitize_title( (string) $req->get_param( 'type' ) ),
			)
		);
		return array( 'ids' => wp_list_pluck( $props, 'id' ) );
	}

	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
	}

	/** Simple per-IP throttle: max $max submissions per 10 minutes. */
	private static function throttled( $bucket, $max = 6 ) {
		$key   = 'jcr_rl_' . $bucket . '_' . md5( self::client_ip() );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return true;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	private static function spam_check( WP_REST_Request $req ) {
		if ( '' !== trim( (string) $req->get_param( 'website' ) ) ) {
			return 'bot';
		}
		$elapsed = (int) $req->get_param( 'elapsed' );
		if ( $elapsed > 0 && $elapsed < 2 ) {
			return 'bot';
		}
		return '';
	}

	public static function request( WP_REST_Request $req ) {
		if ( self::spam_check( $req ) ) {
			return array( 'ok' => true, 'message' => jcr_setting( 'success_message' ) );
		}
		if ( self::throttled( 'req' ) ) {
			return new WP_Error( 'jcr_slow', __( 'Too many requests. Please wait a few minutes or contact us on WhatsApp.', 'jc-rentals' ), array( 'status' => 429 ) );
		}

		$pid = absint( $req->get_param( 'property_id' ) );
		if ( ! $pid || ! self::public_property( $pid ) ) {
			return new WP_Error( 'jcr_not_found', __( 'Property not found.', 'jc-rentals' ), array( 'status' => 404 ) );
		}
		$p     = jcr_property( $pid );
		$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'jcr_fields', __( 'Please enter your name and a valid email address.', 'jc-rentals' ), array( 'status' => 400 ) );
		}

		$checkin  = jcr_date( (string) $req->get_param( 'checkin' ) );
		$checkout = jcr_date( (string) $req->get_param( 'checkout' ) );
		$status   = 'pending';

		if ( 'sale' === $p['purpose'] || ! $checkin || ! $checkout ) {
			$status   = 'inquiry';
			$checkout = $checkin ? $checkout : '';
		} else {
			$today = jcr_today();
			if ( $checkin < $today ) {
				return new WP_Error( 'jcr_dates', __( 'Please choose dates in the future.', 'jc-rentals' ), array( 'status' => 400 ) );
			}
			if ( $checkout <= $checkin ) {
				return new WP_Error( 'jcr_dates', __( 'Check-out must be after check-in.', 'jc-rentals' ), array( 'status' => 400 ) );
			}
			// Month/year stays are booked in calendar months, so a 1-month stay can be 28–31 nights.
			$min_nights = in_array( $p['period'], array( 'month', 'year' ), true ) ? max( 1, $p['min_stay'] - 3 ) : $p['min_stay'];
			if ( jcr_nights( $checkin, $checkout ) < $min_nights ) {
				/* translators: %d: nights */
				return new WP_Error( 'jcr_dates', sprintf( __( 'The minimum stay is %d nights.', 'jc-rentals' ), $p['min_stay'] ), array( 'status' => 400 ) );
			}
			if ( ! JCR_Bookings::is_available( $pid, $checkin, $checkout ) ) {
				return new WP_Error( 'jcr_conflict', __( 'Sorry, some of those dates were just booked. Please choose different dates.', 'jc-rentals' ), array( 'status' => 409 ) );
			}
		}

		$id = JCR_Bookings::create(
			array(
				'property_id' => $pid,
				'start_date'  => $checkin,
				'end_date'    => $checkout,
				'status'      => $status,
				'source'      => 'website',
				'guest_name'  => $name,
				'guest_email' => $email,
				'guest_phone' => (string) $req->get_param( 'phone' ),
				'guests'      => absint( $req->get_param( 'guests' ) ),
				'message'     => (string) $req->get_param( 'message' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		JCR_Emails::new_request( $id );

		return array(
			'ok'      => true,
			'id'      => $id,
			'message' => jcr_setting( 'success_message' ),
		);
	}

	/** Open viewing times for a property: { slot: minutes, days: { 'Y-m-d': [ { t, label } ] } }. */
	public static function viewing_slots( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! self::public_property( $id ) ) {
			return new WP_Error( 'jcr_not_found', __( 'Property not found.', 'jc-rentals' ), array( 'status' => 404 ) );
		}
		$p    = jcr_property( $id );
		$days = array();
		if ( jcr_viewing_allowed( JCR_Bookings::status( $id, $p['purpose'] ) ) ) {
			foreach ( JCR_Viewings::slots( $id ) as $date => $times ) {
				$days[ $date ] = array_map(
					function ( $t ) {
						return array(
							't'     => $t,
							'label' => jcr_format_time( $t ),
						);
					},
					$times
				);
			}
		}
		$s = JCR_Viewings::settings();
		return array(
			'slot'    => (int) $s['slot'],
			'horizon' => (int) $s['horizon'],
			'days'    => $days,
		);
	}

	/** A request to see the home in person (only for homes nobody is staying in right now). */
	public static function viewing( WP_REST_Request $req ) {
		if ( self::spam_check( $req ) ) {
			return array( 'ok' => true, 'message' => __( 'Thanks! We will be in touch to confirm your viewing.', 'jc-rentals' ) );
		}
		if ( self::throttled( 'view' ) ) {
			return new WP_Error( 'jcr_slow', __( 'Too many requests. Please wait a few minutes or contact us on WhatsApp.', 'jc-rentals' ), array( 'status' => 429 ) );
		}
		$pid = absint( $req->get_param( 'property_id' ) );
		if ( ! $pid || ! self::public_property( $pid ) ) {
			return new WP_Error( 'jcr_not_found', __( 'Property not found.', 'jc-rentals' ), array( 'status' => 404 ) );
		}
		$p      = jcr_property( $pid );
		$status = JCR_Bookings::status( $pid, $p['purpose'] );
		if ( ! jcr_viewing_allowed( $status ) ) {
			return new WP_Error( 'jcr_occupied', __( 'This home is occupied right now, so viewings are not available. Send us a message instead.', 'jc-rentals' ), array( 'status' => 409 ) );
		}
		$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		$phone = sanitize_text_field( (string) $req->get_param( 'phone' ) );
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'jcr_fields', __( 'Please enter your name and a valid email address.', 'jc-rentals' ), array( 'status' => 400 ) );
		}
		$date  = jcr_date( (string) $req->get_param( 'date' ) );
		$time  = sanitize_text_field( (string) $req->get_param( 'time' ) );
		$today = jcr_today();
		if ( ! $date || $date < $today || $date > jcr_add_days( $today, 365 ) ) {
			return new WP_Error( 'jcr_dates', __( 'Please choose a day from today onwards.', 'jc-rentals' ), array( 'status' => 400 ) );
		}
		if ( 'rent' === $p['purpose'] && ! JCR_Bookings::is_available( $pid, $date, jcr_add_days( $date, 1 ) ) ) {
			return new WP_Error( 'jcr_conflict', __( 'Guests are staying there that day. Please choose another day.', 'jc-rentals' ), array( 'status' => 409 ) );
		}
		if ( ! JCR_Viewings::is_time( $time ) || ! JCR_Viewings::is_open( $pid, $date, $time ) ) {
			return new WP_Error( 'jcr_slot', __( 'Sorry, that time is no longer available. Please pick another time.', 'jc-rentals' ), array( 'status' => 409 ) );
		}
		$id    = JCR_Bookings::create(
			array(
				'property_id' => $pid,
				'start_date'  => $date,
				'status'      => 'viewing',
				'source'      => 'website',
				'guest_name'  => $name,
				'guest_email' => $email,
				'guest_phone' => $phone,
				'time_slot'   => $time,
				'message'     => (string) $req->get_param( 'message' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		JCR_Emails::new_request( $id );
		return array(
			'ok'      => true,
			'id'      => $id,
			'message' => __( "Thanks! We've received your viewing request and will confirm the time by phone, WhatsApp or email.", 'jc-rentals' ),
		);
	}

	public static function contact( WP_REST_Request $req ) {
		if ( self::spam_check( $req ) ) {
			return array( 'ok' => true );
		}
		if ( self::throttled( 'contact', 5 ) ) {
			return new WP_Error( 'jcr_slow', __( 'Too many messages. Please wait a few minutes.', 'jc-rentals' ), array( 'status' => 429 ) );
		}
		$data = array(
			'name'    => sanitize_text_field( (string) $req->get_param( 'name' ) ),
			'email'   => sanitize_email( (string) $req->get_param( 'email' ) ),
			'phone'   => sanitize_text_field( (string) $req->get_param( 'phone' ) ),
			'topic'   => sanitize_text_field( (string) $req->get_param( 'topic' ) ),
			'message' => sanitize_textarea_field( (string) $req->get_param( 'message' ) ),
		);
		if ( ! $data['name'] || ! is_email( $data['email'] ) || ! $data['message'] ) {
			return new WP_Error( 'jcr_fields', __( 'Please fill in your name, email and message.', 'jc-rentals' ), array( 'status' => 400 ) );
		}
		JCR_Emails::contact( $data );
		return array(
			'ok'      => true,
			'message' => __( 'Thanks! Your message has been sent. We will get back to you shortly.', 'jc-rentals' ),
		);
	}

	/* Admin --------------------------------------------------------------- */

	private static function admin_booking_out( $b ) {
		$b['edit_url'] = get_edit_post_link( $b['property_id'], 'raw' );
		return $b;
	}

	public static function admin_calendar( WP_REST_Request $req ) {
		$from = jcr_date( (string) $req->get_param( 'from' ) );
		$from = $from ? $from : jcr_today();
		$to   = jcr_date( (string) $req->get_param( 'to' ) );
		$to   = ( $to && $to > $from ) ? $to : jcr_add_days( $from, 42 );

		$q = array(
			'post_type'      => JCR_PT,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'no_found_rows'  => true,
		);
		$only = absint( $req->get_param( 'property' ) );
		if ( $only ) {
			$q['post__in'] = array( $only );
		}
		$props = array();
		foreach ( get_posts( $q ) as $post ) {
			$props[] = array(
				'id'      => $post->ID,
				'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'hidden'  => '1' === jcr_meta( $post->ID, 'hidden' ),
				'status'  => $post->post_status,
				'period'  => jcr_meta( $post->ID, 'period', 'month' ),
				'purpose' => jcr_meta( $post->ID, 'purpose', 'rent' ),
				'thumb'   => get_the_post_thumbnail_url( $post, 'thumbnail' ),
				'edit'    => get_edit_post_link( $post->ID, 'raw' ),
				'view'    => get_permalink( $post ),
			);
		}

		$bookings = JCR_Bookings::query(
			array(
				'property' => wp_list_pluck( $props, 'id' ),
				'from'     => $from,
				'to'       => $to,
				'status'   => array( 'pending', 'confirmed', 'blocked' ),
			)
		);

		return array(
			'from'       => $from,
			'to'         => $to,
			'today'      => jcr_today(),
			'open_end'   => JCR_OPEN_END,
			'properties' => $props,
			'bookings'   => array_map( array( __CLASS__, 'admin_booking_out' ), $bookings ),
		);
	}

	private static function booking_payload( WP_REST_Request $req ) {
		$fields = array( 'property_id', 'start_date', 'end_date', 'status', 'guest_name', 'guest_email', 'guest_phone', 'guests', 'message', 'admin_note', 'open_end', 'rent_day', 'rent_amount' );
		$data   = array();
		$json   = $req->get_json_params();
		$params = is_array( $json ) && $json ? $json : $req->get_body_params();
		foreach ( $fields as $f ) {
			if ( array_key_exists( $f, $params ) ) {
				$data[ $f ] = $params[ $f ];
			}
		}
		if ( isset( $data['open_end'] ) ) {
			$data['open_end'] = filter_var( $data['open_end'], FILTER_VALIDATE_BOOLEAN );
		}
		return $data;
	}

	public static function admin_create( WP_REST_Request $req ) {
		$data           = self::booking_payload( $req );
		$data['source'] = 'admin';
		if ( empty( $data['status'] ) ) {
			$data['status'] = 'blocked';
		}
		$id = JCR_Bookings::create( $data );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		return self::admin_booking_out( JCR_Bookings::get( $id ) );
	}

	public static function admin_update( WP_REST_Request $req ) {
		$id  = (int) $req['id'];
		$res = JCR_Bookings::update( $id, self::booking_payload( $req ) );
		if ( is_wp_error( $res ) ) {
			$res->add_data( array( 'status' => 400 ) );
			return $res;
		}
		return self::admin_booking_out( JCR_Bookings::get( $id ) );
	}

	public static function admin_delete( WP_REST_Request $req ) {
		return array( 'deleted' => JCR_Bookings::delete( (int) $req['id'] ) );
	}

	public static function admin_toggle( WP_REST_Request $req ) {
		$id    = (int) $req['id'];
		$field = sanitize_key( (string) $req->get_param( 'field' ) );
		if ( JCR_PT !== get_post_type( $id ) || ! in_array( $field, array( 'hidden', 'reduced', 'featured' ), true ) ) {
			return new WP_Error( 'jcr_bad', __( 'Invalid request.', 'jc-rentals' ), array( 'status' => 400 ) );
		}
		$value = $req->get_param( 'value' );
		$on    = null === $value ? '1' !== jcr_meta( $id, $field ) : filter_var( $value, FILTER_VALIDATE_BOOLEAN );
		update_post_meta( $id, '_jcr_' . $field, $on ? '1' : '0' );
		return array(
			'id'    => $id,
			'field' => $field,
			'value' => $on,
		);
	}
}
