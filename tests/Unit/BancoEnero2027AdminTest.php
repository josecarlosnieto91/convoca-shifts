<?php
/**
 * Correcciones de admin y shortcodes del banco de enero de 2027.
 *
 * - #108 (U6): crear con Turno Rápido deja ver el aviso en el listado propio.
 * - #109 (U7): el confirm del botón dice a qué turno te apuntas y el mensaje se anuncia (role=status).
 * - #115 (U14): encabezados en orden (h1 → h2) en editor y caja de suscripción.
 * - #117 (U16): Ajustes sin Markdown literal, sin puntos colgando, sin logo ajeno y con guía honesta.
 * - #118 (U17): el registro pinta la etiqueta de la acción y el vacío ocupa las 7 columnas.
 * - #119 (U18): Auditoría de Horas con cabecera de gestión y explicación del botón.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class BancoEnero2027AdminTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'options'    => array(),
			'post_meta'  => array(),
			'transients' => array(),
			'user_meta'  => array(),
			'posts'      => array(),
			'usuarios'   => array(),
		);
		$GLOBALS['_test_caps']  = array();
		$GLOBALS['_sh_db']      = array();
		$_GET                   = array();
		$_POST                  = array();
		foreach ( array( 'horario', 'class-personas-asignables', 'cpt-turno', 'admin-turno-rapido', 'class-admin-turnos-list', 'class-admin-turnos-list-page', 'shortcodes', 'ical', 'admin-settings', 'admin-estadisticas', 'Admin_Auditoria_Horas' ) as $f ) {
			require_once dirname( __DIR__, 2 ) . '/includes/' . $f . '.php';
		}
		\Convoca\Shifts\Personas_Asignables::limpiar_cache();
	}

	protected function tearDown(): void {
		$_GET  = array();
		$_POST = array();
	}

	// ── #108 ────────────────────────────────────────────────────────────────

	public function test_la_redireccion_del_listado_conserva_el_aviso(): void {
		$raiz   = dirname( __DIR__, 2 );
		$script = 'function wp_safe_redirect( $u ) { echo "REDIR:" . $u; return true; }'
			. ' require ' . var_export( $raiz . '/tests/bootstrap.php', true ) . ';'
			. ' require_once ' . var_export( $raiz . '/includes/class-admin-turnos-list-page.php', true ) . ';'
			. ' $GLOBALS["typenow"] = "centro_turno"; $_GET["convoca_shifts_msg"] = "created";'
			. ' ( new Convoca\Shifts\Admin_Turnos_List_Page() )->redirect_native_list();';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- subproceso aislado: redirect_native_list termina con exit.
		$salida = (string) shell_exec( 'php -r ' . escapeshellarg( $script ) . ' 2>&1' );

		$this->assertStringContainsString( 'page=convoca-shifts-turnos-list', $salida );
		$this->assertStringContainsString( 'convoca_shifts_msg=created', $salida, 'el aviso tiene que llegar al listado propio' );
	}

	public function test_el_aviso_se_ve_en_el_listado_propio(): void {
		$GLOBALS['_sh_pantalla']    = (object) array( 'id' => 'centro_turno_page_convoca-shifts-turnos-list' );
		$_GET['convoca_shifts_msg'] = 'created';

		ob_start();
		\Convoca\Shifts\convoca_shifts_turno_rapido_notices();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Turno creado correctamente', $html );
	}

	// ── #109 ────────────────────────────────────────────────────────────────

	public function test_el_mensaje_del_boton_se_anuncia_y_el_confirm_dice_el_turno(): void {
		$whitelist               = array( 'gestionar_mis_turnos' => true );
		$GLOBALS['_test_caps']   = $whitelist;
		$GLOBALS['_sh_logged']   = true;
		$html                    = \Convoca\Shifts\convoca_shifts_boton_apuntarse();

		$this->assertStringContainsString( 'id="convoca-shifts-proximo-msg"', $html );
		$this->assertMatchesRegularExpression( '/id="convoca-shifts-proximo-msg"[^>]*role="status"/', $html, 'el mensaje de resultado se anuncia' );
		$this->assertStringContainsString( '/proximo-libre', $html, 'se pide el próximo turno para decir cuál es' );
		$this->assertStringContainsString( 'info.texto', $html, 'el confirm incluye la fecha y hora que devuelve el servidor' );
	}

	// ── #115 ────────────────────────────────────────────────────────────────

	public function test_el_editor_usa_h2_en_sus_secciones(): void {
		$GLOBALS['_wp_stores']['posts'][12] = (object) array(
			'ID' => 12, 'post_type' => 'centro_turno', 'post_status' => 'publish', 'post_date' => '2026-10-26 10:00:00',
		);
		$GLOBALS['_wp_stores']['post_meta'][12] = array( '_fecha_inicio' => '2026-10-26 10:00:00', '_estado' => 'abierto_disponible' );
		$_GET['id'] = 12;

		ob_start();
		( new \Convoca\Shifts\Convoca_Shifts_Admin_Turno_Editor() )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<h2', $html );
		$this->assertStringNotContainsString( '<h3', $html, 'las secciones no pueden saltar de h1 a h3' );
	}

	public function test_la_caja_de_suscripcion_usa_h2(): void {
		$GLOBALS['_sh_logged'] = true;
		$GLOBALS['_wp_stores']['user_meta'][1]['_convoca_shifts_ics_secreto'] = 'secreto-de-prueba-1234567890abcdef';

		$html = \Convoca\Shifts\convoca_shifts_caja_suscripcion();

		$this->assertStringContainsString( '<h2>', $html );
		$this->assertStringNotContainsString( '<h3>', $html );
	}

	// ── #117 ────────────────────────────────────────────────────────────────

	public function test_ajustes_sin_markdown_ni_puntos_colgando_ni_logo_ajeno(): void {
		$GLOBALS['_test_caps'] = array( 'manage_options' => true );
		$_GET['tab']           = 'general';

		ob_start();
		\Convoca\Shifts\convoca_shifts_settings_page();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '**', $html, 'sin asteriscos de Markdown literales' );
		$this->assertStringNotContainsString( '>.</label>', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="convoca_shifts_(calendar|access)_page_url"[^>]*>\./', $html, 'sin punto colgando tras los campos de URL' );
		$this->assertStringNotContainsString( 'logo.png', $html, 'el logo de otro producto no es de este plugin' );
		$this->assertStringNotContainsString( 'centro-social/suscripcion', $html, 'ese bloque no existe' );
	}

	// ── #118 ────────────────────────────────────────────────────────────────

	public function test_estadisticas_pinta_la_etiqueta_de_la_accion_y_colspan_siete(): void {
		$GLOBALS['__shifts_filtros']           = array();
		$GLOBALS['_wp_stores']['usuarios'][9]  = (object) array(
			'ID' => 9, 'display_name' => 'Ada Lovelace', 'user_email' => 'ada@example.test', 'user_login' => 'ada',
		);
		$GLOBALS['_wp_stores']['posts'][55]    = (object) array( 'ID' => 55, 'post_title' => 'Turno de mañana' );
		$GLOBALS['_sh_db']['tablas_existentes'] = array( 'wp_convoca_shifts_activity_log' );
		$GLOBALS['_sh_db']['por_sql']            = array(
			'ORDER BY created_at DESC' => array(
				(object) array(
					'user_id' => 9, 'action' => 'exportacion_csv', 'turno_id' => 55, 'data' => '', 'created_at' => '2026-10-20 09:30:00',
				),
			),
		);

		ob_start();
		\Convoca\Shifts\convoca_shifts_estadisticas_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Exportación CSV', $html, 'la acción se pinta con su etiqueta' );
		$this->assertStringNotContainsString( '>exportacion_csv<', $html, 'no el código interno' );
		$this->assertStringContainsString( 'colspan="7"', $html, 'el vacío de voluntarios ocupa las 7 columnas' );
	}

	// ── #119 ────────────────────────────────────────────────────────────────

	public function test_auditoria_de_horas_con_cabecera_de_gestion_y_explicacion(): void {
		$GLOBALS['_wp_stores']['usuarios'][9] = (object) array(
			'ID' => 9, 'display_name' => 'Ada Lovelace', 'user_email' => 'ada@example.test', 'user_login' => 'ada',
		);
		$GLOBALS['__shifts_filtros'][ \Convoca\Shifts\Personas_Asignables::FILTRO ] = static function () {
			return array( array( 'id' => 9, 'nombre' => 'Ada Lovelace' ) );
		};
		\Convoca\Shifts\Personas_Asignables::limpiar_cache();

		ob_start();
		\Convoca\Shifts\Admin_Auditoria_Horas::render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Horas acreditadas', $html );
		$this->assertStringNotContainsString( 'Horas Totales (meta)', $html, 'no es jerga para la gestora' );
		$this->assertMatchesRegularExpression( '/Recalcular[^\n]*escanear|vuelve a sumar|recalcula/i', $html, 'se explica qué hace' );
	}
}
