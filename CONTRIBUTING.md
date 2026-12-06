Thanks for contributing to Search & Replace WordPress plugin &mdash; you rock!

# Search & Replace
* the plugin should be backwards compatible with the two versions prior to the current stable version of WordPress.
* the plugin respects the [WordPress Coding Standards](https://make.wordpress.org/core/handbook/coding-standards/).
* read [`AGENTS.md`](AGENTS.md) and [`docs/`](docs/index.md) before your first change: they hold the security rules and how to run the tests.

# Getting Started
* Make sure you have a [GitHub account](https://github.com/signup/free).
* See if your issue has been discussed (or even fixed) earlier. You can [search for existing issues](https://github.com/wp-media/search-and-replace/issues?utf8=%E2%9C%93&q=is%3Aissue).
* Assuming it does not already exist, [create a new issue](https://github.com/wp-media/search-and-replace/issues/new).
	* Clearly describe the issue including steps to reproduce when it is a bug.
	* Make sure you fill in the earliest version that you know has the issue.
* Fork the repository on GitHub.

# Making Changes
* Create a topic branch from where you want to base your work.
	* This is usually the `master` branch.
	* Only target release branches if you are certain your fix must be on that branch.
	* To quickly create a topic branch based on the `master` branch:
	    * `git checkout -b issue/%YOUR-ISSUE-NUMBER%_%DESCRIPTIVE-TITLE% master`
	    * a good example is `issue/118_html_lang_attribute`
	* Please avoid working directly on the `master` branch.
* Make commits of logical units.
* Make sure your commit messages are helpful.
* Run `composer test` and `composer compat` before pushing ([Testing](docs/testing.md)). CI runs them on every pull request.
* If you want to work on assets, find all relevant files in the `resources` folder. There you can initialize grunt with `npm install` and then `grunt watch` your changes.

# Submitting Changes
* Push your changes to the according topic branch in your fork of the repository.
* [Create a pull request](https://github.com/wp-media/search-and-replace/compare) to our repository.
* Fill in the pull request template, then wait for feedback.

# License
By contributing code to Search & Replace, you grant its use under the [GNU General Public License v2+ (or later)](http://www.gnu.org/licenses/gpl-2.0.html).
