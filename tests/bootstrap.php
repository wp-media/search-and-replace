<?php # -*- coding: utf-8 -*-
namespace Inpsyde\SearchReplace;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Same as wpdb: PHP 8.1 made mysqli throw, WordPress turns that off and reads errors itself.
mysqli_report( MYSQLI_REPORT_OFF );

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
