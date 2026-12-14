<?php
/**
 * Navy band that opens every store page, in the markup of the site's inner pages (first section of <main>, so the
 * site's band styles and entrance apply): breadcrumb, eyebrow, h1, intro and optional actions.
 *
 * @package SaraShop
 *
 * @var array $args {
 *     @type string $title         Page title (plain text).
 *     @type string $title_class   Size classes of the title. Default 'text-4xl md:text-5xl'.
 *     @type string $eyebrow       Small label above the title (plain text).
 *     @type string $subtitle      Intro (plain text).
 *     @type string $subtitle_html Intro as sanitized HTML.
 *     @type bool   $breadcrumb    Print the WooCommerce breadcrumb above the heading. Default false.
 *     @type string $padding       Vertical padding classes. Default 'py-12 md:py-16'.
 *     @type string $width         wide (1280px) or prose (48rem). Default wide.
 *     @type string $extra_html    Trusted HTML printed after the heading (actions).
 * }
 */

defined( 'ABSPATH' ) || exit;

$args = wp_parse_args(
	$args ?? array(),
	array(
		'title'         => '',
		'title_class'   => 'text-4xl md:text-5xl',
		'eyebrow'       => '',
		'subtitle'      => '',
		'subtitle_html' => '',
		'breadcrumb'    => false,
		'padding'       => 'py-12 md:py-16',
		'width'         => 'wide',
		'extra_html'    => '',
	)
);

$container = 'prose' === $args['width'] ? 'container max-w-3xl' : 'container max-w-[1280px]';
?>
<section class="bg-navy text-white">
	<div class="<?php echo esc_attr( $container . ' ' . $args['padding'] ); ?>">
		<?php
		if ( $args['breadcrumb'] && function_exists( 'woocommerce_breadcrumb' ) ) {
			woocommerce_breadcrumb();
		}

		echo sara_heading( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'title'         => $args['title'],
				'level'         => 1,
				'title_class'   => $args['title_class'],
				'eyebrow'       => $args['eyebrow'],
				'subtitle'      => $args['subtitle'],
				'subtitle_html' => $args['subtitle_html'],
			)
		);

		if ( '' !== $args['extra_html'] ) {
			echo '<div class="mt-8 flex flex-wrap gap-3">' . $args['extra_html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</div>
</section>
