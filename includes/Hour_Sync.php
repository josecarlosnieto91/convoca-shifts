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
 * Hour synchronization for volunteers.
 *
 * @package Convoca\Shifts
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hour_Sync {

	/**
	 * Synchronizes shift hours to the volunteer's global hour pool.
	 * Called when a shift's attendance status changes.
	 *
	 * **Sin transacción propia por defecto cuando la abre otro** (shifts#58): antes hacía
	 * `START TRANSACTION`, que en MySQL **confirma** la del llamador, y luego su `COMMIT`. El
	 * `ROLLBACK` de fuera no deshacía nada: si esta función fallaba, `_estado_real` se quedaba en
	 * `realizado` sin horas y sin aviso. El que abre la transacción es el que la cierra; aquí solo se
	 * pide prestada.
	 *
	 * @param int    $post_id        Shift (turno) ID.
	 * @param int    $user_id        Responsible user ID.
	 * @param string $status         New status ('realizado', 'no_asistio', 'pendiente').
	 * @param bool   $en_transaccion El llamador ya tiene una transacción abierta.
	 * @return bool Cierto si las horas quedaron aplicadas (o no había nada que hacer).
	 */
	public static function sync_hours_to_volunteer_global( int $post_id, int $user_id, string $status, bool $en_transaccion = false ): bool {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return true;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return true;
		}

		// Quién acredita horas lo dice la puerta del libro, no un rol leído desde aquí: Shifts no administra
		// miembros ni decide quién es voluntario (eso son las fichas y las aprobaciones). Por defecto la
		// puerta está CERRADA, así que en un sitio sin gestión de personas el turno se marca realizado y
		// no se acredita nada. Revocar sí se permite siempre: si un turno pasa a «no asistió», las horas
		// que hubiera hay que quitarlas, y eso es limpieza, no acreditación.

		// Solo `realizado` acredita y necesita la puerta del libro. Cualquier otro estado es
		// limpieza: si a la persona se le cerró la puerta, cambiar el turno a `pendiente`,
		// `justificada` o `cancelada_aviso` tiene que poder retirar las horas ya acreditadas
		// (shifts#57).
		if ( 'realizado' === $status && ! \Convoca\Core\Hour_Ledger::puede_acreditar_horas( $user_id ) ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'centro_turno' ) {
			return true;
		}

		$should_log     = false;
		$should_hook    = false;
		$should_revoke  = false;
		$diff_hours     = 0;
		$log_entry_data = null;

		if ( ! $en_transaccion ) {
			$wpdb->query( 'START TRANSACTION' );
		}

		try {
			// Lock the shift post to ensure atomic processing of this shift's hours.
			$wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $post_id ) );

			// Get hours already counted, using DB directly to bypass WP Cache within transaction.
			$horas_contabilizadas = (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_convoca_shifts_horas_contabilizadas'",
					$post_id
				)
			);

			// If newly marked as 'realizado' and NOT yet counted.
			if ( $status === 'realizado' && $horas_contabilizadas <= 0 ) {

				// Una sola regla para todo el plugin (shifts#69): la duración la calcula
				// `convoca_shifts_duracion_horas()`, no cada pantalla por su cuenta.
				$hours = convoca_shifts_duracion_horas( (int) $post_id );

				if ( $hours > 0 ) {
					self::update_global_hours_locked( $user_id, $hours );
					update_post_meta( $post_id, '_convoca_shifts_horas_contabilizadas', $hours );

					// Prepare log entry data (will be created after commit).
					$log_entry_data = array(
						'post_id' => $post_id,
						'user_id' => $user_id,
						'hours'   => $hours,
					);

					$should_hook = true;
					$diff_hours  = $hours;
				}
			}
			// If it was already counted but status changed to something else, we should subtract the hours.
			elseif ( $status !== 'realizado' && $horas_contabilizadas > 0 ) {
				self::update_global_hours_locked( $user_id, -$horas_contabilizadas );
				delete_post_meta( $post_id, '_convoca_shifts_horas_contabilizadas' );

				$should_hook   = true;
				$should_revoke = true;
				$diff_hours    = -$horas_contabilizadas;
			}

			if ( ! $en_transaccion ) {
				$wpdb->query( 'COMMIT' );
			}

			// Acreditación fuera de la transacción: un único registro por turno, que se
			// reactiva si el turno se vuelve a marcar como realizado.
			if ( $log_entry_data ) {
				$turno = get_post( $log_entry_data['post_id'] );
				$user  = get_userdata( $log_entry_data['user_id'] );

				\Convoca\Core\Hour_Ledger::credit(
					\Convoca\Core\Hour_Ledger::ORIGEN_TURNO,
					(int) $log_entry_data['post_id'],
					(int) $log_entry_data['user_id'],
					(float) $log_entry_data['hours'],
					array(
						'title'  => sprintf( 'Horas Turno CS #%d - %s', (int) $log_entry_data['post_id'], $user ? $user->display_name : '' ),
						'tareas' => $turno ? ( 'Turno: ' . $turno->post_title ) : '',
					)
				);
			}

			// El turno deja de estar realizado: se invalida su acreditación (no se borra).
			if ( $should_revoke ) {
				\Convoca\Core\Hour_Ledger::revoke(
					\Convoca\Core\Hour_Ledger::ORIGEN_TURNO,
					$post_id,
					'Turno desmarcado: ' . $status
				);
			}

			// Fire hook only after successful commit.
			if ( $should_hook ) {
				\Convoca\Core\Utils::do_action( 'convoca_after_horas_voluntario_actualizadas', 'convoca_horas_voluntario_actualizadas', $user_id, $diff_hours );
			}
		} catch ( \Throwable $e ) {
			\Convoca\Core\Logger::error( 'Error en sincronización de horas: ' . $e->getMessage(), 'Turnos/Sync', $post_id );

			if ( ! $en_transaccion ) {
				$wpdb->query( 'ROLLBACK' );
				return false;
			}

			// La transacción es de quien llama: se le devuelve el error para que deshaga él. Tragárselo
			// aquí dejaba el turno marcado como realizado y sin horas.
			throw $e;
		}

		return true;
	}

	/**
	 * Cambia la asistencia de un turno pasando SIEMPRE por el libro de horas.
	 *
	 * Es la única puerta para las rutas que cambian quién hizo el turno (editor propio, edición rápida y
	 * acciones en bloque). Si se reasigna o se desmarca sin revocar, el responsable anterior conserva las
	 * horas y el marcador `_convoca_shifts_horas_contabilizadas` impide acreditar al nuevo (shifts#51 y
	 * shifts#52).
	 *
	 * @param int    $post_id               Turno.
	 * @param int    $nuevo_responsable     Persona que queda asignada.
	 * @param string $nuevo_estado          Estado real nuevo ('realizado', 'pendiente', …).
	 * @param int    $responsable_anterior  Persona que estaba asignada antes del cambio.
	 * @param string $estado_anterior       Estado real anterior.
	 */
	public static function cambiar_asistencia( int $post_id, int $nuevo_responsable, string $nuevo_estado, int $responsable_anterior = 0, string $estado_anterior = '' ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		$cambio_responsable = $nuevo_responsable !== $responsable_anterior;
		$deja_de_realizado  = 'realizado' !== $nuevo_estado;

		// Sin horas que quitar no se abre transacción: el guardado normal de un turno no debe pagar
		// siete consultas por un cambio que no toca el libro.
		$habia_horas = 'realizado' === $estado_anterior
			|| (float) get_post_meta( $post_id, '_convoca_shifts_horas_contabilizadas', true ) > 0;

		// Primero se le quitan las horas a quien ya no hizo el turno; si se acreditara al nuevo antes, el
		// marcador seguiría puesto y no cobraría nada.
		// Las dos operaciones en **una** transacción (shifts#58): quitar al anterior y acreditar al nuevo
		// tienen que ir juntas o no ir. Antes cada una abría la suya, así que un fallo en la segunda dejaba
		// las horas quitadas al anterior y sin poner al nuevo.
		$quitar    = $habia_horas && $responsable_anterior > 0 && ( $cambio_responsable || $deja_de_realizado );
		$acreditar = 'realizado' === $nuevo_estado && $nuevo_responsable > 0;

		// Sin nada que tocar no se abre transacción: el guardado normal de un turno no debe pagar una
		// ida y vuelta al servidor por un cambio que no toca el libro.
		if ( ! $quitar && ! $acreditar ) {
			return;
		}

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );

		try {
			if ( $quitar ) {
				self::sync_hours_to_volunteer_global( $post_id, $responsable_anterior, 'pendiente', true );
			}

			if ( $acreditar ) {
				self::sync_hours_to_volunteer_global( $post_id, $nuevo_responsable, 'realizado', true );
			}

			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			\Convoca\Core\Logger::error( 'Error al cambiar la asistencia: ' . $e->getMessage(), 'Turnos/Sync', $post_id );
		}
	}

	/**
	 * Adds or subtracts hours from the global pool (caller must handle transaction).
	 *
	 * `wp_usermeta` no tiene índice único en (user_id, meta_key), así que el `ON DUPLICATE KEY
	 * UPDATE` no se disparaba nunca: cada sincronización insertaba una fila más y
	 * `get_user_meta( …, true )` seguía leyendo la primera, con el total congelado (shifts#36).
	 * Se bloquea la fila existente y se actualiza esa; solo se inserta si no hay ninguna.
	 */
	private static function update_global_hours_locked( int $user_id, float $hours ): void {
		global $wpdb;
		$meta_key = '_convoca_horas_voluntariado_total';

		$umeta_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT umeta_id FROM {$wpdb->usermeta}
				 WHERE user_id = %d AND meta_key = %s
				 ORDER BY umeta_id ASC LIMIT 1 FOR UPDATE",
				$user_id,
				$meta_key
			)
		);

		if ( $umeta_id ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->usermeta}
					 SET meta_value = CAST(meta_value AS DECIMAL(10,2)) + %f
					 WHERE umeta_id = %d",
					$hours,
					(int) $umeta_id
				)
			);

			// Se escribe por SQL para no salir de la transacción, pero la caché no se entera: con caché de
			// objetos persistente, `get_user_meta` devolvía el total viejo hasta que caducara
			// (shifts#71). Se invalida explícitamente.
			wp_cache_delete( $user_id, 'user_meta' );

			return;
		}

		$wpdb->insert(
			$wpdb->usermeta,
			array(
				'user_id'    => $user_id,
				'meta_key'   => $meta_key,
				'meta_value' => $hours,
			)
		);

		// Y la segunda mitad del mismo problema: sin fila previa, dos transacciones concurrentes insertaban
		// dos y una suma se perdía — `FOR UPDATE` sobre un `SELECT` que no encuentra nada toma un cerrojo de
		// hueco, no impide el `INSERT` del otro. Se deja una sola fila y se suma en la que sobreviva.
		$filas = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id ASC",
				$user_id,
				$meta_key
			)
		);

		if ( count( $filas ) > 1 ) {
			$total = 0.0;

			foreach ( $filas as $fila ) {
				$total += (float) $wpdb->get_var(
					$wpdb->prepare( "SELECT meta_value FROM {$wpdb->usermeta} WHERE umeta_id = %d", (int) $fila )
				);
			}

			$conservar = (int) array_shift( $filas );

			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->usermeta} SET meta_value = %f WHERE umeta_id = %d",
					$total,
					$conservar
				)
			);

			foreach ( $filas as $sobra ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE umeta_id = %d", (int) $sobra ) );
			}
		}

		wp_cache_delete( $user_id, 'user_meta' );
	}
}
