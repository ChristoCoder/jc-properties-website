<?php
/**
 * Property edit screen: listing details, photos, map pin, extra details, availability, calendar sync.
 */

defined( 'ABSPATH' ) || exit;

class JCR_Meta_Boxes {

	public static function init() {
		add_action( 'add_meta_boxes_' . JCR_PT, array( __CLASS__, 'add' ) );
		add_action( 'save_post_' . JCR_PT, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		// Classic editing screen: all listing fields sit directly under the description.
		add_filter(
			'use_block_editor_for_post_type',
			function ( $use, $post_type ) {
				return JCR_PT === $post_type ? false : $use;
			},
			10,
			2
		);
	}

	public static function messages( $messages ) {
		$post = get_post();
		$view = $post ? ' <a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'View property', 'jc-rentals' ) . '</a>' : '';
		$messages[ JCR_PT ] = array(
			0  => '',
			1  => __( 'Property updated.', 'jc-rentals' ) . $view,
			4  => __( 'Property updated.', 'jc-rentals' ),
			6  => __( 'Property published.', 'jc-rentals' ) . $view,
			7  => __( 'Property saved.', 'jc-rentals' ),
			8  => __( 'Property submitted.', 'jc-rentals' ),
			9  => __( 'Property scheduled.', 'jc-rentals' ),
			10 => __( 'Property draft updated.', 'jc-rentals' ),
		);
		return $messages;
	}

	public static function title_placeholder( $text, $post ) {
		return JCR_PT === $post->post_type ? __( 'Property name, e.g. "Cozy 2-bedroom house in Las Flores"', 'jc-rentals' ) : $text;
	}

	public static function add( $post ) {
		add_meta_box( 'jcr_listing', __( 'Listing details', 'jc-rentals' ), array( __CLASS__, 'box_listing' ), JCR_PT, 'normal', 'high' );
		add_meta_box( 'jcr_gallery', __( 'Photos', 'jc-rentals' ), array( __CLASS__, 'box_gallery' ), JCR_PT, 'normal', 'high' );
		add_meta_box( 'jcr_availability', __( 'Availability & bookings', 'jc-rentals' ), array( __CLASS__, 'box_availability' ), JCR_PT, 'normal', 'high' );
		add_meta_box( 'jcr_location', __( 'Location on the map', 'jc-rentals' ), array( __CLASS__, 'box_location' ), JCR_PT, 'normal', 'default' );
		add_meta_box( 'jcr_details', __( 'Extra details', 'jc-rentals' ), array( __CLASS__, 'box_details' ), JCR_PT, 'normal', 'default' );
		add_meta_box( 'jcr_visibility', __( 'On the website', 'jc-rentals' ), array( __CLASS__, 'box_visibility' ), JCR_PT, 'side', 'high' );
		add_meta_box( 'jcr_ical', __( 'Calendar sync (Airbnb etc.)', 'jc-rentals' ), array( __CLASS__, 'box_ical' ), JCR_PT, 'side', 'low' );
	}

	private static function v( $id, $key, $default = '' ) {
		return jcr_meta( $id, $key, $default );
	}

	public static function box_listing( $post ) {
		wp_nonce_field( 'jcr_save_property', 'jcr_nonce' );
		$id      = $post->ID;
		$purpose = self::v( $id, 'purpose', 'rent' );
		$period  = self::v( $id, 'period', 'rent' === $purpose ? 'month' : 'sale' );
		$cur     = self::v( $id, 'currency', jcr_setting( 'currency' ) );
		?>
		<div class="jcr-mb">
			<div class="jcr-mb__row">
				<div class="jcr-mb__field">
					<span class="jcr-mb__label"><?php esc_html_e( 'This property is', 'jc-rentals' ); ?></span>
					<div class="jcr-segment">
						<label><input type="radio" name="jcr[purpose]" value="rent" <?php checked( $purpose, 'rent' ); ?>><span><?php esc_html_e( 'For rent', 'jc-rentals' ); ?></span></label>
						<label><input type="radio" name="jcr[purpose]" value="sale" <?php checked( $purpose, 'sale' ); ?>><span><?php esc_html_e( 'For sale', 'jc-rentals' ); ?></span></label>
					</div>
				</div>
			</div>

			<h4 class="jcr-mb__h"><?php esc_html_e( 'Price', 'jc-rentals' ); ?></h4>
			<div class="jcr-mb__row">
				<label class="jcr-mb__field jcr-mb__field--sm">
					<span class="jcr-mb__label"><?php esc_html_e( 'Currency', 'jc-rentals' ); ?></span>
					<select name="jcr[currency]">
						<?php foreach ( array_unique( array( 'BZ$', 'US$', $cur ) ) as $c ) : ?>
							<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $cur, $c ); ?>><?php echo esc_html( $c ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="jcr-mb__field">
					<span class="jcr-mb__label"><?php esc_html_e( 'Price', 'jc-rentals' ); ?></span>
					<input type="number" name="jcr[price]" min="0" step="any" value="<?php echo esc_attr( self::v( $id, 'price' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for "Contact for price"', 'jc-rentals' ); ?>">
				</label>
				<label class="jcr-mb__field">
					<span class="jcr-mb__label"><?php esc_html_e( 'Charged', 'jc-rentals' ); ?></span>
					<select name="jcr[period]">
						<?php foreach ( jcr_periods() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $period, $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="jcr-mb__row jcr-mb__reduced">
				<label class="jcr-check jcr-check--big">
					<input type="checkbox" name="jcr[reduced]" value="1" <?php checked( self::v( $id, 'reduced' ), '1' ); ?> data-jcr-toggle-target="#jcr-old-price">
					<span><strong><?php esc_html_e( 'Price reduced', 'jc-rentals' ); ?></strong> &mdash; <?php esc_html_e( 'shows a "Price reduced" badge', 'jc-rentals' ); ?></span>
				</label>
				<label class="jcr-mb__field" id="jcr-old-price">
					<span class="jcr-mb__label"><?php esc_html_e( 'Original price (shown crossed out)', 'jc-rentals' ); ?></span>
					<input type="number" name="jcr[old_price]" min="0" step="any" value="<?php echo esc_attr( self::v( $id, 'old_price' ) ); ?>">
				</label>
			</div>
			<div class="jcr-mb__row">
				<label class="jcr-mb__field">
					<span class="jcr-mb__label"><?php esc_html_e( 'Pricing note (optional)', 'jc-rentals' ); ?></span>
					<input type="text" name="jcr[price_note]" value="<?php echo esc_attr( self::v( $id, 'price_note' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Utilities separate, 1 month deposit', 'jc-rentals' ); ?>">
				</label>
				<label class="jcr-mb__field">
					<span class="jcr-mb__label"><?php esc_html_e( 'Badge on the photo (optional)', 'jc-rentals' ); ?></span>
					<input type="text" name="jcr[badge]" maxlength="40" value="<?php echo esc_attr( self::v( $id, 'badge' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. New, Fully furnished', 'jc-rentals' ); ?>">
				</label>
			</div>

			<h4 class="jcr-mb__h"><?php esc_html_e( 'The home', 'jc-rentals' ); ?></h4>
			<div class="jcr-mb__row jcr-mb__row--5">
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Bedrooms', 'jc-rentals' ); ?></span><input type="number" name="jcr[beds]" min="0" step="0.5" value="<?php echo esc_attr( self::v( $id, 'beds' ) ); ?>"></label>
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Bathrooms', 'jc-rentals' ); ?></span><input type="number" name="jcr[baths]" min="0" step="0.5" value="<?php echo esc_attr( self::v( $id, 'baths' ) ); ?>"></label>
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Size (sq ft)', 'jc-rentals' ); ?></span><input type="number" name="jcr[sqft]" min="0" step="1" value="<?php echo esc_attr( self::v( $id, 'sqft' ) ); ?>"></label>
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Max guests', 'jc-rentals' ); ?></span><input type="number" name="jcr[guests]" min="0" step="1" value="<?php echo esc_attr( self::v( $id, 'guests' ) ); ?>"></label>
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Minimum stay (nights)', 'jc-rentals' ); ?></span><input type="number" name="jcr[min_stay]" min="1" step="1" value="<?php echo esc_attr( self::v( $id, 'min_stay', 1 ) ); ?>"></label>
			</div>
			<div class="jcr-mb__row">
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Check-in time', 'jc-rentals' ); ?></span><input type="text" name="jcr[checkin]" value="<?php echo esc_attr( self::v( $id, 'checkin' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. After 2:00 PM', 'jc-rentals' ); ?>"></label>
				<label class="jcr-mb__field"><span class="jcr-mb__label"><?php esc_html_e( 'Check-out time', 'jc-rentals' ); ?></span><input type="text" name="jcr[checkout]" value="<?php echo esc_attr( self::v( $id, 'checkout' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Before 11:00 AM', 'jc-rentals' ); ?>"></label>
			</div>
			<p class="description"><?php esc_html_e( 'Tip: describe the home in the main editor above (or with Elementor). Set Type, Area and Amenities in the boxes on the right.', 'jc-rentals' ); ?></p>
		</div>
		<?php
	}

	public static function box_visibility( $post ) {
		$id     = $post->ID;
		$hidden = '1' === self::v( $id, 'hidden' );
		$status = JCR_Bookings::status( $id, self::v( $id, 'purpose', 'rent' ) );
		?>
		<div class="jcr-mb jcr-mb--side">
			<label class="jcr-switchrow">
				<input type="checkbox" name="jcr[visible]" value="1" <?php checked( ! $hidden ); ?>>
				<span class="jcr-switch" aria-hidden="true"></span>
				<span><strong><?php esc_html_e( 'Show on website', 'jc-rentals' ); ?></strong><br><small><?php esc_html_e( 'Turn off to hide it without deleting.', 'jc-rentals' ); ?></small></span>
			</label>
			<label class="jcr-switchrow">
				<input type="checkbox" name="jcr[featured]" value="1" <?php checked( self::v( $id, 'featured' ), '1' ); ?>>
				<span class="jcr-switch" aria-hidden="true"></span>
				<span><strong><?php esc_html_e( 'Featured', 'jc-rentals' ); ?></strong><br><small><?php esc_html_e( 'Listed first, with a highlight.', 'jc-rentals' ); ?></small></span>
			</label>
			<p class="jcr-mb__status"><?php esc_html_e( 'Right now:', 'jc-rentals' ); ?> <span class="jcr-pill jcr-pill--<?php echo esc_attr( $status['code'] ); ?>"><?php echo esc_html( $status['label'] ); ?></span></p>
			<?php if ( 'auto-draft' !== $post->post_status && JCR_Admin::can_duplicate( $id ) ) : ?>
				<p class="jcr-mb__dup">
					<a class="button" href="<?php echo esc_url( JCR_Admin::duplicate_url( $id ) ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> <?php esc_html_e( 'Duplicate this property', 'jc-rentals' ); ?></a>
					<br><small><?php esc_html_e( 'Makes a draft copy to edit, for a similar listing. Save your changes here first.', 'jc-rentals' ); ?></small>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function box_gallery( $post ) {
		$ids = jcr_gallery_ids( $post->ID );
		?>
		<div class="jcr-gallery-mb" data-jcr-gallery-mb>
			<input type="hidden" name="jcr[gallery]" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>">
			<ul class="jcr-gallery-mb__list">
				<?php foreach ( $ids as $aid ) : ?>
					<?php $src = wp_get_attachment_image_url( $aid, 'thumbnail' ); ?>
					<?php if ( $src ) : ?>
						<li data-id="<?php echo (int) $aid; ?>"><img src="<?php echo esc_url( $src ); ?>" alt=""><button type="button" class="jcr-gallery-mb__remove" aria-label="<?php esc_attr_e( 'Remove photo', 'jc-rentals' ); ?>">&times;</button></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
			<p>
				<button type="button" class="button button-primary jcr-gallery-mb__add"><?php esc_html_e( 'Add photos', 'jc-rentals' ); ?></button>
				<span class="description"><?php esc_html_e( 'Drag to reorder. The first photo is the cover unless you set a Cover photo on the right.', 'jc-rentals' ); ?></span>
			</p>
		</div>
		<?php
	}

	public static function box_location( $post ) {
		$id  = $post->ID;
		$lat = self::v( $id, 'lat' );
		$lng = self::v( $id, 'lng' );
		?>
		<div class="jcr-mb">
			<div class="jcr-mb__row">
				<label class="jcr-mb__field jcr-mb__field--grow">
					<span class="jcr-mb__label"><?php esc_html_e( 'Address (shown on the property page)', 'jc-rentals' ); ?></span>
					<input type="text" name="jcr[address]" value="<?php echo esc_attr( self::v( $id, 'address' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. 19 Mariposa Avenue, Las Flores, Belmopan', 'jc-rentals' ); ?>">
				</label>
			</div>
			<?php if ( '1' === self::v( $id, 'pin_approx' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'This pin was placed approximately when the listing was imported. Drag it to the exact spot, then update the property.', 'jc-rentals' ); ?></p></div>
			<?php endif; ?>
			<div class="jcr-locpicker" data-jcr-locpicker data-default-lat="<?php echo esc_attr( jcr_setting( 'map_lat' ) ); ?>" data-default-lng="<?php echo esc_attr( jcr_setting( 'map_lng' ) ); ?>">
				<div class="jcr-locpicker__search">
					<input type="search" placeholder="<?php esc_attr_e( 'Search a place or street…', 'jc-rentals' ); ?>">
					<button type="button" class="button"><?php esc_html_e( 'Find', 'jc-rentals' ); ?></button>
				</div>
				<div class="jcr-locpicker__map"></div>
				<p class="description"><?php esc_html_e( 'Click the map or drag the pin to the exact spot. Visitors see this pin on the property page and the home page map.', 'jc-rentals' ); ?></p>
				<div class="jcr-mb__row">
					<label class="jcr-mb__field jcr-mb__field--sm"><span class="jcr-mb__label"><?php esc_html_e( 'Latitude', 'jc-rentals' ); ?></span><input type="text" name="jcr[lat]" value="<?php echo esc_attr( $lat ); ?>" data-jcr-lat></label>
					<label class="jcr-mb__field jcr-mb__field--sm"><span class="jcr-mb__label"><?php esc_html_e( 'Longitude', 'jc-rentals' ); ?></span><input type="text" name="jcr[lng]" value="<?php echo esc_attr( $lng ); ?>" data-jcr-lng></label>
					<div class="jcr-mb__field"><span class="jcr-mb__label">&nbsp;</span><button type="button" class="button-link jcr-locpicker__clear"><?php esc_html_e( 'Remove pin', 'jc-rentals' ); ?></button></div>
				</div>
			</div>
		</div>
		<?php
	}

	public static function box_details( $post ) {
		$rows = get_post_meta( $post->ID, '_jcr_details', true );
		$rows = is_array( $rows ) && $rows ? $rows : array();
		?>
		<div class="jcr-repeater" data-jcr-repeater>
			<p class="description"><?php esc_html_e( 'Add any facts you want in the "Key details" table, e.g. Deposit: 1 month, Utilities: Separate, Pets: Ask first, Furnished: Yes.', 'jc-rentals' ); ?></p>
			<ul class="jcr-repeater__list">
				<?php foreach ( $rows as $i => $r ) : ?>
					<li class="jcr-repeater__row">
						<span class="jcr-repeater__handle dashicons dashicons-menu" aria-hidden="true"></span>
						<input type="text" name="jcr[details][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( isset( $r['label'] ) ? $r['label'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Label', 'jc-rentals' ); ?>">
						<input type="text" name="jcr[details][<?php echo (int) $i; ?>][value]" value="<?php echo esc_attr( isset( $r['value'] ) ? $r['value'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Value', 'jc-rentals' ); ?>">
						<button type="button" class="button-link jcr-repeater__remove" aria-label="<?php esc_attr_e( 'Remove', 'jc-rentals' ); ?>"><span class="dashicons dashicons-trash"></span></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<template>
				<li class="jcr-repeater__row">
					<span class="jcr-repeater__handle dashicons dashicons-menu" aria-hidden="true"></span>
					<input type="text" data-name="label" placeholder="<?php esc_attr_e( 'Label', 'jc-rentals' ); ?>">
					<input type="text" data-name="value" placeholder="<?php esc_attr_e( 'Value', 'jc-rentals' ); ?>">
					<button type="button" class="button-link jcr-repeater__remove" aria-label="<?php esc_attr_e( 'Remove', 'jc-rentals' ); ?>"><span class="dashicons dashicons-trash"></span></button>
				</li>
			</template>
			<button type="button" class="button jcr-repeater__add"><?php esc_html_e( '+ Add a detail', 'jc-rentals' ); ?></button>
		</div>
		<?php
	}

	public static function box_availability( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the property once (as a draft is fine) to start managing its calendar.', 'jc-rentals' ) . '</p>';
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'Drag across days to block them or add a booking. Click a bar to edit, confirm or delete it. Changes save immediately.', 'jc-rentals' ); ?></p>
		<div class="jcr-timeline" data-jcr-timeline data-property="<?php echo (int) $post->ID; ?>" data-days="60"></div>
		<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . JCR_PT . '&page=jcr-calendar' ) ); ?>"><?php esc_html_e( 'Open the calendar for all properties →', 'jc-rentals' ); ?></a></p>
		<?php
	}

	public static function box_ical( $post ) {
		$export = JCR_Ical::export_url( $post->ID );
		$last   = get_post_meta( $post->ID, '_jcr_ical_last', true );
		?>
		<div class="jcr-mb jcr-mb--side">
			<p><strong><?php esc_html_e( 'Export', 'jc-rentals' ); ?></strong><br><small><?php esc_html_e( 'Paste this link into Airbnb / Booking.com "Import calendar" so they see dates booked here.', 'jc-rentals' ); ?></small></p>
			<input type="text" readonly class="widefat code" value="<?php echo esc_attr( $export ); ?>" onclick="this.select()">
			<p><strong><?php esc_html_e( 'Import', 'jc-rentals' ); ?></strong><br><small><?php esc_html_e( 'Paste calendar links (.ics) from Airbnb etc., one per line. Those dates are blocked here automatically every hour.', 'jc-rentals' ); ?></small></p>
			<textarea name="jcr[ical_import]" rows="3" class="widefat code"><?php echo esc_textarea( self::v( $post->ID, 'ical_import' ) ); ?></textarea>
			<?php if ( self::v( $post->ID, 'ical_import' ) ) : ?>
				<p><button type="button" class="button" data-jcr-ical-sync="<?php echo (int) $post->ID; ?>"><?php esc_html_e( 'Sync now', 'jc-rentals' ); ?></button> <small class="jcr-ical-status"><?php echo $last ? esc_html( sprintf( /* translators: %s: time */ __( 'Last sync: %s', 'jc-rentals' ), $last ) ) : ''; ?></small></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/* Save ------------------------------------------------------------------- */

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['jcr_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['jcr_nonce'] ), 'jcr_save_property' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['jcr'] ) && is_array( $_POST['jcr'] ) ? wp_unslash( $_POST['jcr'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$num = function ( $v ) {
			$v = is_string( $v ) ? trim( str_replace( ',', '', $v ) ) : $v;
			return ( '' === $v || null === $v || ! is_numeric( $v ) ) ? '' : (string) ( 0 + $v );
		};
		$text = function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		};

		$purpose = ( isset( $in['purpose'] ) && 'sale' === $in['purpose'] ) ? 'sale' : 'rent';
		$period  = isset( $in['period'] ) && array_key_exists( $in['period'], jcr_periods() ) ? $in['period'] : 'month';
		if ( 'sale' === $purpose ) {
			$period = 'sale';
		} elseif ( 'sale' === $period ) {
			$period = 'month';
		}

		$values = array(
			'purpose'     => $purpose,
			'period'      => $period,
			'currency'    => $text( 'currency' ) ? $text( 'currency' ) : jcr_setting( 'currency' ),
			'price'       => $num( isset( $in['price'] ) ? $in['price'] : '' ),
			'old_price'   => $num( isset( $in['old_price'] ) ? $in['old_price'] : '' ),
			'reduced'     => empty( $in['reduced'] ) ? '0' : '1',
			'price_note'  => $text( 'price_note' ),
			'badge'       => $text( 'badge' ),
			'beds'        => $num( isset( $in['beds'] ) ? $in['beds'] : '' ),
			'baths'       => $num( isset( $in['baths'] ) ? $in['baths'] : '' ),
			'sqft'        => $num( isset( $in['sqft'] ) ? $in['sqft'] : '' ),
			'guests'      => $num( isset( $in['guests'] ) ? $in['guests'] : '' ),
			'min_stay'    => max( 1, absint( isset( $in['min_stay'] ) ? $in['min_stay'] : 1 ) ),
			'checkin'     => $text( 'checkin' ),
			'checkout'    => $text( 'checkout' ),
			'address'     => $text( 'address' ),
			'hidden'      => empty( $in['visible'] ) ? '1' : '0',
			'featured'    => empty( $in['featured'] ) ? '0' : '1',
		);

		$lat = $num( isset( $in['lat'] ) ? $in['lat'] : '' );
		$lng = $num( isset( $in['lng'] ) ? $in['lng'] : '' );
		if ( '' !== $lat && '' !== $lng && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180 ) {
			$values['lat'] = $lat;
			$values['lng'] = $lng;
		} else {
			$values['lat'] = '';
			$values['lng'] = '';
		}
		// A pin moved by hand is no longer "approximate".
		if ( (string) jcr_meta( $post_id, 'lat' ) !== $values['lat'] || (string) jcr_meta( $post_id, 'lng' ) !== $values['lng'] ) {
			delete_post_meta( $post_id, '_jcr_pin_approx' );
		}

		foreach ( $values as $k => $v ) {
			if ( '' === $v ) {
				delete_post_meta( $post_id, '_jcr_' . $k );
			} else {
				update_post_meta( $post_id, '_jcr_' . $k, $v );
			}
		}

		// Gallery.
		$gallery = isset( $in['gallery'] ) ? array_filter( array_map( 'absint', explode( ',', (string) $in['gallery'] ) ) ) : array();
		update_post_meta( $post_id, '_jcr_gallery', implode( ',', $gallery ) );
		if ( $gallery && ! has_post_thumbnail( $post_id ) ) {
			set_post_thumbnail( $post_id, reset( $gallery ) );
		}

		// Extra details.
		$details = array();
		if ( isset( $in['details'] ) && is_array( $in['details'] ) ) {
			foreach ( $in['details'] as $row ) {
				$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
				$value = isset( $row['value'] ) ? sanitize_text_field( $row['value'] ) : '';
				if ( '' !== $label || '' !== $value ) {
					$details[] = array(
						'label' => $label,
						'value' => $value,
					);
				}
			}
		}
		update_post_meta( $post_id, '_jcr_details', $details );

		// Calendar import links.
		$urls = array();
		if ( isset( $in['ical_import'] ) ) {
			foreach ( preg_split( '/\s+/', (string) $in['ical_import'] ) as $u ) {
				$u = esc_url_raw( trim( $u ) );
				if ( $u ) {
					$urls[] = $u;
				}
			}
		}
		if ( $urls ) {
			update_post_meta( $post_id, '_jcr_ical_import', implode( "\n", $urls ) );
		} else {
			delete_post_meta( $post_id, '_jcr_ical_import' );
		}
	}
}
