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

/**
 * Admin page: volunteer hours audit.
 *
 * @package Convoca\Shifts
 */
class Admin_Auditoria_Horas {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 25 );
	}

	/**
	 * Add submenu page under Centro Turno.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=centro_turno',
			__( 'Auditoría de Horas', 'convoca-shifts' ),
			__( 'Auditoría Horas', 'convoca-shifts' ),
			'convoca_shifts_audit_hours',
			'convoca_shifts_auditoria_horas',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render the audit page.
	 */
	public static function render_page(): void {
		global $wpdb;

		if ( isset( $_POST['convoca_shifts_action'] ) && $_POST['convoca_shifts_action'] === 'recalcular' && isset( $_POST['user_id'] ) ) {
			check_admin_referer( 'convoca_shifts_recalcular_' . (int) $_POST['user_id'] );
			self::recalcular_horas_usuario( (int) $_POST['user_id'] );
			echo '<div class="convoca-alert convoca-alert--success" style="display:block;margin-bottom:20px;"><p>' . esc_html__( 'Horas recalculadas correctamente.', 'convoca-shifts' ) . '</p></div>';
		}

		// Sin quien aporte personas no hay a quién auditar horas (sin gestión de personas no se acreditan).
		$users = Personas_Asignables::lista( 'voluntario' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Auditoría de Horas - Voluntariado', 'convoca-shifts' ); ?></h1>
			<p><?php esc_html_e( 'Listado de voluntarios con el total de horas acumuladas desde turnos realizados.', 'convoca-shifts' ); ?></p>
			<p><?php esc_html_e( '«Recalcular» vuelve a sumar las horas aprobadas del libro de horas de esa persona y actualiza su total acreditado; antes de ejecutarlo se pide confirmación.', 'convoca-shifts' ); ?></p>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Usuario', 'convoca-shifts' ); ?></th>
						<th><?php esc_html_e( 'Email', 'convoca-shifts' ); ?></th>
						<th><?php esc_html_e( 'Horas acreditadas', 'convoca-shifts' ); ?></th>
						<th><?php esc_html_e( 'Turnos Realizados', 'convoca-shifts' ); ?></th>
						<th><?php esc_html_e( 'Acciones', 'convoca-shifts' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					// Un solo recuento para toda la tabla, agrupado por responsable (shifts#70). Antes era
					// una consulta por voluntario, con un subselect sobre `postmeta` —que no tiene índice
					// por valor—, así que la página crecía con la plantilla.
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tabla propia, sin datos.
					$realizados_por_persona = $wpdb->get_results(
						"SELECT pm_resp.meta_value AS user_id, COUNT(*) AS total
						 FROM {$wpdb->postmeta} pm_resp
						 INNER JOIN {$wpdb->posts} p ON p.ID = pm_resp.post_id AND p.post_type = 'centro_turno'
						 INNER JOIN {$wpdb->postmeta} pm_real ON pm_real.post_id = p.ID
							AND pm_real.meta_key = '_estado_real' AND pm_real.meta_value = 'realizado'
						 WHERE pm_resp.meta_key = '_id_responsable'
						 GROUP BY pm_resp.meta_value",
					);

					$turnos_por_id = array();
					foreach ( (array) $realizados_por_persona as $fila ) {
						if ( ! isset( $fila->user_id, $fila->total ) ) {
							continue;
						}

						$turnos_por_id[ (int) $fila->user_id ] = (int) $fila->total;
					}

					// Las metas, de una vez: `update_meta_cache` las trae todas en una consulta.
					\update_meta_cache( 'user', array_map( static fn( $u ) => (int) $u->ID, $users ) );

					foreach ( $users as $u ) :
						$horas_meta        = (float) get_user_meta( $u->ID, '_convoca_horas_voluntariado_total', true );
						$turnos_realizados = $turnos_por_id[ (int) $u->ID ] ?? 0;
						?>
						<tr>
							<td><strong><?php echo esc_html( $u->display_name ); ?></strong></td>
							<td><?php echo esc_html( $u->user_email ); ?></td>
							<td><?php echo number_format( $horas_meta, 2 ); ?>h</td>
							<td><?php echo (int) $turnos_realizados; ?></td>
							<td>
								<form method="post" style="display:inline;">
									<?php wp_nonce_field( 'convoca_shifts_recalcular_' . $u->ID ); ?>
									<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $u->ID ); ?>">
									<input type="hidden" name="convoca_shifts_action" value="recalcular">
									<button type="submit" class="button button-small" onclick="return confirm('<?php esc_attr_e( '¿Recalcular horas? Esta acción escaneará todos los turnos realizados y actualizará el contador.', 'convoca-shifts' ); ?>')"><?php esc_html_e( 'Recalcular', 'convoca-shifts' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Recalculate hours for a single user from the hour ledger.
	 *
	 * El meta `_convoca_horas_voluntariado_total` es la «bolsa global» del voluntario y lo alimentan
	 * también las inscripciones y las horas manuales. Recalcularlo solo con los turnos borraba esas
	 * horas (shifts#56): la fuente de verdad es el libro. El cálculo por turnos se conserva como
	 * respaldo para sitios anteriores al libro, donde no habría registros que sumar.
	 */
	private static function recalcular_horas_usuario( int $user_id ): void {
		global $wpdb;

		$desde_libro = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(CAST(pm_h.meta_value AS DECIMAL(10,2))), 0)
				FROM {$wpdb->postmeta} pm_h
				INNER JOIN {$wpdb->posts} p ON p.ID = pm_h.post_id
					AND p.post_type = 'registro_hora' AND p.post_status <> 'trash'
				INNER JOIN {$wpdb->postmeta} pm_u ON pm_u.post_id = p.ID AND pm_u.meta_key = '_convoca_usuario_id'
				INNER JOIN {$wpdb->postmeta} pm_e ON pm_e.post_id = p.ID AND pm_e.meta_key = '_convoca_estado' AND pm_e.meta_value = 'aprobada'
				WHERE pm_h.meta_key = '_convoca_horas' AND pm_u.meta_value = %s",
				(string) $user_id
			)
		);

		$turnos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm_resp ON p.ID = pm_resp.post_id AND pm_resp.meta_key = '_id_responsable' AND pm_resp.meta_value = %d
				INNER JOIN {$wpdb->postmeta} pm_est ON p.ID = pm_est.post_id AND pm_est.meta_key = '_estado_real' AND pm_est.meta_value = 'realizado'
				WHERE p.post_type = 'centro_turno'",
				$user_id
			)
		);

		$total_turnos = 0;
		foreach ( $turnos as $t ) {
			// La misma regla que acredita y que pinta (shifts#69): antes esta pantalla tenía la suya,
			// sin cruce de medianoche, y el total no cuadraba con el libro.
			$total_turnos += convoca_shifts_duracion_horas( (int) $t->ID );
		}

		// Libro vacío + turnos realizados = sitio anterior al libro: se respeta el cálculo antiguo en
		// vez de poner el saldo a cero.
		$total_horas = ( $desde_libro > 0 || 0 === $total_turnos ) ? $desde_libro : $total_turnos;

		update_user_meta( $user_id, '_convoca_horas_voluntariado_total', $total_horas );

		\Convoca\Core\Logger::info(
			"Horas recalculadas para usuario #$user_id: $total_horas horas desde el libro (" . count( $turnos ) . ' turnos realizados).',
			'Turnos',
			$user_id
		);
	}
}
