import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { labOff, labOn, logInAs, restKeyCreate, restKeyRemove, restSignedUrl, removeStore, seedStore } from './utils/lab';
import type { RestKey } from './utils/lab';

// The PO number through WooCommerce's REST API, over HTTP with a key that may edit orders (SPEC F7, §12
// rest-orders.spec). Create and update set the number, the order screen shows the note, and a refused number
// is a 400 that changes nothing. The edge cases live in RestFieldsTest, not here.
const REFUSAL = 'The purchase order number is too long or has characters that are not allowed.';

test.describe( 'REST orders', () => {
	// Undefined until beforeAll has made the key; afterAll must cope with that.
	let key: RestKey | undefined;
	let orderId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		labOn();
		seedStore();
		key = restKeyCreate( 'lab-manager' );
	} );

	// Each step runs even when an earlier one throws, so the lab is always left off. The first error is raised
	// after all of them, and a beforeAll that failed before the key existed adds no error of its own.
	test.afterAll( () => {
		const steps: Array< () => void > = [
			() => {
				if ( orderId ) {
					testsCli( `wp eval 'wc_get_order( ${ orderId } )->delete( true );'` );
				}
			},
			() => {
				if ( key ) {
					restKeyRemove( key.id );
				}
			},
			removeStore,
			labOff,
		];
		const errors: unknown[] = [];
		for ( const step of steps ) {
			try {
				step();
			} catch ( error ) {
				errors.push( error );
			}
		}
		if ( errors.length > 0 ) {
			throw errors[ 0 ];
		}
	} );

	test( 'creates, updates and refuses a number through the REST API', async ( { browser, baseURL } ) => {
		if ( ! key ) {
			throw new Error( 'No REST key: beforeAll did not create one.' );
		}
		const creds: RestKey = key;
		const origin = String( baseURL );
		const endpoint = new URL( '/wp-json/wc/v3/orders', origin ).href;
		// No browser session: the requests carry only the signed key.
		const api = await request.newContext( { baseURL: origin, storageState: { cookies: [], origins: [] } } );

		const created = await api.post( restSignedUrl( 'POST', endpoint, creds ), {
			data: { payment_method: 'perfpo_account', status: 'on-hold', perfpo_po_number: 'PO-6001' },
		} );
		expect( created.status() ).toBe( 201 );
		const order = ( await created.json() ) as { id: number; perfpo_po_number: string };
		orderId = order.id;
		expect( order.perfpo_po_number ).toBe( 'PO-6001' );

		const orderUrl = restSignedUrl( 'PUT', `${ endpoint }/${ order.id }`, creds );
		const updated = await api.put( orderUrl, { data: { perfpo_po_number: 'PO-6002' } } );
		expect( updated.status() ).toBe( 200 );
		expect( ( ( await updated.json() ) as { perfpo_po_number: string } ).perfpo_po_number ).toBe( 'PO-6002' );

		const hpos = testsCli(
			`wp eval 'echo \\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled() ? "yes" : "no";'`
		).trim() === 'yes';
		const edit = hpos
			? `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ order.id }`
			: `/wp-admin/post.php?post=${ order.id }&action=edit`;

		const page = await logInAs( browser, 'lab-manager' );
		await page.goto( edit );
		await expect( page.getByText( 'PO number changed from PO-6001 to PO-6002.' ) ).toBeVisible();

		const refused = await api.put( restSignedUrl( 'PUT', `${ endpoint }/${ order.id }`, creds ), {
			data: { perfpo_po_number: 'PO<b>1</b>' },
		} );
		expect( refused.status() ).toBe( 400 );
		const body = await refused.text();
		expect( body ).toContain( REFUSAL );
		expect( body ).not.toContain( 'PO<b>1</b>' );

		await page.goto( edit );
		await expect( page.locator( 'input[name="perfpo_po_number"]' ) ).toHaveValue( 'PO-6002' );

		await api.dispose();
		await page.context().close();
	} );
} );
