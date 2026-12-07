<?php

namespace Inpsyde\SearchReplace\Tests\Page;

use Brain\Monkey\Functions;
use Inpsyde\SearchReplace\Page\BackupDatabase;
use Inpsyde\SearchReplace\Page\Credits;
use Inpsyde\SearchReplace\Page\ReplaceDomain;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;

class PagesTest extends AbstractTestCase {

	protected function setUp(): void {

		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_kses' )->returnArg();
		Functions\when( 'wp_nonce_field' )->echoArg( 2 );
		Functions\when( 'submit_button' )->alias(
			function ( $text ) {
				echo '<button>' . $text . '</button>';
			}
		);

		if ( ! defined( 'SEARCH_REPLACE_BASEDIR' ) ) {
			define( 'SEARCH_REPLACE_BASEDIR', 'https://example.test/plugin' );
		}
	}

	private function mock( $class ) {

		return \Mockery::mock( 'Inpsyde\\SearchReplace\\' . $class );
	}

	public function test_pages_have_a_title_and_a_fixed_slug() {

		$credits = new Credits();
		$backup  = new BackupDatabase( $this->mock( 'Database\\Exporter' ), $this->mock( 'FileDownloader' ) );
		$domain  = new ReplaceDomain(
			$this->mock( 'Database\\Manager' ),
			$this->mock( 'Database\\Exporter' ),
			$this->mock( 'FileDownloader' )
		);

		$this->assertSame( [ 'Credits', 'credits' ], [ $credits->get_page_title(), $credits->get_slug() ] );
		$this->assertSame( [ 'Backup Database', 'backup-database' ], [ $backup->get_page_title(), $backup->get_slug() ] );
		$this->assertSame( [ 'Replace Domain URL', 'replace-domain-url' ], [ $domain->get_page_title(), $domain->get_slug() ] );
		$this->assertSame( 'Search &amp; Replace', $credits->get_menu_title() );
		$this->assertTrue( $credits->save() );
	}

	public function test_display_errors_prints_nothing_without_errors() {

		$this->expectOutputString( '' );

		( new Credits() )->display_errors();
	}

	public function test_display_errors_lists_every_error() {

		$this->expectOutputRegex( '/class="error notice.*<li>First<\/li>.*<li>Second<\/li>/s' );

		$page = new Credits();
		$page->add_error( 'First' );
		$page->add_error( 'Second' );
		$page->display_errors();
	}

	public function test_backup_page_renders_its_submit_button() {

		$this->expectOutputRegex( '/name="action" value="backup-database".*<button>Create SQL File<\/button>insr_nonce/s' );

		( new BackupDatabase( $this->mock( 'Database\\Exporter' ), $this->mock( 'FileDownloader' ) ) )->render();
	}

	public function test_credits_page_renders() {

		$this->expectOutputRegex( '/Hey nice to have you here!.*https:\/\/github.com\/wp-media\/search-and-replace\//s' );

		( new Credits() )->render();
	}

	public function test_backup_page_save_makes_a_backup_and_offers_it_for_download() {

		$report = [ 'filename' => 'backup.sql', 'changes' => [] ];

		$exporter = $this->mock( 'Database\\Exporter' );
		$exporter->shouldReceive( 'db_backup' )->once()->andReturn( $report );
		$downloader = $this->mock( 'FileDownloader' );
		$downloader->shouldReceive( 'show_modal' )->once()->with( $report );

		$this->assertTrue( ( new BackupDatabase( $exporter, $downloader ) )->save() );
	}

	public function test_replace_domain_renders_the_current_prefix() {

		Functions\when( 'get_site_url' )->justReturn( 'https://example.test' );

		$dbm = $this->mock( 'Database\\Manager' );
		$dbm->shouldReceive( 'get_base_prefix' )->andReturn( 'wp_' );

		$this->expectOutputRegex( '/Current prefix:.*wp_.*Do Replace Domain\/Url/s' );

		( new ReplaceDomain( $dbm, $this->mock( 'Database\\Exporter' ), $this->mock( 'FileDownloader' ) ) )->render();
	}

	public function test_replace_domain_refuses_an_empty_replace_url() {

		Functions\when( 'esc_url_raw' )->justReturn( '' );
		Functions\when( 'esc_attr' )->justReturn( '' );

		$exporter = $this->mock( 'Database\\Exporter' );
		$exporter->shouldReceive( 'db_backup' )->never();

		$page = new ReplaceDomain( $this->mock( 'Database\\Manager' ), $exporter, $this->mock( 'FileDownloader' ) );

		$this->assertFalse( $page->save() );
		$this->expectOutputRegex( '/Replace Field should not be empty\./' );
		$page->display_errors();
	}

	/**
	 * @dataProvider prefix_provider
	 */
	public function test_replace_domain_only_passes_the_new_prefix_when_asked( $post, $expected_prefix ) {

		global $_POST;

		$_POST = $post;

		Functions\when( 'esc_url_raw' )->justReturn( 'https://new.test' );
		Functions\when( 'esc_attr' )->justReturn( 'new_' );

		$report   = [ 'filename' => 'backup.sql' ];
		$exporter = $this->mock( 'Database\\Exporter' );
		$exporter->shouldReceive( 'db_backup' )
			->once()
			->with( 'https://new.test', 'https://new.test', [], true, $expected_prefix )
			->andReturn( $report );
		$downloader = $this->mock( 'FileDownloader' );
		$downloader->shouldReceive( 'show_modal' )->once()->with( $report );

		$page = new ReplaceDomain( $this->mock( 'Database\\Manager' ), $exporter, $downloader );

		$this->assertTrue( $page->save() );
	}

	public function prefix_provider() {

		return [
			'prefix change checked'   => [ [ 'change_db_prefix' => 'on' ], 'new_' ],
			'prefix change unchecked' => [ [], '' ],
		];
	}
}
