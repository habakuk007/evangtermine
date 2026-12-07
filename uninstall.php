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
	foreach ( array( 'et_ttl_list', 'et_ttl_event', 'et_cache_index' ) as $option ) {
		delete_option( $option );
	}

	// Gespeicherte Instanzen des Widgets (EtWidget; WordPress speichert sie unter "widget_" + kleingeschriebener id_base).
	delete_option( 'widget_etwidget' );

	// Zwischengespeicherte Abrufe (Evangtermine_Query::getCacheKey) inklusive ihrer Ablaufzeiten.
	// Zusätzlich die Transients der Daten-Ebene (et_dl_, et_ds_, et_dk_, et_dc_) und der Diagnose (et_dg_).
	foreach ( array( 'et_stream_', 'et_dl_', 'et_ds_', 'et_dk_', 'et_dc_', 'et_dg_' ) as $evangtermine_prefix ) {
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
