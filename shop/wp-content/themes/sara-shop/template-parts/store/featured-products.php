<?php
/**
 * Store home: featured products (or the newest ones when none is featured), in the shop's product cards.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'sara_home_products' ) ) {
	return;
}

$sara_home = sara_home_products( 8 );
if ( ! $sara_home['products'] ) {
	return;
}
?>
<section class="section" aria-labelledby="sara-products-title">
	<div class="container max-w-[1280px]">
		<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
			<?php
			echo sara_heading( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'title' => sara_t( $sara_home['featured'] ? 'featured' : 'latest' ),
					'size'  => 'lg',
					'id'    => 'sara-products-title',
				)
			);
			?>
			<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" class="<?php echo esc_attr( sara_button_classes( 'outline', 'md' ) ); ?>">
				<?php echo esc_html( sara_t( 'browseAll' ) ); ?>
				<span class="arrow-nudge"><?php echo sara_icon( 'ph:arrow-right-bold', 18, 'icon-flip-rtl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
		</div>
		<div class="woocommerce mt-10">
			<?php echo sara_render_products( $sara_home['products'], 'sara_home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	</div>
</section>
