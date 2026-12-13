<?php
/**
 * Single property page.
 *
 * Copy to your-theme/jc-rentals/single-property.php to customise.
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	$p = jcr_property( get_the_ID() );
	if ( ! $p ) {
		continue;
	}
	$status   = JCR_Bookings::status( $p['id'], $p['purpose'] );
	$title    = wp_strip_all_tags( $p['title'] );
	$archive  = jcr_listing_url( $p['purpose'] );
	$wa       = jcr_whatsapp_url( __( "Hi! I'm interested in", 'jc-rentals' ) . ' ' . $title . ' ' . $p['url'] );
	$is_rent  = 'rent' === $p['purpose'];
	$headline = trim( ( $p['types'] ? $p['types'][0] : __( 'Home', 'jc-rentals' ) ) . ( $p['areas'] ? ' ' . __( 'in', 'jc-rentals' ) . ' ' . $p['areas'][0] : '' ) );
	JCR_Frontend::need( null !== $p['lat'] );
	?>
	<main id="primary" class="jcr-single">
		<div class="jcr-wrap">

			<?php if ( $p['hidden'] || 'publish' !== $p['status'] ) : ?>
				<div class="jcr-notice"><?php echo jcr_icon( 'info' ); // phpcs:ignore ?> <?php esc_html_e( 'Only you can see this page: the property is hidden or not published.', 'jc-rentals' ); ?></div>
			<?php endif; ?>

			<nav class="jcr-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'jc-rentals' ); ?>">
				<a href="<?php echo esc_url( $archive ); ?>"><?php echo jcr_icon( 'left' ); // phpcs:ignore ?><?php echo esc_html( $is_rent ? __( 'Rentals', 'jc-rentals' ) : __( 'For sale', 'jc-rentals' ) ); ?></a>
			</nav>

			<header class="jcr-single__head">
				<div>
					<h1 class="jcr-single__title"><?php echo esc_html( $title ); ?></h1>
					<p class="jcr-single__sub">
						<span class="jcr-single__addr"><?php echo jcr_icon( 'pin' ); // phpcs:ignore ?><?php echo esc_html( $p['address'] ? $p['address'] : jcr_location_line( $p ) ); ?></span>
						<span class="jcr-chip jcr-chip--inline jcr-chip--<?php echo esc_attr( $status['code'] ); ?>"><?php echo esc_html( $status['label'] ); ?></span>
						<?php if ( $p['reduced'] ) : ?>
							<span class="jcr-badge jcr-badge--deal"><?php echo jcr_icon( 'tag' ); // phpcs:ignore ?><?php esc_html_e( 'Price reduced', 'jc-rentals' ); ?></span>
						<?php endif; ?>
					</p>
				</div>
				<div class="jcr-single__actions">
					<button type="button" class="jcr-btn jcr-btn--ghost jcr-btn--sm" data-jcr-share><?php echo jcr_icon( 'share' ); // phpcs:ignore ?><span><?php esc_html_e( 'Share', 'jc-rentals' ); ?></span></button>
				</div>
			</header>

			<?php echo JCR_Frontend::gallery( $p ); // phpcs:ignore ?>

			<div class="jcr-single__layout">
				<div class="jcr-single__main">

					<section class="jcr-section jcr-section--overview">
						<h2><?php echo esc_html( $headline ); ?></h2>
						<?php echo JCR_Frontend::facts( $p ); // phpcs:ignore ?>
					</section>

					<?php $details = JCR_Frontend::details( $p ); ?>
					<?php if ( $details ) : ?>
						<section class="jcr-section">
							<h2><?php esc_html_e( 'Key details', 'jc-rentals' ); ?></h2>
							<?php echo $details; // phpcs:ignore ?>
						</section>
					<?php endif; ?>

					<?php if ( '' !== trim( get_the_content() ) ) : ?>
						<section class="jcr-section jcr-section--about">
							<h2><?php esc_html_e( 'About this place', 'jc-rentals' ); ?></h2>
							<div class="jcr-content jcr-collapsible" data-jcr-collapsible>
								<?php
								if ( 'builder' === get_post_meta( get_the_ID(), '_elementor_edit_mode', true ) ) {
									the_content();
								} else {
									// Close any tags left open in pasted descriptions so they can't break the page layout.
									ob_start();
									the_content();
									echo force_balance_tags( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput
								}
								?>
							</div>
						</section>
					<?php endif; ?>

					<?php $amen = JCR_Frontend::amenities( $p ); ?>
					<?php if ( $amen ) : ?>
						<section class="jcr-section">
							<h2><?php esc_html_e( 'What this place offers', 'jc-rentals' ); ?></h2>
							<?php echo $amen; // phpcs:ignore ?>
						</section>
					<?php endif; ?>

					<?php if ( $is_rent ) : ?>
						<section class="jcr-section" id="availability">
							<h2><?php esc_html_e( 'Availability', 'jc-rentals' ); ?></h2>
							<p class="jcr-muted">
								<?php
								$jcr_avail_help = array(
									'night' => __( 'Pick your check-in and check-out dates. Crossed-out days are already booked.', 'jc-rentals' ),
									'week'  => __( 'Pick your move-in and move-out dates. Crossed-out days are already taken.', 'jc-rentals' ),
									'month' => __( 'Pick the day you would like to move in (crossed-out days are taken), then choose how many months in the booking box.', 'jc-rentals' ),
									'year'  => __( 'Choose the month you would like to move in, then the lease length in the booking box. Months marked "Taken" are not available.', 'jc-rentals' ),
								);
								echo esc_html( isset( $jcr_avail_help[ $p['period'] ] ) ? $jcr_avail_help[ $p['period'] ] : $jcr_avail_help['week'] );
								?>
							</p>
							<?php echo JCR_Frontend::sc_calendar( array( 'id' => $p['id'] ) ); // phpcs:ignore ?>
						</section>
					<?php endif; ?>

					<?php if ( null !== $p['lat'] && null !== $p['lng'] ) : ?>
						<section class="jcr-section" id="location">
							<h2><?php esc_html_e( 'Where you\'ll be', 'jc-rentals' ); ?></h2>
							<?php echo JCR_Frontend::sc_map( array( 'id' => $p['id'], 'height' => 420, 'zoom' => 15 ) ); // phpcs:ignore ?>
							<p class="jcr-muted jcr-address"><?php echo jcr_icon( 'pin' ); // phpcs:ignore ?> <?php echo esc_html( $p['address'] ? $p['address'] : jcr_location_line( $p ) ); ?></p>
						</section>
					<?php endif; ?>

					<section class="jcr-section jcr-host">
						<div class="jcr-host__text">
							<h2><?php esc_html_e( 'Questions? Talk to us', 'jc-rentals' ); ?></h2>
							<p><?php echo esc_html( jcr_setting( 'business_name' ) ); ?> &middot; <?php esc_html_e( 'Belmopan, Cayo District', 'jc-rentals' ); ?></p>
						</div>
						<div class="jcr-host__actions">
							<?php if ( $wa ) : ?>
								<a class="jcr-btn jcr-btn--whatsapp" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo jcr_icon( 'whatsapp' ); // phpcs:ignore ?><?php esc_html_e( 'WhatsApp', 'jc-rentals' ); ?></a>
							<?php endif; ?>
							<a class="jcr-btn jcr-btn--ghost" href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', jcr_setting( 'phone' ) ) ); ?>"><?php echo jcr_icon( 'phone' ); // phpcs:ignore ?><?php echo esc_html( jcr_setting( 'phone' ) ); ?></a>
						</div>
					</section>
				</div>

				<aside class="jcr-single__side" id="book">
					<div class="jcr-sticky">
						<?php echo JCR_Frontend::booking_widget( $p ); // phpcs:ignore ?>
					</div>
				</aside>
			</div>

			<?php
			$more = JCR_Frontend::sc_properties(
				array(
					'limit'   => 3,
					'exclude' => $p['id'],
					'purpose' => $p['purpose'],
				)
			);
			if ( false === strpos( $more, 'jcr-none' ) ) :
				?>
				<section class="jcr-more">
					<h2><?php esc_html_e( 'More places you may like', 'jc-rentals' ); ?></h2>
					<?php echo $more; // phpcs:ignore ?>
				</section>
			<?php endif; ?>
		</div>

		<div class="jcr-mobilebar">
			<div><?php echo jcr_price_html( $p ); // phpcs:ignore ?><small><?php echo esc_html( $status['label'] ); ?></small></div>
			<a class="jcr-btn jcr-btn--primary" href="#book" data-jcr-jump><?php echo esc_html( ( 'sale' === $p['purpose'] || 'rented' === $status['code'] ) ? __( 'Inquire', 'jc-rentals' ) : __( 'Check availability', 'jc-rentals' ) ); ?></a>
		</div>
	</main>
	<?php
endwhile;

get_footer();
