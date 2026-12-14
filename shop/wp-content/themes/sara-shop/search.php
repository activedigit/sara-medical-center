<?php
/**
 * Search results for searches outside the product catalog (product searches use WooCommerce's archive): products
 * as product cards, other content as a plain list.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

get_header();

$sara_products = array();
$sara_others   = array();
if ( have_posts() ) {
	while ( have_posts() ) {
		the_post();
		$sara_product = function_exists( 'wc_get_product' ) && 'product' === get_post_type() ? wc_get_product( get_the_ID() ) : null;
		if ( $sara_product instanceof WC_Product ) {
			$sara_products[] = $sara_product;
		} else {
			$sara_others[] = get_post();
		}
	}
	rewind_posts();
}

get_template_part(
	'template-parts/page-band',
	null,
	array(
		'title'       => sprintf( sara_t( 'searchResults' ), get_search_query( false ) ),
		'title_class' => 'text-4xl',
		'eyebrow'     => sara_t( 'storeEyebrow' ),
		'padding'     => 'py-10 md:py-14',
	)
);
?>
<section class="section">
	<div class="container max-w-[1280px] space-y-10">
		<div class="max-w-xl"><?php get_search_form(); ?></div>

		<?php if ( ! $sara_products && ! $sara_others ) : ?>
			<p class="sara-empty-state"><?php echo esc_html( sara_t( 'noResults' ) ); ?></p>
		<?php endif; ?>

		<?php if ( $sara_products && function_exists( 'sara_render_products' ) ) : ?>
			<div class="woocommerce"><?php echo sara_render_products( $sara_products, 'sara_search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>

		<?php if ( $sara_others ) : ?>
			<ul class="space-y-4">
				<?php foreach ( $sara_others as $sara_post ) : ?>
					<li class="rounded-2xl bg-white p-5 shadow-card">
						<h2 class="text-xl font-bold text-navy"><a href="<?php echo esc_url( get_permalink( $sara_post ) ); ?>" class="hover:text-teal-700"><?php echo esc_html( wp_strip_all_tags( get_the_title( $sara_post ) ) ); ?></a></h2>
						<p class="mt-2 text-base text-ink-muted"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( strip_shortcodes( $sara_post->post_content ) ), 30 ) ); ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php the_posts_pagination(); ?>
	</div>
</section>
<?php
get_footer();
