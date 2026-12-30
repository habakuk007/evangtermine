<?php
/**
 * Template of one list entry. The class names are those of the 3.x markup (`.et_content_row`, `.et_link_title`, ...).
 * Variables: $view (list context plus `event` and `parity`; `show` says which of organiser, city and person are printed).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope: the file is included inside a method, so the $et_ variables are not globals.

$et_event  = $view['event'];
$et_teaser = Evangtermine_Listview::KIND_VERANSTALTER !== $view['kind'];
$et_link   = Evangtermine_Listview::event_url( $et_event, $view );
$et_date   = Evangtermine_Listview::date_parts( $et_event );
$et_class  = 'et_content_row ' . $view['parity'] . ( $et_teaser ? ' teaserrow' : '' ) . ( Evangtermine_Listview::is_highlight( $et_event ) ? ' et_highlight' : '' );
$et_desc   = empty( $view['compact'] ) ? $et_event['description_short'] : '';
$et_place  = $et_event['place'];
$et_city   = $view['show']['city'] ? $et_place['city'] : '';
$et_person = $view['show']['person'] ? $et_event['person']['name'] : '';
$et_user   = $view['show']['organiser'] ? $et_event['organiser']['name'] : '';
?>
<div class="<?php echo esc_attr( $et_class ); ?>">
	<div class="et_content_date<?php echo $et_teaser ? ' teaserdate' : ''; ?>">
		<?php if ( '' !== $et_date['text'] ) : ?>
			<span class="et_tag"><?php echo Evangtermine_Listview::time_html( $et_date['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by time_html(). ?></span>
		<?php else : ?>
			<span class="et_tag"><?php echo esc_html( $et_date['day'] ); ?></span>
			<?php if ( '' !== $et_date['time'] ) : ?>
				<br /><span class="et_uhrzeit"><?php echo Evangtermine_Listview::time_html( $et_date['time'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by time_html(). ?></span>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! empty( $et_event['sunday'] ) ) : ?>
			<div class="et_sunday"><?php echo esc_html( $et_event['sunday'] ); ?></div>
		<?php endif; ?>
	</div>
	<div class="et_content_title">
		<?php if ( Evangtermine_Listview::is_highlight( $et_event ) ) : ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Highlight', 'evangtermine' ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $et_link['url'] ) : ?>
			<a href="<?php echo esc_url( $et_link['url'] ); ?>" class="et_link_title"<?php echo $et_link['new_window'] ? ' target="_blank" rel="noopener"' : ''; ?><?php echo '' !== $et_link['event'] ? ' data-et-event="' . esc_attr( $et_link['event'] ) . '"' : ''; ?><?php echo '' !== $et_link['popup'] ? ' data-et-popup="' . esc_url( $et_link['popup'] ) . '"' : ''; ?>><?php echo esc_html( $et_event['title'] ); ?>
			<?php
			if ( $et_link['new_window'] ) :
				?>
				<span class="screen-reader-text et_newwindow"> <?php esc_html_e( '(opens in a new window)', 'evangtermine' ); ?></span><?php endif; ?></a>
		<?php else : ?>
			<span class="et_link_title"><?php echo esc_html( $et_event['title'] ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $et_event['subtitle'] ) : ?>
			<div class="et_content_subtitle"><?php echo esc_html( $et_event['subtitle'] ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $et_desc ) : ?>
			<div class="et_description"><?php echo Evangtermine_Listview::text_to_html( $et_desc ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in text_to_html(). ?></div>
		<?php endif; ?>
		<?php if ( '' !== $et_city || '' !== $et_place['name'] ) : ?>
			<div class="et_placeline">
				<?php if ( '' !== $et_city ) : ?>
					<span class="et_city"><?php echo esc_html( $et_city ); ?><?php echo '' !== $et_place['name'] ? ': ' : ''; ?></span>
				<?php endif; ?>
				<?php if ( '' !== $et_place['name'] ) : ?>
					<span class="et_placename<?php echo $et_teaser ? ' teaserplace' : ''; ?>"><?php echo esc_html( $et_place['name'] ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $et_person ) : ?>
			<div class="et_personname"><?php echo esc_html( $et_person ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $et_user ) : ?>
			<div class="et_content_user"><?php echo esc_html( $et_user ); ?></div>
		<?php endif; ?>
	</div>
</div>
