<?php
/**
 * Horas locales leídas sin `strtotime()` + `wp_date()` (issue #93, F1).
 *
 * `_fecha_inicio` y `_hora_fin` se guardan en hora local del sitio. `strtotime()` las lee como UTC y
 * `wp_date()` las vuelve a pintar en la zona del sitio: con Europe/Madrid el turno se desplazaba 1-2 h
 * y podía cambiar de día. Se prueba con la zona del sitio fijada a Europe/Madrid.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class ZonaHorariaTurnosTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_test_tz']              = 'Europe/Madrid';
		$GLOBALS['_wp_stores']            = array();
		$GLOBALS['_test_caps']            = array();
		$_GET                             = array();
		foreach ( array( 'horario', 'class-personas-asignables', 'cpt-turno', 'class-admin-turno-editor', 'class-admin-turnos-list', 'class-admin-turnos-list-page', 'rest-api', 'admin-estadisticas', 'Admin_Auditoria_Horas' ) as $f ) {
			require_once dirname( __DIR__, 2 ) . '/includes/' . $f . '.php';
		}
		\Convoca\Shifts\Personas_Asignables::limpiar_cache();
		\Convoca\Shifts\convoca_shifts_reset_stats_precargadas();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_test_tz'] );
		$_GET = array();
	}

	private function turno( int $id, string $fecha = '2026-10-26 10:00:00', string $fin = '13:00' ): void {
		$GLOBALS['_wp_stores']['posts'][ $id ] = (object) array(
			'ID'          => $id,
			'post_type'   => 'centro_turno',
			'post_status' => 'publish',
			'post_title'  => 'Turno',
			'post_date'   => $fecha,
		);
		$GLOBALS['_wp_stores']['post_meta'][ $id ] = array(
			'_fecha_inicio' => $fecha,
			'_hora_fin'     => $fin,
			'_estado'       => 'abierto_disponible',
		);
	}

	public function test_el_editor_abre_con_la_hora_guardada(): void {
		$this->turno( 7 );
		$_GET['id'] = 7;

		ob_start();
		( new \Convoca\Shifts\Convoca_Shifts_Admin_Turno_Editor() )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="convoca_shifts_fecha" value="2026-10-26"', $html );
		$this->assertStringContainsString( 'name="convoca_shifts_hora_ini" value="10:00"', $html );
		$this->assertStringNotContainsString( 'value="11:00"', $html, 'no se desplaza una hora' );
	}

	public function test_el_editor_no_cambia_de_dia_cerca_de_medianoche(): void {
		$this->turno( 8, '2026-10-26 23:30:00' );
		$_GET['id'] = 8;

		ob_start();
		( new \Convoca\Shifts\Convoca_Shifts_Admin_Turno_Editor() )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="convoca_shifts_fecha" value="2026-10-26"', $html, 'no salta al 27' );
		$this->assertStringContainsString( 'name="convoca_shifts_hora_ini" value="23:30"', $html );
	}

	public function test_el_listado_muestra_la_hora_guardada(): void {
		$this->turno( 9 );
		$lista = new \Convoca\Shifts\Admin_Turnos_List();
		$item  = (object) array( 'ID' => 9 );

		$fecha = ( new \ReflectionMethod( $lista, 'column_fecha' ) )->invoke( $lista, $item );
		$hora  = ( new \ReflectionMethod( $lista, 'column_hora' ) )->invoke( $lista, $item );

		$this->assertSame( '26/10/2026', $fecha );
		$this->assertSame( '10:00 - 13:00', $hora );
	}

	public function test_el_mensaje_de_apuntarse_proximo_no_desplaza_la_hora(): void {
		$this->turno( 10, '2026-10-26 23:30:00' );
		$GLOBALS['_sh_db']['get_var_cola']    = array( '10', null );
		$GLOBALS['_wp_stores']['usuarios'][1] = (object) array(
			'ID'           => 1,
			'display_name' => 'Ada',
			'first_name'   => 'Ada',
		);

		$r = \Convoca\Shifts\convoca_shifts_rest_apuntarse_proximo( new \WP_REST_Request() );

		$this->assertStringContainsString( '26/10/2026', $r->get_data()['message'], 'no cambia de día' );
		$this->assertStringContainsString( '23:30', $r->get_data()['message'], 'ni de hora' );
	}

	public function test_las_estadisticas_pintan_la_hora_guardada(): void {
		$GLOBALS['__shifts_filtros'] = array();
		$GLOBALS['_wp_stores']['usuarios'][9] = (object) array(
			'ID'           => 9,
			'display_name' => 'Ada Lovelace',
			'user_email'   => 'ada@example.test',
			'user_login'   => 'ada',
		);
		$GLOBALS['_wp_stores']['posts'][55] = (object) array(
			'ID'         => 55,
			'post_title' => 'Turno de mañana',
		);
		$GLOBALS['_sh_db']['tablas_existentes'] = array( 'wp_convoca_shifts_activity_log' );
		$GLOBALS['_sh_db']['por_sql']            = array(
			'ORDER BY created_at DESC' => array(
				(object) array(
					'user_id'    => 9,
					'action'     => 'turno_cubierto',
					'turno_id'   => 55,
					'data'       => '',
					'created_at' => '2026-10-20 09:30:00',
				),
			),
		);

		ob_start();
		\Convoca\Shifts\convoca_shifts_estadisticas_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '20/10/2026 09:30', $html, 'la hora del registro es local, no se reconvierte' );
		$this->assertStringNotContainsString( '20/10/2026 11:30', $html );
	}

	public function test_el_ultimo_turno_de_estadisticas_no_desplaza_el_dia(): void {
		$GLOBALS['_sh_db']['por_sql'] = array(
			'horas_contabilizadas' => array(),
			'postmeta'             => array(
				(object) array(
					'user_id'           => 9,
					'total_turnos'      => 1,
					'realizados'        => 1,
					'no_asistio'        => 0,
					'ultimo_turno_date' => '2026-10-26 23:30:00',
				),
			),
		);

		$r = \Convoca\Shifts\convoca_shifts_preload_voluntario_stats();

		$this->assertSame( '26/10/2026', $r[9]['ultimo_turno'], 'la fecha de último turno es la guardada' );
	}
}
