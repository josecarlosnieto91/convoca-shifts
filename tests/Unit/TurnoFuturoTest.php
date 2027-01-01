<?php
/**
 * #122: `wp_update_post()`/`wp_insert_post()` devuelven el turno futuro a `post_status=future`
 * (WP 7.1.5) en apuntarse, apuntarse-proximo, liberar y guardar el editor.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use Convoca\Shifts\Tests\Support\EditorSaveRunner;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/rest-api.php';
require_once dirname( __DIR__ ) . '/Support/EditorSaveRunner.php';

/**
 * El turno futuro sigue publicado tras cada escritura.
 */
final class TurnoFuturoTest extends TestCase {

	protected function setUp(): void {
		$this->limpiar();
		foreach ( array( 'horario', 'class-personas-asignables', 'cpt-turno' ) as $fichero ) {
			require_once dirname( __DIR__, 2 ) . '/includes/' . $fichero . '.php';
		}
	}

	protected function tearDown(): void {
		$this->limpiar();
	}

	private function limpiar(): void {
		foreach ( array( '_wp_stores', '_test_caps', '_sh_db', '_sh_rate_limit', '_sh_registro', '_sh_publicados', '_sh_wp_futura', '_sh_nonce_ok' ) as $clave ) {
			unset( $GLOBALS[ $clave ] );
		}
		$GLOBALS['_wp_stores'] = array();
		$GLOBALS['_test_caps'] = array();
		$_POST                 = array();
	}

	/**
	 * El helper devuelve a `publish` lo que WP dejó en `future`.
	 */
	public function test_el_helper_republica_lo_que_quedo_en_future(): void {
		$GLOBALS['_wp_stores']['posts'][7] = (object) array(
			'ID'          => 7,
			'post_type'   => 'centro_turno',
			'post_status' => 'future',
		);

		\Convoca\Shifts\convoca_shifts_mantener_publicado( 7 );

		$this->assertSame( 'publish', get_post_status( 7 ) );
		$this->assertContains( 7, $GLOBALS['_sh_publicados'] ?? array() );

		// Si ya está publicado no se republica.
		$GLOBALS['_sh_publicados'] = array();
		\Convoca\Shifts\convoca_shifts_mantener_publicado( 7 );
		$this->assertSame( array(), $GLOBALS['_sh_publicados'] );
	}

	/**
	 * Apuntarse a un turno futuro no lo hace desaparecer de la vista.
	 */
	public function test_apuntarse_no_deja_el_turno_en_future(): void {
		$this->turno( 7, 'abierto_disponible', 0 );
		$GLOBALS['_sh_db']['get_var_cola']      = array( '0', null );
		$GLOBALS['_wp_stores']['usuarios'][1]   = (object) array( 'ID' => 1, 'display_name' => 'Ada', 'first_name' => 'Ada' );
		$GLOBALS['_wp_stores']['options']['admin_email'] = 'centro@example.test';
		$GLOBALS['_sh_wp_futura']               = true;

		$r = \Convoca\Shifts\convoca_shifts_rest_apuntarse_turno( new \WP_REST_Request( array( 'id' => 7 ) ) );

		$this->assertTrue( $r->get_data()['success'], 'se ha apuntado' );
		$this->assertSame( 'publish', get_post_status( 7 ), 'el turno sigue publicado tras apuntarse' );
		$this->assertContains( 7, $GLOBALS['_sh_publicados'] ?? array() );
	}

	/**
	 * «Me apunto al siguiente» tampoco deja el turno en `future`.
	 */
	public function test_apuntarse_proximo_no_deja_el_turno_en_future(): void {
		$this->turno( 7, 'abierto_disponible', 0 );
		$GLOBALS['_sh_db']['get_var_cola']    = array( '7', null );
		$GLOBALS['_wp_stores']['usuarios'][1] = (object) array( 'ID' => 1, 'display_name' => 'Ada', 'first_name' => 'Ada' );
		$GLOBALS['_sh_wp_futura']             = true;

		$r = \Convoca\Shifts\convoca_shifts_rest_apuntarse_proximo( new \WP_REST_Request() );

		$this->assertTrue( $r->get_data()['success'], 'se ha apuntado al siguiente' );
		$this->assertSame( 'publish', get_post_status( 7 ), 'el turno sigue publicado tras apuntarse-proximo' );
		$this->assertContains( 7, $GLOBALS['_sh_publicados'] ?? array() );
	}

	/**
	 * Liberar un turno futuro tampoco lo manda a `future`.
	 */
	public function test_liberar_no_deja_el_turno_en_future(): void {
		$this->turno( 7, 'abierto_disponible', 1 );
		$GLOBALS['_sh_db']['get_var_cola'] = array( '1' );
		$GLOBALS['_sh_wp_futura']          = true;

		$r = \Convoca\Shifts\convoca_shifts_rest_desapuntarse_turno( new \WP_REST_Request( array( 'id' => 7 ) ) );

		$this->assertTrue( $r->get_data()['success'], 'se ha liberado' );
		$this->assertSame( 'publish', get_post_status( 7 ), 'el turno sigue publicado tras liberar' );
		$this->assertContains( 7, $GLOBALS['_sh_publicados'] ?? array() );
	}

	/**
	 * Guardar en el editor un turno futuro (edición) lo deja publicado.
	 */
	public function test_guardar_edicion_no_deja_el_turno_en_future(): void {
		$fecha = gmdate( 'Y-m-d', time() + ( 30 * 86400 ) );
		$resultado = EditorSaveRunner::run(
			array(
				'wp_futura' => true,
				'stores'    => array(
					'posts'     => array(
						700 => (object) array(
							'ID'          => 700,
							'post_type'   => 'centro_turno',
							'post_status' => 'publish',
							'post_title'  => 'Turno 700',
							'post_date'   => $fecha . ' 17:00:00',
						),
					),
					'post_meta' => array(
						700 => array(
							'_estado'         => 'abierto_disponible',
							'_estado_real'    => 'pendiente',
							'_hora_fin'       => '21:00',
							'_fecha_inicio'   => $fecha . ' 17:00:00',
							'_id_responsable' => 0,
						),
					),
				),
				'caps'      => array(
					'edit_post'                    => true,
					'convoca_shifts_manage_turnos' => true,
				),
				'post'      => array(
					'_convoca_shifts_nonce'        => 'bueno',
					'post_id'                      => 700,
					'convoca_shifts_fecha'         => $fecha,
					'convoca_shifts_hora_ini'      => '17:00',
					'convoca_shifts_hora_fin'      => '21:00',
					'convoca_shifts_estado'        => 'abierto_disponible',
					'convoca_shifts_estado_real'   => 'pendiente',
					'convoca_shifts_id_responsable' => '0',
				),
			)
		);

		$this->assertNull( $resultado['error'], 'el guardado no debe cortarse: ' . (string) $resultado['error'] );
		$this->assertSame( 'publish', $resultado['posts'][700]['post_status'], 'el turno editado sigue publicado' );
	}

	/**
	 * Crear desde el editor un turno futuro también lo deja publicado.
	 */
	public function test_crear_en_el_editor_no_deja_el_turno_en_future(): void {
		$fecha = gmdate( 'Y-m-d', time() + ( 30 * 86400 ) );
		$resultado = EditorSaveRunner::run(
			array(
				'wp_futura' => true,
				'post'      => array(
					'_convoca_shifts_nonce'        => 'bueno',
					'post_id'                      => 0,
					'convoca_shifts_fecha'         => $fecha,
					'convoca_shifts_hora_ini'      => '17:00',
					'convoca_shifts_hora_fin'      => '21:00',
					'convoca_shifts_estado'        => 'abierto_disponible',
					'convoca_shifts_estado_real'   => 'pendiente',
					'convoca_shifts_id_responsable' => '0',
				),
			)
		);

		$this->assertNull( $resultado['error'], 'el guardado no debe cortarse: ' . (string) $resultado['error'] );
		$turno_id = 0;
		foreach ( $resultado['posts'] as $id => $post ) {
			if ( isset( $post['post_type'] ) && 'centro_turno' === $post['post_type'] ) {
				$turno_id = (int) $id;
				break;
			}
		}
		$this->assertGreaterThan( 0, $turno_id, 'se ha creado el turno' );
		$this->assertSame( 'publish', $resultado['posts'][ $turno_id ]['post_status'], 'el turno creado sigue publicado' );
	}

	/**
	 * Deja un turno futuro en el arnés.
	 *
	 * @param int    $id          Turno.
	 * @param string $estado      Estado.
	 * @param int    $responsable Responsable.
	 */
	private function turno( int $id, string $estado, int $responsable ): void {
		$fecha = gmdate( 'Y-m-d H:i:s', time() + ( 7 * 86400 ) );
		$GLOBALS['_wp_stores']['posts'][ $id ] = (object) array(
			'ID'          => $id,
			'post_type'   => 'centro_turno',
			'post_status' => 'publish',
			'post_title'  => 'Turno ' . $id,
			'post_date'   => $fecha,
		);
		$GLOBALS['_wp_stores']['post_meta'][ $id ] = array(
			'_estado'         => $estado,
			'_id_responsable' => $responsable,
			'_hora_fin'       => '13:00',
			'_fecha_inicio'   => $fecha,
		);
	}
}
