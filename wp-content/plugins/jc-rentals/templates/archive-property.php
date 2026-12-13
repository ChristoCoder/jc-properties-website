<?php
/**
 * Listing pages: /rentals/, /for-sale/, /properties/ (everything) and area / type archives.
 *
 * Copy to your-theme/jc-rentals/archive-property.php to customise.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$term    = ( is_tax() ) ? get_queried_object() : null;
$purpose = jcr_current_purpose();
$atts    = array( 'purpose' => $purpose );
$title   = jcr_purpose_title( $purpose );
$intro   = array(
	'rent' => __( 'Choose your dates to see what is free, or browse everything on the map.', 'jc-rentals' ),
	'sale' => __( 'Homes and land for sale. Ask us anything or book a viewing.', 'jc-rentals' ),
	''     => __( 'Every home we rent and sell, on one map.', 'jc-rentals' ),
);
$intro   = $intro[ $purpose ];
if ( $term instanceof WP_Term ) {
	$atts[ 'jc_area' === $term->taxonomy ? 'area' : 'type' ] = $term->slug;
	/* translators: %s: area or type name */
	$title = sprintf( __( 'Properties: %s', 'jc-rentals' ), $term->name );
	$intro = __( 'Choose your dates to see what is free, or browse everything on the map.', 'jc-rentals' );
}
?>
<main id="primary" class="jcr-archive">
	<div class="jcr-wrap jcr-wrap--wide">
		<header class="jcr-archive__head">
			<h1><?php echo esc_html( $title ); ?></h1>
			<p class="jcr-muted"><?php echo esc_html( $intro ); ?></p>
			<?php if ( ! $term ) : ?>
				<nav class="jcr-tabs" aria-label="<?php esc_attr_e( 'Listings', 'jc-rentals' ); ?>">
					<?php foreach ( array( 'rent' => __( 'For rent', 'jc-rentals' ), 'sale' => __( 'For sale', 'jc-rentals' ), '' => __( 'All', 'jc-rentals' ) ) as $k => $label ) : ?>
						<a class="jcr-tab<?php echo $k === $purpose ? ' is-active' : ''; ?>" href="<?php echo esc_url( jcr_listing_url( $k ) ); ?>"<?php echo $k === $purpose ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</header>
		<?php echo JCR_Frontend::sc_explore( $atts ); // phpcs:ignore ?>
	</div>
</main>
<?php
get_footer();
