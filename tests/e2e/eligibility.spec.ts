import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { addToCart, checkoutMode, labOff, labOn, logInAs, removeStore, seedStore } from './utils/lab';
import type { LabLogin } from './utils/lab';

// Who sees Pay on account (SPEC F1, Must never 1, §12 eligibility.spec): on both checkouts, guests and customers
// who are not approved never see it; an approved customer does; a role does once it is an approved role.
const METHOD = 'perfpo_account';
const SETTINGS = '{"enabled":"yes","terms":"Net 30.","po_field":"optional"}';
const SETTINGS_TRADE = '{"enabled":"yes","terms":"Net 30.","po_field":"optional","roles":["lab_trade"]}';

type Mode = 'classic' | 'block';

function writeSettings( json: string ): void {
	testsCli( `wp option update woocommerce_${ METHOD }_settings '${ json }' --format=json` );
}

function checkoutPath(): string {
	const id = testsCli( 'wp option get woocommerce_checkout_page_id' ).trim();
	return `/?page_id=${ Number( id ) }`;
}

/** The method's radio on each checkout. */
function methodRadio( page: Page, mode: Mode ) {
	return page.locator( 'classic' === mode ? `#payment_method_${ METHOD }` : `#radio-control-wc-payment-method-options-${ METHOD }` );
}

/** The checkout with a Lab widget in the cart, once the payment methods are drawn, so a missing radio means "not offered". */
async function openCheckout( page: Page, mode: Mode ): Promise< void > {
	await addToCart( page, 'lab-widget' );
	await page.goto( checkoutPath() );
	if ( 'classic' === mode ) {
		await expect( page.locator( '#payment_method_cheque' ) ).toBeAttached();
		await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
	} else {
		await expect( page.locator( '.wc-block-checkout__payment-method' ) ).toBeVisible();
		await expect( page.locator( '.wc-block-components-checkout-place-order-button' ) ).toBeEnabled();
		await expect( page.locator( '#radio-control-wc-payment-method-options-cheque' ) ).toBeAttached();
	}
}

async function guestPage( browser: Browser ): Promise< Page > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	return context.newPage();
}

/** Opens the checkout as the visitor and returns whether Pay on account is in the list. */
async function offered( browser: Browser, mode: Mode, who: LabLogin | 'guest' ): Promise< boolean > {
	const page = 'guest' === who ? await guestPage( browser ) : await logInAs( browser, who );
	await openCheckout( page, mode );
	const count = await methodRadio( page, mode ).count();
	await page.context().close();
	return count > 0;
}

test.describe( 'Eligibility', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		labOn();
		seedStore();
	} );

	test.afterAll( () => {
		testsCli( `wp option delete woocommerce_${ METHOD }_settings` );
		removeStore();
		labOff();
	} );

	for ( const mode of [ 'classic', 'block' ] as const ) {
		test.describe( `${ mode } checkout`, () => {
			test.beforeAll( () => {
				checkoutMode( mode );
				writeSettings( SETTINGS );
			} );

			test( 'a guest does not see Pay on account', async ( { browser } ) => {
				expect( await offered( browser, mode, 'guest' ) ).toBe( false );
			} );

			test( 'a customer who is not approved does not see Pay on account', async ( { browser } ) => {
				expect( await offered( browser, mode, 'lab-customer' ) ).toBe( false );
			} );

			test( 'an approved customer sees Pay on account', async ( { browser } ) => {
				expect( await offered( browser, mode, 'lab-approved' ) ).toBe( true );
			} );

			test( 'a role sees Pay on account only while it is an approved role', async ( { browser } ) => {
				expect( await offered( browser, mode, 'lab-trade' ) ).toBe( false );

				writeSettings( SETTINGS_TRADE );
				expect( await offered( browser, mode, 'lab-trade' ) ).toBe( true );

				writeSettings( SETTINGS );
				expect( await offered( browser, mode, 'lab-trade' ) ).toBe( false );
			} );
		} );
	}
} );
