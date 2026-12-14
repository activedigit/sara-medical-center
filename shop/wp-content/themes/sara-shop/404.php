<?php
/**
 * Page not found: product search and the way back to the store and to the site.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

get_header();

get_template_part(
	'template-parts/page-band',
	null,
	array(
		'title'       => sara_t( 'notFoundTitle' ),
		'title_class' => 'text-4xl',
		'subtitle'    => sara_t( 'notFoundText' ),
		'padding'     => 'py-10 md:py-14',
		'width'       => 'prose',
	)
);
?>
<section class="section">
	<div class="container max-w-3xl space-y-8">
		<?php get_search_form(); ?>
		<div class="flex flex-wrap gap-3">
			<a href="<?php echo esc_url( sara_store_home_url() ); ?>" class="<?php echo esc_attr( sara_button_classes( 'primary', 'md' ) ); ?>">
				<?php echo sara_icon( 'ph:storefront-bold', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html( sara_t( 'backToStore' ) ); ?>
			</a>
			<a href="<?php echo esc_url( sara_site_url() ); ?>" class="<?php echo esc_attr( sara_button_classes( 'outline', 'md' ) ); ?>">
				<?php echo esc_html( sara_t( 'visitSite' ) ); ?>
				<span class="arrow-nudge"><?php echo sara_icon( 'ph:arrow-right-bold', 18, 'icon-flip-rtl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
		</div>
	</div>
</section>
<?php
get_footer();
