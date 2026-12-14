<?php
/**
 * Quick contact controls of the site: the floating Waze and call buttons (md and up) and the bottom bar with call,
 * WhatsApp and Waze (below md). Store changes from the chrome spec: the bar shadow uses the brand navy, and the
 * WhatsApp and Waze labels are navy for AA contrast (the icons keep their brand colors).
 *
 * theme.js hides them while they would cover a store button or field (data-cta-guard).
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_contact = sara_contact();
$sara_tooltip = 'absolute end-full me-3 top-1/2 -translate-y-1/2 bg-navy text-white text-sm font-medium px-3 py-1.5 rounded-lg opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap pointer-events-none';
$sara_cell    = 'flex flex-col items-center justify-center gap-1 py-3';
$sara_waze    = get_theme_file_uri( 'assets/images/waze.png' );
?>
<div class="hidden md:flex fixed bottom-6 end-6 z-40 flex-col gap-3" role="group" aria-label="<?php echo esc_attr( sara_t( 'quickContactGroupLabel' ) ); ?>" data-cta-guard>
	<a href="<?php echo esc_url( $sara_contact['waze'] ); ?>" target="_blank" rel="noopener noreferrer" class="relative group inline-flex items-center justify-center w-14 h-14 rounded-2xl shadow-floating hover:scale-105 transition-transform" aria-label="<?php echo esc_attr( sara_t( 'wazeFloatingLabel' ) ); ?>">
		<span class="absolute inset-0 rounded-2xl bg-[#33CCFF]/40 animate-pulseRing" aria-hidden="true"></span>
		<img src="<?php echo esc_url( $sara_waze ); ?>" alt="Waze" width="56" height="56" class="relative w-14 h-14 rounded-2xl">
		<span class="<?php echo esc_attr( $sara_tooltip ); ?>">Waze</span>
	</a>
	<a href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="relative group inline-flex items-center justify-center w-14 h-14 rounded-full bg-accent-emergency text-white shadow-floating hover:scale-105 transition-transform" aria-label="<?php echo esc_attr( sara_t( 'callAria' ) ); ?>">
		<?php echo sara_icon( 'ph:phone-bold', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span class="<?php echo esc_attr( $sara_tooltip ); ?>"><?php echo esc_html( sara_t( 'callNow' ) ); ?></span>
	</a>
</div>
<?php // Focus rings are drawn inside each cell: the bar sits on the screen edge and on top of the navy footer. ?>
<div class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-surface-tint shadow-[0_-4px_20px_rgb(26_46_90_/_0.08)] [&_a:focus-visible]:[outline-offset:-4px]" style="padding-bottom: env(safe-area-inset-bottom)" data-cta-guard data-cta-bar>
	<div class="grid grid-cols-3">
		<a href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="<?php echo esc_attr( $sara_cell ); ?> text-accent-emergency hover:bg-teal-50 active:bg-teal-100 transition-colors" aria-label="<?php echo esc_attr( sara_t( 'callAria' ) ); ?>">
			<?php echo sara_icon( 'ph:phone-bold', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="text-xs font-bold"><?php echo esc_html( sara_t( 'callNow' ) ); ?></span>
		</a>
		<a href="<?php echo esc_url( sara_whatsapp_url() ); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo esc_attr( $sara_cell ); ?> text-accent-whatsapp hover:bg-green-50 active:bg-green-100 transition-colors border-x border-surface-tint" aria-label="<?php echo esc_attr( sara_t( 'whatsapp' ) ); ?>">
			<?php echo sara_icon( 'ph:whatsapp-logo-bold', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="text-xs font-bold text-navy"><?php echo esc_html( sara_t( 'whatsapp' ) ); ?></span>
		</a>
		<a href="<?php echo esc_url( $sara_contact['waze'] ); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo esc_attr( $sara_cell ); ?> text-[#1399c6] hover:bg-[#33CCFF]/10 active:bg-[#33CCFF]/20 transition-colors" aria-label="<?php echo esc_attr( sara_t( 'wazeBarLabel' ) ); ?>">
			<img src="<?php echo esc_url( $sara_waze ); ?>" alt="" width="22" height="22" class="w-[22px] h-[22px]">
			<span class="text-xs font-bold text-navy"><?php echo esc_html( sara_t( 'wazeBarLabel' ) ); ?></span>
		</a>
	</div>
</div>
