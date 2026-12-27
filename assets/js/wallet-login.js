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
				name: wallet.name,
				icon: safeIcon( wallet.icon ),
				wallet,
			} );
		}

		return wallets.sort( ( a, b ) => a.name.localeCompare( b.name ) );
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
	 * Lets the wallet sign a fresh challenge with its reward address.
	 *
	 * @param {object}   wallet          CIP-30 wallet from window.cardano.
	 * @param {object}   options
	 * @param {string}   options.action  "login" or "link".
	 * @param {number}   options.network Network the site accepts.
	 * @param {Function} options.request Sends a REST request: ({path, method, data}) => Promise.
	 * @return {Promise<{signature: string, key: string}>} COSE_Sign1 and COSE_Key, hex.
	 */
	async function signChallenge( wallet, { action, network, request } ) {
		const api = await wallet.enable();

		if ( ( await api.getNetworkId() ) !== network ) {
			throw new WalletLoginError( 'wrong_network' );
		}

		const rewardAddresses = await api.getRewardAddresses();

		if ( ! Array.isArray( rewardAddresses ) || 0 === rewardAddresses.length ) {
			throw new WalletLoginError( 'no_reward_address' );
		}

		const challenge = await request( { path: '/challenge', method: 'POST', data: { action } } );
		const signed = await api.signData( rewardAddresses[ 0 ], challenge.payloadHex );

		return { signature: signed.signature, key: signed.key };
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

		if ( error && typeof error === 'object' && typeof error.message === 'string' && 'cardano_wallet_login_failed' === error.code ) {
			return error.message;
		}

		return __( 'The wallet login failed.', 'cardano-wallet-login' );
	}

	/**
	 * Runs the login or link flow for one wallet.
	 *
	 * @param {object} wallet  Wallet from findWallets().
	 * @param {object} context
	 * @param {string} context.action  "login" or "link".
	 * @param {object} context.config  Configuration from the server.
	 * @param {Function} context.request REST request function.
	 * @param {object} context.location Object with assign() and reload().
	 * @return {Promise<void>}
	 */
	async function run( wallet, { action, config, request, location } ) {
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
	 * Fills a container with one button per wallet.
	 *
	 * @param {HTMLElement} container Element with data-action.
	 * @param {object[]}    wallets   Wallets from findWallets().
	 * @param {object}      deps      { document, __, sprintf, onPick }.
	 * @return {void}
	 */
	function renderButtons( container, wallets, { document, __, sprintf, onPick } ) {
		const action = container.dataset.action;
		const list = document.createElement( 'div' );
		const status = document.createElement( 'p' );

		list.className = 'cardano-wallet-login__wallets';
		status.className = 'cardano-wallet-login__status';
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );

		for ( const wallet of wallets ) {
			const button = document.createElement( 'button' );
			const label = 'login' === action
				? sprintf(
					/* translators: %s: wallet name, for example Lace. */
					__( 'Log in with %s', 'cardano-wallet-login' ),
					wallet.name
				)
				: sprintf(
					/* translators: %s: wallet name, for example Lace. */
					__( 'Connect %s', 'cardano-wallet-login' ),
					wallet.name
				);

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
			button.addEventListener( 'click', () => onPick( wallet, { list, status } ) );
			list.appendChild( button );
		}

		container.appendChild( list );
		container.appendChild( status );
		container.hidden = false;
	}

	/**
	 * Wires a container: buttons, busy state, messages.
	 *
	 * @param {HTMLElement} container Element with data-action.
	 * @param {object}      env       { root, config, request, __, sprintf }.
	 * @return {void}
	 */
	function setUpContainer( container, env ) {
		const { root, config, request, __, sprintf } = env;
		const action = container.dataset.action;

		const show = ( wallets ) => renderButtons( container, wallets, {
			document: root.document,
			__,
			sprintf,
			onPick: async ( wallet, { list, status } ) => {
				const buttons = list.querySelectorAll( 'button' );

				buttons.forEach( ( button ) => ( button.disabled = true ) );
				status.textContent = __( 'Waiting for your wallet…', 'cardano-wallet-login' );

				try {
					await run( wallet, { action, config, request, location: root.location } );
				} catch ( error ) {
					status.textContent = isCancelled( error ) ? '' : messageFor( error, __ );
					buttons.forEach( ( button ) => ( button.disabled = false ) );
				}
			},
		} );

		const attempt = ( index ) => {
			const wallets = findWallets( root.cardano );

			if ( wallets.length > 0 ) {
				show( wallets );
				return;
			}

			if ( index < RETRY_DELAYS.length ) {
				root.setTimeout( () => attempt( index + 1 ), RETRY_DELAYS[ index ] );
				return;
			}

			// On the profile screen, say why there is no button.
			if ( 'link' === action ) {
				const note = root.document.createElement( 'p' );

				note.className = 'description';
				note.textContent = __( 'No Cardano wallet found in this browser.', 'cardano-wallet-login' );
				container.appendChild( note );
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
		findWallets,
		isCancelled,
		messageFor,
		restClient,
		run,
		safeIcon,
		signChallenge,
	};
} );
