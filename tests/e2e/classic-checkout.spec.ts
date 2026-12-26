import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import {
	addToCart,
	checkoutMode,
	labOff,
	LAB_COUPON,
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

/** Clicks a payment method, then waits for the checkout refresh it may start, so a late reply can't undo the choice. */
async function clickMethod( page: Page, method: string ): Promise< void > {
	const refreshed = page.waitForResponse( /wc-ajax=update_order_review/, { timeout: 3000 } ).catch( () => null );
	await page.locator( `label[for="payment_method_${ method }"]` ).click();
	await refreshed;
	await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
}

async function choosePayOnAccount( page: Page ): Promise< void > {
	await clickMethod( page, 'perfpo_account' );
	await expect( page.locator( '#payment_method_perfpo_account' ) ).toBeChecked();
	await expect( page.locator( '#perfpo_po_number' ) ).toBeVisible();
}

async function chooseCheque( page: Page ): Promise< void > {
	await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
	await clickMethod( page, 'cheque' );
	await expect( page.locator( '#payment_method_cheque' ) ).toBeChecked();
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

	test( 'switching methods three times leaves no PO number on a cheque order', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-approved' );
		const accountBefore = ordersByPaymentMethod( METHOD );
		const chequeBefore = ordersByPaymentMethod( 'cheque' );
		const field = page.locator( '#perfpo_po_number' );

		await openCheckout( page );
		await choosePayOnAccount( page );
		await field.fill( 'PO-7001' );
		await chooseCheque( page );
		await expect( field ).toBeHidden();
		await choosePayOnAccount( page );
		await chooseCheque( page );
		await expect( field ).toBeHidden();
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		const newest = Math.max( ...ordersByPaymentMethod( 'cheque' ) );
		expect( chequeBefore ).not.toContain( newest );
		expect( orderMeta( newest, '_perfpo_po_number' ) ).toBe( '' );
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( accountBefore );
		await page.context().close();
	} );

	test( 'a refused number, then another method, places an order without a number', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-approved' );
		const accountBefore = ordersByPaymentMethod( METHOD );
		const chequeBefore = ordersByPaymentMethod( 'cheque' );

		await openCheckout( page );
		await choosePayOnAccount( page );
		await page.locator( '#perfpo_po_number' ).fill( 'PO<b>1</b>' );
		await page.locator( '#place_order' ).click();
		await expect(
			page
				.locator( '.woocommerce-NoticeGroup-checkout, .woocommerce-error' )
				.filter( { hasText: 'The purchase order number is too long or has characters that are not allowed.' } )
				.first()
		).toBeVisible();
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( accountBefore );

		await chooseCheque( page );
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		const newest = Math.max( ...ordersByPaymentMethod( 'cheque' ) );
		expect( chequeBefore ).not.toContain( newest );
		expect( orderMeta( newest, '_perfpo_po_number' ) ).toBe( '' );
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( accountBefore );
		await page.context().close();
	} );

	test( 'a 100% coupon leaves Pay on account out of the order', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-approved' );
		const accountBefore = ordersByPaymentMethod( METHOD );

		await openCheckout( page );
		await page.locator( '.showcoupon' ).click();
		await page.locator( '#coupon_code' ).fill( LAB_COUPON );
		await page.locator( 'button[name="apply_coupon"]' ).click();
		await expect( page.locator( 'tr.cart-discount' ) ).toBeVisible();
		await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
		await expect( page.locator( '#perfpo_po_number' ) ).toHaveCount( 0 );
		await expect( page.locator( '#payment_method_perfpo_account' ) ).not.toBeAttached();

		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		const id = Number( new URL( page.url() ).pathname.match( /order-received\/(\d+)/ )?.[ 1 ] ?? new URL( page.url() ).searchParams.get( 'order-received' ) );
		expect( id ).toBeGreaterThan( 0 );
		expect( testsCli( `wp eval 'echo wc_get_order( ${ id } )->get_total();'` ).trim() ).toBe( '0.00' );
		expect( testsCli( `wp eval 'echo wc_get_order( ${ id } )->get_payment_method();'` ).trim() ).not.toBe( METHOD );
		expect( orderMeta( id, '_perfpo_po_number' ) ).toBe( '' );
		expect( ordersByPaymentMethod( METHOD ) ).toEqual( accountBefore );
		await page.context().close();
	} );
} );
