import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import {
	addToCart,
	checkoutMode,
	clearMails,
	labOff,
	labOn,
	logInAs,
	mails,
	ordersByPaymentMethod,
	removeStore,
	seedStore,
} from './utils/lab';

// The PO number and terms after the order (SPEC F3, §12 display.spec): the lab in classic mode.
const SETTINGS = '{"enabled":"yes","terms":"Net 30.\\nPay to account 123.","po_field":"required"}';
const METHOD = 'perfpo_account';
const NUMBER = 'PO-7781';

function count( haystack: string, needle: string ): number {
	return haystack.split( needle ).length - 1;
}

test.describe( 'Display', () => {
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

	test( 'the number and terms after the order, and never for another customer', async ( { browser } ) => {
		clearMails();
		const page = await logInAs( browser, 'lab-approved' );
		await addToCart( page, 'lab-widget' );
		const id = testsCli( 'wp post list --post_type=page --name=lab-classic-checkout --field=ID' ).trim();
		await page.goto( `/?page_id=${ Number( id ) }` );
		await expect( page.locator( '.blockUI' ) ).toHaveCount( 0 );
		await page.locator( 'label[for="payment_method_perfpo_account"]' ).click();
		await page.locator( '#perfpo_po_number' ).fill( NUMBER );
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received/ );

		// The order-received page: the number once, both lines of the terms.
		await expect( page.getByText( `Purchase order number: ${ NUMBER }` ) ).toHaveCount( 1 );
		expect( count( await page.content(), NUMBER ) ).toBe( 1 );
		const terms = page.locator( '.perfpo-terms' );
		await expect( terms ).toContainText( 'Net 30.' );
		await expect( terms ).toContainText( 'Pay to account 123.' );

		// My Account → Orders → View.
		const orderId = ordersByPaymentMethod( METHOD )[ 0 ];
		const viewUrl = `/?page_id=${ Number( testsCli( 'wp option get woocommerce_myaccount_page_id' ).trim() ) }&view-order=${ orderId }`;
		await page.goto( viewUrl );
		await expect( page.getByText( `Purchase order number: ${ NUMBER }` ) ).toHaveCount( 1 );
		await page.context().close();

		// The mails for that order: the customer's on-hold mail and the admin's new-order mail.
		const sent = mails().filter( ( mail ) => mail.subject.includes( `#${ orderId }` ) || mail.message.includes( `#${ orderId }` ) );
		const adminEmail = testsCli( 'wp option get admin_email' ).trim();
		const customer = sent.filter( ( mail ) => mail.to.includes( 'lab-approved@example.com' ) );
		const admin = sent.filter( ( mail ) => mail.to.includes( adminEmail ) );
		expect( customer.length ).toBeGreaterThan( 0 );
		expect( admin.length ).toBeGreaterThan( 0 );
		for ( const mail of [ customer[ 0 ], admin[ 0 ] ] ) {
			expect( count( mail.message, NUMBER ) ).toBe( 1 );
		}
		expect( customer[ 0 ].message ).toContain( 'Net 30.' );
		expect( customer[ 0 ].message ).toContain( 'Pay to account 123.' );
		expect( admin[ 0 ].message ).not.toContain( 'Pay to account 123.' );

		// Another customer opening that order's view-order URL does not see the number.
		const other = await logInAs( browser, 'lab-customer' );
		await other.goto( viewUrl );
		expect( await other.content() ).not.toContain( NUMBER );
		await other.context().close();
	} );
} );
