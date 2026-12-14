<?php
/**
 * Main navigation (site Navigation.astro): the site's pages, which are never current in the store, and the Shop
 * item, which is current on every store page.
 *
 * @package SaraShop
 *
 * @var array $args { @type string $orientation horizontal (header bar, lg and up) or vertical (drawer). }
 */

defined( 'ABSPATH' ) || exit;

$orientation = isset( $args['orientation'] ) && 'vertical' === $args['orientation'] ? 'vertical' : 'horizontal';
$list_class  = 'vertical' === $orientation
	? 'list-none m-0 p-0 flex flex-col gap-1'
	: 'list-none m-0 p-0 hidden lg:flex items-center gap-1';
?>
<nav aria-label="<?php echo esc_attr( sara_t( 'navAriaLabel' ) ); ?>">
	<ul class="<?php echo esc_attr( $list_class ); ?>">
		<?php foreach ( sara_nav_items( sara_lang() ) as $item ) : ?>
			<li>
				<a href="<?php echo esc_url( $item['url'] ); ?>" class="<?php echo esc_attr( sara_nav_link_classes( $orientation, $item['shop'] ) ); ?>"<?php echo $item['shop'] ? ' aria-current="' . esc_attr( sara_nav_shop_current() ) . '"' : ''; ?>><?php echo esc_html( sara_t( $item['key'] ) ); ?></a>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
