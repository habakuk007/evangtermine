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

	// Die Namen der Optionen der früheren Versionen haben aus historischen Gründen kein Präfix (evangtermine_mode ist neu).
	foreach ( array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed', 'evangtermine_version' ) as $option ) {
		delete_option( $option );
	}

	// Cache-Einstellungen und Cache-Index.
	foreach ( array( 'evangtermine_ttl_list', 'evangtermine_ttl_event', 'evangtermine_cache_index', 'evangtermine_cache_gen' ) as $option ) {
		delete_option( $option );
	}

	// Veranstaltungsseiten (#110): Einstellung, Pfade, Merker. Die angelegte Basisseite bleibt stehen (Entscheidung in #123).
	foreach ( array( 'evangtermine_page_id', 'evangtermine_base_path', 'evangtermine_old_paths', 'evangtermine_flush_rules', 'evangtermine_pages_version', 'evangtermine_page_notice', 'evangtermine_rules_signature', 'evangtermine_scope', 'evangtermine_calendar_page', 'evangtermine_base_view', 'evangtermine_calendar_found', 'evangtermine_internal_robots', 'evangtermine_seo_notice_dismissed', 'evangtermine_sitemap_state', 'evangtermine_sitemap_set', 'evangtermine_sitemap_series', 'evangtermine_popup', 'evangtermine_matomo', 'evangtermine_google_maps', 'evangtermine_map', 'evangtermine_series', 'evangtermine_feed_links', 'evangtermine_upgrade' ) as $option ) {
		delete_option( $option );
	}
	delete_option( 'rewrite_rules' );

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

	// Täglicher Aufräum-Job der Bilder (WP-Cron-Ereignisse sind pro Website gespeichert).
	wp_clear_scheduled_hook( 'evangtermine_image_cleanup' );
	wp_clear_scheduled_hook( 'evangtermine_build_sitemap' );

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
			// Nur die eigenen Dateien (Bilder, Temp-Dateien, Schutzdateien); kein rekursives Löschen. Liegen fremde
			// Dateien im Ordner, bleiben sie und der Ordner stehen.
			$own_files = array( 'index.php', '.htaccess', 'web.config' );
			foreach ( (array) scandir( $dir ) as $name ) {
				$own = in_array( $name, $own_files, true ) || preg_match( '/^[a-f0-9]{40}\.(?:jpg|png|webp|(?:[a-f0-9]{8}\.)?tmp)$/', $name );
				if ( $own && is_file( $dir . '/' . $name ) ) {
					wp_delete_file( $dir . '/' . $name );
				}
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Fails on purpose if foreign files are left.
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
