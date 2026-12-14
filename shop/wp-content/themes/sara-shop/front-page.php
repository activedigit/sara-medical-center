<?php
/**
 * Store home: navy band with the store name and the front page's text as the intro, category tiles, featured
 * products and the information strip.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

get_header();

$sara_intro = '';
if ( is_page() && have_posts() ) {
	the_post();
	$sara_intro = trim( (string) apply_filters( 'the_content', get_the_content() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
}
if ( '' === wp_strip_all_tags( $sara_intro ) ) {
	$sara_intro = '<p>' . esc_html( sara_t( 'shopSubtitle' ) ) . '</p>';
}

$sara_actions = '';
if ( function_exists( 'wc_get_page_permalink' ) ) {
	$sara_actions = sprintf(
		'<a href="%1$s" class="%2$s">%3$s<span class="arrow-nudge">%4$s</span></a>',
		esc_url( wc_get_page_permalink( 'shop' ) ),
		esc_attr( sara_button_classes( 'teal', 'lg' ) ),
		esc_html( sara_t( 'browseAll' ) ),
		sara_icon( 'ph:arrow-right-bold', 20, 'icon-flip-rtl' )
	);
}

get_template_part(
	'template-parts/page-band',
	null,
	array(
		'title'         => sara_t( 'storeTitle' ),
		'eyebrow'       => sara_t( 'storeEyebrow' ),
		'subtitle_html' => $sara_intro,
		'padding'       => 'py-14 md:py-20',
		'extra_html'    => $sara_actions,
	)
);

get_template_part( 'template-parts/store/category-tiles' );
get_template_part( 'template-parts/store/featured-products' );
get_template_part( 'template-parts/store/info-strip' );

get_footer();
