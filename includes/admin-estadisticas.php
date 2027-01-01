<?php

/**
 * Convoca Shifts
 *
 * @package    Convoca\Shifts
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'Convoca\Shifts\convoca_shifts_add_estadisticas_menu', 20 );
function convoca_shifts_add_estadisticas_menu(): void {
	add_submenu_page(
		'edit.php?post_type=centro_turno',
		__( 'Estadísticas Voluntariado', 'convoca-shifts' ),
		__( 'Estadísticas', 'convoca-shifts' ),
		'convoca_shifts_view_stats',
		'convoca_shifts_estadisticas',
		'Convoca\\Shifts\\convoca_shifts_estadisticas_page'
	);
}

function convoca_shifts_estadisticas_page(): void {
	global $wpdb;

	// Diagnostic: Check if table exists.
	$table_log    = $wpdb->prefix . 'convoca_shifts_activity_log';
	$table_exists = $wpdb->get_var( "SHOW TABLES LIKE '$table_log'" );

	// Crear la tabla es una acción, no una consulta: exige nonce y permiso (shifts#82). Antes bastaba con
	// una URL GET para ejecutar DDL y dejar el enlace en el historial del navegador.
	if ( isset( $_GET['convoca_shifts_fix_logs'] ) ) {
		check_admin_referer( 'convoca_shifts_fix_logs' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para reparar la tabla.', 'convoca-shifts' ), '', array( 'response' => 403 ) );
		}

		convoca_shifts_create_log_table();
		echo '<div class="updated"><p>' . esc_html__( 'Intento de creación de tabla realizado.', 'convoca-shifts' ) . '</p></div>';
	}

	if ( ! $table_exists ) {
		/* translators: %s: database table name */
		echo '<div class="error"><p>' . esc_html( sprintf( __( 'La tabla de logs (%s) no existe. El registro de actividad no funcionará.', 'convoca-shifts' ), $table_log ) ) . ' <a href="' . esc_url( \wp_nonce_url( admin_url( 'edit.php?post_type=centro_turno&page=convoca_shifts_estadisticas&convoca_shifts_fix_logs=1' ), 'convoca_shifts_fix_logs' ) ) . '" class="convoca-btn convoca-btn-outline">' . esc_html__( 'Intentar crear ahora', 'convoca-shifts' ) . '</a></p></div>';
	}

	// Las personas las aporta quien las gestiona; Shifts no pregunta por capacidades.
	$volunteers = Personas_Asignables::lista( 'voluntario' );

	// Also get users who are not "volunteers" but have responsable_id in metadata (maybe admins).
	$uids_with_turns = $wpdb->get_col( "SELECT DISTINCT meta_value FROM $wpdb->postmeta WHERE meta_key = '_id_responsable' AND meta_value > 0" );

	$all_uids = array_unique( array_merge( wp_list_pluck( $volunteers, 'ID' ), $uids_with_turns ) );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Estadísticas de Voluntariado', 'convoca-shifts' ); ?></h1>
		<p><?php esc_html_e( 'Resumen de actividad y horas dedicadas por cada voluntario.', 'convoca-shifts' ); ?></p>

		<div style="margin-bottom: 20px;">
			<form method="post" action="">
				<?php wp_nonce_field( 'convoca_shifts_exportar_stats_action' ); ?>
				<input type="hidden" name="convoca_shifts_action" value="exportar_stats_csv">
				<button type="submit" class="convoca-btn convoca-btn-outline"><?php esc_html_e( '📥 Exportar Estadísticas a CSV', 'convoca-shifts' ); ?></button>
			</form>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Voluntario', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Email', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Turnos (Total)', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Realizados', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Faltas', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Horas (Aprobadas)', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Último Turno', 'convoca-shifts' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				if ( empty( $all_uids ) ) {
					echo '<tr><td colspan="7">' . esc_html__( 'No hay voluntarios registrados aún.', 'convoca-shifts' ) . '</td></tr>';
				} else {
					foreach ( $all_uids as $user_id ) {
						$user = get_userdata( $user_id );
						if ( ! $user ) {
							continue;
						}

						$stats = convoca_shifts_get_voluntario_stats( $user_id );
						?>
						<tr>
							<td><strong><?php echo esc_html( $user->display_name ); ?></strong></td>
							<td><?php echo esc_html( $user->user_email ); ?></td>
							<td><?php echo esc_html( $stats['total_turnos'] ); ?></td>
							<td style="color: green; font-weight: bold;"><?php echo esc_html( $stats['realizados'] ); ?></td>
							<td style="color: <?php echo $stats['no_asistio'] > 0 ? 'red' : 'inherit'; ?>;"><?php echo esc_html( $stats['no_asistio'] ); ?></td>
							<td><strong><?php echo esc_html( $stats['total_horas'] ); ?> h</strong></td>
							<td><?php echo esc_html( $stats['ultimo_turno'] ?: '---' ); ?></td>
						</tr>
						<?php
					}
				}
				?>
			</tbody>
		</table>

		<h2 style="margin-top: 40px;"><?php esc_html_e( 'Registro de Actividad Reciente', 'convoca-shifts' ); ?></h2>
		<?php
		$table_log = $wpdb->prefix . 'convoca_shifts_activity_log';

		// Paginación para logs.
		$per_page     = 50;
		$current_page = isset( $_GET['paged_logs'] ) ? max( 1, intval( $_GET['paged_logs'] ) ) : 1;
		$offset       = ( $current_page - 1 ) * $per_page;

		$total_logs  = $wpdb->get_var( "SELECT COUNT(*) FROM $table_log" );
		$total_pages = ceil( $total_logs / $per_page );

		$logs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $table_log ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);
		?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width: 150px;"><?php esc_html_e( 'Fecha/Hora', 'convoca-shifts' ); ?></th>
					<th style="width: 150px;"><?php esc_html_e( 'Usuario', 'convoca-shifts' ); ?></th>
					<th style="width: 120px;"><?php esc_html_e( 'Acción', 'convoca-shifts' ); ?></th>
					<th><?php esc_html_e( 'Detalles', 'convoca-shifts' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $logs ) ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No hay actividad registrada aún.', 'convoca-shifts' ); ?></td></tr>
				<?php else : ?>
					<?php
					foreach ( $logs as $log ) :
						$l_user        = get_userdata( $log->user_id );
						$l_user_name   = $l_user ? $l_user->display_name : __( 'Usuario Desconocido', 'convoca-shifts' );
						$l_turno       = get_post( $log->turno_id );
						$l_turno_title = $l_turno ? $l_turno->post_title : '';

						if ( ! $l_turno_title && $log->data ) {
							$data = json_decode( $log->data, true );
							if ( isset( $data['voluntario_id'] ) ) {
								$v = get_userdata( $data['voluntario_id'] );
								if ( $v ) {
									$l_turno_title = __( 'Voluntario: ', 'convoca-shifts' ) . $v->display_name;
								}
							}
						}
						if ( ! $l_turno_title ) {
							$l_turno_title = $log->turno_id ? 'Turno ID: ' . $log->turno_id : '---';
						}
						?>
						<?php
						$dt_log = convoca_shifts_fecha_local( (string) $log->created_at );
						/* translators: %s: fecha del registro (hora local del sitio). */
						$log_fecha = $dt_log ? $dt_log->format( 'd/m/Y H:i' ) : (string) $log->created_at;
						?>
						<tr>
							<td><?php echo esc_html( $log_fecha ); ?></td>
							<td><strong><?php echo esc_html( $l_user_name ); ?></strong></td>
							<td><span class="convoca-shifts-log-badge convoca-shifts-log-<?php echo esc_attr( $log->action ); ?>"><?php echo esc_html( convoca_shifts_get_action_label( (string) $log->action ) ); ?></span></td>
							<td><?php echo esc_html( $l_turno_title ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav" style="margin-top: 10px;">
				<div class="tablenav-pages">
					<span class="displaying-num">
					<?php
					/* translators: %d: total number of log entries */
					echo esc_html( sprintf( __( '%d elementos', 'convoca-shifts' ), $total_logs ) );
					?>
				</span>
					<span class="pagination-links">
						<?php if ( $current_page > 1 ) : ?>
							<a class="prev-page button" href="<?php echo esc_url( add_query_arg( 'paged_logs', $current_page - 1 ) ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Página anterior', 'convoca-shifts' ); ?></span>‹</a>
						<?php endif; ?>
						<span class="paging-input">
							<span class="tablenav-paging-text"><?php echo esc_html( (string) $current_page ); ?> <?php esc_html_e( 'de', 'convoca-shifts' ); ?> <span class="total-pages"><?php echo esc_html( (string) $total_pages ); ?></span></span>
						</span>
						<?php if ( $current_page < $total_pages ) : ?>
							<a class="next-page button" href="<?php echo esc_url( add_query_arg( 'paged_logs', $current_page + 1 ) ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Página siguiente', 'convoca-shifts' ); ?></span>›</a>
						<?php endif; ?>
					</span>
				</div>
			</div>
		<?php endif; ?>

	</div>
	<?php
}

/**
 * Preload stats for all volunteers in one query to avoid N+1.
 *
 * @return array<int, array<string, mixed>>
 */
function convoca_shifts_preload_voluntario_stats(): array {
	global $wpdb;
	$stats = array();

	// Total hours and counts per volunteer in a single query.
	// Mismos estados que el listado: si aquí solo entra `publish`, el total de turnos del panel no
	// cuadra con la tabla (los borradores se ven allí y no suman aquí).
	$estados_sql = implode( ', ', array_fill( 0, count( Admin_Turnos_List::ESTADOS_LISTADOS ), '%s' ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders generados, no datos.
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"
        SELECT
            pm_resp.meta_value AS user_id,
            COUNT(*) AS total_turnos,
            SUM(CASE WHEN pm_real.meta_value = 'realizado' THEN 1 ELSE 0 END) AS realizados,
            SUM(CASE WHEN pm_real.meta_value = 'no_asistio' THEN 1 ELSE 0 END) AS no_asistio,
            MAX(pm_fecha.meta_value) AS ultimo_turno_date
        FROM {$wpdb->posts} p
        JOIN {$wpdb->postmeta} pm_resp ON p.ID = pm_resp.post_id AND pm_resp.meta_key = '_id_responsable'
        LEFT JOIN {$wpdb->postmeta} pm_real ON p.ID = pm_real.post_id AND pm_real.meta_key = '_estado_real'
        LEFT JOIN {$wpdb->postmeta} pm_fecha ON p.ID = pm_fecha.post_id AND pm_fecha.meta_key = '_fecha_inicio'
        WHERE p.post_type = 'centro_turno' AND p.post_status IN ( {$estados_sql} )
        GROUP BY pm_resp.meta_value
    ",
			Admin_Turnos_List::ESTADOS_LISTADOS
		)
	);

	if ( ! $results ) {
		return $stats;
	}

	foreach ( $results as $row ) {
		$uid           = (int) $row->user_id;
		$stats[ $uid ] = array(
			'total_turnos' => (int) $row->total_turnos,
			'realizados'   => (int) $row->realizados,
			'no_asistio'   => (int) $row->no_asistio,
			'total_horas'  => 0,
			'ultimo_turno' => ( function ( $valor ) {
				// La fecha de `_fecha_inicio` está en hora local del sitio (issue #93).
				$dt = $valor ? convoca_shifts_fecha_local( (string) $valor ) : null;
				return $dt ? $dt->format( 'd/m/Y' ) : '';
			} )( $row->ultimo_turno_date ),
		);
	}

	// Las horas salen del **libro**, no de un cálculo propio (shifts#69). Antes se hacía
	// `TIMESTAMPDIFF` con `INTERVAL 2 HOUR` de reserva cuando faltaba la hora de fin: una cifra
	// inventada, y sin regla de medianoche. La meta `_convoca_shifts_horas_contabilizadas` es la que
	// escribe la acreditación, así que sumarla es sumar lo que de verdad consta.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders generados, no datos.
	$hour_results = $wpdb->get_results(
		$wpdb->prepare(
			"
        SELECT
            pm_resp.meta_value AS user_id,
            SUM( CAST( pm_horas.meta_value AS DECIMAL(10,2) ) ) AS total_horas
        FROM {$wpdb->posts} p
        JOIN {$wpdb->postmeta} pm_resp ON p.ID = pm_resp.post_id AND pm_resp.meta_key = '_id_responsable'
        JOIN {$wpdb->postmeta} pm_real ON p.ID = pm_real.post_id AND pm_real.meta_key = '_estado_real'
        JOIN {$wpdb->postmeta} pm_horas ON p.ID = pm_horas.post_id AND pm_horas.meta_key = '_convoca_shifts_horas_contabilizadas'
        WHERE p.post_type = 'centro_turno' AND p.post_status IN ( {$estados_sql} )
          AND pm_real.meta_value = 'realizado'
        GROUP BY pm_resp.meta_value
    ",
			Admin_Turnos_List::ESTADOS_LISTADOS
		)
	);

	if ( $hour_results ) {
		foreach ( $hour_results as $row ) {
			$uid = (int) $row->user_id;
			if ( isset( $stats[ $uid ] ) ) {
				$stats[ $uid ]['total_horas'] = round( (float) $row->total_horas, 1 );
			}
		}
	}

	return $stats;
}

/**
 * Get volunteer stats for a single user (uses preloaded cache if available).
 *
 * @return mixed
 */
function convoca_shifts_get_voluntario_stats( mixed $user_id ) {
	if ( ! isset( $GLOBALS['_sh_stats_precargadas'] ) ) {
		$GLOBALS['_sh_stats_precargadas'] = convoca_shifts_preload_voluntario_stats();
	}
	$preloaded = (array) $GLOBALS['_sh_stats_precargadas'];

	return $preloaded[ $user_id ] ?? array(
		'total_turnos' => 0,
		'realizados'   => 0,
		'no_asistio'   => 0,
		'total_horas'  => 0,
		'ultimo_turno' => '',
	);
}

/**
 * Suelta la caché de estadísticas precargadas.
 *
 * La caché vive en `$GLOBALS['_sh_stats_precargadas']` y **no** en un `static` local de función: un `static` local
 * no se alcanza desde fuera —ni por reflexión, ni con un setter—, así que quedaba pegada al proceso para siempre y
 * la primera llamada decidía el resultado de todas las demás (shifts#30). En producción el comportamiento es
 * idéntico: una carga por petición.
 *
 * @return void
 */
function convoca_shifts_reset_stats_precargadas(): void {
	unset( $GLOBALS['_sh_stats_precargadas'] );
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_get_action_label( mixed $action ) {
	$labels = array(
		'turno_creado'        => __( 'Creado', 'convoca-shifts' ),
		'turno_cubierto'      => __( 'Cubierto', 'convoca-shifts' ),
		'turno_liberado'      => __( 'Liberado', 'convoca-shifts' ),
		'turno_asignado'      => __( 'Asignado (Admin)', 'convoca-shifts' ),
		'turno_desasignado'   => __( 'Desasignado (Admin)', 'convoca-shifts' ),
		'turno_actualizado'   => __( 'Actualizado', 'convoca-shifts' ),
		'asistencia_bulk'     => __( 'Asistencia (en bloque)', 'convoca-shifts' ),
		'conflicto_horario_detectado' => __( 'Conflicto de horario', 'convoca-shifts' ),
		'exportacion_csv'     => __( 'Exportación CSV', 'convoca-shifts' ),
		'log_debug_conflict'  => __( 'Conflicto (depuración)', 'convoca-shifts' ),
		'asistencia_ok'       => __( 'Asistencia OK', 'convoca-shifts' ),
		'asistencia_no'       => __( 'No asistió', 'convoca-shifts' ),
		'voluntario_aprobado' => __( 'Voluntario Aprobado', 'convoca-shifts' ),
		'voluntario_revocado' => __( 'Voluntario Revocado', 'convoca-shifts' ),
	);
	return isset( $labels[ $action ] ) ? $labels[ $action ] : $action;
}

// --- Handler for Statistics CSV Export ---.
add_action( 'admin_init', 'Convoca\Shifts\convoca_shifts_exportar_stats_csv_handler' );
function convoca_shifts_exportar_stats_csv_handler(): void {
	if ( isset( $_POST['convoca_shifts_action'] ) && $_POST['convoca_shifts_action'] === 'exportar_stats_csv' && check_admin_referer( 'convoca_shifts_exportar_stats_action' ) ) {
		if ( ! current_user_can( 'convoca_shifts_view_stats' ) ) {
			return;
		}

		$filename = 'estadisticas-voluntariado-' . wp_date( 'Y-m-d' ) . '.csv';

		// Same logic as in stats page to get UIDs.
		global $wpdb;
		$volunteers      = Personas_Asignables::lista( 'voluntario' );
		$uids_with_turns = $wpdb->get_col( "SELECT DISTINCT meta_value FROM $wpdb->postmeta WHERE meta_key = '_id_responsable' AND meta_value > 0" );
		$all_uids        = array_unique( array_merge( wp_list_pluck( $volunteers, 'ID' ), $uids_with_turns ) );

		// La ceremonia del CSV vive en el núcleo: cabeceras, BOM, separador y escapado por celda en un
		// solo flujo. Aquí salía con el separador por omisión de PHP (`,`), que Excel en español no
		// reconoce, y las columnas con cero las dejaba en blanco.
		\Convoca\Core\Utils::stream_csv(
			$filename,
			array(
				__( 'Voluntario', 'convoca-shifts' ),
				__( 'Email', 'convoca-shifts' ),
				__( 'Turnos (Total)', 'convoca-shifts' ),
				__( 'Realizados', 'convoca-shifts' ),
				__( 'Faltas', 'convoca-shifts' ),
				__( 'Horas (Aprobadas)', 'convoca-shifts' ),
				__( 'Último Turno', 'convoca-shifts' ),
			),
			( static function () use ( $all_uids ) {
				foreach ( $all_uids as $user_id ) {
					$user = get_userdata( $user_id );
					if ( ! $user ) {
						continue;
					}

					$stats = convoca_shifts_get_voluntario_stats( $user_id );

					yield array(
						$user->display_name,
						$user->user_email,
						$stats['total_turnos'],
						$stats['realizados'],
						$stats['no_asistio'],
						$stats['total_horas'],
						$stats['ultimo_turno'] ?: '---',
					);
				}
			} )()
		);

		exit;
	}
}
