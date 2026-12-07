# Releasing

A release is two steps for a person: merge a version bump, publish a GitHub release. `.github/workflows/release.yml` does the rest.

## Steps

1. **Open a "Prepare release X.Y.Z" pull request** that changes, and only changes:
   - `Version:` in `inpsyde-search-replace.php`;
   - `Stable tag:` in `readme.txt`, and `Tested up to:` if a new WordPress version shipped;
   - a `= X.Y.Z (YYYY-MM-DD) =` entry at the top of the `readme.txt` changelog, and the same entry in `CHANGELOG.md`.

   Merge it once CI is green. Download the `search-and-replace` artifact from its `Plugin package` check to smoke test the exact files that will ship (it installs as is).
2. **Publish a GitHub release** on `master` with the tag `X.Y.Z` (no `v`), titled `Version X.Y.Z`, with the changelog entry as notes.
3. **Watch the `Release` workflow.** It:
   - runs CI on the tag (tests, compatibility, package);
   - checks the tag, the `Version:` header, the `Stable tag` and the changelog entry agree, and stops otherwise;
   - commits the package to the wordpress.org SVN, `trunk` and `tags/X.Y.Z`, in one commit;
   - attaches `search-and-replace.X.Y.Z.zip` to the GitHub release.

   wordpress.org shows the new version within minutes. If release confirmation is on for the plugin, it waits until a committer confirms from the email.

A pre-release on GitHub is never sent to wordpress.org.

## What ships

The checkout minus [`.distignore`](../.distignore), after `composer update --no-dev` (only Composer's autoloader, no library) and `npm run build` (the `.min.css` and `.min.js` the plugin loads, which are not committed). That is the same file list as the `3.2.4` tag on SVN. A new top-level file or folder ships unless `.distignore` lists it.

## Setup it needs

- Repository secrets `SVN_USERNAME` and `SVN_PASSWORD`: the `wp_media` wordpress.org account, a committer of the plugin. The password is the SVN password from the wordpress.org profile (Account & Security), not the account password. Generating a new one invalidates the old one, which other wp-media repositories use too.
- The `wordpress.org` environment the deploy job runs in. Adding a required reviewer there makes each release wait for one approval before anything reaches SVN.

## What it does not do

- **Banners, icons and screenshots** on the wordpress.org page live in the SVN `assets/` folder and are updated by hand (`svn` checkout of `https://plugins.svn.wordpress.org/search-and-replace/assets`). Their sources are in `assets/wporg/`.
- **Fix a failed release by retagging.** If the deploy failed before the SVN commit, fix the cause and re-run the failed jobs. If `tags/X.Y.Z` already exists on SVN, the action stops without committing: ship the fix as the next version.

## Security releases

An unreleased vulnerability is fixed in the repository's GitHub Security Advisory (its private fork), never in a public pull request or issue, and the changelog entry says what changed without describing how to exploit it. Publish the advisory once the release is on wordpress.org.
