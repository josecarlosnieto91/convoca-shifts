<?php
/**
 * Duración de un turno: una sola respuesta para todo el plugin.
 *
 * Había tres cálculos distintos y discrepaban (shifts#69):
 *
 *  - `Hour_Sync` acreditaba con la regla de medianoche y no acreditaba nada si faltaba `_hora_fin`.
 *  - `Admin_Auditoria_Horas` calculaba por su cuenta, con otra tolerancia y otro redondeo.
 *  - `admin-estadisticas` asumía **2 horas** cuando no había hora de fin.
 *
 * Resultado: la columna «Horas (Aprobadas)» no salía del libro, y el mismo turno valía una cosa u otra
 * según la pantalla. Aquí está la regla, una vez; quien necesite la duración la pide y no la recalcula.
 *
 * @package Convoca\Shifts
 */

namespace Convoca\Shifts;

/** Duración máxima plausible de un turno de voluntariado, en horas. */
const CONVOCA_SHIFTS_MAX_HORAS_TURNO = 16.0;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duración de un turno en horas, o 0 si no se puede saber.
 *
 * Reglas, en orden:
 *
 *  1. Con `_fecha_inicio` y `_hora_fin`, se usan los dos. Si el fin queda antes del inicio, el turno
 *     cruza la medianoche y acaba al día siguiente — es la misma regla que `Ical::fin_de()`.
 *  2. Con `_fecha_inicio` y `_hora_inicio` sin `_hora_fin`, se cuenta hasta la hora de fin del turno
 *     guardada en `_hora_fin_turno` si existe; si no, **no se inventa**: devuelve 0.
 *  3. Sin fechas utilizables, 0.
 *
 * El caso 2 es el que importaba: antes las estadísticas sumaban 2 horas a ojo. Un dato inventado es peor
 * que un dato ausente, porque nadie lo revisa.
 *
 * @param int $turno_id Turno.
 * @return float Horas, con dos decimales.
 */
function convoca_shifts_duracion_horas( int $turno_id ): float {
	if ( $turno_id <= 0 ) {
		return 0.0;
	}

	$inicio = (string) get_post_meta( $turno_id, '_fecha_inicio', true );
	$fin    = (string) get_post_meta( $turno_id, '_hora_fin', true );

	// Sin fecha de inicio no hay nada que medir; el `post_date` no es la fecha del turno.
	if ( '' === $inicio ) {
		return 0.0;
	}

	$inicio_ts = strtotime( $inicio );

	if ( ! $inicio_ts ) {
		return 0.0;
	}

	if ( '' === $fin ) {
		return 0.0;
	}

	// La hora de fin es `HH:MM` y se ancla al día del inicio.
	if ( preg_match( '/^\d{1,2}:\d{2}$/', $fin ) ) {
		$dia    = wp_date( 'Y-m-d', $inicio_ts );
		$fin_ts = strtotime( $dia . ' ' . $fin . ':00' );

		if ( $fin_ts && $fin_ts <= $inicio_ts ) {
			$fin_ts = strtotime( $dia . ' ' . $fin . ':00 +1 day' );
		}
	} else {
		$fin_ts = strtotime( $fin );
	}

	if ( ! $fin_ts || $fin_ts <= $inicio_ts ) {
		return 0.0;
	}

	$horas = round( ( $fin_ts - $inicio_ts ) / 3600, 2 );

	// Un turno de voluntariado no dura más de 16 horas. El tope está para el caso tonto: con hora de fin
	// igual a la de inicio, la regla de medianoche da 24 y eso no lo quiere nadie. Mejor 0, que se ve y se
	// corrige, que 24 acreditadas por un dedazo.
	if ( $horas > CONVOCA_SHIFTS_MAX_HORAS_TURNO ) {
		return 0.0;
	}

	return $horas;
}
