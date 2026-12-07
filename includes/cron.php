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
 * Asegura los eventos del cron.
 *
 * Idempotente: si el evento existe no lo toca. Se llama en la activación y también en `init`, porque un
 * sitio ya activo (o uno al que un plugin de caché le vacía la tabla de cron) no vuelve a pasar por la
 * activación y se quedaba sin recordatorios ni limpieza, en silencio (issue #33).
 */
function convoca_shifts_schedule_cron(): void {
	if ( ! wp_next_scheduled( 'convoca_shifts_hourly_event' ) ) {
		wp_schedule_event( time(), 'hourly', 'convoca_shifts_hourly_event' );
	}
	if ( ! wp_next_scheduled( 'convoca_shifts_daily_event' ) ) {
		wp_schedule_event( time(), 'daily', 'convoca_shifts_daily_event' );
	}
}

function convoca_shifts_clear_cron(): void {
	$hourly_timestamp = wp_next_scheduled( 'convoca_shifts_hourly_event' );
	if ( $hourly_timestamp ) {
		\wp_unschedule_event( $hourly_timestamp, 'convoca_shifts_hourly_event' );
	}
	$daily_timestamp = wp_next_scheduled( 'convoca_shifts_daily_event' );
	if ( $daily_timestamp ) {
		\wp_unschedule_event( $daily_timestamp, 'convoca_shifts_daily_event' );
	}
}

// Se asegura en cada carga: la activación no basta para los sitios que ya estaban activos (#33).
add_action( 'init', 'Convoca\Shifts\convoca_shifts_schedule_cron' );

add_action( 'convoca_shifts_hourly_event', 'Convoca\Shifts\convoca_shifts_send_reminders' );
add_action( 'convoca_shifts_daily_event', 'Convoca\Shifts\convoca_shifts_cleanup_old_meta' );
add_action( 'convoca_shifts_daily_event', 'Convoca\Shifts\convoca_shifts_purgar_registro' );

/**
 * Retención del registro de actividad (shifts#68).
 *
 * La tabla guardaba `user_id`, la acción y, en los conflictos, un volcado por cada solape, y **no se
 * purgaba nunca**: crecía con el uso y con ella la lista de quién hizo qué y cuándo. 180 días es lo que
 * hace falta para reconstruir un cambio de cuadrante de un trimestre; más allá es acumular datos
 * personales sin motivo.
 */
function convoca_shifts_purgar_registro(): void {
	global $wpdb;

	$tabla = $wpdb->prefix . 'convoca_shifts_activity_log';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tabla propia y limpieza programada.
	$existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) );

	if ( $existe !== $tabla ) {
		return;
	}

	$limite = wp_date( 'Y-m-d H:i:s', time() - ( 180 * DAY_IN_SECONDS ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- idem, con la fecha parametrizada.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tabla} WHERE created_at < %s", $limite ) );
}

function convoca_shifts_cleanup_old_meta(): void {
	global $wpdb;
	$two_days_ago = wp_date( 'Y-m-d H:i:s', time() - ( 2 * DAY_IN_SECONDS ) );

	// Delete _convoca_shifts_reminder_sent for old posts to keep db clean.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE pm FROM {$wpdb->postmeta} pm
         JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = '_convoca_shifts_reminder_sent'
           AND p.post_date < %s",
			$two_days_ago
		)
	);
}

function convoca_shifts_send_reminders(): void {
	if ( ! \Convoca\Core\Utils::acquire_lock( 'convoca_shifts_reminder_cron', 120 ) ) {
		return;
	}
	try {
		// Find turnos starting in the next 2 hours.
		$now          = time();
		$in_two_hours = $now + ( 2 * HOUR_IN_SECONDS );

		$args = array(
			'post_type'      => 'centro_turno',
			'posts_per_page' => -1,

			/*
			 * Un turno con fecha futura es una entrada programada: el nucleo le pone
			 * estado 'future', no 'publish' (regla de WordPress: post_date a mas de un
			 * minuto en el futuro => 'future'). Y la ventana del recordatorio es,
			 * precisamente, futura (proximas 2 horas). Exigir solo 'publish' dejaba
			 * fuera, siempre, los turnos a los que hay que avisar (issue #1). El
			 * recordatorio busca los dos estados; el filtro real de "a quien avisar"
			 * son las meta_query de abajo y la re-verificacion dentro del bucle.
			 */
			'post_status'    => array( 'publish', 'future' ),
			'date_query'     => array(
				array(
					'after'     => wp_date( 'Y-m-d H:i:s', $now ),
					'before'    => wp_date( 'Y-m-d H:i:s', $in_two_hours ),
					'inclusive' => true,
				),
			),
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_id_responsable',
					'value'   => 0,
					'compare' => '>',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_estado',
						'value'   => 'abierto_disponible',
						'compare' => '=',
					),
					array(
						'key'     => '_estado',
						'value'   => 'abierto_ocupado',
						'compare' => '=',
					),
				),
			),
		);

		$turnos = new \WP_Query( $args );

		if ( $turnos->have_posts() ) {
			while ( $turnos->have_posts() ) {
				$turnos->the_post();
				$post_id = (int) get_the_ID();

				// Avoid sending multiple reminders for the same turno.
				if ( get_post_meta( $post_id, '_convoca_shifts_reminder_sent', true ) ) {
					continue;
				}

				// Re-verify state: turno might have been cancelled or reassigned after the query.
				$current_estado = get_post_meta( $post_id, '_estado', true );
				if ( $current_estado === 'cerrado' || empty( $current_estado ) ) {
					continue;
				}
				$current_responsable = (int) get_post_meta( $post_id, '_id_responsable', true );
				if ( $current_responsable <= 0 ) {
					continue;
				}

				// `NOT IN` sobre un meta que no existe genera INNER JOIN y dejaba fuera los turnos sin
				// `_estado_real` (los crean el generador, el importador y REST): no recibían recordatorio
				// nunca. Se filtra aquí, que además lee el valor real del turno (shifts#55).
				$current_estado_real = (string) get_post_meta( $post_id, '_estado_real', true );
				if ( in_array( $current_estado_real, array( 'realizado', 'no_asistio' ), true ) ) {
					continue;
				}

				$user = get_userdata( $current_responsable );

				if ( $user ) {
					$subject = __( 'Recordatorio de turno', 'convoca-shifts' );
					/* translators: 1: first name, 2: turn title, 3: start time */
					$reminder_text = __( 'Hola %1$s,\n\nTe recordamos que tienes un turno asignado para abrir el centro pronto:\n\nTurno: %2$s\nHora de inicio: %3$s\n\n¡Gracias por tu voluntariado!', 'convoca-shifts' );
					$message       = sprintf(
						$reminder_text,
						$user->first_name,
						get_the_title(),
						get_the_date( 'Y-m-d H:i' )
					);

					// Sale con la identidad de Convoca y con copia a la asociación (issue convoca-core#6).
					$enviado = \Convoca\Core\Mailer::send(
						$user->user_email,
						$subject,
						$message,
						array(
							'plugin'    => 'convoca-shifts',
							'template'  => 'recordatorio_turno',
							'entity_id' => $post_id,
						)
					);

					// Solo se marca si salió (shifts#76). Marcarlo siempre convertía un fallo de envío en un
					// recordatorio perdido **y** silencioso: el turno figuraba como avisado y nadie se
					// enteraba. Si falla, se queda sin marcar y el siguiente pase lo reintenta.
					if ( false === $enviado ) {
						\Convoca\Core\Logger::warning(
							'No se pudo enviar el recordatorio del turno a ' . $user->user_email,
							'Turnos/Cron',
							$post_id
						);
					} else {
						update_post_meta( $post_id, '_convoca_shifts_reminder_sent', 1 );
					}
				}
			}
			wp_reset_postdata();
		}
	} finally {
		\Convoca\Core\Utils::release_lock( 'convoca_shifts_reminder_cron' );
	}
}
