<?php
/**
 * La tanda final de la auditoría de shifts.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #74, #75, #76, #77, #78, #83 y #89.
 */
final class UltimosCierresTest extends TestCase {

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
	 * #74: se fue el bloqueo que comparaba una hora con fechas.
	 */
	public function test_el_bloqueo_que_no_servia_ya_no_esta(): void {
		$fuente = $this->fuente( 'includes/rest-api.php' );

		// La firma de la consulta mala: `_hora_fin` como límite superior contra `_fecha_inicio`.
		$this->assertStringNotContainsString( "AND pm2.meta_value > %s", $fuente );
		$this->assertStringContainsString( 'convoca_shifts_check_user_overlap( $user_id, $fecha_inicio_turno, $hora_fin, $post_id, true )', $fuente, 'el solape real sigue comprobándose' );
	}

	/**
	 * #75: la relectura invalida la caché antes de leer.
	 */
	public function test_la_relectura_no_usa_cache_vieja(): void {
		$fuente = $this->fuente( 'includes/rest-api.php' );

		$this->assertStringContainsString( "wp_cache_delete( \$turno_id, 'post_meta' )", $fuente );
	}

	/**
	 * #75: una meta vacía es «sin asignar», no «ocupado».
	 */
	public function test_una_meta_vacia_no_bloquea(): void {
		$fuente = $this->fuente( 'includes/rest-api.php' );

		$this->assertStringContainsString( "\$responsable_actual = (string) get_post_meta( \$turno_id, '_id_responsable', true )", $fuente );
		$this->assertStringContainsString( "'' !== \$responsable_actual && (int) \$responsable_actual > 0", $fuente );
	}

	/**
	 * #76: los cuatro envíos de correo miran el retorno.
	 */
	public function test_los_envios_de_correo_miran_el_retorno(): void {
		$ficheros = array(
			'includes/cron.php'             => 1,
			'includes/No_Show_Manager.php'  => 2,
			'includes/rest-api.php'         => 1,
		);

		foreach ( $ficheros as $fichero => $cuantos ) {
			$fuente = $this->fuente( $fichero );
			$this->assertSame(
				$cuantos,
				substr_count( $fuente, '$enviado = \\Convoca\\Core\\Mailer::send(' ),
				"{$fichero}: {$cuantos} envío(s) con retorno"
			);
		}
	}

	/**
	 * #76: y el recordatorio solo se marca si salió.
	 */
	public function test_el_recordatorio_no_se_marca_si_falla(): void {
		$fuente = $this->fuente( 'includes/cron.php' );

		$pos_if  = strpos( $fuente, 'if ( false === $enviado )' );
		$pos_set = strpos( $fuente, "update_post_meta( \$post_id, '_convoca_shifts_reminder_sent', 1 )" );

		$this->assertNotFalse( $pos_if );
		$this->assertNotFalse( $pos_set );
		$this->assertLessThan( $pos_set, $pos_if, 'el if va antes de marcar' );
	}

	/**
	 * #77: Core se comprueba antes de cargar nada.
	 */
	public function test_core_se_comprueba_antes_de_los_includes(): void {
		$fuente = $this->fuente( 'convoca-shifts.php' );

		$pos_core    = strpos( $fuente, 'Convoca Core, antes que nada' );
		$pos_include = strpos( $fuente, "require_once CONVOCA_SHIFTS_DIR . 'includes/ical.php'" );
		$pos_init    = strpos( $fuente, 'Ical::init();' );

		$this->assertNotFalse( $pos_core, 'la comprobación de Core está' );
		$this->assertNotFalse( $pos_include );
		$this->assertLessThan( $pos_include, $pos_core );
		$this->assertLessThan( $pos_init, $pos_core, 'antes de cualquier init' );
	}

	/**
	 * #78: revocar no pisa el estado de un turno que ya ocurrió.
	 */
	public function test_revocar_no_pisa_un_turno_hecho(): void {
		$fuente = $this->fuente( 'includes/admin-approval.php' );

		$this->assertStringContainsString( "\$estado_real = (string) get_post_meta( \$turno->ID, '_estado_real', true )", $fuente );
		$this->assertStringContainsString( "'pendiente' !== \$estado_real", $fuente );
	}

	/**
	 * #78: ni libera turnos que solo lleva como monitor.
	 */
	public function test_revocar_respeta_al_responsable(): void {
		$fuente = $this->fuente( 'includes/admin-approval.php' );

		$this->assertStringContainsString( "\$es_monitor = (int) get_post_meta( \$turno->ID, '_monitor', true ) === \$user_id", $fuente );
		$this->assertStringContainsString( "\$es_responsable = (int) get_post_meta( \$turno->ID, '_id_responsable', true ) === \$user_id", $fuente );
	}

	/**
	 * #83: el aviso traduce un código y no refleja lo que venga en la URL.
	 */
	public function test_el_aviso_de_error_trae_codigos(): void {
		$fuente = $this->fuente( 'includes/admin-turno-rapido.php' );

		$this->assertStringContainsString( "sanitize_key( wp_unslash( \$_GET['convoca_shifts_err'] ) )", $fuente );
		$this->assertStringContainsString( '$mensajes[ $codigo ] ??', $fuente );
		$this->assertStringNotContainsString( "rawurlencode( __( 'Nonce inválido.'", $fuente, 'el texto no viaja en la URL' );
	}

	/**
	 * #89: la migración no deja dos filas con la misma clave.
	 */
	public function test_la_migracion_no_duplica_claves(): void {
		$fuente = $this->fuente( 'includes/Convoca_Shifts_Upgrade_Manager.php' );

		$this->assertStringContainsString( 'DELETE viejo FROM', $fuente );
		$this->assertStringContainsString( "nuevo.meta_key = '_convoca_member_id'", $fuente );
	}
}
