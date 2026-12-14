<?php
/**
 * Home page.
 *
 * If the home page was built with Elementor, that design is shown as-is.
 * Otherwise this layout is used: compact search header, then the listings + map
 * straight away (Airbnb-style), then a few short trust sections.
 * All text is editable in Appearance → Customize → Home page.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$page_id = ( 'page' === get_option( 'show_on_front' ) ) ? (int) get_option( 'page_on_front' ) : 0;

if ( $page_id && jct_is_elementor( $page_id ) ) :
	?>
	<main id="primary" class="jct-elementor-page">
		<?php
		while ( have_posts() ) :
			the_post();
			the_content();
		endwhile;
		?>
	</main>
	<?php
	get_footer();
	return;
endif;

$has_plugin = shortcode_exists( 'jcr_explore' );
$contact    = get_page_by_path( 'contact' );
$wa         = jct_whatsapp_url( __( 'Hi JC Properties! I would like to know more about property management.', 'jc-properties' ) );
?>
<main id="primary" class="jct-home">

	<section class="jct-hero" style="--jct-hero:url('<?php echo esc_url( jct_hero_image() ); ?>')">
		<div class="jct-hero__inner">
			<p class="jct-eyebrow"><?php echo esc_html( jct_mod( 'hero_eyebrow' ) ); ?></p>
			<h1><?php echo esc_html( jct_mod( 'hero_title' ) ); ?></h1>
			<p class="jct-hero__sub"><?php echo esc_html( jct_mod( 'hero_subtitle' ) ); ?></p>
		</div>
		<?php if ( $has_plugin ) : ?>
			<div class="jct-hero__search"><?php echo do_shortcode( '[jcr_search]' ); ?></div>
		<?php endif; ?>
	</section>

	<?php if ( $has_plugin ) : ?>
		<section class="jct-listings" id="listings">
			<div class="jct-wrap jct-wrap--wide">
				<div class="jct-section-head">
					<h2><?php echo esc_html( jct_mod( 'explore_title' ) ); ?></h2>
					<a class="jcr-link" href="<?php echo esc_url( jct_listing_url( 'rent' ) ); ?>"><?php esc_html_e( 'Open full map view', 'jc-properties' ); ?> &rarr;</a>
				</div>
				<?php echo do_shortcode( '[jcr_explore search="no" purpose="rent"]' ); ?>
			</div>
		</section>
		<?php
		$for_sale = function_exists( 'jcr_get_properties' ) ? jcr_get_properties( array( 'purpose' => 'sale', 'limit' => 3 ) ) : array();
		?>
		<?php if ( $for_sale ) : ?>
			<section class="jct-section jct-forsale" id="for-sale">
				<div class="jct-wrap jct-wrap--wide">
					<div class="jct-section-head">
						<h2><?php esc_html_e( 'For sale', 'jc-properties' ); ?></h2>
						<a class="jcr-link" href="<?php echo esc_url( jct_listing_url( 'sale' ) ); ?>"><?php esc_html_e( 'See all for sale', 'jc-properties' ); ?> &rarr;</a>
					</div>
					<?php echo do_shortcode( '[jcr_properties purpose="sale" limit="3" columns="3"]' ); ?>
				</div>
			</section>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	// Optional extra content written in the Home page editor.
	if ( $page_id ) {
		$home = get_post( $page_id );
		if ( $home && '' !== trim( $home->post_content ) ) {
			echo '<section class="jct-section"><div class="jct-wrap jct-prose">' . apply_filters( 'the_content', $home->post_content ) . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
	?>

	<?php if ( jct_mod( 'show_why' ) ) : ?>
		<section class="jct-section jct-why">
			<div class="jct-wrap">
				<h2 class="jct-center"><?php esc_html_e( 'Renting with JC is simple', 'jc-properties' ); ?></h2>
				<div class="jct-why__grid">
					<div class="jct-why__item">
						<span class="jct-why__icon"><?php echo jct_icon( 'calendar' ); // phpcs:ignore ?></span>
						<h3><?php esc_html_e( 'Pick your dates', 'jc-properties' ); ?></h3>
						<p><?php esc_html_e( 'Every home shows live availability. Choose dates on the calendar or the map and see what is free.', 'jc-properties' ); ?></p>
					</div>
					<div class="jct-why__item">
						<span class="jct-why__icon"><?php echo jct_icon( 'check' ); // phpcs:ignore ?></span>
						<h3><?php esc_html_e( 'Send a request', 'jc-properties' ); ?></h3>
						<p><?php esc_html_e( 'No payment online. We confirm every request personally, usually within 24 hours.', 'jc-properties' ); ?></p>
					</div>
					<div class="jct-why__item">
						<span class="jct-why__icon"><?php echo jct_icon( 'key' ); // phpcs:ignore ?></span>
						<h3><?php esc_html_e( 'Move in with local support', 'jc-properties' ); ?></h3>
						<p><?php esc_html_e( 'We manage every property ourselves, so there is always someone in Belmopan to call or WhatsApp.', 'jc-properties' ); ?></p>
					</div>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<section class="jct-section">
		<div class="jct-wrap">
			<div class="jct-owners">
				<div class="jct-owners__text">
					<p class="jct-eyebrow"><?php esc_html_e( 'For property owners', 'jc-properties' ); ?></p>
					<h2><?php echo esc_html( jct_mod( 'owners_title' ) ); ?></h2>
					<p><?php echo esc_html( jct_mod( 'owners_text' ) ); ?></p>
					<div class="jct-owners__actions">
						<?php if ( $contact ) : ?>
							<a class="jcr-btn jcr-btn--primary" href="<?php echo esc_url( get_permalink( $contact ) ); ?>"><?php esc_html_e( 'List your property', 'jc-properties' ); ?></a>
						<?php endif; ?>
						<?php if ( $wa ) : ?>
							<a class="jcr-btn jcr-btn--ghost" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo jct_icon( 'whatsapp' ); // phpcs:ignore ?><?php esc_html_e( 'WhatsApp us', 'jc-properties' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
				<figure class="jct-owners__quote">
					<blockquote><p>&ldquo;<?php echo esc_html( jct_mod( 'testimonial' ) ); ?>&rdquo;</p></blockquote>
					<figcaption><?php echo esc_html( jct_mod( 'testimonial_name' ) ); ?></figcaption>
				</figure>
			</div>
		</div>
	</section>
</main>
<?php
get_footer();
