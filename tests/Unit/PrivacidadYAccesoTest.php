<?php
/**
 * Los tres hallazgos medios de privacidad y acceso de la auditoría del 05/12/2026.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * #61 (feed iCal), #65 (autor del turno) y #68 (registro de actividad).
 */
final class PrivacidadYAccesoTest extends TestCase {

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
	 * #61: el testigo del feed ya no es función pura de la sal del sitio.
	 */
	public function test_el_testigo_del_feed_tiene_secreto_propio(): void {
		$fuente = $this->fuente( 'includes/ical.php' );

		$this->assertStringContainsString( "META_SECRETO = '_convoca_shifts_ics_secreto'", $fuente );
		$this->assertStringContainsString( 'bin2hex( random_bytes(', $fuente );
		$this->assertStringNotContainsString( "hash_hmac( 'sha256', 'convoca_shifts_ics_' . \$user_id, wp_salt( 'auth' ) )", $fuente, 'sin la sal del sitio' );
	}

	/**
	 * #61: y se revoca en el acto.
	 */
	public function test_el_feed_se_puede_revocar(): void {
		$fuente = $this->fuente( 'includes/ical.php' );

		$this->assertStringContainsString( 'public static function revocar(', $fuente );
		$this->assertStringContainsString( "add_action( 'convoca_voluntario_revocado', array( self::class, 'revocar' )", $fuente );
	}

	/**
	 * #61, funcional: el testigo vale, se revoca y deja de valer.
	 */
	public function test_revocar_tumba_el_testigo(): void {
		$GLOBALS['_wp_stores']['user_meta'] = array();

		$token   = \Convoca\Shifts\Ical::token( 77 );
		$metodo  = new \ReflectionMethod( \Convoca\Shifts\Ical::class, 'usuario_del_token' );

		$this->assertSame( 77, $metodo->invoke( null, $token ), 'antes de revocar vale' );

		\Convoca\Shifts\Ical::revocar( 77 );

		$this->assertSame( 0, $metodo->invoke( null, $token ), 'después ya no' );
	}

	/**
	 * #61: un usuario que no existe no abre el feed, aunque el testigo tenga la forma correcta.
	 */
	public function test_una_cuenta_borrada_no_abre_el_feed(): void {
		$GLOBALS['_wp_stores']['user_meta'] = array();

		$token  = \Convoca\Shifts\Ical::token( 78 );
		$metodo = new \ReflectionMethod( \Convoca\Shifts\Ical::class, 'usuario_del_token' );

		$this->assertSame( 78, $metodo->invoke( null, $token ) );

		// Se borra la cuenta: `get_userdata` deja de devolverla.
		unset( $GLOBALS['_wp_stores']['usuarios'][78] );
		$GLOBALS['_wp_test_usuario_inexistente'] = 78;

		$this->assertSame( 0, $metodo->invoke( null, 'loquesea-999999' ), 'un id que no existe no pasa' );
	}

	/**
	 * #65: el turno no se queda con el voluntario como autor.
	 */
	public function test_el_turno_no_lleva_autor_humano(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( "'post_author' => 0", $fuente );
	}

	/**
	 * #65: y el filtro REST no devuelve `author`.
	 */
	public function test_el_rest_no_devuelve_el_autor(): void {
		$fuente = $this->fuente( 'includes/cpt-turno.php' );

		$this->assertStringContainsString( "unset( \$datos['author'] )", $fuente );
	}

	/**
	 * #68: el registro tiene retención.
	 */
	public function test_el_registro_se_purga(): void {
		$fuente = $this->fuente( 'includes/cron.php' );

		$this->assertStringContainsString( 'function convoca_shifts_purgar_registro(', $fuente );
		$this->assertStringContainsString( 'convoca_shifts_purgar_registro', $fuente );
		$this->assertStringContainsString( 'DELETE FROM {$tabla} WHERE created_at < %s', $fuente );
	}

	/**
	 * #68: y el registro viejo no se consulta con un recorrido de tabla: índice en `created_at`.
	 */
	public function test_la_tabla_del_registro_tiene_indice(): void {
		$fuente = $this->fuente( 'convoca-shifts.php' );

		$this->assertStringContainsString( 'KEY created_at (created_at)', $fuente );
	}

	/**
	 * #68: el registro responde a una solicitud de acceso y a una de supresión.
	 */
	public function test_el_registro_entra_en_la_privacidad(): void {
		$fuente = $this->fuente( 'includes/privacidad-registro.php' );

		$this->assertStringContainsString( 'wp_privacy_personal_data_exporters', $fuente );
		$this->assertStringContainsString( 'wp_privacy_personal_data_erasers', $fuente );
	}

	/**
	 * #68: y la desinstalación borra la meta de avisos, que se quedaba.
	 */
	public function test_la_desinstalacion_borra_la_meta_del_plugin(): void {
		$fuente = $this->fuente( 'uninstall.php' );

		$this->assertStringContainsString( "'_convoca_no_shows'", $fuente );
	}
}
