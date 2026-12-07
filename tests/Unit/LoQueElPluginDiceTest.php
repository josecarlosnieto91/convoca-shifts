<?php
/**
 * Guía, avisos y promesas: lo que el plugin dice de sí mismo.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #79, #84 y #85.
 */
final class LoQueElPluginDiceTest extends TestCase {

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
	 * #79: la guía de Ajustes documenta los shortcodes que existen.
	 */
	public function test_la_guia_documenta_los_shortcodes_reales(): void {
		$guia    = $this->fuente( 'includes/admin-settings.php' );
		$reales  = $this->fuente( 'includes/shortcodes.php' );

		foreach ( array( 'convoca_calendario', 'convoca_resumen_turnos', 'convoca_boton_apuntarse', 'convoca_proximos_turnos', 'convoca_suscripcion_turnos' ) as $tag ) {
			$this->assertStringContainsString( "add_shortcode( '{$tag}'", $reales, "{$tag} existe" );
			$this->assertStringContainsString( "[{$tag}", $guia, "{$tag} está documentado" );
		}
	}

	/**
	 * #79: y ningún nombre inventado.
	 */
	public function test_no_quedan_shortcodes_inventados(): void {
		foreach ( array( 'includes/admin-settings.php', 'includes/class-admin-status.php' ) as $fichero ) {
			$fuente = $this->fuente( $fichero );

			foreach ( array( '[calendario_centro]', '[resumen_turnos]', '[boton_apuntarse]', "'calendario_centro'" ) as $inventado ) {
				$this->assertStringNotContainsString( $inventado, $fuente, "{$fichero}: {$inventado} no existe" );
			}
		}
	}

	/**
	 * #84: el panel no anuncia funcionalidad que el plugin no tiene.
	 */
	public function test_no_se_anuncia_lo_que_no_hay(): void {
		$fuente = $this->fuente( 'includes/admin-estadisticas.php' );

		$this->assertStringNotContainsString( 'Analytics Avanzados', $fuente );
		$this->assertStringNotContainsString( "has_pro( 'analytics' )", $fuente, 'nada de este repo depende de la licencia' );
	}

	/**
	 * #85: el aviso se puede cerrar — el enlace lleva nonce.
	 */
	public function test_el_aviso_de_rol_lleva_nonce(): void {
		$fuente = $this->fuente( 'convoca-shifts.php' );

		$this->assertStringContainsString( "'convoca_shifts_dismiss_role_notice'", $fuente );
		$this->assertStringContainsString( 'wp_nonce_url(', $fuente, 'el enlace lo necesita: el manejador lo exige' );
		$this->assertStringNotContainsString( 'href="?convoca_shifts_dismiss_role_notice=1"', $fuente );
	}

	/**
	 * #85: y las etiquetas no salen literales.
	 */
	public function test_el_aviso_no_pinta_etiquetas_literales(): void {
		$fuente = $this->fuente( 'convoca-shifts.php' );

		$this->assertStringNotContainsString(
			"esc_html_e( '<strong>Atención:</strong>",
			$fuente,
			'esc_html_e convierte el <strong> en texto'
		);
	}
}
