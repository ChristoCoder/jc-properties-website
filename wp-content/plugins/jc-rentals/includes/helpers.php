<?php
/**
 * Shared helpers: settings, property data, formatting, icons.
 */

defined( 'ABSPATH' ) || exit;

/** End date used for "until further notice" blocks (e.g. a long-term tenant with no end date). */
define( 'JCR_OPEN_END', '2099-12-31' );

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

function jcr_setting_defaults() {
	return array(
		'notify_email'        => get_option( 'admin_email' ),
		'business_name'       => 'JC Property Management & Sales',
		'phone'               => '+501-610-3398',
		'phone_alt'           => '+501-604-9834',
		'whatsapp'            => '5016103398',
		'email'               => 'sales@jcpropertiesbelize.com',
		'currency'            => 'BZ$',
		'map_lat'             => '17.2508',
		'map_lng'             => '-88.7680',
		'map_zoom'            => '14',
		'map_tiles'           => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
		'map_attribution'     => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
		'success_message'     => "Thank you! Your request has been sent. We'll confirm availability by email or WhatsApp, usually within 24 hours.",
		'email_guest_updates' => '1',
		'booking_note'        => "You won't be charged anything yet. We confirm every request personally.",
	);
}

function jcr_settings() {
	$saved = get_option( 'jcr_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), jcr_setting_defaults() );
}

function jcr_setting( $key ) {
	$s = jcr_settings();
	return isset( $s[ $key ] ) ? $s[ $key ] : '';
}

/* -------------------------------------------------------------------------
 * Dates
 * ---------------------------------------------------------------------- */

/** Returns the date if it is a valid Y-m-d string, otherwise ''. */
function jcr_date( $s ) {
	if ( ! is_string( $s ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
		return '';
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $s : '';
}

function jcr_today() {
	return current_time( 'Y-m-d' );
}

function jcr_add_days( $date, $days ) {
	$d = new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) );
	return $d->modify( sprintf( '%+d days', (int) $days ) )->format( 'Y-m-d' );
}

function jcr_nights( $start, $end ) {
	$a = new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) );
	$b = new DateTimeImmutable( $end, new DateTimeZone( 'UTC' ) );
	return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
}

function jcr_format_date( $date, $format = 'M j, Y' ) {
	if ( ! $date ) {
		return '';
	}
	if ( $date >= JCR_OPEN_END ) {
		return __( 'further notice', 'jc-rentals' );
	}
	$utc = new DateTimeZone( 'UTC' );
	$ts  = ( new DateTimeImmutable( $date . ' 12:00:00', $utc ) )->getTimestamp();
	return wp_date( $format, $ts, $utc );
}

/**
 * "14:30" → "2:30 pm" in the site's time format. Older free-text values are returned as they are.
 */
function jcr_format_time( $slot ) {
	$slot = (string) $slot;
	if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $slot ) ) {
		return $slot;
	}
	$utc = new DateTimeZone( 'UTC' );
	$ts  = ( new DateTimeImmutable( '2000-01-01 ' . $slot, $utc ) )->getTimestamp();
	return wp_date( get_option( 'time_format', 'g:i a' ), $ts, $utc );
}

/* -------------------------------------------------------------------------
 * Property data
 * ---------------------------------------------------------------------- */

function jcr_meta( $post_id, $key, $default = '' ) {
	$v = get_post_meta( $post_id, '_jcr_' . $key, true );
	return ( '' === $v || null === $v || false === $v ) ? $default : $v;
}

function jcr_periods() {
	return array(
		'night' => __( 'per night', 'jc-rentals' ),
		'week'  => __( 'per week', 'jc-rentals' ),
		'month' => __( 'per month (long-term)', 'jc-rentals' ),
		'year'  => __( 'per year (long-term lease)', 'jc-rentals' ),
		'sale'  => __( 'sale price (one-time)', 'jc-rentals' ),
	);
}

function jcr_period_suffix( $period ) {
	$map = array(
		'night' => __( 'night', 'jc-rentals' ),
		'week'  => __( 'week', 'jc-rentals' ),
		'month' => __( 'month', 'jc-rentals' ),
		'year'  => __( 'year', 'jc-rentals' ),
	);
	return isset( $map[ $period ] ) ? $map[ $period ] : '';
}

function jcr_gallery_ids( $post_id ) {
	$raw = get_post_meta( $post_id, '_jcr_gallery', true );
	if ( ! $raw ) {
		return array();
	}
	$ids = is_array( $raw ) ? $raw : explode( ',', $raw );
	return array_values( array_filter( array_map( 'absint', $ids ) ) );
}

function jcr_image_data( $attachment_id ) {
	$src = wp_get_attachment_image_url( $attachment_id, 'large' );
	if ( ! $src ) {
		return null;
	}
	return array(
		'id'    => (int) $attachment_id,
		'src'   => $src,
		'thumb' => wp_get_attachment_image_url( $attachment_id, 'jcr_card' ),
		'full'  => wp_get_attachment_image_url( $attachment_id, 'full' ),
		'alt'   => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
	);
}

/**
 * Everything about a property in one array. Cached per request.
 *
 * @param int|WP_Post $post
 * @return array|null
 */
function jcr_property( $post ) {
	static $cache = array();
	$post = get_post( $post );
	if ( ! $post || JCR_PT !== $post->post_type ) {
		return null;
	}
	$id = $post->ID;
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}

	$image_ids = jcr_gallery_ids( $id );
	$thumb_id  = (int) get_post_thumbnail_id( $id );
	if ( $thumb_id ) {
		$image_ids = array_values( array_unique( array_merge( array( $thumb_id ), $image_ids ) ) );
	}
	$images = array();
	foreach ( $image_ids as $aid ) {
		$img = jcr_image_data( $aid );
		if ( $img ) {
			$images[] = $img;
		}
	}

	$terms = function ( $tax ) use ( $id ) {
		$t = get_the_terms( $id, $tax );
		if ( ! $t || is_wp_error( $t ) ) {
			return array();
		}
		// WordPress stores term names HTML-encoded ("J&amp;W Area"); keep plain text here and escape on output,
		// otherwise the name gets encoded twice in the browser.
		return array_map(
			function ( $term ) {
				$term       = clone $term;
				$term->name = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
				return $term;
			},
			$t
		);
	};
	$types = $terms( 'jc_type' );
	$areas = $terms( 'jc_area' );

	$amenities = array();
	foreach ( $terms( 'jc_amenity' ) as $t ) {
		$icon        = get_term_meta( $t->term_id, 'jcr_icon', true );
		$amenities[] = array(
			'name' => $t->name,
			'icon' => $icon ? $icon : jcr_guess_icon( $t->name ),
		);
	}

	$details = get_post_meta( $id, '_jcr_details', true );
	$details = is_array( $details ) ? array_values( array_filter( $details, function ( $d ) {
		return ! empty( $d['label'] ) || ! empty( $d['value'] );
	} ) ) : array();

	$price     = jcr_meta( $id, 'price' );
	$old_price = jcr_meta( $id, 'old_price' );
	$purpose   = jcr_meta( $id, 'purpose', 'rent' );
	$period    = jcr_meta( $id, 'period', 'sale' === $purpose ? 'sale' : 'month' );

	$excerpt = has_excerpt( $id ) ? get_the_excerpt( $id ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 26 );

	$data = array(
		'id'         => $id,
		'title'      => get_the_title( $id ),
		'url'        => get_permalink( $id ),
		'excerpt'    => $excerpt,
		'status'     => $post->post_status,
		'purpose'    => 'sale' === $purpose ? 'sale' : 'rent',
		'price'      => '' === $price ? '' : (float) $price,
		'old_price'  => '' === $old_price ? '' : (float) $old_price,
		'period'     => $period,
		'currency'   => jcr_meta( $id, 'currency', jcr_setting( 'currency' ) ),
		'price_note' => jcr_meta( $id, 'price_note' ),
		'reduced'    => '1' === jcr_meta( $id, 'reduced' ),
		'hidden'     => '1' === jcr_meta( $id, 'hidden' ),
		'featured'   => '1' === jcr_meta( $id, 'featured' ),
		'badge'      => jcr_meta( $id, 'badge' ),
		'beds'       => jcr_meta( $id, 'beds' ),
		'baths'      => jcr_meta( $id, 'baths' ),
		'sqft'       => jcr_meta( $id, 'sqft' ),
		'guests'     => (int) jcr_meta( $id, 'guests', 0 ),
		'min_stay'   => max( 1, (int) jcr_meta( $id, 'min_stay', 1 ) ),
		'address'    => jcr_meta( $id, 'address' ),
		'lat'        => '' === jcr_meta( $id, 'lat' ) ? null : (float) jcr_meta( $id, 'lat' ),
		'lng'        => '' === jcr_meta( $id, 'lng' ) ? null : (float) jcr_meta( $id, 'lng' ),
		'checkin'    => jcr_meta( $id, 'checkin' ),
		'checkout'   => jcr_meta( $id, 'checkout' ),
		'images'     => $images,
		'types'      => wp_list_pluck( $types, 'name' ),
		'type_slugs' => wp_list_pluck( $types, 'slug' ),
		'areas'      => wp_list_pluck( $areas, 'name' ),
		'area_slugs' => wp_list_pluck( $areas, 'slug' ),
		'amenities'  => $amenities,
		'details'    => $details,
	);

	$cache[ $id ] = $data;
	return $data;
}

/** Short location line, e.g. "Las Flores, Belmopan". */
function jcr_location_line( $p ) {
	if ( ! empty( $p['areas'] ) ) {
		return implode( ', ', $p['areas'] ) . ', ' . __( 'Belmopan', 'jc-rentals' );
	}
	return $p['address'];
}

/** "3 beds · 2 baths · 1,200 sq ft" */
function jcr_facts_line( $p, $with_guests = false ) {
	$out = array();
	if ( '' !== $p['beds'] ) {
		/* translators: %s: number of bedrooms */
		$out[] = sprintf( _n( '%s bed', '%s beds', (float) $p['beds'], 'jc-rentals' ), $p['beds'] );
	}
	if ( '' !== $p['baths'] ) {
		/* translators: %s: number of bathrooms */
		$out[] = sprintf( _n( '%s bath', '%s baths', (float) $p['baths'], 'jc-rentals' ), $p['baths'] );
	}
	if ( $with_guests && $p['guests'] ) {
		/* translators: %d: guests */
		$out[] = sprintf( _n( '%d guest', '%d guests', $p['guests'], 'jc-rentals' ), $p['guests'] );
	}
	if ( '' !== $p['sqft'] && (float) $p['sqft'] > 0 ) {
		$out[] = number_format_i18n( (float) $p['sqft'] ) . ' ' . __( 'sq ft', 'jc-rentals' );
	}
	return implode( ' · ', $out );
}

/* -------------------------------------------------------------------------
 * Prices
 * ---------------------------------------------------------------------- */

function jcr_money( $amount, $currency ) {
	$amount   = (float) $amount;
	$decimals = ( floor( $amount ) == $amount ) ? 0 : 2; // phpcs:ignore Universal.Operators.StrictComparisons
	return $currency . number_format_i18n( $amount, $decimals );
}

function jcr_short_price( $p ) {
	if ( '' === $p['price'] ) {
		return __( 'Ask', 'jc-rentals' );
	}
	$v = (float) $p['price'];
	if ( $v >= 100000 ) {
		return $p['currency'] . round( $v / 1000 ) . 'k';
	}
	return jcr_money( $v, $p['currency'] );
}

function jcr_price_html( $p ) {
	if ( '' === $p['price'] ) {
		return '<span class="jcr-price jcr-price--ask">' . esc_html__( 'Contact for price', 'jc-rentals' ) . '</span>';
	}
	$html = '<span class="jcr-price">';
	if ( $p['reduced'] && '' !== $p['old_price'] && $p['old_price'] > $p['price'] ) {
		$html .= '<del>' . esc_html( jcr_money( $p['old_price'], $p['currency'] ) ) . '</del> ';
	}
	$html  .= '<strong>' . esc_html( jcr_money( $p['price'], $p['currency'] ) ) . '</strong>';
	$suffix = 'sale' === $p['purpose'] ? '' : jcr_period_suffix( $p['period'] );
	if ( $suffix ) {
		$html .= ' <span class="jcr-price__per">/ ' . esc_html( $suffix ) . '</span>';
	}
	return $html . '</span>';
}

/* -------------------------------------------------------------------------
 * Queries
 * ---------------------------------------------------------------------- */

function jcr_not_hidden_meta_query() {
	return array(
		'relation' => 'OR',
		array(
			'key'     => '_jcr_hidden',
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => '_jcr_hidden',
			'value'   => '1',
			'compare' => '!=',
		),
	);
}

/**
 * Visible (published, not hidden) properties, featured first, then currently available.
 *
 * @param array $args type, area, featured, purpose, guests, checkin, checkout, limit, exclude, include_hidden.
 * @return array[] Property data arrays.
 */
function jcr_get_properties( $args = array() ) {
	$a = wp_parse_args(
		$args,
		array(
			'type'           => '',
			'area'           => '',
			'featured'       => false,
			'purpose'        => '',
			'guests'         => 0,
			'checkin'        => '',
			'checkout'       => '',
			'limit'          => -1,
			'exclude'        => array(),
			'include_hidden' => false,
			'ids'            => array(),
		)
	);

	$q = array(
		'post_type'        => JCR_PT,
		'post_status'      => 'publish',
		'posts_per_page'   => -1,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'orderby'          => array(
			'menu_order' => 'ASC',
			'date'       => 'DESC',
		),
		'suppress_filters' => false,
	);
	if ( $a['exclude'] ) {
		$q['post__not_in'] = array_map( 'absint', (array) $a['exclude'] );
	}
	if ( $a['ids'] ) {
		$q['post__in'] = array_map( 'absint', (array) $a['ids'] );
		$q['orderby']  = 'post__in';
	}
	if ( ! $a['include_hidden'] ) {
		$q['meta_query'] = jcr_not_hidden_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	$tax = array();
	foreach ( array( 'type' => 'jc_type', 'area' => 'jc_area' ) as $key => $taxonomy ) {
		if ( $a[ $key ] ) {
			$tax[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', (array) $a[ $key ] ),
			);
		}
	}
	if ( $tax ) {
		$q['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	$ids = get_posts( $q );

	$checkin  = jcr_date( $a['checkin'] );
	$checkout = jcr_date( $a['checkout'] );
	$nights   = 0;
	if ( $checkin && $checkout && $checkout > $checkin ) {
		$ids    = JCR_Bookings::available_ids( $ids, $checkin, $checkout );
		$nights = jcr_nights( $checkin, $checkout );
	}

	$out   = array();
	$order = 0;
	foreach ( $ids as $id ) {
		$p = jcr_property( $id );
		if ( ! $p ) {
			continue;
		}
		if ( $a['featured'] && ! $p['featured'] ) {
			continue;
		}
		if ( $a['purpose'] && $p['purpose'] !== $a['purpose'] ) {
			continue;
		}
		if ( $a['guests'] && $p['guests'] && $p['guests'] < (int) $a['guests'] ) {
			continue;
		}
		// A date search only matches homes that can actually be booked for that long (and are for rent).
		if ( $nights && ( 'sale' === $p['purpose'] || jcr_min_nights( $p ) > $nights ) ) {
			continue;
		}
		$p['_order']       = $order++;
		$p['availability'] = JCR_Bookings::status( $id, $p['purpose'] );
		$out[]             = $p;
	}

	if ( ! $a['ids'] ) {
		$rank = array(
			'available' => 0,
			'booked'    => 1,
			'sale'      => 2,
			'rented'    => 3,
		);
		usort(
			$out,
			function ( $x, $y ) use ( $rank ) {
				if ( $x['featured'] !== $y['featured'] ) {
					return $x['featured'] ? -1 : 1;
				}
				$rx = isset( $rank[ $x['availability']['code'] ] ) ? $rank[ $x['availability']['code'] ] : 9;
				$ry = isset( $rank[ $y['availability']['code'] ] ) ? $rank[ $y['availability']['code'] ] : 9;
				if ( $rx !== $ry ) {
					return $rx - $ry;
				}
				return $x['_order'] - $y['_order'];
			}
		);
	}

	if ( $a['limit'] > 0 ) {
		$out = array_slice( $out, 0, (int) $a['limit'] );
	}
	return $out;
}

/**
 * Viewings can only be offered when nobody is living in / staying at the home right now:
 * available rentals and homes for sale. Booked or rented homes don't get the button.
 */
function jcr_viewing_allowed( $status ) {
	$code = is_array( $status ) ? $status['code'] : (string) $status;
	return in_array( $code, array( 'available', 'sale' ), true );
}

/** URL path of the Rentals and For Sale listing pages. */
function jcr_purpose_slugs() {
	return apply_filters(
		'jcr_purpose_slugs',
		array(
			'rent' => 'rentals',
			'sale' => 'for-sale',
		)
	);
}

/**
 * Listing page for rentals ('rent'), sales ('sale') or everything ('': the /properties/ page).
 */
function jcr_listing_url( $purpose = '' ) {
	global $wp_rewrite;
	$slugs = jcr_purpose_slugs();
	if ( ! isset( $slugs[ $purpose ] ) ) {
		return get_post_type_archive_link( JCR_PT );
	}
	if ( $wp_rewrite && $wp_rewrite->using_permalinks() ) {
		return home_url( user_trailingslashit( $slugs[ $purpose ] ) );
	}
	return add_query_arg(
		array(
			'post_type'   => JCR_PT,
			'jcr_purpose' => $purpose,
		),
		home_url( '/' )
	);
}

/** 'rent' or 'sale' on the Rentals / For Sale pages, '' elsewhere. */
function jcr_current_purpose() {
	$p = get_query_var( 'jcr_purpose' );
	return in_array( $p, array( 'rent', 'sale' ), true ) ? $p : '';
}

/** Heading for a listing page. */
function jcr_purpose_title( $purpose ) {
	if ( 'rent' === $purpose ) {
		return __( 'Homes for rent in Belmopan', 'jc-rentals' );
	}
	if ( 'sale' === $purpose ) {
		return __( 'Properties for sale', 'jc-rentals' );
	}
	return __( 'All properties', 'jc-rentals' );
}

/** Public, JSON-safe subset used by maps, cards and the booking modal. */
function jcr_property_js( $p ) {
	$status = isset( $p['availability'] ) ? $p['availability'] : JCR_Bookings::status( $p['id'], $p['purpose'] );
	$imgs   = array();
	foreach ( array_slice( $p['images'], 0, 6 ) as $img ) {
		$imgs[] = $img['thumb'] ? $img['thumb'] : $img['src'];
	}
	return array(
		'id'          => $p['id'],
		'title'       => html_entity_decode( $p['title'], ENT_QUOTES, 'UTF-8' ),
		'url'         => $p['url'],
		'images'      => $imgs,
		'purpose'     => $p['purpose'],
		'price'       => $p['price'],
		'period'      => $p['period'],
		'currency'    => $p['currency'],
		'price_html'  => jcr_price_html( $p ),
		'short_price' => jcr_short_price( $p ),
		'reduced'     => $p['reduced'],
		'featured'    => $p['featured'],
		'badge'       => $p['badge'],
		'facts'       => jcr_facts_line( $p ),
		'guests'      => $p['guests'],
		'min_stay'    => $p['min_stay'],
		'location'    => jcr_location_line( $p ),
		'lat'         => $p['lat'],
		'lng'         => $p['lng'],
		'types'       => $p['type_slugs'],
		'areas'       => $p['area_slugs'],
		'status'      => $status,
		'viewable'    => jcr_viewing_allowed( $status ),
	);
}

/* -------------------------------------------------------------------------
 * Icons (inline SVG, stroke = currentColor)
 * ---------------------------------------------------------------------- */

function jcr_icon_paths() {
	return array(
		'bed'       => '<path d="M3 18v-7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7M3 14h18M6 9V6.5A1.5 1.5 0 0 1 7.5 5h9A1.5 1.5 0 0 1 18 6.5V9M3 18v2M21 18v2"/>',
		'bath'      => '<path d="M3 12h18v2a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5zM6 12V5.5a2 2 0 0 1 3.7-1M7 19l-1 2M17 19l1 2"/>',
		'area'      => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		'users'     => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20a6 6 0 0 1 12 0M15.5 5a3 3 0 0 1 0 6M18 14.6c1.8.9 3 2.8 3 5.4"/>',
		'home'      => '<path d="M3 11l9-7 9 7M5 9.5V20h14V9.5M10 20v-6h4v6"/>',
		'pin'       => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
		'calendar'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		'wifi'      => '<path d="M2 9a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0M12 19.5h.01"/>',
		'snow'      => '<path d="M12 2v20M3.5 7l17 10M20.5 7l-17 10M9 3.5l3 2.5 3-2.5M9 20.5l3-2.5 3 2.5"/>',
		'kitchen'   => '<path d="M6 3v7a2 2 0 0 0 2 2v9M10 3v7a2 2 0 0 1-2 2M8 3v5M18 21V3c-2.2 1.2-3.5 4.2-3.5 8.5H18"/>',
		'car'       => '<path d="M5 16v-5l2-5h10l2 5v5M3 16h18v3h-3v-1.5H6V19H3zM5 11h14M7.5 13.5h.01M16.5 13.5h.01"/>',
		'washer'    => '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13" r="4.5"/><path d="M7 6.5h2"/>',
		'tv'        => '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M8 21h8M12 17v4"/>',
		'tree'      => '<path d="M12 22v-6M12 2 6 11h3l-4 5h14l-4-5h3z"/>',
		'shield'    => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
		'camera'    => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
		'lock'      => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		'fence'     => '<path d="M5 21V7l2-3 2 3v14M15 21V7l2-3 2 3v14M3 10h18M3 16h18"/>',
		'sofa'      => '<path d="M4 11V8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v3M2 13a2 2 0 0 1 4 0v2h12v-2a2 2 0 0 1 4 0v5H2zM5 18v2M19 18v2"/>',
		'shirt'     => '<path d="M8 3 3 6l2 5 2-1v11h10V10l2 1 2-5-5-3c0 2-1.6 3-4 3S8 5 8 3z"/>',
		'layers'    => '<path d="M12 3l9 5-9 5-9-5zM3 13l9 5 9-5"/>',
		'mountain'  => '<path d="M2 20 9 8l4 6 3-4 6 10z"/>',
		'door'      => '<path d="M5 21V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v17M3 21h18M15 12h.01"/>',
		'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
		'droplet'   => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
		'zap'       => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		'paw'       => '<circle cx="6" cy="10" r="1.8"/><circle cx="10" cy="6" r="1.8"/><circle cx="14" cy="6" r="1.8"/><circle cx="18" cy="10" r="1.8"/><path d="M12 11c-3 0-5.5 4-5.5 6.5 0 2 2 2.5 5.5 1.5 3.5 1 5.5.5 5.5-1.5 0-2.5-2.5-6.5-5.5-6.5z"/>',
		'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
		'flame'     => '<path d="M12 22a7 7 0 0 0 7-7c0-4-3-6-4-10-2 2-3 4-3 6-1-1-2-2-2-4-2 2-5 5-5 8a7 7 0 0 0 7 7z"/>',
		'check'     => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'star'      => '<path d="M12 3l2.8 5.8 6.2.9-4.5 4.4 1.1 6.2L12 17.4l-5.6 2.9 1.1-6.2L3 9.7l6.2-.9z"/>',
		'tag'       => '<path d="M3 12V4h8l10 10-8 8z"/><path d="M7.5 8.5h.01"/>',
		'phone'     => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
		'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		'whatsapp'  => '<path d="M3.5 20.5l1.3-4.2A8.5 8.5 0 1 1 8 19.4z"/><path d="M9 8.6c0 3.4 3 6.4 6.4 6.4l1-1.5-2-1-1 .8c-1-.4-2.3-1.7-2.8-2.8l.9-1-1-2z"/>',
		'search'    => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
		'map'       => '<path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14"/>',
		'list'      => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
		'grid'      => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
		'close'     => '<path d="M6 6l12 12M18 6 6 18"/>',
		'left'      => '<path d="m15 5-7 7 7 7"/>',
		'right'     => '<path d="m9 5 7 7-7 7"/>',
		'share'     => '<path d="M12 3v12M7 8l5-5 5 5M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/>',
		'key'       => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l2 2"/>',
		'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
		'photos'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 16-5-5L5 21"/>',
	);
}

function jcr_icon_choices() {
	$names = array_keys( jcr_icon_paths() );
	return array_combine( $names, array_map( 'ucfirst', $names ) );
}

function jcr_icon( $name, $class = '' ) {
	$paths = jcr_icon_paths();
	if ( ! isset( $paths[ $name ] ) ) {
		$name = 'check';
	}
	return '<svg class="jcr-icon' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/** Picks a sensible icon for an amenity name. */
function jcr_guess_icon( $name ) {
	$n   = strtolower( $name );
	$map = array(
		'air|a/c|ac '                    => 'snow',
		'wifi|wi-fi|internet'            => 'wifi',
		'kitchen|cabinet|stove|microwave' => 'kitchen',
		'garden|yard|tree|lawn|fruit'    => 'tree',
		'cctv|camera'                    => 'camera',
		'security|alarm'                 => 'shield',
		'burglar|bars'                   => 'lock',
		'fence|gate'                     => 'fence',
		'closet|wardrobe'                => 'shirt',
		'tile|tyle|floor'                => 'layers',
		'park|garage|carport'            => 'car',
		'wash|laundry|dryer'             => 'washer',
		'tv|television|entertain'        => 'tv',
		'furnish|sofa|couch'             => 'sofa',
		'neighbo|safe'                   => 'shield',
		'high land|hill|view'            => 'mountain',
		'entry|exit|door'                => 'door',
		'pool|water|tank'                => 'droplet',
		'pet|dog|cat'                    => 'paw',
		'hammock|patio|porch|deck|veranda|gazebo' => 'sun',
		'generator|power|solar'          => 'zap',
		'desk|office|work'               => 'briefcase',
		'bbq|grill'                      => 'flame',
	);
	foreach ( $map as $pattern => $icon ) {
		foreach ( explode( '|', $pattern ) as $needle ) {
			if ( false !== strpos( $n . ' ', $needle ) ) {
				return $icon;
			}
		}
	}
	return 'check';
}

/** WhatsApp link with a prefilled message. */
function jcr_whatsapp_url( $text = '' ) {
	$num = preg_replace( '/\D+/', '', (string) jcr_setting( 'whatsapp' ) );
	if ( ! $num ) {
		return '';
	}
	return 'https://wa.me/' . $num . ( $text ? '?text=' . rawurlencode( $text ) : '' );
}

/** "30 nights", "6 months" or "1 year": the minimum stay in the unit the property is rented by. */
function jcr_min_stay_label( $p ) {
	if ( 'year' === $p['period'] ) {
		$n = max( 1, (int) round( $p['min_stay'] / 365 ) );
		/* translators: %d: years */
		return sprintf( _n( '%d year', '%d years', $n, 'jc-rentals' ), $n );
	}
	if ( 'month' === $p['period'] ) {
		$n = max( 1, (int) round( $p['min_stay'] / 30 ) );
		/* translators: %d: months */
		return sprintf( _n( '%d month', '%d months', $n, 'jc-rentals' ), $n );
	}
	/* translators: %d: nights */
	return sprintf( _n( '%d night', '%d nights', $p['min_stay'], 'jc-rentals' ), $p['min_stay'] );
}

/** Fewest nights a request may cover. Month/year stays run in calendar months, so a "1 month" stay can be 28–31 nights. */
function jcr_min_nights( $p ) {
	return in_array( $p['period'], array( 'month', 'year' ), true ) ? max( 1, $p['min_stay'] - 3 ) : max( 1, (int) $p['min_stay'] );
}
