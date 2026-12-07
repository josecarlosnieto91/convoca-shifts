<?php
/**
 * Los tres últimos Bajos de shifts: #81, #86 y #88.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Caché de la detección, semana tipo y volcado.
 */
final class UltimaTandaTest extends TestCase {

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
	 * #81: la detección se guarda y no se repite en cada página.
	 */
	public function test_la_deteccion_de_assets_se_cachea(): void {
		$fuente = $this->fuente( 'includes/blocks.php' );

		$this->assertStringContainsString( "'convoca_shifts_assets_' .", $fuente );
		$this->assertStringContainsString( "wp_cache_get( \$clave, 'convoca_shifts' )", $fuente );
		$this->assertStringContainsString( "wp_cache_set( \$clave, \$resultado ? 1 : 0, 'convoca_shifts' )", $fuente );
	}

	/**
	 * #81: y la opción de cada widget se lee una vez por base.
	 */
	public function test_la_opcion_de_widget_no_se_lee_por_widget(): void {
		$fuente = $this->fuente( 'includes/blocks.php' );

		$this->assertStringContainsString( "'convoca_shifts_widget_' . \$base", $fuente );
		$this->assertSame(
			1,
			substr_count( $fuente, "get_option( 'widget_' . \$base )" ),
			'la opción se lee en un solo sitio, dentro del «si no está en caché»'
		);
	}

	/**
	 * #86: la fecha se valida antes de abrir la transacción.
	 */
	public function test_la_fecha_se_valida_antes_de_la_transaccion(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		// Se ancla en la **definición** (con salto de línea), no en la llamada de la línea 1027.
		$pos_crear = strpos( $fuente, "\nfunction convoca_shifts_crear_semana_tipo" );
		$this->assertNotFalse( $pos_crear );

		$cuerpo = substr( $fuente, $pos_crear );

		$pos_validacion    = strpos( $cuerpo, 'createFromFormat' );
		// La **llamada**, no la mención del comentario que explica el arreglo.
		$pos_transaccion   = strpos( $cuerpo, "\$wpdb->query( 'START TRANSACTION' )" );

		$this->assertNotFalse( $pos_validacion );
		$this->assertNotFalse( $pos_transaccion );
		$this->assertLessThan( $pos_transaccion, $pos_validacion, 'se valida antes de abrir la transacción' );
	}

	/**
	 * #86: la zona es la del sitio, no la de PHP.
	 */
	public function test_la_semana_usa_la_zona_del_sitio(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( '$zona = wp_timezone();', $fuente );
		$this->assertStringContainsString( 'DateTimeImmutable::createFromFormat', $fuente );
	}

	/**
	 * #86: los días fuera de la semana no se generan.
	 */
	public function test_los_offsets_fuera_de_rango_se_ignoran(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( '$offset < 0 || $offset > 6', $fuente );
	}

	/**
	 * #88: las fechas existentes se leen una vez, no una por fila.
	 */
	public function test_las_fechas_existentes_se_leen_una_vez(): void {
		$fuente = $this->fuente( 'includes/importador.php' );

		$this->assertStringContainsString( 'private static ?array $fechas_existentes = null;', $fuente );
		$this->assertStringContainsString( 'if ( null === self::$fechas_existentes ) {', $fuente );
		$this->assertStringNotContainsString( "'compare' => 'LIKE'", $fuente, 'sin LIKE por fila' );
	}

	/**
	 * #88: una persona que no se encuentra deja la fila sin importar.
	 */
	public function test_sin_persona_no_se_importa_la_fila(): void {
		$fuente = $this->fuente( 'includes/importador.php' );

		$this->assertStringContainsString( '$persona_sin_encontrar = true;', $fuente );
		$this->assertStringContainsString( 'if ( $persona_sin_encontrar ) {', $fuente );
	}
}
