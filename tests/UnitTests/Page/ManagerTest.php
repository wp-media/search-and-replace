<?php

namespace Inpsyde\SearchReplace\Tests\Page;

use Brain\Monkey\Functions;
use Inpsyde\SearchReplace\Page\Manager;
use Inpsyde\SearchReplace\Tests\AbstractTestCase;

class ManagerTest extends AbstractTestCase {

	protected function setUp(): void {

		parent::setUp();

		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'esc_html__' )->returnArg( 1 );
		Functions\when( 'check_admin_referer' )->justReturn( true );
	}

	private function get_page( $class, $slug ) {

		$page = \Mockery::mock( 'Inpsyde\\SearchReplace\\Page\\' . $class );
		$page->shouldReceive( 'get_slug' )->andReturn( $slug );
		$page->shouldReceive( 'get_page_title' )->andReturn( $class );
		$page->shouldReceive( 'get_menu_title' )->andReturn( $class );

		return $page;
	}

	private function save_page( Manager $manager, $slug ) {

		$method = new \ReflectionMethod( $manager, 'save_page' );
		$method->setAccessible( true );

		return $method->invoke( $manager, $slug );
	}

	public function test_save_page_denies_sql_import_without_network_capability_on_multisite() {

		$page = $this->get_page( 'SqlImport', 'sql-import' );
		$page->shouldReceive( 'save' )->never();

		$manager = new Manager();
		$manager->add_page( $page );

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_network_options' )
			->andReturn( false );
		Functions\expect( 'wp_die' )
			->once()
			->andReturnUsing(
				function () {
					throw new \Exception( 'WP DIE' );
				}
			);

		$this->expectException( \Exception::class );
		$this->expectExceptionMessage( 'WP DIE' );

		$this->save_page( $manager, 'sql-import' );
	}

	public function test_save_page_runs_sql_import_with_network_capability_on_multisite() {

		$page = $this->get_page( 'SqlImport', 'sql-import' );
		$page->shouldReceive( 'save' )->once();

		$manager = new Manager();
		$manager->add_page( $page );

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_network_options' )
			->andReturn( true );

		$this->save_page( $manager, 'sql-import' );
	}

	public function test_save_page_runs_sql_import_with_manage_options_on_single_site() {

		$page = $this->get_page( 'SqlImport', 'sql-import' );
		$page->shouldReceive( 'save' )->once();

		$manager = new Manager();
		$manager->add_page( $page );

		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( true );

		$this->save_page( $manager, 'sql-import' );
	}

	public function test_save_page_denies_users_without_capability_for_other_pages() {

		$page = $this->get_page( 'SearchReplace', 'search-replace' );
		$page->shouldReceive( 'save' )->never();

		$manager = new Manager();
		$manager->add_page( $page );

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\expect( 'current_user_can' )
			->once()
			->with( 'manage_options' )
			->andReturn( false );
		Functions\expect( 'wp_die' )
			->once()
			->andReturnUsing(
				function () {
					throw new \Exception( 'WP DIE' );
				}
			);

		$this->expectException( \Exception::class );
		$this->expectExceptionMessage( 'WP DIE' );

		$this->save_page( $manager, 'search-replace' );
	}

	public function test_register_pages_requires_network_capability_for_sql_import_on_multisite() {

		$manager = new Manager();
		$manager->add_page( $this->get_page( 'SearchReplace', 'search-replace' ) );
		$manager->add_page( $this->get_page( 'SqlImport', 'sql-import' ) );

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\expect( 'add_submenu_page' )
			->once()
			->with( 'tools.php', \Mockery::any(), \Mockery::any(), 'manage_options', 'search-replace', \Mockery::any() );
		Functions\expect( 'add_submenu_page' )
			->once()
			->with( 'tools.php', \Mockery::any(), \Mockery::any(), 'manage_network_options', 'sql-import', \Mockery::any() );

		$manager->register_pages();
	}

	public function test_remove_submenu_pages_keeps_only_the_first_page() {

		$manager = new Manager();
		$manager->add_page( $this->get_page( 'SearchReplace', 'search-replace' ) );
		$manager->add_page( $this->get_page( 'SqlImport', 'sql-import' ) );
		$manager->add_page( $this->get_page( 'Credits', 'credits' ) );

		Functions\expect( 'remove_submenu_page' )->once()->with( 'tools.php', 'sql-import' );
		Functions\expect( 'remove_submenu_page' )->once()->with( 'tools.php', 'credits' );

		$manager->remove_submenu_pages();
	}

	public function test_render_shows_the_tabs_the_user_can_use_and_the_current_page() {

		global $_GET, $_SERVER;

		$_GET    = [ 'page' => 'credits' ];
		$_SERVER = [ 'REQUEST_METHOD' => 'GET' ];

		$search = $this->get_page( 'SearchReplace', 'search-replace' );
		$import = $this->get_page( 'SqlImport', 'sql-import' );
		$credits = $this->get_page( 'Credits', 'credits' );
		$credits->shouldReceive( 'display_errors' )->once();
		$credits->shouldReceive( 'render' )->once()->andReturnUsing(
			function () {
				echo 'CREDITS';
			}
		);

		$manager = new Manager();
		$manager->add_page( $search );
		$manager->add_page( $import );
		$manager->add_page( $credits );

		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'admin_url' )->justReturn( 'tools.php' );
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( 'add_query_arg' )->alias(
			function ( $key, $value, $url ) {
				return "$url?$key=$value";
			}
		);
		Functions\when( 'current_user_can' )->alias(
			function ( $cap ) {
				return 'manage_options' === $cap;
			}
		);

		$this->expectOutputRegex(
			'/<a class="nav-tab " href="tools.php\?page=search-replace">SearchReplace<\/a>'
			. '<a class="nav-tab nav-tab-active" href="tools.php\?page=credits">Credits<\/a><\/h2>'
			. '<div class="tab__content">CREDITS<\/div><\/div>/'
		);

		$manager->render();
	}

	/**
	 * @dataProvider asset_provider
	 */
	public function test_assets_load_only_on_the_plugin_pages( $method, $enqueue, $screen, $expected ) {

		if ( ! defined( 'SEARCH_REPLACE_BASEDIR' ) ) {
			define( 'SEARCH_REPLACE_BASEDIR', 'https://example.test/plugin' );
		}

		$manager = new Manager();
		$manager->add_page( $this->get_page( 'Credits', 'credits' ) );

		Functions\when( 'get_current_screen' )->justReturn( (object) [ 'id' => $screen ] );
		Functions\expect( 'wp_register_script' )->times( $expected );
		Functions\expect( $enqueue )->times( $expected );

		$manager->$method();
	}

	public function asset_provider() {

		return [
			'css on a plugin page'     => [ 'register_css', 'wp_enqueue_style', 'tools_page_credits', 1 ],
			'js on a plugin page'      => [ 'register_js', 'wp_enqueue_script', 'tools_page_credits', 1 ],
			'css on another page'      => [ 'register_css', 'wp_enqueue_style', 'dashboard', 0 ],
			'js on another page'       => [ 'register_js', 'wp_enqueue_script', 'dashboard', 0 ],
		];
	}
}
