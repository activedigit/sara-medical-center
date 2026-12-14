<?php
/**
 * Site footer (site Footer.astro) with the store's policy row, then the quick contact controls.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_contact  = sara_contact();
$sara_footer   = 'text-white/80 hover:text-teal transition-colors';
$sara_policies = sara_store_policy_links();
$sara_account  = function_exists( 'wc_get_page_permalink' ) && ( is_user_logged_in() || 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) );
$sara_hours    = array(
	array( 'hours.sundayThursday', '19:00 - 01:00' ),
	array( 'hours.friday', '16:00 - 01:00' ),
	array( 'hours.saturday', '08:00 - 01:00' ),
);
?>
</main>
<footer class="relative bg-navy text-white mt-auto">
	<?php // Teal hairline that fades out at both ends. ?>
	<div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-teal/50 to-transparent" aria-hidden="true"></div>
	<div class="container max-w-[1280px] py-12 md:py-16">
		<div class="grid gap-10 md:grid-cols-2 lg:grid-cols-4" data-reveal-stagger>
			<div class="space-y-4" data-reveal>
				<div class="flex items-center gap-3">
					<span class="inline-flex items-center justify-center w-16 h-16 rounded-xl bg-white p-1">
						<?php echo sara_logo_img( 'w-full h-full object-contain rounded-md', '56px' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
					<div>
						<p class="font-bold text-lg"><?php echo esc_html( sara_t( 'siteShortName' ) ); ?></p>
						<p class="text-xs text-white/70"><?php echo sara_esc_html_places( sara_t( 'tagline' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
					</div>
				</div>
				<p class="text-sm text-white/80 leading-relaxed"><?php echo sara_esc_html_places( sara_t( 'footerAbout' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			</div>
			<div data-reveal>
				<h2 class="font-bold mb-4 text-teal"><?php echo esc_html( sara_t( 'footer.quickLinks' ) ); ?></h2>
				<ul class="space-y-2 text-sm">
					<?php
					// The site's quick links, with the Shop link last as on the site while the store link-up is on (Footer.astro).
					$sara_quick = array();
					foreach ( array( 'about/' => 'nav.about', 'services/' => 'nav.services', 'doctors/' => 'nav.doctors', 'insurance/' => 'nav.insurance', 'news/' => 'nav.news', 'booking/' => 'nav.booking' ) as $sara_path => $sara_key ) {
						$sara_quick[] = array( sara_site_url( $sara_path ), $sara_key );
					}
					$sara_quick[] = array( sara_store_home_url(), 'nav.shop' );
					foreach ( $sara_quick as $sara_link ) :
						?>
						<li><a href="<?php echo esc_url( $sara_link[0] ); ?>" class="<?php echo esc_attr( $sara_footer ); ?>"><?php echo esc_html( sara_t( $sara_link[1] ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div data-reveal>
				<h2 class="font-bold mb-4 text-teal"><?php echo esc_html( sara_t( 'footer.contactInfo' ) ); ?></h2>
				<ul class="space-y-3 text-sm">
					<li class="flex items-start gap-2">
						<?php echo sara_icon( 'ph:phone-bold', 18, 'mt-0.5 flex-shrink-0 text-teal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<a href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="text-white/90 hover:text-teal" dir="ltr"><?php echo esc_html( $sara_contact['phone'] ); ?></a>
					</li>
					<li class="flex items-start gap-2">
						<?php echo sara_icon( 'ph:map-pin-bold', 18, 'mt-0.5 flex-shrink-0 text-teal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="text-white/90"><?php echo sara_esc_html_places( sara_t( 'address' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</li>
					<li class="flex items-start gap-2">
						<?php echo sara_icon( 'ph:envelope-simple-bold', 18, 'mt-0.5 flex-shrink-0 text-teal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<a href="<?php echo esc_url( 'mailto:' . $sara_contact['email'] ); ?>" class="text-white/90 hover:text-teal" dir="ltr"><?php echo esc_html( $sara_contact['email'] ); ?></a>
					</li>
				</ul>
				<div class="mt-4">
					<p class="font-semibold mb-2 text-sm text-teal"><?php echo esc_html( sara_t( 'footer.followUs' ) ); ?></p>
					<a href="<?php echo esc_url( $sara_contact['facebook'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="Facebook" class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-white/10 hover:bg-teal hover:text-navy active:scale-95 transition-[color,background-color,transform] duration-200 ease-out-quint">
						<?php // The Phosphor circle fills 81% of its box: at 24px it matches the site's full-bleed 20px logo. ?>
						<?php echo sara_icon( 'ph:facebook-logo-fill', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				</div>
			</div>
			<div data-reveal>
				<h2 class="font-bold mb-4 text-teal"><?php echo esc_html( sara_t( 'footer.hours' ) ); ?></h2>
				<ul class="space-y-2 text-sm">
					<?php foreach ( $sara_hours as $sara_row ) : ?>
						<li class="flex justify-between gap-3">
							<span class="text-white/80"><?php echo esc_html( sara_t( $sara_row[0] ) ); ?></span>
							<span class="font-medium" dir="ltr"><?php echo esc_html( $sara_row[1] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="mt-3 text-xs text-teal"><?php echo esc_html( sara_t( 'hours.emergencyNote' ) ); ?></p>
			</div>
		</div>
		<?php if ( $sara_policies || $sara_account ) : ?>
			<div class="sara-footer-store mt-10 flex flex-col gap-3 border-t border-white/10 pt-6 md:flex-row md:items-baseline md:gap-8">
				<h2 class="flex items-center gap-2 font-bold text-teal">
					<?php echo sara_icon( 'ph:storefront-bold', 18, 'flex-shrink-0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo esc_html( sara_t( $sara_account ? 'nav.shop' : 'storePolicies' ) ); ?>
				</h2>
				<ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
					<?php foreach ( $sara_policies as $sara_policy ) : ?>
						<li><a href="<?php echo esc_url( $sara_policy['url'] ); ?>" class="<?php echo esc_attr( $sara_footer ); ?>"><?php echo esc_html( $sara_policy['title'] ); ?></a></li>
					<?php endforeach; ?>
					<?php if ( $sara_account ) : ?>
						<li><a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="<?php echo esc_attr( $sara_footer ); ?>"><?php echo esc_html( sara_t( 'myAccount' ) ); ?></a></li>
					<?php endif; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
	<div class="border-t border-white/10">
		<?php // Below md the fixed bottom bar covers the bottom of the page: extra padding keeps these links above it. From md the end padding keeps them clear of the floating buttons (D5). ?>
		<div class="container max-w-[1280px] pt-6 pb-[calc(5.5rem+env(safe-area-inset-bottom))] md:py-6 md:pe-24 flex flex-col md:flex-row md:items-center md:justify-between gap-3 text-xs text-white/60">
			<p><?php echo esc_html( '© ' . wp_date( 'Y' ) . ' ' . sara_t( 'siteName' ) . '. ' . sara_t( 'footer.rights' ) . '.' ); ?></p>
			<ul class="flex gap-4">
				<li><a href="<?php echo esc_url( sara_site_url( 'privacy/' ) ); ?>" class="hover:text-teal"><?php echo esc_html( sara_t( 'footer.privacyPolicy' ) ); ?></a></li>
				<li><a href="<?php echo esc_url( sara_site_url( 'accessibility/' ) ); ?>" class="hover:text-teal"><?php echo esc_html( sara_t( 'footer.accessibility' ) ); ?></a></li>
				<li><a href="<?php echo esc_url( sara_site_url( 'contact/' ) ); ?>" class="hover:text-teal"><?php echo esc_html( sara_t( 'footer.publicFeedback' ) ); ?></a></li>
			</ul>
		</div>
	</div>
</footer>
<?php get_template_part( 'template-parts/chrome/floating' ); ?>
<?php wp_footer(); ?>
</body>
</html>
