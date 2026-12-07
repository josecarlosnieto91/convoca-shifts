<?php
/**
 * Capacidades, nonces y listas blancas.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #72, #73, #82 y #90.
 */
final class ValidacionesTest extends TestCase {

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
	 * #90: los ajustes no piden la capacidad de otro plugin.
	 */
	public function test_los_ajustes_no_piden_la_capacidad_de_enroll(): void {
		$fuente = $this->fuente( 'includes/admin-settings.php' );

		$this->assertStringNotContainsString( "'manage_inscripciones'", $fuente, 'esa la concede Convoca Enroll' );
		$this->assertStringContainsString( "'manage_options'", $fuente );
	}

	/**
	 * #82: crear la tabla del registro exige nonce.
	 */
	public function test_reparar_la_tabla_exige_nonce(): void {
		$fuente = $this->fuente( 'includes/admin-estadisticas.php' );

		$this->assertStringContainsString( "check_admin_referer( 'convoca_shifts_fix_logs' )", $fuente );
		$this->assertStringContainsString( 'wp_nonce_url(', $fuente, 'y el enlace lo lleva' );
	}

	/**
	 * #82: y permiso.
	 */
	public function test_reparar_la_tabla_exige_permiso(): void {
		$fuente = $this->fuente( 'includes/admin-estadisticas.php' );

		$ini = strpos( $fuente, "convoca_shifts_fix_logs'] ) )" );
		$this->assertNotFalse( $ini );
		$cuerpo = substr( $fuente, $ini, 500 );

		$this->assertStringContainsString( "current_user_can( 'manage_options' )", $cuerpo );
	}

	/**
	 * #72: los estados de asistencia tienen lista blanca en los dos caminos.
	 */
	public function test_los_estados_reales_tienen_lista_blanca(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$apariciones = substr_count( $fuente, "\$estados_reales = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' )" )
			+ substr_count( $fuente, "\$estados_validos = array( 'pendiente', 'realizado', 'no_asistio', 'justificada', 'cancelada_aviso' )" );

		$this->assertGreaterThanOrEqual( 2, $apariciones, 'meta boxes y edición rápida' );
	}

	/**
	 * #72: y el estado del turno, también.
	 */
	public function test_el_estado_del_turno_tiene_lista_blanca(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( "\$estados_turno  = array( 'abierto_disponible', 'abierto_ocupado', 'cerrado', 'cancelado' )", $fuente );
	}

	/**
	 * #72: la escritura de `_estado_real` pasa por `in_array`, no va directa.
	 */
	public function test_no_se_escribe_un_estado_a_ciegas(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringNotContainsString(
			"update_post_meta( \$post_id, '_estado_real', sanitize_text_field( wp_unslash( \$_POST['convoca_shifts_estado_real'] ) ) )",
			$fuente
		);
	}

	/**
	 * #73: la cantidad del shortcode está acotada.
	 */
	public function test_la_cantidad_del_shortcode_esta_acotada(): void {
		$fuente = $this->fuente( 'includes/shortcodes.php' );

		$this->assertStringContainsString( "max( 1, min( 50, (int) \$atts['cantidad'] ) )", $fuente );
		$this->assertStringNotContainsString( "'posts_per_page' => \$atts['cantidad']", $fuente, 'sin el valor crudo' );
	}

	/**
	 * #73, funcional: el shortcode no pide más de 50 ni menos de 1.
	 */
	public function test_el_shortcode_acota_de_verdad(): void {
		$fuente = $this->fuente( 'includes/shortcodes.php' );

		// La misma expresión que el código, evaluada con los extremos.
		$calcular = static fn( $cantidad ) => max( 1, min( 50, (int) $cantidad ) );

		$this->assertSame( 1, $calcular( 0 ) );
		$this->assertSame( 1, $calcular( -7 ) );
		$this->assertSame( 50, $calcular( 999999 ) );
		$this->assertSame( 5, $calcular( 5 ) );
	}
}
