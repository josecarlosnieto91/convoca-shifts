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

/**
 * Custom WP_List_Table for centro_turno with Convoca styling.
 *
 * @package CentroSocialTurnos
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Admin_Turnos_List extends \WP_List_Table {

	/**
	 * Los estados de post que enseña el listado.
	 *
	 * Fuente única: el listado y los números que lo acompañan tienen que mirar los mismos, o el
	 * total dice una cosa y la tabla otra (un turno en borrador visible y sin contar).
	 *
	 * `any` en WP_Query equivale a estos cinco: quedan fuera `trash`, `auto-draft` e `inherit`.
	 *
	 * @var string[]
	 */
	public const ESTADOS_LISTADOS = array( 'publish', 'future', 'draft', 'pending', 'private' );

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'turno',
				'plural'   => 'turnos',
				'ajax'     => false,
				'screen'   => 'convoca-shifts-turnos-list',
			)
		);
	}

	public function get_columns(): array {
		return array(
			'cb'          => __( '<input type="checkbox">', 'convoca-shifts' ),
			'fecha'       => __( 'Fecha', 'convoca-shifts' ),
			'hora'        => __( 'Horario', 'convoca-shifts' ),
			'estado'      => __( 'Estado', 'convoca-shifts' ),
			'responsable' => __( 'Responsable', 'convoca-shifts' ),
			'apoyo'       => __( 'Apoyo', 'convoca-shifts' ),
			'estado_real' => __( 'Asistencia', 'convoca-shifts' ),
			'acciones'    => __( 'Acciones', 'convoca-shifts' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'fecha'  => array( '_fecha_inicio', true ),
			'estado' => array( 'estado', false ),
		);
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_cb( $item ): string {
		// Nombre accesible: una casilla sin etiqueta es «crítica» en axe (y el lector de pantalla
		// solo lee «casilla de verificación»).
		$fecha = get_post_meta( $item->ID, '_convoca_fecha', true );
		if ( $fecha ) {
			/* translators: %s: fecha del turno */
			$nombre = sprintf( __( 'Seleccionar el turno del %s', 'convoca-shifts' ), $fecha );
		} else {
			/* translators: %d: número de turno */
			$nombre = sprintf( __( 'Seleccionar el turno #%d', 'convoca-shifts' ), (int) $item->ID );
		}
		return sprintf(
			'<input type="checkbox" name="turno[]" value="%d" aria-label="%s">',
			$item->ID,
			esc_attr( $nombre )
		);
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_fecha( $item ): string {
		$fecha = get_post_meta( $item->ID, '_fecha_inicio', true );
		// La meta está en hora local del sitio: se pinta tal cual (issue #93).
		$dt = $fecha ? convoca_shifts_fecha_local( (string) $fecha ) : null;
		if ( $dt ) {
			return esc_html( $dt->format( 'd/m/Y' ) );
		}
		return '—';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_hora( $item ): string {
		$fecha_ini = get_post_meta( $item->ID, '_fecha_inicio', true );
		$hora_fin  = get_post_meta( $item->ID, '_hora_fin', true );
		$dt        = $fecha_ini ? convoca_shifts_fecha_local( (string) $fecha_ini ) : null;
		if ( $dt ) {
			$hora_ini = $dt->format( 'H:i' );
			return $hora_fin ? esc_html( "$hora_ini - $hora_fin" ) : esc_html( $hora_ini );
		}
		return '—';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_estado( $item ): string {
		$estado  = (string) get_post_meta( $item->ID, '_estado', true );
		$estados = convoca_shifts_estados_turno();
		$class   = $estados[ $estado ]['badge'] ?? 'convoca-badge--info';
		$label   = $estados[ $estado ]['label'] ?? $estado;
		return '<span class="convoca-badge ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_responsable( $item ): string {
		$user_id = (int) get_post_meta( $item->ID, '_id_responsable', true );
		if ( ! $user_id ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		$user = get_userdata( $user_id );
		return $user ? esc_html( $user->display_name ) : '<span style="color:#94a3b8;">—</span>';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_apoyo( $item ): string {
		$apoyo = (int) get_post_meta( $item->ID, '_necesita_apoyo', true );
		return $apoyo ? '<span class="convoca-badge convoca-badge--warning">🛟 Sí</span>' : '<span style="color:#475569;">No</span>';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_estado_real( $item ): string {
		$estado  = get_post_meta( $item->ID, '_estado_real', true ) ?: 'pendiente';
		$classes = array(
			'pendiente'       => 'convoca-badge--warning',
			'realizado'       => 'convoca-badge--success',
			'no_asistio'      => 'convoca-badge--error',
			'justificada'     => 'convoca-badge--info',
			'cancelada_aviso' => 'convoca-badge--info',
		);
		$labels  = array(
			'pendiente'       => '⏳ Pendiente',
			'realizado'       => '✅ Realizado',
			'no_asistio'      => '❌ No asistió',
			'justificada'     => '✅ Ausencia justificada',
			'cancelada_aviso' => '↩️ Cancelada con aviso',
		);
		$class   = $classes[ $estado ] ?? 'convoca-badge--warning';
		return '<span class="convoca-badge ' . esc_attr( $class ) . '">' . esc_html( $labels[ $estado ] ?? $estado ) . '</span>';
	}

	/**
	 * Column renderer.
	 *
	 * @param \WP_Post $item Row item (WP_Post from WP_Query).
	 */
	protected function column_acciones( $item ): string {
		$edit_url = admin_url( 'edit.php?post_type=centro_turno&page=convoca-shifts-editar-turno&id=' . $item->ID );

		$actions   = array();
		$actions[] = '<a href="' . esc_url( $edit_url ) . '" class="convoca-btn convoca-btn-outline" style="padding:3px 8px;font-size:12px;">✏️ ' . __( 'Editar', 'convoca-shifts' ) . '</a>';

		return '<div style="display:flex;gap:5px;">' . implode( '', $actions ) . '</div>';
	}

	public function get_bulk_actions(): array {
		return array(
			'mark_realizado'       => __( '✅ Marcar Realizado', 'convoca-shifts' ),
			'mark_no_asistio'      => __( '❌ Marcar No asistió', 'convoca-shifts' ),
			'mark_justificada'     => __( '✅ Marcar Ausencia justificada', 'convoca-shifts' ),
			'mark_cancelada_aviso' => __( '↩️ Marcar Cancelada con aviso', 'convoca-shifts' ),
		);
	}

	/**
	 * Procesa las acciones en bloque sobre el listado de turnos.
	 */
	public function process_bulk_action(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}

		$statuses = array(
			'mark_realizado'       => 'realizado',
			'mark_no_asistio'      => 'no_asistio',
			'mark_justificada'     => 'justificada',
			'mark_cancelada_aviso' => 'cancelada_aviso',
		);
		if ( ! isset( $statuses[ $action ] ) ) {
			return;
		}

		check_admin_referer( 'bulk-turnos' );

		$turnos = isset( $_GET['turno'] ) ? array_map( 'absint', (array) wp_unslash( $_GET['turno'] ) ) : array();
		if ( empty( $turnos ) ) {
			return;
		}

		$status = $statuses[ $action ];

		foreach ( $turnos as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$estado_anterior = (string) get_post_meta( $post_id, '_estado_real', true );
			update_post_meta( $post_id, '_estado_real', $status );

			$id_responsable = (int) get_post_meta( $post_id, '_id_responsable', true );

			if ( class_exists( 'Convoca\Shifts\Hour_Sync' ) ) {
				\Convoca\Shifts\Hour_Sync::cambiar_asistencia( $post_id, $id_responsable, $status, $id_responsable, $estado_anterior );
			}

			// D11/D12: contabilizar la ausencia y enviar avisos si procede.
			if ( class_exists( 'Convoca\Shifts\No_Show_Manager' ) ) {
				\Convoca\Shifts\No_Show_Manager::handle_attendance_change( $post_id, $id_responsable, $status );
			}

			if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
				convoca_shifts_log_activity( get_current_user_id(), $post_id, 'asistencia_bulk', array( 'estado' => $status ) );
			}
		}

		wp_safe_redirect( remove_query_arg( array( 'action', 'action2', 'turno', '_wpnonce', 'filter_action', 's', 'paged' ) ) );
		exit;
	}

	public function prepare_items(): void {
		$this->process_bulk_action();

		$per_page     = 25;
		$current_page = $this->get_pagenum();

		// Ordenación: por _fecha_inicio por defecto.
		$orderby = sanitize_text_field( wp_unslash( $_GET['orderby'] ?? '_fecha_inicio' ) );
		$order   = strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ?? 'DESC' ) ) ) === 'ASC' ? 'ASC' : 'DESC';

		$args = array(
			'post_type'      => 'centro_turno',
			'posts_per_page' => $per_page,
			'paged'          => $current_page,
			'post_status'    => self::ESTADOS_LISTADOS,
			'order'          => $order,
		);

		if ( $orderby === '_fecha_inicio' || $orderby === 'meta_value' ) {
			$args['meta_key'] = '_fecha_inicio';
			$args['orderby']  = 'meta_value';
		} elseif ( $orderby === 'estado' ) {
			$args['meta_key'] = '_estado';
			$args['orderby']  = 'meta_value';
		} else {
			$args['orderby'] = $orderby;
		}

		// Filters.
		$filter_estado     = isset( $_GET['filter_estado'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_estado'] ) ) : '';
		$filter_asistencia = isset( $_GET['filter_asistencia'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_asistencia'] ) ) : '';
		$filter_apoyo      = isset( $_GET['filter_apoyo'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_apoyo'] ) ) : '';
		$s                 = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$meta_query = array();
		if ( $filter_estado ) {
			$meta_query[] = array(
				'key'   => '_estado',
				'value' => $filter_estado,
			);
		}
		if ( $filter_asistencia ) {
			$meta_query[] = array(
				'key'   => '_estado_real',
				'value' => $filter_asistencia,
			);
		}
		if ( $filter_apoyo !== '' ) {
			$meta_query[] = array(
				'key'   => '_necesita_apoyo',
				'value' => $filter_apoyo,
			);
		}
		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query;
		}

		if ( $s ) {
			$args['s'] = $s;
		}

		$query       = new \WP_Query( $args );
		$this->items = (array) $query->posts;

		$this->set_pagination_args(
			array(
				'total_items' => $query->found_posts,
				'per_page'    => $per_page,
			)
		);

		// La cuarta entrada es la columna primaria (issue #113): sin ella WordPress no marca ninguna
		// celda como `column-primary` y en móvil el listado se queda en la casilla de selección.
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'fecha' );
	}

	public function extra_tablenav( $which ): void {
		if ( $which !== 'top' ) {
			return;
		}
		$filter_estado     = isset( $_GET['filter_estado'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_estado'] ) ) : '';
		$filter_asistencia = isset( $_GET['filter_asistencia'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_asistencia'] ) ) : '';
		$filter_apoyo      = isset( $_GET['filter_apoyo'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_apoyo'] ) ) : '';
		?>
		<div class="alignleft actions" style="display:flex;gap:10px;align-items:center;">
			<label class="screen-reader-text" for="filter_estado"><?php esc_html_e( 'Filtrar por estado', 'convoca-shifts' ); ?></label>
			<select name="filter_estado" id="filter_estado">
				<option value=""><?php esc_html_e( 'Todos los estados', 'convoca-shifts' ); ?></option>
				<option value="abierto_disponible" <?php selected( $filter_estado, 'abierto_disponible' ); ?>><?php esc_html_e( '🟡 Pendiente', 'convoca-shifts' ); ?></option>
				<option value="abierto_ocupado" <?php selected( $filter_estado, 'abierto_ocupado' ); ?>><?php esc_html_e( '🔵 Ocupado', 'convoca-shifts' ); ?></option>
				<option value="cerrado" <?php selected( $filter_estado, 'cerrado' ); ?>><?php esc_html_e( '🔴 Cerrado', 'convoca-shifts' ); ?></option>
				<option value="cubierto" <?php selected( $filter_estado, 'cubierto' ); ?>><?php esc_html_e( '🟢 Cubierto', 'convoca-shifts' ); ?></option>
			</select>

			<label class="screen-reader-text" for="filter_asistencia"><?php esc_html_e( 'Filtrar por asistencia', 'convoca-shifts' ); ?></label>
			<select name="filter_asistencia" id="filter_asistencia">
				<option value=""><?php esc_html_e( 'Todas asistencias', 'convoca-shifts' ); ?></option>
				<option value="pendiente" <?php selected( $filter_asistencia, 'pendiente' ); ?>><?php esc_html_e( '⏳ Pendiente', 'convoca-shifts' ); ?></option>
				<option value="realizado" <?php selected( $filter_asistencia, 'realizado' ); ?>><?php esc_html_e( '✅ Realizado', 'convoca-shifts' ); ?></option>
				<option value="no_asistio" <?php selected( $filter_asistencia, 'no_asistio' ); ?>><?php esc_html_e( '❌ No asistió', 'convoca-shifts' ); ?></option>
				<option value="justificada" <?php selected( $filter_asistencia, 'justificada' ); ?>><?php esc_html_e( '✅ Ausencia justificada', 'convoca-shifts' ); ?></option>
				<option value="cancelada_aviso" <?php selected( $filter_asistencia, 'cancelada_aviso' ); ?>><?php esc_html_e( '↩️ Cancelada con aviso', 'convoca-shifts' ); ?></option>
			</select>

			<label class="screen-reader-text" for="filter_apoyo"><?php esc_html_e( 'Filtrar por necesidad de apoyo', 'convoca-shifts' ); ?></label>
			<select name="filter_apoyo" id="filter_apoyo">
				<option value=""><?php esc_html_e( 'Apoyo: Todos', 'convoca-shifts' ); ?></option>
				<option value="1" <?php selected( $filter_apoyo, '1' ); ?>><?php esc_html_e( '🛟 Necesita apoyo', 'convoca-shifts' ); ?></option>
				<option value="0" <?php selected( $filter_apoyo, '0' ); ?>><?php esc_html_e( 'Sin apoyo', 'convoca-shifts' ); ?></option>
			</select>

			<?php submit_button( esc_html__( 'Filtrar', 'convoca-shifts' ), 'convoca-btn convoca-btn-outline', 'filter_action', false ); ?>
		</div>
		<?php
	}
}
