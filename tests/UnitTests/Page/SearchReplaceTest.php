<?php

namespace Inpsyde\SearchReplace\Tests\Page;

use Inpsyde\SearchReplace\Page\SearchReplace;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;

class SearchReplaceTest extends AbstractTestCase {

	/**
	 * @dataProvider selected_tables_provider
	 *
	 * @param mixed $submitted
	 * @param array $expected
	 */
	public function test_selected_tables_only_returns_available_tables( $submitted, array $expected ) {

		global $_POST;

		$_POST = [ 'select_tables' => $submitted ];

		$dbm = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$dbm->shouldReceive( 'get_tables' )
			->andReturn( [ 'wp_2_posts', 'wp_2_options' ] );

		$instance = new SearchReplace(
			$dbm,
			\Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' ),
			\Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' ),
			\Mockery::mock( 'Inpsyde\\SearchReplace\\FileDownloader' )
		);

		$method = new \ReflectionMethod( $instance, 'selected_tables' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( $instance ) );
	}

	public function selected_tables_provider() {

		return [
			'sequential keys'                      => [
				[ 'wp_2_posts', 'wp_2_options' ],
				[ 'wp_2_posts', 'wp_2_options' ],
			],
			'unavailable table is dropped'         => [
				[ 'wp_2_posts', 'wp_users' ],
				[ 'wp_2_posts' ],
			],
			'unavailable table under a custom key' => [
				[ 'wp_users', 9 => 'wp_users' ],
				[],
			],
			'string keys are validated too'        => [
				[ 'a' => 'wp_users', 'b' => 'wp_2_options' ],
				[ 'wp_2_options' ],
			],
			'non-string entries are dropped'       => [
				[ [ 'wp_2_posts' ], 'wp_2_posts' ],
				[ 'wp_2_posts' ],
			],
			'not an array'                         => [
				'wp_2_posts',
				[],
			],
		];
	}

	private function page( $dbm = null, $replace = null, $downloader = null ) {

		if ( ! $dbm ) {
			$dbm = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
			$dbm->shouldReceive( 'get_tables' )->andReturn( [ 'wp_posts', 'wp_options' ] );
		}

		return new SearchReplace(
			$dbm,
			$replace ?: \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' ),
			\Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' ),
			$downloader ?: \Mockery::mock( 'Inpsyde\\SearchReplace\\FileDownloader' )
		);
	}

	private function call( $instance, $method, ...$args ) {

		$method = new \ReflectionMethod( $instance, $method );
		$method->setAccessible( true );

		return $method->invoke( $instance, ...$args );
	}

	public function test_page_has_a_title_and_a_fixed_slug() {

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();

		$page = $this->page();

		$this->assertSame( [ 'Search &amp; Replace', 'search-replace' ], [ $page->get_page_title(), $page->get_slug() ] );
	}

	public function test_save_refuses_a_request_without_tables() {

		global $_POST;

		$_POST = [];

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();

		$page = $this->page();

		$this->assertFalse( $page->save() );
		$this->expectOutputRegex( '/No Tables were selected/' );
		$page->display_errors();
	}

	public function test_render_keeps_the_dry_run_values_and_selected_tables() {

		global $_POST;

		$_POST = [
			'dry_run'       => 'on',
			'search'        => 'a \"quote\"',
			'replace'       => '<b>',
			'csv'           => 'x,y',
			'select_tables' => [ 'wp_options' ],
		];

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'wp_nonce_field' )->justReturn( '' );
		\Brain\Monkey\Functions\when( 'submit_button' )->justReturn( '' );
		\Brain\Monkey\Functions\when( 'get_site_url' )->justReturn( 'https://example.test' );
		\Brain\Monkey\Functions\expect( 'wp_localize_script' )
			->once()
			->with( 'insr-js', 'insr_data_obj', \Mockery::on( function ( $data ) {
				return 'example.test' === $data['site_url'];
			} ) );
		if ( ! defined( 'SEARCH_REPLACE_BASEDIR' ) ) {
			define( 'SEARCH_REPLACE_BASEDIR', 'https://example.test/plugin' );
		}

		$dbm = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$dbm->shouldReceive( 'get_tables' )->andReturn( [ 'wp_posts', 'wp_options' ] );
		$dbm->shouldReceive( 'get_sizes' )->andReturn( [ 'wp_posts' => ' (2 KB)' ] );

		$this->expectOutputRegex(
			'/a &quot;quote&quot;<\/textarea>.*value="&lt;b&gt;".*>x,y<\/textarea>'
			. ".*size = \"2\">.*<option value='wp_posts' >wp_posts \\(2 KB\\)<\\/option>"
			. ".*<option value='wp_options' selected=\"selected\">wp_options<\\/option>/s"
		);

		$this->page( $dbm )->render();
	}

	public function test_run_replace_shows_the_changes() {

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'is_wp_error' )->justReturn( false );

		$report  = [ 'changes' => [ [ 'table_name' => 'wp_posts' ] ] ];
		$replace = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$replace->shouldReceive( 'set_dry_run' )->once()->with( false );
		$replace->shouldReceive( 'run_search_replace' )
			->once()
			->with( 'old', 'new', [ 'wp_posts' ], null )
			->andReturn( $report );
		$downloader = \Mockery::mock( 'Inpsyde\\SearchReplace\\FileDownloader' );
		$downloader->shouldReceive( 'show_changes' )->once()->with( $report );

		$this->expectOutputRegex( '/The following changes were made to the database/' );

		$this->call( $this->page( null, $replace, $downloader ), 'run_replace', 'old', 'new', [ 'wp_posts' ], false );
	}

	public function test_dry_run_without_match_says_so() {

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'is_wp_error' )->justReturn( false );

		$replace = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$replace->shouldReceive( 'set_dry_run' )->once()->with( true );
		$replace->shouldReceive( 'run_search_replace' )->once()->andReturn( [ 'changes' => [] ] );

		$this->expectOutputRegex( '/Dry run is selected.*Search pattern not found\./s' );

		$this->call( $this->page( null, $replace ), 'run_replace', 'old', 'new', [ 'wp_posts' ], true );
	}

	public function test_run_replace_reports_an_error() {

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'is_wp_error' )->justReturn( true );

		$error = \Mockery::mock( 'WP_Error' );
		$error->shouldReceive( 'get_error_message' )->andReturn( 'Boom' );
		$replace = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$replace->shouldReceive( 'set_dry_run' )->once();
		$replace->shouldReceive( 'run_search_replace' )->once()->andReturn( $error );

		$page = $this->page( null, $replace );

		$this->expectOutputRegex( '/<li>Boom<\/li>/' );

		$this->call( $page, 'run_replace', 'old', 'new', [ 'wp_posts' ], false );
		$page->display_errors();
	}
}
