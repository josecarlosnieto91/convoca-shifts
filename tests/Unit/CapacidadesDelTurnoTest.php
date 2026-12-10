<?php
/**
 * Las capacidades por entrada del turno no pueden ser la capacidad global (shifts#91).
 *
 * Al mapear `edit_post`/`read_post`/`delete_post` a `convoca_shifts_manage_turnos`, WordPress mete
 * esa capacidad en `$post_type_meta_caps` y cualquier comprobación **sin id de entrada** —el menú, el
 * listado— devuelve `do_not_allow`: el administrador recibía 403 en Turnos.
 *
 * @package Convoca\Shifts
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Capacidades del CPT `centro_turno`.
 */
final class CapacidadesDelTurnoTest extends TestCase {

	/**
	 * Fuente del registro del CPT.
	 *
	 * @return string
	 */
	private function cpt(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/cpt-turno.php' );
	}

	/**
	 * Las tres primitivas por entrada van con nombre propio, no con la global.
	 */
	public function test_las_primitivas_por_entrada_son_propias(): void {
		$src = $this->cpt();

		foreach ( array( 'EDIT', 'READ', 'DELETE' ) as $primitiva ) {
			$this->assertStringContainsString(
				"CONVOCA_SHIFTS_CAP_{$primitiva}_TURNO",
				$src,
				"la primitiva {$primitiva} lleva su propia capacidad"
			);
		}
	}

	/**
	 * Y ninguna de las tres apunta directamente a la capacidad global.
	 */
	public function test_ninguna_primitiva_apunta_a_la_global(): void {
		$src = $this->cpt();

		foreach ( array( 'edit_post', 'read_post', 'delete_post' ) as $clave ) {
			$this->assertDoesNotMatchRegularExpression(
				"/'" . $clave . "'\\s*=>\\s*'convoca_shifts_manage_turnos'/",
				$src,
				"{$clave} mapeado a la global vuelve a romper el menú"
			);
		}
	}

	/**
	 * El puente existe y engancha `map_meta_cap`.
	 */
	public function test_el_puente_engancha_map_meta_cap(): void {
		$src = $this->cpt();

		$this->assertStringContainsString( "add_filter( 'map_meta_cap'", $src );
		$this->assertStringContainsString( 'function convoca_shifts_bridge_meta_caps(', $src );
		$this->assertStringContainsString( "return array( 'convoca_shifts_manage_turnos' );", $src );
	}
}
