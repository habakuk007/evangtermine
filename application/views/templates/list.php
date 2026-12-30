<?php
/**
 * Template of the event lists (et_veranstalter, et_teaser, widget) in the JSON mode.
 *
 * The markup follows the remote HTML of 3.x (ids and `.et_` classes), so a custom stylesheet keeps working in large parts.
 * Variables: $view (array from Evangtermine_Listview::render(): kind, events, per_page, total, page, link_args, ...).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.

$et_teaser = Evangtermine_Listview::KIND_VERANSTALTER !== $view['kind'];
$et_pages  = ( $view['per_page'] > 0 && $view['total'] > $view['per_page'] ) ? (int) ceil( $view['total'] / $view['per_page'] ) : 1;
$et_pager  = '';

// Number of results of et_veranstalter (#231), left out if the calendar did not deliver it. No events: only the message below.
$et_count = '';
if ( ! $et_teaser && (int) $view['total'] > 0 && ! empty( $view['events'] ) ) {
	/* translators: %s: number of events. */
	$et_count = sprintf( _n( '%s event', '%s events', (int) $view['total'], 'evangtermine' ), number_format_i18n( (int) $view['total'] ) );
}
if ( $et_pages > 1 ) {
	$et_pager = Evangtermine_Listview::template(
		'pager',
		array_merge(
			$view,
			array(
				'pages'   => $et_pages,
				'current' => max( 1, min( (int) $view['page'], $et_pages ) ),
			)
		)
	);
}
?>
<div id="et_container"<?php echo empty( $view['compact'] ) ? '' : ' class="et_compact"'; ?>>
<?php echo isset( $view['filter_form'] ) ? $view['filter_form'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the filter form template. ?>
<?php if ( ! empty( $view['limited'] ) ) : ?>
	<p class="et_message et_limited" role="status"><?php esc_html_e( 'Too many requests. Please try again in a minute.', 'evangtermine' ); ?></p>
	<p class="et_message et_all_events"><a href="<?php echo esc_url( Evangtermine_Listview::base_url( $view ) . '#' . Evangtermine_Query::ANCHOR ); ?>"><?php esc_html_e( 'Show all events', 'evangtermine' ); ?></a></p>
<?php elseif ( empty( $view['events'] ) ) : ?>
	<p class="et_message et_empty"<?php echo $et_teaser ? '' : ' role="status"'; ?>><?php esc_html_e( 'No events found.', 'evangtermine' ); ?></p>
	<?php if ( (int) $view['page'] > 1 ) : ?>
		<p class="et_message et_first_page"><a href="<?php echo esc_url( Evangtermine_Listview::page_url( $view, 1 ) ); ?>"><?php esc_html_e( 'Back to the first page', 'evangtermine' ); ?></a></p>
	<?php endif; ?>
<?php else : ?>
	<?php if ( '' !== $et_count ) : ?>
		<p class="et_count" role="status"><?php echo esc_html( $et_count ); ?></p>
	<?php endif; ?>
	<div id="et_content_container">
	<?php
	$et_row   = 0;
	$et_month = '';
	foreach ( $view['events'] as $et_event ) {
		if ( ! $et_teaser ) {
			$et_label = Evangtermine_Listview::month_label( $et_event );
			if ( '' !== $et_label && $et_label !== $et_month ) {
				$et_month = $et_label;
				echo '<div class="monthbar">' . esc_html( $et_label ) . '</div>';
			}
		}
		++$et_row;
		$et_item = Evangtermine_Listview::template(
			'list-item',
			array_merge(
				$view,
				array(
					'event'  => $et_event,
					'parity' => 1 === $et_row % 2 ? 'odd' : 'even',
				)
			)
		);
		echo $et_item; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the item template.
	}
	?>
	</div>
	<?php echo $et_pager; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the pager template. ?>
<?php endif; ?>
<?php echo $et_teaser ? '' : Evangtermine_Feeds::links(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the method. ?>
</div>
