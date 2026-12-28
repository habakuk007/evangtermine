<?php
/**
 * The tiles (list items) of et_panels: shared by the panels template and the REST route of "load more" (#206).
 * Variables: $view (list context from Evangtermine_Listview::panels_context()).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.
foreach ( $view['events'] as $et_event ) :
	$et_link  = Evangtermine_Listview::event_url( $et_event, $view );
	$et_date  = Evangtermine_Listview::date_parts( $et_event );
	$et_label = '' !== $et_date['text'] ? $et_date['text'] : trim( $et_date['day'] . substr( $et_event['start_date'], 0, 4 ) . ' ' . $et_date['time'] );
	$et_image = Evangtermine_Imageproxy::getImage( $et_event['image'], 'scaled', $et_event['title'] );
	// The credits are on the event page and in the popup, one click away (#312).
	// An event without an image: the image of the place, then a placeholder (#311). An image that is not stored yet gets the placeholder until then.
	if ( '' === $et_image['url'] && '' === $et_event['image']['url'] ) {
		$et_image = Evangtermine_Imageproxy::getImage( $et_event['place']['image'], 'scaled', $et_event['place']['name'] );
	}
	?>
	<li class="pan1<?php echo Evangtermine_Listview::is_highlight( $et_event ) ? ' et_tile_highlight' : ''; ?>">
		<div class="thumbnail">
			<div class="imagecontainer">
				<?php if ( '' !== $et_image['url'] ) : ?>
					<img class="img-responsive" src="<?php echo esc_url( $et_image['url'] ); ?>" alt="<?php echo esc_attr( $et_image['alt'] ); ?>" loading="lazy" />
				<?php else : ?>
					<div class="et_placeholder" aria-hidden="true"></div>
				<?php endif; ?>
			</div>
			<div class="caption">
				<?php if ( '' !== $et_label ) : ?>
					<div class="et-datum"><span><?php echo Evangtermine_Listview::time_html( $et_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by time_html(). ?></span></div>
				<?php endif; ?>
				<?php if ( ! empty( $et_event['sunday'] ) ) : ?>
					<div class="et_sunday"><?php echo esc_html( $et_event['sunday'] ); ?></div>
				<?php endif; ?>
				<?php if ( Evangtermine_Listview::is_highlight( $et_event ) ) : ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Highlight', 'evangtermine' ); ?></span>
				<?php endif; ?>
				<?php // The h5 is the markup of 3.x, own CSS may use it; the level keeps the outline of the page without gaps. ?>
				<h5 aria-level="2"><?php echo esc_html( $et_event['title'] ); ?></h5>
				<?php if ( '' !== $et_event['subtitle'] ) : ?>
					<div class="et_subtitle"><?php echo esc_html( $et_event['subtitle'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $et_event['place']['name'] ) : ?>
					<p><?php echo esc_html( $et_event['place']['name'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $et_link['url'] ) : ?>
					<?php // The stylesheet stretches this one link over the whole tile (#253). ?>
					<p class="et_details"><a class="btn btn-sm btn-default detailbutton" href="<?php echo esc_url( $et_link['url'] ); ?>"<?php echo $et_link['new_window'] ? ' target="_blank" rel="noopener"' : ''; ?><?php echo '' !== $et_link['event'] ? ' data-et-event="' . esc_attr( $et_link['event'] ) . '"' : ''; ?><?php echo '' !== $et_link['popup'] ? ' data-et-popup="' . esc_url( $et_link['popup'] ) . '"' : ''; ?>><?php esc_html_e( 'Details', 'evangtermine' ); ?><span class="screen-reader-text">: <?php echo esc_html( $et_event['title'] ); ?><?php echo $et_link['new_window'] ? '<span class="et_newwindow"> ' . esc_html__( '(opens in a new window)', 'evangtermine' ) . '</span>' : ''; ?></span></a></p>
				<?php endif; ?>
			</div>
		</div>
	</li>
<?php endforeach; ?>
