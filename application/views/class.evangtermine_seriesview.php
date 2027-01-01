<?php
/**
 * Page of an event series (issue #321): the shared content once, then all dates.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a series with the sections of the event template (Evangtermine_Eventdetail) and a list of dates. Everything works
 * without JavaScript, so it is the same on AMP pages.
 */
class Evangtermine_Seriesview {

	/**
	 * Sections of the event that are the same for all dates. The place is not one of them: it stands at each date.
	 */
	const SHARED = array( 'internal', 'image', 'description', 'programme', 'link', 'facts', 'details', 'contact', 'organiser', 'meta', 'back' );

	/**
	 * Renders the page.
	 *
	 * @param array $series Series, see Evangtermine_Series.
	 * @param array $event  Normalised event with the shared content.
	 * @param array $args   Arguments of Evangtermine_Eventdetail::render().
	 * @return string HTML, safe to print as it is.
	 */
	public static function render( array $series, array $event, array $args = array() ) {
		$args     = Evangtermine_Eventdetail::arguments( array_merge( $args, array( 'series' => $series ) ) );
		$sections = Evangtermine_Eventdetail::sections( $event, $args, self::SHARED );

		$sections['when']   = self::next( $series );
		$sections['past']   = self::note( $series, (string) $args['calendar_url'] );
		$sections['series'] = self::dates( $series );
		return Evangtermine_Eventdetail::article( $sections, $event, $args );
	}

	/**
	 * The next date with its place, and with its title if that differs ("entfällt: …").
	 *
	 * @param array $series Series.
	 * @return string
	 */
	private static function next( array $series ) {
		if ( empty( $series['coming'] ) ) {
			return '';
		}
		$date  = $series['coming'][0];
		$place = Evangtermine_Eventdetail::place_text( $date );
		return '<p class="et_series_next"><span class="et_label">' . esc_html__( 'Next date:', 'evangtermine' ) . '</span> ' . self::time( $date ) . esc_html( Evangtermine_Eventdetail::differing_title( $date, $series['title'] ) ) . ( '' === $place ? '' : ' · ' . esc_html( $place ) ) . '</p>';
	}

	/**
	 * Note for a series without a coming date.
	 *
	 * @param array  $series       Series.
	 * @param string $calendar_url Page with all events.
	 * @return string
	 */
	private static function note( array $series, $calendar_url ) {
		if ( ! empty( $series['coming'] ) ) {
			return '';
		}
		return '<p class="et_event_past" role="note">' . esc_html__( 'There are currently no upcoming dates in this series.', 'evangtermine' )
			. ( '' !== $calendar_url ? ' <a href="' . esc_url( $calendar_url ) . '">' . esc_html__( 'Show the upcoming events', 'evangtermine' ) . '</a>' : '' ) . '</p>';
	}

	/**
	 * Lists of the coming dates and, collapsed, of the past ones.
	 *
	 * @param array $series Series.
	 * @return string
	 */
	private static function dates( array $series ) {
		$html = '';
		if ( ! empty( $series['coming'] ) ) {
			$id    = 'et_series_h_' . preg_replace( '/[^0-9]/', '', $series['event_id'] );
			$html .= '<section class="et_series" aria-labelledby="' . esc_attr( $id ) . '"><h2 class="et_event_heading" id="' . esc_attr( $id ) . '">' . esc_html__( 'Upcoming dates', 'evangtermine' ) . '</h2>' . self::items( $series['coming'], $series['title'] ) . '</section>';
		}
		if ( ! empty( $series['past'] ) ) {
			/* translators: %s: number of dates */
			$html .= '<details class="et_series_past"><summary>' . esc_html( sprintf( __( 'Dates of the last 12 months (%s)', 'evangtermine' ), number_format_i18n( count( $series['past'] ) ) ) ) . '</summary>' . self::items( array_reverse( $series['past'] ), $series['title'] ) . '</details>';
		}
		return $html;
	}

	/**
	 * A list of dates.
	 *
	 * @param array[] $dates Dates.
	 * @param string  $title Title of the series.
	 * @return string
	 */
	private static function items( array $dates, $title ) {
		$html = '';
		foreach ( $dates as $date ) {
			$url = Evangtermine_Eventpage::url_for( $date );
			if ( '' === $url ) {
				continue;
			}
			// As the organizer entered it, for example "entfällt: …": nothing else says so (D27).
			$name  = $date['title'] === $title ? '' : ' <span class="et_series_title">' . esc_html( $date['title'] ) . '</span>';
			$more  = array_filter( array( $date['subtitle'], $date['sunday'], Evangtermine_Eventdetail::place_text( $date ) ), 'strlen' );
			$html .= '<li><a href="' . esc_url( $url ) . '">' . self::time( $date ) . $name . '</a>'
				. ( empty( $more ) ? '' : ' <span class="et_series_more">' . esc_html( implode( ' · ', $more ) ) . '</span>' ) . '</li>';
		}
		// Some browsers do not announce a list without bullets as a list.
		return '<ul class="et_series_dates" role="list">' . $html . '</ul>';
	}

	/**
	 * Date and time.
	 *
	 * @param array $date Date.
	 * @return string HTML.
	 */
	private static function time( array $date ) {
		return '<time datetime="' . esc_attr( $date['start_rfc'] ) . '">' . Evangtermine_Listview::time_html( Evangtermine_Eventdetail::date_text( $date ) ) . '</time>';
	}
}
