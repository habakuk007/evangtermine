<?php
/**
 * Layout of the settings page (issue #342): status, required, optional and expert settings.
 *
 * @package evangtermine
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pages of the Settings API: one for each box, so that the boxes can stand anywhere in the form.
 */
const EVANGTERMINE_PAGE_REQUIRED = 'et_menu_slug';
const EVANGTERMINE_PAGE_DISPLAY  = 'et_menu_display';
const EVANGTERMINE_PAGE_EXPERT   = 'et_menu_expert';

/**
 * Loads the stylesheet and the script on the settings page only.
 *
 * @param string $hook Name of the administration page.
 * @return void
 */
function evangtermine_settings_assets( $hook ) {
	if ( 'settings_page_options' !== $hook ) {
		return;
	}
	$base = plugins_url( 'assets/', ET_BASE_PATH . '/evangtermine.php' );
	wp_enqueue_style( 'evangtermine-settings', $base . 'styles/et_settings.css', array(), ET_ASSET_VERSION );
	wp_enqueue_script( 'evangtermine-settings', $base . 'scripts/et_settings.js', array(), ET_ASSET_VERSION, true );
	wp_localize_script(
		'evangtermine-settings',
		'etSettingsL10n',
		array(
			'copy'   => __( 'Copy', 'evangtermine' ),
			'copied' => __( 'Copied', 'evangtermine' ),
			/* translators: %s: shortcode, e.g. [et_panels] */
			'label'  => __( 'Copy %s', 'evangtermine' ),
			'failed' => __( 'Copying is not possible here. Please select the text and copy it yourself.', 'evangtermine' ),
			'names'  => evangtermine_names_missing() ? admin_url( 'admin-ajax.php?action=evangtermine_names&_ajax_nonce=' . wp_create_nonce( 'evangtermine_names' ) ) : '',
		)
	);
}
add_action( 'admin_enqueue_scripts', 'evangtermine_settings_assets' );

/**
 * Whether the name of an organizer or a deanery is not stored yet. The page itself never asks the calendar.
 *
 * @return bool
 */
function evangtermine_names_missing() {
	foreach ( array( 'vid', 'region' ) as $option ) {
		if ( in_array( null, Evangtermine_Names::known( $option, (string) get_option( $option ) ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Answers the script of the settings page: asks the calendar for the missing names (issue #341).
 *
 * @return void
 */
function evangtermine_ajax_names() {
	check_ajax_referer( 'evangtermine_names' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( null, 403 );
	}
	$answer = array();
	foreach ( array( 'vid', 'region' ) as $option ) {
		Evangtermine_Names::load( $option, (string) get_option( $option ) );
		$answer[ 'et_option_' . $option . '_names' ] = evangtermine_name_lines( $option );
	}
	$status                   = evangtermine_settings_status( get_option( 'vid' ), get_option( 'region' ) );
	$answer['et_status_text'] = array( $status['text'] );
	wp_send_json_success( $answer );
}
add_action( 'wp_ajax_evangtermine_names', 'evangtermine_ajax_names' );

/**
 * What the status line says: whether events can be shown, and what is missing.
 *
 * @param string $vid    Organizer ID(s).
 * @param string $region Deanery ID(s).
 * @return array{type:string,text:string} Type `success` or `warning`.
 */
function evangtermine_settings_status( $vid, $region ) {
	$vid    = trim( (string) $vid );
	$region = trim( (string) $region );
	if ( '' === $vid ) {
		return array(
			'type' => 'warning',
			'text' => '' === $region
				? __( 'Something is missing: please enter your organizer ID. Without it no events are shown.', 'evangtermine' )
				: __( 'Something is missing: please enter the word all as organizer ID. Then the events of the whole deanery are shown.', 'evangtermine' ),
		);
	}
	foreach ( array(
		'vid'    => $vid,
		'region' => $region,
	) as $name => $value ) {
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) as $entry ) {
			if ( 'all' !== strtolower( $entry ) && ! Evangtermine_Scope::is_valid_entry( $name, $entry ) ) {
				return array(
					'type' => 'warning',
					/* translators: %s: the wrong value */
					'text' => sprintf( __( 'Please check the organizer ID and the deanery ID: “%s” is not a valid number.', 'evangtermine' ), $entry ),
				);
			}
		}
	}
	if ( Evangtermine_Eventpage::is_enabled( true ) && 'ok' !== Evangtermine_Basepage::state() ) {
		return array(
			'type' => 'warning',
			'text' => __( 'The events do not have their own pages at the moment: please choose a published page in the setting “Event page” in the part for experts.', 'evangtermine' ),
		);
	}
	$scope = new Evangtermine_Scope(
		array(
			'vid'    => $vid,
			'region' => $region,
		)
	);
	$names = Evangtermine_Upgrade::describe(
		$scope->alternatives(),
		array(
			'vid'    => Evangtermine_Names::known( 'vid', $vid ),
			'region' => Evangtermine_Names::known( 'region', $region ),
		)
	);
	return array(
		'type' => 'success',
		'text' => '' === $names
			? __( 'The required settings are filled in.', 'evangtermine' )
			/* translators: %s: list such as "Organizer 952" */
			: sprintf( __( 'Everything is set up. Your website shows the events of: %s', 'evangtermine' ), $names ),
	);
}

/**
 * Prints the status line.
 *
 * @return void
 */
function evangtermine_show_status() {
	$status = evangtermine_settings_status( get_option( 'vid' ), get_option( 'region' ) );
	echo '<div class="notice notice-' . esc_attr( $status['type'] ) . ' inline" id="et_status"><p><span id="et_status_text">' . esc_html( $status['text'] ) . '</span>';
	if ( 'success' === $status['type'] ) {
		$url = Evangtermine_Basepage::calendar_link();
		if ( '' === $url ) {
			echo ' <a href="#et_box_shortcodes">' . esc_html__( 'Next step: add the events to a page', 'evangtermine' ) . '</a>';
		} else {
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'View the page with the events', 'evangtermine' ) . '</a>';
		}
	}
	echo '</p>';
	if ( 'success' === $status['type'] && Evangtermine_Eventpage::is_enabled( true ) && evangtermine_has_events_outside() ) {
		echo '<p>' . esc_html__( 'Some pages also show events that do not have their own page on this website.', 'evangtermine' ) . ' <a href="#et_scope">' . esc_html__( 'Check this', 'evangtermine' ) . '</a></p>';
	}
	echo '</div>';
}

/**
 * Places that show events outside the scope. The page asks twice, the search through the posts runs once.
 *
 * @param Evangtermine_Scope $scope Scope in effect.
 * @return array[]
 */
function evangtermine_places_outside( Evangtermine_Scope $scope ) {
	static $places = array();
	$key           = $scope->key();
	if ( ! isset( $places[ $key ] ) ) {
		$places[ $key ] = Evangtermine_Places::outside( $scope );
	}
	return $places[ $key ];
}

/**
 * Whether the button "Include these events" is offered.
 *
 * @return bool
 */
function evangtermine_has_events_outside() {
	$scope = Evangtermine_Scope::from_options();
	if ( $scope->is_empty() ) {
		return false;
	}
	$result = Evangtermine_Places::extend( $scope, evangtermine_places_outside( $scope ) );
	return ! empty( $result['added'] );
}

/**
 * Prints the box with the most important shortcodes.
 *
 * @return void
 */
function evangtermine_show_shortcodes() {
	$shortcodes = array(
		'[et_veranstalter]' => __( 'List of events with search and filters', 'evangtermine' ),
		'[et_panels]'       => __( 'Tiles with images', 'evangtermine' ),
		'[et_minical]'      => __( 'Small calendar', 'evangtermine' ),
	);
	echo '<div class="et_settings_box" id="et_box_shortcodes"><h2>' . esc_html__( '2. Add the events to a page', 'evangtermine' ) . '</h2>';
	echo '<p>' . esc_html__( 'Copy one of these texts and paste it into a page, at the place where the events should appear.', 'evangtermine' ) . '</p>';
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $shortcodes as $shortcode => $label ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><code>' . esc_html( $shortcode ) . '</code> <button type="button" class="button button-small" data-et-copy="' . esc_attr( $shortcode ) . '" hidden>' . esc_html__( 'Copy', 'evangtermine' ) . '</button></td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'There is also a widget “Evangelische Termine” for the sidebar.', 'evangtermine' ) . ' <a href="' . esc_url( ET_DOCS_URL . 'de/shortcodes/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'All possibilities (documentation)', 'evangtermine' ) . '</a></p>';
	echo '<p class="screen-reader-text" id="et_copy_status" role="status"></p></div>';
}

/**
 * Names of the expert settings that differ from the default.
 *
 * @return string[]
 */
function evangtermine_changed_expert_settings() {
	$differs = static function ( $option, array $defaults ) {
		$value = get_option( $option );
		return is_scalar( $value ) && ! in_array( (string) $value, array_merge( array( '' ), $defaults ), true );
	};
	$changed = array();
	if ( Evangtermine_Eventpage::is_enabled( true ) ) {
		$changed = array(
			__( 'Click on an event', 'evangtermine' ) => $differs( Evangtermine_Eventpopup::OPTION, array( Evangtermine_Eventpopup::AUTO ) ),
			__( 'Internal events', 'evangtermine' )   => $differs( Evangtermine_Seo::INTERNAL_OPTION, array( Evangtermine_Seo::INTERNAL_NOINDEX ) ),
			__( 'Statistics', 'evangtermine' )        => Evangtermine_Eventpopup::counts_in_matomo(),
			__( 'Event page without an event', 'evangtermine' ) => $differs( Evangtermine_Basepage::OPTION_VIEW, array( Evangtermine_Basepage::VIEW_PAGE ) ),
			__( 'Events with their own page', 'evangtermine' ) => ! empty( get_option( Evangtermine_Scope::OPTION ) ),
		);
	}
	if ( ! Evangtermine_Mode::is_json() ) {
		$changed[ __( 'Character encoding', 'evangtermine' ) ] = $differs( 'encoding', array( ET_DEFAULT_CHARSET ) );
	}
	$changed[ __( 'CSS file', 'evangtermine' ) ]                        = $differs( 'css', array() );
	$changed[ __( 'Cache duration of event lists', 'evangtermine' ) ]   = $differs( Evangtermine_Datacache::OPTION_TTL_LIST, array( '15' ) );
	$changed[ __( 'Cache duration of single events', 'evangtermine' ) ] = $differs( Evangtermine_Datacache::OPTION_TTL_EVENT, array( '60' ) );
	$changed[ __( 'Output mode', 'evangtermine' ) ]                     = ! Evangtermine_Mode::is_json();
	$changed[ __( 'Calendar operator host', 'evangtermine' ) ]          = $differs( 'ethost', array( ET_DEFAULT_HOST ) );
	$changed[ __( 'Protocol', 'evangtermine' ) ]                        = $differs( 'etprotocol', array( ET_DEFAULT_PROTOCOL ) );
	return array_keys( array_filter( $changed ) );
}

/**
 * Whether the expert part starts open: an input in it was not accepted, or the page for the events is missing.
 *
 * @return bool
 */
function evangtermine_expert_is_open() {
	foreach ( get_settings_errors() as $error ) {
		if ( 0 === strpos( $error['code'], 'et_' ) || 0 === strpos( $error['code'], 'evangtermine_' ) ) {
			return true;
		}
	}
	return Evangtermine_Eventpage::is_enabled( true ) && 'ok' !== Evangtermine_Basepage::state();
}

/**
 * Prints the box "Clear cache". Its button belongs to a form outside the form of the settings (see evangtermine_show_clear_cache_form()).
 *
 * @return void
 */
function evangtermine_show_clear_cache() {
	echo '<div class="et_settings_box" id="et_box_cache"><h2>' . esc_html__( 'Is a change still missing?', 'evangtermine' ) . '</h2>';
	echo '<p id="et_clear_cache_description">' . esc_html__( 'New and changed events appear on your website after a while. With this button they appear at once. Please save other changes on this page first.', 'evangtermine' ) . '</p>';
	echo '<p><button type="submit" class="button" id="et_clear_cache" form="et_clear_cache_form" aria-describedby="et_clear_cache_description">' . esc_html__( 'Clear cache', 'evangtermine' ) . '</button></p></div>';
}

/**
 * Prints the expert part, collapsed unless something in it needs attention.
 *
 * @return void
 */
function evangtermine_show_expert() {
	$changed = evangtermine_changed_expert_settings();
	echo '<details class="et_settings_box" id="et_expert"' . ( evangtermine_expert_is_open() ? ' open' : '' ) . '><summary><h2>' . esc_html__( 'For experts', 'evangtermine' ) . '</h2> <span class="et_settings_tag">' . esc_html__( 'Usually nothing to do', 'evangtermine' ) . '</span>';
	if ( ! empty( $changed ) ) {
		/* translators: %s: names of settings */
		echo '<span class="et_settings_changed" id="et_expert_changed">' . esc_html( sprintf( __( 'Changed on this website: %s', 'evangtermine' ), implode( ', ', $changed ) ) ) . '</span>';
	}
	echo '</summary><p>' . esc_html__( 'The plugin works without changes here. If you are not sure, leave the values as they are.', 'evangtermine' ) . '</p>';
	evangtermine_do_sections( EVANGTERMINE_PAGE_EXPERT );
	submit_button( null, 'primary', 'submit_expert' );
	evangtermine_show_diagnostics();
	echo '</details>';
}

/**
 * Like do_settings_sections(), but with headings of the third level: the sections stand inside a box with a heading.
 *
 * @param string $page Page of the Settings API.
 * @return void
 */
function evangtermine_do_sections( $page ) {
	global $wp_settings_sections;
	if ( empty( $wp_settings_sections[ $page ] ) ) {
		return;
	}
	foreach ( $wp_settings_sections[ $page ] as $section ) {
		echo '<h3>' . esc_html( $section['title'] ) . '</h3>';
		if ( is_callable( $section['callback'] ) ) {
			call_user_func( $section['callback'], $section );
		}
		echo '<table class="form-table" role="presentation">';
		do_settings_fields( $page, $section['id'] );
		echo '</table>';
	}
}

/**
 * Prints the settings page.
 *
 * @return void
 */
function evangtermine_options() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ) );
	}
	?>
<div class="wrap et_settings">
	<h1>Evangelische Termine</h1>
	<p><a href="<?php echo esc_url( ET_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'evangtermine' ); ?></a></p>
	<?php if ( isset( $_GET['et_cache_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message. ?>
	<div class="notice notice-success is-dismissible" role="status"><p><?php esc_html_e( 'The cache was cleared.', 'evangtermine' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['et_scope_added'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message. ?>
	<div class="notice notice-success is-dismissible" role="status"><p><?php esc_html_e( 'The events were included. They now have their own page on this site.', 'evangtermine' ); ?></p></div>
	<?php endif; ?>
	<?php
	// Das Formular merkt sich die Adresse für den Rücksprung (_wp_http_referer): ohne den Parameter der Meldung,
	// sonst erscheint sie nach "Änderungen speichern" erneut.
	$_SERVER['REQUEST_URI'] = remove_query_arg( array( 'et_cache_cleared', 'et_scope_added' ) );
	evangtermine_show_status();
	?>
	<form method="post" action="options.php">
		<?php settings_fields( 'et_group' ); ?>
		<div class="et_settings_box" id="et_box_required">
			<h2><?php esc_html_e( '1. Your events', 'evangtermine' ); ?> <span class="et_settings_tag et_settings_required"><?php esc_html_e( 'Required', 'evangtermine' ); ?></span></h2>
			<table class="form-table" role="presentation"><?php do_settings_fields( EVANGTERMINE_PAGE_REQUIRED, 'et_section' ); ?></table>
		</div>
		<?php evangtermine_show_shortcodes(); ?>
		<div class="et_settings_box" id="et_box_display">
			<h2><?php esc_html_e( '3. Adjust the display', 'evangtermine' ); ?> <span class="et_settings_tag"><?php esc_html_e( 'Optional', 'evangtermine' ); ?></span></h2>
			<table class="form-table" role="presentation"><?php do_settings_fields( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display' ); ?></table>
		</div>
		<?php
		submit_button();
		evangtermine_show_clear_cache();
		evangtermine_show_expert();
		?>
	</form>
	<?php evangtermine_show_clear_cache_form(); ?>
	<?php evangtermine_show_scope_form(); ?>
	<p class="description" id="et_version"><?php echo esc_html( evangtermine_version_text( ET_VERSION, ET_BUILD ) ); ?></p>
</div>
	<?php
}
