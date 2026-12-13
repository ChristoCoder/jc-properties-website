<?php
/**
 * The owner's schedule: rent due dates, move-ins / move-outs and viewings,
 * shown on Properties → Schedule, emailed as a daily reminder and offered as a calendar feed.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Schedule {

	const REMINDERS = 'jcr_reminders';

	public static function init() {
		add_action( 'jcr_reminders_tick', array( __CLASS__, 'maybe_send_digest' ) );
		if ( ! wp_next_scheduled( 'jcr_reminders_tick' ) ) {
			wp_schedule_event( time() + 120, 'hourly', 'jcr_reminders_tick' );
		}
		add_action( 'init', array( __CLASS__, 'maybe_ical' ), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_jcr_save_viewing_hours', array( __CLASS__, 'save_viewing_hours' ) );
			add_action( 'admin_post_jcr_save_reminders', array( __CLASS__, 'save_reminders' ) );
			add_action( 'admin_post_jcr_test_digest', array( __CLASS__, 'test_digest' ) );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( 'jcr_reminders_tick' );
	}

	/* Events ---------------------------------------------------------------- */

	public static function type_labels() {
		return array(
			'rent'       => __( 'Rent due', 'jc-rentals' ),
			'movein'     => __( 'Move-in', 'jc-rentals' ),
			'moveout'    => __( 'Move-out', 'jc-rentals' ),
			'viewing'    => __( 'Viewing request', 'jc-rentals' ),
			'viewing_ok' => __( 'Viewing', 'jc-rentals' ),
		);
	}

	/**
	 * Everything happening on days from $from up to (not including) $to.
	 *
	 * @return array[] Each: date, time ('HH:MM' or ''), type, label, property, property_id, who, amount, url.
	 */
	public static function events( $from, $to ) {
		$events = array();
		$titles = array();
		$title  = function ( $pid ) use ( &$titles ) {
			if ( ! isset( $titles[ $pid ] ) ) {
				$titles[ $pid ] = html_entity_decode( wp_strip_all_tags( get_the_title( $pid ) ), ENT_QUOTES, 'UTF-8' );
			}
			return $titles[ $pid ];
		};

		$rows = JCR_Bookings::query(
			array(
				'from'   => jcr_add_days( $from, -1 ),
				'to'     => $to,
				'status' => array( 'confirmed', 'blocked' ),
			)
		);
		foreach ( $rows as $b ) {
			$pid = $b['property_id'];
			if ( JCR_PT !== get_post_type( $pid ) ) {
				continue;
			}
			$nightly = 'night' === jcr_meta( $pid, 'period', 'month' );
			$edit    = get_edit_post_link( $pid, 'raw' ) . '#jcr_availability';
			// Confirmed bookings are real arrivals. Owner "blocked" dates usually start "now" (e.g. an existing tenant
			// entered when the site went live), so they only count for a move-out, and only when a tenant is named.
			$is_stay    = 'confirmed' === $b['status'];
			$has_tenant = $is_stay || ( '' !== $b['guest_name'] && 'ical' !== $b['source'] );
			$base    = array(
				'time'        => '',
				'property'    => $title( $pid ),
				'property_id' => $pid,
				'who'         => $b['guest_name'],
				'amount'      => '',
				'url'         => $edit,
			);
			if ( $is_stay && $b['start_date'] >= $from && $b['start_date'] < $to ) {
				$events[] = array_merge( $base, array( 'date' => $b['start_date'], 'type' => 'movein', 'label' => $nightly ? __( 'Check-in', 'jc-rentals' ) : __( 'Move-in', 'jc-rentals' ) ) );
			}
			if ( $has_tenant && ! $b['open_end'] && $b['end_date'] >= $from && $b['end_date'] < $to ) {
				$events[] = array_merge( $base, array( 'date' => $b['end_date'], 'type' => 'moveout', 'label' => $nightly ? __( 'Check-out', 'jc-rentals' ) : __( 'Move-out', 'jc-rentals' ) ) );
			}
			if ( $b['rent_day'] > 0 && $b['start_date'] ) {
				$first    = max( $b['start_date'], $from );
				$last     = $b['open_end'] ? $to : min( $b['end_date'], $to );
				$month    = substr( $first, 0, 8 ) . '01';
				$currency = jcr_meta( $pid, 'currency', jcr_setting( 'currency' ) );
				$guard    = 0;
				while ( $month < $last && $guard++ < 400 ) {
					$dim = (int) ( new DateTimeImmutable( $month ) )->format( 't' );
					$due = substr( $month, 0, 8 ) . sprintf( '%02d', min( $b['rent_day'], $dim ) );
					if ( $due >= $from && $due < $to && $due >= $b['start_date'] && ( $b['open_end'] || $due < $b['end_date'] ) ) {
						$events[] = array_merge(
							$base,
							array(
								'date'   => $due,
								'type'   => 'rent',
								'label'  => __( 'Rent due', 'jc-rentals' ),
								'amount' => '' !== $b['rent_amount'] ? jcr_money( $b['rent_amount'], $currency ) : '',
							)
						);
					}
					$month = ( new DateTimeImmutable( $month ) )->modify( '+1 month' )->format( 'Y-m-d' );
				}
			}
		}

		$requests = add_query_arg( array( 'post_type' => JCR_PT, 'page' => 'jcr-requests' ), admin_url( 'edit.php' ) );
		foreach ( JCR_Bookings::viewings( $from, $to ) as $v ) {
			if ( JCR_PT !== get_post_type( $v['property_id'] ) ) {
				continue;
			}
			$events[] = array(
				'date'        => $v['start_date'],
				'time'        => JCR_Viewings::is_time( $v['time_slot'] ) ? $v['time_slot'] : '',
				'type'        => $v['status'],
				'label'       => 'viewing_ok' === $v['status'] ? __( 'Viewing', 'jc-rentals' ) : __( 'Viewing request', 'jc-rentals' ),
				'property'    => $title( $v['property_id'] ),
				'property_id' => $v['property_id'],
				'who'         => $v['guest_name'],
				'amount'      => '',
				'url'         => add_query_arg( 'tab', 'viewing' === $v['status'] ? 'open' : 'confirmed', $requests ),
			);
		}

		$order = array( 'rent' => 0, 'moveout' => 1, 'movein' => 2, 'viewing_ok' => 3, 'viewing' => 4 );
		usort(
			$events,
			function ( $a, $b ) use ( $order ) {
				return strcmp( $a['date'], $b['date'] )
					?: strcmp( $a['time'], $b['time'] )
					?: ( $order[ $a['type'] ] - $order[ $b['type'] ] );
			}
		);
		return $events;
	}

	/** One line describing an event, e.g. "10:00 am · Viewing · Casa Franco · Ana Lopez". */
	public static function event_text( $e ) {
		$parts = array();
		if ( $e['time'] ) {
			$parts[] = jcr_format_time( $e['time'] );
		}
		$parts[] = $e['label'] . ( $e['amount'] ? ' ' . $e['amount'] : '' );
		$parts[] = $e['property'];
		if ( $e['who'] ) {
			$parts[] = $e['who'];
		}
		return implode( ' · ', $parts );
	}

	/* Reminder emails ------------------------------------------------------- */

	public static function reminder_settings() {
		$saved = get_option( self::REMINDERS, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'enabled'   => '0',
				'email'     => jcr_setting( 'notify_email' ),
				'hour'      => 7,
				'rent'      => '1',
				'moves'     => '1',
				'viewings'  => '1',
				'rent_days' => 3,
			)
		);
	}

	/** HTML for the daily summary, or '' when there is nothing to report. */
	public static function digest_html() {
		$s        = self::reminder_settings();
		$today    = jcr_today();
		$tomorrow = jcr_add_days( $today, 1 );
		$horizon  = jcr_add_days( $today, max( 2, (int) $s['rent_days'] + 1 ) );
		$groups   = array(
			$today    => array(),
			$tomorrow => array(),
		);
		$rent     = array();
		foreach ( self::events( $today, $horizon ) as $e ) {
			if ( 'rent' === $e['type'] ) {
				if ( $s['rent'] ) {
					$rent[] = $e;
				}
				continue;
			}
			if ( ( in_array( $e['type'], array( 'movein', 'moveout' ), true ) && ! $s['moves'] ) || ( 0 === strpos( $e['type'], 'viewing' ) && ! $s['viewings'] ) ) {
				continue;
			}
			if ( isset( $groups[ $e['date'] ] ) ) {
				$groups[ $e['date'] ][] = $e;
			}
		}
		if ( ! $rent && ! $groups[ $today ] && ! $groups[ $tomorrow ] ) {
			return '';
		}
		$list = function ( $items, $with_date = false ) {
			$h = '<ul style="margin:6px 0 16px;padding-left:18px">';
			foreach ( $items as $e ) {
				$h .= '<li style="margin:4px 0">' . ( $with_date ? '<strong>' . esc_html( jcr_format_date( $e['date'], 'D, M j' ) ) . ':</strong> ' : '' ) . esc_html( self::event_text( $e ) ) . '</li>';
			}
			return $h . '</ul>';
		};
		$html = '<h2 style="margin:0 0 12px;font-size:20px">' . esc_html__( 'Your rentals schedule', 'jc-rentals' ) . '</h2>';
		foreach ( array( $today => __( 'Today', 'jc-rentals' ), $tomorrow => __( 'Tomorrow', 'jc-rentals' ) ) as $d => $label ) {
			if ( $groups[ $d ] ) {
				$html .= '<h3 style="margin:0;font-size:16px">' . esc_html( $label . ' · ' . jcr_format_date( $d, 'l, M j' ) ) . '</h3>' . $list( $groups[ $d ] );
			}
		}
		if ( $rent ) {
			$html .= '<h3 style="margin:0;font-size:16px">' . esc_html__( 'Rent due soon', 'jc-rentals' ) . '</h3>' . $list( $rent, true );
		}
		$url   = add_query_arg( array( 'post_type' => JCR_PT, 'page' => 'jcr-schedule' ), admin_url( 'edit.php' ) );
		$html .= '<p style="margin:20px 0 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#ef5729;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold">' . esc_html__( 'Open the schedule', 'jc-rentals' ) . '</a></p>';
		return $html;
	}

	/** Runs hourly: sends the summary once a day, at or after the chosen hour. */
	public static function maybe_send_digest( $force = false ) {
		$s = self::reminder_settings();
		if ( ! $force && ( '1' !== (string) $s['enabled'] || ! is_email( $s['email'] ) ) ) {
			return false;
		}
		$now   = new DateTimeImmutable( 'now', wp_timezone() );
		$today = $now->format( 'Y-m-d' );
		if ( ! $force && ( (int) $now->format( 'G' ) < (int) $s['hour'] || get_option( 'jcr_digest_last' ) === $today ) ) {
			return false;
		}
		if ( ! $force ) {
			update_option( 'jcr_digest_last', $today, false );
		}
		$html = self::digest_html();
		if ( '' === $html ) {
			if ( ! $force ) {
				return false;
			}
			// A test on a quiet day still proves the email arrives.
			$html = '<h2 style="margin:0 0 12px;font-size:20px">' . esc_html__( 'Your rentals schedule', 'jc-rentals' ) . '</h2>'
				. '<p>' . esc_html__( 'Nothing is scheduled for today or tomorrow, and no rent is coming due. This test shows your daily reminders reach this inbox; on quiet days like this one, no email is sent.', 'jc-rentals' ) . '</p>';
		}
		/* translators: %s: date */
		$subject = sprintf( __( 'Schedule for %s', 'jc-rentals' ), jcr_format_date( $today, 'D, M j' ) );
		return JCR_Emails::send( $s['email'], '[' . jcr_setting( 'business_name' ) . '] ' . $subject, $html );
	}

	/* Calendar feed (subscribe from a phone) --------------------------------- */

	public static function ical_key() {
		return substr( hash_hmac( 'sha256', 'jcr-schedule-feed', wp_salt( 'auth' ) ), 0, 24 );
	}

	public static function ical_url() {
		return add_query_arg( 'jcr_schedule_ical', self::ical_key(), home_url( '/' ) );
	}

	public static function maybe_ical() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['jcr_schedule_ical'] ) ? sanitize_text_field( wp_unslash( $_GET['jcr_schedule_ical'] ) ) : '';
		if ( '' === $key ) {
			return;
		}
		if ( ! hash_equals( self::ical_key(), $key ) ) {
			status_header( 404 );
			exit;
		}
		$today = jcr_today();
		$slot  = (int) JCR_Viewings::settings()['slot'];
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$esc   = function ( $s ) {
			return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $s );
		};
		$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//JC Rentals//Schedule//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . $esc( jcr_setting( 'business_name' ) . ' – ' . __( 'Schedule', 'jc-rentals' ) ) );
		foreach ( self::events( jcr_add_days( $today, -30 ), jcr_add_days( $today, 366 ) ) as $i => $e ) {
			$day     = str_replace( '-', '', $e['date'] );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:jcr-' . md5( $e['type'] . $e['date'] . $e['time'] . $e['property_id'] . $e['who'] ) . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			if ( $e['time'] ) {
				$start   = new DateTimeImmutable( $e['date'] . ' ' . $e['time'] );
				$lines[] = 'DTSTART:' . $start->format( 'Ymd\THis' );
				$lines[] = 'DTEND:' . $start->modify( '+' . $slot . ' minutes' )->format( 'Ymd\THis' );
			} else {
				$lines[] = 'DTSTART;VALUE=DATE:' . $day;
				$lines[] = 'DTEND;VALUE=DATE:' . str_replace( '-', '', jcr_add_days( $e['date'], 1 ) );
			}
			$lines[] = 'SUMMARY:' . $esc( $e['label'] . ( $e['amount'] ? ' ' . $e['amount'] : '' ) . ' – ' . $e['property'] );
			if ( $e['who'] ) {
				$lines[] = 'DESCRIPTION:' . $esc( $e['who'] );
			}
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="schedule.ics"' );
		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* Admin screen ----------------------------------------------------------- */

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => JCR_PT, 'page' => 'jcr-schedule' ), $args ), admin_url( 'edit.php' ) );
	}

	public static function page() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'calendar'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs = array(
			'calendar'  => __( 'Calendar', 'jc-rentals' ),
			'hours'     => __( 'Viewing hours', 'jc-rentals' ),
			'reminders' => __( 'Reminders', 'jc-rentals' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'calendar';
		}
		echo '<div class="wrap jcr-wrap-admin jcr-schedule"><h1 class="wp-heading-inline">' . esc_html__( 'Schedule', 'jc-rentals' ) . '</h1><hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'hours' === $tab ) {
			self::render_hours();
		} elseif ( 'reminders' === $tab ) {
			self::render_reminders();
		} else {
			self::render_calendar();
		}
		echo '</div>';
	}

	private static function render_calendar() {
		global $wp_locale;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$month = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', sanitize_text_field( wp_unslash( $_GET['month'] ) ) ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : substr( jcr_today(), 0, 7 );
		$first = $month . '-01';
		$dt    = new DateTimeImmutable( $first );
		$start = jcr_add_days( $first, -(int) $dt->format( 'w' ) );
		$weeks = (int) ceil( ( (int) $dt->format( 'w' ) + (int) $dt->format( 't' ) ) / 7 );
		$end   = jcr_add_days( $start, $weeks * 7 );
		$by    = array();
		foreach ( self::events( $start, $end ) as $e ) {
			$by[ $e['date'] ][] = $e;
		}
		$today = jcr_today();
		$prev  = $dt->modify( '-1 month' )->format( 'Y-m' );
		$next  = $dt->modify( '+1 month' )->format( 'Y-m' );
		$types = self::type_labels();
		?>
		<p class="description"><?php esc_html_e( 'Rent due dates, move-ins and move-outs, and viewings in one place. Rent dates come from confirmed bookings (set them on the Booking Calendar by clicking a booking).', 'jc-rentals' ); ?></p>
		<div class="jcr-sch__bar">
			<div class="jcr-sch__nav">
				<a class="button" href="<?php echo esc_url( self::url( array( 'month' => $prev ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous month', 'jc-rentals' ); ?>">&lsaquo;</a>
				<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Today', 'jc-rentals' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::url( array( 'month' => $next ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next month', 'jc-rentals' ); ?>">&rsaquo;</a>
				<h2><?php echo esc_html( wp_date( 'F Y', $dt->getTimestamp() + 43200, new DateTimeZone( 'UTC' ) ) ); ?></h2>
			</div>
			<ul class="jcr-sch__legend">
				<?php foreach ( $types as $k => $label ) : ?>
					<li class="jcr-ev--<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<table class="jcr-sch__grid">
			<thead><tr>
				<?php for ( $i = 0; $i < 7; $i++ ) : ?>
					<th><?php echo esc_html( $wp_locale ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i ) ) : '' ); ?></th>
				<?php endfor; ?>
			</tr></thead>
			<tbody>
			<?php for ( $w = 0; $w < $weeks; $w++ ) : ?>
				<tr>
				<?php
				for ( $i = 0; $i < 7; $i++ ) :
					$d     = jcr_add_days( $start, $w * 7 + $i );
					$items = isset( $by[ $d ] ) ? $by[ $d ] : array();
					$cls   = ( substr( $d, 0, 7 ) !== $month ? ' is-other' : '' ) . ( $d === $today ? ' is-today' : '' ) . ( $d < $today ? ' is-past' : '' );
					?>
					<td class="jcr-sch__day<?php echo esc_attr( $cls ); ?>">
						<span class="jcr-sch__num"><?php echo (int) substr( $d, 8, 2 ); ?></span>
						<?php foreach ( array_slice( $items, 0, 4 ) as $e ) : ?>
							<?php self::pill( $e ); ?>
						<?php endforeach; ?>
						<?php if ( count( $items ) > 4 ) : ?>
							<details class="jcr-sch__more"><summary>
								<?php
								/* translators: %d: number of more events */
								echo esc_html( sprintf( __( '+%d more', 'jc-rentals' ), count( $items ) - 4 ) );
								?>
							</summary>
								<?php foreach ( array_slice( $items, 4 ) as $e ) : ?>
									<?php self::pill( $e ); ?>
								<?php endforeach; ?>
							</details>
						<?php endif; ?>
					</td>
				<?php endfor; ?>
				</tr>
			<?php endfor; ?>
			</tbody>
		</table>

		<div class="jcr-sch__cols">
			<div class="jcr-sch__agenda">
				<h2><?php esc_html_e( 'Next 14 days', 'jc-rentals' ); ?></h2>
				<?php
				$upcoming = self::events( $today, jcr_add_days( $today, 14 ) );
				if ( ! $upcoming ) {
					echo '<p class="description">' . esc_html__( 'Nothing scheduled in the next two weeks.', 'jc-rentals' ) . '</p>';
				}
				$current = '';
				foreach ( $upcoming as $e ) {
					if ( $e['date'] !== $current ) {
						if ( $current ) {
							echo '</ul>';
						}
						$current = $e['date'];
						echo '<h3>' . esc_html( ( $current === $today ? __( 'Today', 'jc-rentals' ) . ' · ' : '' ) . jcr_format_date( $current, 'l, M j' ) ) . '</h3><ul>';
					}
					echo '<li><span class="jcr-dot jcr-ev--' . esc_attr( $e['type'] ) . '"></span><a href="' . esc_url( $e['url'] ) . '">' . esc_html( self::event_text( $e ) ) . '</a></li>';
				}
				if ( $current ) {
					echo '</ul>';
				}
				?>
			</div>
			<div class="jcr-sch__side">
				<div class="jcr-sch__card">
					<h3><?php esc_html_e( 'See this on your phone', 'jc-rentals' ); ?></h3>
					<p><?php esc_html_e( 'Add this private link to Google Calendar ("Other calendars → From URL") or your iPhone ("Settings → Calendar → Accounts → Add Subscribed Calendar"). It updates by itself.', 'jc-rentals' ); ?></p>
					<input type="text" class="widefat code" readonly value="<?php echo esc_attr( self::ical_url() ); ?>" onclick="this.select()">
					<p class="description"><?php esc_html_e( 'Keep it private: anyone with the link can see the schedule.', 'jc-rentals' ); ?></p>
				</div>
				<?php $r = self::reminder_settings(); ?>
				<div class="jcr-sch__card">
					<h3><?php esc_html_e( 'Email reminders', 'jc-rentals' ); ?></h3>
					<p>
						<?php
						echo '1' === (string) $r['enabled']
							/* translators: 1: email, 2: time */
							? esc_html( sprintf( __( 'On: a summary goes to %1$s every day after %2$s.', 'jc-rentals' ), $r['email'], jcr_format_time( sprintf( '%02d:00', (int) $r['hour'] ) ) ) )
							: esc_html__( 'Off.', 'jc-rentals' );
						?>
						<a href="<?php echo esc_url( self::url( array( 'tab' => 'reminders' ) ) ); ?>"><?php esc_html_e( 'Change', 'jc-rentals' ); ?></a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	private static function pill( $e ) {
		echo '<a class="jcr-ev jcr-ev--' . esc_attr( $e['type'] ) . '" href="' . esc_url( $e['url'] ) . '" title="' . esc_attr( self::event_text( $e ) ) . '">'
			. '<b>' . esc_html( $e['time'] ? jcr_format_time( $e['time'] ) : $e['label'] ) . '</b> '
			. esc_html( $e['property'] . ( $e['amount'] ? ' · ' . $e['amount'] : '' ) ) . '</a>';
	}

	private static function time_options( $selected ) {
		$html = '';
		for ( $m = 6 * 60; $m <= 21 * 60; $m += 30 ) {
			$v     = sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
			$html .= '<option value="' . esc_attr( $v ) . '"' . selected( $selected, $v, false ) . '>' . esc_html( jcr_format_time( $v ) ) . '</option>';
		}
		return $html;
	}

	private static function render_hours() {
		$s     = JCR_Viewings::settings();
		$names = JCR_Viewings::weekday_names();
		$next  = JCR_Viewings::slots( 0, '', 14 );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="jcr-hours">
			<?php wp_nonce_field( 'jcr_viewing_hours' ); ?>
			<input type="hidden" name="action" value="jcr_save_viewing_hours">
			<p class="description"><?php esc_html_e( 'Visitors can only request viewings inside these hours. A time that someone has already requested disappears for everyone, so you are never double-booked. Days when guests are staying in a home are skipped for that home automatically.', 'jc-rentals' ); ?></p>
			<table class="widefat striped jcr-hours__week">
				<thead><tr><th><?php esc_html_e( 'Day', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'Open', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'Hours', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'Second block (optional)', 'jc-rentals' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $names as $iso => $name ) : ?>
					<?php
					$ranges = $s['days'][ $iso ];
					$open   = ! empty( $ranges );
					$r1     = isset( $ranges[0] ) ? $ranges[0] : array( '09:00', '12:00' );
					$r2     = isset( $ranges[1] ) ? $ranges[1] : array( '', '' );
					$base   = 'hours[days][' . $iso . ']';
					?>
					<tr class="<?php echo $open ? '' : 'is-closed'; ?>">
						<th scope="row"><?php echo esc_html( $name ); ?></th>
						<td><label class="jcr-switchrow"><input type="checkbox" name="<?php echo esc_attr( $base ); ?>[open]" value="1" <?php checked( $open ); ?> data-jcr-day-open><span class="jcr-switch" aria-hidden="true"></span></label></td>
						<td>
							<select name="<?php echo esc_attr( $base ); ?>[ranges][0][from]"><?php echo self::time_options( $r1[0] ); // phpcs:ignore ?></select>
							&ndash;
							<select name="<?php echo esc_attr( $base ); ?>[ranges][0][to]"><?php echo self::time_options( $r1[1] ); // phpcs:ignore ?></select>
						</td>
						<td>
							<select name="<?php echo esc_attr( $base ); ?>[ranges][1][from]"><option value=""><?php esc_html_e( '—', 'jc-rentals' ); ?></option><?php echo self::time_options( $r2[0] ); // phpcs:ignore ?></select>
							&ndash;
							<select name="<?php echo esc_attr( $base ); ?>[ranges][1][to]"><option value=""><?php esc_html_e( '—', 'jc-rentals' ); ?></option><?php echo self::time_options( $r2[1] ); // phpcs:ignore ?></select>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<div class="jcr-hours__opts">
				<label><?php esc_html_e( 'Each viewing takes', 'jc-rentals' ); ?>
					<select name="hours[slot]">
						<?php foreach ( array( 15, 20, 30, 45, 60, 90 ) as $m ) : ?>
							<option value="<?php echo (int) $m; ?>" <?php selected( (int) $s['slot'], $m ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes */ __( '%d minutes', 'jc-rentals' ), $m ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Notice needed', 'jc-rentals' ); ?>
					<select name="hours[notice]">
						<?php foreach ( array( 0 => __( 'none', 'jc-rentals' ), 2 => __( '2 hours', 'jc-rentals' ), 6 => __( '6 hours', 'jc-rentals' ), 12 => __( '12 hours', 'jc-rentals' ), 24 => __( '1 day', 'jc-rentals' ), 48 => __( '2 days', 'jc-rentals' ) ) as $h => $label ) : ?>
							<option value="<?php echo (int) $h; ?>" <?php selected( (int) $s['notice'], $h ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Bookable up to', 'jc-rentals' ); ?>
					<select name="hours[horizon]">
						<?php foreach ( array( 14, 30, 60, 90 ) as $d ) : ?>
							<option value="<?php echo (int) $d; ?>" <?php selected( (int) $s['horizon'], $d ); ?>><?php echo esc_html( sprintf( /* translators: %d: days */ __( '%d days ahead', 'jc-rentals' ), $d ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>

			<h2><?php esc_html_e( 'Days off and blocked times', 'jc-rentals' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Leave the times empty to block the whole day (holidays, travel). Past dates are removed when you save.', 'jc-rentals' ); ?></p>
			<table class="widefat jcr-blocked" data-jcr-blocked>
				<thead><tr><th><?php esc_html_e( 'Date', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'From', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'To', 'jc-rentals' ); ?></th><th><?php esc_html_e( 'Note (only you see it)', 'jc-rentals' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( array_values( $s['blocked'] ) as $i => $b ) : ?>
					<?php self::blocked_row( $i, $b ); ?>
				<?php endforeach; ?>
				</tbody>
			</table>
			<template data-jcr-blocked-tpl><?php self::blocked_row( '__i__', array() ); ?></template>
			<p><button type="button" class="button" data-jcr-blocked-add><?php esc_html_e( '+ Block a day or time', 'jc-rentals' ); ?></button></p>
			<?php submit_button( __( 'Save viewing hours', 'jc-rentals' ) ); ?>
		</form>
		<div class="jcr-sch__card">
			<h3><?php esc_html_e( 'Open viewing times, next 14 days', 'jc-rentals' ); ?></h3>
			<?php if ( ! $next ) : ?>
				<p><?php esc_html_e( 'None. Visitors will be asked to contact you instead.', 'jc-rentals' ); ?></p>
			<?php else : ?>
				<ul class="jcr-hours__preview">
					<?php foreach ( $next as $d => $times ) : ?>
						<li><strong><?php echo esc_html( jcr_format_date( $d, 'D, M j' ) ); ?></strong> <?php echo esc_html( jcr_format_time( $times[0] ) . ' – ' . jcr_format_time( end( $times ) ) ); ?> <span class="description">(<?php echo esc_html( sprintf( /* translators: %d: slots */ _n( '%d slot', '%d slots', count( $times ), 'jc-rentals' ), count( $times ) ) ); ?>)</span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function blocked_row( $i, $b ) {
		$b    = wp_parse_args( $b, array( 'date' => '', 'from' => '', 'to' => '', 'note' => '' ) );
		$name = 'hours[blocked][' . $i . ']';
		echo '<tr><td><input type="date" name="' . esc_attr( $name ) . '[date]" value="' . esc_attr( $b['date'] ) . '"></td>'
			. '<td><select name="' . esc_attr( $name ) . '[from]"><option value="">' . esc_html__( 'All day', 'jc-rentals' ) . '</option>' . self::time_options( $b['from'] ) . '</select></td>' // phpcs:ignore
			. '<td><select name="' . esc_attr( $name ) . '[to]"><option value="">' . esc_html__( 'All day', 'jc-rentals' ) . '</option>' . self::time_options( $b['to'] ) . '</select></td>' // phpcs:ignore
			. '<td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[note]" value="' . esc_attr( $b['note'] ) . '"></td>'
			. '<td><button type="button" class="button-link button-link-delete" data-jcr-blocked-remove>' . esc_html__( 'Remove', 'jc-rentals' ) . '</button></td></tr>';
	}

	public static function save_viewing_hours() {
		check_admin_referer( 'jcr_viewing_hours' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jc-rentals' ) );
		}
		$in    = isset( $_POST['hours'] ) && is_array( $_POST['hours'] ) ? wp_unslash( $_POST['hours'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$clean = JCR_Viewings::sanitize( $in );
		$today = jcr_today();
		$clean['blocked'] = array_values(
			array_filter(
				$clean['blocked'],
				function ( $b ) use ( $today ) {
					return $b['date'] >= $today;
				}
			)
		);
		update_option( JCR_Viewings::OPTION, $clean, false );
		wp_safe_redirect( self::url( array( 'tab' => 'hours', 'jcr_msg' => 'hours' ) ) );
		exit;
	}

	private static function render_reminders() {
		$r = self::reminder_settings();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'jcr_reminders' ); ?>
			<input type="hidden" name="action" value="jcr_save_reminders">
			<p class="description"><?php esc_html_e( 'A short email each morning with today’s and tomorrow’s move-ins, move-outs and viewings, plus rent coming due. Nothing is sent on days with nothing to report.', 'jc-rentals' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Daily reminder email', 'jc-rentals' ); ?></th>
					<td><label><input type="checkbox" name="rem[enabled]" value="1" <?php checked( $r['enabled'], '1' ); ?>> <?php esc_html_e( 'Send me a daily summary', 'jc-rentals' ); ?></label></td></tr>
				<tr><th scope="row"><label for="jcr_rem_email"><?php esc_html_e( 'Send it to', 'jc-rentals' ); ?></label></th>
					<td><input type="email" class="regular-text" id="jcr_rem_email" name="rem[email]" value="<?php echo esc_attr( $r['email'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="jcr_rem_hour"><?php esc_html_e( 'Send after', 'jc-rentals' ); ?></label></th>
					<td><select id="jcr_rem_hour" name="rem[hour]">
						<?php for ( $h = 5; $h <= 20; $h++ ) : ?>
							<option value="<?php echo (int) $h; ?>" <?php selected( (int) $r['hour'], $h ); ?>><?php echo esc_html( jcr_format_time( sprintf( '%02d:00', $h ) ) ); ?></option>
						<?php endfor; ?>
					</select>
					<p class="description"><?php esc_html_e( 'WordPress sends it on the first site visit after this time, so it can arrive a little later on quiet days.', 'jc-rentals' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Include', 'jc-rentals' ); ?></th>
					<td>
						<label><input type="checkbox" name="rem[rent]" value="1" <?php checked( $r['rent'], '1' ); ?>> <?php esc_html_e( 'Rent due', 'jc-rentals' ); ?></label>
						<select name="rem[rent_days]">
							<?php foreach ( array( 0, 1, 2, 3, 5, 7 ) as $d ) : ?>
								<option value="<?php echo (int) $d; ?>" <?php selected( (int) $r['rent_days'], $d ); ?>><?php echo esc_html( 0 === $d ? __( 'on the day', 'jc-rentals' ) : sprintf( /* translators: %d: days */ _n( '%d day ahead', '%d days ahead', $d, 'jc-rentals' ), $d ) ); ?></option>
							<?php endforeach; ?>
						</select><br>
						<label><input type="checkbox" name="rem[moves]" value="1" <?php checked( $r['moves'], '1' ); ?>> <?php esc_html_e( 'Move-ins and move-outs', 'jc-rentals' ); ?></label><br>
						<label><input type="checkbox" name="rem[viewings]" value="1" <?php checked( $r['viewings'], '1' ); ?>> <?php esc_html_e( 'Viewings (requested and confirmed)', 'jc-rentals' ); ?></label>
					</td></tr>
			</table>
			<?php submit_button( __( 'Save reminders', 'jc-rentals' ) ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'jcr_test_digest' ); ?>
			<input type="hidden" name="action" value="jcr_test_digest">
			<?php submit_button( __( 'Send a test summary now', 'jc-rentals' ), 'secondary', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'Goes to the saved address, so save any changes first.', 'jc-rentals' ); ?></span>
		</form>
		<?php
	}

	public static function save_reminders() {
		check_admin_referer( 'jcr_reminders' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jc-rentals' ) );
		}
		$in = isset( $_POST['rem'] ) && is_array( $_POST['rem'] ) ? wp_unslash( $_POST['rem'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_option(
			self::REMINDERS,
			array(
				'enabled'   => empty( $in['enabled'] ) ? '0' : '1',
				'email'     => isset( $in['email'] ) ? sanitize_email( $in['email'] ) : '',
				'hour'      => max( 0, min( 23, isset( $in['hour'] ) ? (int) $in['hour'] : 7 ) ),
				'rent'      => empty( $in['rent'] ) ? '0' : '1',
				'moves'     => empty( $in['moves'] ) ? '0' : '1',
				'viewings'  => empty( $in['viewings'] ) ? '0' : '1',
				'rent_days' => max( 0, min( 14, isset( $in['rent_days'] ) ? (int) $in['rent_days'] : 3 ) ),
			),
			false
		);
		wp_safe_redirect( self::url( array( 'tab' => 'reminders', 'jcr_msg' => 'reminders' ) ) );
		exit;
	}

	public static function test_digest() {
		check_admin_referer( 'jcr_test_digest' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jc-rentals' ) );
		}
		$msg = self::maybe_send_digest( true ) ? 'digest_sent' : 'digest_failed';
		wp_safe_redirect( self::url( array( 'tab' => 'reminders', 'jcr_msg' => $msg ) ) );
		exit;
	}
}
