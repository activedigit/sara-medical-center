<?php
/**
 * Menu button and drawer below lg (site MobileMenu.astro). The drawer is a modal dialog: theme.js moves focus into
 * it, traps Tab, and closes it with Escape, the close button or the backdrop.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_contact = sara_contact();
$sara_icon_btn = 'inline-flex items-center justify-center w-11 h-11 rounded-lg text-navy hover:bg-surface-tint';
?>
<button type="button" class="lg:hidden <?php echo esc_attr( $sara_icon_btn ); ?>" aria-label="<?php echo esc_attr( sara_t( 'menuButtonLabel' ) ); ?>" aria-expanded="false" aria-controls="mobile-menu" data-mobile-toggle>
	<?php echo sara_icon( 'ph:list-bold', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</button>
<div id="mobile-menu" class="lg:hidden fixed inset-0 z-[80] hidden" data-mobile-menu>
	<div class="absolute inset-0 bg-navy/60" data-mobile-backdrop></div>
	<div class="absolute inset-y-0 end-0 w-[88%] max-w-sm bg-white shadow-floating flex flex-col" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( sara_t( 'drawerTitle' ) ); ?>" data-mobile-panel>
		<div class="flex items-center justify-between p-4 border-b border-surface-tint">
			<span class="font-bold text-navy"><?php echo esc_html( sara_t( 'drawerTitle' ) ); ?></span>
			<button type="button" class="<?php echo esc_attr( $sara_icon_btn ); ?>" aria-label="<?php echo esc_attr( sara_t( 'closeLabel' ) ); ?>" data-mobile-close>
				<?php echo sara_icon( 'ph:x-bold', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
		<div class="flex-1 overflow-y-auto p-4">
			<?php get_template_part( 'template-parts/chrome/nav', null, array( 'orientation' => 'vertical' ) ); ?>
		</div>
		<?php // Stacked: two side-by-side buttons cannot fit "Book Appointment" in the narrow drawer. ?>
		<div class="p-4 border-t border-surface-tint grid gap-3">
			<a href="<?php echo esc_url( $sara_contact['tel'] ); ?>" class="<?php echo esc_attr( sara_button_classes( 'emergency', 'md' ) ); ?>">
				<?php echo sara_icon( 'ph:phone-bold', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html( sara_t( 'callNow' ) ); ?>
			</a>
			<a href="<?php echo esc_url( sara_site_url( 'booking/' ) ); ?>" class="<?php echo esc_attr( sara_button_classes( 'teal', 'md' ) ); ?>">
				<?php echo sara_icon( 'ph:calendar-blank-bold', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html( sara_t( 'bookNow' ) ); ?>
			</a>
		</div>
	</div>
</div>
