<?php
/**
 * El editor propio valida estados, fecha y horas antes de guardar.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use Convoca\Shifts\Tests\Support\EditorSaveRunner;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/Support/EditorSaveRunner.php';

/**
 * H-140.
 */
final class TurnoEditorValidacionTest extends TestCase {

	/**
	 * H-140: un estado o una asistencia que no existen se sustituyen por el valor válido.
	 */
	public function test_los_estados_inventados_no_se_guardan(): void {
		$resultado = $this->guardar_edicion(
			array(
				'convoca_shifts_estado'      => 'otro',
				'convoca_shifts_estado_real' => 'inventado',
				'convoca_shifts_hora_fin'    => '21:00',
			)
		);

		$this->assertNull( $resultado['error'], 'el guardado no debe cortarse: ' . (string) $resultado['error'] );
		$this->assertSame( 'abierto_disponible', $resultado['post_meta'][700]['_estado'] ?? null );
		$this->assertSame( 'pendiente', $resultado['post_meta'][700]['_estado_real'] ?? null );
	}

	/**
	 * H-140: una hora mal formada se rechaza antes de escribir nada.
	 */
	public function test_una_hora_invalida_se_rechaza_sin_tocar_el_turno(): void {
		$resultado = $this->guardar_edicion(
			array(
				'convoca_shifts_estado'      => 'otro',
				'convoca_shifts_estado_real' => 'inventado',
				'convoca_shifts_hora_fin'    => '25:99',
			)
		);

		$this->assertNotNull( $resultado['error'], 'la hora 25:99 no puede guardarse' );
		$this->assertSame( 'abierto_disponible', $resultado['post_meta'][700]['_estado'] ?? null, 'no se escribió el estado' );
		$this->assertSame( 'pendiente', $resultado['post_meta'][700]['_estado_real'] ?? null, 'no se escribió la asistencia' );
		$this->assertSame( '21:00', $resultado['post_meta'][700]['_hora_fin'] ?? null, 'no se escribió la hora' );
		$this->assertSame( '2026-11-05 17:00:00', $resultado['post_meta'][700]['_fecha_inicio'] ?? null );
	}

	/**
	 * H-140: un horario fuera de apertura/cierre se recorta al horario del centro.
	 */
	public function test_el_horario_se_recorta_al_del_centro(): void {
		$resultado = EditorSaveRunner::run(
			array(
				'post' => array(
					'_convoca_shifts_nonce'        => 'bueno',
					'post_id'                      => 0,
					'convoca_shifts_fecha'         => '2026-11-05',
					'convoca_shifts_hora_ini'      => '07:00',
					'convoca_shifts_hora_fin'      => '23:30',
					'convoca_shifts_estado'        => 'abierto_disponible',
					'convoca_shifts_estado_real'   => 'pendiente',
					'convoca_shifts_id_responsable' => '0',
				),
			)
		);

		$this->assertNull( $resultado['error'], 'el guardado no debe cortarse: ' . (string) $resultado['error'] );

		$turno_id = 0;
		foreach ( $resultado['posts'] as $id => $post ) {
			if ( isset( $post['post_type'] ) && 'centro_turno' === $post['post_type'] ) {
				$turno_id = (int) $id;
				break;
			}
		}

		$this->assertGreaterThan( 0, $turno_id );
		$this->assertSame( '2026-11-05 09:00:00', $resultado['post_meta'][ $turno_id ]['_fecha_inicio'] ?? null );
		$this->assertSame( '22:00', $resultado['post_meta'][ $turno_id ]['_hora_fin'] ?? null );
	}

	/**
	 * Guarda una edición del turno 700 con los campos indicados.
	 *
	 * @param array<string, string> $cambios Campos que cambian sobre el formulario base.
	 * @return array<string, mixed>
	 */
	private function guardar_edicion( array $cambios ): array {
		$meta = array(
			'_estado'         => 'abierto_disponible',
			'_estado_real'    => 'pendiente',
			'_hora_fin'       => '21:00',
			'_fecha_inicio'   => '2026-11-05 17:00:00',
			'_id_responsable' => 0,
		);

		return EditorSaveRunner::run(
			array(
				'stores' => array(
					'posts'     => array(
						700 => (object) array(
							'ID'          => 700,
							'post_type'   => 'centro_turno',
							'post_status' => 'publish',
							'post_title'  => 'Turno 700',
							'post_date'   => '2026-11-05 17:00:00',
						),
					),
					'post_meta' => array( 700 => $meta ),
				),
				'caps'   => array(
					'edit_post'                         => true,
					'convoca_shifts_manage_turnos'      => true,
				),
				'post'   => array_merge(
					array(
						'_convoca_shifts_nonce'        => 'bueno',
						'post_id'                      => 700,
						'convoca_shifts_fecha'         => '2026-11-05',
						'convoca_shifts_hora_ini'      => '17:00',
						'convoca_shifts_hora_fin'      => '21:00',
						'convoca_shifts_estado'        => 'abierto_disponible',
						'convoca_shifts_estado_real'   => 'pendiente',
						'convoca_shifts_id_responsable' => '0',
					),
					$cambios
				),
			)
		);
	}
}
