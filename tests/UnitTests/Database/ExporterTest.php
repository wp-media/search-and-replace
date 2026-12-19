<?php

namespace Inpsyde\SearchReplace\Tests\Database;

use Inpsyde\SearchReplace\Database\Exporter;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;
use Brain\Monkey\Functions;

class ExporterTest extends AbstractTestCase {

	private function get_exporter() {

		$wp_error_mock = \Mockery::mock( '\WP_Error' );
		$wp_error_mock->shouldReceive( 'get_error_codes' )->andReturn( [] );

		$dbm_mock = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$dbm_mock->shouldReceive( 'get_base_prefix' )->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_tables' )->andReturn( [] );

		return new Exporter(
			\Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' ),
			$dbm_mock,
			$wp_error_mock
		);
	}

	/**
	 * backup_table() writes to the file db_backup() opens: give it one in memory.
	 */
	private function with_backup_stream( Exporter $exporter ) {

		$fp = new \ReflectionProperty( Exporter::class, 'fp' );
		$fp->setAccessible( true );
		$fp->setValue( $exporter, fopen( 'php://memory', 'wb' ) );

		return $exporter;
	}

	public function test_db_backup_remembers_who_created_the_backup() {

		$dir = sys_get_temp_dir() . '/';

		Functions\when( 'get_temp_dir' )->justReturn( $dir );
		Functions\when( 'esc_attr__' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'get_current_blog_id' )->justReturn( 2 );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\expect( 'set_site_transient' )
			->once()
			->with( 'insr_backup_' . md5( 'test__database_wp_2_5.sql' ), '2:5', 3600 )
			->andReturnUsing(
				function () use ( $dir ) {
					// The owner must be known before anything is written to the file.
					$this->assertFileDoesNotExist( $dir . 'test__database_wp_2_5.sql' );
				}
			);

		@unlink( $dir . 'test__database_wp_2_5.sql' );
		$report = $this->get_exporter()->db_backup();

		$this->assertSame( 'test__database_wp_2_5.sql', $report['filename'] );

		@unlink( $dir . 'test__database_wp_2_5.sql' );
	}

	public function test_db_backup_uses_a_file_per_site_and_user() {

		$dir = sys_get_temp_dir() . '/';

		Functions\when( 'get_temp_dir' )->justReturn( $dir );
		Functions\when( 'esc_attr__' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'set_site_transient' )->justReturn( true );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'is_multisite' )->justReturn( false );

		$main_site = $this->get_exporter()->db_backup()['filename'];

		Functions\when( 'get_current_blog_id' )->justReturn( 2 );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );

		$subsite = $this->get_exporter()->db_backup()['filename'];

		$this->assertNotSame( $main_site, $subsite );

		@unlink( $dir . $main_site );
		@unlink( $dir . $subsite );
	}

	/**
	 * @dataProvider multisite_blog_name_provider
	 *
	 * @param string $blog_name
	 * @param string $expected
	 */
	public function test_db_backup_adds_the_blog_name_on_multisite( $blog_name, $expected ) {

		$dir = sys_get_temp_dir() . '/';

		Functions\when( 'get_temp_dir' )->justReturn( $dir );
		Functions\when( 'esc_attr__' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'set_site_transient' )->justReturn( true );
		Functions\when( 'get_current_blog_id' )->justReturn( 2 );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'get_bloginfo' )->justReturn( $blog_name );
		Functions\when( 'sanitize_key' )->alias(
			function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
			}
		);

		$filename = $this->get_exporter()->db_backup()['filename'];

		$this->assertSame( $expected, $filename );

		@unlink( $dir . $filename );
	}

	public function multisite_blog_name_provider() {

		return [
			'plain name'                     => [ 'Site Two', 'test__database_wp_site-two_2_5.sql' ],
			'special characters'             => [ 'Café & Co.', 'test__database_wp_caf--co_2_5.sql' ],
			'name with no usable characters' => [ '日本', 'test__database_wp_2_5.sql' ],
			'very long name'                 => [ str_repeat( 'a', 50 ), 'test__database_wp_' . str_repeat( 'a', 30 ) . '_2_5.sql' ],
		];
	}

	/**
	 * @dataProvider backup_owner_provider
	 *
	 * @param mixed $stored
	 * @param bool  $expected
	 */
	public function test_is_backup_owner( $stored, $expected ) {

		Functions\when( 'get_temp_dir' )->justReturn( './' );
		Functions\when( 'get_current_blog_id' )->justReturn( 2 );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\expect( 'get_site_transient' )
			->once()
			->with( 'insr_backup_' . md5( 'backup.sql' ) )
			->andReturn( $stored );

		$this->assertSame( $expected, $this->get_exporter()->is_backup_owner( 'backup.sql' ) );
	}

	public function backup_owner_provider() {

		return [
			'same site and user' => [ '2:5', true ],
			'other user'         => [ '2:6', false ],
			'other site'         => [ '1:5', false ],
			'no backup recorded' => [ false, false ],
		];
	}

	/**
	 * @dataProvider backup_record_provider
	 *
	 * @param mixed $stored
	 * @param bool  $expected
	 */
	public function test_has_backup_owner( $stored, $expected ) {

		Functions\when( 'get_temp_dir' )->justReturn( './' );
		Functions\expect( 'get_site_transient' )
			->once()
			->with( 'insr_backup_' . md5( 'backup.sql' ) )
			->andReturn( $stored );

		$this->assertSame( $expected, $this->get_exporter()->has_backup_owner( 'backup.sql' ) );
	}

	public function backup_record_provider() {

		return [
			'recorded for this user'    => [ '2:5', true ],
			'recorded for someone else' => [ '2:6', true ],
			'expired or never recorded' => [ false, false ],
		];
	}

	public function test_search_and_replace() {

		Functions\when( 'get_temp_dir' )->justReturn( './' );
		Functions\when( 'esc_attr__' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'is_serialized' )->alias( [ $this, 'is_serialized' ] );

		$replace_mock  = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$dbm_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$wp_error_mock = \Mockery::mock( '\WP_Error' );

		$dbm_mock->shouldReceive( 'get_base_prefix' )
		         ->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_table_structure' )
		         ->andReturn(
			         [
				         (object) [
					         'Field'   => 'post_title',
					         'Type'    => 'text',
					         'Null'    => 'NO',
					         'Key'     => '',
					         'Default' => '',
					         'Extra'   => '',
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_create_table_statement' )
		         ->andReturn(
			         [
				         0 => 'wp_posts',
				         1 => 'CREATE TABLE `wp_3_posts` (
						  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						  `post_author` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `post_date` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_date_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'publish\',
						  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_modified` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_modified_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_parent` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `menu_order` int(11) NOT NULL DEFAULT \'0\',
						  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'post\',
						  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `comment_count` bigint(20) NOT NULL DEFAULT \'0\',
						  PRIMARY KEY (`ID`),
						  KEY `post_name` (`post_name`(191)),
						  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
						  KEY `post_parent` (`post_parent`),
						  KEY `post_author` (`post_author`)
						) ENGINE=InnoDB AUTO_INCREMENT=1693 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci',
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_columns' )
		         ->andReturn(
			         [
				         0 => 'ID',
				         1 => [
					         0  => "ID",
					         1  => "post_author",
					         2  => "post_date",
					         3  => "post_date_gmt",
					         4  => "post_content",
					         5  => "post_title",
					         6  => "post_excerpt",
					         7  => "post_status",
					         8  => "comment_status",
					         9  => "ping_status",
					         10 => "post_password",
					         11 => "post_name",
					         12 => "to_ping",
					         13 => "pinged",
					         14 => "post_modified",
					         15 => "post_modified_gmt",
					         16 => "post_content_filtered",
					         17 => "post_parent",
					         18 => "guid",
					         19 => "menu_order",
					         20 => "post_type",
					         21 => "post_mime_type",
					         22 => "comment_count",
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_rows' )
		         ->andReturn( 1 );
		$dbm_mock->shouldReceive( 'get_table_content' )
		         ->andReturn(
			         [
				         [
					         "ID"                    => '',
					         "post_author"           => '',
					         "post_date"             => '',
					         "post_date_gmt"         => '',
					         "post_content"          => '',
					         "post_title"            => 'search',
					         "post_excerpt"          => '',
					         "post_status"           => '',
					         "comment_status"        => '',
					         "ping_status"           => '',
					         "post_password"         => '',
					         "post_name"             => '',
					         "to_ping"               => '',
					         "pinged"                => '',
					         "post_modified"         => '',
					         "post_modified_gmt"     => '',
					         "post_content_filtered" => '',
					         "post_parent"           => '',
					         "guid"                  => '',
					         "menu_order"            => '',
					         "post_type"             => '',
					         "post_mime_type"        => '',
					         "comment_count"         => '',
				         ],
			         ]
		         );

		$wp_error_mock->shouldReceive( 'add' )
		              ->zeroOrMoreTimes();

		$instance = $this->with_backup_stream( new Exporter( $replace_mock, $dbm_mock, $wp_error_mock ) );
		$response = $instance->backup_table( 'search', 'replace', 'wp_simple_table' );

		$this->assertSame( 1, $response['change'] );
	}

	public function test_guid_skip() {

		Functions\when( 'get_temp_dir' )->justReturn( './' );
		Functions\when( 'esc_attr__' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'is_serialized' )->alias( [ $this, 'is_serialized' ] );

		$replace_mock  = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$dbm_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$wp_error_mock = \Mockery::mock( '\WP_Error' );

		$dbm_mock->shouldReceive( 'get_base_prefix' )
		         ->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_table_structure' )
		         ->andReturn(
			         [
				         (object) [
					         'Field'   => 'guid',
					         'Type'    => 'varchar(255)',
					         'Null'    => 'NO',
					         'Key'     => '',
					         'Default' => '',
					         'Extra'   => '',
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_create_table_statement' )
		         ->andReturn(
			         [
				         0 => 'wp_posts',
				         1 => 'CREATE TABLE `wp_3_posts` (
						  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						  `post_author` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `post_date` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_date_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'publish\',
						  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_modified` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_modified_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_parent` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `menu_order` int(11) NOT NULL DEFAULT \'0\',
						  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'post\',
						  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `comment_count` bigint(20) NOT NULL DEFAULT \'0\',
						  PRIMARY KEY (`ID`),
						  KEY `post_name` (`post_name`(191)),
						  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
						  KEY `post_parent` (`post_parent`),
						  KEY `post_author` (`post_author`)
						) ENGINE=InnoDB AUTO_INCREMENT=1693 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci',
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_columns' )
		         ->andReturn(
			         [
				         0 => 'ID',
				         1 => [
					         0  => "ID",
					         1  => "post_author",
					         2  => "post_date",
					         3  => "post_date_gmt",
					         4  => "post_content",
					         5  => "post_title",
					         6  => "post_excerpt",
					         7  => "post_status",
					         8  => "comment_status",
					         9  => "ping_status",
					         10 => "post_password",
					         11 => "post_name",
					         12 => "to_ping",
					         13 => "pinged",
					         14 => "post_modified",
					         15 => "post_modified_gmt",
					         16 => "post_content_filtered",
					         17 => "post_parent",
					         18 => "guid",
					         19 => "menu_order",
					         20 => "post_type",
					         21 => "post_mime_type",
					         22 => "comment_count",
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_rows' )
		         ->andReturn( 1 );
		$dbm_mock->shouldReceive( 'get_table_content' )
		         ->andReturn(
			         [
				         [
					         "ID"                    => '',
					         "post_author"           => '',
					         "post_date"             => '',
					         "post_date_gmt"         => '',
					         "post_content"          => '',
					         "post_title"            => '',
					         "post_excerpt"          => '',
					         "post_status"           => '',
					         "comment_status"        => '',
					         "ping_status"           => '',
					         "post_password"         => '',
					         "post_name"             => '',
					         "to_ping"               => '',
					         "pinged"                => '',
					         "post_modified"         => '',
					         "post_modified_gmt"     => '',
					         "post_content_filtered" => '',
					         "post_parent"           => '',
					         "guid"                  => 'http://www.search.com/',
					         "menu_order"            => '',
					         "post_type"             => '',
					         "post_mime_type"        => '',
					         "comment_count"         => '',
				         ],
			         ]
		         );

		$wp_error_mock->shouldReceive( 'add' )
		              ->zeroOrMoreTimes();

		$instance = $this->with_backup_stream( new Exporter( $replace_mock, $dbm_mock, $wp_error_mock ) );
		$response = $instance->backup_table( 'search', 'replace', 'wp_simple_table' );

		$this->assertSame( 0, $response['change'] );
	}

	public function test_new_db_prefix() {

		\Brain\Monkey\Functions\when( 'get_temp_dir' )
			->justReturn( './' );
		\Brain\Monkey\Functions\when( 'esc_attr__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( '__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( 'is_serialized' )
			->alias( [ $this, 'is_serialized' ] );

		$replace_mock  = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$dbm_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$wp_error_mock = \Mockery::mock( '\WP_Error' );

		$dbm_mock->shouldReceive( 'get_base_prefix' )
		         ->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_table_structure' )
		         ->andReturn(
			         [
				         (object) [
					         'Field'   => 'guid',
					         'Type'    => 'varchar(255)',
					         'Null'    => 'NO',
					         'Key'     => '',
					         'Default' => '',
					         'Extra'   => '',
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_create_table_statement' )
		         ->andReturn(
			         [
				         0 => 'wp_posts',
				         1 => 'CREATE TABLE `wp_3_posts` (
						  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						  `post_author` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `post_date` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_date_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'publish\',
						  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_modified` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_modified_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_parent` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `menu_order` int(11) NOT NULL DEFAULT \'0\',
						  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'post\',
						  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `comment_count` bigint(20) NOT NULL DEFAULT \'0\',
						  PRIMARY KEY (`ID`),
						  KEY `post_name` (`post_name`(191)),
						  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
						  KEY `post_parent` (`post_parent`),
						  KEY `post_author` (`post_author`)
						) ENGINE=InnoDB AUTO_INCREMENT=1693 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci',
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_columns' )
		         ->andReturn(
			         [
				         0 => 'ID',
				         1 => [
					         0  => "ID",
					         1  => "post_author",
					         2  => "post_date",
					         3  => "post_date_gmt",
					         4  => "post_content",
					         5  => "post_title",
					         6  => "post_excerpt",
					         7  => "post_status",
					         8  => "comment_status",
					         9  => "ping_status",
					         10 => "post_password",
					         11 => "post_name",
					         12 => "to_ping",
					         13 => "pinged",
					         14 => "post_modified",
					         15 => "post_modified_gmt",
					         16 => "post_content_filtered",
					         17 => "post_parent",
					         18 => "guid",
					         19 => "menu_order",
					         20 => "post_type",
					         21 => "post_mime_type",
					         22 => "comment_count",
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_rows' )
		         ->andReturn( 1 );
		$dbm_mock->shouldReceive( 'get_table_content' )
		         ->andReturn(
			         [
				         [
					         "ID"                    => '',
					         "post_author"           => '',
					         "post_date"             => '',
					         "post_date_gmt"         => '',
					         "post_content"          => '',
					         "post_title"            => '',
					         "post_excerpt"          => '',
					         "post_status"           => '',
					         "comment_status"        => '',
					         "ping_status"           => '',
					         "post_password"         => '',
					         "post_name"             => '',
					         "to_ping"               => '',
					         "pinged"                => '',
					         "post_modified"         => '',
					         "post_modified_gmt"     => '',
					         "post_content_filtered" => '',
					         "post_parent"           => '',
					         "guid"                  => '',
					         "menu_order"            => '',
					         "post_type"             => '',
					         "post_mime_type"        => '',
					         "comment_count"         => '',
				         ],
			         ]
		         );

		$wp_error_mock->shouldReceive( 'add' )
		              ->zeroOrMoreTimes();

		$instance = $this->with_backup_stream( new Exporter( $replace_mock, $dbm_mock, $wp_error_mock ) );
		$response = $instance->backup_table( 'search', 'replace', 'wp_simple_table', 'new_table_prefix_' );

		$this->assertStringContainsString( 'new_table_prefix_', $response['new_table_name'] );
	}

	public function test_csv_data_string_replace() {

		\Brain\Monkey\Functions\when( 'get_temp_dir' )
			->justReturn( './' );
		\Brain\Monkey\Functions\when( 'esc_attr__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( '__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( 'is_serialized' )
			->alias( [ $this, 'is_serialized' ] );

		$replace_mock  = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$dbm_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$wp_error_mock = \Mockery::mock( '\WP_Error' );

		$dbm_mock->shouldReceive( 'get_base_prefix' )
		         ->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_table_structure' )
		         ->andReturn(
			         [
				         (object) [
					         'Field'   => 'guid',
					         'Type'    => 'varchar(255)',
					         'Null'    => 'NO',
					         'Key'     => '',
					         'Default' => '',
					         'Extra'   => '',
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_create_table_statement' )
		         ->andReturn(
			         [
				         0 => 'wp_posts',
				         1 => 'CREATE TABLE `wp_3_posts` (
						  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						  `post_author` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `post_date` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_date_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'publish\',
						  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_modified` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_modified_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_parent` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `menu_order` int(11) NOT NULL DEFAULT \'0\',
						  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'post\',
						  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `comment_count` bigint(20) NOT NULL DEFAULT \'0\',
						  PRIMARY KEY (`ID`),
						  KEY `post_name` (`post_name`(191)),
						  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
						  KEY `post_parent` (`post_parent`),
						  KEY `post_author` (`post_author`)
						) ENGINE=InnoDB AUTO_INCREMENT=1693 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci',
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_columns' )
		         ->andReturn(
			         [
				         0 => 'ID',
				         1 => [
					         0  => "ID",
					         1  => "post_author",
					         2  => "post_date",
					         3  => "post_date_gmt",
					         4  => "post_content",
					         5  => "post_title",
					         6  => "post_excerpt",
					         7  => "post_status",
					         8  => "comment_status",
					         9  => "ping_status",
					         10 => "post_password",
					         11 => "post_name",
					         12 => "to_ping",
					         13 => "pinged",
					         14 => "post_modified",
					         15 => "post_modified_gmt",
					         16 => "post_content_filtered",
					         17 => "post_parent",
					         18 => "guid",
					         19 => "menu_order",
					         20 => "post_type",
					         21 => "post_mime_type",
					         22 => "comment_count",
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_rows' )
		         ->andReturn( 1 );
		$dbm_mock->shouldReceive( 'get_table_content' )
		         ->andReturn(
			         [
				         [
					         "ID"                    => '',
					         "post_author"           => 'search_cv',
					         "post_date"             => '',
					         "post_date_gmt"         => '',
					         "post_content"          => 'search_cv',
					         "post_title"            => '',
					         "post_excerpt"          => '',
					         "post_status"           => 'search_cv',
					         "comment_status"        => '',
					         "ping_status"           => '',
					         "post_password"         => '',
					         "post_name"             => '',
					         "to_ping"               => '',
					         "pinged"                => '',
					         "post_modified"         => '',
					         "post_modified_gmt"     => '',
					         "post_content_filtered" => '',
					         "post_parent"           => '',
					         "guid"                  => '',
					         "menu_order"            => '',
					         "post_type"             => '',
					         "post_mime_type"        => '',
					         "comment_count"         => '',
				         ],
			         ]
		         );

		$wp_error_mock->shouldReceive( 'add' )
		              ->zeroOrMoreTimes();

		$csv_data = 'search_cv,replace_cv';

		$instance = $this->with_backup_stream( new Exporter( $replace_mock, $dbm_mock, $wp_error_mock ) );
		$response = $instance->backup_table( 'search', 'replace', 'wp_simple_table', 'new_table_prefix_', $csv_data );

		$this->assertSame( 3, $response['change'] );
	}

	public function test_csv_data_string_replace_without_searchandreplace_main_strings_should_works_also() {

		\Brain\Monkey\Functions\when( 'get_temp_dir' )
			->justReturn( './' );
		\Brain\Monkey\Functions\when( 'esc_attr__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( '__' )
			->returnArg( 1 );
		\Brain\Monkey\Functions\when( 'is_serialized' )
			->alias( [ $this, 'is_serialized' ] );

		$replace_mock  = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Replace' );
		$dbm_mock      = \Mockery::mock( 'Inpsyde\\SearchReplace\\Database\\Manager' );
		$wp_error_mock = \Mockery::mock( '\WP_Error' );

		$dbm_mock->shouldReceive( 'get_base_prefix' )
		         ->andReturn( 'wp_' );
		$dbm_mock->shouldReceive( 'get_table_structure' )
		         ->andReturn(
			         [
				         (object) [
					         'Field'   => 'guid',
					         'Type'    => 'varchar(255)',
					         'Null'    => 'NO',
					         'Key'     => '',
					         'Default' => '',
					         'Extra'   => '',
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_create_table_statement' )
		         ->andReturn(
			         [
				         0 => 'wp_posts',
				         1 => 'CREATE TABLE `wp_3_posts` (
						  `ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						  `post_author` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `post_date` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_date_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_title` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_excerpt` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'publish\',
						  `comment_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `ping_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'open\',
						  `post_password` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `post_name` varchar(200) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `to_ping` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `pinged` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_modified` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_modified_gmt` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\',
						  `post_content_filtered` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
						  `post_parent` bigint(20) unsigned NOT NULL DEFAULT \'0\',
						  `guid` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `menu_order` int(11) NOT NULL DEFAULT \'0\',
						  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'post\',
						  `post_mime_type` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT \'\',
						  `comment_count` bigint(20) NOT NULL DEFAULT \'0\',
						  PRIMARY KEY (`ID`),
						  KEY `post_name` (`post_name`(191)),
						  KEY `type_status_date` (`post_type`,`post_status`,`post_date`,`ID`),
						  KEY `post_parent` (`post_parent`),
						  KEY `post_author` (`post_author`)
						) ENGINE=InnoDB AUTO_INCREMENT=1693 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci',
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_columns' )
		         ->andReturn(
			         [
				         0 => 'ID',
				         1 => [
					         0  => "ID",
					         1  => "post_author",
					         2  => "post_date",
					         3  => "post_date_gmt",
					         4  => "post_content",
					         5  => "post_title",
					         6  => "post_excerpt",
					         7  => "post_status",
					         8  => "comment_status",
					         9  => "ping_status",
					         10 => "post_password",
					         11 => "post_name",
					         12 => "to_ping",
					         13 => "pinged",
					         14 => "post_modified",
					         15 => "post_modified_gmt",
					         16 => "post_content_filtered",
					         17 => "post_parent",
					         18 => "guid",
					         19 => "menu_order",
					         20 => "post_type",
					         21 => "post_mime_type",
					         22 => "comment_count",
				         ],
			         ]
		         );
		$dbm_mock->shouldReceive( 'get_rows' )
		         ->andReturn( 1 );
		$dbm_mock->shouldReceive( 'get_table_content' )
		         ->andReturn(
			         [
				         [
					         "ID"                    => '',
					         "post_author"           => 'search_cv',
					         "post_date"             => '',
					         "post_date_gmt"         => '',
					         "post_content"          => 'search_cv',
					         "post_title"            => '',
					         "post_excerpt"          => '',
					         "post_status"           => 'search_cv',
					         "comment_status"        => '',
					         "ping_status"           => '',
					         "post_password"         => '',
					         "post_name"             => '',
					         "to_ping"               => '',
					         "pinged"                => '',
					         "post_modified"         => '',
					         "post_modified_gmt"     => '',
					         "post_content_filtered" => '',
					         "post_parent"           => '',
					         "guid"                  => '',
					         "menu_order"            => '',
					         "post_type"             => '',
					         "post_mime_type"        => '',
					         "comment_count"         => '',
				         ],
			         ]
		         );

		$wp_error_mock->shouldReceive( 'add' )
		              ->zeroOrMoreTimes();

		$csv_data = 'search_cv,replace_cv';

		$instance = $this->with_backup_stream( new Exporter( $replace_mock, $dbm_mock, $wp_error_mock ) );
		$response = $instance->backup_table( '', '', 'wp_simple_table', 'new_table_prefix_', $csv_data );

		$this->assertSame( 3, $response['change'] );
	}
}
