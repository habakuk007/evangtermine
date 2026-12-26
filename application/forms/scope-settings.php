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
 * Prints the events that have a page, the places outside the scope and the collapsed table.
 *
 * @return void
 */
function evangtermine_show_scope() {
	$scope = Evangtermine_Scope::from_options();
	echo '<div id="et_scope">';
	if ( $scope->is_empty() ) {
		// Basepage::show_notices() explains this case on every page of the administration.
		echo '<p id="et_scope_current">' . esc_html__( 'No event has its own page yet. Please enter the organizer ID or the deanery ID above.', 'evangtermine' ) . '</p>';
	} else {
		/* translators: %s: list such as "Organizer 952; Deanery 407" */
		echo '<p id="et_scope_current">' . esc_html( sprintf( __( 'These events have their own page: %s', 'evangtermine' ), Evangtermine_Upgrade::describe( $scope->alternatives() ) ) ) . '</p>';
	}
	$rows = new Evangtermine_Scope( array_filter( (array) get_option( Evangtermine_Scope::OPTION ), 'is_array' ) );
	evangtermine_show_description(
		'et_scope',
		__( 'A click on such an event opens a page of this website instead of the calendar of Evangelische Termine.', 'evangtermine' ) . ' '
		. ( $rows->is_empty()
			? __( 'Usually you do not have to enter anything here: the organizer ID and the deanery ID above apply.', 'evangtermine' )
			: __( 'The table below applies. If you change the organizer ID or the deanery ID above, please change the table too, or empty it.', 'evangtermine' ) )
	);
	if ( $scope->is_truncated() ) {
		/* translators: %d: highest number of rows */
		echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Only the first %d rows are used.', 'evangtermine' ), Evangtermine_Scope::MAX_ALTERNATIVES ) ) . '</p></div>';
	}
	if ( ! $scope->is_empty() ) {
		evangtermine_show_scope_outside( $scope );
	}
	evangtermine_show_scope_table();
	echo '</div>';
}

/**
 * Prints the table of the alternatives. It is open only if a value of the last input was left out.
 *
 * @return void
 */
function evangtermine_show_scope_table() {
	$option  = Evangtermine_Scope::OPTION;
	$rows    = get_option( $option );
	$rows    = is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	$visible = min( Evangtermine_Scope::MAX_ALTERNATIVES, max( 3, count( $rows ) + 1 ) );
	$columns = array(
		'vid'    => __( 'Organizer IDs', 'evangtermine' ),
		'region' => __( 'Deanery IDs', 'evangtermine' ),
		'kk'     => __( 'Church districts (1 to 6)', 'evangtermine' ),
	);
	$codes   = array_column( get_settings_errors( 'et_group' ), 'code' );
	$open    = array_intersect( array( 'et_scope_invalid', 'et_scope_surplus' ), $codes ) ? ' open' : '';

	echo '<details id="et_scope_details"' . esc_attr( $open ) . '><summary style="cursor:pointer;margin:1em 0">' . esc_html__( 'Choose organizers and deaneries yourself (for experts)', 'evangtermine' ) . '</summary>';
	evangtermine_show_description( 'et_option_scope', __( 'If you fill in this table, it replaces the organizer ID and the deanery ID above. So enter those here too. Each row adds events; the values inside a row restrict each other. Separate several IDs with commas. Internal events never get a page. Save to get another empty row (10 rows at most).', 'evangtermine' ) );
	echo '<table class="widefat striped" id="et_option_scope" style="max-width:50em;margin-top:1em" aria-describedby="et_option_scope_description"><thead><tr>';
	foreach ( $columns as $label ) {
		echo '<th scope="col" style="padding:8px 10px">' . esc_html( $label ) . '</th>';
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
	echo '</tbody></table></details>';
}

/**
 * Prints the places whose events have no page, and the button that includes them.
 *
 * @param Evangtermine_Scope $scope Scope, not empty.
 * @return void
 */
function evangtermine_show_scope_outside( Evangtermine_Scope $scope ) {
	$places = Evangtermine_Places::outside( $scope );
	if ( empty( $places ) ) {
		return;
	}
	$result = Evangtermine_Places::extend( $scope, $places );
	// Nothing to do for the administrator: information only.
	$type = empty( $result['added'] ) ? 'notice-info' : 'notice-warning';
	echo '<div class="notice ' . esc_attr( $type ) . ' inline" id="et_scope_outside"><p>' . esc_html__( 'These places also show other events. Their links lead to the calendar of Evangelische Termine:', 'evangtermine' ) . '</p><ul class="ul-disc">';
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
	if ( ! empty( $result['added'] ) ) {
		/* translators: %s: list such as "Organizer 952; Deanery 407" */
		echo '<p id="et_scope_add_values">' . esc_html( sprintf( __( 'You can give these events their own page too: %s. The existing ones keep theirs.', 'evangtermine' ), Evangtermine_Upgrade::describe( $result['added'] ) ) ) . '</p>';
		// The form is outside the form of the settings: inside, the Enter key in a field would press this button.
		echo '<p id="et_scope_add_note">' . esc_html__( 'Please save other changes on this page first.', 'evangtermine' ) . '</p>';
		echo '<p><button type="submit" class="button" id="et_scope_add" form="et_scope_add_form" aria-describedby="et_scope_add_values et_scope_add_note">' . esc_html__( 'Include these events', 'evangtermine' ) . '</button></p>';
	}
	if ( ! empty( $result['left'] ) ) {
		$names = array_unique( array_column( $result['left'], 'label' ) );
		/* translators: %s: names of pages and widgets */
		echo '<p id="et_scope_left">' . esc_html( sprintf( __( 'Cannot be included: %s. Possible reasons: internal events, the whole calendar, an invalid ID, or a full table.', 'evangtermine' ), implode( ', ', $names ) ) ) . '</p>';
	}
	echo '</div>';
}

/**
 * Prints the form of the button "Include these events".
 *
 * @return void
 */
function evangtermine_show_scope_form() {
	if ( ! Evangtermine_Mode::is_json() ) {
		return;
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="et_scope_add_form">';
	echo '<input type="hidden" name="action" value="evangtermine_scope_add" />';
	wp_nonce_field( 'evangtermine_scope_add', 'evangtermine_scope_add_nonce', false );
	echo '</form>';
}

/**
 * Button "Include these events": adds the events of the places outside the scope to the table.
 *
 * @return void
 */
function evangtermine_handle_scope_add() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'evangtermine_scope_add', 'evangtermine_scope_add_nonce' );
	$url   = admin_url( 'options-general.php?page=options.php' );
	$scope = Evangtermine_Scope::from_options();
	if ( ! $scope->is_empty() ) {
		$result = Evangtermine_Places::extend( $scope, Evangtermine_Places::outside( $scope ) );
		if ( ! empty( $result['added'] ) ) {
			update_option( Evangtermine_Scope::OPTION, $result['scope']->alternatives() );
			$url = add_query_arg( 'et_scope_added', '1', $url );
		}
	}
	wp_safe_redirect( $url );
	exit;
}
add_action( 'admin_post_evangtermine_scope_add', 'evangtermine_handle_scope_add' );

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
