<?php
/**
 * Wird von WordPress beim Löschen des Plugins aufgerufen: entfernt die Einstellungen, die Widget-Einstellungen und den Cache des Plugins.
 *
 * @package evangtermine
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Löscht die Einstellungen, die Widget-Einstellungen und die zwischengespeicherten Abrufe der aktuellen Website.
 */
function evangtermine_uninstall_site() {
	global $wpdb;

	// Die Namen der Optionen haben aus historischen Gründen kein Präfix.
	foreach ( array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost' ) as $option ) {
		delete_option( $option );
	}

	// Cache-Einstellungen und Cache-Index.
	foreach ( array( 'evangtermine_ttl_list', 'evangtermine_ttl_event', 'evangtermine_cache_index', 'evangtermine_cache_gen' ) as $option ) {
		delete_option( $option );
	}

	// Gespeicherte Instanzen des Widgets (EtWidget; WordPress speichert sie unter "widget_" + kleingeschriebener id_base).
	delete_option( 'widget_etwidget' );

	// Zwischengespeicherte Abrufe (Evangtermine_Query::getCacheKey) inklusive ihrer Ablaufzeiten.
	// Zusätzlich die Transients der Daten-Ebene (evangtermine_dl_, evangtermine_ds_, evangtermine_dk_, evangtermine_dc_) und der Diagnose (evangtermine_dg_).
	foreach ( array( 'et_stream_', 'evangtermine_dl_', 'evangtermine_ds_', 'evangtermine_dk_', 'evangtermine_dc_', 'evangtermine_dg_' ) as $evangtermine_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $evangtermine_prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $evangtermine_prefix ) . '%'
			)
		);
	}
}

if ( is_multisite() ) {
	$evangtermine_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $evangtermine_site_ids as $evangtermine_site_id ) {
		switch_to_blog( $evangtermine_site_id );
		evangtermine_uninstall_site();
		restore_current_blog();
	}
} else {
	evangtermine_uninstall_site();
}
