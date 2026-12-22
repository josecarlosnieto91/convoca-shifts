<?php
/**
 * Crear un turno ya realizado desde el editor propio tiene que acreditar las horas.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use Convoca\Shifts\Tests\Support\EditorSaveRunner;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/Support/EditorSaveRunner.php';

/**
 * H-139.
 */
final class TurnoEditorCreacionTest extends TestCase {

	/**
	 * H-139: crear con responsable y «Realizado» deja las horas en el libro.
	 */
	public function test_crear_un_turno_ya_realizado_acredita_las_horas(): void {
		$resultado = EditorSaveRunner::run(
			array(
				'stores'        => array(
					'usuarios' => array(
						7 => (object) array(
							'ID'           => 7,
							'display_name' => 'Ada Lovelace',
							'first_name'   => 'Ada',
							'user_email'   => 'ada@example.test',
						),
					),
				),
				'personas'      => array( array( 'id' => 7, 'nombre' => 'Ada Lovelace' ) ),
				'horas_puerta'  => true,
				'post'          => array(
					'_convoca_shifts_nonce'       => 'bueno',
					'post_id'                     => 0,
					'convoca_shifts_fecha'        => '2026-11-05',
					'convoca_shifts_hora_ini'     => '17:00',
					'convoca_shifts_hora_fin'     => '21:00',
					'convoca_shifts_estado'       => 'abierto_disponible',
					'convoca_shifts_estado_real'  => 'realizado',
					'convoca_shifts_id_responsable' => '7',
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
		$this->assertGreaterThan( 0, $turno_id, 'se ha creado el turno' );
		$this->assertSame( 'realizado', $resultado['post_meta'][ $turno_id ]['_estado_real'] ?? null );

		$this->assertCount( 1, $resultado['credit'], 'las horas se acreditan al crear' );
		$this->assertSame( 7, $resultado['credit'][0]['user_id'] );
		$this->assertSame( 4.0, (float) $resultado['credit'][0]['hours'] );
		$this->assertSame( 4.0, (float) ( $resultado['post_meta'][ $turno_id ]['_convoca_shifts_horas_contabilizadas'] ?? 0 ) );
	}
}
