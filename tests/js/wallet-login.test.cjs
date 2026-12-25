/**
 * Tests for assets/js/wallet-login.js. Run with: node --test tests/js
 */

'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const login = require( '../../assets/js/wallet-login.js' );

const PNG = 'data:image/png;base64,iVBORw0KGgo=';

/**
 * A CIP-30 wallet double that records calls.
 *
 * @param {object} overrides Values to change.
 * @return {object} Wallet and recorded calls.
 */
function fakeWallet( overrides = {} ) {
	const calls = [];
	const api = {
		getNetworkId: async () => overrides.network ?? 0,
		getRewardAddresses: async () => overrides.rewardAddresses ?? [ 'e0aabb' ],
		signData: async ( address, payload ) => {
			calls.push( [ 'signData', address, payload ] );

			if ( overrides.signError ) {
				throw overrides.signError;
			}

			return { signature: '84aa', key: 'a401' };
		},
	};

	return {
		calls,
		wallet: {
			name: overrides.name ?? 'Lace',
			icon: overrides.icon ?? PNG,
			apiVersion: '0.1.0',
			enable: async () => {
				calls.push( [ 'enable' ] );

				if ( overrides.enableError ) {
					throw overrides.enableError;
				}

				return api;
			},
		},
	};
}

/**
 * A REST double that answers by path.
 *
 * @param {object} answers Responses by "METHOD path".
 * @return {Function} Request function with a calls array.
 */
function fakeRequest( answers ) {
	const request = async ( { path, method, data } ) => {
		request.calls.push( { path, method, data } );

		return answers[ method + ' ' + path ];
	};

	request.calls = [];

	return request;
}

test( 'findWallets keeps CIP-30 wallets once each, sorted by name', () => {
	const lace = fakeWallet( { name: 'Lace' } ).wallet;
	const eternl = fakeWallet( { name: 'Eternl' } ).wallet;
	const wallets = login.findWallets( {
		lace,
		eternl,
		ccvault: eternl,
		enable: () => {},
		broken: { name: 'No enable' },
		nothing: null,
	} );

	assert.deepEqual( wallets.map( ( w ) => w.name ), [ 'Eternl', 'Lace' ] );
	assert.deepEqual( login.findWallets( undefined ), [] );
} );

test( 'safeIcon accepts inline images only', () => {
	assert.equal( login.safeIcon( PNG ), PNG );
	assert.equal( login.safeIcon( 'data:image/svg+xml;base64,PHN2Zz4=' ), 'data:image/svg+xml;base64,PHN2Zz4=' );
	assert.equal( login.safeIcon( 'https://tracker.example/pixel.png' ), '' );
	assert.equal( login.safeIcon( 'data:text/html;base64,PHNjcmlwdD4=' ), '' );
	assert.equal( login.safeIcon( 42 ), '' );
} );

test( 'signChallenge signs the challenge with the first reward address', async () => {
	const { wallet, calls } = fakeWallet( { rewardAddresses: [ 'e0first', 'e0second' ] } );
	const request = fakeRequest( { 'POST /challenge': { payloadHex: '7b7d' } } );

	const signed = await login.signChallenge( wallet, { action: 'login', network: 0, request } );

	assert.deepEqual( signed, { signature: '84aa', key: 'a401' } );
	assert.deepEqual( request.calls, [ { path: '/challenge', method: 'POST', data: { action: 'login' } } ] );
	assert.deepEqual( calls.at( -1 ), [ 'signData', 'e0first', '7b7d' ] );
} );

test( 'signChallenge stops on a different network before asking for a challenge', async () => {
	const { wallet } = fakeWallet( { network: 1 } );
	const request = fakeRequest( {} );

	await assert.rejects(
		login.signChallenge( wallet, { action: 'login', network: 0, request } ),
		( error ) => 'wrong_network' === error.reason
	);
	assert.equal( request.calls.length, 0 );
} );

test( 'signChallenge needs a reward address', async () => {
	const { wallet } = fakeWallet( { rewardAddresses: [] } );

	await assert.rejects(
		login.signChallenge( wallet, { action: 'login', network: 0, request: fakeRequest( {} ) } ),
		( error ) => 'no_reward_address' === error.reason
	);
} );

test( 'run logs in and follows the redirect from the server', async () => {
	const { wallet } = fakeWallet();
	const request = fakeRequest( {
		'POST /challenge': { payloadHex: '7b7d' },
		'POST /login': { redirect: 'https://example.com/wp-admin/' },
	} );
	const visited = [];

	await login.run(
		{ wallet },
		{
			action: 'login',
			config: { network: 0, redirectTo: '/wp-admin/edit.php' },
			request,
			location: { assign: ( url ) => visited.push( url ), reload: () => assert.fail( 'no reload' ) },
		}
	);

	assert.deepEqual( request.calls[ 1 ].data, { signature: '84aa', key: 'a401', redirect_to: '/wp-admin/edit.php' } );
	assert.deepEqual( visited, [ 'https://example.com/wp-admin/' ] );
} );

test( 'run links the wallet and reloads the profile', async () => {
	const { wallet } = fakeWallet();
	const request = fakeRequest( {
		'POST /challenge': { payloadHex: '7b7d' },
		'POST /link': { stakeAddress: 'stake_test1...' },
	} );
	let reloaded = false;

	await login.run(
		{ wallet },
		{
			action: 'link',
			config: { network: 0 },
			request,
			location: { assign: () => assert.fail( 'no redirect' ), reload: () => ( reloaded = true ) },
		}
	);

	assert.deepEqual( request.calls.map( ( c ) => c.method + ' ' + c.path ), [ 'POST /challenge', 'POST /link' ] );
	assert.equal( reloaded, true );
} );

test( 'isCancelled is true for a refused connection or a declined signature', () => {
	assert.equal( login.isCancelled( { code: -3, info: 'refused' } ), true );
	assert.equal( login.isCancelled( { code: 3, info: 'declined' } ), true );
	assert.equal( login.isCancelled( { code: 1, info: 'proof generation' } ), false );
	assert.equal( login.isCancelled( new Error( 'boom' ) ), false );
	assert.equal( login.isCancelled( undefined ), false );
} );

test( 'messageFor explains known problems and stays generic otherwise', () => {
	const __ = ( text ) => text;

	assert.match( login.messageFor( new login.WalletLoginError( 'wrong_network' ), __ ), /different Cardano network/ );
	assert.match( login.messageFor( new login.WalletLoginError( 'no_reward_address' ), __ ), /no stake address/ );
	assert.equal(
		login.messageFor( { code: 'cardano_wallet_login_failed', message: 'Translated failure.' }, __ ),
		'Translated failure.'
	);
	assert.equal( login.messageFor( { code: 'rest_forbidden', message: '<b>raw</b>' }, __ ), 'The wallet login failed.' );
} );

test( 'restClient prefixes the namespace', async () => {
	const seen = [];
	const request = login.restClient( async ( options ) => seen.push( options ), 'cardano-wallet-login/v1' );

	await request( { path: '/challenge', method: 'POST', data: { action: 'link' } } );

	assert.deepEqual( seen, [ { path: '/cardano-wallet-login/v1/challenge', method: 'POST', data: { action: 'link' } } ] );
} );
