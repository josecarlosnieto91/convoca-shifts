<?php
/**
 * Transacciones de una sola dueña y exportaciones con rastro.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #58 (transacción anidada) y #67 (exportación sin trazabilidad).
 */
final class TransaccionesYExportacionTest extends TestCase {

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
	 * #58: la sincronización de horas puede correr dentro de la transacción de otro.
	 */
	public function test_la_sincronizacion_cede_la_transaccion(): void {
		$fuente = $this->fuente( 'includes/Hour_Sync.php' );

		$this->assertStringContainsString( 'bool $en_transaccion = false', $fuente );

		// La transacción propia, solo si nadie la abrió antes.
		$this->assertStringContainsString( "if ( ! \$en_transaccion ) {\n\t\t\t\$wpdb->query( 'START TRANSACTION' );", $fuente );
		$this->assertStringContainsString( "if ( ! \$en_transaccion ) {\n\t\t\t\t\$wpdb->query( 'COMMIT' );", $fuente );
	}

	/**
	 * #58: y si falla dentro de la transacción ajena, **relanza** en vez de tragarse el error.
	 */
	public function test_los_fallos_no_se_tragan(): void {
		$fuente = $this->fuente( 'includes/Hour_Sync.php' );

		$this->assertStringContainsString( 'throw $e;', $fuente, 'el llamador tiene que poder deshacer' );
	}

	/**
	 * #58: quien marca la asistencia le pasa la transacción que ya tiene abierta.
	 */
	public function test_el_llamador_pasa_su_transaccion(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( 'sync_hours_to_volunteer_global( $post_id, $id_responsable, $status, true )', $fuente );
	}

	/**
	 * #58: y el cambio de asistencia agrupa sus dos operaciones en una transacción.
	 */
	public function test_el_cambio_de_asistencia_es_atomico(): void {
		$fuente = $this->fuente( 'includes/Hour_Sync.php' );

		$ini = strpos( $fuente, 'public static function cambiar_asistencia(' );
		$this->assertNotFalse( $ini );
		$cuerpo = substr( $fuente, $ini, 3000 );

		$this->assertStringContainsString( "START TRANSACTION", $cuerpo );
		$this->assertStringContainsString( "ROLLBACK", $cuerpo, 'si la segunda falla, la primera se deshace' );
		$this->assertStringContainsString( "'pendiente', true )", $cuerpo );
		$this->assertStringContainsString( "'realizado', true )", $cuerpo );
	}

	/**
	 * #67: la capacidad se comprueba antes que el nonce.
	 */
	public function test_la_capacidad_va_antes_del_nonce(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$ini = strpos( $fuente, 'function convoca_shifts_exportar_csv_turnos(' );
		$this->assertNotFalse( $ini );
		$cuerpo = substr( $fuente, $ini, 1200 );

		$pos_cap   = strpos( $cuerpo, "current_user_can( 'convoca_shifts_manage_turnos' )" );
		// El nonce de exportación puede llamarse con nombre de campo propio según el formulario (#114);
		// lo que importa es que la comprobación del nonce siga DESPUÉS de la capacidad.
		$pos_nonce = strpos( $cuerpo, 'check_admin_referer(' );

		$this->assertNotFalse( $pos_cap );
		$this->assertNotFalse( $pos_nonce );
		$this->assertStringContainsString( "convoca_shifts_exportar_csv_action", $cuerpo );
		$this->assertLessThan( $pos_nonce, $pos_cap );
	}

	/**
	 * #67: la exportación queda registrada.
	 */
	public function test_la_exportacion_deja_rastro(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( "'exportacion_csv'", $fuente );
	}

	/**
	 * #67: y va por lotes, con las metas primadas.
	 */
	public function test_la_exportacion_va_por_lotes(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$ini = strpos( $fuente, 'function convoca_shifts_exportar_csv_turnos(' );
		$cuerpo = substr( $fuente, $ini, 4000 );

		$this->assertStringNotContainsString( "'posts_per_page' => -1", $cuerpo, 'sin cargar todo el histórico' );
		$this->assertStringContainsString( "update_meta_cache( 'post', \$lote )", $cuerpo );
	}
}
