import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { addToCart, checkoutMode, labOff, labOn, logInAs, ordersByPaymentMethod, removeStore, seedStore } from './utils/lab';

// Hand-made orders are refused (SPEC F1, Must never 1 and 4, §12 forged-request.spec): a classic checkout post and a
// Store API checkout naming Pay on account, from a guest and from a customer who is not approved, get the F1 message
// and no order is paid on account.
const METHOD = 'perfpo_account';
const SETTINGS = '{"enabled":"yes","terms":"Net 30.","po_field":"optional"}';
const REFUSAL = 'Pay on account is not available for your account.';

const BILLING = {
	first_name: 'Lab',
	last_name: 'Forger',
	company: '',
	address_1: '1 Market Street',
	address_2: '',
	city: 'San Francisco',
	state: 'CA',
	postcode: '94105',
	country: 'US',
	email: 'forger@example.com',
	phone: '5550100',
};

type Who = 'guest' | 'lab-customer';

/** A fresh browser context, logged out or logged in as the lab customer, with a Lab widget in its cart. */
async function shopper( browser: Browser, who: Who ): Promise< Page > {
	const page =
		'guest' === who
			? await ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).newPage()
			: await logInAs( browser, who );
	await addToCart( page, 'lab-widget' );
	return page;
}

function classicCheckoutPath(): string {
	const id = testsCli( 'wp post list --post_type=page --name=lab-classic-checkout --field=ID' ).trim();
	return `/?page_id=${ Number( id ) }`;
}

/** The classic checkout's POST, built by hand with the nonce the checkout page gave this visitor. */
async function forgeClassic( page: Page ): Promise< { result: string; messages: string } > {
	await page.goto( classicCheckoutPath() );
	const nonce = await page.locator( '#woocommerce-process-checkout-nonce' ).inputValue();
	expect( nonce ).not.toBe( '' );

	const form: Record< string, string > = {
		'woocommerce-process-checkout-nonce': nonce,
		payment_method: METHOD,
		perfpo_po_number: 'PO-1',
	};
	for ( const [ key, value ] of Object.entries( BILLING ) ) {
		form[ `billing_${ key }` ] = value;
	}

	const response = await page.request.post( '/?wc-ajax=checkout', { form } );
	expect( response.ok() ).toBe( true );
	const body = ( await response.json() ) as { result: string; messages?: string };
	return { result: body.result, messages: body.messages ?? '' };
}

/** The Store API checkout, built by hand with the nonce from the cart response. */
async function forgeStoreApi( page: Page ): Promise< { status: number; message: string } > {
	const cart = await page.request.get( '/wp-json/wc/store/v1/cart' );
	expect( cart.ok() ).toBe( true );
	const nonce = cart.headers().nonce ?? '';
	expect( nonce ).not.toBe( '' );
	const { email, ...shippingAddress } = BILLING; // eslint-disable-line @typescript-eslint/no-unused-vars -- a shipping address has no email.

	const response = await page.request.post( '/wp-json/wc/store/v1/checkout', {
		headers: { Nonce: nonce },
		data: {
			billing_address: BILLING,
			shipping_address: shippingAddress,
			payment_method: METHOD,
			payment_data: [ { key: 'perfpo_po_number', value: 'PO-1' } ],
		},
	} );
	const body = ( await response.json() ) as { message?: string };
	return { status: response.status(), message: body.message ?? '' };
}

test.describe( 'Forged requests', () => {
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

	for ( const who of [ 'guest', 'lab-customer' ] as const ) {
		test( `a classic checkout post from ${ who } is refused and no order is paid on account`, async ( { browser } ) => {
			const page = await shopper( browser, who );
			const before = ordersByPaymentMethod( METHOD );

			const { result, messages } = await forgeClassic( page );
			expect( result ).toBe( 'failure' );
			expect( messages ).toContain( REFUSAL );
			expect( ordersByPaymentMethod( METHOD ) ).toEqual( before );
			await page.context().close();
		} );

		test( `a Store API checkout from ${ who } is refused and no order is paid on account`, async ( { browser } ) => {
			const page = await shopper( browser, who );
			const before = ordersByPaymentMethod( METHOD );

			const { status, message } = await forgeStoreApi( page );
			expect( status ).toBe( 400 );
			expect( message ).toContain( REFUSAL );
			expect( ordersByPaymentMethod( METHOD ) ).toEqual( before );
			await page.context().close();
		} );
	}
} );
