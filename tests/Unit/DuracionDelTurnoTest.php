<?php
/**
 * Una sola respuesta para «cuánto dura este turno».
 *
 * Había tres cálculos y discrepaban (shifts#69). Esta prueba fija la regla, y de paso los dos casos donde
 * los otros se equivocaban: el turno que cruza la medianoche y el que no tiene hora de fin.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

/**
 * `convoca_shifts_duracion_horas()`.
 */
final class DuracionDelTurnoTest extends TestCase {

	/**
	 * Deja un turno con sus metas.
	 *
	 * @param int    $id    Identificador.
	 * @param string $inicio Fecha y hora de inicio.
	 * @param string $fin   Hora de fin.
	 * @return void
	 */
	private function turno( int $id, string $inicio, string $fin ): void {
		$GLOBALS['_wp_stores']['post_meta'][ $id ]['_fecha_inicio'] = $inicio;

		if ( '' !== $fin ) {
			$GLOBALS['_wp_stores']['post_meta'][ $id ]['_hora_fin'] = $fin;
		}
	}

	/**
	 * Un turno normal.
	 */
	public function test_un_turno_normal(): void {
		$this->turno( 1, '2026-11-05 17:00:00', '21:00' );

		$this->assertSame( 4.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 1 ) );
	}

	/**
	 * Media hora no se pierde en el redondeo.
	 */
	public function test_los_medios_se_respetan(): void {
		$this->turno( 2, '2026-11-05 09:00:00', '10:30' );

		$this->assertSame( 1.5, \Convoca\Shifts\convoca_shifts_duracion_horas( 2 ) );
	}

	/**
	 * Un turno que cruza la medianoche acaba al día siguiente.
	 *
	 * Es el caso que `Admin_Auditoria_Horas` no contemplaba: allí el fin quedaba antes del inicio y no
	 * sumaba nada, así que el total de la auditoría no cuadraba con el libro.
	 */
	public function test_un_turno_que_cruza_la_medianoche(): void {
		$this->turno( 3, '2026-11-05 22:00:00', '02:00' );

		$this->assertSame( 4.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 3 ) );
	}

	/**
	 * Sin hora de fin **no se inventa nada**: ni 2 horas ni el `post_date`.
	 *
	 * Es lo que hacían las estadísticas: `INTERVAL 2 HOUR` de reserva. Un dato inventado nadie lo revisa.
	 */
	public function test_sin_hora_de_fin_no_hay_horas(): void {
		$this->turno( 4, '2026-11-05 17:00:00', '' );

		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 4 ) );
	}

	/**
	 * Una fecha de inicio ilegible no se convierte en una duración inventada.
	 */
	public function test_una_fecha_de_inicio_ilegible_no_mide(): void {
		$this->turno( 6, '2026-11-05 17:00:00', '21:00' );
		$GLOBALS['_wp_stores']['post_meta'][6]['_fecha_inicio'] = 'no-es-una-fecha';

		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 6 ) );
	}

	/**
	 * Un fin en formato libre (no `HH:MM`) se interpreta tal cual, y si no da una hora posterior, cero.
	 */
	public function test_un_fin_que_no_es_una_hora_no_mide(): void {
		$this->turno( 7, '2026-11-05 17:00:00', '21:00' );
		$GLOBALS['_wp_stores']['post_meta'][7]['_hora_fin'] = 'no-es-una-hora';

		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 7 ) );
	}

	/**
	 * Sin turno, cero y sin avisos.
	 */
	public function test_sin_turno_cero(): void {
		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 0 ) );
		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 999 ) );
	}

	/**
	 * Un fin igual al inicio no son cero horas «de nada»: no hay turno que medir.
	 */
	public function test_un_fin_igual_al_inicio_no_cuenta(): void {
		$this->turno( 5, '2026-11-05 17:00:00', '17:00' );

		// Al ser igual, se interpreta como el día siguiente: 24 horas de un turno de 17 a 17 no tiene
		// sentido, así que se descarta.
		$this->assertSame( 0.0, \Convoca\Shifts\convoca_shifts_duracion_horas( 5 ) );
	}
}
