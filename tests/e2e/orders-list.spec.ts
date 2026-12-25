import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { labOff, labOn, logInAs, removeStore, seedStore } from './utils/lab';

// The PO number column and search in the Orders list, then a staff edit (SPEC F4, §12 orders-list.spec).
test.describe( 'Orders list', () => {
	let orderId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		labOn();
		seedStore();
		orderId = Number(
			testsCli(
				`wp eval '$o = wc_create_order(); $o->set_payment_method( "perfpo_account" ); $o->update_meta_data( "_perfpo_po_number", "PO-5520" ); $o->set_status( "on-hold" ); $o->save(); echo $o->get_id();'`
			).trim()
		);
	} );

	test.afterAll( () => {
		testsCli( `wp eval 'wc_get_order( ${ orderId } )->delete( true );'` );
		removeStore();
		labOff();
	} );

	test( 'shows, finds and edits the number', async ( { browser } ) => {
		const page = await logInAs( browser, 'lab-manager' );
		const hpos = testsCli(
			`wp eval 'echo \\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled() ? "yes" : "no";'`
		).trim() === 'yes';
		const list = hpos ? '/wp-admin/admin.php?page=wc-orders' : '/wp-admin/edit.php?post_type=shop_order';
		const edit = hpos
			? `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }`
			: `/wp-admin/post.php?post=${ orderId }&action=edit`;

		await page.goto( list );
		await expect( page.locator( 'th#perfpo_po_number' ) ).toHaveText( 'PO number' );
		await expect( page.locator( 'td.perfpo_po_number', { hasText: 'PO-5520' } ) ).toHaveCount( 1 );

		await page.goto( `${ list }&s=5520` );
		await expect( page.locator( 'td.perfpo_po_number', { hasText: 'PO-5520' } ) ).toHaveCount( 1 );

		await page.goto( edit );
		await page.locator( 'input[name="perfpo_po_number"]' ).fill( 'PO-5521' );
		await page.locator( 'button[name="save"], input[name="save"]' ).first().click();
		await expect( page.getByText( 'PO number changed from PO-5520 to PO-5521.' ) ).toBeVisible();

		await page.goto( list );
		await expect( page.locator( 'td.perfpo_po_number', { hasText: 'PO-5521' } ) ).toHaveCount( 1 );
		await page.close();
	} );
} );
