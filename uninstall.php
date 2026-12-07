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

	// Gespeicherte Instanzen des Widgets (EtWidget; WordPress speichert sie unter "widget_" + kleingeschriebener id_base).
	delete_option( 'widget_etwidget' );

	// Zwischengespeicherte Abrufe (Evangtermine_Query::getCacheKey) inklusive ihrer Ablaufzeiten.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_et_stream_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_et_stream_' ) . '%'
		)
	);

	// Täglicher Aufräum-Job der Bilder (WP-Cron-Ereignisse sind pro Website gespeichert).
	wp_clear_scheduled_hook( 'evangtermine_image_cleanup' );

	// Lokal gespeicherte Bilder (Evangtermine_Imageproxy) und ihre Fehler-Marker.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_et_img_f_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_et_img_f_' ) . '%'
		)
	);
	$upload = wp_upload_dir( null, false );
	if ( empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ) {
		$dir = rtrim( $upload['basedir'], '/\\' ) . '/evangtermine';
		if ( is_dir( $dir ) ) {
			// Nur Dateien direkt im eigenen Ordner (Bilder, Schutzdateien); kein rekursives Löschen.
			foreach ( (array) scandir( $dir ) as $name ) {
				if ( is_file( $dir . '/' . $name ) ) {
					wp_delete_file( $dir . '/' . $name );
				}
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Folder is empty at this point.
		}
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
