<?php
/**
 * Las herramientas de privacidad de WordPress también exportan y borran las faltas (issue #97).
 *
 * `_convoca_no_shows` es un dato personal que escribe el plugin (mapa turno → fecha). Hasta ahora ni
 * salía en la exportación ni se borraba en la solicitud de supresión.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class PrivacidadFaltasTest extends TestCase {

	/** @var array<string, mixed> */
	private array $previo = array();

	protected function setUp(): void {
		$this->previo = array(
			'stores' => $GLOBALS['_wp_stores'] ?? array(),
			'db'     => $GLOBALS['_sh_db'] ?? array(),
		);
		$GLOBALS['_wp_stores'] = array();
		$GLOBALS['_sh_db']     = array();
		require_once dirname( __DIR__, 2 ) . '/includes/privacidad-registro.php';
	}

	protected function tearDown(): void {
		$GLOBALS['_wp_stores'] = $this->previo['stores'];
		$GLOBALS['_sh_db']     = $this->previo['db'];
	}

	private function usuario_con_falta(): int {
		$u              = new \WP_User( 77 );
		$u->user_email  = 'voluntaria@example.test';
		$u->display_name = 'Voluntaria';
		$GLOBALS['_wp_stores']['usuarios'][77] = $u;
		$GLOBALS['_wp_stores']['user_meta'][77]['_convoca_no_shows'] = array(
			51 => '2026-11-05',
			52 => '2026-12-01',
		);
		return 77;
	}

	public function test_la_exportacion_incluye_las_faltas_aunque_no_exista_la_tabla(): void {
		$this->usuario_con_falta();

		$r = \Convoca\Shifts\convoca_shifts_exportar_registro( 'voluntaria@example.test' );

		$this->assertTrue( $r['done'] );
		$texto = wp_json_encode( $r['data'] );
		$this->assertStringContainsString( '2026-11-05', $texto, 'la primera falta sale en el informe' );
		$this->assertStringContainsString( '2026-12-01', $texto, 'y la segunda' );
		$this->assertStringContainsString( 'falta-51', $texto, 'cada falta tiene su item_id' );
	}

	public function test_la_exportacion_conserva_el_registro_de_actividad(): void {
		$this->usuario_con_falta();
		$GLOBALS['_sh_db']['tablas_existentes'] = array( 'wp_convoca_shifts_activity_log' );
		$GLOBALS['_sh_db']['get_results']        = array(
			(object) array(
				'user_id'    => 77,
				'turno_id'   => 51,
				'action'     => 'turno_cubierto',
				'data'       => '{}',
				'created_at' => '2026-11-01 10:00:00',
			),
		);

		$r = \Convoca\Shifts\convoca_shifts_exportar_registro( 'voluntaria@example.test' );

		$ids = array_column( $r['data'], 'item_id' );
		$this->assertContains( 'turno-51-' . md5( '2026-11-01 10:00:00' ), $ids, 'el registro de actividad sigue saliendo' );
		$this->assertContains( 'falta-51-2026-11-05', $ids, 'y las faltas también' );
	}

	public function test_el_borrado_elimina_las_faltas(): void {
		$uid = $this->usuario_con_falta();
		// Sin tabla de actividad: el borrado no puede cortarse antes de quitar las faltas.
		$GLOBALS['_sh_db']['tabla'] = '';

		$r = \Convoca\Shifts\convoca_shifts_borrar_registro( 'voluntaria@example.test' );

		$this->assertArrayNotHasKey( '_convoca_no_shows', $GLOBALS['_wp_stores']['user_meta'][ $uid ] ?? array(), 'las faltas se borran' );
		$this->assertTrue( $r['items_removed'], 'y se informa de que se borró algo' );
	}
}
