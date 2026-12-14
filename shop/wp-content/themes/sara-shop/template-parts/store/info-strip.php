<?php
/**
 * Store home: what to know before ordering (pickup, payment, VAT, medical advice).
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_items = array(
	'pickup'  => 'ph:storefront-bold',
	'pay'     => 'ph:hand-coins-bold',
	'vat'     => 'ph:receipt-bold',
	'consult' => 'ph:stethoscope-bold',
);
?>
<section class="section bg-surface-alt" aria-labelledby="sara-info-title">
	<div class="container max-w-[1280px]">
		<?php
		echo sara_heading( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'title' => sara_t( 'info.title' ),
				'size'  => 'lg',
				'id'    => 'sara-info-title',
			)
		);
		?>
		<ul class="mt-10 grid gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-4 lg:gap-6" data-reveal-stagger>
			<?php foreach ( $sara_items as $sara_key => $sara_icon_name ) : ?>
				<li class="flex flex-col gap-3 rounded-2xl bg-white p-6 shadow-card" data-reveal>
					<span class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-navy text-white">
						<?php echo sara_icon( $sara_icon_name, 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
					<h3 class="text-lg font-bold leading-snug text-navy"><?php echo esc_html( sara_t( 'info.' . $sara_key . '.title' ) ); ?></h3>
					<p class="text-base leading-relaxed text-ink-muted"><?php echo sara_esc_html_places( sara_t( 'info.' . $sara_key . '.text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
