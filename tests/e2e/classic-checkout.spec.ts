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

// The classic checkout's main flow (SPEC F1, F2, F3, §12 classic-checkout.spec): the lab in classic mode and
// Pay on account enabled with two lines of terms.
const SETTINGS = '{"enabled":"yes","terms":"Net 30.\\nPay to account 123.","po_field":"required"}';
const METHOD = 'perfpo_account';

function classicCheckoutPath(): string {
	const id = testsCli( 'wp post list --post_type=page --name=lab-classic-checkout --field=ID' ).trim();
	return `/?page_id=${ Number( id ) }`;
}

/** The classic checkout with the cart's Lab widget, once WooCommerce has drawn the payment methods. */
async function openCheckout( page: Page ): Promise< void > {
	await addToCart( page, 'lab-widget' );
	await page.goto( classicCheckoutPath() );
	await expect( page.locator( '#payment_method_cheque' ) ).toBeAttached();
	await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
}

async function choosePayOnAccount( page: Page ): Promise< void > {
	await page.locator( 'label[for="payment_method_perfpo_account"]' ).click();
	await expect( page.locator( '#payment_method_perfpo_account' ) ).toBeChecked();
	await expect( page.locator( '#perfpo_po_number' ) ).toBeVisible();
}

test.describe( 'Classic checkout', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		labOn();
		seedStore();
		checkoutMode( 'classic' );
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
		await choosePayOnAccount( page );
		const terms = page.locator( '.payment_box.payment_method_perfpo_account .perfpo-terms' );
		await expect( terms ).toContainText( 'Net 30.' );
		await expect( terms ).toContainText( 'Pay to account 123.' );
		await expect( terms.locator( 'br' ) ).toHaveCount( 1 );

		// Left empty: refused before an order exists.
		await page.locator( '#place_order' ).click();
		await expect(
			page.locator( '.woocommerce-NoticeGroup-checkout, .woocommerce-error' ).filter( { hasText: 'Enter your purchase order number.' } ).first()
		).toBeVisible();
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( before );

		await page.locator( '#perfpo_po_number' ).fill( '  PO-4471 ' );
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		const newest = ordersByPaymentMethod( METHOD )[ 0 ];
		expect( before ).not.toContain( newest );
		expect( orderStatus( newest ) ).toBe( 'on-hold' );
		expect( orderMeta( newest, '_perfpo_po_number' ) ).toBe( 'PO-4471' );
		await page.context().close();
	} );

	test( 'a customer who is not approved does not see Pay on account', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-customer' );
		await openCheckout( page );
		await expect( page.locator( '#payment_method_perfpo_account' ) ).toHaveCount( 0 );
		await page.context().close();
	} );
} );
