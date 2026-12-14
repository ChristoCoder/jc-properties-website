<?php
/**
 * Site footer.
 */

defined( 'ABSPATH' ) || exit;
$wa      = jct_whatsapp_url( __( 'Hi JC Properties! I have a question about a rental.', 'jc-properties' ) );
$archive = post_type_exists( 'jc_property' ) ? get_post_type_archive_link( 'jc_property' ) : home_url( '/' );
?>
<footer class="jct-footer">
	<div class="jct-wrap jct-footer__grid">
		<div class="jct-footer__brand">
			<img src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/logo.png' ); ?>" alt="<?php echo esc_attr( jct_contact( 'business_name' ) ); ?>" width="180" height="141" loading="lazy">
			<p><?php echo esc_html( jct_mod( 'tagline' ) ); ?></p>
			<div class="jct-social">
				<?php foreach ( array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'twitter' => 'X' ) as $k => $label ) : ?>
					<?php $url = jct_mod( $k ); ?>
					<?php if ( $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( $label ); ?>"><?php echo jct_social_svg( $k ); // phpcs:ignore ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<div>
			<h3><?php esc_html_e( 'Explore', 'jc-properties' ); ?></h3>
			<?php
			if ( has_nav_menu( 'footer' ) ) {
				wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'jct-footer__links', 'depth' => 1 ) );
			} else {
				echo '<ul class="jct-footer__links">';
				if ( function_exists( 'jcr_listing_url' ) ) {
					echo '<li><a href="' . esc_url( jcr_listing_url( 'rent' ) ) . '">' . esc_html__( 'Homes for rent', 'jc-properties' ) . '</a></li>';
					echo '<li><a href="' . esc_url( jcr_listing_url( 'sale' ) ) . '">' . esc_html__( 'For sale', 'jc-properties' ) . '</a></li>';
				}
				echo '<li><a href="' . esc_url( $archive ) . '">' . esc_html__( 'All properties', 'jc-properties' ) . '</a></li>';
				foreach ( array( 'about' => __( 'About us', 'jc-properties' ), 'contact' => __( 'Contact', 'jc-properties' ) ) as $slug => $label ) {
					$page = get_page_by_path( $slug );
					if ( $page ) {
						echo '<li><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( $label ) . '</a></li>';
					}
				}
				echo '</ul>';
			}
			?>
		</div>
		<div>
			<h3><?php esc_html_e( 'Contact', 'jc-properties' ); ?></h3>
			<ul class="jct-footer__links jct-footer__contact">
				<li><a href="<?php echo esc_url( jct_tel( jct_contact( 'phone' ) ) ); ?>"><?php echo jct_icon( 'phone' ); // phpcs:ignore ?><?php echo esc_html( jct_contact( 'phone' ) ); ?></a></li>
				<?php if ( jct_contact( 'phone_alt' ) ) : ?>
					<li><a href="<?php echo esc_url( jct_tel( jct_contact( 'phone_alt' ) ) ); ?>"><?php echo jct_icon( 'phone' ); // phpcs:ignore ?><?php echo esc_html( jct_contact( 'phone_alt' ) ); ?></a></li>
				<?php endif; ?>
				<?php if ( $wa ) : ?>
					<li><a href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo jct_icon( 'whatsapp' ); // phpcs:ignore ?>WhatsApp</a></li>
				<?php endif; ?>
				<li><a href="mailto:<?php echo esc_attr( jct_contact( 'email' ) ); ?>"><?php echo jct_icon( 'mail' ); // phpcs:ignore ?><?php echo esc_html( jct_contact( 'email' ) ); ?></a></li>
				<li><span><?php echo jct_icon( 'pin' ); // phpcs:ignore ?><?php esc_html_e( 'Belmopan, Cayo District, Belize', 'jc-properties' ); ?></span></li>
			</ul>
		</div>
		<div class="jct-footer__cta">
			<h3><?php esc_html_e( 'List your property', 'jc-properties' ); ?></h3>
			<p><?php esc_html_e( 'Have a home to rent, sell or lease? We will take care of it.', 'jc-properties' ); ?></p>
			<?php $contact = get_page_by_path( 'contact' ); ?>
			<a class="jcr-btn jcr-btn--primary" href="<?php echo esc_url( $contact ? get_permalink( $contact ) : 'mailto:' . jct_contact( 'email' ) ); ?>"><?php esc_html_e( 'Talk to us', 'jc-properties' ); ?></a>
		</div>
	</div>
	<div class="jct-wrap jct-footer__bottom">
		<span>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php echo esc_html( jct_contact( 'business_name' ) ); ?></span>
		<span><?php esc_html_e( 'Belmopan, Belize', 'jc-properties' ); ?></span>
	</div>
</footer>

<?php if ( $wa ) : ?>
	<a class="jct-wa-float" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Chat with us on WhatsApp', 'jc-properties' ); ?>"><?php echo jct_icon( 'whatsapp' ); // phpcs:ignore ?></a>
<?php endif; ?>

<?php wp_footer(); ?>
</body>
</html>
