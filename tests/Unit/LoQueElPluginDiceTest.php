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
	 * H-144: la ficha de WordPress.org no promete certificados PDF ni llamadas de licencia.
	 */
	public function test_la_ficha_no_promete_lo_que_no_existe(): void {
		$principal = $this->fuente( 'convoca-shifts.php' );
		$readme    = $this->fuente( 'readme.txt' );

		$this->assertSame( 1, preg_match( '/^ \* Version:\s+(\S+)/m', $principal, $version ), 'cabecera con versión' );
		$this->assertSame( 1, preg_match( '/^ \* Tested up to:\s+(\S+)/m', $principal, $tested ), 'cabecera con Tested up to' );
		$this->assertSame( 1, preg_match( '/^ \* Requires PHP:\s+(\S+)/m', $principal, $php ), 'cabecera con Requires PHP' );

		$this->assertStringContainsString( 'Stable tag: ' . $version[1], $readme );
		$this->assertStringContainsString( 'Tested up to: ' . $tested[1], $readme, 'Tested up to unificado con la cabecera' );
		$this->assertStringContainsString( 'Requires PHP: ' . $php[1], $readme );

		$this->assertStringNotContainsStringIgnoringCase( 'dompdf', $readme );
		$this->assertStringNotContainsStringIgnoringCase( 'PDF certificates', $readme );
		$this->assertStringNotContainsStringIgnoringCase( 'validate PRO licenses', $readme );
	}

	/**
	 * H-144: README.md dice la versión y el PHP que el plugin declara de verdad.
	 */
	public function test_readme_md_usa_la_version_y_php_reales(): void {
		$principal = $this->fuente( 'convoca-shifts.php' );
		$readme_md = $this->fuente( 'README.md' );

		$this->assertSame( 1, preg_match( '/^ \* Version:\s+(\S+)/m', $principal, $version ) );
		$this->assertSame( 1, preg_match( '/^ \* Requires PHP:\s+(\S+)/m', $principal, $php ) );

		$this->assertMatchesRegularExpression( '/## Version\s+' . preg_quote( $version[1], '/' ) . '\b/', $readme_md, 'la versión de README.md es la de la cabecera' );
		$this->assertStringNotContainsString( 'PHP 8.1', $readme_md, 'PHP mínimo desactualizado' );
		$this->assertGreaterThanOrEqual( 2, substr_count( $readme_md, 'PHP ' . $php[1] ), 'requisitos y dependencias dicen el PHP real' );
	}

	/**
	 * H-144: Ajustes no anuncia funcionalidades PRO que el plugin no tiene.
	 */
	public function test_ajustes_no_anuncian_pro_inexistente(): void {
		$fuente = $this->fuente( 'includes/admin-settings.php' );

		$this->assertStringNotContainsString( 'Analytics Avanzados', $fuente );
		$this->assertStringNotContainsString( 'conv-pro-section', $fuente );
		$this->assertStringNotContainsString( 'Funcionalidades PRO', $fuente );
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
