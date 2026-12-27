# CLAUDE.md

Guidance for coding agents in this repository.

## About

`cardano-wallet-login` lets users log in to WordPress with a CIP-30 Cardano
wallet. The server verifies the signature with
`lloc/cardano-signature-verifier` (native verifier, no chain access); addresses
come from `lloc/cardano-address`. Both libraries are free of WordPress: every
WordPress adapter (such as the WP-CLI command) lives here. Namespace
`lloc\CardanoWalletLogin\`, code in `src/`.

## Commands

```bash
composer install
composer qa                 # phpcs + phpstan + phpunit
composer test:js            # node --test for assets/js
composer i18n               # .pot, .po, .mo, .json (lloc/composer-i18n-scripts)
npx wp-env start
```

## Conventions

- PHP 8.3+, WordPress 7.0+ (PHP-only block with `autoRegister`, no build step), WordPress Coding Standards (snake_case, Yoda, tabs).
- Spec: `docs/specs/wallet-login.md` in `lloc/cardano-signature-verifier`. Keep
  it in sync when behavior changes.
- v1 accepts only signatures made with the reward address
  (`VerificationResult::$stake_key_signed`).
- Never trust an address from the client. The identity is the stake address
  from the verified signature.
- Clients get one generic error; reasons go to `cardano_wallet_login_failed`.
- Strings in the `cardano-wallet-login` text domain. German uses "du" (as WordPress
  de_DE), Italian uses "tu". New strings: run `composer i18n` and translate them.
- A `translators:` comment directly before every string with a placeholder.
- Front end: plain script in `assets/js`, no build step, no npm packages.
  Keep it testable in Node (`module.exports` branch) and test it in `tests/js`.

## Context

Ploetner Research project. Vault note:
`~/Claude/Projects/Code/cardano-wallet-login.md`. After significant changes add
a dated line there.
