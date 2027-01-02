<?php
/**
 * El calendario del front sigue el idioma del sitio (web-05: en `/en/shifts-demo/` salía en castellano).
 *
 * Defecto medido en la demo (02/01/2027): `convoca-shifts` 2.5.69 fijaba `locale: 'es'` en FullCalendar
 * y escribía a mano en castellano los botones, las etiquetas accesibles, la leyenda y los diálogos.
 * La página inglesa los heredaba. Ahora el locale sale de `determine_locale()` (formato BCP 47 que
 * entiende `Intl`) y todas las cadenas del calendario pasan por `__()` con su traducción `en_US`.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class CalendarioIdiomaTest extends TestCase {

	/**
	 * El JS del calendario.
	 */
	private function js(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/calendario.js' );
	}

	/**
	 * `includes/shortcodes.php`, donde viven los datos localizados y la leyenda.
	 */
	private function shortcodes(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/shortcodes.php' );
	}

	/**
	 * Catálogo `en_US` como msgid => msgstr.
	 *
	 * @return array<string, string>
	 */
	private function catalogo_ingles(): array {
		$lineas  = explode( "\n", (string) file_get_contents( dirname( __DIR__, 2 ) . '/languages/convoca-shifts-en_US.po' ) );
		$entradas = array();
		$total    = count( $lineas );

		for ( $i = 0; $i < $total; $i++ ) {
			if ( 0 !== strpos( $lineas[ $i ], 'msgid "' ) ) {
				continue;
			}
			$msgid = substr( $lineas[ $i ], 7, -1 );
			while ( $i + 1 < $total && 0 === strpos( $lineas[ $i + 1 ], '"' ) ) {
				++$i;
				$msgid .= substr( $lineas[ $i ], 1, -1 );
			}
			$j = $i + 1;
			while ( $j < $total && 0 !== strpos( $lineas[ $j ], 'msgstr ' ) ) {
				++$j;
			}
			if ( $j >= $total ) {
				continue;
			}
			$msgstr = trim( substr( $lineas[ $j ], 7 ) );
			if ( '"' === substr( $msgstr, 0, 1 ) && '"' === substr( $msgstr, -1 ) ) {
				$msgstr = substr( $msgstr, 1, -1 );
			}
			while ( $j + 1 < $total && 0 === strpos( $lineas[ $j + 1 ], '"' ) ) {
				++$j;
				$msgstr .= substr( $lineas[ $j ], 1, -1 );
			}
			$entradas[ $this->descodificar( $msgid ) ] = $this->descodificar( $msgstr );
			$i = $j;
		}

		return $entradas;
	}

	/**
	 * Deshace los escapes de una cadena PO.
	 *
	 * @param string $texto Texto escapado.
	 * @return string
	 */
	private function descodificar( string $texto ): string {
		return strtr(
			$texto,
			array(
				'\\n' => "\n",
				'\\t' => "\t",
				'\\"' => '"',
				'\\\\' => '\\',
			)
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_sh_locale'] );
		parent::tearDown();
	}

	/**
	 * El locale de WordPress (`en_US`) tiene que llegar a `Intl` como BCP 47 (`en-US`).
	 */
	public function test_el_locale_de_wordpress_pasa_al_formato_de_intl(): void {
		$casos = array(
			'en_US'       => 'en-US',
			'es_ES'       => 'es-ES',
			'en_GB'       => 'en-GB',
			'pt_BR'       => 'pt-BR',
			'de_DE_formal' => 'de-DE',
			'en'          => 'en',
			''            => 'es',
		);

		foreach ( $casos as $wordpress => $esperado ) {
			$this->assertSame(
				$esperado,
				\Convoca\Shifts\convoca_shifts_locale_calendario( $wordpress ),
				"El locale {$wordpress} tiene que viajar como {$esperado} (con guion bajo Intl lanza RangeError)"
			);
		}
	}

	/**
	 * El locale que ve el navegador es el del sitio: EN en la página inglesa, ES en la castellana.
	 */
	public function test_el_calendario_publica_el_locale_del_sitio(): void {
		$GLOBALS['_sh_locale'] = 'en_US';
		\Convoca\Shifts\convoca_shifts_register_scripts();
		$datos = $GLOBALS['_sh_localizados']['convocaShiftsData']['datos'];
		$this->assertSame( 'en-US', $datos['locale'] );

		$GLOBALS['_sh_locale'] = 'es_ES';
		\Convoca\Shifts\convoca_shifts_register_scripts();
		$datos = $GLOBALS['_sh_localizados']['convocaShiftsData']['datos'];
		$this->assertSame( 'es-ES', $datos['locale'] );

		$fuente = $this->shortcodes();
		$this->assertStringContainsString( 'determine_locale()', $fuente, 'el locale se pregunta al sitio, no se supone' );
		$this->assertStringContainsString( 'get_locale()', $fuente, 'y hay salida si determine_locale() no está' );
	}

	/**
	 * FullCalendar no puede seguir clavado en castellano.
	 */
	public function test_fullcalendar_usa_el_locale_publicado(): void {
		$js = $this->js();

		$this->assertStringContainsString( 'locale: convocaShiftsData.locale', $js );
		$this->assertStringNotContainsString( "locale: 'es'", $js, 'el locale fijo era el defecto' );
	}

	/**
	 * Botones, «más», aria-labels y diálogos salen del catálogo traducido.
	 */
	public function test_los_textos_del_calendario_salen_del_catalogo(): void {
		$js = $this->js();

		foreach ( array( 'today', 'month', 'week', 'list', 'more', 'prev', 'next', 'calendarRegion', 'createWeek', 'summaryWithShifts', 'summaryEmpty', 'supportBadge', 'supportTitle', 'activity', 'monitor', 'moreInfo', 'releaseShift', 'signupConfirm', 'overlapConfirm', 'createTitle', 'saving', 'save', 'endAfterStart', 'scheduleOutOfRange' ) as $clave ) {
			$this->assertStringContainsString(
				'convocaShiftsData.i18n.' . $clave,
				$js,
				"falta el texto traducible '{$clave}' en calendario.js"
			);
		}

		foreach ( array(
			"today: 'Hoy'",
			"month: 'Mes'",
			"week: 'Semana'",
			"list: 'Lista'",
			"+ ' más'",
			"setAttribute('aria-label', 'Anterior')",
			"setAttribute('aria-label', 'Siguiente')",
			"setAttribute('aria-label', 'Turnos del calendario",
			'¿Te animas a crear una semana tipo?',
			'Liberar mi turno',
			'Guardando...',
			'La hora de fin debe ser posterior',
			'El horario de disponibilidad del centro es de',
		) as $castellano ) {
			$this->assertStringNotContainsString( $castellano, $js, "sigue escrito a mano en castellano: {$castellano}" );
		}
	}

	/**
	 * La leyenda del calendario pasa por el dominio de traducción.
	 */
	public function test_la_leyenda_pasa_por_el_dominio(): void {
		$fuente = $this->shortcodes();
		$this->assertSame( 1, preg_match( '/<div class="convoca-shifts-leyenda">(.*?)<\/div>/s', $fuente, $m ), 'la leyenda existe en la plantilla' );

		foreach ( array( 'Cubierto', 'Pendiente', 'Actividad interna', 'Cerrado' ) as $texto ) {
			$this->assertStringContainsString(
				"esc_html_e( '{$texto}', 'convoca-shifts' )",
				$m[1],
				"la leyenda tiene que traducirse: {$texto}"
			);
		}
	}

	/**
	 * Todas las cadenas que publica el calendario existen en `en_US` con traducción.
	 */
	public function test_todas_las_cadenas_del_calendario_estan_traducidas_al_ingles(): void {
		$GLOBALS['_sh_locale'] = 'en_US';
		\Convoca\Shifts\convoca_shifts_register_scripts();
		$datos    = $GLOBALS['_sh_localizados']['convocaShiftsData']['datos'];
		$catalogo = $this->catalogo_ingles();

		foreach ( $datos['i18n'] as $clave => $msgid ) {
			$this->assertArrayHasKey( $msgid, $catalogo, "falta en languages/convoca-shifts-en_US.po: {$clave} ({$msgid})" );
			$this->assertNotSame( '', trim( $catalogo[ $msgid ] ), "traducción vacía en en_US para '{$clave}'" );
		}

		foreach ( array( 'Cubierto', 'Pendiente', 'Actividad interna', 'Cerrado' ) as $leyenda ) {
			$this->assertArrayHasKey( $leyenda, $catalogo, "falta la leyenda en en_US: {$leyenda}" );
			$this->assertNotSame( '', trim( $catalogo[ $leyenda ] ) );
		}
	}

	/**
	 * El inglés dice inglés (no basta con que la entrada exista).
	 */
	public function test_las_traducciones_del_calendario_dicen_ingles(): void {
		$catalogo = $this->catalogo_ingles();
		$esperadas = array(
			'Anterior'                                       => 'Previous',
			'Siguiente'                                      => 'Next',
			'Hoy'                                            => 'Today',
			'Mes'                                            => 'Month',
			'Semana'                                         => 'Week',
			'Lista'                                          => 'List',
			'Turnos del calendario. Usa las flechas para recorrerlos.' => 'Calendar shifts. Use the arrow keys to browse them.',
			'Actividad interna'                              => 'Internal activity',
			'Cubierto'                                       => 'Covered',
			'Pendiente'                                      => 'Pending',
			'Cerrado'                                        => 'Closed',
			'Actividad:'                                     => 'Activity:',
			'Guardar Turno'                                  => 'Save Shift',
			'¿Te apuntas a este turno? Serás responsable de abrir el centro.' => 'Sign up for this shift? You will be responsible for opening the center.',
		);

		foreach ( $esperadas as $msgid => $ingles ) {
			$this->assertSame( $ingles, $catalogo[ $msgid ] ?? null, "traducción en_US de '{$msgid}'" );
		}
	}
}
