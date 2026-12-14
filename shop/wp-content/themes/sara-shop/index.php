<?php
/**
 * Fallback template (posts and archives, which the store does not use): a band with the title and a plain list.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( is_singular() ) {
	$sara_title = wp_strip_all_tags( (string) single_post_title( '', false ) );
} elseif ( is_archive() ) {
	$sara_title = wp_strip_all_tags( get_the_archive_title() );
} else {
	$sara_title = sara_t( 'storeTitle' );
}

get_template_part(
	'template-parts/page-band',
	null,
	array(
		'title'       => $sara_title,
		'title_class' => 'text-4xl',
		'padding'     => 'py-10 md:py-14',
		'width'       => is_singular() ? 'prose' : 'wide',
	)
);
?>
<section class="section">
	<?php if ( is_singular() ) : ?>
		<div class="container max-w-3xl">
			<div class="sara-prose text-lg leading-relaxed text-ink-muted">
				<?php
				while ( have_posts() ) {
					the_post();
					the_content();
					wp_link_pages();
				}
				?>
			</div>
		</div>
	<?php else : ?>
		<div class="container max-w-[1280px] space-y-6">
			<?php if ( have_posts() ) : ?>
				<ul class="space-y-4">
					<?php
					while ( have_posts() ) :
						the_post();
						?>
						<li class="rounded-2xl bg-white p-5 shadow-card">
							<h2 class="text-xl font-bold text-navy"><a href="<?php the_permalink(); ?>" class="hover:text-teal-700"><?php echo esc_html( wp_strip_all_tags( get_the_title() ) ); ?></a></h2>
							<p class="mt-2 text-base text-ink-muted"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_the_content() ) ), 30 ) ); ?></p>
						</li>
					<?php endwhile; ?>
				</ul>
				<?php the_posts_pagination(); ?>
			<?php else : ?>
				<p class="sara-empty-state"><?php echo esc_html( sara_t( 'noResults' ) ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</section>
<?php
get_footer();
