/**
 * Pay on account on the block checkout: the terms, the PO number field and the number sent with the order
 * (SPEC F2, F3, §9 BlockCheckout). Hand-written, no build step.
 *
 * The check here only saves a round trip; the server checks again and decides (Must never 4).
 */
( function () {
	const registry = window.wc && window.wc.wcBlocksRegistry;
	const settings = window.wc && window.wc.wcSettings;
	if ( ! registry || ! settings ) {
		return;
	}

	const el = window.wp.element.createElement;
	const { useState, useEffect } = window.wp.element;
	const { __ } = window.wp.i18n;

	const data = settings.getSetting( 'perfpo_account_data', {} );
	const title = String( data.title || __( 'Pay on account', 'performant-purchase-orders' ) );
	const required = Boolean( data.required );

	/**
	 * The terms as text lines separated by <br> elements: plain text, never HTML (§13).
	 *
	 * @return {Object|null} The terms element, or null when there are none.
	 */
	function Terms() {
		const lines = String( data.terms || '' ).split( /\r\n|\r|\n/ );
		if ( 1 === lines.length && '' === lines[ 0 ] ) {
			return null;
		}
		const children = [];
		lines.forEach( ( line, i ) => {
			if ( i > 0 ) {
				children.push( el( 'br', { key: 'br' + i } ) );
			}
			children.push( line );
		} );
		return el( 'div', { className: 'perfpo-terms' }, children );
	}

	function Fields( props ) {
		const [ number, setNumber ] = useState( '' );
		const { eventRegistration, emitResponse } = props;
		const onPaymentSetup = eventRegistration && eventRegistration.onPaymentSetup;

		useEffect( () => {
			if ( ! onPaymentSetup ) {
				return undefined;
			}
			return onPaymentSetup( () => {
				if ( required && '' === number.trim() ) {
					return {
						type: emitResponse.responseTypes.ERROR,
						message: __( 'Enter your purchase order number.', 'performant-purchase-orders' ),
						messageContext: emitResponse.noticeContexts.PAYMENTS,
					};
				}
				return {
					type: emitResponse.responseTypes.SUCCESS,
					meta: { paymentMethodData: { perfpo_po_number: number } },
				};
			} );
		}, [ onPaymentSetup, emitResponse, number ] );

		const label = required
			? __( 'Purchase order number', 'performant-purchase-orders' )
			: __( 'Purchase order number (optional)', 'performant-purchase-orders' );

		return el(
			'div',
			{ className: 'perfpo-fields' },
			el( Terms ),
			el(
				'div',
				{ className: 'wc-block-components-text-input' + ( '' !== number ? ' is-active' : '' ) },
				el( 'input', {
					type: 'text',
					id: 'perfpo-po-number',
					value: number,
					maxLength: Number( data.maxLength ) || 50,
					autoComplete: 'off',
					// No native "required": the browser's bubble would hide the message WooCommerce shows.
					'aria-required': required ? 'true' : 'false',
					onChange: ( event ) => setNumber( event.target.value ),
				} ),
				el( 'label', { htmlFor: 'perfpo-po-number' }, label )
			)
		);
	}

	registry.registerPaymentMethod( {
		name: 'perfpo_account',
		label: title,
		ariaLabel: title,
		content: el( Fields ),
		edit: el( Fields ),
		canMakePayment: () => true,
		supports: { features: [ 'products' ] },
	} );
} )();
