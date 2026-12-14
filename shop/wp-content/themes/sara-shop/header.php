<?php
/**
 * Document head and the site header (emergency bar, logo, navigation, language switcher, call and booking buttons,
 * cart, menu button and drawer), in the markup of the site's Header.astro.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_lang    = sara_lang();
$sara_meta    = sara_lang_meta( $sara_lang );
$sara_contact = sara_contact();
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $sara_meta['htmlLang'] ); ?>" dir="<?php echo esc_attr( $sara_meta['dir'] ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<!--
  Motion gate: scroll-reveal hidden states only apply under html.motion-ok, which needs
  IntersectionObserver and no reduced-motion preference. If the motion runtime has not booted by
  DOMContentLoaded (blocked, failed, threw), drop the flag so content can never stay hidden.
-->
<script>
  (function () {
    var d = document.documentElement;
    try {
      if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        d.classList.add('motion-ok');
        document.addEventListener('DOMContentLoaded', function () {
          if (!d.classList.contains('motion-ready')) d.classList.remove('motion-ok');
        });
      }
    } catch (e) {
      d.classList.remove('motion-ok');
    }
  })();
</script>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'min-h-screen flex flex-col font-' . $sara_lang ); ?><?php echo sara_body_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<?php wp_body_open(); ?>
<a href="#main" class="skip-link"><?php echo esc_html( sara_t( 'skipLink' ) ); ?></a>
<?php // Scroll sentinel: once it leaves the viewport the header gets its "scrolled" shadow (no scroll listener). ?>
<div data-header-sentinel aria-hidden="true" class="pointer-events-none absolute top-0 start-0 h-2 w-px"></div>
<header class="site-header sticky top-0 z-[60] bg-white border-b border-surface-tint" data-site-header>
	<div class="bg-navy text-white text-sm">
		<div class="container max-w-[1280px] flex items-center justify-end gap-4 py-2">
			<a href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="flex items-center gap-2 font-bold hover:text-teal transition-colors" aria-label="<?php echo esc_attr( sara_t( 'callAria' ) ); ?>">
				<?php echo sara_icon( 'ph:siren-bold', 16, 'text-teal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span dir="ltr"><?php echo esc_html( $sara_contact['phone'] ); ?></span>
			</a>
		</div>
	</div>
	<div class="container max-w-[1280px] flex items-center justify-between gap-4 lg:gap-3 h-20 md:h-24">
		<a href="<?php echo esc_url( sara_site_url() ); ?>" class="flex items-center" aria-label="<?php echo esc_attr( sara_t( 'siteName' ) ); ?>">
			<?php echo sara_logo_img( 'w-16 h-16 md:w-20 md:h-20 object-contain', '(min-width: 768px) 80px, 64px', 'eager' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>
		<?php get_template_part( 'template-parts/chrome/nav', null, array( 'orientation' => 'horizontal' ) ); ?>
		<div class="flex items-center gap-2 lg:gap-1">
			<div class="block">
				<?php get_template_part( 'template-parts/chrome/language-switcher' ); ?>
			</div>
			<a aria-label="<?php echo esc_attr( sara_t( 'callAria' ) ); ?>" href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="<?php echo esc_attr( sara_button_classes( 'emergency', 'sm', 'hidden md:inline-flex' ) ); ?>">
				<?php echo sara_icon( 'ph:phone-bold', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span dir="ltr" class="font-bold"><?php echo esc_html( $sara_contact['phone'] ); ?></span>
			</a>
			<a href="<?php echo esc_url( sara_site_url( 'booking/' ) ); ?>" class="<?php echo esc_attr( sara_button_classes( 'teal', 'sm', 'hidden xl:inline-flex' ) ); ?>"><?php echo esc_html( sara_t( 'bookNow' ) ); ?></a>
			<?php echo sara_cart_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php get_template_part( 'template-parts/chrome/mobile-menu' ); ?>
		</div>
	</div>
</header>
<?php
// WooCommerce's store notice, in the normal flow under the header (its default spot covers the emergency bar).
if ( function_exists( 'woocommerce_demo_store' ) ) {
	woocommerce_demo_store();
}
?>
<main id="main" class="flex-1">
