<?php
/**
 * El estado heredado `cubierto` se trata igual en listado, filtro, calendario y editor (issue #104, U2).
 *
 * Hay sitios con turnos guardados con `_estado = cubierto` (valor que el plugin no produce). El listado
 * lo pintaba en crudo, el filtro no lo ofrecía, el calendario lo sacaba amarillo y el editor lo pisaba
 * al guardar perdiendo estado y persona.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class EstadoCubiertoLegacyTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array();
		$GLOBALS['_test_caps'] = array();
		require_once dirname( __DIR__, 2 ) . '/includes/cpt-turno.php';
		require_once dirname( __DIR__, 2 ) . '/includes/class-admin-turnos-list.php';
		require_once dirname( __DIR__, 2 ) . '/includes/class-admin-turno-editor.php';
		require_once dirname( __DIR__, 2 ) . '/includes/class-personas-asignables.php';
		\Convoca\Shifts\Personas_Asignables::limpiar_cache();
	}

	public function test_el_listado_pinta_cubierto_con_su_etiqueta_e_insignia(): void {
		$GLOBALS['_wp_stores']['post_meta'][5]['_estado'] = 'cubierto';
		$lista = new \Convoca\Shifts\Admin_Turnos_List();
		$item  = (object) array( 'ID' => 5 );

		$html = (string) ( new \ReflectionMethod( $lista, 'column_estado' ) )->invoke( $lista, $item );

		$this->assertStringContainsString( '🟢 Cubierto', $html );
		$this->assertStringContainsString( 'convoca-badge--success', $html );
		$this->assertStringNotContainsString( '>cubierto<', $html, 'no se pinta el valor en crudo' );
	}

	public function test_el_filtro_del_listado_ofrece_cubierto(): void {
		$lista = new \Convoca\Shifts\Admin_Turnos_List();

		ob_start();
		$lista->extra_tablenav( 'top' );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<option value="cubierto"', $html );
		$this->assertStringContainsString( '🟢 Cubierto', $html );
	}

	public function test_el_calendario_pinta_cubierto_en_verde(): void {
		$this->assertSame( '🟢 Cubierto', \Convoca\Shifts\convoca_shifts_titulo_publico( 'cubierto', 0 ) );
		$estados = \Convoca\Shifts\convoca_shifts_estados_turno();
		$this->assertSame( '#2ecc71', $estados['cubierto']['color'], 'verde de cubierto en la fuente única de estados' );
	}

	public function test_el_editor_conserva_estado_y_persona_al_guardar_sin_cambios(): void {
		$raiz   = dirname( __DIR__, 2 );
		$script = 'function wp_safe_redirect( $u ) { echo "META:" . json_encode( $GLOBALS["_wp_stores"]["post_meta"][851] ?? array() ); return true; }'
			. ' $GLOBALS["_test_caps"] = array();'
			. ' require ' . var_export( $raiz . '/tests/bootstrap.php', true ) . ';'
			. ' require_once ' . var_export( $raiz . '/includes/class-personas-asignables.php', true ) . ';'
			. ' require_once ' . var_export( $raiz . '/includes/class-admin-turno-editor.php', true ) . ';'
			. ' $GLOBALS["_wp_stores"]["posts"][851] = (object) array( "ID" => 851, "post_type" => "centro_turno", "post_status" => "publish", "post_date" => "2026-10-26 10:00:00" );'
			. ' $GLOBALS["_wp_stores"]["post_meta"][851] = array( "_estado" => "cubierto", "_id_responsable" => 33, "_fecha_inicio" => "2026-10-26 10:00:00", "_hora_fin" => "13:00", "_estado_real" => "pendiente" );'
			. ' $GLOBALS["_wp_stores"]["usuarios"][33] = (object) array( "ID" => 33, "display_name" => "Lucía Fernández", "first_name" => "Lucía", "user_login" => "lucia" );'
			. ' $_POST = array( "post_id" => "851", "_convoca_shifts_nonce" => "x", "convoca_shifts_fecha" => "2026-10-26", "convoca_shifts_hora_ini" => "10:00", "convoca_shifts_hora_fin" => "13:00", "convoca_shifts_estado" => "cubierto", "convoca_shifts_estado_real" => "pendiente", "convoca_shifts_id_responsable" => "33" );'
			. ' ( new Convoca\Shifts\Convoca_Shifts_Admin_Turno_Editor() )->handle_save();';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- subproceso aislado: handle_save termina con exit.
		$salida = (string) shell_exec( 'php -r ' . escapeshellarg( $script ) . ' 2>&1' );

		$this->assertStringContainsString( '"_estado":"cubierto"', $salida, 'conserva el estado cubierto' );
		$this->assertStringContainsString( '"_id_responsable":33', $salida, 'conserva la persona' );
	}
}
