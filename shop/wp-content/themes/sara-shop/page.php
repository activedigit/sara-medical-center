<?php
/**
 * Pages: cart, checkout and my account in a wide layout, text pages (terms, shipping, returns) as prose.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$sara_store_page = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );

	// Inside the loop, so WooCommerce endpoint titles apply ("Order received", "Orders", "Addresses").
	get_template_part(
		'template-parts/page-band',
		null,
		array(
			'title'       => wp_strip_all_tags( get_the_title() ),
			'title_class' => 'text-4xl',
			'breadcrumb'  => true,
			'padding'     => 'py-10 md:py-14',
			'width'       => $sara_store_page ? 'wide' : 'prose',
		)
	);
	?>
	<?php if ( $sara_store_page ) : ?>
		<section class="section sara-store-page">
			<div class="container max-w-[1280px]">
				<?php the_content(); ?>
			</div>
		</section>
	<?php else : ?>
		<section class="section">
			<div class="container max-w-3xl">
				<div class="sara-prose text-lg leading-relaxed text-ink-muted">
					<?php
					the_content();
					wp_link_pages();
					?>
				</div>
			</div>
		</section>
	<?php endif; ?>
	<?php
endwhile;

get_footer();
