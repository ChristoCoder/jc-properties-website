<?php
/**
 * Notification emails for booking requests and status changes.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Emails {

	public static function init() {
		add_action( 'jcr_booking_status_changed', array( __CLASS__, 'status_changed' ), 10, 3 );
	}

	public static function send( $to, $subject, $inner_html, $reply_to = '' ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		return wp_mail( $to, $subject, self::wrap( $subject, $inner_html ), $headers );
	}

	private static function wrap( $title, $inner ) {
		$name = esc_html( jcr_setting( 'business_name' ) );
		return '<!doctype html><html><body style="margin:0;background:#f4f2ee;font-family:Arial,Helvetica,sans-serif;color:#151623">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:12px;overflow:hidden">'
			. '<tr><td style="background:#151623;color:#fff;padding:18px 24px;font-size:16px;font-weight:bold">' . $name . '</td></tr>'
			. '<tr><td style="padding:24px;font-size:15px;line-height:1.55">' . $inner . '</td></tr>'
			. '<tr><td style="padding:16px 24px;background:#faf9f7;color:#6b6b76;font-size:12px">' . esc_html( jcr_setting( 'phone' ) ) . ' &middot; ' . esc_html( jcr_setting( 'email' ) ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	private static function rows( $b, $p ) {
		$rows = array(
			__( 'Property', 'jc-rentals' ) => $p ? '<a href="' . esc_url( $p['url'] ) . '">' . esc_html( $p['title'] ) . '</a>' : '#' . (int) $b['property_id'],
		);
		if ( $b['start_date'] ) {
			$dates = esc_html( jcr_format_date( $b['start_date'] ) );
			if ( $b['end_date'] ) {
				$dates .= ' &rarr; ' . esc_html( jcr_format_date( $b['end_date'] ) );
				if ( $b['nights'] ) {
					/* translators: %d: nights */
					$dates .= ' (' . esc_html( sprintf( _n( '%d night', '%d nights', $b['nights'], 'jc-rentals' ), $b['nights'] ) ) . ')';
				}
			}
			$is_viewing = in_array( $b['status'], array( 'viewing', 'viewing_ok' ), true );
			if ( $is_viewing ) {
				$dates = esc_html( jcr_format_date( $b['start_date'], 'l, M j, Y' ) ) . ( $b['time_slot'] ? ' &middot; ' . esc_html( jcr_format_time( $b['time_slot'] ) ) : '' );
			}
			$rows[ $is_viewing ? __( 'Viewing', 'jc-rentals' ) : __( 'Dates', 'jc-rentals' ) ] = $dates;
		}
		if ( $b['guests'] ) {
			$rows[ __( 'Guests', 'jc-rentals' ) ] = (int) $b['guests'];
		}
		$rows[ __( 'Name', 'jc-rentals' ) ]  = esc_html( $b['guest_name'] );
		$rows[ __( 'Email', 'jc-rentals' ) ] = '<a href="mailto:' . esc_attr( $b['guest_email'] ) . '">' . esc_html( $b['guest_email'] ) . '</a>';
		if ( $b['guest_phone'] ) {
			$digits                               = preg_replace( '/\D+/', '', $b['guest_phone'] );
			$rows[ __( 'Phone', 'jc-rentals' ) ] = esc_html( $b['guest_phone'] ) . ( $digits ? ' &middot; <a href="https://wa.me/' . esc_attr( $digits ) . '">WhatsApp</a>' : '' );
		}
		if ( $b['message'] ) {
			$rows[ __( 'Message', 'jc-rentals' ) ] = nl2br( esc_html( $b['message'] ) );
		}
		$html = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:12px 0">';
		foreach ( $rows as $k => $v ) {
			$html .= '<tr><td style="padding:8px 0;border-bottom:1px solid #eee;color:#6b6b76;width:110px;vertical-align:top">' . esc_html( $k ) . '</td><td style="padding:8px 0;border-bottom:1px solid #eee">' . $v . '</td></tr>';
		}
		return $html . '</table>';
	}

	private static function button( $url, $label ) {
		return '<p style="margin:20px 0 4px"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#ef5729;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold">' . esc_html( $label ) . '</a></p>';
	}

	public static function new_request( $booking_id ) {
		$b = JCR_Bookings::get( $booking_id );
		if ( ! $b ) {
			return;
		}
		$p        = jcr_property( $b['property_id'] );
		$title    = $p ? html_entity_decode( $p['title'], ENT_QUOTES, 'UTF-8' ) : '';
		$is_inq   = 'inquiry' === $b['status'];
		$is_view  = 'viewing' === $b['status'];
		$admin_to = jcr_setting( 'notify_email' );

		// To the owner.
		if ( $is_view ) {
			/* translators: %s: property */
			$subject = sprintf( __( 'New viewing request: %s', 'jc-rentals' ), $title );
		} elseif ( $is_inq ) {
			/* translators: %s: property */
			$subject = sprintf( __( 'New inquiry: %s', 'jc-rentals' ), $title );
		} else {
			/* translators: %s: property */
			$subject = sprintf( __( 'New booking request: %s', 'jc-rentals' ), $title );
		}
		$body    = '<h2 style="margin:0 0 6px;font-size:20px">' . esc_html( $subject ) . '</h2>'
			. '<p style="margin:0;color:#6b6b76">' . esc_html__( 'Reply to this email to answer the guest directly.', 'jc-rentals' ) . '</p>'
			. self::rows( $b, $p )
			. self::button( admin_url( 'edit.php?post_type=' . JCR_PT . '&page=jcr-requests' ), __( 'Review request', 'jc-rentals' ) );
		if ( $admin_to ) {
			self::send( $admin_to, '[' . jcr_setting( 'business_name' ) . '] ' . $subject, $body, $b['guest_email'] );
		}

		// Acknowledgement to the guest.
		if ( is_email( $b['guest_email'] ) ) {
			$gsubject = $is_view
				/* translators: %s: property */
				? sprintf( __( 'We received your viewing request for %s', 'jc-rentals' ), $title )
				/* translators: %s: property */
				: sprintf( __( 'We received your request for %s', 'jc-rentals' ), $title );
			$gintro   = $is_view
				? __( "We'll contact you shortly to confirm the exact time of your viewing.", 'jc-rentals' )
				: jcr_setting( 'success_message' );
			$gbody    = '<h2 style="margin:0 0 8px;font-size:20px">' . esc_html__( 'Thanks for reaching out!', 'jc-rentals' ) . '</h2>'
				. '<p>' . esc_html( $gintro ) . '</p>'
				. self::rows( $b, $p )
				/* translators: 1: phone */
				. '<p>' . esc_html( sprintf( __( 'Questions? Call or WhatsApp us at %s.', 'jc-rentals' ), jcr_setting( 'phone' ) ) ) . '</p>';
			self::send( $b['guest_email'], $gsubject, $gbody, jcr_setting( 'email' ) );
		}
	}

	public static function status_changed( $booking_id, $old, $new ) {
		if ( '1' !== (string) jcr_setting( 'email_guest_updates' ) ) {
			return;
		}
		$booking_reply = 'pending' === $old && in_array( $new, array( 'confirmed', 'declined' ), true );
		$viewing_reply = 'viewing' === $old && 'viewing_ok' === $new;
		if ( ! $booking_reply && ! $viewing_reply ) {
			return;
		}
		$b = JCR_Bookings::get( $booking_id );
		if ( ! $b || ! is_email( $b['guest_email'] ) ) {
			return;
		}
		$p     = jcr_property( $b['property_id'] );
		$title = $p ? html_entity_decode( $p['title'], ENT_QUOTES, 'UTF-8' ) : '';
		if ( $viewing_reply ) {
			/* translators: %s: property */
			$subject = sprintf( __( 'Your viewing of %s is confirmed', 'jc-rentals' ), $title );
			$when = jcr_format_date( $b['start_date'], 'l, M j' ) . ( JCR_Viewings::is_time( $b['time_slot'] ) ? ' ' . __( 'at', 'jc-rentals' ) . ' ' . jcr_format_time( $b['time_slot'] ) : '' );
			/* translators: 1: date and time, 2: phone */
			$intro = sprintf( __( 'See you on %1$s. If anything changes, call or WhatsApp us at %2$s.', 'jc-rentals' ), $when, jcr_setting( 'phone' ) );
		} elseif ( 'confirmed' === $new ) {
			/* translators: %s: property */
			$subject = sprintf( __( 'Your stay at %s is confirmed', 'jc-rentals' ), $title );
			$intro   = __( 'Great news! Your booking is confirmed. We will be in touch with check-in details and payment instructions.', 'jc-rentals' );
		} else {
			/* translators: %s: property */
			$subject = sprintf( __( 'About your request for %s', 'jc-rentals' ), $title );
			$intro   = __( "Sorry, we can't accommodate these dates. Please take a look at our other available properties or reply to this email and we'll help you find a fit.", 'jc-rentals' );
		}
		$body = '<h2 style="margin:0 0 8px;font-size:20px">' . esc_html( $subject ) . '</h2><p>' . esc_html( $intro ) . '</p>' . self::rows( $b, $p );
		if ( 'declined' === $new ) {
			$body .= self::button( get_post_type_archive_link( JCR_PT ), __( 'See available properties', 'jc-rentals' ) );
		}
		self::send( $b['guest_email'], $subject, $body, jcr_setting( 'email' ) );
	}

	public static function contact( $data ) {
		$to = jcr_setting( 'notify_email' );
		if ( ! $to ) {
			return false;
		}
		/* translators: %s: name */
		$subject = sprintf( __( 'Website message from %s', 'jc-rentals' ), $data['name'] );
		$body    = '<h2 style="margin:0 0 8px;font-size:20px">' . esc_html( $subject ) . '</h2>'
			. '<p><strong>' . esc_html__( 'Email', 'jc-rentals' ) . ':</strong> ' . esc_html( $data['email'] ) . '<br>'
			. '<strong>' . esc_html__( 'Phone', 'jc-rentals' ) . ':</strong> ' . esc_html( $data['phone'] ) . '<br>'
			. '<strong>' . esc_html__( 'Topic', 'jc-rentals' ) . ':</strong> ' . esc_html( $data['topic'] ) . '</p>'
			. '<p>' . nl2br( esc_html( $data['message'] ) ) . '</p>';
		return self::send( $to, '[' . jcr_setting( 'business_name' ) . '] ' . $subject, $body, $data['email'] );
	}
}
