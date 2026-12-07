<?php

namespace Inpsyde\SearchReplace\Tests;

use Inpsyde\SearchReplace\FileDownloader;

class FileDownloaderTest extends AbstractTestCase {

	public function test_deliver_backup_file() {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => true,
			'action'              => 'download_file',
			'sql_file'            => 'stub.sql',
			'compressed'          => false,
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )
			->justReturn( true );
		\Brain\Monkey\Functions\when( 'sanitize_file_name' )
			->returnArg( 1 );

		$exporter_mock      = \Mockery::spy( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$max_exec_time_mock = \Mockery::mock( 'Inpsyde\\SearchReplace\\Service\\MaxExecutionTime' );

		$exporter_mock->shouldReceive( 'is_backup_owner' )
			->with( 'stub.sql' )
			->andReturn( true );

		$max_exec_time_mock->shouldReceive( 'set' )
			->once();
		$max_exec_time_mock->shouldReceive( 'restore' )
			->once();

		$instance = new FileDownloader( $exporter_mock, $max_exec_time_mock );
		$instance->deliver_backup_file();

		$exporter_mock->shouldHaveReceived( 'deliver_backup' )
			->once();
	}

	public function test_deliver_that_invalid_nonce_die() {

		$this->expectException( \Exception::class );

		global $_POST;

		$_POST = [
			'insr_nonce_download' => true,
			'action'              => 'download_file',
			'sql_file'            => 'stub.sql',
			'compressed'          => false,
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )
			->justReturn( false );

		\Brain\Monkey\Functions\when( 'esc_html__' )
			->returnArg( 1 );

		\Brain\Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'Cheating Uh?' )
			->andReturnUsing(
				function () {
					throw new \Exception('WP DIE');
				}
			);

		$exporter_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$max_exec_time_mock = \Mockery::mock( 'Inpsyde\\SearchReplace\\Service\\MaxExecutionTime' );

		$instance = new FileDownloader( $exporter_mock, $max_exec_time_mock );
		$instance->deliver_backup_file();
	}

	public function test_deliver_backup_file_asks_for_a_new_backup_when_the_record_expired() {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => true,
			'action'              => 'download_file',
			'sql_file'            => 'stub.sql',
			'compressed'          => false,
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )
			->justReturn( true );
		\Brain\Monkey\Functions\when( 'sanitize_file_name' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( 'esc_html__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'Backup expired, create a new one.' )
			->andReturnUsing(
				function () {
					throw new \Exception( 'WP DIE' );
				}
			);

		$exporter_mock = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$exporter_mock->shouldReceive( 'is_backup_owner' )
			->once()
			->with( 'stub.sql' )
			->andReturn( false );
		$exporter_mock->shouldReceive( 'has_backup_owner' )
			->once()
			->with( 'stub.sql' )
			->andReturn( false );
		$exporter_mock->shouldReceive( 'deliver_backup' )
			->never();

		$max_exec_time_mock = $this->get_max_exec_mock();

		$this->expectException( \Exception::class );
		$this->expectExceptionMessage( 'WP DIE' );

		$instance = new FileDownloader( $exporter_mock, $max_exec_time_mock );
		$instance->deliver_backup_file();
	}

	public function test_deliver_backup_file_refuses_files_created_by_someone_else() {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => true,
			'action'              => 'download_file',
			'sql_file'            => 'stub.sql',
			'compressed'          => false,
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )
			->justReturn( true );
		\Brain\Monkey\Functions\when( 'sanitize_file_name' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( 'esc_html__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( 'This backup can\'t be downloaded, please create your own backup to download it.' )
			->andReturnUsing(
				function () {
					throw new \Exception( 'WP DIE' );
				}
			);

		$exporter_mock = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$exporter_mock->shouldReceive( 'is_backup_owner' )
			->once()
			->with( 'stub.sql' )
			->andReturn( false );
		$exporter_mock->shouldReceive( 'has_backup_owner' )
			->once()
			->with( 'stub.sql' )
			->andReturn( true );
		$exporter_mock->shouldReceive( 'deliver_backup' )
			->never();

		$max_exec_time_mock = $this->get_max_exec_mock();

		$this->expectException( \Exception::class );
		$this->expectExceptionMessage( 'WP DIE' );

		$instance = new FileDownloader( $exporter_mock, $max_exec_time_mock );
		$instance->deliver_backup_file();
	}

	private function downloader( $exporter = null ) {

		return new FileDownloader(
			$exporter ?: \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' ),
			$this->get_max_exec_mock()
		);
	}

	public function test_deliver_backup_file_does_nothing_without_a_nonce() {

		global $_POST;

		$_POST = [];

		$this->assertFalse( $this->downloader()->deliver_backup_file() );
	}

	public function test_deliver_backup_file_ignores_other_actions() {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => 'nonce',
			'action'              => 'something_else',
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )->justReturn( true );

		$this->assertFalse( $this->downloader()->deliver_backup_file() );
	}

	/**
	 * @dataProvider refused_file_provider
	 */
	public function test_deliver_backup_file_refuses_bad_file_names( $sql_file, $message ) {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => 'nonce',
			'action'              => 'download_file',
			'sql_file'            => $sql_file,
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )->justReturn( true );
		\Brain\Monkey\Functions\when( 'sanitize_file_name' )->returnArg();
		\Brain\Monkey\Functions\when( 'esc_html__' )->returnArg();
		\Brain\Monkey\Functions\expect( 'wp_die' )
			->once()
			->with( $message )
			->andReturnUsing(
				function () {
					throw new \Exception( 'WP DIE' );
				}
			);

		$exporter = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$exporter->shouldReceive( 'deliver_backup' )->never();

		$this->expectException( \Exception::class );

		$this->downloader( $exporter )->deliver_backup_file();
	}

	public function refused_file_provider() {

		return [
			'no file'       => [ '', 'The file you are looking for doesn\'t exists.' ],
			'path'          => [ '../wp-config.sql', 'Cheating Uh?' ],
			'not sql'       => [ 'wp-config.php', 'Cheating Uh?' ],
		];
	}

	public function test_deliver_backup_file_passes_the_compress_flag() {

		global $_POST;

		$_POST = [
			'insr_nonce_download' => 'nonce',
			'action'              => 'download_file',
			'sql_file'            => 'stub.sql',
			'compress'            => '1',
		];

		\Brain\Monkey\Functions\when( 'wp_verify_nonce' )->justReturn( true );
		\Brain\Monkey\Functions\when( 'sanitize_file_name' )->returnArg();

		$exporter = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Exporter' );
		$exporter->shouldReceive( 'is_backup_owner' )->andReturn( true );
		$exporter->shouldReceive( 'deliver_backup' )->once()->with( 'stub.sql', true );

		$this->assertTrue( $this->downloader( $exporter )->deliver_backup_file() );
	}

	public function test_show_modal_offers_the_file_and_lists_the_changes() {

		global $_POST;

		$_POST = [
			'compress' => 'on',
			'search'   => 'old',
			'replace'  => 'new',
		];

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'wp_nonce_field' )->justReturn( '' );
		\Brain\Monkey\Functions\when( 'wp_kses' )->returnArg();

		$report = [
			'filename'      => 'backup.sql',
			'tables'        => 2,
			'changes_count' => 1,
			'changes'       => [
				[
					'table_name' => 'wp_options',
					'changes'    => [
						[ 'row' => 7, 'column' => 'option_value', 'from' => 'an old value', 'to' => 'an new value' ],
					],
				],
				[ 'table_name' => 'wp_posts', 'changes' => [] ],
			],
		];

		$this->expectOutputRegex(
			'/2 tables were processed\. 1 cell needs to be updated\..*Table:.*wp_options'
			. '.*option_value.*an <span class="search-replace-search-value">old<\/span> value'
			. '.*an <span class ="search-replace-replace-value">new<\/span> value'
			. '.*Your SQL file was created!.*value="backup.sql".*name="compress" value="1"/s'
		);

		$this->downloader()->show_modal( $report );
	}

	public function test_show_modal_without_changes_only_offers_the_file() {

		global $_POST;

		$_POST = [];

		\Brain\Monkey\Functions\stubTranslationFunctions();
		\Brain\Monkey\Functions\stubEscapeFunctions();
		\Brain\Monkey\Functions\when( 'wp_nonce_field' )->justReturn( '' );

		$this->expectOutputRegex( '/\A\s*<div class="updated notice is-dismissible insr_sql_button_wrap">/' );

		$this->downloader()->show_modal( [ 'filename' => 'backup.sql', 'changes' => [] ] );
	}

	/**
	 * @dataProvider trim_provider
	 */
	public function test_trim_search_results( $haystack, $expected ) {

		$this->assertSame( $expected, $this->downloader()->trim_search_results( 'needle', $haystack, [ '[', ']' ] ) );
	}

	public function trim_provider() {

		$pad = str_repeat( 'x', 60 );

		return [
			'short string is kept'        => [ 'a needle here', 'a needle here' ],
			'long string without needle'  => [ str_repeat( 'y', 120 ), '' ],
			'match in the middle'         => [
				$pad . 'needle' . $pad,
				'[' . str_repeat( 'x', 50 ) . 'needle' . str_repeat( 'x', 50 ) . ']',
			],
			'match at start and end'      => [
				'needle' . $pad . $pad . 'needle',
				'needle' . str_repeat( 'x', 50 ) . ']' . '[' . str_repeat( 'x', 50 ) . 'needle',
			],
		];
	}
}
