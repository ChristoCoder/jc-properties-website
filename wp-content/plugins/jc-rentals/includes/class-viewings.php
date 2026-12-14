<?php
/**
 * Viewing hours: when the owner is free to show homes, and which time slots are still open.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Viewings {

	const OPTION = 'jcr_viewing_hours';

	public static function defaults() {
		$weekday = array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) );
		return array(
			'slot'    => 30,  // Minutes per viewing.
			'notice'  => 12,  // Hours of notice needed.
			'horizon' => 60,  // How many days ahead visitors can book.
			'days'    => array(
				1 => $weekday,
				2 => $weekday,
				3 => $weekday,
				4 => $weekday,
				5 => $weekday,
				6 => array( array( '09:00', '12:00' ) ),
				7 => array(),
			),
			'blocked' => array(), // [ { date, from, to, note } ]; empty from/to = whole day.
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		$s     = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		foreach ( range( 1, 7 ) as $d ) {
			if ( ! isset( $s['days'][ $d ] ) || ! is_array( $s['days'][ $d ] ) ) {
				$s['days'][ $d ] = array();
			}
		}
		$s['blocked'] = is_array( $s['blocked'] ) ? $s['blocked'] : array();
		return $s;
	}

	/** ISO weekday (1 = Monday … 7 = Sunday) => localised name. */
	public static function weekday_names() {
		global $wp_locale;
		$out = array();
		foreach ( range( 1, 7 ) as $iso ) {
			$out[ $iso ] = $wp_locale ? $wp_locale->get_weekday( $iso % 7 ) : gmdate( 'l', strtotime( "Sunday +{$iso} days" ) );
		}
		return $out;
	}

	public static function is_time( $v ) {
		return is_string( $v ) && (bool) preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $v );
	}

	private static function minutes( $hhmm ) {
		list( $h, $m ) = array_map( 'intval', explode( ':', $hhmm ) );
		return $h * 60 + $m;
	}

	private static function hhmm( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Open viewing slots.
	 *
	 * A slot is open when it is inside the weekly hours, not in a blocked day/time, not already
	 * requested for any property (one person does the viewings), far enough ahead, and—for a
	 * rental—not on a day when guests are staying there.
	 *
	 * @return array 'Y-m-d' => [ 'HH:MM', … ]
	 */
	public static function slots( $property_id = 0, $from = '', $days = 0 ) {
		$s        = self::settings();
		$slot     = max( 10, (int) $s['slot'] );
		$tz       = wp_timezone();
		$earliest = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+' . max( 0, (int) $s['notice'] ) . ' hours' );
		$from     = $from ? $from : jcr_today();
		$days     = $days ? $days : max( 1, (int) $s['horizon'] );
		$to       = jcr_add_days( $from, $days );

		$taken = array();
		foreach ( JCR_Bookings::viewings( $from, $to ) as $v ) {
			if ( self::is_time( $v['time_slot'] ) ) {
				$taken[ $v['start_date'] ][ $v['time_slot'] ] = true;
			}
		}
		$blocked = array();
		foreach ( $s['blocked'] as $b ) {
			if ( ! empty( $b['date'] ) ) {
				$blocked[ $b['date'] ][] = $b;
			}
		}
		$stays = array();
		if ( $property_id && 'rent' === jcr_meta( $property_id, 'purpose', 'rent' ) ) {
			$stays = JCR_Bookings::query(
				array(
					'property' => $property_id,
					'from'     => $from,
					'to'       => $to,
					'status'   => JCR_Bookings::BLOCKING,
				)
			);
		}

		$out = array();
		for ( $d = $from; $d < $to; $d = jcr_add_days( $d, 1 ) ) {
			$dow    = (int) ( new DateTimeImmutable( $d, $tz ) )->format( 'N' );
			$ranges = $s['days'][ $dow ];
			if ( ! $ranges ) {
				continue;
			}
			$occupied = false;
			foreach ( $stays as $st ) {
				if ( $st['start_date'] <= $d && $st['end_date'] > $d ) {
					$occupied = true;
					break;
				}
			}
			if ( $occupied ) {
				continue;
			}
			$day_blocks = isset( $blocked[ $d ] ) ? $blocked[ $d ] : array();
			$whole_day  = false;
			foreach ( $day_blocks as $b ) {
				if ( ! self::is_time( isset( $b['from'] ) ? $b['from'] : '' ) || ! self::is_time( isset( $b['to'] ) ? $b['to'] : '' ) ) {
					$whole_day = true;
				}
			}
			if ( $whole_day ) {
				continue;
			}
			$list = array();
			foreach ( $ranges as $r ) {
				if ( ! is_array( $r ) || ! self::is_time( $r[0] ) || ! self::is_time( $r[1] ) ) {
					continue;
				}
				for ( $t = self::minutes( $r[0] ); $t + $slot <= self::minutes( $r[1] ); $t += $slot ) {
					$hhmm = self::hhmm( $t );
					if ( isset( $taken[ $d ][ $hhmm ] ) ) {
						continue;
					}
					$clash = false;
					foreach ( $day_blocks as $b ) {
						if ( $t < self::minutes( $b['to'] ) && $t + $slot > self::minutes( $b['from'] ) ) {
							$clash = true;
							break;
						}
					}
					if ( $clash || new DateTimeImmutable( $d . ' ' . $hhmm, $tz ) < $earliest ) {
						continue;
					}
					$list[] = $hhmm;
				}
			}
			if ( $list ) {
				$list = array_values( array_unique( $list ) );
				sort( $list );
				$out[ $d ] = $list;
			}
		}
		return $out;
	}

	public static function is_open( $property_id, $date, $time ) {
		$slots = self::slots( $property_id, $date, 1 );
		return isset( $slots[ $date ] ) && in_array( $time, $slots[ $date ], true );
	}

	/** Cleans the settings posted from the Schedule → Viewing hours screen. */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();
		$out['slot']    = in_array( (int) ( isset( $in['slot'] ) ? $in['slot'] : 30 ), array( 15, 20, 30, 45, 60, 90 ), true ) ? (int) $in['slot'] : 30;
		$out['notice']  = max( 0, min( 168, (int) ( isset( $in['notice'] ) ? $in['notice'] : 12 ) ) );
		$out['horizon'] = max( 7, min( 365, (int) ( isset( $in['horizon'] ) ? $in['horizon'] : 60 ) ) );
		foreach ( range( 1, 7 ) as $d ) {
			$out['days'][ $d ] = array();
			if ( empty( $in['days'][ $d ]['open'] ) ) {
				continue;
			}
			foreach ( array( 0, 1 ) as $i ) {
				$a = isset( $in['days'][ $d ]['ranges'][ $i ]['from'] ) ? sanitize_text_field( $in['days'][ $d ]['ranges'][ $i ]['from'] ) : '';
				$b = isset( $in['days'][ $d ]['ranges'][ $i ]['to'] ) ? sanitize_text_field( $in['days'][ $d ]['ranges'][ $i ]['to'] ) : '';
				if ( self::is_time( $a ) && self::is_time( $b ) && $a < $b ) {
					$out['days'][ $d ][] = array( $a, $b );
				}
			}
		}
		$out['blocked'] = array();
		if ( ! empty( $in['blocked'] ) && is_array( $in['blocked'] ) ) {
			foreach ( $in['blocked'] as $b ) {
				$date = jcr_date( isset( $b['date'] ) ? sanitize_text_field( $b['date'] ) : '' );
				if ( ! $date ) {
					continue;
				}
				$from = isset( $b['from'] ) ? sanitize_text_field( $b['from'] ) : '';
				$to   = isset( $b['to'] ) ? sanitize_text_field( $b['to'] ) : '';
				if ( ! ( self::is_time( $from ) && self::is_time( $to ) && $from < $to ) ) {
					$from = '';
					$to   = '';
				}
				$out['blocked'][] = array(
					'date' => $date,
					'from' => $from,
					'to'   => $to,
					'note' => isset( $b['note'] ) ? sanitize_text_field( $b['note'] ) : '',
				);
			}
			usort(
				$out['blocked'],
				function ( $x, $y ) {
					return strcmp( $x['date'] . $x['from'], $y['date'] . $y['from'] );
				}
			);
		}
		return $out;
	}
}
