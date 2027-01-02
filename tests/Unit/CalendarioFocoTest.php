<?php
/**
 * El calendario de turnos se puede recorrer con teclado (shifts#40).
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Región desplazable accesible.
 */
final class CalendarioFocoTest extends TestCase {

	/**
	 * Fuente del calendario.
	 */
	private function js(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/calendario.js' );
	}

	/**
	 * El scroller recibe foco y nombre accesible (fuera de la tabla; issue #105).
	 */
	public function test_el_area_desplazable_es_enfocable_y_se_anuncia(): void {
		$js = $this->js();

		self::assertStringContainsString( '.fc-scroller, .fc-scroller-liquid-absolute', $js );
		self::assertStringContainsString( "if (scroller.closest('table')) { return; }", $js, 'nada tabbable dentro de la tabla' );
		self::assertStringContainsString( "calendarEl.setAttribute('tabindex', '0')", $js, 'el contenedor del calendario recibe el foco' );
		self::assertStringContainsString( "setAttribute('role', 'region')", $js );
		self::assertStringContainsString( "setAttribute('aria-label', convocaShiftsData.i18n.calendarRegion)", $js );
		self::assertStringNotContainsString( 'Turnos del calendario.', $js, 'el nombre accesible ya no se escribe a mano en castellano' );
	}

	/**
	 * Control negativo: un calendario sin ese bloque no pasaría.
	 */
	public function test_sin_el_bloque_no_hay_foco(): void {
		$sin = (string) preg_replace( '/\/\/ El área desplazable.*?window\.convocaShiftsCalendarInstance/s', '', $this->js() );

		self::assertNotSame( $this->js(), $sin );
		self::assertStringNotContainsString( "setAttribute('tabindex', '0')", $sin );
	}
}
