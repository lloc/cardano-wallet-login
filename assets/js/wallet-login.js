/**
 * Cardano Wallet Login: CIP-30 wallet buttons for the login form and the
 * profile screen. Plain script, no build step; uses wp.apiFetch and wp.i18n.
 *
 * Flow: find wallets in window.cardano, enable() the chosen one, check its
 * network, take the first reward address, fetch a challenge, signData(), send
 * signature and key to the server. The server derives the identity from the
 * signature; nothing the browser claims is trusted.
 *
 * @package CardanoWalletLogin
 */

( function ( root, factory ) {
	const api = factory();

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
		return;
	}

	root.cardanoWalletLogin = api;
	api.boot( root );
} )( typeof window !== 'undefined' ? window : globalThis, function () {
	'use strict';

	/** CIP-30 APIError.Refused: the user did not allow the connection. */
	const REFUSED = -3;

	/** CIP-30 DataSignError.UserDeclined: the user did not sign. */
	const USER_DECLINED = 3;

	/** Server errors whose translated message is shown to the user. */
	const SHOWN_ERRORS = [ 'cardano_wallet_login_failed', 'cardano_wallet_login_throttled' ];

	/** Wallet extensions may inject window.cardano after the page loads. */
	const RETRY_DELAYS = [ 300, 1000, 2500 ];

	/**
	 * An error with a code the UI can turn into a message.
	 */
	class WalletLoginError extends Error {
		/**
		 * @param {string} reason Machine-readable reason.
		 */
		constructor( reason ) {
			super( reason );
			this.name = 'WalletLoginError';
			this.reason = reason;
		}
	}

	/**
	 * CIP-30 wallets in window.cardano, once each.
	 *
	 * @param {unknown} cardano The window.cardano object.
	 * @return {{id: string, name: string, icon: string, wallet: object}[]} Wallets, sorted by name.
	 */
	function findWallets( cardano ) {
		if ( ! cardano || typeof cardano !== 'object' ) {
			return [];
		}

		const seen = new Set();
		const wallets = [];

		for ( const id of Object.keys( cardano ) ) {
			const wallet = cardano[ id ];

			if (
				! wallet ||
				typeof wallet !== 'object' ||
				typeof wallet.enable !== 'function' ||
				typeof wallet.name !== 'string' ||
				seen.has( wallet )
			) {
				continue;
			}

			seen.add( wallet );
			wallets.push( {
				id,
				name: displayName( wallet.name ),
				icon: safeIcon( wallet.icon ),
				wallet,
			} );
		}

		return wallets.sort( ( a, b ) => a.name.localeCompare( b.name ) );
	}

	/**
	 * Name for a button. Some wallets report it in lower case ("lace", "eternl");
	 * those get a capital first letter, others stay as they are ("VESPR").
	 *
	 * @param {string} name Name from the wallet.
	 * @return {string} The name to show.
	 */
	function displayName( name ) {
		const trimmed = name.trim();

		return trimmed === trimmed.toLowerCase()
			? trimmed.charAt( 0 ).toUpperCase() + trimmed.slice( 1 )
			: trimmed;
	}

	/**
	 * Only inline images, so a wallet icon cannot load anything from elsewhere.
	 *
	 * @param {unknown} icon Icon from the wallet.
	 * @return {string} The icon or an empty string.
	 */
	function safeIcon( icon ) {
		return typeof icon === 'string' && /^data:image\/(png|svg\+xml|jpeg|webp|gif);/.test( icon )
			? icon
			: '';
	}

	/**
	 * Lets the wallet sign a payload with its reward address. The payload is
	 * fetched only after the network check, so a wrong wallet costs no
	 * challenge.
	 *
	 * @param {object}   wallet     CIP-30 wallet from window.cardano.
	 * @param {number}   network    Network the site accepts.
	 * @param {Function} payloadHex Returns the payload to sign, hex: () => Promise<string>.
	 * @return {Promise<{signature: string, key: string}>} COSE_Sign1 and COSE_Key, hex.
	 */
	async function signPayload( wallet, network, payloadHex ) {
		const api = await wallet.enable();

		if ( ( await api.getNetworkId() ) !== network ) {
			throw new WalletLoginError( 'wrong_network' );
		}

		const rewardAddresses = await api.getRewardAddresses();

		if ( ! Array.isArray( rewardAddresses ) || 0 === rewardAddresses.length ) {
			throw new WalletLoginError( 'no_reward_address' );
		}

		const signed = await api.signData( rewardAddresses[ 0 ], await payloadHex() );

		return { signature: signed.signature, key: signed.key };
	}

	/**
	 * Lets the wallet sign a fresh challenge from the server.
	 *
	 * @param {object}   wallet          CIP-30 wallet from window.cardano.
	 * @param {object}   options
	 * @param {string}   options.action  "login" or "link".
	 * @param {number}   options.network Network the site accepts.
	 * @param {Function} options.request Sends a REST request: ({path, method, data}) => Promise.
	 * @return {Promise<{signature: string, key: string}>} COSE_Sign1 and COSE_Key, hex.
	 */
	function signChallenge( wallet, { action, network, request } ) {
		return signPayload( wallet, network, async () => {
			const challenge = await request( { path: '/challenge', method: 'POST', data: { action } } );

			return challenge.payloadHex;
		} );
	}

	/**
	 * Second factor: signs the challenge the Two Factor form carries, puts
	 * signature and key into its hidden fields and submits the form.
	 *
	 * @param {object}      wallet    CIP-30 wallet from window.cardano.
	 * @param {number}      network   Network the site accepts.
	 * @param {HTMLElement} container Element with data-payload-hex, inside the form.
	 * @return {Promise<void>}
	 */
	async function confirmSecondFactor( wallet, network, container ) {
		const signed = await signPayload( wallet, network, async () => container.dataset.payloadHex );
		const form = container.closest( 'form' );

		form.querySelector( '[name="cardano_wallet_login_signature"]' ).value = signed.signature;
		form.querySelector( '[name="cardano_wallet_login_key"]' ).value = signed.key;

		// The prototype's submit(), in case a field named "submit" hides the method.
		const submit = typeof HTMLFormElement === 'function' ? HTMLFormElement.prototype.submit : form.submit;

		submit.call( form );
	}

	/**
	 * Errors the user caused on purpose: no message needed.
	 *
	 * @param {unknown} error Error from the wallet or the server.
	 * @return {boolean} True if the user cancelled.
	 */
	function isCancelled( error ) {
		const code = error && typeof error === 'object' ? error.code : undefined;

		return code === REFUSED || code === USER_DECLINED;
	}

	/**
	 * Text for an error.
	 *
	 * @param {unknown}  error Error from the wallet or the server.
	 * @param {Function} __    Translation function.
	 * @return {string} Message for the user.
	 */
	function messageFor( error, __ ) {
		switch ( error && error.reason ) {
			case 'wrong_network':
				return __( 'Your wallet is connected to a different Cardano network than this site.', 'cardano-wallet-login' );
			case 'no_reward_address':
				return __( 'Your wallet has no stake address. Delegate or register a stake key, then try again.', 'cardano-wallet-login' );
		}

		if ( error && typeof error === 'object' && typeof error.message === 'string' && SHOWN_ERRORS.includes( error.code ) ) {
			return error.message;
		}

		return __( 'The wallet login failed.', 'cardano-wallet-login' );
	}

	/**
	 * Runs the login or link flow for one wallet.
	 *
	 * @param {object}      wallet            Wallet from findWallets().
	 * @param {object}      context
	 * @param {string}      context.action    "login", "link" or "2fa".
	 * @param {object}      context.config    Configuration from the server.
	 * @param {Function}    context.request   REST request function.
	 * @param {object}      context.location  Object with assign() and reload().
	 * @param {HTMLElement} context.container The container, for "2fa".
	 * @return {Promise<void>}
	 */
	async function run( wallet, { action, config, request, location, container } ) {
		if ( '2fa' === action ) {
			await confirmSecondFactor( wallet.wallet, config.network, container );
			return;
		}

		const signed = await signChallenge( wallet.wallet, { action, network: config.network, request } );

		if ( 'login' === action ) {
			const result = await request( {
				path: '/login',
				method: 'POST',
				data: { ...signed, redirect_to: config.redirectTo || '' },
			} );

			location.assign( result.redirect );
			return;
		}

		await request( { path: '/link', method: 'POST', data: signed } );
		location.reload();
	}

	/**
	 * REST requests under the plugin namespace, through wp.apiFetch.
	 *
	 * @param {Function} apiFetch  wp.apiFetch.
	 * @param {string}   namespace REST namespace.
	 * @return {Function} ({path, method, data}) => Promise.
	 */
	function restClient( apiFetch, namespace ) {
		return ( { path, method, data } ) => apiFetch( { path: '/' + namespace + path, method, data } );
	}

	/**
	 * REST requests of visitors, without the wp_rest nonce. In a cached page the
	 * nonce may have expired, and WordPress would refuse the request.
	 *
	 * @param {Function} fetch   window.fetch.
	 * @param {string}   restUrl URL of the plugin namespace.
	 * @return {Function} ({path, method, data}) => Promise, rejects with the REST error.
	 */
	function publicClient( fetch, restUrl ) {
		return async ( { path, method, data } ) => {
			const response = await fetch( restUrl + path, {
				method,
				credentials: 'include',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( data ),
			} );
			const body = await response.json();

			if ( ! response.ok ) {
				throw body;
			}

			return body;
		};
	}

	/**
	 * Text of a wallet button.
	 *
	 * @param {string} action     "login", "link" or "2fa".
	 * @param {string} walletName Wallet name, for example Lace.
	 * @param {object} i18n       { __, sprintf }.
	 * @return {string} Label.
	 */
	function buttonLabel( action, walletName, { __, sprintf } ) {
		switch ( action ) {
			case 'login':
				return sprintf(
					/* translators: %s: wallet name, for example Lace. */
					__( 'Log in with %s', 'cardano-wallet-login' ),
					walletName
				);
			case '2fa':
				return sprintf(
					/* translators: %s: wallet name, for example Lace. */
					__( 'Confirm with %s', 'cardano-wallet-login' ),
					walletName
				);
			default:
				return sprintf(
					/* translators: %s: wallet name, for example Lace. */
					__( 'Connect %s', 'cardano-wallet-login' ),
					walletName
				);
		}
	}

	/**
	 * Button of one wallet.
	 *
	 * @param {string} action "login", "link" or "2fa".
	 * @param {object} wallet Wallet from findWallets().
	 * @param {object} deps   { document, __, sprintf }.
	 * @return {HTMLElement} The button.
	 */
	function createButton( action, wallet, { document, __, sprintf } ) {
		const button = document.createElement( 'button' );
		const label = buttonLabel( action, wallet.name, { __, sprintf } );

		button.type = 'button';
		button.className = 'button cardano-wallet-login__button';

		if ( wallet.icon ) {
			const icon = document.createElement( 'img' );

			icon.src = wallet.icon;
			icon.alt = '';
			icon.width = 20;
			icon.height = 20;
			button.appendChild( icon );
		}

		button.appendChild( document.createTextNode( label ) );

		return button;
	}

	/**
	 * Wires a container: buttons, busy state, messages.
	 *
	 * @param {HTMLElement} container Element with data-action.
	 * @param {object}      env       { root, config, request, publicRequest, __, sprintf }.
	 * @return {void}
	 */
	function setUpContainer( container, env ) {
		const { root, config, __, sprintf } = env;
		const { document } = root;
		const action = container.dataset.action;
		const request = 'login' === action ? env.publicRequest : env.request;
		const list = document.createElement( 'div' );
		const status = document.createElement( 'p' );
		const buttons = [];
		const shown = new Set();
		const loginForm = 'login' === action ? container.closest( '#loginform' ) : null;
		let busy = false;

		// login_form runs before the submit button: put the wallets below it.
		if ( loginForm ) {
			loginForm.appendChild( container );
		}

		list.className = 'cardano-wallet-login__wallets';
		status.className = 'cardano-wallet-login__status';
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );

		const setBusy = ( value ) => {
			busy = value;
			buttons.forEach( ( button ) => ( button.disabled = value ) );
		};

		const pick = async ( wallet ) => {
			setBusy( true );
			status.textContent = __( 'Waiting for your wallet…', 'cardano-wallet-login' );

			try {
				await run( wallet, { action, config, request, location: root.location, container } );
			} catch ( error ) {
				status.textContent = isCancelled( error ) ? '' : messageFor( error, __ );
				setBusy( false );
			}
		};

		const show = ( wallet ) => {
			const button = createButton( action, wallet, { document, __, sprintf } );

			if ( 0 === buttons.length ) {
				container.appendChild( list );
				container.appendChild( status );
				container.hidden = false;
			}

			button.disabled = busy;
			button.addEventListener( 'click', () => pick( wallet ) );
			buttons.push( button );
			list.appendChild( button );
			shown.add( wallet.id ).add( wallet.wallet );
		};

		// All attempts run, as each extension injects its wallet in its own time.
		const attempt = ( index ) => {
			findWallets( root.cardano )
				.filter( ( { id, wallet } ) => ! shown.has( id ) && ! shown.has( wallet ) )
				.forEach( show );

			if ( index < RETRY_DELAYS.length ) {
				root.setTimeout( () => attempt( index + 1 ), RETRY_DELAYS[ index ] );
				return;
			}

			// On the profile screen and in the second factor step, say why there is no button.
			if ( 'login' !== action && 0 === buttons.length ) {
				const note = document.createElement( 'p' );

				note.className = 'description';
				note.textContent = __( 'No Cardano wallet found in this browser.', 'cardano-wallet-login' );
				container.appendChild( note );
				container.hidden = false;
			}
		};

		attempt( 0 );
	}

	/**
	 * Remove buttons on the profile screen.
	 *
	 * @param {HTMLElement} button Button with data-cardano-unlink and data-user.
	 * @param {object}      env    { request, __ }.
	 * @return {void}
	 */
	function setUpUnlink( button, { request, __ } ) {
		button.addEventListener( 'click', async () => {
			button.disabled = true;

			try {
				const result = await request( {
					path: '/link',
					method: 'DELETE',
					data: {
						stake_address: button.dataset.cardanoUnlink,
						user_id: Number( button.dataset.user ),
					},
				} );

				if ( result && result.unlinked ) {
					button.closest( 'li' ).remove();
					return;
				}
			} catch ( error ) {
				// Fall through to the message.
			}

			button.disabled = false;
			button.textContent = __( 'Could not remove. Try again', 'cardano-wallet-login' );
		} );
	}

	/**
	 * Starts on DOMContentLoaded in the browser.
	 *
	 * @param {Window} root The window.
	 * @return {void}
	 */
	function boot( root ) {
		const start = () => {
			const config = root.cardanoWalletLoginConfig;
			const wp = root.wp;

			if ( ! config || ! wp || ! wp.apiFetch || ! wp.i18n ) {
				return;
			}

			const env = {
				root,
				config,
				request: restClient( wp.apiFetch, config.namespace ),
				publicRequest: publicClient( root.fetch.bind( root ), config.restUrl ),
				__: wp.i18n.__,
				sprintf: wp.i18n.sprintf,
			};

			root.document.querySelectorAll( '.cardano-wallet-login[data-action]' ).forEach( ( container ) => setUpContainer( container, env ) );
			root.document.querySelectorAll( '[data-cardano-unlink]' ).forEach( ( button ) => setUpUnlink( button, env ) );
		};

		if ( 'loading' === root.document.readyState ) {
			root.document.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	return {
		WalletLoginError,
		boot,
		buttonLabel,
		confirmSecondFactor,
		displayName,
		findWallets,
		isCancelled,
		messageFor,
		publicClient,
		restClient,
		run,
		safeIcon,
		signChallenge,
		signPayload,
	};
} );
