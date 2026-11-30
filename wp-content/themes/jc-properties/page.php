<?php
/**
 * Pages. Elementor-built pages render full width with no extra chrome.
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	if ( jct_is_elementor() ) :
		?>
		<main id="primary" class="jct-elementor-page"><?php the_content(); ?></main>
		<?php
	else :
		?>
		<main id="primary" class="jct-page">
			<header class="jct-page__head">
				<div class="jct-wrap">
					<h1><?php the_title(); ?></h1>
				</div>
			</header>
			<div class="jct-wrap jct-prose">
				<?php the_content(); ?>
			</div>
		</main>
		<?php
	endif;
endwhile;

get_footer();
