<?php
/**
 * Site header.
 */

defined( 'ABSPATH' ) || exit;
$wa = jct_whatsapp_url( __( 'Hi JC Properties! I have a question about a rental.', 'jc-properties' ) );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#151623">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="jct-skip" href="#primary"><?php esc_html_e( 'Skip to content', 'jc-properties' ); ?></a>

<header class="jct-header" data-jct-header>
	<div class="jct-header__inner">
		<a class="jct-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" aria-label="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
			<?php if ( has_custom_logo() ) : ?>
				<?php echo wp_get_attachment_image( get_theme_mod( 'custom_logo' ), 'medium', false, array( 'class' => 'jct-brand__logo', 'alt' => get_bloginfo( 'name' ) ) ); ?>
			<?php else : ?>
				<img class="jct-brand__mark" src="<?php echo esc_url( get_template_directory_uri() . '/assets/images/logo-mark.png' ); ?>" alt="" width="88" height="49">
				<span class="jct-brand__text"><strong>JC Properties</strong><small><?php esc_html_e( 'Management & Sales', 'jc-properties' ); ?></small></span>
			<?php endif; ?>
		</a>

		<nav class="jct-nav" aria-label="<?php esc_attr_e( 'Main', 'jc-properties' ); ?>" data-jct-nav>
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'jct-menu',
					'depth'          => 2,
					'fallback_cb'    => 'jct_menu_fallback',
				)
			);
			?>
			<div class="jct-nav__mobile-cta">
				<a class="jcr-btn jcr-btn--ghost" href="<?php echo esc_url( jct_tel( jct_contact( 'phone' ) ) ); ?>"><?php echo jct_icon( 'phone' ); // phpcs:ignore ?><?php echo esc_html( jct_contact( 'phone' ) ); ?></a>
				<?php if ( $wa ) : ?>
					<a class="jcr-btn jcr-btn--whatsapp" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo jct_icon( 'whatsapp' ); // phpcs:ignore ?><?php esc_html_e( 'WhatsApp us', 'jc-properties' ); ?></a>
				<?php endif; ?>
			</div>
		</nav>

		<div class="jct-header__cta">
			<a class="jct-phone" href="<?php echo esc_url( jct_tel( jct_contact( 'phone' ) ) ); ?>"><?php echo jct_icon( 'phone' ); // phpcs:ignore ?><span><?php echo esc_html( jct_contact( 'phone' ) ); ?></span></a>
			<?php if ( $wa ) : ?>
				<a class="jcr-btn jcr-btn--whatsapp jcr-btn--sm jct-header__wa" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo jct_icon( 'whatsapp' ); // phpcs:ignore ?><span><?php esc_html_e( 'WhatsApp', 'jc-properties' ); ?></span></a>
			<?php endif; ?>
			<button type="button" class="jct-burger" aria-expanded="false" aria-label="<?php esc_attr_e( 'Menu', 'jc-properties' ); ?>" data-jct-burger><span></span><span></span><span></span></button>
		</div>
	</div>
</header>
