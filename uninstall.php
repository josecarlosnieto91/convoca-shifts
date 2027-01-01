<?php

/**
 * Convoca Shifts
 *
 * @package    Convoca\Shifts
 * @subpackage Convoca-shifts
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Uninstall handler for Convoca Shifts.
 *
 * @package CentroSocialTurnos
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// ─── Keep data mode ───
// Define CONVOCA_KEEP_DATA_ON_UNINSTALL in wp-config.php to preserve all data
// when uninstalling. Useful for temporary deactivation + reactivation.
if (
	( defined( 'CONVOCA_KEEP_DATA_ON_UNINSTALL' ) && CONVOCA_KEEP_DATA_ON_UNINSTALL )
	|| 1 === (int) get_option( 'convoca_uninstall_keep_data', 0 )
) {
	return;
}

// 1. Delete all 'centro_turno' posts (including their meta automatically deleted by WP core).
$turnos = get_posts(
	array(
		'post_type'   => 'centro_turno',
		'numberposts' => -1,
		'post_status' => 'any',
	)
);

foreach ( $turnos as $turno ) {
	wp_delete_post( $turno->ID, true ); // Force delete, skip trash.
}

// 1.1 Clean up taxonomy terms.
$taxonomies = array( 'convoca_shifts_actividad' );
foreach ( $taxonomies as $tax_slug ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $tax_slug,
			'hide_empty' => false,
		)
	);
	if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
		foreach ( $terms as $single_term ) {
			wp_delete_term( $single_term->term_id, $tax_slug );
		}
	}
}

// 3. Delete transients and options.
delete_transient( 'convoca_shifts_resumen_turnos_semana' );
delete_option( 'convoca_shifts_version' );
delete_option( 'convoca_shifts_hora_apertura' );
delete_option( 'convoca_shifts_hora_cierre' );
delete_option( 'convoca_shifts_calendar_page_url' );
delete_option( 'convoca_shifts_access_page_url' );

// Los cuatro widgets del plugin guardan su configuración en `widget_convoca_shifts_*` y no se
// borraban: desinstalado en un WordPress limpio (09/10/2026) quedaban las cuatro opciones.
// OJO: este bloque va ANTES del `global $wpdb;` de más abajo, así que lo declara aquí. Sin esto,
// `$wpdb` es nulo, el `uninstall.php` muere a medias y no borra ni esto ni la tabla del registro.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$convoca_shifts_widgets = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'widget_convoca_shifts_%'"
);
foreach ( $convoca_shifts_widgets as $convoca_shifts_widget ) {
	delete_option( $convoca_shifts_widget );
}

// Las encontró la prueba de contrato de opciones (issue #10): se guardaban y no se borraban.
delete_option( 'convoca_shifts_aviso_socio_en' );
delete_option( 'convoca_shifts_aviso_admin_cada' );
delete_option( 'convoca_shifts_ventana_dias' );

// 4. Meta de usuario. Lo que crea este plugin sí se borra: `_convoca_no_shows` (No_Show_Manager) es
// nuestra y no la toca nadie más (shifts#68). Las de `_convoca_shifts_` las escribe Convoca Members y se
// quedan, como dice el comentario de siempre.
\delete_metadata( 'user', 0, '_convoca_no_shows', '', true );
\delete_metadata( 'user', 0, '_convoca_shifts_ics_secreto', '', true );
// La marca de «aviso de rol descartado» la escribe el propio plugin (convoca-shifts.php, issue #98).
\delete_metadata( 'user', 0, '_convoca_shifts_role_notice_dismissed', '', true );

// 5. Limpiar las tareas programadas.
// Antes solo se quitaba la de cada hora, y una sola vez (wp_unschedule_event con la marca de
// tiempo siguiente): la diaria se quedaba puesta y, si había más de una entrada, quedaban las
// demás. wp_clear_scheduled_hook las quita todas. Medido en un WordPress limpio el 13/10/2026.
wp_clear_scheduled_hook( 'convoca_shifts_hourly_event' );
wp_clear_scheduled_hook( 'convoca_shifts_daily_event' );

// 6. Clean activity log table.
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}convoca_shifts_activity_log" );

// ─── 7. Transients con prefijo del plugin ───
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '_transient_convoca_shifts_%'
	    OR option_name LIKE '_transient_timeout_convoca_shifts_%'"
);
