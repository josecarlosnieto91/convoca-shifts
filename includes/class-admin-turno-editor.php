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
 * Custom editor for centro_turno (shifts).
 *
 * Replaces the WordPress standard editor with a custom form
 * using convoca-common CSS classes.
 *
 * @package CentroSocialTurnos
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Convoca_Shifts_Admin_Turno_Editor {

	const SLUG = 'convoca-shifts-editar-turno';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_post_convoca_shifts_save_turno', array( $this, 'handle_save' ) );
		add_action( 'load-post-new.php', array( $this, 'redirect_from_default' ) );
		add_action( 'load-post.php', array( $this, 'redirect_from_default' ) );
		add_action( 'add_meta_boxes', array( $this, 'remove_metabox' ), 20 );

		// Igual que en el listado: la pantalla del editor no tenía título de documento y la pestaña salía
		// como «‹ Convoca Demo — WordPress». Se cubren las dos puertas a la pantalla: la del plugin
		// (oculta, sin título por tener padre null) y la de `post.php`, por si se llega por el enlace
		// estándar de edición. Issue #11.
		add_filter( 'admin_title', array( $this, 'titulo_documento' ), 10, 2 );
	}

	/**
	 * Título del documento para la pantalla de edición de un turno.
	 *
	 * @param string $admin_title Título completo que ha montado WordPress.
	 * @param string $title       Título de la página.
	 * @return mixed
	 */
	public function titulo_documento( $admin_title, $title ) {
		$pagina    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$es_editor = self::SLUG === $pagina;
		$en_post   = isset( $_GET['post'] ) && 'centro_turno' === get_post_type( (int) $_GET['post'] );

		if ( ! $es_editor && ! $en_post ) {
			return $admin_title;
		}

		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		$nombre  = $post_id ? get_the_title( $post_id ) : '';

		return __( 'Editar Turno', 'convoca-shifts' )
			. ( $nombre ? ': ' . $nombre : '' )
			. $admin_title;
	}

	public function register_page(): void {
		add_submenu_page(
			null, // Hidden from menu.
			__( 'Editar Turno', 'convoca-shifts' ),
			__( 'Editar Turno', 'convoca-shifts' ),
			'convoca_shifts_manage_turnos',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Remove the default metabox from the classic editor.
	 */
	public function remove_metabox(): void {
		remove_meta_box( 'convoca_shifts_turno_opciones', 'centro_turno', 'normal' );
	}

	/**
	 * Redirect from the WordPress default editor to our custom page.
	 */
	public function redirect_from_default(): void {
		global $typenow;
		if ( $typenow !== 'centro_turno' ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		if ( $post_id > 0 ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=centro_turno&page=' . self::SLUG . '&id=' . $post_id ) );
		} else {
			wp_safe_redirect( admin_url( 'edit.php?post_type=centro_turno&page=convoca_shifts_turno_rapido' ) );
		}
		exit;
	}

	/**
	 * Render the custom editor.
	 */
	public function render(): void {
		$post_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$is_edit = $post_id > 0 && get_post_type( $post_id ) === 'centro_turno';

		if ( $is_edit && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos para editar este turno.', 'convoca-shifts' ) );
		}

		$post = $is_edit ? get_post( $post_id ) : null;

		$fecha_inicio_meta = $is_edit ? get_post_meta( $post_id, '_fecha_inicio', true ) : '';
		$post_date         = $post instanceof \WP_Post ? $post->post_date : '';

		// La meta está en hora local del sitio: se lee tal cual, sin strtotime()+wp_date() (issue #93).
		$dt_inicio = convoca_shifts_fecha_local( (string) ( $fecha_inicio_meta ?: $post_date ) );

		$fecha    = ( $is_edit && $dt_inicio ) ? $dt_inicio->format( 'Y-m-d' ) : (string) wp_date( 'Y-m-d' );
		$hora_ini = ( $is_edit && $dt_inicio ) ? $dt_inicio->format( 'H:i' ) : (string) wp_date( 'H:i' );
		$hora_fin = $is_edit ? ( get_post_meta( $post_id, '_hora_fin', true ) ?: '' ) : '';

		$estado         = $is_edit ? get_post_meta( $post_id, '_estado', true ) : 'abierto_disponible';
		$estado_real    = $is_edit ? get_post_meta( $post_id, '_estado_real', true ) : 'pendiente';
		$apoyo          = $is_edit ? (int) get_post_meta( $post_id, '_necesita_apoyo', true ) : 0;
		$id_responsable = $is_edit ? (int) get_post_meta( $post_id, '_id_responsable', true ) : 0;
		$fecha_aviso    = $is_edit ? get_post_meta( $post_id, '_convoca_fecha_aviso', true ) : '';
		$motivo         = $is_edit ? get_post_meta( $post_id, '_convoca_ausencia_motivo', true ) : '';

		// Get current taxonomy terms.
		$term_actividad    = $is_edit ? wp_get_post_terms( $post_id, 'convoca_shifts_actividad', array( 'fields' => 'ids' ) ) : array();
		$current_actividad = ( is_array( $term_actividad ) && array() !== $term_actividad ) ? (int) $term_actividad[0] : 0;
		$current_monitor   = $is_edit ? (int) get_post_meta( $post_id, '_monitor', true ) : 0;

		// Las personas las aporta quien las gestiona; Shifts no pregunta por roles.
		$voluntarios    = Personas_Asignables::lista( 'voluntario' );
		$aviso_personas = Personas_Asignables::hay( 'voluntario' ) ? '' : Personas_Asignables::nota_sin_personas();

		$all_actividades = get_terms(
			array(
				'taxonomy'   => 'convoca_shifts_actividad',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$all_actividades = is_array( $all_actividades ) ? $all_actividades : array();
		$all_monitores   = Personas_Asignables::lista( 'monitor' );

		?>
		<div class="wrap" style="max-width: 800px; margin: 20px auto;">
			<h1><?php echo $is_edit ? esc_html__( 'Editar Turno', 'convoca-shifts' ) : esc_html__( 'Nuevo Turno', 'convoca-shifts' ); ?></h1>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="convoca-box" style="background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,0.05);padding:40px;margin-top:20px;">
				<?php
				// El nonce TIENE que ir dentro del <form>: impreso antes, no viaja en el POST y el manejador
				// corta en la primera comprobación con «Acceso denegado». Pasó exactamente eso (issue #10).
				wp_nonce_field( 'convoca_shifts_save_turno_' . $post_id, '_convoca_shifts_nonce' );
				?>
				<input type="hidden" name="action" value="convoca_shifts_save_turno">
				<input type="hidden" name="post_id" value="<?php echo $is_edit ? esc_attr( (string) $post_id ) : 0; ?>">

				<div class="convoca-grid-2">

					<h2 style="grid-column:1/-1;margin:0 0 1rem 0;padding-bottom:.5rem;border-bottom:1px solid var(--bde-border,#ccc);">
						<?php esc_html_e( 'Datos del Turno', 'convoca-shifts' ); ?>
					</h2>

					<div class="convoca-field">
						<label for="convoca_shifts_fecha"><?php esc_html_e( 'Fecha', 'convoca-shifts' ); ?></label>
						<input type="date" id="convoca_shifts_fecha" name="convoca_shifts_fecha" value="<?php echo esc_attr( $fecha ); ?>" required>
					</div>

					<div class="convoca-field">
						<label for="convoca_shifts_hora_ini"><?php esc_html_e( 'Hora inicio', 'convoca-shifts' ); ?></label>
						<input type="time" id="convoca_shifts_hora_ini" name="convoca_shifts_hora_ini" value="<?php echo esc_attr( $hora_ini ); ?>" required>
					</div>

					<div class="convoca-field">
						<label for="convoca_shifts_hora_fin"><?php esc_html_e( 'Hora fin', 'convoca-shifts' ); ?></label>
						<input type="time" id="convoca_shifts_hora_fin" name="convoca_shifts_hora_fin" value="<?php echo esc_attr( $hora_fin ); ?>">
					</div>

					<div class="convoca-field">
						<label for="convoca_shifts_id_responsable"><?php esc_html_e( 'Responsable', 'convoca-shifts' ); ?></label>
						<?php
						// Si la persona guardada no está en la lista de asignables (p. ej. un turno heredado),
						// se ofrece igualmente seleccionada para no perderla al guardar (issue #104).
						$responsable_legado = null;
						if ( $id_responsable > 0 ) {
							$en_lista = false;
							foreach ( $voluntarios as $v ) {
								if ( (int) $v->ID === $id_responsable ) {
									$en_lista = true;
									break;
								}
							}
							if ( ! $en_lista ) {
								$responsable_legado = get_userdata( $id_responsable );
							}
						}
						?>
						<select id="convoca_shifts_id_responsable" name="convoca_shifts_id_responsable">
							<option value="0"><?php esc_html_e( '— Sin asignar —', 'convoca-shifts' ); ?></option>
							<?php if ( $responsable_legado ) : ?>
								<option value="<?php echo (int) $responsable_legado->ID; ?>" selected="selected">
									<?php echo esc_html( ( ! empty( $responsable_legado->first_name ) ? $responsable_legado->first_name : $responsable_legado->display_name ) . ' (@' . $responsable_legado->user_login . ')' ); ?>
								</option>
							<?php endif; ?>
							<?php
							foreach ( $voluntarios as $v ) :
								$nombre = ! empty( $v->first_name ) ? $v->first_name : $v->display_name;
								?>
								<option value="<?php echo (int) $v->ID; ?>" <?php selected( $id_responsable, $v->ID ); ?>>
									<?php echo esc_html( '' !== $v->user_login ? $nombre . ' (@' . $v->user_login . ')' : $nombre ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php if ( $aviso_personas ) : ?>
							<p class="description" style="margin-top:.4rem;"><?php echo esc_html( $aviso_personas ); ?></p>
						<?php endif; ?>
					</div>

					<h2 style="grid-column:1/-1;margin-top:1rem;padding-bottom:.5rem;border-bottom:1px solid var(--bde-border,#ccc);">
						<?php esc_html_e( 'Estado y Actividad', 'convoca-shifts' ); ?>
					</h2>

					<div class="convoca-field">
						<label for="convoca_shifts_estado"><?php esc_html_e( 'Estado del centro', 'convoca-shifts' ); ?></label>
						<select id="convoca_shifts_estado" name="convoca_shifts_estado" onchange="document.getElementById('convoca_shifts_ocupado_fields').style.display=this.value==='abierto_ocupado'?'':'none';">
							<option value="abierto_disponible" <?php selected( $estado, 'abierto_disponible' ); ?>><?php esc_html_e( '🟡 Pendiente (Abierto)', 'convoca-shifts' ); ?></option>
							<option value="abierto_ocupado" <?php selected( $estado, 'abierto_ocupado' ); ?>><?php esc_html_e( '🔵 Ocupado (Actividad)', 'convoca-shifts' ); ?></option>
							<option value="cerrado" <?php selected( $estado, 'cerrado' ); ?>><?php esc_html_e( '🔴 Cerrado', 'convoca-shifts' ); ?></option>
							<option value="cubierto" <?php selected( $estado, 'cubierto' ); ?>><?php esc_html_e( '🟢 Cubierto', 'convoca-shifts' ); ?></option>
						</select>
					</div>

					<div></div>

					<div id="convoca_shifts_ocupado_fields" style="grid-column:1/-1;<?php echo $estado === 'abierto_ocupado' ? '' : 'display:none;'; ?> background:var(--wp--preset--color--gris-piedra,#f4f4f4);padding:20px;border-radius:8px;">
						<div class="convoca-grid-2">
							<div class="convoca-field">
								<label for="convoca_shifts_actividad_term"><?php esc_html_e( 'Actividad', 'convoca-shifts' ); ?></label>
								<select id="convoca_shifts_actividad_term" name="convoca_shifts_actividad_term">
									<option value="0"><?php esc_html_e( '— Seleccionar —', 'convoca-shifts' ); ?></option>
									<?php foreach ( $all_actividades as $term ) : ?>
										<option value="<?php echo (int) $term->term_id; ?>" <?php selected( $current_actividad, $term->term_id ); ?>>
											<?php echo esc_html( $term->name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="convoca-field">
								<label for="convoca_shifts_monitor_select"><?php esc_html_e( 'Monitor/a', 'convoca-shifts' ); ?></label>
								<select id="convoca_shifts_monitor_select" name="convoca_shifts_monitor_user">
									<option value="0"><?php esc_html_e( '— Sin monitor —', 'convoca-shifts' ); ?></option>
									<?php foreach ( $all_monitores as $mu ) : ?>
										<option value="<?php echo (int) $mu->ID; ?>" <?php selected( $current_monitor, $mu->ID ); ?>>
											<?php echo esc_html( $mu->display_name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>

					<div class="convoca-field" style="grid-column:1/-1;">
						<div class="convoca-check-group">
							<input type="checkbox" id="convoca_shifts_necesita_apoyo" name="convoca_shifts_necesita_apoyo" value="1" <?php checked( $apoyo, 1 ); ?>>
							<label for="convoca_shifts_necesita_apoyo"><?php esc_html_e( '🛟 Necesita apoyo (sin llaves / acompañamiento)', 'convoca-shifts' ); ?></label>
						</div>
					</div>

					<h2 style="grid-column:1/-1;margin-top:1rem;padding-bottom:.5rem;border-bottom:1px solid var(--bde-border,#ccc);">
						<?php esc_html_e( 'Seguimiento', 'convoca-shifts' ); ?>
					</h2>

					<div class="convoca-field" style="grid-column:1/-1;">
						<label for="convoca_shifts_estado_real"><?php esc_html_e( 'Estado de asistencia', 'convoca-shifts' ); ?></label>
						<select id="convoca_shifts_estado_real" name="convoca_shifts_estado_real">
							<option value="pendiente" <?php selected( $estado_real, 'pendiente' ); ?>><?php esc_html_e( '⏳ Pendiente', 'convoca-shifts' ); ?></option>
							<option value="realizado" <?php selected( $estado_real, 'realizado' ); ?>><?php esc_html_e( '✅ Realizado', 'convoca-shifts' ); ?></option>
							<option value="no_asistio" <?php selected( $estado_real, 'no_asistio' ); ?>><?php esc_html_e( '❌ No asistió', 'convoca-shifts' ); ?></option>
							<option value="justificada" <?php selected( $estado_real, 'justificada' ); ?>><?php esc_html_e( '✅ Ausencia justificada', 'convoca-shifts' ); ?></option>
							<option value="cancelada_aviso" <?php selected( $estado_real, 'cancelada_aviso' ); ?>><?php esc_html_e( '↩️ Cancelada con aviso', 'convoca-shifts' ); ?></option>
						</select>
					</div>

					<div class="convoca-field" style="grid-column:1/-1;">
						<label for="convoca_shifts_fecha_aviso"><?php esc_html_e( 'Fecha de aviso (cancelación con aviso)', 'convoca-shifts' ); ?></label>
						<input type="date" id="convoca_shifts_fecha_aviso" name="convoca_shifts_fecha_aviso" value="<?php echo esc_attr( $fecha_aviso ); ?>">
						<p class="description"><?php esc_html_e( 'Solo aplica si la ausencia es "Cancelada con aviso" (aviso previo ≥ 24 h).', 'convoca-shifts' ); ?></p>
					</div>

					<div class="convoca-field" style="grid-column:1/-1;">
						<label for="convoca_shifts_ausencia_motivo"><?php esc_html_e( 'Motivo / justificación de la ausencia', 'convoca-shifts' ); ?></label>
						<textarea id="convoca_shifts_ausencia_motivo" name="convoca_shifts_ausencia_motivo" rows="2" style="width:100%;"><?php echo esc_textarea( $motivo ); ?></textarea>
					</div>
				</div>

				<div style="margin-top:40px;display:flex;justify-content:flex-end;gap:15px;align-items:center;">
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=centro_turno' ) ); ?>" class="convoca-btn convoca-btn-outline">
						&larr; <?php esc_html_e( 'Volver al listado', 'convoca-shifts' ); ?>
					</a>
					<button type="submit" class="convoca-btn convoca-btn-primary">
						<?php echo $is_edit ? esc_html__( 'Guardar cambios', 'convoca-shifts' ) : esc_html__( 'Crear turno', 'convoca-shifts' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Process the form submission.
	 */
	public function handle_save(): void {
		$data = wp_unslash( $_POST );

		$post_id = (int) ( $data['post_id'] ?? 0 );
		$is_edit = $post_id > 0;

		if ( ! isset( $data['_convoca_shifts_nonce'] ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'convoca-shifts' ) );
		}
		if ( ! wp_verify_nonce( $data['_convoca_shifts_nonce'], 'convoca_shifts_save_turno_' . $post_id ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-shifts' ) );
		}

		if ( $is_edit && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos para editar este turno.', 'convoca-shifts' ) );
		} elseif ( ! $is_edit && ! current_user_can( 'convoca_shifts_manage_turnos' ) ) {
			// La primitiva `edit_posts` ya no la tiene el monitor (core#148): la puerta es la del módulo.
			wp_die( esc_html__( 'No tienes permisos para crear turnos.', 'convoca-shifts' ) );
		}

		$fecha          = sanitize_text_field( $data['convoca_shifts_fecha'] ?? '' );
		$hora_ini       = sanitize_text_field( $data['convoca_shifts_hora_ini'] ?? '' );
		$hora_fin       = sanitize_text_field( $data['convoca_shifts_hora_fin'] ?? '' );
		$estado         = sanitize_text_field( $data['convoca_shifts_estado'] ?? 'abierto_disponible' );
		$estado_real    = sanitize_text_field( $data['convoca_shifts_estado_real'] ?? 'pendiente' );
		$id_responsable = (int) ( $data['convoca_shifts_id_responsable'] ?? 0 );
		$necesita_apoyo = isset( $data['convoca_shifts_necesita_apoyo'] ) ? 1 : 0;
		$fecha_aviso    = sanitize_text_field( $data['convoca_shifts_fecha_aviso'] ?? '' );
		$motivo         = sanitize_textarea_field( $data['convoca_shifts_ausencia_motivo'] ?? '' );

		// H-140: listas blancas, fecha y horas válidas, y horario dentro de apertura/cierre.
		$estados_reales = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' );
		$estados_turno  = array( 'abierto_disponible', 'abierto_ocupado', 'cerrado', 'cancelado', 'cubierto' );

		if ( ! in_array( $estado, $estados_turno, true ) ) {
			$estado = 'abierto_disponible';
		}
		if ( ! in_array( $estado_real, $estados_reales, true ) ) {
			$estado_real = 'pendiente';
		}

		$fecha_valida = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $fecha );
		if ( $fecha_valida ) {
			$fecha_dt     = \DateTimeImmutable::createFromFormat( '!Y-m-d', $fecha );
			$errores      = \DateTimeImmutable::getLastErrors();
			$fecha_valida = false !== $fecha_dt
				&& $fecha_dt->format( 'Y-m-d' ) === $fecha
				&& ( false === $errores || ( 0 === $errores['warning_count'] && 0 === $errores['error_count'] ) );
		}
		if ( ! $fecha_valida ) {
			wp_die( esc_html__( 'La fecha del turno no es válida.', 'convoca-shifts' ) );
		}

		$hora_valida = static function ( string $hora ): bool {
			return '' === $hora || 1 === preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora );
		};
		if ( ! $hora_valida( $hora_ini ) || ! $hora_valida( $hora_fin ) ) {
			wp_die( esc_html__( 'La hora del turno no es válida.', 'convoca-shifts' ) );
		}

		$limit_open  = Horario::apertura();
		$limit_close = Horario::cierre();
		if ( '' !== $hora_ini ) {
			if ( $hora_ini < $limit_open ) {
				$hora_ini = $limit_open;
			}
			if ( $hora_ini > $limit_close ) {
				$hora_ini = $limit_close;
			}
		}
		if ( '' !== $hora_fin ) {
			if ( $hora_fin < $limit_open ) {
				$hora_fin = $limit_open;
			}
			if ( $hora_fin > $limit_close ) {
				$hora_fin = $limit_close;
			}
		}
		if ( '' !== $hora_ini && '' !== $hora_fin && $hora_ini >= $hora_fin ) {
			$hora_ini = $limit_open;
			$hora_fin = $limit_close;
		}

		// Sin hora, «fecha . ' ' . '' . ':00'» producía «2026-10-23 :00», que no es una fecha válida:
		// strtotime() devolvía false y el aviso salía «del  a las » (shifts#20). Se guarda una fecha
		// completa y se anota aparte que el turno no tiene hora, para no inventarla al contarla.
		$sin_hora     = ( '' === $hora_ini );
		$datetime_str = $fecha . ' ' . ( $sin_hora ? '00:00:00' : $hora_ini . ':00' );

		// Estado y persona ANTES de guardar: el libro de horas necesita saber a quién hay que revocarle
		// las horas si el turno se reasigna o se desmarca (shifts#51 y #52).
		$estado_real_anterior = $is_edit ? (string) get_post_meta( $post_id, '_estado_real', true ) : '';
		$responsable_anterior = $is_edit ? (int) get_post_meta( $post_id, '_id_responsable', true ) : 0;

		if ( $is_edit ) {
			// Update existing post.
			convoca_shifts_actualizar_turno(
				array(
					'ID'            => $post_id,
					'post_date'     => $datetime_str,
					'post_date_gmt' => get_gmt_from_date( $datetime_str ),
				)
			);
		} else {
			// Create new.
			$title   = '🟡 Pendiente';
			$post_id = wp_insert_post(
				array(
					'post_type'     => 'centro_turno',
					'post_title'    => $title,
					'post_date'     => $datetime_str,
					'post_date_gmt' => get_gmt_from_date( $datetime_str ),
					'post_status'   => 'publish',
				)
			);
			if ( ! $post_id ) {
				wp_die( esc_html__( 'Error al crear el turno.', 'convoca-shifts' ) );
			}
			// WP 7.1.5 deja en `future` lo que nace con fecha futura aunque se pida `publish` (#122).
			convoca_shifts_mantener_publicado( (int) $post_id );
		}

		// Save meta.
		update_post_meta( $post_id, '_fecha_inicio', $datetime_str );
		update_post_meta( $post_id, '_sin_hora', $sin_hora ? 1 : 0 );
		update_post_meta( $post_id, '_hora_fin', $hora_fin );
		update_post_meta( $post_id, '_estado', $estado );
		update_post_meta( $post_id, '_estado_real', $estado_real );
		update_post_meta( $post_id, '_necesita_apoyo', $necesita_apoyo );
		// Sólo se asigna a quien está en la lista; si no, se conserva lo que había.
		$id_responsable = Personas_Asignables::id_a_guardar( (int) $id_responsable, 'voluntario', (int) get_post_meta( $post_id, '_id_responsable', true ) );
		update_post_meta( $post_id, '_id_responsable', $id_responsable );
		update_post_meta( $post_id, '_convoca_fecha_aviso', $fecha_aviso );
		update_post_meta( $post_id, '_convoca_ausencia_motivo', $motivo );

		// El editor propio es la ruta principal (la edición nativa redirige aquí): cambiar la asistencia
		// tiene que pasar por el libro igual que la edición rápida y las acciones en bloque. También al
		// crear (H-139): registrar un turno pasado ya cumplido acredita sus horas.
		if ( ( $estado_real !== $estado_real_anterior || $id_responsable !== $responsable_anterior ) && class_exists( '\Convoca\Shifts\Hour_Sync' ) ) {
			\Convoca\Shifts\Hour_Sync::cambiar_asistencia( $post_id, (int) $id_responsable, (string) $estado_real, $responsable_anterior, $estado_real_anterior );
		}

		// D11/D12: contabilizar la ausencia y enviar avisos si procede.
		if ( class_exists( 'Convoca\Shifts\No_Show_Manager' ) ) {
			\Convoca\Shifts\No_Show_Manager::handle_attendance_change( $post_id, $id_responsable, $estado_real );
		}

		// Save taxonomies.
		$actividad_term = (int) ( $data['convoca_shifts_actividad_term'] ?? 0 );
		wp_set_post_terms( $post_id, $actividad_term > 0 ? array( $actividad_term ) : array(), 'convoca_shifts_actividad' );

		$monitor_user = Personas_Asignables::id_a_guardar( (int) ( $data['convoca_shifts_monitor_user'] ?? 0 ), 'monitor', (int) get_post_meta( $post_id, '_monitor', true ) );
		update_post_meta( $post_id, '_monitor', $monitor_user > 0 ? $monitor_user : '' );

		// Sync the post (title, status) using existing function.
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_sync_turno_on_save' ) ) {
			$post = get_post( $post_id );
			convoca_shifts_sync_turno_on_save( $post_id, $post, $is_edit );
		}

		// Log the activity.
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
			$action_type = $is_edit ? 'turno_actualizado' : 'turno_creado';
			convoca_shifts_log_activity(
				get_current_user_id(),
				$post_id,
				$action_type,
				array(
					'origen' => 'editor_custom',
					'estado' => $estado,
				)
			);
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=centro_turno&page=' . self::SLUG . '&id=' . $post_id ) );
		exit;
	}
}
