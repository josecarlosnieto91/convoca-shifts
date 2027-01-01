<?php
/**
 * Contratos del calendario y los shortcodes del banco de enero de 2027.
 *
 * - #103: la descarga de eventos lleva `X-WP-Nonce` (sin nonce, la REST ignora la cookie).
 * - #105: `role="region"` solo fuera de la <table> de FullCalendar (dentro rompe la tabla, axe crítico).
 * - #110: el próximo turno libre se pide aunque no haya calendario en la página.
 * - #111: el enlace del vacío apunta al generador real y hay mensaje de vacío en Mes y Semana.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class CalendarioYShortcodesBancoTest extends TestCase {

	private function js(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/calendario.js' );
	}

	public function test_la_descarga_de_eventos_lleva_el_nonce(): void {
		$js = $this->js();
		$this->assertMatchesRegularExpression(
			"/type: 'GET'[\s\S]{0,400}?beforeSend: function \(xhr\)[\s\S]{0,200}?setRequestHeader\('X-WP-Nonce'/",
			$js,
			'el GET de eventos tiene que mandar X-WP-Nonce (issue #103)'
		);
	}

	public function test_role_region_no_entra_en_la_tabla_del_calendario(): void {
		$js = $this->js();
		$this->assertStringContainsString(
			"if (scroller.closest('table')) { return; }",
			$js,
			'ningún tabindex/region dentro de <table> (issue #105)'
		);
		$this->assertStringContainsString(
			"calendarEl.setAttribute('tabindex', '0')",
			$js,
			'si el scroller está dentro de la tabla, el foco va al contenedor del calendario'
		);
		$this->assertStringContainsString(
			"calendarEl.setAttribute('role', 'region')",
			$js,
			'la región va fuera de la tabla'
		);
	}

	/**
	 * #103: el JS usa los booleanos de la REST y no depende de `responsable_id`, que no llega a
	 * quien no gestiona turnos.
	 */
	public function test_el_js_usa_libre_y_es_mio_en_vez_de_responsable_id(): void {
		$js = $this->js();
		$this->assertStringContainsString( 'props.libre === true', $js, 'clic en turno libre' );
		$this->assertStringContainsString( 'props.es_mio === true', $js, 'liberar mi turno' );
		$this->assertStringContainsString( 'ev.extendedProps.libre === true', $js, 'resumen de turnos sin cubrir' );
		$this->assertStringContainsString( 'if (ev.extendedProps.es_mio === true) { return true; }', $js, 'solapes' );
	}

	public function test_el_proximo_libre_no_depende_de_que_haya_calendario(): void {
		$js = $this->js();
		$this->assertStringContainsString( 'function cargarProximoLibre()', $js );
		$this->assertStringContainsString( 'cargarProximoLibre();', $js, 'se llama al cargar la página' );
	}

	public function test_el_enlace_del_vacio_usa_el_slug_real(): void {
		$js = $this->js();
		$this->assertStringNotContainsString( 'page=cst_generar_turnos', $js, 'el slug cst_generar_turnos no existe (issue #111)' );
		$this->assertStringContainsString( 'page=convoca_shifts_generar_turnos', $js );
		$this->assertStringContainsString( 'convoca-shifts-vacio', $js, 'mensaje de vacío también en Mes y Semana' );
	}

	public function test_el_generador_publica_su_url_al_script(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/shortcodes.php' );
		$this->assertStringContainsString( "'adminUrl'", $fuente );
		$this->assertStringContainsString( 'page=convoca_shifts_generar_turnos', $fuente );
	}
}
