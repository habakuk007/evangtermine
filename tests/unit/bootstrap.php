<?php
/**
 * PHPUnit bootstrap for the unit tests (issue #99).
 *
 * No WordPress is loaded. WordPress functions are mocked per test with Brain Monkey; the plugin classes are
 * loaded directly (not through evangtermine.php, which registers hooks).
 *
 * @package evangtermine
 */

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// The plugin files exit when ABSPATH is not defined.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
define( 'ET_VERSION', '0.0.0-test' );
define( 'ET_BUILD', 'abc123' );
define( 'ET_ASSET_VERSION', ET_VERSION );
define( 'ET_BASE_PATH', dirname( __DIR__, 2 ) );

require_once ET_BASE_PATH . '/application/configs/defaults.php';
require_once __DIR__ . '/stubs/class-wp-widget.php';
require_once __DIR__ . '/stubs/class-wp-error.php';
require_once __DIR__ . '/stubs/class-requests.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_query.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_datacache.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_cachestats.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_cachepurge.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_eventmodel.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_datalayer.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_listview.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_scope.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_names.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_series.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_seo.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_seriespage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemap.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_filters.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_mode.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_modenotice.php';
require_once ET_BASE_PATH . '/application/controllers/class.etwidget.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_minicalproxy.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_shortcodeminical.php';
require_once __DIR__ . '/class-et-test-case.php';
require_once __DIR__ . '/class-et-data-test-case.php';
