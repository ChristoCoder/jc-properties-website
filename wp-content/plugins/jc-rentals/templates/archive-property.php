<?php
/**
 * Properties archive (/properties/) and area / type archives.
 *
 * Copy to your-theme/jc-rentals/archive-property.php to customise.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$term  = ( is_tax() ) ? get_queried_object() : null;
$atts  = array();
$title = __( 'Homes for rent in Belmopan', 'jc-rentals' );
if ( $term instanceof WP_Term ) {
	$atts[ 'jc_area' === $term->taxonomy ? 'area' : 'type' ] = $term->slug;
	/* translators: %s: area or type name */
	$title = sprintf( __( 'Properties: %s', 'jc-rentals' ), $term->name );
}
?>
<main id="primary" class="jcr-archive">
	<div class="jcr-wrap jcr-wrap--wide">
		<header class="jcr-archive__head">
			<h1><?php echo esc_html( $title ); ?></h1>
			<p class="jcr-muted"><?php esc_html_e( 'Choose your dates to see what is free, or browse everything on the map.', 'jc-rentals' ); ?></p>
		</header>
		<?php echo JCR_Frontend::sc_explore( $atts ); // phpcs:ignore ?>
	</div>
</main>
<?php
get_footer();
