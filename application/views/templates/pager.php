<?php
/**
 * Template of the pager of et_veranstalter (numbered pages). The markup is that of 3.x (`.simple-pagination`).
 * Variables: $view (list context plus `pages` and `current`).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.
?>
<nav class="et_pager_container" aria-label="<?php esc_attr_e( 'Pages', 'evangtermine' ); ?>">
	<div class="light-theme simple-pagination">
		<?php
		$et_gap = false;
		for ( $et_page = 1; $et_page <= $view['pages']; $et_page++ ) {
			// First and last page and two pages around the current one; the rest is shortened to an ellipsis.
			if ( 1 !== $et_page && $view['pages'] !== $et_page && abs( $et_page - $view['current'] ) > 2 ) {
				if ( ! $et_gap ) {
					echo '<span class="et_ellipsis">&hellip;</span>&nbsp;&nbsp;';
					$et_gap = true;
				}
				continue;
			}
			$et_gap = false;
			if ( $et_page === $view['current'] ) {
				echo '<b><span class="current" aria-current="page">' . esc_html( (string) $et_page ) . '</span></b>&nbsp;&nbsp;';
			} else {
				echo '<a href="' . esc_url( Evangtermine_Listview::page_url( $view, $et_page ) ) . '">' . esc_html( (string) $et_page ) . '</a>&nbsp;&nbsp;';
			}
		}
		?>
	</div>
</nav>
