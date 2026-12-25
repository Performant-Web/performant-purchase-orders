import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import {
	addToCart,
	checkoutMode,
	labOff,
	labOn,
	logInAs,
	orderMeta,
	orderStatus,
	ordersByPaymentMethod,
	removeStore,
	seedStore,
} from './utils/lab';

// The block checkout's main flow (SPEC F1, F2, F3, §12 block-checkout.spec): the lab in block mode and
// Pay on account enabled with two lines of terms.
const SETTINGS = '{"enabled":"yes","terms":"Net 30.\\nPay to account 123.","po_field":"required"}';
const METHOD = 'perfpo_account';
const RADIO = `#radio-control-wc-payment-method-options-${ METHOD }`;

function blockCheckoutPath(): string {
	const id = testsCli( 'wp option get woocommerce_checkout_page_id' ).trim();
	return `/?page_id=${ Number( id ) }`;
}

/** The block checkout with the cart's Lab widget, once the payment methods are drawn. */
async function openCheckout( page: Page ): Promise< void > {
	await addToCart( page, 'lab-widget' );
	await page.goto( blockCheckoutPath() );
	await expect( page.locator( '.wc-block-checkout__payment-method' ) ).toBeVisible();
	await expect( page.locator( '.wc-block-components-checkout-place-order-button' ) ).toBeEnabled();
}

test.describe( 'Block checkout', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		labOn();
		seedStore();
		checkoutMode( 'block' );
		testsCli( `wp option update woocommerce_${ METHOD }_settings '${ SETTINGS }' --format=json` );
	} );

	test.afterAll( () => {
		testsCli( `wp option delete woocommerce_${ METHOD }_settings` );
		removeStore();
		labOff();
	} );

	test( 'an approved customer orders on account with a PO number', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-approved' );
		const before = ordersByPaymentMethod( METHOD );

		await openCheckout( page );
		await page.locator( `label[for="${ RADIO.slice( 1 ) }"]` ).click();
		await expect( page.locator( RADIO ) ).toBeChecked();

		const terms = page.locator( '.perfpo-terms' );
		await expect( terms ).toContainText( 'Net 30.' );
		await expect( terms ).toContainText( 'Pay to account 123.' );
		await expect( terms.locator( 'br' ) ).toHaveCount( 1 );
		const field = page.locator( '#perfpo-po-number' );
		await expect( field ).toBeVisible();

		// Left empty: refused before an order is placed.
		await page.locator( '.wc-block-components-checkout-place-order-button' ).click();
		await expect( page.getByText( 'Enter your purchase order number.' ).first() ).toBeVisible();
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( before );

		await field.fill( 'PO-5520' );
		await page.locator( '.wc-block-components-checkout-place-order-button' ).click();
		await expect( page ).toHaveURL( /order-received/, { timeout: 20_000 } );

		const newest = ordersByPaymentMethod( METHOD )[ 0 ];
		expect( before ).not.toContain( newest );
		expect( orderStatus( newest ) ).toBe( 'on-hold' );
		expect( orderMeta( newest, '_perfpo_po_number' ) ).toBe( 'PO-5520' );
		await page.context().close();
	} );

	test( 'a customer who is not approved does not see Pay on account', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-customer' );
		await openCheckout( page );
		await expect( page.locator( RADIO ) ).toHaveCount( 0 );
		await page.context().close();
	} );
} );
