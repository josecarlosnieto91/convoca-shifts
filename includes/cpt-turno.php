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
 * Force post status to 'publish' for centro_turno, even if dated in the future.
 * This prevents shifts from disappearing into "Scheduled" status.
 */
/**
 * Centralized logic to sync shift Title and Status on every save.
 * This handles Full Edit, Quick Edit, and REST API updates.
 */
/**
 * Centralized logic to sync shift Title and Status on every save.
 */
add_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_sync_turno_on_save', 20, 3 );
function convoca_shifts_sync_turno_on_save( mixed $post_id, mixed $post, mixed $update ): void {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( $post->post_type !== 'centro_turno' ) {
		return;
	}

	// Remove action to prevent infinite loop (must match the FQN used in add_action).
	remove_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_sync_turno_on_save', 20 );

	try {
		// Contract: keep _fecha_inicio in sync with post_date (WP native edits change post_date only).
		$fecha_inicio_actual = get_post_meta( $post_id, '_fecha_inicio', true );
		if ( $fecha_inicio_actual !== $post->post_date ) {
			update_post_meta( $post_id, '_fecha_inicio', $post->post_date );
		}

		// 1. Identify the Responsible ID.
		$id_responsable = (int) get_post_meta( $post_id, '_id_responsable', true );

		// 2. Sync Title.
		$estado    = get_post_meta( $post_id, '_estado', true );
		$new_title = '';

		if ( $estado === 'cerrado' ) {
			$new_title = '🔴 Centro Cerrado';
		} elseif ( $estado === 'abierto_ocupado' ) {
			$actividad_name = '';
			$terms          = wp_get_post_terms( $post_id, 'convoca_shifts_actividad' );
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				$actividad_name = $terms[0]->name;
			}

			$monitor_name    = '';
			$monitor_user_id = (int) get_post_meta( $post_id, '_monitor', true );
			if ( $monitor_user_id > 0 ) {
				$monitor_user = get_userdata( $monitor_user_id );
				$monitor_name = $monitor_user ? $monitor_user->display_name : '';
			}

			if ( ! empty( $actividad_name ) ) {
				$new_title = '🔵 ' . $actividad_name;
			} else {
				$new_title = '🔵 Ocupado' . ( ! empty( $monitor_name ) ? ' - ' . $monitor_name : '' );
			}
		} elseif ( $id_responsable > 0 ) {
			$u         = get_userdata( $id_responsable );
			$nombre    = ( $u && ! empty( $u->first_name ) ) ? $u->first_name : ( $u ? $u->display_name : 'Usuario' );
			$new_title = '🟢 Cubierto - ' . $nombre;
		} else {
			$new_title = '🟡 Pendiente';
		}

		// 3. Update Title and Status if needed.
		$update_data = array();
		if ( $post->post_title !== $new_title ) {
			$update_data['post_title'] = $new_title;
		}

		// Force Publish Status (Avoid "Scheduled" bug).
		if ( $post->post_status === 'future' ) {
			$update_data['post_status'] = 'publish';
		}

		if ( ! empty( $update_data ) ) {
			$update_data['ID'] = $post_id;
			convoca_shifts_actualizar_turno( $update_data );
			// El propio `wp_update_post()` puede volver a dejarlo en `future` (issue #122).
			convoca_shifts_mantener_publicado( (int) $post_id );
		}
	} finally {
		// Re-add action regardless of errors (only if missing, to avoid stacking duplicates).
		if ( ! has_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_sync_turno_on_save' ) ) {
			add_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_sync_turno_on_save', 20, 3 );
		}
	}
}

/**
 * Quita las metas internas del turno de la respuesta REST para quien no gestiona turnos.
 *
 * `auth_callback` en `register_meta` autoriza las ESCRITURAS, no las lecturas: con `show_in_rest` a true la
 * meta viaja igual en la respuesta, así que `/wp/v2/centro_turno` seguía sirviendo el responsable, las notas,
 * el monitor, el motivo de ausencia y la fecha de aviso a quien preguntara sin sesión (issue #4). El filtro
 * es lo que cierra la lectura.
 *
 * @param \WP_REST_Response $response Respuesta del turno.
 * @return \WP_REST_Response
 */
/**
 * Estados de turno con su etiqueta, insignia y color: fuente única (issue #104).
 *
 * Incluye `cubierto`, valor heredado de siembras antiguas que el plugin no produce pero que existe en
 * sitios reales: se conserva y se pinta igual en listado, filtro, calendario y editor.
 *
 * @return array<string, array{label:string, badge:string, color:string, text:string}>
 */
function convoca_shifts_estados_turno(): array {
	return array(
		'abierto_disponible' => array(
			'label' => __( '🟡 Pendiente', 'convoca-shifts' ),
			'badge' => 'convoca-badge--warning',
			'color' => '#f1c40f',
			'text'  => '#1a1a1a',
		),
		'abierto_ocupado'    => array(
			'label' => __( '🔵 Ocupado', 'convoca-shifts' ),
			'badge' => 'convoca-badge--info',
			'color' => '#3498db',
			'text'  => '#1a1a1a',
		),
		'cerrado'            => array(
			'label' => __( '🔴 Cerrado', 'convoca-shifts' ),
			'badge' => 'convoca-badge--error',
			'color' => '#c0392b',
			'text'  => '#ffffff',
		),
		'cubierto'           => array(
			'label' => __( '🟢 Cubierto', 'convoca-shifts' ),
			'badge' => 'convoca-badge--success',
			'color' => '#2ecc71',
			'text'  => '#1a1a1a',
		),
	);
}

/**
 * Título público de un turno: estado, sin nombre de responsable ni monitor.
 *
 * @param string $estado         Estado del turno.
 * @param int    $responsable_id Persona que lo cubre.
 * @return string
 */
function convoca_shifts_titulo_publico( $estado, $responsable_id ) {
	if ( 'cerrado' === $estado ) {
		return '🔴 Centro Cerrado';
	}
	if ( 'abierto_ocupado' === $estado ) {
		return '🔵 Ocupado';
	}
	if ( 'cubierto' === $estado || (int) $responsable_id > 0 ) {
		return '🟢 Cubierto';
	}
	return '🟡 Pendiente';
}

/**
 * Quita de la respuesta REST del turno lo que no es público.
 *
 * @param \WP_REST_Response $response Respuesta del turno.
 * @return \WP_REST_Response
 */
function convoca_shifts_filtrar_metas_privadas( \WP_REST_Response $response ): \WP_REST_Response {
	if ( current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' ) ) {
		return $response;
	}

	$datos = $response->get_data();
	$id    = (int) ( $datos['id'] ?? 0 );
	$meta  = ( isset( $datos['meta'] ) && is_array( $datos['meta'] ) ) ? $datos['meta'] : array();

	// El título guardado lleva el nombre del responsable o del monitor. Sin permiso,
	// /wp/v2/centro_turno debe devolver solo el estado (#4).
	if ( isset( $datos['title']['rendered'] ) && $id > 0 ) {
		$estado                     = (string) ( $meta['_estado'] ?? get_post_meta( $id, '_estado', true ) );
		$resp_id                    = (int) ( $meta['_id_responsable'] ?? get_post_meta( $id, '_id_responsable', true ) );
		$datos['title']['rendered'] = convoca_shifts_titulo_publico( $estado, $resp_id );
	}

	if ( ! isset( $datos['meta'] ) || ! is_array( $datos['meta'] ) ) {
		$response->set_data( $datos );
		return $response;
	}

	// `author` tampoco sale: identificaba a quien creó el turno, y ese quien es el voluntario cuando el
	// turno llega por la ruta pública (shifts#65).
	unset( $datos['author'] );

	$privadas = array(
		'_id_responsable',
		'_notas',
		'_necesita_apoyo',
		'_estado_real',
		'_monitor',
		'_convoca_ausencia_motivo',
		'_convoca_fecha_aviso',
	);

	foreach ( $privadas as $clave ) {
		unset( $datos['meta'][ $clave ] );
	}

	$response->set_data( $datos );

	return $response;
}
add_filter( 'rest_prepare_centro_turno', __NAMESPACE__ . '\\convoca_shifts_filtrar_metas_privadas', 10, 1 );

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_register_cpt_centro_turno() {
	$labels = array(
		'name'               => _x( 'Turnos', 'Post Type General Name', 'convoca-shifts' ),
		'singular_name'      => _x( 'Turno', 'Post Type Singular Name', 'convoca-shifts' ),
		'menu_name'          => __( 'Turnos Centro', 'convoca-shifts' ),
		'name_admin_bar'     => __( 'Turno', 'convoca-shifts' ),
		'archives'           => __( 'Archivo de Turnos', 'convoca-shifts' ),
		'attributes'         => __( 'Atributos de Turno', 'convoca-shifts' ),
		'parent_item_colon'  => __( 'Turno Padre:', 'convoca-shifts' ),
		'all_items'          => __( 'Todos los Turnos', 'convoca-shifts' ),
		'add_new_item'       => __( 'Añadir Nuevo Turno', 'convoca-shifts' ),
		'add_new'            => __( 'Añadir Nuevo', 'convoca-shifts' ),
		'new_item'           => __( 'Nuevo Turno', 'convoca-shifts' ),
		'edit_item'          => __( 'Editar Turno', 'convoca-shifts' ),
		'update_item'        => __( 'Actualizar Turno', 'convoca-shifts' ),
		'view_item'          => __( 'Ver Turno', 'convoca-shifts' ),
		'view_items'         => __( 'Ver Turnos', 'convoca-shifts' ),
		'search_items'       => __( 'Buscar Turno', 'convoca-shifts' ),
		'not_found'          => __( 'No encontrado', 'convoca-shifts' ),
		'not_found_in_trash' => __( 'No encontrado en la Papelera', 'convoca-shifts' ),
	);
	$args   = array(
		'label'               => __( 'Turno', 'convoca-shifts' ),
		'description'         => __( 'Turnos de apertura del centro social', 'convoca-shifts' ),
		'labels'              => $labels,
		'supports'            => array( 'title', 'editor', 'custom-fields' ),
		'hierarchical'        => false,
		'public'              => false, // We use it via REST/FullCalendar mainly.
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_position'       => 25,
		'menu_icon'           => 'dashicons-calendar-alt',
		'show_in_admin_bar'   => true,
		'show_in_nav_menus'   => false,
		'can_export'          => true,
		'has_archive'         => false,
		'exclude_from_search' => true,
		'publicly_queryable'  => false,
		'show_in_rest'        => true,
		// Capacidades propias, mapeadas a la del plugin: con `post`, los roles nativos (editor,
		// autor) podían editar turnos aunque no tuvieran `convoca_shifts_manage_turnos`
		// (shifts#66).
		//
		// CUIDADO con las tres primitivas POR ENTRADA: WordPress mete en `$post_type_meta_caps` el
		// valor de `edit_post`/`read_post`/`delete_post` de cada tipo registrado, y desde ahí
		// cualquier `current_user_can()` de esa capacidad **sin id de entrada** —el menú, el
		// listado— cae en la rama de `map_meta_cap()` que devuelve `do_not_allow`: el administrador
		// recibía 403 en Turnos (shifts#91). Van con nombre propio y `convoca_shifts_bridge_meta_caps`
		// las traduce a la puerta real cuando hay una entrada delante.
		'capability_type'     => array( 'centro_turno', 'centro_turnos' ),
		'map_meta_cap'        => true,
		'capabilities'        => array(
			'edit_post'              => CONVOCA_SHIFTS_CAP_EDIT_TURNO,
			'read_post'              => CONVOCA_SHIFTS_CAP_READ_TURNO,
			'delete_post'            => CONVOCA_SHIFTS_CAP_DELETE_TURNO,
			'edit_posts'             => 'convoca_shifts_manage_turnos',
			'edit_others_posts'      => 'convoca_shifts_manage_turnos',
			'edit_published_posts'   => 'convoca_shifts_manage_turnos',
			'edit_private_posts'     => 'convoca_shifts_manage_turnos',
			'publish_posts'          => 'convoca_shifts_manage_turnos',
			'read_private_posts'     => 'convoca_shifts_manage_turnos',
			'delete_posts'           => 'convoca_shifts_manage_turnos',
			'delete_others_posts'    => 'convoca_shifts_manage_turnos',
			'delete_published_posts' => 'convoca_shifts_manage_turnos',
			'delete_private_posts'   => 'convoca_shifts_manage_turnos',
			'create_posts'           => 'convoca_shifts_manage_turnos',
		),
	);
	register_post_type( 'centro_turno', $args );

	// Register Taxonomies.
	register_taxonomy(
		'convoca_shifts_actividad',
		'centro_turno',
		array(
			'label'        => __( 'Actividades', 'convoca-shifts' ),
			'rewrite'      => array( 'slug' => 'actividad' ),
			'hierarchical' => true,
			'show_in_rest' => true,
		)
	);

	// Taxonomy Meta for Actividades.
	add_action( 'convoca_shifts_actividad_add_form_fields', 'Convoca\Shifts\convoca_shifts_actividad_add_meta_fields', 10, 2 );
	add_action( 'convoca_shifts_actividad_edit_form_fields', 'Convoca\Shifts\convoca_shifts_actividad_edit_meta_fields', 10, 2 );
	add_action( 'created_convoca_shifts_actividad', 'Convoca\Shifts\convoca_shifts_save_actividad_meta', 10, 2 );
	add_action( 'edited_convoca_shifts_actividad', 'Convoca\Shifts\convoca_shifts_save_actividad_meta', 10, 2 );

	// Monitor: Ahora se usa el rol monitor_actividad (WP user), no taxonomía.

	// Register Meta Fields.
	// `_fecha_inicio` ordena el listado del panel y el calendario, se usa para detectar solapamientos y para
	// impedir apuntarse a un turno pasado: era la unica de las metas del turno que no estaba registrada
	// (shifts#26). Sin ella, quien lea el campo `meta` de /wp/v2/centro_turno no ve el dato que necesita para
	// ordenar, y la mitad del contrato queda declarada y la otra no.
	register_post_meta(
		'centro_turno',
		'_fecha_inicio',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string', // format: Y-m-d H:i:s.
		)
	);
	register_post_meta(
		'centro_turno',
		'_hora_fin',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string', // format: Y-m-d H:i:s.
		)
	);
	register_post_meta(
		'centro_turno',
		'_estado',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string',
			'default'      => 'abierto_disponible', // abierto_disponible, abierto_ocupado, cerrado.
		)
	);
	register_post_meta(
		'centro_turno',
		'_id_responsable',
		array(
			// H-036: fuera de REST. Escribirla por `/wp/v2` se saltaba `Hour_Sync` (no revocaba
			// ni acreditaba horas) y permitía ids que no están en Personas_Asignables.
			'show_in_rest'  => false,
			'auth_callback' => static function ( $allowed = false, $meta_key = '', $object_id = 0, $user_id = 0, $cap = '' ) {
				if ( in_array( $cap, array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) ) {
					return false;
				}
				return current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
			},
			'single'        => true,
			'type'          => 'integer',
			'default'       => 0,
		)
	);
	register_post_meta(
		'centro_turno',
		'_notas',
		array(
			'show_in_rest'  => true,
			// Sin `auth_callback`, la meta viaja por `/wp/v2/centro_turno` a quien pregunte sin sesión.
			'auth_callback' => static function () {
				return current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
			},
			'single'        => true,
			'type'          => 'string',
		)
	);
	register_post_meta(
		'centro_turno',
		'_necesita_apoyo',
		array(
			'show_in_rest'  => true,
			// Sin `auth_callback`, la meta viaja por `/wp/v2/centro_turno` a quien pregunte sin sesión.
			'auth_callback' => static function () {
				return current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
			},
			'single'        => true,
			'type'          => 'boolean',
			'default'       => false,
		)
	);
	register_post_meta(
		'centro_turno',
		'_estado_real',
		array(
			// H-036: fuera de REST por la misma razón que `_id_responsable`: marcarla como
			// `realizado` por `/wp/v2` dejaba el turno sin horas en el libro, y cualquier otro
			// estado revocaba sin pasar por la puerta.
			'show_in_rest'  => false,
			'auth_callback' => static function ( $allowed = false, $meta_key = '', $object_id = 0, $user_id = 0, $cap = '' ) {
				if ( in_array( $cap, array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) ) {
					return false;
				}
				return current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
			},
			'single'        => true,
			'type'          => 'string',
			'default'       => 'pendiente', // pendiente, realizado, no_asistio, justificada, cancelada_aviso.
		)
	);
	register_post_meta(
		'centro_turno',
		'_convoca_fecha_aviso',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string', // Y-m-d, fecha del aviso para cancelada_aviso.
			'default'      => '',
		)
	);
	register_post_meta(
		'centro_turno',
		'_convoca_ausencia_motivo',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string',
			'default'      => '',
		)
	);
	register_post_meta(
		'centro_turno',
		'_actividad',
		array(
			'show_in_rest' => true,
			'single'       => true,
			'type'         => 'string',
		)
	);
	register_post_meta(
		'centro_turno',
		'_monitor',
		array(
			'show_in_rest'  => true,
			// Sin `auth_callback`, la meta viaja por `/wp/v2/centro_turno` a quien pregunte sin sesión.
			'auth_callback' => static function () {
				return current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
			},
			'single'        => true,
			'type'          => 'string',
		)
	);
}
/**
 * Traduce las capacidades POR ENTRADA del turno a la puerta real del plugin.
 *
 * `edit_post`, `read_post` y `delete_post` no pueden ser una capacidad global (ver el comentario en
 * el registro del CPT): WordPress las mete en `$post_type_meta_caps` y cualquier comprobación sin id
 * de entrada devuelve `do_not_allow`. Aquí, con la entrada delante, se resuelven contra
 * `convoca_shifts_manage_turnos`, que es la que llevan los roles.
 *
 * @param array<int,string> $caps    Capacidades primitivas que WordPress va a exigir.
 * @param string            $cap     Capacidad que se está comprobando.
 * @param int               $user_id Usuario.
 * @param array<int,mixed>  $args    Argumentos (el id de la entrada, si lo hay).
 * @return array<int,string>
 */
function convoca_shifts_bridge_meta_caps( $caps, $cap, $user_id, $args ) {
	unset( $user_id, $args );

	if ( in_array( $cap, array( CONVOCA_SHIFTS_CAP_EDIT_TURNO, CONVOCA_SHIFTS_CAP_READ_TURNO, CONVOCA_SHIFTS_CAP_DELETE_TURNO ), true ) ) {
		return array( 'convoca_shifts_manage_turnos' );
	}

	return $caps;
}
add_filter( 'map_meta_cap', 'Convoca\Shifts\convoca_shifts_bridge_meta_caps', 10, 4 );

add_action( 'init', 'Convoca\Shifts\convoca_shifts_register_cpt_centro_turno' );

// Add metabox for UI configuration of Necesita Apoyo.
add_action( 'add_meta_boxes', 'Convoca\Shifts\convoca_shifts_add_turno_metaboxes' );
function convoca_shifts_add_turno_metaboxes(): void {
	add_meta_box(
		'convoca_shifts_turno_opciones',
		__( 'Opciones de Turno', 'convoca-shifts' ),
		'convoca_shifts_turno_opciones_html',
		'centro_turno',
		'side',
		'default'
	);
}

function convoca_shifts_turno_opciones_html( mixed $post ): void {
	$apoyo       = get_post_meta( $post->ID, '_necesita_apoyo', true );
	$estado_real = get_post_meta( $post->ID, '_estado_real', true );
	$estado      = get_post_meta( $post->ID, '_estado', true );

	// Get current taxonomy terms.
	$term_actividad    = wp_get_post_terms( $post->ID, 'convoca_shifts_actividad', array( 'fields' => 'ids' ) );
	$current_actividad = ( is_array( $term_actividad ) && array() !== $term_actividad ) ? (int) $term_actividad[0] : 0;

	$current_monitor = (int) get_post_meta( $post->ID, '_monitor', true );

	$id_responsable = (int) get_post_meta( $post->ID, '_id_responsable', true );
	if ( ! $estado_real ) {
		$estado_real = 'pendiente';
	}

	// Las personas del selector las aporta quien las gestiona; sin aportantes, no hay selector.
	$voluntarios = Personas_Asignables::lista( 'voluntario' );

	wp_nonce_field( 'convoca_shifts_turno_meta_action', 'convoca_shifts_turno_meta_nonce' );
	?>
	<p>
		<label for="convoca_shifts_id_responsable"><strong><?php esc_html_e( '👤 Responsable Asignado:', 'convoca-shifts' ); ?></strong></label><br>
		<select name="convoca_shifts_id_responsable" id="convoca_shifts_id_responsable" style="width:100%; margin-top:5px;">
			<option value="0"><?php esc_html_e( '— Sin asignar —', 'convoca-shifts' ); ?></option>
			<?php
			foreach ( $voluntarios as $v ) :
				$nombre = ! empty( $v->first_name ) ? $v->first_name : $v->display_name;
				?>
				<option value="<?php echo esc_attr( (string) $v->ID ); ?>" <?php selected( $id_responsable, $v->ID ); ?>>
					<?php echo esc_html( $nombre . ' (@' . $v->user_login . ')' ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</p>
	<hr>
	<p>
		<label for="convoca_shifts_estado"><strong><?php esc_html_e( 'Estado del Centro:', 'convoca-shifts' ); ?></strong></label><br>
		<select name="convoca_shifts_estado" id="convoca_shifts_estado" style="width:100%; margin-top:5px;">
			<option value="abierto_disponible" <?php selected( $estado, 'abierto_disponible' ); ?>><?php esc_html_e( '🟡 Pendiente (Abierto)', 'convoca-shifts' ); ?></option>
			<option value="abierto_ocupado" <?php selected( $estado, 'abierto_ocupado' ); ?>><?php esc_html_e( '🔵 Ocupado (Actividad)', 'convoca-shifts' ); ?></option>
			<option value="cerrado" <?php selected( $estado, 'cerrado' ); ?>><?php esc_html_e( '🔴 Cerrado', 'convoca-shifts' ); ?></option>
		</select>
	</p>
	<div id="convoca_shifts_ocupado_fields" style="<?php echo ( $estado === 'abierto_ocupado' ) ? '' : 'display:none;'; ?> background:#f0f7ff; padding:10px; border-radius:4px; margin-top:5px;">
		<label for="convoca_shifts_actividad_term"><strong><?php esc_html_e( 'Actividad:', 'convoca-shifts' ); ?></strong></label>
		<?php
		wp_dropdown_categories(
			array(
				'show_option_none' => __( '— Seleccionar Actividad —', 'convoca-shifts' ),
				'taxonomy'         => 'convoca_shifts_actividad',
				'name'             => 'convoca_shifts_actividad_term',
				'selected'         => $current_actividad,
				'orderby'          => 'name',
				'hierarchical'     => true,
				'hide_empty'       => false,
				'class'            => 'widefat',
			)
		);
		?>
		<p class="description"><?php esc_html_e( 'Gestiona actividades desde el menú lateral.', 'convoca-shifts' ); ?></p>

		<label for="convoca_shifts_monitor_select"><strong><?php esc_html_e( 'Monitor/a:', 'convoca-shifts' ); ?></strong></label>
		<select id="convoca_shifts_monitor_select" name="convoca_shifts_monitor_user" style="width:100%;">
			<option value="0"><?php esc_html_e( '— Sin monitor —', 'convoca-shifts' ); ?></option>
			<?php
			$monitor_users = Personas_Asignables::lista( 'monitor' );
			foreach ( $monitor_users as $mu ) :
				$sel = (int) $current_monitor === $mu->ID ? 'selected="selected"' : '';
				?>
				<option value="<?php echo esc_attr( (string) $mu->ID ); ?>" <?php echo esc_attr( $sel ); ?>>
					<?php echo esc_html( $mu->display_name ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Asigna un usuario con rol monitor_actividad.', 'convoca-shifts' ); ?></p>
	</p>
	<?php
}

add_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_save_turno_meta' );
function convoca_shifts_save_turno_meta( mixed $post_id ): void {
	if ( ! isset( $_POST['convoca_shifts_turno_meta_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['convoca_shifts_turno_meta_nonce'] ), 'convoca_shifts_turno_meta_action' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$apoyo = isset( $_POST['convoca_shifts_necesita_apoyo'] ) ? 1 : 0;
	update_post_meta( $post_id, '_necesita_apoyo', $apoyo );

	// Dos listas blancas (shifts#72): `_estado_real` y `_estado` son lo que decide si un turno acredita
	// horas y en qué estado sale en el calendario. Escribir ahí una cadena cualquiera —desde un POST
	// manipulado o desde una versión futura del formulario— deja el turno en un estado que no existe.
	$estados_reales = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' );
	$estados_turno  = array( 'abierto_disponible', 'abierto_ocupado', 'cerrado', 'cancelado' );

	$nuevo_real = isset( $_POST['convoca_shifts_estado_real'] ) ? sanitize_text_field( wp_unslash( $_POST['convoca_shifts_estado_real'] ) ) : '';
	if ( in_array( $nuevo_real, $estados_reales, true ) ) {
		update_post_meta( $post_id, '_estado_real', $nuevo_real );
	}

	$nuevo_estado = isset( $_POST['convoca_shifts_estado'] ) ? sanitize_text_field( wp_unslash( $_POST['convoca_shifts_estado'] ) ) : '';
	if ( in_array( $nuevo_estado, $estados_turno, true ) ) {
		update_post_meta( $post_id, '_estado', $nuevo_estado );
	}

	if ( isset( $_POST['convoca_shifts_actividad_term'] ) ) {
		$term_id = (int) $_POST['convoca_shifts_actividad_term'];
		wp_set_post_terms( $post_id, $term_id > 0 ? array( $term_id ) : array(), 'convoca_shifts_actividad' );
	}

	if ( isset( $_POST['convoca_shifts_monitor_user'] ) ) {
		$user_id = Personas_Asignables::id_a_guardar( (int) $_POST['convoca_shifts_monitor_user'], 'monitor', (int) get_post_meta( $post_id, '_monitor', true ) );
		update_post_meta( $post_id, '_monitor', $user_id > 0 ? $user_id : '' );
	}

	if ( isset( $_POST['convoca_shifts_id_responsable'] ) ) {
		$old_id = (int) get_post_meta( $post_id, '_id_responsable', true );
		// Sólo se asigna a quien está en la lista; si no, se queda lo que había (no se borra nada).
		$new_id = Personas_Asignables::id_a_guardar( (int) $_POST['convoca_shifts_id_responsable'], 'voluntario', $old_id );

		if ( $new_id !== $old_id ) {
			update_post_meta( $post_id, '_id_responsable', $new_id );

			// If we assign a volunteer, and it was "disponible", keep it "disponible" (it will be green now).
			$current_state = get_post_meta( $post_id, '_estado', true );
			if ( $current_state !== 'cerrado' && $current_state !== 'abierto_ocupado' ) {
				update_post_meta( $post_id, '_estado', 'abierto_disponible' );
			}

			update_post_meta( $post_id, '_estado_real', 'pendiente' );

			if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
				$action = ( $new_id > 0 ) ? 'turno_asignado' : 'turno_desasignado';
				convoca_shifts_log_activity( get_current_user_id(), $post_id, $action, array( 'voluntario_id' => $new_id ) );
			}
		}
	}
}

// --- Admin List Enhancements ---.

add_filter( 'manage_centro_turno_posts_columns', 'Convoca\Shifts\convoca_shifts_set_custom_edit_centro_turno_columns' );
/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_set_custom_edit_centro_turno_columns( mixed $columns ) {
	$new_columns = array();
	foreach ( $columns as $key => $value ) {
		if ( $key === 'date' ) {
			$new_columns['responsable'] = __( 'Responsable', 'convoca-shifts' );
			$new_columns['estado_real'] = __( 'Asistencia', 'convoca-shifts' );
		}
		$new_columns[ $key ] = $value;
	}
	return $new_columns;
}

add_action( 'manage_centro_turno_posts_custom_column', 'Convoca\Shifts\convoca_shifts_custom_centro_turno_column', 10, 2 );
function convoca_shifts_custom_centro_turno_column( mixed $column, mixed $post_id ): void {
	switch ( $column ) {
		case 'responsable':
			$id = get_post_meta( $post_id, '_id_responsable', true );
			if ( $id ) {
				$user = get_userdata( $id );
				if ( $user ) {
					$nombre = ! empty( $user->first_name ) ? $user->first_name : $user->display_name;
					echo '<strong>👤 ' . esc_html( $nombre ) . '</strong>';
				} else {
					echo '—';
				}
			} else {
				echo '<span style="color:#94a3b8;">' . esc_html__( 'Sin asignar', 'convoca-shifts' ) . '</span>';
			}
			break;
		case 'estado_real':
			$estado = get_post_meta( $post_id, '_estado_real', true );
			if ( ! $estado ) {
				$estado = 'pendiente';
			}

			$badges = array(
				'pendiente'       => __( '<span class="badge-cst badge-pending">⏳ Pendiente</span>', 'convoca-shifts' ),
				'realizado'       => __( '<span class="badge-cst badge-success">✅ Realizado</span>', 'convoca-shifts' ),
				'no_asistio'      => __( '<span class="badge-cst badge-danger">❌ No asistió</span>', 'convoca-shifts' ),
				'justificada'     => __( '<span class="badge-cst badge-info">✅ Ausencia justificada</span>', 'convoca-shifts' ),
				'cancelada_aviso' => __( '<span class="badge-cst badge-info">↩️ Cancelada con aviso</span>', 'convoca-shifts' ),
			);

			$badge_html = isset( $badges[ $estado ] ) ? $badges[ $estado ] : esc_html( $estado );
			echo '<div style="margin-bottom:8px;">' . wp_kses_post( $badge_html ) . '</div>';

			$id_responsable = (int) get_post_meta( $post_id, '_id_responsable', true );

			// Quick Actions only if someone is assigned.
			if ( $id_responsable > 0 ) {
				$base_url = admin_url( 'edit.php?post_type=centro_turno&convoca_shifts_action=mark_attendance&post=' . $post_id );
				$nonce    = wp_create_nonce( 'convoca_shifts_attendance_' . $post_id );

				echo '<div class="convoca-shifts-row-actions" style="font-size:11px; margin-top: 6px;">';
				echo '<a href="' . esc_url(
					add_query_arg(
						array(
							'status'   => 'realizado',
							'_wpnonce' => $nonce,
						),
						$base_url
					)
				) . '" style="color:var(--wp--preset--color--verde, #166534); text-decoration:none;">[Marcar OK]</a> | ';
				echo '<a href="' . esc_url(
					add_query_arg(
						array(
							'status'   => 'no_asistio',
							'_wpnonce' => $nonce,
						),
						$base_url
					)
				) . '" style="color:var(--wp--preset--color--granate, #991b1b); text-decoration:none;">[No asistió]</a>';

				echo '</div>';
			}

			// Hidden fields for Quick Edit.
			echo '<div class="convoca-shifts-quick-edit-data" style="display:none;">';
			echo '<div class="convoca_shifts_id_responsable">' . esc_html( (string) $id_responsable ) . '</div>';
			echo '<div class="convoca_shifts_estado_real">' . esc_attr( $estado ) . '</div>';
			echo '</div>';
			break;
	}
}

add_action( 'admin_head', 'Convoca\Shifts\convoca_shifts_admin_list_styles' );
function convoca_shifts_admin_list_styles(): void {
	$screen = get_current_screen();
	if ( $screen && $screen->id === 'edit-centro_turno' ) {
		wp_enqueue_style( 'convoca-shifts-style' );
	}
}

add_action( 'admin_init', 'Convoca\Shifts\convoca_shifts_handle_admin_attendance_action' );
function convoca_shifts_handle_admin_attendance_action(): void {
	$get_data = wp_unslash( $_GET );
	if ( isset( $get_data['convoca_shifts_action'] ) && $get_data['convoca_shifts_action'] === 'mark_attendance' && isset( $get_data['post'] ) ) {
		$post_id = intval( $get_data['post'] );
		check_admin_referer( 'convoca_shifts_attendance_' . $post_id );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos para editar este turno.', 'convoca-shifts' ) );
		}

		$status         = sanitize_text_field( $get_data['status'] ?? '' );
		$id_responsable = (int) get_post_meta( $post_id, '_id_responsable', true );

		$allowed_statuses = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' );
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			wp_die( esc_html__( 'Estado de asistencia no válido.', 'convoca-shifts' ) );
		}

		if ( $status === 'realizado' && $id_responsable === 0 ) {
			// Cannot mark as done if nobody is assigned.
			wp_die( esc_html__( 'No se puede marcar como realizado un turno sin responsable asignado.', 'convoca-shifts' ) );
		}

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );

		try {
			update_post_meta( $post_id, '_estado_real', $status );

			// Las horas dentro de **esta** transacción (shifts#58): `Hour_Sync` no abre la suya, porque
			// `START TRANSACTION` confirma implícitamente la de fuera y el `ROLLBACK` de aquí no deshacía
			// nada. Si falla, se lanza y el `catch` de abajo deshace el cambio de estado también.
			if ( class_exists( '\\Convoca\\Shifts\\Hour_Sync' ) ) {
				\Convoca\Shifts\Hour_Sync::sync_hours_to_volunteer_global( $post_id, $id_responsable, $status, true );
			}

			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			\Convoca\Core\Logger::error( 'Error al marcar asistencia: ' . $e->getMessage(), 'Turnos/Admin', $post_id );
			wp_die( esc_html__( 'Error al procesar la asistencia.', 'convoca-shifts' ) );
		}

		// D11/D12: contabilizar la ausencia y enviar avisos si procede.
		if ( class_exists( 'Convoca\Shifts\No_Show_Manager' ) ) {
			\Convoca\Shifts\No_Show_Manager::handle_attendance_change( $post_id, $id_responsable, $status );
		}

		// Log activity.
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
			$action = ( $status === 'realizado' ) ? 'asistencia_ok' : 'asistencia_no';
			convoca_shifts_log_activity( get_current_user_id(), $post_id, $action );
		}

		wp_safe_redirect( remove_query_arg( array( 'convoca_shifts_action', 'status', 'post', '_wpnonce' ) ) );
		exit;
	}
}

// --- Quick Edit Logic ---.

add_action( 'quick_edit_custom_box', 'Convoca\Shifts\convoca_shifts_display_quick_edit_turno', 10, 2 );
function convoca_shifts_display_quick_edit_turno( mixed $column_name, mixed $post_type ): void {
	if ( $post_type !== 'centro_turno' || $column_name !== 'responsable' ) {
		return;
	}

	// Las personas las aporta quien las gestiona; Shifts no pregunta por roles.
	$voluntarios = Personas_Asignables::lista( 'voluntario' );
	?>
	<fieldset class="inline-edit-col-right">
		<div class="inline-edit-col">
		<label>
			<span class="title"><?php esc_html_e( 'Responsable', 'convoca-shifts' ); ?></span>
			<select name="convoca_shifts_id_responsable" class="convoca-shifts-quick-responsable">
				<option value="0"><?php esc_html_e( '— Sin asignar —', 'convoca-shifts' ); ?></option>
				<?php
				foreach ( $voluntarios as $v ) :
					$nombre = ! empty( $v->first_name ) ? $v->first_name : $v->display_name;
					?>
					<option value="<?php echo esc_attr( (string) $v->ID ); ?>"><?php echo esc_html( $nombre . ' (@' . $v->user_login . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>
			<span class="title"><?php esc_html_e( 'Asistencia', 'convoca-shifts' ); ?></span>
			<select name="convoca_shifts_estado_real" class="convoca-shifts-quick-asistencia">
				<option value="pendiente"><?php esc_html_e( '⏳ Pendiente', 'convoca-shifts' ); ?></option>
				<option value="realizado"><?php esc_html_e( '✅ Realizado', 'convoca-shifts' ); ?></option>
				<option value="no_asistio"><?php esc_html_e( '❌ No asistió', 'convoca-shifts' ); ?></option>
				<option value="justificada"><?php esc_html_e( '✅ Ausencia justificada', 'convoca-shifts' ); ?></option>
				<option value="cancelada_aviso"><?php esc_html_e( '↩️ Cancelada con aviso', 'convoca-shifts' ); ?></option>
			</select>
		</label>
		</div>
	</fieldset>
	<?php
}

add_action( 'admin_footer', 'Convoca\Shifts\convoca_shifts_quick_edit_javascript' );
function convoca_shifts_quick_edit_javascript(): void {
	$current_screen = get_current_screen();
	if ( ! $current_screen || $current_screen->id !== 'edit-centro_turno' ) {
		return;
	}
	?>
	<script type="text/javascript">
	jQuery(function($){
		const wp_inline_edit = inlineEditPost.edit;
		inlineEditPost.edit = function( id ) {
			wp_inline_edit.apply( this, arguments );

			const post_id = ( typeof( id ) === 'object' ) ? $( id ).parents( 'tr' ).attr( 'id' ).replace( 'post-', '' ) : id;
			const $row = $( '#post-' + post_id );
			const $edit_row = $( '#edit-' + post_id );

			if ( post_id > 0 ) {
				const responsable = $row.find('.convoca_shifts_id_responsable').text();
				const asistencia = $row.find('.convoca_shifts_estado_real').text();

				// Fill our custom selects.
				$edit_row.find( 'select[name="convoca_shifts_id_responsable"]' ).val( responsable );
				$edit_row.find( 'select[name="convoca_shifts_estado_real"]' ).val( asistencia );

				// FIX STATUS SELECT: Ensure 'Published' is visible and selected.
				const $statusSelect = $edit_row.find( 'select[name="_status"]' );
				if ( $statusSelect.length ) {
					// If the post is published, WP shows "Published" as selected.
					// If it's "Scheduled" (future), we force it to "Published".
					if ( $statusSelect.val() === 'future' ) {
						$statusSelect.val( 'publish' );
					}
				}
			}
		};
	});
	</script>
	<?php
}

// Reuse the existing convoca_shifts_save_turno_meta logic but ensure it works with Quick Edit.
// Quick edit doesn't send the same nonce as the full editor, so we need to check for Quick Edit action.
add_action( 'save_post_centro_turno', 'Convoca\Shifts\convoca_shifts_save_turno_quick_edit', 10, 2 );
function convoca_shifts_save_turno_quick_edit( mixed $post_id, mixed $post ): void {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Quick edit uses 'inline-save' action and check_admin_referer('inlineeditnonce', '_inline_edit').
	if ( ! isset( $_POST['action'] ) || $_POST['action'] !== 'inline-save' ) {
		return;
	}

	$old_id     = (int) get_post_meta( $post_id, '_id_responsable', true );
	$old_status = (string) get_post_meta( $post_id, '_estado_real', true );
	$new_id     = $old_id;
	$new_status = $old_status;

	if ( isset( $_POST['convoca_shifts_id_responsable'] ) ) {
		$new_id = Personas_Asignables::id_a_guardar( (int) $_POST['convoca_shifts_id_responsable'], 'voluntario', $old_id );
	}

	if ( isset( $_POST['convoca_shifts_estado_real'] ) ) {
		// Lista blanca también en la edición rápida (shifts#72): este camino llega al libro de horas.
		$estados_validos = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' );
		$candidato       = sanitize_text_field( wp_unslash( $_POST['convoca_shifts_estado_real'] ) );

		if ( in_array( $candidato, $estados_validos, true ) ) {
			$new_status = $candidato;
		}
	}

	$cambio_responsable = $new_id !== $old_id;
	if ( $cambio_responsable ) {
		update_post_meta( $post_id, '_id_responsable', $new_id );

		// Sync internal state meta.
		$current_state = get_post_meta( $post_id, '_estado', true );
		if ( $current_state !== 'cerrado' && $current_state !== 'abierto_ocupado' ) {
			update_post_meta( $post_id, '_estado', 'abierto_disponible' );
		}

		// Reasignar reinicia la asistencia: el turno lo hará otra persona.
		$new_status = 'pendiente';
	}

	if ( $cambio_responsable || $new_status !== $old_status ) {
		update_post_meta( $post_id, '_estado_real', $new_status );

		// Una sola puerta al libro: revoca al anterior y acredita al nuevo si procede (shifts#51, #52).
		if ( class_exists( '\Convoca\Shifts\Hour_Sync' ) ) {
			\Convoca\Shifts\Hour_Sync::cambiar_asistencia( $post_id, $new_id, $new_status, $old_id, $old_status );
		}

		// D11/D12: contabilizar la ausencia y enviar avisos si procede.
		if ( class_exists( 'Convoca\Shifts\No_Show_Manager' ) ) {
			\Convoca\Shifts\No_Show_Manager::handle_attendance_change( $post_id, $new_id, $new_status );
		}

		// Log activity.
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
			if ( $cambio_responsable ) {
				$action = ( $new_id > 0 ) ? 'turno_asignado' : 'turno_desasignado';
				convoca_shifts_log_activity( get_current_user_id(), $post_id, $action, array( 'voluntario_id' => $new_id ) );
			} else {
				$action = ( 'realizado' === $new_status ) ? 'asistencia_ok' : 'asistencia_no';
				convoca_shifts_log_activity( get_current_user_id(), $post_id, $action );
			}
		}
	}
}

// --- Exportador CSV ---.
add_action( 'admin_init', 'Convoca\Shifts\convoca_shifts_exportar_csv_turnos' );
function convoca_shifts_exportar_csv_turnos(): void {
	if ( ! isset( $_POST['convoca_shifts_action'] ) || 'exportar_csv' !== $_POST['convoca_shifts_action'] ) {
		return;
	}

	// **La capacidad primero** (shifts#67): antes se verificaba el nonce en la misma condición, así que
	// quien no podía exportar recibía el mensaje de nonce en vez del de permisos. Es poca información, pero
	// es gratis no darla.
	if ( ! current_user_can( 'convoca_shifts_manage_turnos' ) ) {
		wp_die( esc_html__( 'No tienes permisos para exportar los turnos.', 'convoca-shifts' ), '', array( 'response' => 403 ) );
	}

	// El listado y la pantalla Generar mandan su campo propio (`convoca_shifts_exportar_nonce`, #114 y #125);
	// se sigue aceptando `_wpnonce` por si llega un formulario pintado antes de este cambio.
	check_admin_referer(
		'convoca_shifts_exportar_csv_action',
		isset( $_POST['convoca_shifts_exportar_nonce'] ) ? 'convoca_shifts_exportar_nonce' : '_wpnonce'
	);

	// La exportación lleva nombre y correo de todos los voluntarios y las notas internas: queda registrada
	// (shifts#67). Sin esto, sacar la lista de personas del sitio no dejaba rastro en ninguna parte.
	if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		convoca_shifts_log_activity(
			get_current_user_id(),
			0,
			'exportacion_csv',
			array( 'que' => 'turnos' )
		);
	}

	$filename = 'turnos-centro-social-' . wp_date( 'Y-m-d' ) . '.csv';

	// Por lotes, no todo de golpe (shifts#67): con `-1` la consulta traía todos los turnos a memoria y
	// luego resolvía las metas de cada fila una a una.
	$args = array(
		'post_type'      => 'centro_turno',
		'posts_per_page' => 200,
		'post_status'    => 'publish',
		'orderby'        => 'date',
		'order'          => 'DESC',
		'fields'         => 'ids',
		'no_found_rows'  => true,
	);

	$turnos = get_posts( $args );

		// La ceremonia del CSV vive en el núcleo: cabeceras, BOM, separador y escapado por celda en un
		// solo flujo. Aquí salía con el separador por omisión de PHP (`,`), que Excel en español no
		// reconoce, y con TODAS las celdas sin protección contra fórmulas.
		\Convoca\Core\Utils::stream_csv(
			$filename,
			array( 'ID', 'Título', 'Fecha Inicio', 'Fecha Fin', 'Estado', 'Responsable', 'Necesita Apoyo', 'Asistencia', 'Notas' ),
			( static function () use ( $args ) {
				$pagina = 1;

				do {
					$lote = get_posts( array_merge( $args, array( 'paged' => $pagina ) ) );

					if ( array() === $lote ) {
						break;
					}

					// Una consulta para las metas del lote, no una por meta y fila.
					\update_meta_cache( 'post', $lote );

					foreach ( $lote as $turno_id ) {
						$turno          = get_post( (int) $turno_id );
						$estado         = get_post_meta( (int) $turno_id, '_estado', true );
						$hora_fin       = get_post_meta( (int) $turno_id, '_hora_fin', true );
						$id_responsable = (int) get_post_meta( (int) $turno_id, '_id_responsable', true );
						$necesita_apoyo = get_post_meta( (int) $turno_id, '_necesita_apoyo', true ) ? 'Sí' : 'No';
						$notas          = get_post_meta( (int) $turno_id, '_notas', true );

						$responsable_nombre = 'Nadie';
						if ( $id_responsable > 0 ) {
							$user = get_userdata( $id_responsable );
							if ( $user ) {
								$responsable_nombre = $user->display_name . ' (' . $user->user_email . ')';
							}
						}

						$estado_real = get_post_meta( (int) $turno_id, '_estado_real', true );
						if ( ! $estado_real ) {
							$estado_real = 'pendiente';
						}

						yield array(
							(int) $turno_id,
							$turno ? $turno->post_title : '',
							$turno ? get_the_date( 'Y-m-d H:i', $turno ) : '',
							$hora_fin,
							$estado,
							$responsable_nombre,
							$necesita_apoyo,
							$estado_real,
							$notas,
						);
					}

					++$pagina;
				} while ( count( $lote ) === (int) $args['posts_per_page'] );
			} )()
		);

	exit;
}

// --- Generador de turnos ---.

add_action( 'admin_menu', 'Convoca\Shifts\convoca_shifts_add_generar_turnos_menu', 2 );
function convoca_shifts_add_generar_turnos_menu(): void {
	add_submenu_page(
		'edit.php?post_type=centro_turno',
		__( 'Generar Turnos', 'convoca-shifts' ),
		__( 'Generar Turnos', 'convoca-shifts' ),
		'convoca_shifts_manage_turnos',
		'convoca_shifts_generar_turnos',
		'Convoca\\Shifts\\convoca_shifts_generar_turnos_page'
	);
}

/**
 * Opciones HTML del selector de monitor/a para el generador de semanas (issue #94).
 *
 * @param array<int, object{ID:int, display_name:string}> $monitores Personas de `Personas_Asignables::lista( 'monitor' )`.
 * @return string
 */
function convoca_shifts_opciones_monitores_html( array $monitores ): string {
	$html = '<option value="0">' . esc_html__( '— Monitor/a —', 'convoca-shifts' ) . '</option>';
	foreach ( $monitores as $monitor ) {
		$html .= '<option value="' . (int) $monitor->ID . '">' . esc_html( (string) $monitor->display_name ) . '</option>';
	}
	return $html;
}

function convoca_shifts_generar_turnos_page(): void {
	// Cada formulario de la página lleva su propio campo de nonce (issue #114): antes los tres
	// `wp_nonce_field()` se llamaban `_wpnonce` y salían tres inputs con el mismo id.
	$accion_post = isset( $_POST['convoca_shifts_action'] ) ? sanitize_key( wp_unslash( $_POST['convoca_shifts_action'] ) ) : '';
	$campo_nonce = 'duplicar_semana' === $accion_post ? 'convoca_shifts_duplicar_nonce' : 'convoca_shifts_generar_nonce';
	if ( '' !== $accion_post && check_admin_referer( 'convoca_shifts_generar_turnos_action', $campo_nonce ) ) {
		if ( $_POST['convoca_shifts_action'] === 'duplicar_semana' ) {
			$result = convoca_shifts_duplicar_semana();
			if ( is_wp_error( $result ) ) {
				echo '<div class="convoca-alert convoca-alert--danger" style="display:block;margin-bottom:20px;"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			} else {
				/* translators: %d: number of shifts duplicated */
				echo '<div class="convoca-alert convoca-alert--success" style="display:block;margin-bottom:20px;"><p>' . esc_html( sprintf( __( 'Se han duplicado %d turnos.', 'convoca-shifts' ), $result ) ) . '</p></div>';
			}
		} elseif ( $_POST['convoca_shifts_action'] === 'generar_semana' ) {
			// Los datos vienen del form: fecha_inicio (date) + dias[0..6][...].
			$fecha_inicio = sanitize_text_field( wp_unslash( $_POST['fecha_inicio'] ?? '' ) );
			$dias         = isset( $_POST['dias'] ) && is_array( $_POST['dias'] ) ? convoca_shifts_sanear_dias( wp_unslash( $_POST['dias'] ) ) : array();
			$result       = convoca_shifts_crear_semana_tipo( $fecha_inicio, $dias );
			if ( is_wp_error( $result ) ) {
				echo '<div class="convoca-alert convoca-alert--danger" style="display:block;margin-bottom:20px;"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			} else {
				/* translators: %d: number of shifts generated */
				echo '<div class="convoca-alert convoca-alert--success" style="display:block;margin-bottom:20px;"><p>' . esc_html( sprintf( __( 'Se han generado %d turnos nuevos.', 'convoca-shifts' ), $result ) ) . '</p></div>';
			}
		}
	}

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Generador de Turnos', 'convoca-shifts' ); ?></h1>

		<div class="card" style="max-width: 600px; margin-top: 20px;">
			<h2><?php esc_html_e( 'Duplicar semana anterior', 'convoca-shifts' ); ?></h2>
			<p><?php esc_html_e( 'Copia todos los turnos de los últimos 7 días y los reprograma exactamente una semana después, dejándolos pendientes.', 'convoca-shifts' ); ?></p>
			<form method="post" action="">
				<?php wp_nonce_field( 'convoca_shifts_generar_turnos_action', 'convoca_shifts_duplicar_nonce' ); ?>
				<input type="hidden" name="convoca_shifts_action" value="duplicar_semana">
				<button type="submit" class="convoca-btn convoca-btn-primary"><?php esc_html_e( 'Duplicar Semana Anterior', 'convoca-shifts' ); ?></button>
			</form>
		</div>

		<div class="card" style="max-width: 800px; margin-top: 20px;">
			<h2><?php esc_html_e( 'Crear semana tipo', 'convoca-shifts' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'convoca_shifts_generar_turnos_action', 'convoca_shifts_generar_nonce' ); ?>
				<input type="hidden" name="convoca_shifts_action" value="generar_semana">

				<table class="form-table">
					<tr>
						<th scope="row"><label for="fecha_inicio"><?php esc_html_e( 'Fecha del Lunes', 'convoca-shifts' ); ?></label></th>
						<td><input type="date" id="fecha_inicio" name="fecha_inicio" required></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Configuración diaria', 'convoca-shifts' ); ?></th>
						<td>
							<?php
							$dias_semana      = array(
								0 => __( 'Lunes', 'convoca-shifts' ),
								1 => __( 'Martes', 'convoca-shifts' ),
								2 => __( 'Miércoles', 'convoca-shifts' ),
								3 => __( 'Jueves', 'convoca-shifts' ),
								4 => __( 'Viernes', 'convoca-shifts' ),
								5 => __( 'Sábado', 'convoca-shifts' ),
								6 => __( 'Domingo', 'convoca-shifts' ),
							);
							$monitores_semana = Personas_Asignables::lista( 'monitor' );
							foreach ( $dias_semana as $index => $nombre ) {
								echo '<div class="convoca-shifts-dia-config" style="margin-bottom: 10px; padding: 10px; background: #f9f9f9; border: 1px solid #ddd; display: flex; flex-direction: column; gap: 5px;">';
								echo '<label><input type="checkbox" name="dias[' . esc_attr( (string) $index ) . '][activo]" value="1"> <strong>' . esc_html( $nombre ) . '</strong></label>';
								echo '<div class="convoca-shifts-dia-horas" style="margin-left: 20px; display: flex; align-items: center; gap: 10px;">';
								echo '<input type="time" name="dias[' . esc_attr( (string) $index ) . '][hora_inicio]" placeholder="17:00" aria-label="' . esc_attr( sprintf( /* translators: %s: nombre del día */ __( 'Hora inicio del %s', 'convoca-shifts' ), $nombre ) ) . '">';
								echo '<span>a</span>';
								echo '<input type="time" name="dias[' . esc_attr( (string) $index ) . '][hora_fin]" placeholder="21:00" aria-label="' . esc_attr( sprintf( /* translators: %s: nombre del día */ __( 'Hora fin del %s', 'convoca-shifts' ), $nombre ) ) . '">';
								echo '<select name="dias[' . esc_attr( (string) $index ) . '][estado]" class="convoca-shifts-estado-selector" aria-label="' . esc_attr( sprintf( /* translators: %d: número de día */ __( 'Estado del día %d', 'convoca-shifts' ), (int) $index + 1 ) ) . '">';
								echo '<option value="abierto_disponible">' . esc_html__( '🟡 Pendiente (Disponible)', 'convoca-shifts' ) . '</option>';
								echo '<option value="abierto_ocupado">' . esc_html__( '🔵 Ocupado (Actividad)', 'convoca-shifts' ) . '</option>';
								echo '<option value="cerrado">' . esc_html__( '🔴 Cerrado', 'convoca-shifts' ) . '</option>';
								echo '</select>';
								echo '<div class="convoca-shifts-ocupado-extra" style="display:none; flex-direction: column; gap: 5px; margin-top: 5px; background: #fff; padding: 5px; border: 1px solid #dcdcde;">';
								$actividad_select_id = 'convoca_shifts_actividad_select_' . (int) $index;
								echo '<label for="' . esc_attr( $actividad_select_id ) . '" class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: nombre del día */ __( 'Actividad del %s', 'convoca-shifts' ), $nombre ) ) . '</label>';
								wp_dropdown_categories(
									array(
										'show_option_none' => __( '— Actividad —', 'convoca-shifts' ),
										'taxonomy'         => 'convoca_shifts_actividad',
										'id'               => $actividad_select_id,
										'name'             => 'dias[' . esc_attr( (string) $index ) . '][actividad_id]',
										'orderby'          => 'name',
										'hierarchical'     => true,
										'hide_empty'       => false,
									)
								);
								// Monitor/a de `Personas_Asignables::lista( 'monitor' )` (issue #94): antes era otro
								// `wp_dropdown_categories()` sin taxonomía, que listaba las CATEGORÍAS del blog y
								// podía asignar el monitor equivocado (o ninguno) al pasar el term_id como usuario.
								$monitor_select_id = 'convoca_shifts_monitor_select_' . (int) $index;
								echo '<label for="' . esc_attr( $monitor_select_id ) . '" class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: nombre del día */ __( 'Monitor/a del %s', 'convoca-shifts' ), $nombre ) ) . '</label>';
								echo '<select id="' . esc_attr( $monitor_select_id ) . '" name="dias[' . esc_attr( (string) $index ) . '][monitor_id]">';
								echo convoca_shifts_opciones_monitores_html( $monitores_semana ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML propio, escapado dentro.
								echo '</select>';
								echo '</div>';
								echo '<label><input type="checkbox" name="dias[' . esc_attr( (string) $index ) . '][apoyo]" value="1"> 🛟 Necesita apoyo</label>';
								echo '</div></div>';
							}
							?>
						</td>
					</tr>
				</table>
				<script>
				jQuery(document).ready(function($){
					$('.convoca-shifts-estado-selector').on('change', function(){
						var $extra = $(this).siblings('.convoca-shifts-ocupado-extra');
						if ($(this).val() === 'abierto_ocupado') {
							$extra.css('display', 'flex');
						} else {
							$extra.hide();
						}
					});
				});
				</script>
				<p class="submit">
					<button type="submit" class="convoca-btn convoca-btn-primary"><?php esc_html_e( 'Generar Semana', 'convoca-shifts' ); ?></button>
				</p>
			</form>
		</div>

		<div class="card" style="max-width: 800px; margin-top: 20px;">
			<h2><?php esc_html_e( 'Exportar datos (Copias de Seguridad / Estadísticas)', 'convoca-shifts' ); ?></h2>
			<p><?php esc_html_e( 'Descarga un archivo CSV con el historial completo de turnos, estados y voluntarios asignados. Ideal para guardar estadísticas antes de desinstalar el plugin o limpiar el calendario.', 'convoca-shifts' ); ?></p>
			<form method="post" action="">
				<?php wp_nonce_field( 'convoca_shifts_exportar_csv_action', 'convoca_shifts_exportar_nonce' ); ?>
				<input type="hidden" name="convoca_shifts_action" value="exportar_csv">
				<button type="submit" class="convoca-btn convoca-btn-outline"><?php esc_html_e( 'Exportar historial a CSV', 'convoca-shifts' ); ?></button>
			</form>
		</div>
	</div>
	<?php
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_duplicar_semana() {
	// Lock to prevent concurrent executions.
	if ( ! \Convoca\Core\Utils::acquire_lock( 'convoca_shifts_duplicating_week', 60 ) ) {
		return 0;
	}

	try {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$now             = time();
		$start_last_week = $now - ( 7 * DAY_IN_SECONDS );
		$end_last_week   = $now;

		$args = array(
			'post_type'      => 'centro_turno',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'date_query'     => array(
				array(
					'after'     => wp_date( 'Y-m-d 00:00:00', $start_last_week ),
					'before'    => wp_date( 'Y-m-d 23:59:59', $end_last_week ),
					'inclusive' => true,
				),
			),
		);

		$turnos = get_posts( $args );
		$count  = 0;

		foreach ( $turnos as $turno ) {
			$old_date_ts = get_post_timestamp( $turno );
			$new_date_ts = $old_date_ts + ( 7 * DAY_IN_SECONDS );

			$old_hora_fin_val = (string) get_post_meta( $turno->ID, '_hora_fin', true );

			// `_hora_fin` es «HH:MM»: pasarlo por `strtotime()` lo interpretaba como UTC y
			// `wp_date()` lo pintaba en hora local, así que el fin se iba una o dos horas
			// (shifts#63). Si ya viene en HH:MM, se usa tal cual.
			$h_start = wp_date( 'H:i', (int) $old_date_ts );
			$h_end   = preg_match( '/^\d{1,2}:\d{2}$/', $old_hora_fin_val )
				? $old_hora_fin_val
				: wp_date( 'H:i', (int) strtotime( $old_hora_fin_val ) );

			// Business hours enforcement.
			$limit_open  = Horario::apertura();
			$limit_close = Horario::cierre();

			if ( $h_start < $limit_open ) {
				$h_start = $limit_open;
			}
			if ( $h_end > $limit_close ) {
				$h_end = $limit_close;
			}
			if ( $h_start >= $h_end ) {
				$h_start = $limit_open;
				$h_end   = $limit_close;
			}

			$original_estado = get_post_meta( $turno->ID, '_estado', true );
			$actividad_ids   = wp_get_post_terms( $turno->ID, 'convoca_shifts_actividad', array( 'fields' => 'ids' ) );
			$monitor_ids     = (int) get_post_meta( $turno->ID, '_monitor', true ) ? array( (int) get_post_meta( $turno->ID, '_monitor', true ) ) : array();
			$apoyo           = get_post_meta( $turno->ID, '_necesita_apoyo', true );

			// Prevent duplicate shifts: skip if a turno already exists on the target date+time.
			// Mismo arreglo que en el generador de semanas (issue #12): `_hora_fin` guarda solo la hora y
			// `_fecha_inicio` la fecha y hora completas, así que la comparación tiene que usar esos formatos.
			$target_date = wp_date( 'Y-m-d', $new_date_ts );
			$existing    = get_posts(
				array(
					'post_type'      => 'centro_turno',
					'post_status'    => array( 'publish', 'draft' ),
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'     => '_hora_fin',
							'value'   => $h_end,
							'compare' => '=',
						),
						array(
							'key'     => '_fecha_inicio',
							'value'   => $target_date . ' ' . $h_start . ':00',
							'compare' => '=',
						),
					),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $existing ) ) {
				continue;
			}

			$new_post_id = convoca_shifts_insert_turno(
				array(
					'date'           => wp_date( 'Y-m-d', $new_date_ts ),
					'h_start'        => $h_start,
					'h_end'          => $h_end,
					'estado'         => $original_estado,
					'necesita_apoyo' => $apoyo,
					'actividad_id'   => ( is_array( $actividad_ids ) && array() !== $actividad_ids ) ? (int) $actividad_ids[0] : 0,
					'monitor_id'     => ( array() !== $monitor_ids ) ? (int) $monitor_ids[0] : 0,
				)
			);

			// Un alta que no se hace devuelve 0 (WordPress sin `$wp_error`): no cuenta como turno creado
			// ni se le escriben metas a un id que no existe.
			if ( ! is_wp_error( $new_post_id ) && $new_post_id ) {
				// Additional meta not handled by insert_turno.
				update_post_meta( $new_post_id, '_notas', get_post_meta( $turno->ID, '_notas', true ) );

				// Log activity.
				if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
					convoca_shifts_log_activity( get_current_user_id(), $new_post_id, 'turno_creado', array( 'origen' => 'duplicar_semana' ) );
				}
				++$count;
			}
		}

		$wpdb->query( 'COMMIT' );
		convoca_shifts_clear_resumen_transient();
		return $count;
	} catch ( \Throwable $e ) {
		$wpdb->query( 'ROLLBACK' );
		throw $e;
	} finally {
		\Convoca\Core\Utils::release_lock( 'convoca_shifts_duplicating_week' );
	}
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_crear_semana_tipo( mixed $fecha_inicio, mixed $dias ) {
	if ( empty( $fecha_inicio ) ) {
		return new \WP_Error( 'no_date', 'Fecha de inicio requerida.' );
	}

	// La fecha se valida **antes** de abrir la transacción (shifts#86): aquí se abría una y, si la fecha no
	// valía, un `return` se llevaba el `WP_Error` sin deshacerla, dejándola abierta en esa conexión hasta el
	// final de la petición.
	//
	// Y con `DateTimeImmutable` en la zona del sitio, no con `strtotime()` en la de PHP: con un offset
	// negativo (América), `strtotime()` y `wp_date()` no hablan del mismo día y la semana salía corrida.
	$zona = wp_timezone();

	$inicio  = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $fecha_inicio, $zona );
	$errores = \DateTimeImmutable::getLastErrors();

	if ( false === $inicio || ( is_array( $errores ) && ( $errores['warning_count'] > 0 || $errores['error_count'] > 0 ) ) ) {
		return new \WP_Error( 'invalid_date', 'Fecha de inicio inválida.' );
	}

	if ( ! is_array( $dias ) ) {
		return new \WP_Error( 'invalid_days', 'No hay días que crear.' );
	}

	// Un monitor/a tiene que estar en la lista de personas asignables (issue #94): antes un id que
	// existía en WordPress pero no era asignable se colaba y el turno nacía con `_monitor=""`.
	// Se valida antes de abrir la transacción para no dejar una abierta al devolver el error.
	foreach ( $dias as $conf ) {
		if ( ! is_array( $conf ) ) {
			continue;
		}
		$monitor_id = ! empty( $conf['monitor_id'] ) ? (int) $conf['monitor_id'] : 0;
		if ( $monitor_id > 0 && ! Personas_Asignables::permitida( $monitor_id, 'monitor' ) ) {
			return new \WP_Error( 'invalid_monitor', __( 'La persona elegida como monitor/a no está en la lista de personas asignables.', 'convoca-shifts' ) );
		}
	}

	// Lock to prevent concurrent week generation.
	if ( ! \Convoca\Core\Utils::acquire_lock( 'convoca_shifts_creating_week', 120 ) ) {
		return 0;
	}

	try {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );

		$count = 0;

		foreach ( $dias as $offset => $conf ) {
			// Solo de domingo a sábado (shifts#86): un índice fuera de rango generaba turnos a meses vista
			// sin que nadie lo hubiera pedido.
			$offset = (int) $offset;
			if ( $offset < 0 || $offset > 6 ) {
				continue;
			}

			if ( ! isset( $conf['activo'] ) || $conf['activo'] !== '1' ) {
				continue;
			}

			$hora_inicio = ! empty( $conf['hora_inicio'] ) ? sanitize_text_field( $conf['hora_inicio'] ) : '17:00';
			$hora_fin    = ! empty( $conf['hora_fin'] ) ? sanitize_text_field( $conf['hora_fin'] ) : '21:00';
			$estado      = ! empty( $conf['estado'] ) ? sanitize_text_field( $conf['estado'] ) : 'abierto_disponible';
			$apoyo       = ! empty( $conf['apoyo'] ) ? 1 : 0;

			// Basic time format validation (HH:MM).
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $hora_inicio ) ) {
				$hora_inicio = '17:00';
			}
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $hora_fin ) ) {
				$hora_fin = '21:00';
			}

			$dia_timestamp = $inicio->modify( '+' . $offset . ' days' );
			$date_day      = $dia_timestamp->format( 'Y-m-d' );
			$post_date     = $date_day . ' ' . $hora_inicio . ':00';
			$meta_hora_fin = $date_day . ' ' . $hora_fin . ':00';

			// Business hours enforcement.
			$limit_open  = Horario::apertura();
			$limit_close = Horario::cierre();

			if ( $hora_inicio < $limit_open ) {
				$hora_inicio = $limit_open;
			}
			if ( $hora_fin > $limit_close ) {
				$hora_fin = $limit_close;
			}
			if ( $hora_inicio >= $hora_fin ) {
				$hora_inicio = $limit_open;
				$hora_fin    = $limit_close;
			}

			$actividad_id = ! empty( $conf['actividad_id'] ) ? (int) $conf['actividad_id'] : 0;
			$monitor_id   = ! empty( $conf['monitor_id'] ) ? (int) $conf['monitor_id'] : 0;

			// Prevent duplicate shifts on same date+time.
			//
			// La comparación tiene que usar los MISMOS formatos con los que se guarda:
			// `_hora_fin` guarda solo la hora ('13:00') y `_fecha_inicio` la fecha y hora completas. Antes se
			// comparaba `_hora_fin` contra '2026-11-09 13:00:00', que no coincide NUNCA: repetir la misma
			// semana volvía a insertarla entera y cada día quedaba con dos turnos idénticos (issue #12).
			$existing = get_posts(
				array(
					'post_type'      => 'centro_turno',
					'post_status'    => array( 'publish', 'draft' ),
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'     => '_hora_fin',
							'value'   => $hora_fin,
							'compare' => '=',
						),
						array(
							'key'     => '_fecha_inicio',
							'value'   => $date_day . ' ' . $hora_inicio . ':00',
							'compare' => '=',
						),
					),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $existing ) ) {
				continue;
			}

			$new_post_id = convoca_shifts_insert_turno(
				array(
					'date'           => $date_day,
					'h_start'        => $hora_inicio,
					'h_end'          => $hora_fin,
					'estado'         => $estado,
					'necesita_apoyo' => $apoyo,
					'actividad_id'   => $actividad_id,
					'monitor_id'     => $monitor_id,
				)
			);

			// Igual que al duplicar: un alta fallida devuelve 0 y no es un turno creado.
			if ( ! is_wp_error( $new_post_id ) && $new_post_id ) {
				// Log activity.
				if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
					convoca_shifts_log_activity( get_current_user_id(), $new_post_id, 'turno_creado', array( 'origen' => 'generador_semana' ) );
				}
				++$count;
			}
		}
		$wpdb->query( 'COMMIT' );
		convoca_shifts_clear_resumen_transient();
		return $count;
	} catch ( \Throwable $e ) {
		$wpdb->query( 'ROLLBACK' );
		throw $e;
	} finally {
		\Convoca\Core\Utils::release_lock( 'convoca_shifts_creating_week' );
	}
}

/**
 * Actividad Taxonomy Meta Fields
 */
function convoca_shifts_actividad_add_meta_fields(): void {
	wp_nonce_field( 'convoca_shifts_actividad_meta_nonce', 'convoca_shifts_actividad_meta_nonce_field' );
	?>
	<div class="form-field">
		<label for="convoca_shifts_url_info"><?php esc_html_e( 'URL de Información', 'convoca-shifts' ); ?></label>
		<input type="url" name="convoca_shifts_url_info" id="convoca_shifts_url_info" value="">
		<p><?php esc_html_e( 'Enlace a la entrada del blog o página con más información e inscripciones.', 'convoca-shifts' ); ?></p>
	</div>
	<?php
}

function convoca_shifts_actividad_edit_meta_fields( mixed $term ): void {
	wp_nonce_field( 'convoca_shifts_actividad_meta_nonce', 'convoca_shifts_actividad_meta_nonce_field' );
	$url = get_term_meta( $term->term_id, 'convoca_shifts_url_info', true );
	?>
	<tr class="form-field">
		<th scope="row" valign="top"><label for="convoca_shifts_url_info"><?php esc_html_e( 'URL de Información', 'convoca-shifts' ); ?></label></th>
		<td>
			<input type="url" name="convoca_shifts_url_info" id="convoca_shifts_url_info" value="<?php echo esc_url( $url ); ?>">
			<p class="description"><?php esc_html_e( 'Enlace a la entrada del blog o página con más información e inscripciones.', 'convoca-shifts' ); ?></p>
		</td>
	</tr>
	<?php
}

function convoca_shifts_save_actividad_meta( mixed $term_id ): void {
	if ( ! isset( $_POST['convoca_shifts_actividad_meta_nonce_field'] ) || ! wp_verify_nonce( $_POST['convoca_shifts_actividad_meta_nonce_field'], 'convoca_shifts_actividad_meta_nonce' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	if ( isset( $_POST['convoca_shifts_url_info'] ) ) {
		update_term_meta( $term_id, 'convoca_shifts_url_info', esc_url_raw( $_POST['convoca_shifts_url_info'] ) );
	}
}
/**
 * Lee una fecha/hora local del plugin (`Y-m-d H:i:s`, `Y-m-d H:i` o `Y-m-d`) como fecha en la zona del sitio.
 *
 * Las metas `_fecha_inicio` y `_hora_fin` se guardan en hora local del sitio (no UTC). `strtotime()` las
 * interpreta como UTC porque WordPress fija esa zona, y `wp_date()` las vuelve a mover a la zona del sitio:
 * el turno aparecía 1-2 h desplazado y podía cambiar de día (issue #93).
 *
 * @param string $valor Texto guardado.
 * @return \DateTimeImmutable|null Fecha en la zona del sitio, o null si no se puede leer.
 */
function convoca_shifts_fecha_local( string $valor ): ?\DateTimeImmutable {
	$valor = trim( $valor );
	if ( '' === $valor ) {
		return null;
	}

	$tz = wp_timezone();
	foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d' ) as $formato ) {
		$dt = \DateTimeImmutable::createFromFormat( '!' . $formato, $valor, $tz );
		if ( false !== $dt && $dt->format( $formato ) === $valor ) {
			return $dt;
		}
	}

	return null;
}

/**
 * Devuelve el turno a `publish` si WordPress lo ha pasado a `future`.
 *
 * WP 7.1.5 (wp-includes/post.php) fuerza `publish` → `future` en cada `wp_insert_post()`/
 * `wp_update_post()` cuyo `post_date_gmt` esté al menos 60 s en el futuro, aunque solo se esté
 * cambiando el título (issue #122). El turno desaparecía del calendario, de la REST y de
 * `proximo-libre` hasta republicarlo. Es aquí donde se corrige, en la puerta de escritura.
 *
 * @param int $post_id Turno.
 * @return void
 */
function convoca_shifts_mantener_publicado( int $post_id ): void {
	if ( $post_id > 0 && 'future' === get_post_status( $post_id ) ) {
		wp_publish_post( $post_id );
	}
}

/**
 * Actualiza un turno y lo deja publicado (issue #122).
 *
 * @param array<string, mixed> $datos Argumentos de `wp_update_post()`.
 * @return int Id del turno.
 */
function convoca_shifts_actualizar_turno( array $datos ): int {
	$post_id = (int) wp_update_post( $datos );

	if ( $post_id > 0 ) {
		convoca_shifts_mantener_publicado( $post_id );
	}

	return $post_id;
}

/**
 * Helper to centralize turno creation logic.
 *
 * @return mixed
 */
function convoca_shifts_insert_turno( mixed $args ) {
	$defaults = array(
		'date'           => '',
		'h_start'        => '09:00',
		'h_end'          => '22:00',
		'estado'         => 'abierto_disponible',
		'id_responsable' => 0,
		'necesita_apoyo' => 0,
		'actividad_id'   => 0,
		'monitor_id'     => 0,
	);
	$a        = wp_parse_args( $args, $defaults );

	// Enforce business hours.
	$limit_open  = Horario::apertura();
	$limit_close = Horario::cierre();
	if ( $a['h_start'] < $limit_open ) {
		$a['h_start'] = $limit_open;
	}
	if ( $a['h_end'] > $limit_close ) {
		$a['h_end'] = $limit_close;
	}
	if ( $a['h_start'] >= $a['h_end'] ) {
		$a['h_start'] = $limit_open;
		$a['h_end']   = $limit_close; }

	$post_date = $a['date'] . ' ' . $a['h_start'] . ':00';

	// Generate Title.
	$title = '🟡 Pendiente';
	if ( $a['estado'] === 'cerrado' ) {
		$title = '🔴 Cerrado';
	} elseif ( $a['estado'] === 'abierto_ocupado' ) {
		$title = '🔵 Ocupado';
		if ( $a['actividad_id'] ) {
			$term = get_term( $a['actividad_id'], 'convoca_shifts_actividad' );
			if ( $term && ! is_wp_error( $term ) ) {
				$title = '🔵 ' . $term->name;
			}
		}
	} elseif ( $a['id_responsable'] > 0 ) {
		$user = get_userdata( $a['id_responsable'] );
		if ( $user ) {
			$nombre = ! empty( $user->first_name ) ? $user->first_name : $user->display_name;
			$title  = '🟢 Cubierto - ' . $nombre;
		}
	}

	// Sin `post_author`, WordPress pone al usuario actual — el voluntario, cuando el turno llega por
	// REST (shifts#65). Un turno no tiene autor humano: lo crea el sistema. Además de tener sentido,
	// evita dejar rastro de quién entró y hace que `/wp/v2/users` tenga una razón menos para listarlo.
	$post_id = wp_insert_post(
		array(
			'post_type'   => 'centro_turno',
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_date'   => $post_date,
			'post_author' => 0,
		)
	);

	if ( $post_id ) {
		wp_publish_post( $post_id );
		update_post_meta( $post_id, '_estado', $a['estado'] );
		update_post_meta(
			$post_id,
			'_id_responsable',
			Personas_Asignables::id_a_guardar( (int) $a['id_responsable'], 'voluntario', (int) get_post_meta( $post_id, '_id_responsable', true ) )
		);
		// Contract meta: _fecha_inicio = full datetime (list/REST order by it), _hora_fin = HH:MM only.
		update_post_meta( $post_id, '_fecha_inicio', $post_date );
		update_post_meta( $post_id, '_hora_fin', $a['h_end'] );
		update_post_meta( $post_id, '_necesita_apoyo', $a['necesita_apoyo'] );
		// Todos los turnos nacen sin asistencia marcada. Sin esta fila, la meta_query `NOT IN` del
		// recordatorio los descartaba por el INNER JOIN (shifts#55).
		update_post_meta( $post_id, '_estado_real', 'pendiente' );

		if ( $a['actividad_id'] ) {
			wp_set_object_terms( $post_id, (int) $a['actividad_id'], 'convoca_shifts_actividad' );
		}
		if ( $a['monitor_id'] ) {
			$monitor_id = Personas_Asignables::id_a_guardar( (int) $a['monitor_id'], 'monitor', (int) get_post_meta( $post_id, '_monitor', true ) );
			update_post_meta( $post_id, '_monitor', $monitor_id > 0 ? $monitor_id : '' );
		}
	}

	return $post_id;
}
/**
 * Check if user has any overlapping shifts.
 * A conflict exists if existing_start < requested_end AND existing_end > requested_start.
 *
 * @param int        $user_id User ID to check.
 * @param string|int $start_time Start time of requested shift.
 * @param string|int $end_time End time of requested shift.
 * @param int        $exclude_post_id Post ID to exclude from check (usually the current shift).
 * @param bool       $for_update Whether to lock rows with FOR UPDATE.
 * @return int|false Conflict post ID or false if no conflict.
 */
function convoca_shifts_check_user_overlap( $user_id, $start_time, $end_time, $exclude_post_id = 0, $for_update = false ) {
	global $wpdb;

	// Normalize to Y-m-d H:i:s without shifting timezones.
	try {
		$dt_start = is_numeric( $start_time ) ? new \DateTime( '@' . $start_time ) : new \DateTime( $start_time );

		// `_hora_fin` se guarda como HH:MM. Si llega así, la fecha es la del inicio: antes se
		// construía con la fecha de hoy y la comparación textual nunca detectaba el solapamiento
		// por el final (shifts#41).
		if ( is_string( $end_time ) && preg_match( '/^\d{1,2}:\d{2}$/', trim( $end_time ) ) ) {
			$dt_end = new \DateTime( $dt_start->format( 'Y-m-d' ) . ' ' . trim( $end_time ) );
		} else {
			$dt_end = is_numeric( $end_time ) ? new \DateTime( '@' . $end_time ) : new \DateTime( $end_time );
		}

		$start_str = $dt_start->format( 'Y-m-d H:i:s' );
		$end_str   = $dt_end->format( 'Y-m-d H:i:s' );
	} catch ( \Exception $e ) {
		return 0;
	}

	// Conflict exists if existing_start < requested_end AND existing_end > requested_start.
	// SQL literal inline en prepare() (PCP/DirectDB exige consulta directa, sin
	// variable intermedia ni operadores en el primer argumento). Nombres de tabla %i.
	if ( $for_update ) {
		$conflict_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID
         FROM %i p
         JOIN %i pm_ini ON p.ID = pm_ini.post_id AND pm_ini.meta_key = '_fecha_inicio'
         JOIN %i pm_fin ON p.ID = pm_fin.post_id AND pm_fin.meta_key = '_hora_fin'
         JOIN %i pm_resp ON p.ID = pm_resp.post_id AND pm_resp.meta_key = '_id_responsable'
         LEFT JOIN %i pm_est ON p.ID = pm_est.post_id AND pm_est.meta_key = '_estado'
         LEFT JOIN %i pm_real ON p.ID = pm_real.post_id AND pm_real.meta_key = '_estado_real'
         WHERE p.post_type = 'centro_turno'
           AND p.post_status = 'publish'
           AND pm_resp.meta_value = %d
           AND p.ID != %d
           AND pm_ini.meta_value < %s
           AND CONCAT(SUBSTRING(pm_ini.meta_value,1,10),' ',pm_fin.meta_value) > %s
           AND (pm_est.meta_value IS NULL OR pm_est.meta_value != 'cerrado')
           AND (pm_real.meta_value IS NULL OR pm_real.meta_value != 'no_asistio')
         LIMIT 1 FOR UPDATE",
				$wpdb->posts,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$user_id,
				$exclude_post_id,
				$end_str,
				$start_str
			)
		);
	} else {
		$conflict_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID
         FROM %i p
         JOIN %i pm_ini ON p.ID = pm_ini.post_id AND pm_ini.meta_key = '_fecha_inicio'
         JOIN %i pm_fin ON p.ID = pm_fin.post_id AND pm_fin.meta_key = '_hora_fin'
         JOIN %i pm_resp ON p.ID = pm_resp.post_id AND pm_resp.meta_key = '_id_responsable'
         LEFT JOIN %i pm_est ON p.ID = pm_est.post_id AND pm_est.meta_key = '_estado'
         LEFT JOIN %i pm_real ON p.ID = pm_real.post_id AND pm_real.meta_key = '_estado_real'
         WHERE p.post_type = 'centro_turno'
           AND p.post_status = 'publish'
           AND pm_resp.meta_value = %d
           AND p.ID != %d
           AND pm_ini.meta_value < %s
           AND CONCAT(SUBSTRING(pm_ini.meta_value,1,10),' ',pm_fin.meta_value) > %s
           AND (pm_est.meta_value IS NULL OR pm_est.meta_value != 'cerrado')
           AND (pm_real.meta_value IS NULL OR pm_real.meta_value != 'no_asistio')
         LIMIT 1",
				$wpdb->posts,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$user_id,
				$exclude_post_id,
				$end_str,
				$start_str
			)
		);
	}

	if ( $conflict_id && function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		// Log the details of the conflict for debugging.
		$conflicto      = get_post( $conflict_id );
		$existing_start = get_post_meta( $conflict_id, '_fecha_inicio', true ) ?: convoca_shifts_prop_texto( $conflicto, 'post_date' );
		$existing_end   = get_post_meta( $conflict_id, '_hora_fin', true );
		convoca_shifts_log_activity(
			get_current_user_id(),
			$conflict_id,
			'log_debug_conflict',
			array(
				'requested_start' => $start_str,
				'requested_end'   => $end_str,
				'existing_start'  => $existing_start,
				'existing_end'    => $existing_end,
				'user_id'         => $user_id,
			)
		);
	}

	return $conflict_id;
}
