import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// Accuracy (QUALITY §9): what the screens say matches what WordPress and WooCommerce report for the same data.
// The state is built with WP-CLI, not through the screens, on the stack's default order storage (HPOS).
// Emails are covered by PHPUnit (Display); the dev stack does not capture mail for Playwright.
const METHOD = 'perfpo_account';
const PO = 'PO-ACC-4417';

function php( code: string ): string {
	return testsCli( `wp eval '${ code }'` ).trim();
}

/** The approved-customer count by WordPress's own user query, not our SQL. */
function approvedUsers(): number {
	return Number( php( 'echo count( get_users( array( "meta_key" => \\Performant\\PurchaseOrders\\Approval::meta_key(), "meta_value" => "1", "fields" => "ID" ) ) );' ) );
}

/** The Pay on account order count by WooCommerce's own order query. */
function accountOrders(): number {
	return Number( php( `echo count( wc_get_orders( array( "payment_method" => "${ METHOD }", "status" => "any", "limit" => -1, "return" => "ids" ) ) );` ) );
}

function meta( userId: number ): string {
	return php( `echo get_user_meta( ${ Number( userId ) }, \\Performant\\PurchaseOrders\\Approval::meta_key(), true );` );
}

test.describe( 'Accuracy', () => {
	let userIds: number[] = []; // two approved, one not
	let orderIds: number[] = []; // on-hold with a PO number, then processing without

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		const made = php(
			'$ids = array(); foreach ( array( "acc-a" => true, "acc-b" => true, "acc-c" => false ) as $login => $yes ) { $id = wp_insert_user( array( "user_login" => $login, "user_email" => $login . "@example.test", "user_pass" => wp_generate_password(), "role" => "customer" ) ); if ( $yes ) { update_user_meta( $id, \\Performant\\PurchaseOrders\\Approval::meta_key(), "1" ); } $ids[] = $id; } foreach ( array( "on-hold" => "' + PO + '", "processing" => "" ) as $status => $po ) { $o = wc_create_order(); $o->set_payment_method( "' + METHOD + '" ); if ( $po ) { $o->update_meta_data( "_perfpo_po_number", $po ); } $o->set_status( $status ); $o->save(); $ids[] = $o->get_id(); } echo wp_json_encode( $ids );'
		);
		const ids = JSON.parse( made ) as number[];
		userIds = ids.slice( 0, 3 );
		orderIds = ids.slice( 3 );
	} );

	test.afterEach( () => {
		for ( const id of userIds ) {
			php( `require_once ABSPATH . "wp-admin/includes/user.php"; wp_delete_user( ${ id } );` );
		}
		for ( const id of orderIds ) {
			php( `$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }` );
		}
		userIds = [];
		orderIds = [];
	} );

	test( 'the Users list shows the approval WordPress stores', async ( { page } ) => {
		await page.goto( '/wp-admin/users.php?s=acc-' );
		for ( const id of userIds ) {
			const cell = page.locator( `#user-${ id } td.perfpo_approved` );
			const stored = meta( id ) === '1';
			await expect( cell ).toHaveText( stored ? 'Approved' : '' );
		}
		expect( [ meta( userIds[ 0 ] ), meta( userIds[ 1 ] ), meta( userIds[ 2 ] ) ] ).toEqual( [ '1', '1', '' ] );
	} );

	test( 'the order screen shows the PO number WooCommerce stores', async ( { page } ) => {
		const edit = ( id: number ) => `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ id }`;
		await page.goto( edit( orderIds[ 0 ] ) );
		const stored = php( `echo wc_get_order( ${ orderIds[ 0 ] } )->get_meta( "_perfpo_po_number" );` );
		expect( stored ).toBe( PO );
		await expect( page.locator( 'input[name="perfpo_po_number"]' ) ).toHaveValue( stored );

		await page.goto( edit( orderIds[ 1 ] ) );
		await expect( page.locator( 'input[name="perfpo_po_number"]' ) ).toHaveValue( '' );
	} );

	test( 'Copy diagnostics counts match WordPress and WooCommerce', async ( { page } ) => {
		const approved = approvedUsers();
		const orders = accountOrders();
		expect( approved ).toBeGreaterThanOrEqual( 2 );
		expect( orders ).toBeGreaterThanOrEqual( 2 );

		await page.goto( '/wp-admin/site-health.php?tab=debug' );
		const section = page.locator( '#health-check-accordion-block-performant-purchase-orders' );
		const row = ( label: string ) => section.locator( 'tr', { has: page.locator( 'th', { hasText: label } ) } ).locator( 'td' );
		await page.locator( 'button[aria-controls="health-check-accordion-block-performant-purchase-orders"]' ).click();
		await expect( row( 'Customers approved on this site' ) ).toHaveText( String( approved ) );
		await expect( row( 'Orders placed with Pay on account' ) ).toHaveText( String( orders ) );
	} );
} );
