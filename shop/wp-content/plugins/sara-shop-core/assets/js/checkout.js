/**
 * Sara Shop Core: pickup checkout (D7).
 *
 * While local pickup is the chosen shipping method, the billing street, address line 2, city and postcode rows are
 * hidden and not required, and the "ship to a different address" block is hidden with its box unticked. For
 * delivery (flat rate or free shipping) they come back, with street and city required again. The server applies
 * the same rule (includes/checkout.php), so the order goes through without these fields only for pickup.
 *
 * The body class sara-pickup-chosen hides the rows through an inline style, which also wins over the .show() of
 * WooCommerce's address-i18n.js. That script puts the locale's required flags back whenever the country is
 * refreshed, so the flags are applied again after it, and again after every update of the order review.
 */
( function ( $ ) {
	'use strict';

	var ROWS = [ 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_postcode' ];
	var REQUIRED_FOR_DELIVERY = [ 'billing_address_1', 'billing_city' ];
	// The chosen method of every package, as WooCommerce's checkout.js reads it (a hidden input when only one
	// method is offered).
	var METHODS = 'select.shipping_method, input[name^="shipping_method"][type="radio"]:checked, input[name^="shipping_method"][type="hidden"]';

	function isPickup() {
		var methods = $( METHODS );
		var pickup = methods.length > 0;
		methods.each( function () {
			var value = String( $( this ).val() || '' );
			if ( 0 !== value.indexOf( 'local_pickup' ) && 0 !== value.indexOf( 'pickup_location' ) ) {
				pickup = false;
			}
		} );
		return pickup;
	}

	// Drops the spaces and no-break spaces a removed marker leaves at the end of a label.
	function trimLabel( label ) {
		var node = label.get( 0 );
		while ( node && node.lastChild && 3 === node.lastChild.nodeType ) {
			var text = node.lastChild.nodeValue.replace( /[\s\u00a0]+$/, '' );
			if ( '' !== text ) {
				node.lastChild.nodeValue = text;
				return;
			}
			node.removeChild( node.lastChild );
		}
	}

	// The markup woocommerce_form_field() prints for a required field, and its reverse.
	function setRequired( row, required ) {
		var label = row.find( 'label' ).first();
		var input = row.find( 'input, select, textarea' ).not( '[type="hidden"]' ).first();

		if ( required ) {
			label.find( '.optional' ).remove();
			trimLabel( label );
			row.addClass( 'validate-required' );
			label.addClass( 'required_field' );
			if ( ! label.find( '.required' ).length ) {
				label.append( '&nbsp;<span class="required" aria-hidden="true">*</span>' );
			}
			input.attr( 'aria-required', 'true' );
			return;
		}
		label.find( '.required' ).remove();
		trimLabel( label );
		label.removeClass( 'required_field' );
		row.removeClass( 'validate-required woocommerce-invalid woocommerce-invalid-required-field woocommerce-validated' );
		row.find( '.checkout-inline-error-message' ).remove();
		input.removeAttr( 'aria-required' ).removeAttr( 'aria-invalid' );
	}

	function apply() {
		var pickup = isPickup();

		$( document.body ).toggleClass( 'sara-pickup-chosen', pickup );
		$.each( ROWS, function ( i, id ) {
			$( '#' + id + '_field' ).addClass( 'sara-delivery-field' );
		} );
		$.each( REQUIRED_FOR_DELIVERY, function ( i, id ) {
			var row = $( '#' + id + '_field' );
			if ( row.length ) {
				setRequired( row, ! pickup );
			}
		} );
		if ( pickup ) {
			var box = $( '#ship-to-different-address-checkbox' );
			if ( box.is( ':checked' ) ) {
				// WooCommerce's own change handler hides the shipping fields and updates the order review.
				box.prop( 'checked', false ).trigger( 'change' );
			}
		}
	}

	$( function () {
		if ( ! $( 'form.checkout' ).length ) {
			return;
		}
		// address-i18n.js has already run its first pass when this runs.
		apply();
		$( document.body )
			.on( 'updated_checkout', apply )
			.on( 'country_to_state_changing', function () {
				// Bound after address-i18n.js, so this runs after it re-applied the locale.
				apply();
			} )
			.on( 'change', 'select.shipping_method, input[name^="shipping_method"]', apply );
	} );
}( jQuery ) );
