<?php
/**
 * Setting "Events with their own page": the scope of the event pages (issue #111).
 *
 * @package evangtermine
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the table of the alternatives, the values that apply and the places outside the scope.
 *
 * @return void
 */
function evangtermine_show_scope() {
	$option  = Evangtermine_Scope::OPTION;
	$rows    = get_option( $option );
	$rows    = is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	$visible = min( Evangtermine_Scope::MAX_ALTERNATIVES, max( 3, count( $rows ) + 1 ) );
	$columns = array(
		'vid'    => __( 'Organizer IDs', 'evangtermine' ),
		'region' => __( 'Deanery IDs', 'evangtermine' ),
		'kk'     => __( 'Church districts (1 to 6)', 'evangtermine' ),
	);

	echo '<table class="widefat striped" id="et_option_scope" style="max-width:50em" aria-describedby="et_option_scope_description"><thead><tr>';
	foreach ( $columns as $label ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	for ( $row = 0; $row < $visible; $row++ ) {
		echo '<tr>';
		foreach ( $columns as $name => $label ) {
			$value = isset( $rows[ $row ][ $name ] ) && is_scalar( $rows[ $row ][ $name ] ) ? (string) $rows[ $row ][ $name ] : '';
			/* translators: 1: column, e.g. "Organizer IDs", 2: number of the row */
			$aria = sprintf( __( '%1$s, row %2$d', 'evangtermine' ), $label, $row + 1 );
			echo '<td><input type="text" style="width:100%" name="' . esc_attr( $option . '[' . $row . '][' . $name . ']' ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $aria ) . '" /></td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';

	evangtermine_show_description( 'et_option_scope', __( 'Only these events get their own page on this site. An event is included if at least one row matches it; the values inside a row restrict each other. Example: organizer 952 in the first row and deanery 407 in the second row include all events of both. Separate several IDs with commas. If the table is empty, the organizer ID and the deanery ID above apply. Events that were entered as internal never get a page. Save to get another empty row (10 rows at most).', 'evangtermine' ) );

	$scope = Evangtermine_Scope::from_options();
	if ( $scope->is_truncated() ) {
		/* translators: %d: highest number of rows */
		echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Only the first %d rows are used.', 'evangtermine' ), Evangtermine_Scope::MAX_ALTERNATIVES ) ) . '</p></div>';
	}
	if ( $scope->is_empty() ) {
		return; // Basepage::show_notices() explains this case on every page of the administration.
	}
	$places = Evangtermine_Places::outside( $scope );
	if ( empty( $places ) ) {
		return;
	}
	echo '<div class="notice notice-warning inline" id="et_scope_outside"><p>' . esc_html__( 'These places show events that are not included above. Their links lead to the calendar of Evangelische Termine instead of a page on this site:', 'evangtermine' ) . '</p><ul class="ul-disc">';
	foreach ( $places as $place ) {
		$source = 'widget' === $place['source'] ? __( 'Widget', 'evangtermine' ) : '[' . $place['source'] . ']';
		echo '<li>';
		if ( '' !== $place['edit_url'] ) {
			echo '<a href="' . esc_url( $place['edit_url'] ) . '">' . esc_html( $place['label'] ) . '</a>';
		} else {
			echo esc_html( $place['label'] );
		}
		echo ' (' . esc_html( $source ) . ')</li>';
	}
	echo '</ul>';
	if ( Evangtermine_Places::is_incomplete() ) {
		/* translators: %d: number of pages */
		echo '<p>' . esc_html( sprintf( __( 'Only the first %d pages with a shortcode were checked.', 'evangtermine' ), Evangtermine_Places::MAX_POSTS ) ) . '</p>';
	}
	echo '</div>';
}

/**
 * Cleans the table: valid IDs only, no empty rows. Values that are not understood are dropped and named.
 *
 * @param mixed $value Value from the form.
 * @return array[]
 */
function evangtermine_sanitize_scope( $value ) {
	if ( ! is_array( $value ) ) {
		$previous = get_option( Evangtermine_Scope::OPTION );
		return is_array( $previous ) ? $previous : array();
	}
	$rows    = array();
	$invalid = array();
	$surplus = false;
	foreach ( $value as $raw ) {
		if ( ! is_array( $raw ) ) {
			continue;
		}
		$clean = Evangtermine_Scope::normalise( $raw );
		foreach ( array( 'vid', 'region', 'kk' ) as $name ) {
			$given = isset( $raw[ $name ] ) && is_scalar( $raw[ $name ] ) ? sanitize_text_field( (string) $raw[ $name ] ) : '';
			$kept  = isset( $clean[ $name ] ) ? explode( ',', $clean[ $name ] ) : array();
			foreach ( array_filter( array_map( 'trim', explode( ',', $given ) ), 'strlen' ) as $entry ) {
				if ( ! in_array( $entry, $kept, true ) && array( 'all' ) !== $kept ) {
					if ( Evangtermine_Scope::is_valid_entry( $name, $entry ) ) {
						$surplus = true;
					} else {
						$invalid[] = $entry;
					}
				}
			}
		}
		if ( ! empty( $clean ) ) {
			$rows[] = $clean;
		}
	}
	if ( ! empty( $invalid ) ) {
		add_settings_error(
			'et_group',
			'et_scope_invalid',
			/* translators: %s: list of the values */
			esc_html( sprintf( __( 'Events with their own page: these values are not valid IDs and were left out: %s', 'evangtermine' ), implode( ', ', array_unique( $invalid ) ) ) ),
			'warning'
		);
	}
	if ( $surplus ) {
		add_settings_error(
			'et_group',
			'et_scope_surplus',
			/* translators: %d: highest number of IDs in a field */
			esc_html( sprintf( __( 'Events with their own page: a field can hold %d IDs, the others were left out. Please use another row for them.', 'evangtermine' ), Evangtermine_Scope::MAX_TOKENS ) ),
			'warning'
		);
	}
	return array_slice( $rows, 0, Evangtermine_Scope::MAX_ALTERNATIVES );
}
