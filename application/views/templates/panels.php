<?php
/**
 * Template of et_panels (tiles with image, date, title and place) in the JSON mode.
 *
 * The markup follows the remote panel module of 3.x (`#panels1`, `.thumbnail`, `.imagecontainer`, `.et-datum`, `.caption`,
 * `.detailbutton`), without Bootstrap, without scripts and without a request of the browser to another host: images come
 * from the image proxy. Each tile is a real link to the event (the target of 3.x, see Evangtermine_Listview::event_url()).
 * Variables: $view (list context from Evangtermine_Listview::render()).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.
?>
<div id="et_container">
<?php if ( empty( $view['events'] ) ) : ?>
	<p class="et_message et_empty"><?php esc_html_e( 'No events found.', 'evangtermine' ); ?></p>
<?php else : ?>
	<ul class="row" id="panels1">
	<?php echo Evangtermine_Listview::template( 'panels-tiles', $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template. ?>
	</ul>
	<?php
	$et_page = isset( $view['page'] ) ? (int) $view['page'] : 1;
	if ( ! empty( $view['has_next'] ) || $et_page > 1 ) :
		?>
		<nav class="et_loadmore" aria-label="<?php esc_attr_e( 'More events', 'evangtermine' ); ?>">
			<?php if ( $et_page > 1 ) : ?>
				<a class="btn btn-sm btn-default et_loadprev" href="<?php echo esc_url( Evangtermine_Listview::page_url( $view, $et_page - 1 ) ); ?>"><?php esc_html_e( 'Previous events', 'evangtermine' ); ?></a>
			<?php endif; ?>
			<?php if ( ! empty( $view['has_next'] ) ) : ?>
				<?php // Without JavaScript this is a link to the next page (`et_page`); the script of the plugin loads the tiles from the own site instead. ?>
				<a class="btn btn-sm btn-default et_loadbutton" href="<?php echo esc_url( Evangtermine_Listview::page_url( $view, $et_page + 1 ) ); ?>" data-et-url="<?php echo esc_url( $view['more']['url'] ); ?>" data-et-page="<?php echo esc_attr( (string) $view['more']['page'] ); ?>"><?php esc_html_e( 'Load more events', 'evangtermine' ); ?></a>
			<?php endif; ?>
		</nav>
		<p class="screen-reader-text et_loadstatus" role="status" aria-live="polite"></p>
	<?php endif; ?>
<?php endif; ?>
<?php echo Evangtermine_Feeds::links(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the method. ?>
</div>
