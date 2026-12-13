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
?>
<div id="et_container">
<?php if ( empty( $view['events'] ) ) : ?>
	<p class="et_message et_empty"><?php esc_html_e( 'No events found.', 'evangtermine' ); ?></p>
<?php else : ?>
	<ul class="row" id="panels1">
	<?php
	foreach ( $view['events'] as $et_event ) :
		$et_link  = Evangtermine_Listview::event_url( $et_event, $view );
		$et_date  = Evangtermine_Listview::date_parts( $et_event );
		$et_label = '' !== $et_date['text'] ? $et_date['text'] : trim( $et_date['day'] . substr( $et_event['start_date'], 0, 4 ) . ' ' . $et_date['time'] );
		$et_image = Evangtermine_Imageproxy::getImage( $et_event['image'], 'scaled', $et_event['title'] );
		?>
		<li class="pan1">
			<div class="thumbnail">
				<div class="imagecontainer">
					<?php if ( '' !== $et_label ) : ?>
						<div class="et-datum"><?php echo esc_html( $et_label ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $et_image['url'] ) : ?>
						<img class="img-responsive" src="<?php echo esc_url( $et_image['url'] ); ?>" alt="<?php echo esc_attr( $et_image['alt'] ); ?>" loading="lazy" />
						<?php if ( '' !== $et_image['copyright'] ) : ?>
							<span class="et_caption">&copy; <?php echo esc_html( $et_image['copyright'] ); ?><?php echo '' !== $et_image['license'] ? ', ' . esc_html( $et_image['license'] ) : ''; ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</div>
				<div class="caption">
					<h5><?php echo esc_html( $et_event['title'] ); ?><?php echo '' !== $et_event['subtitle'] ? ' <span class="et_subtitle">' . esc_html( $et_event['subtitle'] ) . '</span>' : ''; ?></h5>
					<?php if ( '' !== $et_event['place']['name'] ) : ?>
						<p><?php echo esc_html( $et_event['place']['name'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $et_link['url'] ) : ?>
						<p><a class="btn btn-sm btn-default detailbutton" href="<?php echo esc_url( $et_link['url'] ); ?>"<?php echo $et_link['new_window'] ? ' target="_blank" rel="noopener"' : ''; ?>><?php esc_html_e( 'Details', 'evangtermine' ); ?><span class="screen-reader-text">: <?php echo esc_html( $et_event['title'] ); ?><?php echo $et_link['new_window'] ? ' ' . esc_html__( '(opens in a new window)', 'evangtermine' ) : ''; ?></span></a></p>
					<?php endif; ?>
				</div>
			</div>
		</li>
	<?php endforeach; ?>
	</ul>
<?php endif; ?>
</div>
