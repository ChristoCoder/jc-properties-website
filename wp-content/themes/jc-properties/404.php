<?php
/**
 * Not found.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="jct-page jct-404">
	<div class="jct-wrap jct-center">
		<p class="jct-eyebrow">404</p>
		<h1><?php esc_html_e( 'This page has moved in with someone else', 'jc-properties' ); ?></h1>
		<p><?php esc_html_e( 'The property may no longer be listed. Have a look at the homes available right now.', 'jc-properties' ); ?></p>
		<p><a class="jcr-btn jcr-btn--primary" href="<?php echo esc_url( post_type_exists( 'jc_property' ) ? get_post_type_archive_link( 'jc_property' ) : home_url( '/' ) ); ?>"><?php esc_html_e( 'See available properties', 'jc-properties' ); ?></a></p>
	</div>
</main>
<?php
get_footer();
