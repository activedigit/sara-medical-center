<?php
/**
 * Store home: product category tiles with their icons.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'sara_top_categories' ) ) {
	return;
}

$sara_terms = sara_top_categories();
if ( ! $sara_terms ) {
	return;
}
?>
<section class="section bg-surface-alt" aria-labelledby="sara-categories-title">
	<div class="container max-w-[1280px]">
		<?php
		echo sara_heading( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'title' => sara_t( 'shopByCategory' ),
				'size'  => 'lg',
				'id'    => 'sara-categories-title',
			)
		);
		?>
		<ul class="mt-10 grid grid-cols-2 gap-4 sm:gap-5 md:grid-cols-3 lg:grid-cols-4 lg:gap-6" data-reveal-stagger>
			<?php
			foreach ( $sara_terms as $sara_term ) :
				$sara_link = get_term_link( $sara_term );
				if ( is_wp_error( $sara_link ) ) {
					continue;
				}
				?>
				<li data-reveal>
					<a href="<?php echo esc_url( $sara_link ); ?>" class="sara-category-tile card-hover flex h-full flex-col gap-4 rounded-2xl bg-white p-5 shadow-card md:p-6">
						<span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-teal/15 text-teal-700">
							<?php echo sara_icon( sara_category_icon_name( $sara_term ), 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</span>
						<span class="text-lg font-bold leading-snug text-navy"><?php echo esc_html( $sara_term->name ); ?></span>
						<span class="mt-auto inline-flex items-center gap-1.5 text-sm font-semibold text-teal-700">
							<?php echo esc_html( sara_t( 'viewProducts' ) ); ?>
							<span class="arrow-nudge"><?php echo sara_icon( 'ph:arrow-right-bold', 16, 'icon-flip-rtl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
