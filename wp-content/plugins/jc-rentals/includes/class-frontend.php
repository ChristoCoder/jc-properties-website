<?php
/**
 * Front end: assets, templates and shortcodes.
 *
 * Shortcodes (all also available as Elementor widgets):
 *   [jcr_explore]        Search bar + property list + map, filters in place.
 *   [jcr_search]         Search bar on its own (filters an explore block on the same page, otherwise goes to /properties/).
 *   [jcr_properties]     Grid of property cards. Attributes: limit, type, area, featured="yes", purpose, columns.
 *   [jcr_map]            Map of all properties (or one: id="123"). Attributes: height, zoom.
 *   [jcr_booking]        Booking / inquiry widget for a property (id defaults to the current one).
 *   [jcr_calendar]       Availability calendar for a property.
 *   [jcr_gallery]        Photo mosaic + lightbox for a property.
 *   [jcr_amenities]      Amenity list for a property.
 *   [jcr_facts]          Beds / baths / guests / size row for a property.
 *   [jcr_contact_form]   General contact form (emails the owner).
 */

defined( 'ABSPATH' ) || exit;

class JCR_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'sri_script' ), 10, 2 );
		add_filter( 'style_loader_tag', array( __CLASS__, 'sri_style' ), 10, 2 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 9 );
		add_action( 'wp_head', array( __CLASS__, 'social_meta' ), 5 );

		$codes = array(
			'jcr_explore'      => 'sc_explore',
			'jcr_search'       => 'sc_search',
			'jcr_properties'   => 'sc_properties',
			'jcr_map'          => 'sc_map',
			'jcr_booking'      => 'sc_booking',
			'jcr_calendar'     => 'sc_calendar',
			'jcr_gallery'      => 'sc_gallery',
			'jcr_amenities'    => 'sc_amenities',
			'jcr_facts'        => 'sc_facts',
			'jcr_contact_form' => 'sc_contact_form',
		);
		foreach ( $codes as $tag => $method ) {
			add_shortcode( $tag, array( __CLASS__, $method ) );
		}
	}

	/* Assets -------------------------------------------------------------- */

	private static function ver( $rel ) {
		$file = JCR_DIR . $rel;
		return JCR_VERSION . '.' . ( file_exists( $file ) ? filemtime( $file ) : '0' );
	}

	public static function register_assets() {
		if ( wp_script_is( 'jcr-frontend', 'registered' ) ) {
			return;
		}
		wp_register_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		wp_register_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		wp_register_style( 'jcr-frontend', JCR_URL . 'assets/css/frontend.css', array(), self::ver( 'assets/css/frontend.css' ) );
		wp_register_script( 'jcr-calendar', JCR_URL . 'assets/js/calendar.js', array(), self::ver( 'assets/js/calendar.js' ), true );
		wp_register_script( 'jcr-frontend', JCR_URL . 'assets/js/frontend.js', array( 'jcr-calendar' ), self::ver( 'assets/js/frontend.js' ), true );
		wp_add_inline_script( 'jcr-calendar', 'window.JCR = ' . self::json( self::config() ) . ';', 'before' );
	}

	public static function assets() {
		self::register_assets();
		wp_enqueue_style( 'jcr-frontend' );
	}

	/** Enqueue the scripts a block needs (called while rendering). */
	public static function need( $map = false ) {
		self::register_assets();
		wp_enqueue_style( 'jcr-frontend' );
		wp_enqueue_script( 'jcr-frontend' );
		if ( $map ) {
			wp_enqueue_style( 'leaflet' );
			wp_enqueue_script( 'leaflet' );
		}
	}

	public static function sri_script( $tag, $handle ) {
		if ( 'leaflet' === $handle ) {
			$tag = str_replace( ' src=', ' integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" src=', $tag );
		}
		return $tag;
	}

	public static function sri_style( $tag, $handle ) {
		if ( 'leaflet' === $handle ) {
			$tag = str_replace( ' href=', ' integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" href=', $tag );
		}
		return $tag;
	}

	public static function json( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	private static function config() {
		$icons = array();
		foreach ( array( 'pin', 'bed', 'bath', 'users', 'area', 'close', 'left', 'right', 'check', 'whatsapp', 'calendar', 'search', 'map', 'list', 'photos', 'info', 'home' ) as $i ) {
			$icons[ $i ] = jcr_icon( $i );
		}
		return array(
			'rest'     => esc_url_raw( rest_url( JCR_Rest::NS . '/' ) ),
			'today'    => jcr_today(),
			'currency' => jcr_setting( 'currency' ),
			'whatsapp' => preg_replace( '/\D+/', '', (string) jcr_setting( 'whatsapp' ) ),
			'phone'    => jcr_setting( 'phone' ),
			'archive'  => get_post_type_archive_link( JCR_PT ),
			'note'     => jcr_setting( 'booking_note' ),
			'map'      => array(
				'lat'         => (float) jcr_setting( 'map_lat' ),
				'lng'         => (float) jcr_setting( 'map_lng' ),
				'zoom'        => (int) jcr_setting( 'map_zoom' ),
				'tiles'       => jcr_setting( 'map_tiles' ),
				'attribution' => jcr_setting( 'map_attribution' ),
			),
			'icons'    => $icons,
			'i18n'     => array(
				'addDate'        => __( 'Add date', 'jc-rentals' ),
				'checkin'        => __( 'Check-in', 'jc-rentals' ),
				'checkout'       => __( 'Check-out', 'jc-rentals' ),
				'movein'         => __( 'Move-in', 'jc-rentals' ),
				'moveout'        => __( 'Move-out', 'jc-rentals' ),
				'guests'         => __( 'Guests', 'jc-rentals' ),
				'night'          => __( 'night', 'jc-rentals' ),
				'nights'         => __( 'nights', 'jc-rentals' ),
				'month'          => __( 'month', 'jc-rentals' ),
				'months'         => __( 'months', 'jc-rentals' ),
				'week'           => __( 'week', 'jc-rentals' ),
				'weeks'          => __( 'weeks', 'jc-rentals' ),
				'total'          => __( 'Estimated total', 'jc-rentals' ),
				'requestBook'    => __( 'Request to book', 'jc-rentals' ),
				'sendRequest'    => __( 'Send booking request', 'jc-rentals' ),
				'sendInquiry'    => __( 'Send inquiry', 'jc-rentals' ),
				'name'           => __( 'Full name', 'jc-rentals' ),
				'email'          => __( 'Email', 'jc-rentals' ),
				'phone'          => __( 'Phone / WhatsApp', 'jc-rentals' ),
				'message'        => __( 'Message (optional)', 'jc-rentals' ),
				'messageInq'     => __( 'What would you like to know?', 'jc-rentals' ),
				'sending'        => __( 'Sending…', 'jc-rentals' ),
				'sent'           => __( 'Request sent!', 'jc-rentals' ),
				'error'          => __( 'Something went wrong. Please try again or contact us on WhatsApp.', 'jc-rentals' ),
				'needDates'      => __( 'Choose your dates first.', 'jc-rentals' ),
				'needFields'     => __( 'Please enter your name and a valid email.', 'jc-rentals' ),
				'selectCheckin'  => __( 'Select a start date', 'jc-rentals' ),
				'selectCheckout' => __( 'Select an end date', 'jc-rentals' ),
				/* translators: %d: nights */
				'minStay'        => __( 'Minimum stay: %d nights', 'jc-rentals' ),
				'clear'          => __( 'Clear dates', 'jc-rentals' ),
				'done'           => __( 'Done', 'jc-rentals' ),
				'viewDetails'    => __( 'View details', 'jc-rentals' ),
				'book'           => __( 'Book', 'jc-rentals' ),
				'inquire'        => __( 'Inquire', 'jc-rentals' ),
				'whatsapp'       => __( 'Ask on WhatsApp', 'jc-rentals' ),
				'whatsappMsg'    => __( "Hi! I'm interested in", 'jc-rentals' ),
				'place'          => __( 'property', 'jc-rentals' ),
				'places'         => __( 'properties', 'jc-rentals' ),
				'available'      => __( 'available', 'jc-rentals' ),
				'showMap'        => __( 'Show map', 'jc-rentals' ),
				'showList'       => __( 'Show list', 'jc-rentals' ),
				'rentedNotice'   => __( "This home is currently rented. Send us a message and we'll let you know as soon as it's available again.", 'jc-rentals' ),
				'saleNotice'     => __( "Interested in this property? Send us a message and we'll get right back to you.", 'jc-rentals' ),
				'longTermHint'   => __( 'Pick your move-in date, then your planned move-out date.', 'jc-rentals' ),
				'photo'          => __( 'Photo', 'jc-rentals' ),
				'of'             => __( 'of', 'jc-rentals' ),
				'copied'         => __( 'Link copied', 'jc-rentals' ),
				'unavailable'    => __( 'Unavailable', 'jc-rentals' ),
				'requestViewing' => __( 'Request viewing', 'jc-rentals' ),
				'viewingTitle'   => __( 'Request a viewing', 'jc-rentals' ),
				'viewingIntro'   => __( "Choose a day and one of the open times. We'll confirm by phone, WhatsApp or email.", 'jc-rentals' ),
				'pickDayFirst'   => __( 'Pick a day to see the open times.', 'jc-rentals' ),
				'noViewingTimes' => __( "There are no open viewing times right now. Message us on WhatsApp and we'll find a time that works.", 'jc-rentals' ),
				'needTime'       => __( 'Please choose a day and a time.', 'jc-rentals' ),
				'viewingDay'     => __( 'Preferred day', 'jc-rentals' ),
				'viewingTime'    => __( 'Preferred time', 'jc-rentals' ),
				'sendViewing'    => __( 'Send viewing request', 'jc-rentals' ),
				'viewingSent'    => __( 'Viewing requested!', 'jc-rentals' ),
				'needDay'        => __( 'Please choose a day from today onwards.', 'jc-rentals' ),
				'occupiedDay'    => __( 'Guests are staying there that day. Please choose another day.', 'jc-rentals' ),
				'wantViewing'    => __( 'Want to see it first?', 'jc-rentals' ),
				'reduced'        => __( 'Price reduced', 'jc-rentals' ),
				'needMoveIn'     => __( 'Choose your move-in date first.', 'jc-rentals' ),
				'moveInMonth'    => __( 'Move-in month', 'jc-rentals' ),
				'pickMonth'      => __( 'Choose a month', 'jc-rentals' ),
				'stayLength'     => __( 'Length of stay', 'jc-rentals' ),
				'leaseLength'    => __( 'Lease length', 'jc-rentals' ),
				'selectMoveIn'   => __( 'Select your move-in date', 'jc-rentals' ),
				'taken'          => __( 'Taken', 'jc-rentals' ),
				'totalRent'      => __( 'Total rent', 'jc-rentals' ),
				'year'           => __( 'year', 'jc-rentals' ),
				'years'          => __( 'years', 'jc-rentals' ),
			),
		);
	}

	/* Templates ----------------------------------------------------------- */

	public static function locate( $name ) {
		$theme = locate_template( array( 'jc-rentals/' . $name ) );
		return $theme ? $theme : JCR_DIR . 'templates/' . $name;
	}

	public static function template_include( $template ) {
		if ( is_singular( JCR_PT ) ) {
			return self::locate( 'single-property.php' );
		}
		if ( is_post_type_archive( JCR_PT ) || is_tax( array( 'jc_type', 'jc_area' ) ) ) {
			return self::locate( 'archive-property.php' );
		}
		return $template;
	}

	/** Open Graph tags so shared links (WhatsApp, Facebook) show the cover photo. Skipped if an SEO plugin is active. */
	public static function social_meta() {
		if ( ! is_singular( JCR_PT ) || defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}
		$p = jcr_property( get_queried_object_id() );
		if ( ! $p ) {
			return;
		}
		$desc = wp_strip_all_tags( jcr_facts_line( $p, true ) . ' · ' . jcr_location_line( $p ) );
		echo '<meta property="og:type" content="website">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( wp_strip_all_tags( $p['title'] ) ) . '">' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( $p['url'] ) . '">' . "\n";
		if ( $p['images'] ) {
			echo '<meta property="og:image" content="' . esc_url( $p['images'][0]['src'] ) . '">' . "\n";
		}
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}

	/* Building blocks ----------------------------------------------------- */

	/** Search filters from the URL. */
	public static function request_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$get = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		};
		// phpcs:enable
		$f = array(
			'checkin'  => jcr_date( $get( 'checkin' ) ),
			'checkout' => jcr_date( $get( 'checkout' ) ),
			'guests'   => absint( $get( 'guests' ) ),
			'area'     => sanitize_title( $get( 'area' ) ),
			'type'     => sanitize_title( $get( 'type' ) ),
		);
		if ( ! $f['checkin'] || ! $f['checkout'] || $f['checkout'] <= $f['checkin'] ) {
			$f['checkin']  = '';
			$f['checkout'] = '';
		}
		return $f;
	}

	private static function current_property_id( $atts_id ) {
		$id = absint( $atts_id );
		if ( ! $id && is_singular( JCR_PT ) ) {
			$id = get_queried_object_id();
		}
		if ( ! $id && JCR_PT === get_post_type() ) {
			$id = get_the_ID();
		}
		return $id;
	}

	public static function card( $p ) {
		$status = isset( $p['availability'] ) ? $p['availability'] : JCR_Bookings::status( $p['id'], $p['purpose'] );
		$imgs   = array_slice( $p['images'], 0, 6 );
		$book   = ( 'sale' === $p['purpose'] || 'rented' === $status['code'] ) ? __( 'Inquire', 'jc-rentals' ) : __( 'Book', 'jc-rentals' );
		$title  = wp_strip_all_tags( $p['title'] );
		ob_start();
		?>
		<article class="jcr-card<?php echo $p['featured'] ? ' is-featured' : ''; ?>" data-id="<?php echo (int) $p['id']; ?>" data-area="<?php echo esc_attr( implode( ' ', $p['area_slugs'] ) ); ?>" data-type="<?php echo esc_attr( implode( ' ', $p['type_slugs'] ) ); ?>" data-guests="<?php echo (int) $p['guests']; ?>">
			<div class="jcr-card__media">
				<a class="jcr-card__slides" href="<?php echo esc_url( $p['url'] ); ?>" tabindex="-1" aria-hidden="true">
					<?php
					foreach ( $imgs as $i => $img ) {
						$tag = wp_get_attachment_image(
							$img['id'],
							'jcr_card',
							false,
							array(
								'class'   => 'jcr-card__img',
								'loading' => 'lazy',
								'sizes'   => '(max-width: 640px) 92vw, 320px',
								'alt'     => 0 === $i ? $title : '',
							)
						);
						// Only the cover loads with the page; the rest load when the visitor starts browsing the photos.
						if ( $i > 0 ) {
							$tag = str_replace( array( ' src=', ' srcset=' ), array( ' data-src=', ' data-srcset=' ), $tag );
						}
						echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput
					}
					if ( ! $imgs ) {
						echo '<span class="jcr-card__noimg">' . jcr_icon( 'home' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
					?>
				</a>
				<?php if ( count( $imgs ) > 1 ) : ?>
					<button type="button" class="jcr-card__nav is-prev" aria-label="<?php esc_attr_e( 'Previous photo', 'jc-rentals' ); ?>"><?php echo jcr_icon( 'left' ); // phpcs:ignore ?></button>
					<button type="button" class="jcr-card__nav is-next" aria-label="<?php esc_attr_e( 'Next photo', 'jc-rentals' ); ?>"><?php echo jcr_icon( 'right' ); // phpcs:ignore ?></button>
					<div class="jcr-card__dots" aria-hidden="true"><?php echo str_repeat( '<i></i>', count( $imgs ) ); // phpcs:ignore ?></div>
				<?php endif; ?>
				<div class="jcr-card__badges">
					<?php if ( $p['reduced'] ) : ?>
						<span class="jcr-badge jcr-badge--deal"><?php echo jcr_icon( 'tag' ); // phpcs:ignore ?><?php esc_html_e( 'Price reduced', 'jc-rentals' ); ?></span>
					<?php endif; ?>
					<?php if ( $p['badge'] ) : ?>
						<span class="jcr-badge"><?php echo esc_html( $p['badge'] ); ?></span>
					<?php elseif ( $p['featured'] ) : ?>
						<span class="jcr-badge"><?php esc_html_e( 'Featured', 'jc-rentals' ); ?></span>
					<?php endif; ?>
				</div>
				<span class="jcr-chip jcr-chip--<?php echo esc_attr( $status['code'] ); ?>"><?php echo esc_html( $status['label'] ); ?></span>
			</div>
			<div class="jcr-card__body">
				<h3 class="jcr-card__title"><a href="<?php echo esc_url( $p['url'] ); ?>"><?php echo esc_html( $title ); ?></a></h3>
				<p class="jcr-card__loc"><?php echo esc_html( jcr_location_line( $p ) ); ?></p>
				<?php $facts = jcr_facts_line( $p ); ?>
				<?php if ( $facts ) : ?>
					<p class="jcr-card__facts"><?php echo esc_html( $facts ); ?></p>
				<?php endif; ?>
				<div class="jcr-card__foot">
					<?php echo jcr_price_html( $p ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="jcr-card__actions">
						<?php if ( jcr_viewing_allowed( $status ) ) : // Nobody living/staying there, so it can be shown. ?>
							<button type="button" class="jcr-btn jcr-btn--sm jcr-btn--ghost" data-jcr-viewing="<?php echo (int) $p['id']; ?>"><?php esc_html_e( 'Request viewing', 'jc-rentals' ); ?></button>
						<?php endif; ?>
						<button type="button" class="jcr-btn jcr-btn--sm jcr-btn--dark" data-jcr-book="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $book ); ?></button>
					</div>
				</div>
			</div>
		</article>
		<?php
		return ob_get_clean();
	}

	private static function data_script( $props, $extra = array() ) {
		$data = array_merge( array( 'props' => array_map( 'jcr_property_js', $props ) ), $extra );
		return '<script type="application/json" class="jcr-json">' . self::json( $data ) . '</script>';
	}

	public static function search_form( $args = array() ) {
		$a     = wp_parse_args(
			$args,
			array(
				'filters' => self::request_filters(),
				'action'  => jcr_listing_url( 'rent' ),
				'class'   => '',
			)
		);
		$f     = $a['filters'];
		$areas = get_terms(
			array(
				'taxonomy'   => 'jc_area',
				'hide_empty' => true,
			)
		);
		$fmt   = function ( $d ) {
			return $d ? jcr_format_date( $d, 'M j' ) : __( 'Add date', 'jc-rentals' );
		};
		$uid   = wp_unique_id( 'jcr-s' );
		ob_start();
		?>
		<form class="jcr-search <?php echo esc_attr( $a['class'] ); ?>" action="<?php echo esc_url( $a['action'] ); ?>" method="get" role="search">
			<div class="jcr-search__field jcr-search__field--area">
				<label for="<?php echo esc_attr( $uid ); ?>-area"><?php esc_html_e( 'Area', 'jc-rentals' ); ?></label>
				<select name="area" id="<?php echo esc_attr( $uid ); ?>-area" class="jcr-search__select">
					<option value=""><?php esc_html_e( 'All of Belmopan', 'jc-rentals' ); ?></option>
					<?php if ( ! is_wp_error( $areas ) ) : ?>
						<?php foreach ( $areas as $term ) : ?>
							<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $f['area'], $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>
			<button type="button" class="jcr-search__field jcr-search__date" data-jcr-open="checkin">
				<span class="jcr-search__label"><?php esc_html_e( 'Check in', 'jc-rentals' ); ?></span>
				<span class="jcr-search__value" data-jcr-label="checkin"><?php echo esc_html( $fmt( $f['checkin'] ) ); ?></span>
			</button>
			<button type="button" class="jcr-search__field jcr-search__date" data-jcr-open="checkout">
				<span class="jcr-search__label"><?php esc_html_e( 'Check out', 'jc-rentals' ); ?></span>
				<span class="jcr-search__value" data-jcr-label="checkout"><?php echo esc_html( $fmt( $f['checkout'] ) ); ?></span>
			</button>
			<div class="jcr-search__field jcr-search__field--guests">
				<label for="<?php echo esc_attr( $uid ); ?>-guests"><?php esc_html_e( 'Guests', 'jc-rentals' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $uid ); ?>-guests" name="guests" min="1" max="30" inputmode="numeric" placeholder="<?php esc_attr_e( 'Add guests', 'jc-rentals' ); ?>" value="<?php echo $f['guests'] ? (int) $f['guests'] : ''; ?>">
			</div>
			<input type="hidden" name="checkin" value="<?php echo esc_attr( $f['checkin'] ); ?>">
			<input type="hidden" name="checkout" value="<?php echo esc_attr( $f['checkout'] ); ?>">
			<button type="submit" class="jcr-search__submit"><?php echo jcr_icon( 'search' ); // phpcs:ignore ?><span><?php esc_html_e( 'Search', 'jc-rentals' ); ?></span></button>
			<div class="jcr-search__pop" hidden>
				<div class="jcr-search__cal"></div>
				<div class="jcr-search__popfoot">
					<button type="button" class="jcr-link" data-jcr-clear><?php esc_html_e( 'Clear dates', 'jc-rentals' ); ?></button>
					<button type="button" class="jcr-btn jcr-btn--sm" data-jcr-done><?php esc_html_e( 'Done', 'jc-rentals' ); ?></button>
				</div>
			</div>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function facts( $p ) {
		$items = array();
		if ( $p['types'] ) {
			$items[] = array( 'home', $p['types'][0] );
		}
		if ( '' !== $p['beds'] ) {
			/* translators: %s: bedrooms */
			$items[] = array( 'bed', sprintf( _n( '%s bedroom', '%s bedrooms', (float) $p['beds'], 'jc-rentals' ), $p['beds'] ) );
		}
		if ( '' !== $p['baths'] ) {
			/* translators: %s: bathrooms */
			$items[] = array( 'bath', sprintf( _n( '%s bathroom', '%s bathrooms', (float) $p['baths'], 'jc-rentals' ), $p['baths'] ) );
		}
		if ( $p['guests'] ) {
			/* translators: %d: guests */
			$items[] = array( 'users', sprintf( _n( 'Up to %d guest', 'Up to %d guests', $p['guests'], 'jc-rentals' ), $p['guests'] ) );
		}
		if ( '' !== $p['sqft'] && (float) $p['sqft'] > 0 ) {
			$items[] = array( 'area', number_format_i18n( (float) $p['sqft'] ) . ' ' . __( 'sq ft', 'jc-rentals' ) );
		}
		if ( ! $items ) {
			return '';
		}
		$html = '<ul class="jcr-facts">';
		foreach ( $items as $it ) {
			$html .= '<li>' . jcr_icon( $it[0] ) . '<span>' . esc_html( $it[1] ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	public static function amenities( $p ) {
		if ( ! $p['amenities'] ) {
			return '';
		}
		$html = '<ul class="jcr-amenities">';
		foreach ( $p['amenities'] as $a ) {
			$html .= '<li>' . jcr_icon( $a['icon'] ) . '<span>' . esc_html( $a['name'] ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	public static function details( $p ) {
		$rows = $p['details'];
		if ( $p['checkin'] ) {
			$rows[] = array( 'label' => __( 'Check-in', 'jc-rentals' ), 'value' => $p['checkin'] );
		}
		if ( $p['checkout'] ) {
			$rows[] = array( 'label' => __( 'Check-out', 'jc-rentals' ), 'value' => $p['checkout'] );
		}
		if ( $p['min_stay'] > 1 && 'rent' === $p['purpose'] ) {
			if ( 'year' === $p['period'] ) {
				$n = max( 1, (int) round( $p['min_stay'] / 365 ) );
				/* translators: %d: years */
				$min = sprintf( _n( '%d year', '%d years', $n, 'jc-rentals' ), $n );
			} elseif ( 'month' === $p['period'] ) {
				$n = max( 1, (int) round( $p['min_stay'] / 30 ) );
				/* translators: %d: months */
				$min = sprintf( _n( '%d month', '%d months', $n, 'jc-rentals' ), $n );
			} else {
				/* translators: %d: nights */
				$min = sprintf( _n( '%d night', '%d nights', $p['min_stay'], 'jc-rentals' ), $p['min_stay'] );
			}
			$rows[] = array( 'label' => __( 'Minimum stay', 'jc-rentals' ), 'value' => $min );
		}
		if ( $p['price_note'] ) {
			$rows[] = array( 'label' => __( 'Pricing', 'jc-rentals' ), 'value' => $p['price_note'] );
		}
		if ( ! $rows ) {
			return '';
		}
		$html = '<dl class="jcr-details">';
		foreach ( $rows as $r ) {
			$html .= '<div><dt>' . esc_html( isset( $r['label'] ) ? $r['label'] : '' ) . '</dt><dd>' . esc_html( isset( $r['value'] ) ? $r['value'] : '' ) . '</dd></div>';
		}
		return $html . '</dl>';
	}

	public static function gallery( $p ) {
		$imgs = $p['images'];
		if ( ! $imgs ) {
			return '';
		}
		self::need();
		$count = count( $imgs );
		$title = wp_strip_all_tags( $p['title'] );
		$html  = '<div class="jcr-gallery jcr-gallery--n' . min( 5, $count ) . '" data-jcr-gallery>';
		foreach ( array_slice( $imgs, 0, 5 ) as $i => $img ) {
			$html .= '<button type="button" class="jcr-gallery__item" data-index="' . $i . '" aria-label="' . esc_attr( sprintf( /* translators: %d: photo number */ __( 'Open photo %d', 'jc-rentals' ), $i + 1 ) ) . '">';
			$html .= wp_get_attachment_image(
				$img['id'],
				0 === $i ? 'large' : 'medium_large',
				false,
				array(
					'loading'       => 0 === $i ? 'eager' : 'lazy',
					'fetchpriority' => 0 === $i ? 'high' : 'auto',
					'sizes'         => 0 === $i ? '(max-width: 800px) 100vw, 760px' : '(max-width: 800px) 50vw, 420px',
					'alt'           => $img['alt'] ? $img['alt'] : $title,
				)
			);
			$html .= '</button>';
		}
		if ( $count > 1 ) {
			/* translators: %d: number of photos */
			$html .= '<button type="button" class="jcr-gallery__all" data-index="0">' . jcr_icon( 'photos' ) . esc_html( sprintf( __( 'Show all %d photos', 'jc-rentals' ), $count ) ) . '</button>';
		}
		$list = array();
		foreach ( $imgs as $img ) {
			$list[] = array(
				'src' => $img['full'] ? $img['full'] : $img['src'],
				'alt' => $img['alt'] ? $img['alt'] : $title,
			);
		}
		$html .= '<script type="application/json" class="jcr-gallery-json">' . self::json( $list ) . '</script></div>';
		return $html;
	}

	private static function property_with_availability( $p ) {
		$data                 = jcr_property_js( $p );
		$data['availability'] = JCR_Bookings::public_ranges( $p['id'] );
		return $data;
	}

	public static function booking_widget( $p ) {
		self::need();
		$wa = jcr_whatsapp_url( __( "Hi! I'm interested in", 'jc-rentals' ) . ' ' . wp_strip_all_tags( $p['title'] ) . ' ' . $p['url'] );
		ob_start();
		?>
		<div class="jcr-booking" data-jcr-booking="<?php echo (int) $p['id']; ?>">
			<div class="jcr-bw">
				<div class="jcr-bw__price"><?php echo jcr_price_html( $p ); // phpcs:ignore ?></div>
				<noscript>
					<p><?php esc_html_e( 'To book this property, call or WhatsApp us:', 'jc-rentals' ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', jcr_setting( 'phone' ) ) ); ?>"><?php echo esc_html( jcr_setting( 'phone' ) ); ?></a></p>
					<?php if ( $wa ) : ?><p><a class="jcr-btn jcr-btn--whatsapp" href="<?php echo esc_url( $wa ); ?>"><?php esc_html_e( 'Ask on WhatsApp', 'jc-rentals' ); ?></a></p><?php endif; ?>
				</noscript>
			</div>
			<script type="application/json" class="jcr-json"><?php echo self::json( array( 'props' => array( self::property_with_availability( $p ) ) ) ); // phpcs:ignore ?></script>
		</div>
		<?php
		return ob_get_clean();
	}

	/* Shortcodes ---------------------------------------------------------- */

	public static function sc_explore( $atts ) {
		$a = shortcode_atts(
			array(
				'search' => 'yes',
				'map'    => 'yes',
				'type'   => '',
				'area'    => '',
				'title'   => '',
				'purpose' => '',
			),
			$atts,
			'jcr_explore'
		);
		$purpose  = in_array( $a['purpose'], array( 'rent', 'sale' ), true ) ? $a['purpose'] : '';
		$show_map = 'no' !== $a['map'];
		if ( 'sale' === $purpose ) {
			$a['search'] = 'no'; // Dates and guests don't apply to sales.
		}
		self::need( $show_map );

		$f = self::request_filters();
		if ( $a['area'] && ! $f['area'] ) {
			$f['area'] = sanitize_title( $a['area'] );
		}
		if ( $a['type'] && ! $f['type'] ) {
			$f['type'] = sanitize_title( $a['type'] );
		}
		$all       = jcr_get_properties( array( 'purpose' => $purpose ) );
		$available = null;
		if ( $f['checkin'] && $f['checkout'] ) {
			$available = wp_list_pluck(
				jcr_get_properties(
					array(
						'checkin'  => $f['checkin'],
						'checkout' => $f['checkout'],
						'purpose'  => $purpose,
					)
				),
				'id'
			);
		}
		// Type filter chips: only types that visible properties actually use.
		$types = array();
		foreach ( $all as $p ) {
			foreach ( $p['type_slugs'] as $i => $slug ) {
				$types[ $slug ] = $p['types'][ $i ];
			}
		}
		asort( $types );

		$visible = 0;
		$cards   = '';
		foreach ( $all as $p ) {
			$show = ( ! $f['area'] || in_array( $f['area'], $p['area_slugs'], true ) )
				&& ( ! $f['type'] || in_array( $f['type'], $p['type_slugs'], true ) )
				&& ( ! $f['guests'] || ! $p['guests'] || $p['guests'] >= $f['guests'] )
				&& ( null === $available || in_array( $p['id'], $available, true ) );
			$card = self::card( $p );
			if ( ! $show ) {
				$card = preg_replace( '/^(\s*<article\b)/', '$1 hidden', $card, 1 );
			} else {
				++$visible;
			}
			$cards .= $card;
		}

		ob_start();
		?>
		<section class="jcr-explore<?php echo $show_map ? ' has-map' : ''; ?>" data-jcr-explore>
			<?php if ( $a['title'] ) : ?>
				<h2 class="jcr-explore__title"><?php echo esc_html( $a['title'] ); ?></h2>
			<?php endif; ?>
			<?php if ( 'no' !== $a['search'] ) : ?>
				<div class="jcr-explore__search"><?php echo self::search_form( array( 'filters' => $f, 'action' => jcr_listing_url( $purpose ) ) ); // phpcs:ignore ?></div>
			<?php endif; ?>
			<div class="jcr-explore__bar">
				<p class="jcr-explore__count" aria-live="polite"><strong data-jcr-count><?php echo (int) $visible; ?></strong> <span data-jcr-count-label><?php echo esc_html( 1 === $visible ? __( 'property', 'jc-rentals' ) : __( 'properties', 'jc-rentals' ) ); ?></span><span data-jcr-dates-label><?php echo $f['checkin'] ? esc_html( ' · ' . jcr_format_date( $f['checkin'], 'M j' ) . ' – ' . jcr_format_date( $f['checkout'], 'M j' ) ) : ''; ?></span></p>
				<?php if ( count( $types ) > 1 ) : ?>
					<div class="jcr-chips" role="group" aria-label="<?php esc_attr_e( 'Property type', 'jc-rentals' ); ?>">
						<button type="button" class="jcr-chipbtn<?php echo $f['type'] ? '' : ' is-active'; ?>" data-jcr-type=""><?php esc_html_e( 'All', 'jc-rentals' ); ?></button>
						<?php foreach ( $types as $slug => $name ) : ?>
							<button type="button" class="jcr-chipbtn<?php echo $f['type'] === $slug ? ' is-active' : ''; ?>" data-jcr-type="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<div class="jcr-explore__layout">
				<div class="jcr-explore__list">
					<div class="jcr-grid"><?php echo $cards; // phpcs:ignore ?></div>
					<div class="jcr-empty"<?php echo $visible ? ' hidden' : ''; ?>>
						<?php if ( ! $all ) : ?>
							<?php echo jcr_icon( 'home' ); // phpcs:ignore ?>
							<h3><?php echo esc_html( 'sale' === $purpose ? __( 'Nothing for sale right now', 'jc-rentals' ) : __( 'No homes listed right now', 'jc-rentals' ) ); ?></h3>
							<p><?php esc_html_e( 'New listings come up often. Tell us what you are looking for and we will let you know when something fits.', 'jc-rentals' ); ?></p>
							<?php $contact = get_page_by_path( 'contact' ); ?>
							<?php if ( $contact ) : ?>
								<a class="jcr-btn jcr-btn--ghost" href="<?php echo esc_url( get_permalink( $contact ) ); ?>"><?php esc_html_e( 'Contact us', 'jc-rentals' ); ?></a>
							<?php endif; ?>
						<?php else : ?>
							<?php echo jcr_icon( 'calendar' ); // phpcs:ignore ?>
							<h3><?php esc_html_e( 'No matching properties', 'jc-rentals' ); ?></h3>
							<p><?php esc_html_e( 'Try different dates or fewer filters, or message us. New homes come up often.', 'jc-rentals' ); ?></p>
							<button type="button" class="jcr-btn jcr-btn--ghost" data-jcr-reset><?php esc_html_e( 'Clear filters', 'jc-rentals' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( $show_map ) : ?>
					<div class="jcr-explore__map"><div class="jcr-map" data-jcr-map></div></div>
				<?php endif; ?>
			</div>
			<?php if ( $show_map ) : ?>
				<button type="button" class="jcr-explore__toggle" data-jcr-toggle><?php echo jcr_icon( 'map' ); // phpcs:ignore ?><span><?php esc_html_e( 'Show map', 'jc-rentals' ); ?></span></button>
			<?php endif; ?>
			<?php echo self::data_script( $all, array( 'filters' => $f, 'available' => $available ) ); // phpcs:ignore ?>
		</section>
		<?php
		return ob_get_clean();
	}

	public static function sc_search( $atts ) {
		$a = shortcode_atts( array( 'class' => '' ), $atts, 'jcr_search' );
		self::need();
		return self::search_form( array( 'class' => 'jcr-search--standalone ' . $a['class'] ) );
	}

	public static function sc_properties( $atts ) {
		$a = shortcode_atts(
			array(
				'limit'    => 6,
				'type'     => '',
				'area'     => '',
				'featured' => '',
				'purpose'  => '',
				'columns'  => 3,
				'exclude'  => '',
			),
			$atts,
			'jcr_properties'
		);
		self::need();
		$props = jcr_get_properties(
			array(
				'limit'    => (int) $a['limit'],
				'type'     => $a['type'],
				'area'     => $a['area'],
				'featured' => 'yes' === $a['featured'],
				'purpose'  => in_array( $a['purpose'], array( 'rent', 'sale' ), true ) ? $a['purpose'] : '',
				'exclude'  => array_filter( array_map( 'absint', explode( ',', (string) $a['exclude'] ) ) ),
			)
		);
		if ( ! $props ) {
			return '<p class="jcr-none">' . esc_html__( 'No properties to show right now.', 'jc-rentals' ) . '</p>';
		}
		$html = '<div class="jcr-grid jcr-grid--cols-' . max( 1, min( 4, (int) $a['columns'] ) ) . '">';
		foreach ( $props as $p ) {
			$html .= self::card( $p );
		}
		return $html . '</div>' . self::data_script( $props );
	}

	public static function sc_map( $atts ) {
		$a = shortcode_atts(
			array(
				'id'     => '',
				'height' => '',
				'zoom'   => '',
			),
			$atts,
			'jcr_map'
		);
		self::need( true );
		$single = absint( $a['id'] );
		if ( 'current' === $a['id'] ) {
			$single = self::current_property_id( 0 );
		}
		if ( $single ) {
			$p     = jcr_property( $single );
			$props = $p ? array( $p ) : array();
		} else {
			$props = jcr_get_properties();
		}
		$style = $a['height'] ? ' style="--jcr-map-h:' . (int) $a['height'] . 'px"' : '';
		return '<div class="jcr-mapblock' . ( $single ? ' is-single' : '' ) . '"' . $style . ' data-jcr-mapblock data-zoom="' . esc_attr( (int) $a['zoom'] ) . '"><div class="jcr-map" data-jcr-map></div>'
			. self::data_script( $props, array( 'single' => (bool) $single ) ) . '</div>';
	}

	public static function sc_booking( $atts ) {
		$a = shortcode_atts( array( 'id' => '' ), $atts, 'jcr_booking' );
		$p = jcr_property( self::current_property_id( $a['id'] ) );
		return $p ? self::booking_widget( $p ) : '';
	}

	public static function sc_calendar( $atts ) {
		$a = shortcode_atts(
			array(
				'id'     => '',
				'months' => 2,
			),
			$atts,
			'jcr_calendar'
		);
		$p = jcr_property( self::current_property_id( $a['id'] ) );
		if ( ! $p ) {
			return '';
		}
		self::need();
		ob_start();
		?>
		<div class="jcr-availability" data-jcr-availability="<?php echo (int) $p['id']; ?>" data-months="<?php echo (int) $a['months']; ?>">
			<div class="jcr-availability__cal"></div>
			<ul class="jcr-legend"<?php echo 'year' === $p['period'] ? ' hidden' : ''; ?>>
				<li><i class="is-free"></i><?php esc_html_e( 'Available', 'jc-rentals' ); ?></li>
				<li><i class="is-booked"></i><?php esc_html_e( 'Booked', 'jc-rentals' ); ?></li>
				<li><i class="is-selected"></i><?php esc_html_e( 'Your dates', 'jc-rentals' ); ?></li>
			</ul>
			<script type="application/json" class="jcr-json"><?php echo self::json( array( 'props' => array( self::property_with_availability( $p ) ) ) ); // phpcs:ignore ?></script>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function sc_gallery( $atts ) {
		$a = shortcode_atts( array( 'id' => '' ), $atts, 'jcr_gallery' );
		$p = jcr_property( self::current_property_id( $a['id'] ) );
		return $p ? self::gallery( $p ) : '';
	}

	public static function sc_amenities( $atts ) {
		$a = shortcode_atts( array( 'id' => '' ), $atts, 'jcr_amenities' );
		$p = jcr_property( self::current_property_id( $a['id'] ) );
		return $p ? self::amenities( $p ) : '';
	}

	public static function sc_facts( $atts ) {
		$a = shortcode_atts( array( 'id' => '' ), $atts, 'jcr_facts' );
		$p = jcr_property( self::current_property_id( $a['id'] ) );
		return $p ? self::facts( $p ) : '';
	}

	public static function sc_contact_form( $atts ) {
		$a = shortcode_atts( array( 'button' => __( 'Send message', 'jc-rentals' ) ), $atts, 'jcr_contact_form' );
		self::need();
		ob_start();
		?>
		<form class="jcr-contact" data-jcr-contact novalidate>
			<div class="jcr-contact__row">
				<label><span><?php esc_html_e( 'Name', 'jc-rentals' ); ?></span><input type="text" name="name" required autocomplete="name"></label>
				<label><span><?php esc_html_e( 'Email', 'jc-rentals' ); ?></span><input type="email" name="email" required autocomplete="email"></label>
			</div>
			<div class="jcr-contact__row">
				<label><span><?php esc_html_e( 'Phone / WhatsApp', 'jc-rentals' ); ?></span><input type="tel" name="phone" autocomplete="tel"></label>
				<label><span><?php esc_html_e( 'I am interested in', 'jc-rentals' ); ?></span>
					<select name="topic">
						<option><?php esc_html_e( 'Renting a property', 'jc-rentals' ); ?></option>
						<option><?php esc_html_e( 'Having my property managed', 'jc-rentals' ); ?></option>
						<option><?php esc_html_e( 'Buying or selling', 'jc-rentals' ); ?></option>
						<option><?php esc_html_e( 'Something else', 'jc-rentals' ); ?></option>
					</select>
				</label>
			</div>
			<label><span><?php esc_html_e( 'Message', 'jc-rentals' ); ?></span><textarea name="message" rows="5" required></textarea></label>
			<label class="jcr-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
			<button type="submit" class="jcr-btn jcr-btn--primary"><?php echo esc_html( $a['button'] ); ?></button>
			<p class="jcr-form-msg" role="status"></p>
		</form>
		<?php
		return ob_get_clean();
	}
}
