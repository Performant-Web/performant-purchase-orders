import { createHmac, randomBytes } from 'node:crypto';
import type { Browser, Page } from '@playwright/test';
import { submitLoginForm } from './login';
import { testsCli } from './debug-log';

// The purchase-orders lab (SPEC §12): the store fixture (tests/fixtures/store/store.php), the mail
// capture mu-plugin (tests/fixtures/po-lab/) and the helpers specs share. Commands are built from
// the constants below, never from test input beyond a SKU, login or method name.
const FIXTURES = 'wp-content/plugins/performant-purchase-orders/tests/fixtures';

/** Facts that match the tables at the top of store.php. */
export const LAB_USERS = {
	'lab-approved': { role: 'customer', approved: true },
	'lab-customer': { role: 'customer', approved: false },
	'lab-trade': { role: 'lab_trade', approved: false },
	'lab-manager': { role: 'shop_manager', approved: false },
} as const;

export const LAB_PRODUCTS = {
	'lab-widget': { name: 'Lab widget', price: '25.00', virtual: false },
	'lab-download': { name: 'Lab download', price: '10.00', virtual: true },
	'lab-sample': { name: 'Lab sample', price: '0.00', virtual: false },
} as const;

export const LAB_PASSWORD = 'password';
export const LAB_COUPON = 'lab-free';

export type LabLogin = keyof typeof LAB_USERS;
export type LabSku = keyof typeof LAB_PRODUCTS;

function safe( value: string ): string {
	if ( ! /^[a-z0-9_-]+$/i.test( value ) ) {
		throw new Error( `Unexpected value: ${ value }` );
	}
	return value;
}

function wp( args: string ): string {
	return testsCli( `wp ${ args }` ).trim();
}

/** Mail capture on: the loader goes into mu-plugins, with an empty capture. */
export function labOn(): void {
	testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/po-lab/loader.php wp-content/mu-plugins/perfpo-lab.php` );
	clearMails();
}

export function labOff(): void {
	testsCli( 'rm -f wp-content/mu-plugins/perfpo-lab.php' );
	clearMails();
}

// Product ids are cached per worker; seeding and removing the store recreate the products, so the cache goes too.
const productIds: Partial< Record< string, string > > = {};

function forgetProductIds(): void {
	for ( const sku of Object.keys( productIds ) ) {
		delete productIds[ sku ];
	}
}

export function seedStore(): void {
	forgetProductIds();
	wp( `eval-file ${ FIXTURES }/store/store.php seed` );
}

export function removeStore(): void {
	forgetProductIds();
	wp( `eval-file ${ FIXTURES }/store/store.php remove` );
}

/** Point the checkout endpoints at the classic page or the store's block checkout page. */
export function checkoutMode( mode: 'classic' | 'block' ): void {
	if ( 'classic' === mode ) {
		const id = wp( 'post list --post_type=page --name=lab-classic-checkout --field=ID' );
		wp( `option update woocommerce_checkout_page_id ${ safe( id ) }` );
	} else {
		wp( `option update woocommerce_checkout_page_id ${ safe( wp( 'option get polab_checkout_page' ) ) }` );
	}
}

export type CapturedMail = { to: string; subject: string; message: string; headers: unknown; time: number };

export function mails(): CapturedMail[] {
	const json = testsCli( 'wp option get polab_mails --format=json 2>/dev/null || true' ).trim();
	return json ? ( JSON.parse( json ) as CapturedMail[] ) : [];
}

export function clearMails(): void {
	testsCli( 'wp option delete polab_mails >/dev/null 2>&1 || true' );
}

/** A new page, logged in as a lab user through wp-login.php. */
export async function logInAs( browser: Browser, login: LabLogin ): Promise< Page > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, safe( login ), LAB_PASSWORD );
	return page;
}

function productId( sku: LabSku ): string {
	productIds[ sku ] ??= safe( wp( `post list --post_type=product --meta_key=_sku --meta_value=${ safe( sku ) } --field=ID` ) );
	return productIds[ sku ] as string;
}

export async function addToCart( page: Page, sku: LabSku ): Promise< void > {
	await page.goto( `/?add-to-cart=${ productId( sku ) }` );
}

export function orderMeta( orderId: number, key: string ): string {
	return wp( `eval 'echo wc_get_order( ${ Number( orderId ) } )->get_meta( "${ safe( key ) }" );'` );
}

/** Order ids paid with the method, newest first. */
export function ordersByPaymentMethod( method: string ): number[] {
	const json = wp(
		`eval '$ids = wc_get_orders( array( "payment_method" => "${ safe( method ) }", "limit" => -1, "return" => "ids", "orderby" => "date", "order" => "DESC" ) ); echo wp_json_encode( array_map( "intval", $ids ) );'`
	);
	return JSON.parse( json || '[]' ) as number[];
}

export function orderStatus( orderId: number ): string {
	return wp( `eval 'echo wc_get_order( ${ Number( orderId ) } )->get_status();'` );
}

export type RestKey = { key: string; secret: string; id: number };

/**
 * A WooCommerce REST key (read/write) for a lab user, made in the run and kept nowhere else. Plain HTTP has no
 * Basic auth for WooCommerce, so the requests are signed with restSignedUrl().
 */
export function restKeyCreate( login: LabLogin ): RestKey {
	const json = wp(
		`eval 'global $wpdb; $u = get_user_by( "login", "${ safe( login ) }" ); $ck = "ck_" . wc_rand_hash(); $cs = "cs_" . wc_rand_hash(); $wpdb->insert( $wpdb->prefix . "woocommerce_api_keys", array( "user_id" => $u->ID, "description" => "perfpo e2e", "permissions" => "read_write", "consumer_key" => wc_api_hash( $ck ), "consumer_secret" => $cs, "truncated_key" => substr( $ck, -7 ) ) ); echo wp_json_encode( array( "key" => $ck, "secret" => $cs, "id" => $wpdb->insert_id ) );'`
	);
	return JSON.parse( json ) as RestKey;
}

export function restKeyRemove( id: number ): void {
	wp( `eval 'global $wpdb; $wpdb->delete( $wpdb->prefix . "woocommerce_api_keys", array( "key_id" => ${ Number( id ) } ) );'` );
}

const rfc3986 = ( value: string ): string =>
	encodeURIComponent( value ).replace( /[!'()*]/g, ( c ) => '%' + c.charCodeAt( 0 ).toString( 16 ).toUpperCase() );

/** The same as a query string, the form WooCommerce reads OAuth 1.0a parameters from. */
function queryOf( params: Record< string, string > ): string {
	return Object.keys( params )
		.sort()
		.map( ( key ) => `${ rfc3986( key ) }=${ rfc3986( params[ key ] ) }` )
		.join( '&' );
}

/** The URL of a WooCommerce REST request, signed with OAuth 1.0a (HMAC-SHA256), as WooCommerce checks it over HTTP. */
export function restSignedUrl( method: string, url: string, key: RestKey ): string {
	const params: Record< string, string > = {
		oauth_consumer_key: key.key,
		oauth_nonce: randomBytes( 8 ).toString( 'hex' ),
		oauth_signature_method: 'HMAC-SHA256',
		oauth_timestamp: String( Math.floor( Date.now() / 1000 ) ),
	};
	const base = [ method.toUpperCase(), rfc3986( url ), rfc3986( queryOf( params ) ) ].join( '&' );
	params.oauth_signature = createHmac( 'sha256', `${ key.secret }&` ).update( base ).digest( 'base64' );
	return `${ url }?${ queryOf( params ) }`;
}
