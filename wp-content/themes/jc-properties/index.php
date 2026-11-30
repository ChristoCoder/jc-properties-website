<?php
/**
 * Fallback template (blog posts, search, archives).
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="jct-page">
	<header class="jct-page__head">
		<div class="jct-wrap">
			<h1>
				<?php
				if ( is_search() ) {
					/* translators: %s: search query */
					printf( esc_html__( 'Results for "%s"', 'jc-properties' ), esc_html( get_search_query() ) );
				} elseif ( is_archive() ) {
					the_archive_title();
				} elseif ( is_singular() ) {
					single_post_title();
				} else {
					esc_html_e( 'News', 'jc-properties' );
				}
				?>
			</h1>
		</div>
	</header>
	<div class="jct-wrap">
		<?php if ( is_singular() ) : ?>
			<?php while ( have_posts() ) : the_post(); ?>
				<article <?php post_class( 'jct-prose' ); ?>>
					<?php if ( has_post_thumbnail() ) : ?>
						<figure class="jct-featured"><?php the_post_thumbnail( 'large' ); ?></figure>
					<?php endif; ?>
					<?php the_content(); ?>
				</article>
			<?php endwhile; ?>
		<?php elseif ( have_posts() ) : ?>
			<div class="jct-posts">
				<?php while ( have_posts() ) : the_post(); ?>
					<article <?php post_class( 'jct-post-card' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<a href="<?php the_permalink(); ?>" class="jct-post-card__img"><?php the_post_thumbnail( 'medium_large' ); ?></a>
						<?php endif; ?>
						<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
						<p><?php echo esc_html( get_the_excerpt() ); ?></p>
					</article>
				<?php endwhile; ?>
			</div>
			<?php the_posts_pagination(); ?>
		<?php else : ?>
			<p><?php esc_html_e( 'Nothing found.', 'jc-properties' ); ?></p>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
