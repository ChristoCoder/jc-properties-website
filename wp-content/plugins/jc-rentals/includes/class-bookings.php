<?php
/**
 * Booking / availability storage.
 *
 * Each row covers the nights from start_date up to (not including) end_date,
 * so a stay of Mar 1 -> Mar 4 occupies the nights of Mar 1, 2 and 3 and another
 * guest can check in on Mar 4.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Bookings {

	/** Statuses that make dates unavailable. */
	const BLOCKING = array( 'confirmed', 'blocked' );

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'jcr_bookings';
	}

	public static function statuses() {
		return array(
			'pending'   => __( 'Request (needs reply)', 'jc-rentals' ),
			'confirmed' => __( 'Confirmed booking', 'jc-rentals' ),
			'blocked'   => __( 'Blocked / unavailable', 'jc-rentals' ),
			'inquiry'   => __( 'Inquiry', 'jc-rentals' ),
			'viewing'   => __( 'Viewing request', 'jc-rentals' ),
			'viewing_ok' => __( 'Viewing confirmed', 'jc-rentals' ),
			'declined'  => __( 'Declined', 'jc-rentals' ),
			'cancelled' => __( 'Cancelled', 'jc-rentals' ),
			'archived'  => __( 'Handled', 'jc-rentals' ),
		);
	}

	public static function maybe_install() {
		if ( get_option( 'jcr_db_version' ) !== JCR_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  property_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start_date date DEFAULT NULL,
  end_date date DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  source varchar(20) NOT NULL DEFAULT 'website',
  guest_name varchar(190) NOT NULL DEFAULT '',
  guest_email varchar(190) NOT NULL DEFAULT '',
  guest_phone varchar(60) NOT NULL DEFAULT '',
  guests smallint(5) unsigned NOT NULL DEFAULT 0,
  time_slot varchar(40) NOT NULL DEFAULT '',
  rent_day tinyint(3) unsigned NOT NULL DEFAULT 0,
  rent_amount varchar(40) NOT NULL DEFAULT '',
  message text,
  admin_note text,
  external_uid varchar(255) NOT NULL DEFAULT '',
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY property_dates (property_id,start_date,end_date),
  KEY status (status)
) {$collate};";
		dbDelta( $sql );
		update_option( 'jcr_db_version', JCR_DB_VERSION );
	}

	/* Reading ------------------------------------------------------------- */

	private static function normalize( $row ) {
		$row['id']          = (int) $row['id'];
		$row['property_id'] = (int) $row['property_id'];
		$row['guests']      = (int) $row['guests'];
		$row['rent_day']    = isset( $row['rent_day'] ) ? (int) $row['rent_day'] : 0;
		$row['rent_amount'] = isset( $row['rent_amount'] ) ? (string) $row['rent_amount'] : '';
		$row['time_slot']   = isset( $row['time_slot'] ) ? (string) $row['time_slot'] : '';
		$row['open_end']    = ! empty( $row['end_date'] ) && $row['end_date'] >= JCR_OPEN_END;
		$row['nights']      = ( $row['start_date'] && $row['end_date'] && ! $row['open_end'] ) ? jcr_nights( $row['start_date'], $row['end_date'] ) : 0;
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * @param array $args property (int|int[]), from + to (overlap window), status (string[]), source, order, limit.
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$a = wp_parse_args(
			$args,
			array(
				'property' => 0,
				'from'     => '',
				'to'       => '',
				'status'   => array(),
				'source'   => '',
				'order'    => 'start_date ASC',
				'limit'    => 0,
			)
		);

		$where  = array( '1=1' );
		$params = array();
		if ( $a['property'] ) {
			$ids = array_filter( array_map( 'absint', (array) $a['property'] ) );
			if ( ! $ids ) {
				return array();
			}
			$where[] = 'property_id IN (' . implode( ',', $ids ) . ')';
		}
		if ( $a['from'] && $a['to'] ) {
			$where[]  = 'start_date < %s AND end_date > %s';
			$params[] = $a['to'];
			$params[] = $a['from'];
		}
		if ( $a['status'] ) {
			$st       = array_values( (array) $a['status'] );
			$where[]  = 'status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ')';
			$params   = array_merge( $params, $st );
		}
		if ( $a['source'] ) {
			$where[]  = 'source = %s';
			$params[] = $a['source'];
		}
		$orders = array( 'start_date ASC', 'start_date DESC', 'created_at DESC', 'id DESC' );
		$order  = in_array( $a['order'], $orders, true ) ? $a['order'] : 'start_date ASC';

		$sql = 'SELECT * FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $order;
		if ( $a['limit'] ) {
			$sql .= ' LIMIT ' . (int) $a['limit'];
		}
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map( array( __CLASS__, 'normalize' ), $rows ? $rows : array() );
	}

	/** Booked/blocked ranges for the public calendar: [[start, end], ...] (end = check-out day). */
	public static function public_ranges( $property_id ) {
		$from = jcr_add_days( jcr_today(), -1 );
		// Far enough ahead for the longest lease we offer (5 years, starting up to 18 months out).
		$to   = jcr_add_days( jcr_today(), 2400 );
		$out  = array();
		foreach ( self::query( array( 'property' => $property_id, 'from' => $from, 'to' => $to, 'status' => self::BLOCKING ) ) as $r ) {
			$out[] = array( $r['start_date'], $r['end_date'] );
		}
		return $out;
	}

	/** IDs of blocking bookings that overlap the given stay. */
	public static function conflicts( $property_id, $start, $end, $exclude_id = 0 ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT id FROM ' . self::table() . " WHERE property_id = %d AND status IN ('confirmed','blocked') AND start_date < %s AND end_date > %s AND id <> %d", // phpcs:ignore WordPress.DB
			$property_id,
			$end,
			$start,
			$exclude_id
		);
		return array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB
	}

	public static function is_available( $property_id, $start, $end, $exclude_id = 0 ) {
		return ! self::conflicts( $property_id, $start, $end, $exclude_id );
	}

	/** Filters a list of property IDs down to those free for the whole stay. */
	public static function available_ids( $ids, $start, $end ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', (array) $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$sql  = $wpdb->prepare(
			'SELECT DISTINCT property_id FROM ' . self::table() . " WHERE status IN ('confirmed','blocked') AND start_date < %s AND end_date > %s AND property_id IN (" . implode( ',', $ids ) . ')', // phpcs:ignore WordPress.DB
			$end,
			$start
		);
		$busy = array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB
		return array_values( array_diff( $ids, $busy ) );
	}

	/**
	 * Current availability summary for cards and badges.
	 *
	 * @return array{code:string,label:string,from?:string}
	 */
	public static function status( $property_id, $purpose = 'rent' ) {
		if ( 'sale' === $purpose ) {
			return array(
				'code'  => 'sale',
				'label' => __( 'For sale', 'jc-rentals' ),
			);
		}
		$today  = jcr_today();
		$cursor = $today;
		$rows   = self::query(
			array(
				'property' => $property_id,
				'from'     => $today,
				'to'       => JCR_OPEN_END,
				'status'   => self::BLOCKING,
			)
		);
		foreach ( $rows as $r ) {
			if ( $r['start_date'] <= $cursor && $r['end_date'] > $cursor ) {
				$cursor = $r['end_date'];
			}
		}
		if ( $cursor === $today ) {
			return array(
				'code'  => 'available',
				'label' => __( 'Available now', 'jc-rentals' ),
			);
		}
		if ( $cursor >= JCR_OPEN_END ) {
			return array(
				'code'  => 'rented',
				'label' => __( 'Currently rented', 'jc-rentals' ),
			);
		}
		return array(
			'code'  => 'booked',
			/* translators: %s: date */
			'label' => sprintf( __( 'Available %s', 'jc-rentals' ), jcr_format_date( $cursor, 'M j' ) ),
			'from'  => $cursor,
		);
	}

	/** Viewing requests (pending and confirmed) on days from $from up to, not including, $to. */
	public static function viewings( $from, $to, $statuses = array( 'viewing', 'viewing_ok' ) ) {
		global $wpdb;
		$st  = array_values( (array) $statuses );
		$sql = $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND start_date >= %s AND start_date < %s ORDER BY start_date ASC, time_slot ASC', // phpcs:ignore WordPress.DB
			array_merge( $st, array( $from, $to ) )
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map( array( __CLASS__, 'normalize' ), $rows ? $rows : array() );
	}

	public static function count_open_requests() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status IN ('pending','inquiry','viewing')" ); // phpcs:ignore WordPress.DB
	}

	/* Writing ------------------------------------------------------------- */

	/**
	 * Validates and cleans booking data.
	 *
	 * @return array|WP_Error
	 */
	public static function sanitize( $data ) {
		$pid = isset( $data['property_id'] ) ? absint( $data['property_id'] ) : 0;
		if ( ! $pid || JCR_PT !== get_post_type( $pid ) ) {
			return new WP_Error( 'jcr_property', __( 'Please choose a property.', 'jc-rentals' ) );
		}
		$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'pending';
		if ( ! array_key_exists( $status, self::statuses() ) ) {
			return new WP_Error( 'jcr_status', __( 'Unknown status.', 'jc-rentals' ) );
		}

		$start = isset( $data['start_date'] ) ? jcr_date( (string) $data['start_date'] ) : '';
		$end   = isset( $data['end_date'] ) ? jcr_date( (string) $data['end_date'] ) : '';
		if ( ! empty( $data['open_end'] ) && $start ) {
			$end = JCR_OPEN_END;
		}

		$needs_dates = in_array( $status, array( 'pending', 'confirmed', 'blocked' ), true );
		if ( $needs_dates && ( ! $start || ! $end ) ) {
			return new WP_Error( 'jcr_dates', __( 'Please choose both dates.', 'jc-rentals' ) );
		}
		$is_viewing = in_array( $status, array( 'viewing', 'viewing_ok' ), true );
		if ( $is_viewing && ! $start ) {
			return new WP_Error( 'jcr_dates', __( 'Please choose a day for the viewing.', 'jc-rentals' ) );
		}
		if ( $is_viewing ) {
			$end = ''; // A viewing is a single day and never blocks the calendar.
		}
		if ( $start && $end && $end <= $start ) {
			return new WP_Error( 'jcr_dates', __( 'The end date must be after the start date.', 'jc-rentals' ) );
		}

		return array(
			'property_id'  => $pid,
			'start_date'   => $start ? $start : null,
			'end_date'     => ( $start && $end ) ? $end : null,
			'status'       => $status,
			'source'       => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : 'admin',
			'guest_name'   => isset( $data['guest_name'] ) ? sanitize_text_field( $data['guest_name'] ) : '',
			'guest_email'  => isset( $data['guest_email'] ) ? sanitize_email( $data['guest_email'] ) : '',
			'guest_phone'  => isset( $data['guest_phone'] ) ? sanitize_text_field( $data['guest_phone'] ) : '',
			'guests'       => isset( $data['guests'] ) ? min( 999, absint( $data['guests'] ) ) : 0,
			'time_slot'    => isset( $data['time_slot'] ) ? substr( sanitize_text_field( $data['time_slot'] ), 0, 40 ) : '',
			'rent_day'     => isset( $data['rent_day'] ) ? min( 31, absint( $data['rent_day'] ) ) : 0,
			'rent_amount'  => isset( $data['rent_amount'] ) && is_numeric( str_replace( ',', '', (string) $data['rent_amount'] ) ) ? (string) ( 0 + str_replace( ',', '', (string) $data['rent_amount'] ) ) : '',
			'message'      => isset( $data['message'] ) ? sanitize_textarea_field( $data['message'] ) : '',
			'admin_note'   => isset( $data['admin_note'] ) ? sanitize_textarea_field( $data['admin_note'] ) : '',
			'external_uid' => isset( $data['external_uid'] ) ? substr( sanitize_text_field( $data['external_uid'] ), 0, 255 ) : '',
		);
	}

	/** @return int|WP_Error New booking ID. */
	public static function create( $data ) {
		global $wpdb;
		$row = self::sanitize( $data );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( in_array( $row['status'], self::BLOCKING, true ) && ! self::is_available( $row['property_id'], $row['start_date'], $row['end_date'] ) ) {
			return new WP_Error( 'jcr_conflict', __( 'Those dates overlap another booking or block for this property.', 'jc-rentals' ) );
		}
		$row['created_at'] = current_time( 'mysql' );
		$row['updated_at'] = $row['created_at'];
		if ( ! $wpdb->insert( self::table(), $row ) ) { // phpcs:ignore WordPress.DB
			return new WP_Error( 'jcr_db', __( 'Could not save the booking.', 'jc-rentals' ) );
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'jcr_booking_created', $id, $row );
		return $id;
	}

	/** @return true|WP_Error */
	public static function update( $id, $data ) {
		global $wpdb;
		$existing = self::get( $id );
		if ( ! $existing ) {
			return new WP_Error( 'jcr_missing', __( 'Booking not found.', 'jc-rentals' ) );
		}
		$merged = array_merge( $existing, $data );
		if ( ! array_key_exists( 'open_end', $data ) && $existing['open_end'] && isset( $data['end_date'] ) ) {
			$merged['open_end'] = false;
		}
		$row = self::sanitize( $merged );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( in_array( $row['status'], self::BLOCKING, true ) && ! self::is_available( $row['property_id'], $row['start_date'], $row['end_date'], $id ) ) {
			return new WP_Error( 'jcr_conflict', __( 'Those dates overlap another booking or block for this property.', 'jc-rentals' ) );
		}
		// Approving a monthly/yearly rental: rent falls due on the move-in day each month, at the listed price.
		if ( 'confirmed' === $row['status'] && 'confirmed' !== $existing['status'] && ! $row['rent_day'] && $row['start_date'] ) {
			$period = jcr_meta( $row['property_id'], 'period', 'month' );
			if ( in_array( $period, array( 'month', 'year' ), true ) ) {
				$row['rent_day'] = (int) substr( $row['start_date'], 8, 2 );
				$price           = jcr_meta( $row['property_id'], 'price' );
				if ( '' === $row['rent_amount'] && '' !== $price ) {
					$row['rent_amount'] = (string) ( 'year' === $period ? round( (float) $price / 12, 2 ) : (float) $price );
				}
			}
		}
		$row['updated_at'] = current_time( 'mysql' );
		$wpdb->update( self::table(), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
		if ( $existing['status'] !== $row['status'] ) {
			do_action( 'jcr_booking_status_changed', $id, $existing['status'], $row['status'] );
		}
		return true;
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => absint( $id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	public static function delete_for_property( $property_id, $source = '' ) {
		global $wpdb;
		$where = array( 'property_id' => absint( $property_id ) );
		if ( $source ) {
			$where['source'] = $source;
		}
		return $wpdb->delete( self::table(), $where ); // phpcs:ignore WordPress.DB
	}
}

// Remove a property's bookings when it is permanently deleted.
add_action(
	'before_delete_post',
	function ( $post_id ) {
		if ( JCR_PT === get_post_type( $post_id ) ) {
			JCR_Bookings::delete_for_property( $post_id );
		}
	}
);
