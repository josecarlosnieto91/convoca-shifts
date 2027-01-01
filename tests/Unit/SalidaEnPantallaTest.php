<?php
/**
 * Lo que se pinta: texto escapado y salida propia sin kses.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #80 y #87.
 */
final class SalidaEnPantallaTest extends TestCase {

	/**
	 * Fuente de un fichero del plugin.
	 *
	 * @param string $relativo Ruta relativa.
	 * @return string
	 */
	private function fuente( string $relativo ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- leer un fichero del propio plugin en una prueba.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $relativo );
	}

	/**
	 * #87: el «próximo libre» se pinta con `.text()`, no con `.html()`.
	 */
	public function test_el_proximo_libre_se_pinta_como_texto(): void {
		$fuente = $this->fuente( 'assets/js/calendario.js' );

		$this->assertStringContainsString( ".text(response.texto", $fuente );
		$this->assertStringContainsString( "'.convoca-shifts-proximo-libre'", $fuente );
		$this->assertStringNotContainsString( ".convoca-shifts-proximo-libre').html(", $fuente );
	}

	/**
	 * #87: y el servidor no devuelve el meta crudo cuando la fecha no se puede leer.
	 */
	public function test_una_fecha_ilegible_no_devuelve_el_meta(): void {
		$fuente = $this->fuente( 'includes/rest-api.php' );

		$this->assertStringNotContainsString( "\$fecha = \$fecha_inicio;", $fuente, 'el meta crudo no se devuelve' );
		$this->assertStringContainsString( "\$fecha = '';", $fuente );
	}

	/**
	 * #80: el widget no pasa su propia salida por kses.
	 */
	public function test_el_widget_no_kses_su_propia_salida(): void {
		$fuente = $this->fuente( 'includes/widgets.php' );

		$this->assertStringContainsString( 'echo convoca_shifts_calendario_centro();', $fuente );
		$this->assertStringNotContainsString( 'wp_kses_post( convoca_shifts_calendario_centro() )', $fuente );
		$this->assertStringNotContainsString( 'wp_kses_post( convoca_shifts_boton_apuntarse() )', $fuente );
	}

	/**
	 * Y los envoltorios del tema sí siguen pasando por kses: esos vienen de fuera.
	 */
	public function test_los_envoltorios_del_tema_siguen_con_kses(): void {
		$fuente = $this->fuente( 'includes/widgets.php' );

		$this->assertStringContainsString( "wp_kses_post( \$args['before_widget'] )", $fuente );
		$this->assertStringContainsString( "wp_kses_post( \$args['after_widget'] )", $fuente );
	}
}
