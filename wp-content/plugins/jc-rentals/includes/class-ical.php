<?php
/**
 * iCal export (so Airbnb/Booking.com can see dates booked here) and hourly import of their calendars.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Ical {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_export' ), 20 );
		add_action( 'jcr_ical_sync', array( __CLASS__, 'sync_all' ) );
		if ( ! wp_next_scheduled( 'jcr_ical_sync' ) ) {
			self::schedule();
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( 'jcr_ical_sync' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'jcr_ical_sync' );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( 'jcr_ical_sync' );
	}

	private static function key( $id ) {
		return substr( hash_hmac( 'sha256', 'jcr-ical-' . $id, wp_salt( 'auth' ) ), 0, 20 );
	}

	public static function export_url( $id ) {
		return add_query_arg(
			array(
				'jcr_ical' => (int) $id,
				'key'      => self::key( $id ),
			),
			home_url( '/' )
		);
	}

	private static function esc_text( $s ) {
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $s );
	}

	public static function maybe_export() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['jcr_ical'] ) ) {
			return;
		}
		$id  = absint( $_GET['jcr_ical'] );
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		if ( ! $id || JCR_PT !== get_post_type( $id ) || ! hash_equals( self::key( $id ), $key ) ) {
			status_header( 404 );
			exit;
		}
		$today = jcr_today();
		$cap   = jcr_add_days( $today, 730 );
		$rows  = JCR_Bookings::query(
			array(
				'property' => $id,
				'from'     => jcr_add_days( $today, -30 ),
				'to'       => $cap,
				'status'   => JCR_Bookings::BLOCKING,
			)
		);
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//JC Rentals//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::esc_text( wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) ),
		);
		foreach ( $rows as $r ) {
			$end     = $r['end_date'] > $cap ? $cap : $r['end_date'];
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:jcr-' . $r['id'] . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $r['start_date'] );
			$lines[] = 'DTEND;VALUE=DATE:' . str_replace( '-', '', $end );
			$lines[] = 'SUMMARY:' . ( 'confirmed' === $r['status'] ? 'Reserved' : 'Not available' );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="property-' . $id . '.ics"' );
		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/** Parses VEVENTs into [start, end, uid] (dates as Y-m-d, end exclusive). */
	public static function parse( $ics ) {
		$ics    = preg_replace( "/\r?\n[ \t]/", '', (string) $ics ); // Unfold long lines.
		$events = array();
		if ( ! preg_match_all( '/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $blocks ) ) {
			return $events;
		}
		foreach ( $blocks[1] as $b ) {
			$get = function ( $prop ) use ( $b ) {
				return preg_match( '/^' . $prop . '(?:;[^:\r\n]*)?:([^\r\n]+)/m', $b, $m ) ? trim( $m[1] ) : '';
			};
			$s = $get( 'DTSTART' );
			$e = $get( 'DTEND' );
			if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})/', $s, $sm ) ) {
				continue;
			}
			$start = $sm[1] . '-' . $sm[2] . '-' . $sm[3];
			$end   = preg_match( '/^(\d{4})(\d{2})(\d{2})/', $e, $em ) ? $em[1] . '-' . $em[2] . '-' . $em[3] : jcr_add_days( $start, 1 );
			if ( $end <= $start ) {
				$end = jcr_add_days( $start, 1 );
			}
			$events[] = array(
				'start' => $start,
				'end'   => $end,
				'uid'   => $get( 'UID' ),
			);
		}
		return $events;
	}

	/** @return array|WP_Error */
	public static function sync_property( $id ) {
		$raw  = (string) jcr_meta( $id, 'ical_import' );
		$urls = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		if ( ! $urls ) {
			return array(
				'ok'      => true,
				'message' => __( 'No calendar links to sync.', 'jc-rentals' ),
			);
		}
		$events = array();
		$failed = 0;
		foreach ( $urls as $url ) {
			$res = wp_safe_remote_get( $url, array( 'timeout' => 20 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				++$failed;
				continue;
			}
			$events = array_merge( $events, self::parse( wp_remote_retrieve_body( $res ) ) );
		}
		if ( $failed === count( $urls ) ) {
			return new WP_Error( 'jcr_ical', __( 'Could not download the calendar link(s). Check that they are correct.', 'jc-rentals' ), array( 'status' => 400 ) );
		}

		JCR_Bookings::delete_for_property( $id, 'ical' );
		$today     = jcr_today();
		$added     = 0;
		$conflicts = 0;
		foreach ( $events as $ev ) {
			if ( $ev['end'] <= $today ) {
				continue;
			}
			$res = JCR_Bookings::create(
				array(
					'property_id'  => $id,
					'start_date'   => $ev['start'],
					'end_date'     => $ev['end'],
					'status'       => 'blocked',
					'source'       => 'ical',
					'guest_name'   => __( 'External calendar', 'jc-rentals' ),
					'external_uid' => $ev['uid'],
				)
			);
			if ( is_wp_error( $res ) ) {
				++$conflicts;
			} else {
				++$added;
			}
		}
		update_post_meta( $id, '_jcr_ical_last', current_time( 'mysql' ) );
		/* translators: %d: number of date ranges */
		$msg = sprintf( _n( 'Synced: %d booked period imported.', 'Synced: %d booked periods imported.', $added, 'jc-rentals' ), $added );
		if ( $conflicts ) {
			/* translators: %d: number of overlaps */
			$msg .= ' ' . sprintf( __( 'Warning: %d overlap bookings made on this website. Check the calendar for double bookings.', 'jc-rentals' ), $conflicts );
		}
		return array(
			'ok'      => true,
			'message' => $msg,
		);
	}

	public static function sync_all() {
		$ids = get_posts(
			array(
				'post_type'      => JCR_PT,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_jcr_ical_import', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			self::sync_property( $id );
		}
	}
}
