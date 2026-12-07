# Working in Search & Replace

Written for anyone working in this repository, human or AI assistant. It is the contract: what the plugin is, the rules a change must keep, and the gate it passes. The details live in [`docs/`](docs/index.md).

## What it is

A WordPress admin plugin, published on wordpress.org as `search-and-replace`, that searches and replaces across database tables (serialized data included), changes the site URL or the table prefix, exports SQL backups and imports SQL files. It runs only in wp-admin, for users with `manage_options`, on single sites and multisites.

It edits and exports whole database tables, password hashes included. Most bugs here are security bugs, so read [Security rules](docs/architecture.md#security-rules) before touching a page, a table list or a file.

## Rules that are not up for renegotiation

- **Every POST is checked twice:** the nonce, and the capability of the page being saved (not the page being displayed). See `Page\Manager::save_page()`.
- **Tables come from `Database\Manager::get_tables()`, never from the request.** A submitted table that is not in that list is dropped. On a multisite subsite the list holds only that site's tables.
- **SQL import runs on the whole database**, so on a multisite it needs `manage_network_options`.
- **A backup file belongs to the site and user that created it**, and only they may download it.
- **`unserialize()` never builds objects** (`allowed_classes => false`), so stored data cannot trigger code.
- **PHP 7.4 and up.** `readme.txt`, the plugin header, the activation check, `composer.json` and the CI matrix say the same thing; change them together.

## The gate

```bash
composer update     # no lock file is committed: resolves for your PHP
composer test       # PHPUnit, deprecations fail the run
composer compat     # PHPCompatibility against PHP 7.4+
```

CI runs both on every pull request, the tests on PHP 7.4 to 8.4, plus the plugin package, a secret scan and a lint of the workflows. See [Testing](docs/testing.md). `composer lint` (WordPress Coding Standards) runs but is not gated yet: the legacy code has more than 200 violations.

## Pull requests

Target `master`. Use the template in `.github/PULL_REQUEST_TEMPLATE.md`. A fix for an unreleased vulnerability goes through the repository's GitHub Security Advisory, not a public pull request; its changelog describes the problem in words, never the request that exploits it.

## Releases

Merge a version bump, publish a GitHub release: CI then ships to wordpress.org. The readme and banners alone go out without a release, from the "Update the wordpress.org page" workflow. See [Releasing](docs/releasing.md).
