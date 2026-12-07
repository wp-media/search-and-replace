# Testing

## What a pull request shows

CI (`.github/workflows/ci.yml`) is one job per question, so a red pull request says which one failed without opening a log.

| Check | Asks | Run locally |
|---|---|---|
| `PHP compatibility` | Does every file run on PHP 7.4 and later, no removed or deprecated function? | `composer compat` |
| `PHPUnit on PHP 7.4` … `8.4` | Do the tests pass, with no deprecation, on each supported PHP? | `composer test` |
| `Plugin package` | Does the plugin build, and which files ship? Its artifact is the installable zip. | see [Releasing](releasing.md) |
| `No committed secrets` | Is a credential anywhere in the history? (gitleaks) | see below |
| `GitHub Actions lint` | Are the workflows valid and safe? (actionlint, zizmor) | see below |

`composer lint` (WordPress Coding Standards) is not a CI check yet: the legacy code has more than 200 violations. Fixing a file you touch is welcome.

## Running the tests

With PHP 7.4+ and Composer installed:

```bash
composer update
composer test
```

No lock file is committed, so `composer update` resolves the dev tools for your PHP; the same happens in each CI job.

Two tests in `ImporterTest` run real SQL and need a database matching the constants in `phpunit.xml.dist` (`127.0.0.1`, user and password `insr`, database `test__database`). Without the `mysqli` extension they are skipped.

Without PHP, through Docker:

```bash
docker run -d --rm --name insr-db -e MARIADB_DATABASE=test__database \
  -e MARIADB_USER=insr -e MARIADB_PASSWORD=insr -e MARIADB_RANDOM_ROOT_PASSWORD=1 mariadb:10.11
docker run --rm -v "$PWD":/app -w /app composer:2 composer update --ignore-platform-req=ext-mysqli
docker run --rm --network container:insr-db -v "$PWD":/app -w /app php:8.4-cli \
  sh -c 'docker-php-ext-install mysqli >/dev/null && vendor/bin/phpunit'
docker stop insr-db
```

Swap `php:8.4-cli` for any version from 7.4. When it differs from the PHP inside `composer:2`, add `composer config platform.php 7.4.99` before the update (and revert `composer.json` after) so the tools resolve for that version.

The secret scan and the workflow lint run from the images the CI job pins; copy the `docker run` lines from `.github/workflows/ci.yml`.

## How the suite works

- **Unit tests only.** WordPress is not loaded: [Brain Monkey](https://giuseppe-mazzapica.gitbook.io/brain-monkey/) stubs its functions (`Functions\when()`, `Functions\expect()`) and Mockery mocks the plugin's own classes. Base class: `tests/UnitTests/AbstractTestCase.php`.
- **Each test runs in its own process** (`processIsolation`), because tests define the same WordPress functions and constants differently.
- **Deprecations, warnings and risky tests fail the run.** A deprecation in the test log is a notice on every admin screen of a site running `WP_DEBUG`.
- **Mockery expectations count as assertions** (`AbstractTestCase::tearDown()`), so a test that only sets `->once()` is not flagged as risky.
- **`wp_unslash()` and `sanitize_text_field()` pass values through** by default in every test. Override with `Functions\when()` when a test is about them.
- **`mysqli` errors are not exceptions**, as in WordPress: `wpdb` turns `mysqli_report()` off, and `tests/bootstrap.php` does the same.
