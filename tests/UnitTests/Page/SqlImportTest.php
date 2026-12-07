<?php

namespace Inpsyde\SearchReplace\Tests\Page;

use Brain\Monkey\Functions;
use Inpsyde\SearchReplace\Page\SqlImport;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;

class SqlImportTest extends AbstractTestCase {

	private $file;

	protected function setUp(): void {

		parent::setUp();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();

		$this->file = tempnam( sys_get_temp_dir(), 'insr' );
	}

	protected function tearDown(): void {

		unlink( $this->file );
		parent::tearDown();
	}

	private function upload( $name, $error = 0 ) {

		global $_FILES;

		$_FILES = [
			'file_to_upload' => [
				'name'     => $name,
				'tmp_name' => $this->file,
				'error'    => $error,
			],
		];
	}

	private function importer( $sql, $result ) {

		$importer = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' );
		$importer->shouldReceive( 'import_sql' )->once()->with( $sql )->andReturn( $result );

		return $importer;
	}

	public function test_page_has_a_title_and_a_fixed_slug() {

		$page = new SqlImport( \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' ) );

		$this->assertSame( [ 'SQL Import', 'sql-import' ], [ $page->get_page_title(), $page->get_slug() ] );
	}

	public function test_imports_a_sql_file() {

		file_put_contents( $this->file, 'SELECT 1;' );
		$this->upload( 'backup.sql' );

		$this->expectOutputRegex( '/successfully imported\. 3 SQL queries were performed\./' );

		( new SqlImport( $this->importer( 'SELECT 1;', 3 ) ) )->save();
	}

	public function test_imports_a_gzipped_sql_file() {

		file_put_contents( $this->file, gzencode( 'SELECT 2;' ) );
		$this->upload( 'backup.sql.gz' );

		$this->expectOutputRegex( '/1 SQL queries were performed\./' );

		( new SqlImport( $this->importer( 'SELECT 2;', 1 ) ) )->save();
	}

	public function test_reports_a_file_that_is_not_sql() {

		file_put_contents( $this->file, 'not sql' );
		$this->upload( 'backup.sql' );

		$page = new SqlImport( $this->importer( 'not sql', -1 ) );
		$page->save();

		$this->expectOutputRegex( '/does not seem to be a valid SQL file/' );
		$page->display_errors();
	}

	public function test_refuses_other_extensions() {

		$this->upload( 'backup.txt' );

		$importer = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' );
		$importer->shouldReceive( 'import_sql' )->never();

		$page = new SqlImport( $importer );
		$page->save();

		$this->expectOutputRegex( '/The file has neither .*gz.* nor .*sql.* Extension\. Import not possible\./' );
		$page->display_errors();
	}

	public function test_reports_the_upload_error() {

		$this->upload( 'backup.sql', 4 );

		$page = new SqlImport( \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' ) );
		$page->save();

		$this->expectOutputRegex( '/Upload Error: No file was uploaded\./' );
		$page->display_errors();
	}

	public function test_max_upload_size_is_the_smaller_php_limit_in_kb() {

		$page   = new SqlImport( \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' ) );
		$parse  = new \ReflectionMethod( $page, 'parse_size' );
		$parse->setAccessible( true );

		$this->assertSame( 2097152.0, $parse->invoke( $page, '2M' ) );
		$this->assertSame( 1024.0, $parse->invoke( $page, '1k' ) );
		$this->assertSame( 512.0, $parse->invoke( $page, '512' ) );

		$expected = min( $parse->invoke( $page, ini_get( 'post_max_size' ) ), $parse->invoke( $page, ini_get( 'upload_max_filesize' ) ) );
		$this->assertSame( $expected / 1024, $page->file_upload_max_size() );
	}

	public function test_render_shows_the_upload_form() {

		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'submit_button' )->justReturn( '' );
		if ( ! defined( 'SEARCH_REPLACE_BASEDIR' ) ) {
			define( 'SEARCH_REPLACE_BASEDIR', 'https://example.test/plugin' );
		}

		$this->expectOutputRegex( '/name="file_to_upload".*Maximum file size:.*KB.*value="sql-import"/s' );

		( new SqlImport( \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Importer' ) ) )->render();
	}
}
