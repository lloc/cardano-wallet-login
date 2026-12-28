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

test( 'findWallets shows lower case names with a capital letter', () => {
	const wallets = login.findWallets( { lace: fakeWallet( { name: 'lace' } ).wallet } );

	assert.equal( wallets[ 0 ].name, 'Lace' );
} );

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
	assert.equal(
		login.messageFor( { code: 'cardano_wallet_login_throttled', message: 'Wait a minute.' }, __ ),
		'Wait a minute.'
	);
	assert.equal( login.messageFor( { code: 'rest_forbidden', message: '<b>raw</b>' }, __ ), 'The wallet login failed.' );
} );

test( 'restClient prefixes the namespace', async () => {
	const seen = [];
	const request = login.restClient( async ( options ) => seen.push( options ), 'cardano-wallet-login/v1' );

	await request( { path: '/challenge', method: 'POST', data: { action: 'link' } } );

	assert.deepEqual( seen, [ { path: '/cardano-wallet-login/v1/challenge', method: 'POST', data: { action: 'link' } } ] );
} );

test( 'publicClient sends no nonce and rejects with the REST error', async () => {
	const seen = [];
	const answers = [
		{ ok: true, json: async () => ( { payloadHex: '7b7d' } ) },
		{ ok: false, json: async () => ( { code: 'cardano_wallet_login_throttled' } ) },
	];
	const request = login.publicClient( async ( url, options ) => {
		seen.push( { url, options } );
		return answers.shift();
	}, 'https://example.com/wp-json/cardano-wallet-login/v1' );
	const challenge = { path: '/challenge', method: 'POST', data: { action: 'login' } };

	assert.deepEqual( await request( challenge ), { payloadHex: '7b7d' } );
	assert.equal( seen[ 0 ].url, 'https://example.com/wp-json/cardano-wallet-login/v1/challenge' );
	assert.deepEqual( seen[ 0 ].options.headers, { 'Content-Type': 'application/json' } );
	assert.equal( seen[ 0 ].options.body, '{"action":"login"}' );
	await assert.rejects( request( challenge ), ( error ) => 'cardano_wallet_login_throttled' === error.code );
} );

/**
 * A page double with one container.
 *
 * @param {string}  action    "login" or "link".
 * @param {boolean} inLoginForm Whether the container sits in wp-login.php's #loginform.
 * @return {object} { root, container, form, timers, fetched, apiFetched }.
 */
function fakePage( action, inLoginForm = false ) {
	const element = ( tag ) => ( {
		tag,
		children: [],
		dataset: {},
		listeners: {},
		parent: null,
		setAttribute() {},
		appendChild( child ) {
			if ( child.parent ) {
				child.parent.children = child.parent.children.filter( ( item ) => item !== child );
			}

			child.parent = this;
			this.children.push( child );
		},
		closest( selector ) {
			for ( let node = this; node; node = node.parent ) {
				if ( '#loginform' === selector && 'loginform' === node.id ) {
					return node;
				}
			}

			return null;
		},
		addEventListener( type, listener ) {
			this.listeners[ type ] = listener;
		},
	} );
	const container = element( 'div' );
	const form = element( 'form' );
	const timers = [];
	const fetched = [];
	const apiFetched = [];

	container.dataset.action = action;
	form.id = 'loginform';

	if ( inLoginForm ) {
		form.appendChild( container );
		form.appendChild( element( 'p' ) ); // The submit button.
	}

	const root = {
		cardanoWalletLoginConfig: { namespace: 'cwl/v1', restUrl: 'https://example.com/wp-json/cwl/v1', network: 0 },
		cardano: {},
		document: {
			readyState: 'complete',
			createElement: element,
			createTextNode: ( text ) => ( { text } ),
			querySelectorAll: ( selector ) => ( selector.includes( 'data-action' ) ? [ container ] : [] ),
		},
		fetch: async ( url ) => {
			fetched.push( url );
			return { ok: false, json: async () => ( { code: 'x' } ) };
		},
		location: {},
		setTimeout: ( callback ) => timers.push( callback ),
		wp: {
			apiFetch: async ( options ) => {
				apiFetched.push( options.path );
				throw { code: 'x' };
			},
			i18n: { __: ( text ) => text, sprintf: ( text, value ) => text.replace( '%s', value ) },
		},
	};

	return { root, container, form, timers, fetched, apiFetched };
}

test( 'on wp-login.php the wallets move below the submit button', () => {
	const { root, container, form } = fakePage( 'login', true );

	root.cardano.lace = fakeWallet().wallet;
	login.boot( root );

	assert.equal( form.children.at( -1 ), container );
} );

test( 'displayName capitalises names in lower case only', () => {
	assert.equal( login.displayName( 'lace' ), 'Lace' );
	assert.equal( login.displayName( ' eternl ' ), 'Eternl' );
	assert.equal( login.displayName( 'VESPR' ), 'VESPR' );
	assert.equal( login.displayName( 'NuFi' ), 'NuFi' );
} );

test( 'boot adds a button for a wallet that is injected late', () => {
	const { root, container, timers } = fakePage( 'login' );
	const labels = () => container.children[ 0 ].children.map( ( button ) => button.children.at( -1 ).text );

	root.cardano.eternl = fakeWallet( { name: 'Eternl' } ).wallet;
	login.boot( root );
	assert.deepEqual( labels(), [ 'Log in with Eternl' ] );
	assert.equal( container.hidden, false );

	root.cardano.lace = fakeWallet( { name: 'Lace' } ).wallet;
	while ( timers.length > 0 ) {
		timers.shift()();
	}

	assert.deepEqual( labels(), [ 'Log in with Eternl', 'Log in with Lace' ] );
	assert.equal( container.children.length, 2 );
} );

test( 'login requests go without the nonce, link requests through apiFetch', async () => {
	for ( const action of [ 'login', 'link' ] ) {
		const { root, container, fetched, apiFetched } = fakePage( action );

		root.cardano.lace = fakeWallet().wallet;
		login.boot( root );

		const button = container.children[ 0 ].children[ 0 ];

		await button.listeners.click();
		assert.equal( button.disabled, false );
		assert.deepEqual( fetched, 'login' === action ? [ 'https://example.com/wp-json/cwl/v1/challenge' ] : [] );
		assert.deepEqual( apiFetched, 'link' === action ? [ '/cwl/v1/challenge' ] : [] );
	}
} );

test( 'boot says so on the profile when no wallet appears', () => {
	const { root, container, timers } = fakePage( 'link' );

	login.boot( root );
	while ( timers.length > 0 ) {
		timers.shift()();
	}

	assert.deepEqual( container.children.map( ( child ) => child.textContent ), [ 'No Cardano wallet found in this browser.' ] );
} );

/**
 * A container inside a Two Factor form, with the two hidden fields.
 *
 * @param {string} payloadHex Payload in data-payload-hex.
 * @return {object} Container, fields and a submitted flag.
 */
function fakeSecondFactorForm( payloadHex ) {
	const fields = {
		'[name="cardano_wallet_login_signature"]': { value: '' },
		'[name="cardano_wallet_login_key"]': { value: '' },
	};
	const form = {
		submitted: 0,
		querySelector: ( selector ) => fields[ selector ],
		submit() {
			this.submitted++;
		},
	};

	return {
		fields,
		form,
		container: { dataset: { payloadHex }, closest: ( selector ) => ( 'form' === selector ? form : null ) },
	};
}

test( 'confirmSecondFactor signs the payload of the page and submits the form', async () => {
	const { wallet, calls } = fakeWallet();
	const { container, fields, form } = fakeSecondFactorForm( 'cafe' );

	await login.confirmSecondFactor( wallet, 0, container );

	assert.deepEqual( calls.at( -1 ), [ 'signData', 'e0aabb', 'cafe' ] );
	assert.equal( fields[ '[name="cardano_wallet_login_signature"]' ].value, '84aa' );
	assert.equal( fields[ '[name="cardano_wallet_login_key"]' ].value, 'a401' );
	assert.equal( form.submitted, 1 );
} );

test( 'confirmSecondFactor does not submit on a different network', async () => {
	const { wallet } = fakeWallet( { network: 1 } );
	const { container, form } = fakeSecondFactorForm( 'cafe' );

	await assert.rejects( login.confirmSecondFactor( wallet, 0, container ), ( error ) => 'wrong_network' === error.reason );
	assert.equal( form.submitted, 0 );
} );

test( 'run uses the form for the second factor and no REST request', async () => {
	const { wallet } = fakeWallet();
	const { container, form } = fakeSecondFactorForm( 'cafe' );
	const request = fakeRequest( {} );

	await login.run(
		{ wallet },
		{ action: '2fa', config: { network: 0 }, request, location: {}, container }
	);

	assert.equal( request.calls.length, 0 );
	assert.equal( form.submitted, 1 );
} );

test( 'buttonLabel names the action', () => {
	const i18n = { __: ( text ) => text, sprintf: ( format, value ) => format.replace( '%s', value ) };

	assert.equal( login.buttonLabel( 'login', 'Lace', i18n ), 'Log in with Lace' );
	assert.equal( login.buttonLabel( 'link', 'Lace', i18n ), 'Connect Lace' );
	assert.equal( login.buttonLabel( '2fa', 'Lace', i18n ), 'Confirm with Lace' );
} );
