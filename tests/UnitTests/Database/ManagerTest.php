<?php

namespace Inpsyde\SearchReplace\Tests\Database;

use Brain\Monkey\Functions;
use Inpsyde\SearchReplace\Database\Manager;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;

class ManagerTest extends AbstractTestCase {

	private $wpdb;

	protected function setUp(): void {

		parent::setUp();

		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
			define( 'ARRAY_N', 'ARRAY_N' );
		}

		$this->wpdb              = \Mockery::mock( '\wpdb' );
		$this->wpdb->base_prefix = 'wp_';
	}

	public function test_get_tables_lists_every_table_on_a_single_site() {

		Functions\when( 'is_multisite' )->justReturn( false );
		$this->wpdb->shouldReceive( 'get_col' )
			->once()
			->with( "SHOW TABLES LIKE'wp_%'" )
			->andReturn( [ 'wp_posts', 'wp_options' ] );

		$this->assertSame( [ 'wp_posts', 'wp_options' ], ( new Manager( $this->wpdb ) )->get_tables() );
	}

	public function test_get_tables_lists_every_table_on_the_main_site() {

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );
		$this->wpdb->shouldReceive( 'get_col' )
			->once()
			->with( "SHOW TABLES LIKE'wp_%'" )
			->andReturn( [ 'wp_posts', 'wp_2_posts' ] );

		$this->assertSame( [ 'wp_posts', 'wp_2_posts' ], ( new Manager( $this->wpdb ) )->get_tables() );
	}

	public function test_get_tables_only_lists_the_current_site_tables_on_a_subsite() {

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( false );
		Functions\when( 'get_current_blog_id' )->justReturn( 2 );
		Functions\when( 'absint' )->alias( 'intval' );
		$this->wpdb->shouldReceive( 'get_col' )
			->once()
			->with( "SHOW TABLES LIKE 'wp_2\_%'" )
			->andReturn( [ 'wp_2_posts' ] );

		$this->assertSame( [ 'wp_2_posts' ], ( new Manager( $this->wpdb ) )->get_tables() );
	}

	public function test_get_sizes_returns_the_size_of_each_table_in_kb() {

		Functions\when( '__' )->returnArg();
		$this->wpdb->shouldReceive( 'get_results' )
			->once()
			->with( 'SHOW TABLE STATUS', ARRAY_A )
			->andReturn(
				[
					[ 'Name' => 'wp_posts', 'Data_length' => 2048 ],
					[ 'Name' => 'wp_options', 'Data_length' => 1536 ],
				]
			);

		$this->assertSame(
			[ 'wp_posts' => '(2 KB)', 'wp_options' => '(1.5 KB)' ],
			( new Manager( $this->wpdb ) )->get_sizes()
		);
	}

	public function test_get_sizes_is_empty_without_tables() {

		$this->wpdb->shouldReceive( 'get_results' )->once()->andReturn( null );

		$this->assertSame( [], ( new Manager( $this->wpdb ) )->get_sizes() );
	}

	public function test_get_rows_counts_the_table_rows() {

		Functions\when( 'esc_sql' )->returnArg();
		$this->wpdb->shouldReceive( 'get_var' )
			->once()
			->with( 'SELECT COUNT(*) FROM wp_posts' )
			->andReturn( '42' );

		$this->assertSame( '42', ( new Manager( $this->wpdb ) )->get_rows( 'wp_posts' ) );
	}

	public function test_get_columns_returns_the_primary_key_and_every_column() {

		$this->wpdb->shouldReceive( 'get_results' )
			->once()
			->with( 'DESCRIBE wp_posts' )
			->andReturn(
				[
					(object) [ 'Field' => 'ID', 'Key' => 'PRI' ],
					(object) [ 'Field' => 'post_title', 'Key' => '' ],
				]
			);

		$this->assertSame(
			[ 'ID', [ 'ID', 'post_title' ] ],
			( new Manager( $this->wpdb ) )->get_columns( 'wp_posts' )
		);
	}

	public function test_get_columns_without_a_result() {

		$this->wpdb->shouldReceive( 'get_results' )->once()->andReturn( null );

		$this->assertSame( [ null, [] ], ( new Manager( $this->wpdb ) )->get_columns( 'wp_posts' ) );
	}

	public function test_update_joins_the_set_and_where_clauses() {

		$this->wpdb->shouldReceive( 'query' )
			->once()
			->with( "UPDATE wp_posts SET a = '1', b = '2' WHERE ID = 3 AND x = 4" )
			->andReturn( 1 );

		$this->assertSame(
			1,
			( new Manager( $this->wpdb ) )->update( 'wp_posts', [ "a = '1'", "b = '2'" ], [ 'ID = 3', '', 'x = 4' ] )
		);
	}

	public function test_read_queries_are_passed_to_wpdb() {

		$this->wpdb->shouldReceive( 'get_results' )
			->once()
			->with( 'SELECT * FROM wp_posts LIMIT 0, 10', ARRAY_A )
			->andReturn( [ 'rows' ] );
		$this->wpdb->shouldReceive( 'get_results' )
			->once()
			->with( 'DESCRIBE wp_options' )
			->andReturn( [ 'structure' ] );
		$this->wpdb->shouldReceive( 'get_results' )
			->once()
			->with( 'SHOW CREATE TABLE wp_users', ARRAY_N )
			->andReturn( [ 'create' ] );
		$this->wpdb->shouldReceive( 'flush' )->once();

		$manager = new Manager( $this->wpdb );

		$this->assertSame( [ 'rows' ], $manager->get_table_content( 'wp_posts', 0, 10 ) );
		$this->assertSame( [ 'structure' ], $manager->get_table_structure( 'wp_options' ) );
		$this->assertSame( [ 'create' ], $manager->get_create_table_statement( 'wp_users' ) );
		$this->assertSame( 'wp_', $manager->get_base_prefix() );
		$manager->flush();
	}
}
