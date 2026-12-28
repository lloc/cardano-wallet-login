# Cardano Wallet Login

Log in to WordPress with a Cardano wallet instead of a password. The wallet
signs a short challenge (CIP-30 `signData`), and your server checks the
signature itself with
[`lloc/cardano-signature-verifier`](https://github.com/lloc/cardano-signature-verifier)
and [`lloc/cardano-address`](https://github.com/lloc/cardano-address). No
blockchain access, no third-party service.

Status: v0.2.0. Login buttons, block, WooCommerce login form, profile,
settings, wallet as a second factor (Two Factor plugin), rate limit, privacy tools, WP-CLI command, German and Italian.

## How it works

1. The browser asks for a challenge: `POST /wp-json/cardano-wallet-login/v1/challenge`
   with `action` = `login` or `link`. The answer is a JSON payload in the
   CIP-93 style (`uri`, `action`, `actionText`, `domain`, `network`,
   `timestamp`, `nonce`) and its hex form for the wallet.
2. The wallet signs the payload with its **reward (stake) address**.
3. The browser sends `signature` and `key` to `/login` (or `/link`).
4. The server verifies the signature, checks that the key belongs to the
   address, checks endpoint, site, network and time window, redeems the nonce
   once, and logs in the user who linked this stake address.

The identity is the stake address: it stays the same across all payment
addresses of a wallet account.

## Screens

- **Login** (`wp-login.php`): one button per CIP-30 wallet found in the browser,
  below the password form. Without a wallet, nothing is shown. A `redirect_to`
  is honoured if it stays on the site (`login_redirect` filter included).
- **Profile**: the linked stake addresses with a remove button, and on your own
  profile one "Connect" button per wallet. Administrators can remove a wallet
  from another user (`edit_user`), but only the owner can link one, because
  linking needs the owner's signature.
- **Block** *Cardano Wallet Login* (`cardano-wallet-login/login`): the same
  buttons anywhere on the site, for visitors who are not logged in. After the
  login they return to the page. The editor shows a static preview.
- **WooCommerce**: the buttons in the login form of *My Account* and the
  checkout. After the login the customer lands on *My Account*.

- **Second factor**: with the [Two Factor](https://wordpress.org/plugins/two-factor/)
  plugin active, *Cardano wallet* appears among its methods in the profile.
  After the password, the user signs a challenge bound to their account with
  a linked wallet; Two Factor checks its own login nonce and rate limit first.
  Meant for roles excluded from wallet-only login, but open to every user who
  linked a wallet.

There is no shortcode: the block covers block themes, the hooks cover login
forms. A shortcode may follow if a page builder needs one.

Requires WordPress 7.0: the block is registered in PHP only
(`supports.autoRegister`). Together with the plain script
(`assets/js/wallet-login.js`, using `wp.apiFetch` and `wp.i18n`) the plugin
needs no build step.

## Security

- Every challenge is single use, valid for 5 minutes, and bound to the browser
  that requested it (pre-session cookie, only its hash is stored).
- Only signatures made with the reward address are accepted, so the stake key
  is proven, not derived.
- The address sent by a client is never trusted; it comes from the verified
  signature.
- Plugins that lock accounts still apply (`wp_authenticate_user`), and so
  does the spam flag on a multisite network.
- `/challenge` answers 10 requests per minute per IP address, then `429`.
  Behind a proxy all visitors may share one IP: raise the limit with
  `cardano_wallet_login_rate_limit` (`0` turns it off).
- Clients only see "The wallet login failed."; the reason goes to the action
  `cardano_wallet_login_failed`.

## Privacy

A stake address is public on the blockchain. Linking it to an account links the
account to the wallet's holdings and history. Mention this in your privacy
policy. The plugin sends no data to third parties.

The linked stake addresses appear in *Tools → Export Personal Data*, and
*Tools → Erase Personal Data* unlinks them. Deleting the plugin removes all
linked addresses and the settings.

## Settings

| Network option | Default | Meaning |
| --- | --- | --- |
| `cardano_wallet_login_network` | `1` | `1` mainnet, `0` testnet (preprod, preview) |
| `cardano_wallet_login_excluded_roles` | `[]` | Role slugs that may not log in with a wallet alone, for example `["administrator"]`. With `administrator`, super admins are excluded too. With the Two Factor plugin they can still link a wallet and use it as a second factor. |

Both are set under *Network Admin → Settings → Cardano Wallet Login* on a
multisite, and under *Settings → Cardano Wallet Login* on a single site. On a
multisite the role list comes from the main site, plus roles already stored,
and a user is excluded if they have such a role on any site of the network,
because the login is valid on all of them. With WP-CLI:
`wp site option update cardano_wallet_login_excluded_roles '["administrator"]' --format=json`
(`wp option update ...` on a single site).

## WP-CLI

`wp cardano-wallet-login verify` checks a signature with the same verifier and
network as the login, for example a `DataSignature` copied from the browser:

```bash
wp cardano-wallet-login verify <signature> <key> [--address=<address>] [--message=<message>]
```

It prints warnings, the stake address if the wallet signed with its reward
address, and the signer. Without `--message` any payload is accepted, so the
result says nothing about a login challenge.

## Hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `cardano_wallet_login_rate_limit` | filter | `int $limit, string $ip` |
| `cardano_wallet_login_excluded_roles` | filter | `list<string> $roles` |
| `cardano_wallet_login_allowed_user` | filter | `bool $allowed, WP_User $user, string $stake_address` |
| `cardano_wallet_login_linked` | action | `int $user_id, string $stake_address` |
| `cardano_wallet_login_unlinked` | action | `int $user_id, string $stake_address` |
| `cardano_wallet_login_failed` | action | `string $reason, string $detail` |

## Development

```bash
composer install
composer qa          # phpcs + phpstan + phpunit
composer test:js     # node --test, no npm packages needed
composer build       # cardano-wallet-login.zip, after composer install --no-dev
composer i18n        # .pot, update .po, compile .mo and the script's .json
npx wp-env start
```

Specification: [`docs/specs/wallet-login.md`](https://github.com/lloc/cardano-signature-verifier/blob/main/docs/specs/wallet-login.md)
in the verifier repository.

## Translations

German (`de_DE`) and Italian (`it_IT`) ship in `languages/`, with the `.mo`
files for PHP and a `.json` file per locale for the script. After changing
strings, run `composer i18n`, translate the new entries in the `.po` files,
and run `composer i18n` again. Translations from wp-content/languages take
precedence, as usual in WordPress.

## Branches and releases

- `dev` is where work happens. After the checks pass, CI builds the
  installable plugin (production dependencies, without the files in
  `.distignore`) and force-pushes it to `main`. Do not commit to `main`.
- A tag `v*` runs the checks, compares the tag with the version in the plugin
  header and in `Plugin::VERSION`, builds `cardano-wallet-login.zip` and attaches it to a GitHub
  Release.

## License

GPL-2.0-or-later.
