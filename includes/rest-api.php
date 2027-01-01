<?php
namespace Convoca\Shifts;

use WP_REST_Request;
use DateTimeZone;
use DateTime;
use WP_Query;
use WP_Error;


/**
 * Convoca Shifts - rest-api
 *
 * @package Convoca_Shifts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', __NAMESPACE__ . '\\convoca_shifts_register_rest_routes' );

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_register_rest_routes() {
	register_rest_route(
		'convoca-shifts/v1',
		'/turnos',
		array(
			'methods'             => 'GET',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_get_turnos',
			'permission_callback' => '__return_true', // Publicly readable.
		)
	);

	register_rest_route(
		'convoca-shifts/v1',
		'/turnos/(?P<id>\d+)/apuntarse',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_apuntarse_turno',
			'permission_callback' => function () {
				if ( is_user_logged_in() && ( current_user_can( 'gestionar_mis_turnos' ) || current_user_can( 'manage_options' ) ) ) {
					return true;
				}
				return new \WP_Error( 'rest_cannot_access', __( 'Lo siento, no tienes permisos para realizar esta acción.', 'convoca-shifts' ), array( 'status' => 403 ) );
			},
		)
	);

	register_rest_route(
		'convoca-shifts/v1',
		'/turnos/(?P<id>\d+)/desapuntarse',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_desapuntarse_turno',
			'permission_callback' => function () {
				if ( is_user_logged_in() && ( current_user_can( 'gestionar_mis_turnos' ) || current_user_can( 'manage_options' ) ) ) {
					return true;
				}
				return new \WP_Error( 'rest_cannot_access', __( 'Lo siento, no tienes permisos para realizar esta acción.', 'convoca-shifts' ), array( 'status' => 403 ) );
			},
		)
	);

	register_rest_route(
		'convoca-shifts/v1',
		'/turnos/apuntarse-proximo',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_apuntarse_proximo',
			'permission_callback' => function () {
				if ( is_user_logged_in() && ( current_user_can( 'gestionar_mis_turnos' ) || current_user_can( 'manage_options' ) ) ) {
					return true;
				}
				return new \WP_Error( 'rest_cannot_access', __( 'Lo siento, no tienes permisos para realizar esta acción.', 'convoca-shifts' ), array( 'status' => 403 ) );
			},
		)
	);

	register_rest_route(
		'convoca-shifts/v1',
		'/turnos/proximo-libre',
		array(
			'methods'             => 'GET',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_get_proximo_libre',
			'permission_callback' => '__return_true', // Public.
		)
	);

	register_rest_route(
		'convoca-shifts/v1',
		'/turnos/crear',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\convoca_shifts_rest_crear_turno',
			'permission_callback' => function () {
				return is_user_logged_in() && ( current_user_can( 'gestionar_mis_turnos' ) || current_user_can( 'manage_options' ) );
			},
		)
	);
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_get_turnos( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_get_turnos', 30, 60 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiadas peticiones. Inténtalo de nuevo en un minuto.', array( 'status' => 429 ) );
	}
	$start = $request->get_param( 'start' ); // Format: YYYY-MM-DD...
	$end   = $request->get_param( 'end' );

	// El rango es obligatorio y acotado: sin él, un anónimo descargaba todo el histórico y cada turno
	// pagaba sus consultas de términos (shifts#54). Cien días cubren de sobra una vista de calendario.
	if ( ! is_string( $start ) || ! is_string( $end ) || '' === $start || '' === $end ) {
		return new \WP_Error( 'rest_rango_obligatorio', 'Indica el rango de fechas con start y end.', array( 'status' => 400 ) );
	}

	try {
		$tz       = new DateTimeZone( wp_timezone_string() );
		$dt_start = new \DateTime( $start, $tz );
		$dt_end   = new \DateTime( $end, $tz );
	} catch ( \Exception $e ) {
		return new \WP_Error( 'rest_fecha_invalida', 'Las fechas del rango no son válidas.', array( 'status' => 400 ) );
	}

	$dias = (int) $dt_start->diff( $dt_end )->format( '%r%a' );
	if ( $dias < 0 ) {
		return new \WP_Error( 'rest_rango_invertido', 'La fecha de fin no puede ser anterior a la de inicio.', array( 'status' => 400 ) );
	}
	if ( $dias > 100 ) {
		return new \WP_Error( 'rest_rango_excesivo', 'El rango no puede superar los 100 días.', array( 'status' => 400 ) );
	}

	$args = array(
		'post_type'      => 'centro_turno',
		'posts_per_page' => -1, // Todos los del rango: el corte a 200 era silencioso (shifts#43).
		'no_found_rows'  => true,
		'post_status'    => 'publish',
		'meta_query'     => array(
			array(
				'key'     => '_fecha_inicio',
				'value'   => array( $dt_start->format( 'Y-m-d H:i:s' ), $dt_end->format( 'Y-m-d H:i:s' ) ),
				'compare' => 'BETWEEN',
				'type'    => 'DATETIME',
			),
		),
	);

	$turnos = new \WP_Query( $args );

	// Una sola carga de metas y términos para todo el rango: sin esto cada evento lanzaba 2-3
	// `wp_get_post_terms` y una consulta de meta por campo.
	if ( ! empty( $turnos->posts ) ) {
		$ids_rango = wp_list_pluck( $turnos->posts, 'ID' );
		update_postmeta_cache( $ids_rango );
		update_object_term_cache( $ids_rango, 'centro_turno' );
	}
	$events = array();

	// Misma capacidad que usan las pantallas de gestión del plugin.
	$puede_ver_planificacion = current_user_can( 'convoca_shifts_manage_turnos' ) || current_user_can( 'manage_options' );
	$usuario_actual          = get_current_user_id();

	if ( $turnos->have_posts() ) {
		while ( $turnos->have_posts() ) {
			$turnos->the_post();
			$post_id        = (int) get_the_ID();
			$estado         = get_post_meta( $post_id, '_estado', true );
			$hora_fin       = get_post_meta( $post_id, '_hora_fin', true );
			$responsable_id = (int) get_post_meta( $post_id, '_id_responsable', true );
			$necesita_apoyo = get_post_meta( $post_id, '_necesita_apoyo', true );

			$title         = get_the_title();
			$estados       = convoca_shifts_estados_turno();
			$estado_visual = ( 'abierto_disponible' === $estado && $responsable_id > 0 ) ? 'cubierto' : $estado;
			$info_estado   = $estados[ $estado_visual ] ?? $estados['abierto_disponible'];
			$color         = $info_estado['color'];
			$text_color    = $info_estado['text'];

			if ( $estado === 'cerrado' ) {
				$title = '🔴 Centro Cerrado';
			} elseif ( $estado === 'abierto_ocupado' ) {
				$actividad_obj  = \get_the_terms( $post_id, 'convoca_shifts_actividad' );
				$actividad_name = ( ! empty( $actividad_obj ) && ! is_wp_error( $actividad_obj ) ) ? $actividad_obj[0]->name : 'Ocupado';
				$title          = '🔵 ' . $actividad_name;
			} elseif ( $estado === 'cubierto' || $estado === 'abierto_disponible' ) {
				if ( $estado === 'cubierto' || $responsable_id > 0 ) {
					$user = $responsable_id > 0 ? get_userdata( $responsable_id ) : false;
					if ( $user ) {
						$nombre_mostrar = ! empty( $user->first_name ) ? $user->first_name : $user->display_name;
						$title          = '🟢 Cubierto - ' . $nombre_mostrar;
					} else {
						$title = '🟢 Cubierto';
					}
				} else {
					$title = '🟡 Pendiente';
				}
			}

			$responsable_nombre = '';
			if ( $responsable_id > 0 && $estado !== 'abierto_ocupado' ) {
				$user = get_userdata( $responsable_id );
				if ( $user ) {
					$responsable_nombre = ! empty( $user->first_name ) ? $user->first_name : $user->display_name;
				}
			}

			$fecha_inicio = get_post_meta( $post_id, '_fecha_inicio', true );
			$event_start  = get_the_date( 'Y-m-d\TH:i:s' ); // fallback.
			$event_end    = $event_start;

			if ( $fecha_inicio ) {
				try {
					$tz          = new DateTimeZone( wp_timezone_string() );
					$dt          = new \DateTime( $fecha_inicio, $tz );
					$event_start = $dt->format( 'Y-m-d\TH:i:s' );

					if ( $hora_fin ) {
						$event_end = $dt->format( 'Y-m-d' ) . 'T' . $hora_fin . ':00';
					} else {
						$dt->modify( '+2 hours' );
						$event_end = $dt->format( 'Y-m-d\TH:i:s' );
					}
				} catch ( \Exception $e ) {
					$event_start = get_the_date( 'Y-m-d\TH:i:s' );
				}
			}

			// Lo público: la actividad y su estado. Lo INTERNO del turno —quién lo lleva, las notas, el
			// monitor y si necesita apoyo— solo para quien gestiona turnos: esta ruta es pública y los
			// devolvía a cualquiera sin sesión (issue #4). Decisión: sin sesión, solo fecha, hora y estado.
			//
			// Para que una voluntaria aprobada (`gestionar_mis_turnos`, sin `convoca_shifts_manage_turnos`)
			// pueda apuntarse a un turno libre o liberar el suyo sin ver datos personales de nadie, se
			// expone lo justo en forma de booleanos (issue #103): `libre` (se puede coger) y `es_mio`
			// (el turno lo cubre quien pregunta).
			$props = array(
				'estado'        => $estado,
				'actividad'     => ( function ( $pid ) {
					$terms = \get_the_terms( $pid, 'convoca_shifts_actividad' );
					return ( ! empty( $terms ) && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
				} )( $post_id ),
				'actividad_url' => ( function ( $pid ) {
					$terms = \get_the_terms( $pid, 'convoca_shifts_actividad' );
					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						return get_term_meta( $terms[0]->term_id, 'convoca_shifts_url_info', true );
					}
					return '';
				} )( $post_id ),
				'libre'         => ( 'abierto_disponible' === $estado && $responsable_id <= 0 ),
				'es_mio'        => ( $responsable_id > 0 && $usuario_actual === $responsable_id ),
			);

			if ( $puede_ver_planificacion ) {
				$props['responsable_id']     = $responsable_id;
				$props['responsable_nombre'] = $responsable_nombre;
				$props['notas']              = get_post_meta( $post_id, '_notas', true );
				$props['necesita_apoyo']     = (int) get_post_meta( $post_id, '_necesita_apoyo', true );
				$props['monitor']            = ( function ( $pid ) {
					$monitor_id = (int) get_post_meta( $pid, '_monitor', true );
					if ( $monitor_id > 0 ) {
						$mu = get_userdata( $monitor_id );
						return $mu ? $mu->display_name : '';
					}
					return '';
				} )( $post_id );
			}

			$events[] = array(
				'id'            => $post_id,
				'title'         => $puede_ver_planificacion ? html_entity_decode( $title ) : convoca_shifts_titulo_publico( $estado, $responsable_id ),
				'start'         => $event_start,
				'end'           => $event_end,
				'color'         => $color,
				'textColor'     => $text_color,
				'extendedProps' => $props,
			);
		}
		wp_reset_postdata();
	}

	return rest_ensure_response( $events );
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_apuntarse_turno( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_apuntarse', 10, 3600 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiados intentos. Inténtalo de nuevo en una hora.', array( 'status' => 429 ) );
	}
	$post_id = $request->get_param( 'id' );
	$user_id = get_current_user_id();

	$post = get_post( $post_id );
	// Solo turnos publicados: un borrador, privado, pendiente o de la papelera no se reclama —y
	// menos aún se publica por la cara desde la ruta— (auditoría 2026-12, shifts#53).
	if ( ! $post || $post->post_type !== 'centro_turno' || 'publish' !== $post->post_status ) {
		return new \WP_Error( 'not_found', 'Turno no encontrado', array( 'status' => 404 ) );
	}

	$estado = get_post_meta( $post_id, '_estado', true );

	if ( $estado !== 'abierto_disponible' ) {
		return new \WP_Error( 'not_available', 'El turno ya está ocupado. Por favor, elige otro horario.', array( 'status' => 400 ) );
	}

	// Prevención: No permitir apuntarse a turnos pasados (usar _fecha_inicio, no post_date).
	$fecha_inicio_turno = get_post_meta( $post_id, '_fecha_inicio', true );
	if ( $fecha_inicio_turno ) {
		$fecha_inicio_ts = strtotime( $fecha_inicio_turno );
		if ( $fecha_inicio_ts < time() ) {
			return new \WP_Error( 'past_turno', 'No puedes apuntarte a un turno que ya ha pasado.', array( 'status' => 400 ) );
		}
	}

	// Transactional block to prevent race conditions on overlap and assignment.
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' );

	// Bloquea la FILA DEL TURNO, no la meta: si `_id_responsable` no existe (turno sembrado a
	// mano o importado), bloquear la meta no bloquea nada y dos personas entraban a la vez (#42).
	$current_responsable = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT pm.meta_value FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_id_responsable'
         WHERE p.ID = %d AND p.post_type = 'centro_turno'
         FOR UPDATE",
			$post_id
		)
	);

	if ( $current_responsable !== null && (int) $current_responsable !== 0 ) {
		$wpdb->query( 'ROLLBACK' );
		return new \WP_Error( 'ya_cubierto', 'Alguien se ha adelantado 😅 Este turno ya está cubierto.', array( 'status' => 409 ) );
	}

	$hora_fin = get_post_meta( $post_id, '_hora_fin', true );

	// Aquí había una consulta con `FOR UPDATE` que **no servía**: comparaba `_fecha_inicio` (fecha y hora
	// completas) con una hora suelta (`_hora_fin`, `HH:MM`), así que el rango salía mal y bloqueaba
	// *todos* los turnos anteriores de la persona. Su resultado no se usaba para nada, y el solape real lo
	// decide `check_user_overlap()` justo debajo, que sí compara fechas con fechas y bloquea lo que
	// corresponde (shifts#74). Dos bloqueos amplios dentro de una transacción son la receta de un
	// interbloqueo entre dos personas apuntándose a la vez.
	//
	// Check for overlap INSIDE the transaction (with FOR UPDATE to lock conflicting rows).
	$conflict_id = convoca_shifts_check_user_overlap( $user_id, $fecha_inicio_turno, $hora_fin, $post_id, true );
	if ( $conflict_id ) {
		$wpdb->query( 'ROLLBACK' );
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
			convoca_shifts_log_activity( $user_id, $post_id, 'conflicto_horario_detectado', array( 'conflict_id' => $conflict_id ) );
		}
		return new \WP_Error( 'conflicto_horario', 'Ya tienes un turno asignado que se solapa con este horario.', array( 'status' => 400 ) );
	}

	// Atomic assignment: UPDATE si existe, INSERT si no existe.
	// La transacción con FOR UPDATE ya nos protege de condiciones de carrera.
	$rows = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_value = %d
         WHERE post_id = %d AND meta_key = '_id_responsable'
           AND meta_value IN ( '0', '' )",
			$user_id,
			$post_id
		)
	);

	if ( ! $rows ) {
		// Si no existía la meta o no se pudo actualizar, intentar INSERT.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
             SELECT %d, '_id_responsable', %d
             WHERE NOT EXISTS (
               SELECT 1 FROM {$wpdb->postmeta}
               WHERE post_id = %d AND meta_key = '_id_responsable'
             )",
				$post_id,
				$user_id,
				$post_id
			)
		);

		if ( ! $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'ya_cubierto', 'Alguien se ha adelantado 😅 Este turno ya está cubierto.', array( 'status' => 409 ) );
		}
	}

	// Sync internal state meta.
	update_post_meta( $post_id, '_estado', 'abierto_disponible' );

	// Commit early to release locks before heavy operations like email.
	$wpdb->query( 'COMMIT' );

	// Update Post Title (Non-critical if it fails after COMMIT, but we want it consistent).
	$user_info = get_userdata( $user_id );
	$nombre    = convoca_shifts_nombre_visible( $user_info );
	convoca_shifts_actualizar_turno(
		array(
			'ID'          => $post_id,
			'post_title'  => '🟢 Cubierto - ' . $nombre,
			'edit_date'   => true,
		)
	);

	$message = 'Turno asignado con éxito.';

	// Log activity.
	if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		convoca_shifts_log_activity( $user_id, $post_id, 'turno_cubierto' );
	}

	// Notify admin.
	$admin_email = get_option( 'admin_email' );
	$user_info   = get_userdata( $user_id );
	if ( $fecha_inicio_turno ) {
		try {
			$tz               = new DateTimeZone( wp_timezone_string() );
			$dt               = new \DateTime( $fecha_inicio_turno, $tz );
			$fecha_para_email = $dt->format( 'd/m/Y H:i' );
		} catch ( \Exception $e ) {
			$fecha_para_email = $fecha_inicio_turno;
		}
	} else {
		$fecha_para_email = $post->post_date;
	}
	// Sale con la identidad de Convoca. Sin copia: el destinatario ya es la asociación (issue convoca-core#6).
	// Se mira el retorno (shifts#76): el aviso a la asociación de que alguien ha cubierto un turno es el
	// único que recibe. Un fallo silencioso aquí deja a la coordinación creyendo que el turno sigue libre.
	$enviado = \Convoca\Core\Mailer::send(
		$admin_email,
		'Turno cubierto: ' . $post->post_title,
		'El voluntario ' . convoca_shifts_nombre_visible( $user_info ) . ' ha cubierto el turno del ' . $fecha_para_email . '.',
		array(
			'plugin'    => 'convoca-shifts',
			'template'  => 'turno_cubierto_admin',
			'copy'      => false,
			'entity_id' => $post->ID,
		)
	);

	if ( false === $enviado ) {
		\Convoca\Core\Logger::warning( 'No se pudo avisar a la asociación del turno cubierto', 'Turnos/API', $post->ID );
	}

	return rest_ensure_response(
		array(
			'success' => true,
			'message' => $message,
		)
	);
}

/**
 * Motivo por el que un turno no se puede liberar por REST, o null si se puede.
 *
 * @param int $post_id Turno.
 * @return \WP_Error|null
 */
function convoca_shifts_turno_no_liberable( int $post_id ) {
	$estado = get_post_meta( $post_id, '_estado', true );
	if ( 'cerrado' === $estado ) {
		return new \WP_Error( 'not_available', 'El turno está cerrado.', array( 'status' => 400 ) );
	}

	// H-035: no se libera un turno ya realizado ni uno pasado. Si se libera un turno con
	// asistencia, quien lo tenía conserva las horas y el marcador de contabilizadas impide
	// acreditar al siguiente; y un turno pasado ya no se puede cubrir de nuevo.
	$estado_real = (string) get_post_meta( $post_id, '_estado_real', true );
	if ( '' !== $estado_real && 'pendiente' !== $estado_real ) {
		return new \WP_Error( 'turno_realizado', __( 'No puedes liberar un turno que ya tiene asistencia registrada.', 'convoca-shifts' ), array( 'status' => 400 ) );
	}

	$fecha_inicio_turno = (string) get_post_meta( $post_id, '_fecha_inicio', true );
	if ( '' === $fecha_inicio_turno ) {
		return null;
	}
	$fecha_inicio_ts = strtotime( $fecha_inicio_turno );
	if ( false !== $fecha_inicio_ts && $fecha_inicio_ts < time() ) {
		return new \WP_Error( 'past_turno', __( 'No puedes liberar un turno que ya ha pasado.', 'convoca-shifts' ), array( 'status' => 400 ) );
	}

	return null;
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_desapuntarse_turno( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_desapuntarse', 10, 3600 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiados intentos. Inténtalo de nuevo en una hora.', array( 'status' => 429 ) );
	}
	$post_id = $request->get_param( 'id' );
	$user_id = get_current_user_id();

	$post = get_post( $post_id );
	// Solo turnos publicados: un borrador, privado, pendiente o de la papelera no se reclama —y
	// menos aún se publica por la cara desde la ruta— (auditoría 2026-12, shifts#53).
	if ( ! $post || $post->post_type !== 'centro_turno' || 'publish' !== $post->post_status ) {
		return new \WP_Error( 'not_found', 'Turno no encontrado', array( 'status' => 404 ) );
	}

	$no_liberable = convoca_shifts_turno_no_liberable( (int) $post_id );
	if ( null !== $no_liberable ) {
		return $no_liberable;
	}

	// Atomic release with transaction to prevent race conditions.
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' );

	// Lock the responsible meta row to prevent concurrent assignment.
	$current_responsable = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_id_responsable' FOR UPDATE",
			$post_id
		)
	);

	if ( (int) $current_responsable !== $user_id && ! current_user_can( 'manage_options' ) && ! current_user_can( 'convoca_shifts_manage_turnos' ) ) {
		$wpdb->query( 'ROLLBACK' );
		return new \WP_Error( 'not_yours', 'No eres el responsable de este turno.', array( 'status' => 400 ) );
	}

	// Release the turn.
	update_post_meta( $post_id, '_id_responsable', 0 );
	update_post_meta( $post_id, '_estado', 'abierto_disponible' );

	// Restore title to Pendiente.
	convoca_shifts_actualizar_turno(
		array(
			'ID'          => $post_id,
			'post_title'  => '🟡 Pendiente',
			'edit_date'   => true,
		)
	);

	$wpdb->query( 'COMMIT' );

	// Log activity.
	if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		convoca_shifts_log_activity( $user_id, $post_id, 'turno_liberado' );
	}

	return rest_ensure_response(
		array(
			'success' => true,
			'message' => __( 'Turno liberado con éxito.', 'convoca-shifts' ),
		)
	);
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_apuntarse_proximo( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_apuntarse_proximo', 10, 3600 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiados intentos. Inténtalo de nuevo en una hora.', array( 'status' => 429 ) );
	}
	$user_id = get_current_user_id();
	$now     = wp_date( 'Y-m-d H:i:s' );

	// Start transaction BEFORE any selection to prevent race conditions.
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' );

	// Single atomic select with FOR UPDATE to lock the row.
	$turno_id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} pm_fecha ON p.ID = pm_fecha.post_id AND pm_fecha.meta_key = '_fecha_inicio'
         LEFT JOIN {$wpdb->postmeta} pm_estado ON p.ID = pm_estado.post_id AND pm_estado.meta_key = '_estado'
         LEFT JOIN {$wpdb->postmeta} pm_responsable ON p.ID = pm_responsable.post_id AND pm_responsable.meta_key = '_id_responsable'
         WHERE p.post_type = 'centro_turno'
           AND p.post_status = 'publish'
           AND pm_fecha.meta_value > %s
           AND (pm_estado.meta_value = 'abierto_disponible' OR pm_estado.meta_value IS NULL)
           AND (CAST(pm_responsable.meta_value AS UNSIGNED) = 0 OR pm_responsable.meta_value IS NULL)
         ORDER BY pm_fecha.meta_value ASC
         LIMIT 1
         FOR UPDATE",
			$now
		)
	);

	if ( ! $turno_id ) {
		$wpdb->query( 'ROLLBACK' );
		return new \WP_Error( 'no_disponible', 'No hay turnos disponibles.', array( 'status' => 404 ) );
	}

	// El SELECT con FOR UPDATE bloquea la fila del turno; se relee la meta ya dentro del cerrojo.
	// Si otro la cubrió mientras esperábamos, esta petición no vuelve a asignar (#42).
	//
	// Se invalida la caché de la ficha antes de releer (shifts#75): dentro de una transacción,
	// `get_post_meta()` puede devolver el valor de antes del cerrojo, y entonces esta petición vuelve a
	// asignar un turno que otro acaba de cubrir.
	wp_cache_delete( $turno_id, 'post_meta' );

	// Una fila con la meta vacía no es un turno cubierto: `(int) '' === 0` daba «libre» y luego el
	// `UPDATE … meta_value = '0'` no casaba con `''`, así que el socio recibía 409 y el turno se quedaba
	// inasignable para siempre. Vacío es «sin asignar», y punto.
	$responsable_actual = (string) get_post_meta( $turno_id, '_id_responsable', true );

	if ( '' !== $responsable_actual && (int) $responsable_actual > 0 ) {
		$wpdb->query( 'ROLLBACK' );
		return new \WP_Error( 'ya_cubierto', 'Alguien se ha adelantado 😅', array( 'status' => 409 ) );
	}

	// Check if user already has a shift that overlaps.
	$hora_fin_candidate     = get_post_meta( $turno_id, '_hora_fin', true );
	$fecha_inicio_candidate = get_post_meta( $turno_id, '_fecha_inicio', true );
	$conflict_id            = convoca_shifts_check_user_overlap( $user_id, $fecha_inicio_candidate, $hora_fin_candidate );

	if ( $conflict_id ) {
		$wpdb->query( 'ROLLBACK' );
		if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
			convoca_shifts_log_activity(
				$user_id,
				$turno_id,
				'conflicto_horario_detectado',
				array(
					'automatico'  => true,
					'conflict_id' => $conflict_id,
				)
			);
		}
		$conflict_title = get_the_title( $conflict_id );
		return new \WP_Error( 'conflicto_horario', 'Ya tienes un turno asignado que se solapa con este (' . $conflict_title . ').', array( 'status' => 400 ) );
	}

	// Atomic assignment: UPDATE si existe, INSERT si no existe.
	$rows = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_value = %d
         WHERE post_id = %d AND meta_key = '_id_responsable' AND meta_value IN ( '0', '' )",
			$user_id,
			$turno_id
		)
	);

	if ( ! $rows ) {
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
             SELECT %d, '_id_responsable', %d
             WHERE NOT EXISTS (
               SELECT 1 FROM {$wpdb->postmeta}
               WHERE post_id = %d AND meta_key = '_id_responsable'
             )",
				$turno_id,
				$user_id,
				$turno_id
			)
		);

		if ( ! $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'ya_cubierto', 'Alguien se ha adelantado 😅', array( 'status' => 409 ) );
		}
	}

	// Update state.
	update_post_meta( $turno_id, '_estado', 'abierto_disponible' );

	// Commit.
	$wpdb->query( 'COMMIT' );

	// Get turn details.
	$post_id     = $turno_id;
	$turno_post  = get_post( $post_id );
	$user_info   = get_userdata( $user_id );
	$nombre      = convoca_shifts_nombre_visible( $user_info );
	$title       = convoca_shifts_prop_texto( $turno_post, 'post_title' );
	$fecha_turno = get_post_meta( $turno_id, '_fecha_inicio', true );
	// La fecha está en hora local del sitio: se lee con DateTimeImmutable en wp_timezone() (issue #93),
	// no con strtotime()+wp_date() (que la releía como UTC y la desplazaba 1-2 h).
	$sin_hora = (bool) get_post_meta( $turno_id, '_sin_hora', true );
	$dt       = $fecha_turno ? convoca_shifts_fecha_local( (string) $fecha_turno ) : null;
	if ( $dt && ! $sin_hora ) {
		$date = $dt->format( 'd/m/Y' ) . ' ' . __( 'a las', 'convoca-shifts' ) . ' ' . $dt->format( 'H:i' );
	} elseif ( $dt ) {
		// Turno sin hora: se dice el día y no se inventa una hora.
		$date = $dt->format( 'd/m/Y' );
	} elseif ( $fecha_turno && strlen( (string) $fecha_turno ) >= 10 ) {
		$dt_dia = convoca_shifts_fecha_local( substr( (string) $fecha_turno, 0, 10 ) );
		$date   = $dt_dia ? $dt_dia->format( 'd/m/Y' ) : convoca_shifts_prop_texto( $turno_post, 'post_date' );
	} else {
		$date = convoca_shifts_prop_texto( $turno_post, 'post_date' );
	}
	convoca_shifts_actualizar_turno(
		array(
			'ID'          => $post_id,
			'post_title'  => '🟢 Cubierto - ' . $nombre,
			'edit_date'   => true,
		)
	);

	// Log activity.
	if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		convoca_shifts_log_activity( $user_id, $post_id, 'turno_cubierto', array( 'automatico' => true ) );
	}

	wp_reset_postdata();

	return rest_ensure_response(
		array(
			'success' => true,
			'message' => __( '¡Te has apuntado al turno del ', 'convoca-shifts' ) . $date . '!',
		)
	);
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_get_proximo_libre( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_proximo_libre', 30, 60 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiadas peticiones. Inténtalo de nuevo en un minuto.', array( 'status' => 429 ) );
	}
	$now = wp_date( 'Y-m-d H:i:s' );

	$args = array(
		'post_type'      => 'centro_turno',
		'posts_per_page' => 1,
		'post_status'    => 'publish',
		'orderby'        => 'meta_value',
		'meta_key'       => '_fecha_inicio',
		'order'          => 'ASC',
		'meta_query'     => array(
			'relation' => 'AND',
			array(
				'key'     => '_fecha_inicio',
				'value'   => $now,
				'compare' => '>',
				'type'    => 'DATETIME',
			),
			array(
				'key'     => '_estado',
				'value'   => 'abierto_disponible',
				'compare' => '=',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_id_responsable',
					'value'   => 0,
					'type'    => 'NUMERIC',
					'compare' => '=',
				),
				array(
					'key'     => '_id_responsable',
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => '_id_responsable',
					'compare' => 'NOT EXISTS',
				),
			),
		),
	);

	$turnos = new \WP_Query( $args );
	if ( $turnos->have_posts() ) {
		$turnos->the_post();

		$fecha_inicio = get_post_meta( (int) get_the_ID(), '_fecha_inicio', true );
		if ( $fecha_inicio ) {
			try {
				$tz    = new DateTimeZone( wp_timezone_string() );
				$dt    = new \DateTime( $fecha_inicio, $tz );
				$fecha = $dt->format( 'd/m/Y H:i' );
			} catch ( \Exception $e ) {
				// El meta crudo no: es un valor que puede venir de REST y acabar pintado. Si no se puede
				// leer como fecha, no hay fecha que enseñar (shifts#87).
				$fecha = '';
			}
		} else {
			$fecha = convoca_shifts_fecha_legible( (int) get_post_timestamp() );
		}
		wp_reset_postdata();

		return rest_ensure_response(
			array(
				'encontrado' => true,
				'texto'      => __( 'Próximo turno sin cubrir: ', 'convoca-shifts' ) . $fecha,
			)
		);
	}

	return rest_ensure_response(
		array(
			'encontrado' => false,
			'texto'      => __( '¡Todos los turnos están cubiertos! 🎉', 'convoca-shifts' ),
		)
	);
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_rest_crear_turno( WP_REST_Request $request ) {
	if ( class_exists( '\\Convoca\\Core\\Utils' ) && ! \Convoca\Core\Utils::check_rate_limit( 'convoca_shifts_crear_turno', 10, 3600 ) ) {
		return new \WP_Error( 'rest_rate_limit', 'Demasiados intentos. Inténtalo de nuevo en una hora.', array( 'status' => 429 ) );
	}
	$date    = sanitize_text_field( $request->get_param( 'date' ) );
	$h_start = sanitize_text_field( $request->get_param( 'h_start' ) );
	$h_end   = sanitize_text_field( $request->get_param( 'h_end' ) );
	$estado  = sanitize_text_field( $request->get_param( 'estado' ) );

	// Safety check: Only admins can create "Ocupado" or "Cerrado".
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'convoca_shifts_manage_turnos' ) ) {
		$estado = 'abierto_disponible';

		// Safety check: Don't allow creating past turns for non-admins.
		$fecha_actual    = wp_date( 'Y-m-d' );
		$ahora_mysql     = wp_date( 'Y-m-d H:i:s' );
		$requested_start = $date . ' ' . $h_start . ':00';

		if ( $date < $fecha_actual || ( $date === $fecha_actual && $requested_start < $ahora_mysql ) ) {
			return new \WP_Error( 'past_date', 'No puedes crear un turno en el pasado.', array( 'status' => 400 ) );
		}
	}

	$apoyo_raw = $request->get_param( 'apoyo' );
	$apoyo     = ( $apoyo_raw === 'true' || $apoyo_raw === true || $apoyo_raw === 1 || $apoyo_raw === '1' );

	$post_id = convoca_shifts_insert_turno(
		array(
			'date'           => $date,
			'h_start'        => $h_start,
			'h_end'          => $h_end,
			'estado'         => $estado,
			'necesita_apoyo' => $apoyo,
		)
	);

	// `convoca_shifts_insert_turno()` devuelve el identificador o un error; sin `$wp_error`, un fallo de
	// WordPress es 0. Sin mirar el 0, el endpoint contestaba «creado» con `id: 0`.
	if ( ! $post_id || is_wp_error( $post_id ) ) {
		return new \WP_Error( 'create_failed', 'No se pudo crear el turno.', array( 'status' => 500 ) );
	}

	// Log activity.
	if ( function_exists( 'Convoca\Shifts\convoca_shifts_log_activity' ) ) {
		convoca_shifts_log_activity( get_current_user_id(), $post_id, 'turno_creado', array( 'origen' => 'frontend' ) );
	}

	return rest_ensure_response(
		array(
			'success' => true,
			'message' => __( 'Turno creado correctamente.', 'convoca-shifts' ),
			'id'      => $post_id,
		)
	);
}

/**
 * Format date helper for apuntarse_proximo response.
 */
function apuntarse_proximo_format_date( mixed $fecha_turno, mixed $turno_post ): string {
	if ( $fecha_turno ) {
		try {
			$tz = new DateTimeZone( wp_timezone_string() );
			$dt = new \DateTime( $fecha_turno, $tz );
			return $dt->format( 'd/m/Y' ) . ' ' . __( 'a las', 'convoca-shifts' ) . ' ' . $dt->format( 'H:i' );
		} catch ( \Exception $e ) {
			return $fecha_turno;
		}
	}
	return $turno_post->post_date;
}

/**
 * Lee una propiedad de texto de un objeto con tolerancia a dobles de prueba.
 *
 * @param mixed  $objeto Objeto (WP_Post o doble).
 * @param string $clave  Propiedad a leer.
 * @return string Vacío si no hay objeto o la propiedad no existe.
 */
function convoca_shifts_prop_texto( $objeto, string $clave ): string {
	if ( ! is_object( $objeto ) ) {
		return '';
	}

	$datos = get_object_vars( $objeto );

	return (string) ( $datos[ $clave ] ?? '' );
}

/**
 * Nombre visible de un usuario, sea WP_User o un doble de las pruebas.
 *
 * `get_userdata()` devuelve false si la cuenta ya no existe; leer la propiedad
 * directamente dejaba un aviso de PHP justo cuando tocaba avisar.
 *
 * @param mixed $usuario Resultado de get_userdata().
 * @return string Nombre a mostrar (vacío si no hay usuario).
 */
function convoca_shifts_nombre_visible( $usuario ): string {
	if ( ! is_object( $usuario ) ) {
		return '';
	}

	$datos  = get_object_vars( $usuario );
	$nombre = (string) ( $datos['first_name'] ?? '' );

	return '' !== $nombre ? $nombre : (string) ( $datos['display_name'] ?? '' );
}
