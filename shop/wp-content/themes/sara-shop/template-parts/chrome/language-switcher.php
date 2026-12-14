<?php
/**
 * Language switcher (site LanguageSwitcher.astro): a disclosure button with a plain list of links in the order
 * ar, he, en. Targets come from Polylang; data-translated tells the language preference redirect (theme.js) whether
 * the link is a real translation of this page.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_current = sara_lang_meta( sara_lang() );
?>
<div class="relative" data-lang-switcher>
	<button type="button" class="flex items-center gap-1.5 text-sm font-medium text-ink hover:text-navy px-3 py-2 rounded-lg hover:bg-surface-tint transition-colors" aria-expanded="false" aria-controls="lang-menu" aria-label="<?php echo esc_attr( sara_t( 'languageLabel' ) . ': ' . $sara_current['name'] ); ?>" data-lang-toggle>
		<?php echo sara_icon( 'ph:globe-simple-bold', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo esc_html( $sara_current['name'] ); ?></span>
		<?php echo sara_icon( 'ph:caret-down-bold', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</button>
	<ul id="lang-menu" class="absolute end-0 top-full mt-1 min-w-[140px] bg-white shadow-floating rounded-xl py-2 z-50 hidden" data-lang-menu>
		<?php foreach ( sara_language_links() as $sara_link ) : ?>
			<li>
				<a href="<?php echo esc_url( $sara_link['url'] ); ?>" class="flex items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-surface-alt<?php echo $sara_link['current'] ? ' font-bold text-navy' : ''; ?>" data-lang-link="<?php echo esc_attr( $sara_link['code'] ); ?>" data-translated="<?php echo $sara_link['translated'] ? '1' : '0'; ?>"<?php echo $sara_link['current'] ? ' aria-current="true"' : ''; ?> lang="<?php echo esc_attr( $sara_link['htmlLang'] ); ?>" dir="<?php echo esc_attr( $sara_link['dir'] ); ?>">
					<span><?php echo esc_html( $sara_link['name'] ); ?></span>
					<?php echo $sara_link['current'] ? sara_icon( 'ph:check-bold', 14, 'text-teal' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
