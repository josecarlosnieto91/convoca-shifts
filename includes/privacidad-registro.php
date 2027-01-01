<?php
/**
 * Privacidad del registro de actividad: exportador y borrador (shifts#68).
 *
 * La tabla `convoca_shifts_activity_log` guarda quién hizo qué y cuándo, y en los conflictos un volcado
 * por cada solape. WordPress tiene desde 4.9.6 dos ganchos para que un plugin responda a una solicitud de
 * acceso o de supresión de una persona: sin ellos, la tabla era un punto ciego —el sitio podía exportar
 * los datos de alguien sin incluir esto, y borrar su cuenta sin borrarlo.
 *
 * @package Convoca\Shifts
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Grupo y nombre con el que aparecen estos datos en la herramienta de privacidad. */
const PRIVACIDAD_GRUPO = 'convoca-shifts';

/**
 * Registra el exportador y el borrador.
 *
 * @param array<string, array<string, mixed>> $exportadores Exportadores.
 * @return array<string, array<string, mixed>>
 */
function convoca_shifts_registrar_exportador( $exportadores ) {
	$exportadores['convoca-shifts-registro'] = array(
		'exporter_friendly_name' => __( 'Convoca Shifts — registro de actividad', 'convoca-shifts' ),
		'callback'               => __NAMESPACE__ . '\\convoca_shifts_exportar_registro',
	);

	return $exportadores;
}

/**
 * Registra el borrador.
 *
 * @param array<string, array<string, mixed>> $borradores Borradores.
 * @return array<string, array<string, mixed>>
 */
function convoca_shifts_registrar_borrador( $borradores ) {
	$borradores['convoca-shifts-registro'] = array(
		'eraser_friendly_name' => __( 'Convoca Shifts — registro de actividad', 'convoca-shifts' ),
		'callback'             => __NAMESPACE__ . '\\convoca_shifts_borrar_registro',
	);

	return $borradores;
}

/**
 * Tabla del registro, si existe.
 *
 * @return string
 */
function convoca_shifts_tabla_registro(): string {
	global $wpdb;

	$tabla = $wpdb->prefix . 'convoca_shifts_activity_log';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombre propio.
	$existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) );

	return $existe === $tabla ? $tabla : '';
}

/**
 * Exporta las filas de una persona.
 *
 * @param string $email Correo.
 * @param int    $pagina Página.
 * @return array<string, mixed>
 */
function convoca_shifts_exportar_registro( $email, $pagina = 1 ) {
	global $wpdb;

	$vacio = array(
		'data' => array(),
		'done' => true,
	);

	$usuario = get_user_by( 'email', $email );

	if ( ! $usuario instanceof \WP_User ) {
		return $vacio;
	}

	$items = array();
	$tabla = convoca_shifts_tabla_registro();

	if ( '' !== $tabla ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tabla propia, valor parametrizado.
		$filas = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT turno_id, action, data, created_at FROM {$tabla} WHERE user_id = %d ORDER BY created_at ASC",
				(int) $usuario->ID
			)
		);

		foreach ( (array) $filas as $fila ) {
			$items[] = array(
				'group_id'    => PRIVACIDAD_GRUPO,
				'group_label' => __( 'Convoca Shifts', 'convoca-shifts' ),
				'item_id'     => 'turno-' . (int) $fila->turno_id . '-' . md5( (string) $fila->created_at ),
				'data'        => array(
					array(
						'name'  => __( 'Turno', 'convoca-shifts' ),
						'value' => (string) (int) $fila->turno_id,
					),
					array(
						'name'  => __( 'Acción', 'convoca-shifts' ),
						'value' => (string) $fila->action,
					),
					array(
						'name'  => __( 'Fecha', 'convoca-shifts' ),
						'value' => (string) $fila->created_at,
					),
				),
			);
		}
	}

	// Faltas sin justificar (issue #97): mapa turno → fecha en usermeta. Se exportan aunque la tabla
	// del registro no exista todavía.
	$faltas = get_user_meta( (int) $usuario->ID, '_convoca_no_shows', true );
	if ( is_array( $faltas ) ) {
		foreach ( $faltas as $turno_id => $fecha ) {
			$items[] = array(
				'group_id'    => PRIVACIDAD_GRUPO,
				'group_label' => __( 'Convoca Shifts', 'convoca-shifts' ),
				'item_id'     => 'falta-' . (int) $turno_id . '-' . (string) $fecha,
				'data'        => array(
					array(
						'name'  => __( 'Falta sin justificar en el turno', 'convoca-shifts' ),
						'value' => (string) (int) $turno_id,
					),
					array(
						'name'  => __( 'Fecha de la falta', 'convoca-shifts' ),
						'value' => (string) $fecha,
					),
				),
			);
		}
	}

	if ( empty( $items ) ) {
		return $vacio;
	}

	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * Borra las filas de una persona.
 *
 * @param string $email Correo.
 * @param int    $pagina Página.
 * @return array<string, mixed>
 */
function convoca_shifts_borrar_registro( $email, $pagina = 1 ) {
	global $wpdb;

	$sin_nada = array(
		'items_removed'  => false,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);

	$usuario = get_user_by( 'email', $email );

	if ( ! $usuario instanceof \WP_User ) {
		return $sin_nada;
	}

	$items_removed = false;
	$tabla         = convoca_shifts_tabla_registro();

	if ( '' !== $tabla ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tabla propia, valor parametrizado.
		$borradas      = $wpdb->delete(
			$tabla,
			array( 'user_id' => (int) $usuario->ID ),
			array( '%d' )
		);
		$items_removed = (int) $borradas > 0;
	}

	// El secreto del feed también es de esa persona.
	delete_user_meta( (int) $usuario->ID, '_convoca_shifts_ics_secreto' );

	// Y sus faltas sin justificar (issue #97): se borran aunque la tabla del registro no exista.
	$faltas = get_user_meta( (int) $usuario->ID, '_convoca_no_shows', true );
	if ( '' !== $faltas && array() !== $faltas ) {
		delete_user_meta( (int) $usuario->ID, '_convoca_no_shows' );
		$items_removed = true;
	}

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

add_filter( 'wp_privacy_personal_data_exporters', __NAMESPACE__ . '\\convoca_shifts_registrar_exportador' );
add_filter( 'wp_privacy_personal_data_erasers', __NAMESPACE__ . '\\convoca_shifts_registrar_borrador' );
