<?php
/**
 * Search form: searches the store's products (Polylang keeps the current language).
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

$sara_search_id = wp_unique_id( 'sara-search-' );
?>
<form role="search" method="get" class="sara-search" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label for="<?php echo esc_attr( $sara_search_id ); ?>" class="screen-reader-text"><?php echo esc_html( sara_t( 'searchLabel' ) ); ?></label>
	<div class="flex gap-2">
		<input type="search" id="<?php echo esc_attr( $sara_search_id ); ?>" class="sara-search__field" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php echo esc_attr( sara_t( 'searchPlaceholder' ) ); ?>" autocomplete="off">
		<?php if ( post_type_exists( 'product' ) ) : ?>
			<input type="hidden" name="post_type" value="product">
		<?php endif; ?>
		<button type="submit" class="<?php echo esc_attr( sara_button_classes( 'primary', 'md', 'shrink-0' ) ); ?>">
			<?php echo sara_icon( 'ph:magnifying-glass-bold', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php echo esc_html( sara_t( 'searchButton' ) ); ?></span>
		</button>
	</div>
</form>
