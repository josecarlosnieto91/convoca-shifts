<?php
/**
 * Accesibilidad y teclado del banco de enero de 2027.
 *
 * - #106 (U4): los dos modales son diálogos (role=dialog, Escape, Tab atrapado, foco, X como botón, labels).
 * - #107 (U5): Turno Rápido con días enfocables, caption/scope y los turnos existentes del mes.
 * - #112 (U10/U13): contraste AA de la paleta de turnos y botones de modal.
 * - #113 (U11): listado en móvil con columna primaria y sin desbordes a 320.
 * - #114 (U12): etiquetas de los controles del generador y del buscador del listado.
 * - #116 (U15): una sola pantalla «Estado».
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class BancoEnero2027UiTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'options' => array(), 'post_meta' => array(), 'transients' => array(), 'user_meta' => array(),
			'posts' => array(), 'usuarios' => array(),
		);
		$GLOBALS['_test_caps'] = array( 'manage_options' => true, 'gestionar_mis_turnos' => true, 'convoca_shifts_manage_turnos' => true );
		$GLOBALS['_sh_logged'] = true;
		$_GET                  = array();
		foreach ( array( 'horario', 'class-personas-asignables', 'cpt-turno', 'admin-turno-rapido', 'class-admin-turnos-list', 'class-admin-turnos-list-page', 'shortcodes', 'ical', 'admin-settings' ) as $f ) {
			require_once dirname( __DIR__, 2 ) . '/includes/' . $f . '.php';
		}
		\Convoca\Shifts\Personas_Asignables::limpiar_cache();
	}

	protected function tearDown(): void {
		$_GET = array();
	}

	private function js(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/calendario.js' );
	}

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/estilo.css' );
	}

	// ── #106 ────────────────────────────────────────────────────────────────

	public function test_el_modal_de_turno_rapido_es_un_dialogo_accesible(): void {
		ob_start();
		\Convoca\Shifts\convoca_shifts_render_quick_add_modal();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'role="dialog"', $html );
		$this->assertStringContainsString( 'aria-modal="true"', $html );
		$this->assertStringContainsString( 'aria-labelledby="convoca-shifts-modal-title"', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*class="convoca-shifts-close"[^>]*aria-label="Cerrar"/', $html );
		$this->assertStringNotContainsString( '<span class="convoca-shifts-close"', $html, 'la X es un botón, no un span' );
		$this->assertStringContainsString( 'for="convoca_shifts_quick_estado"', $html );
		$this->assertStringContainsString( 'for="fe_h_start"', $html );
		$this->assertStringContainsString( 'for="fe_h_end"', $html );
	}

	public function test_el_modal_del_calendario_es_un_dialogo_accesible(): void {
		$html = '';
		ob_start();
		\Convoca\Shifts\convoca_shifts_render_frontend_modal();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'role="dialog"', $html );
		$this->assertStringContainsString( 'aria-modal="true"', $html );
		$this->assertStringContainsString( 'aria-labelledby="convoca-shifts-fe-modal-title"', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*class="convoca-shifts-close-frontend"[^>]*aria-label="Cerrar"/', $html );
		$this->assertStringContainsString( 'for="fe_estado"', $html );
	}

	public function test_el_dialogo_del_calendario_cierra_con_escape_y_atrapa_el_tab(): void {
		$js = $this->js();
		$this->assertStringContainsString( "e.key === 'Escape'", $js );
		$this->assertStringContainsString( "e.key !== 'Tab'", $js );
		$this->assertStringContainsString( 'cerrarModalFrontend', $js );
		$admin = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-turno-rapido.php' );
		$this->assertStringContainsString( "document.addEventListener('keydown'", $admin, 'Escape/Tab se escuchan en document (issue #106)' );
		$this->assertStringContainsString( "if (!modal.classList.contains('is-active')) { return; }", $admin );
	}

	/**
	 * #106: el modal de Turno Rápido enfoca el primer control visible, no `#fe_h_start` (oculto).
	 */
	public function test_el_modal_de_turno_rapido_enfoca_un_control_visible(): void {
		$admin = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-turno-rapido.php' );

		$this->assertStringContainsString( 'function primerControlVisible()', $admin );
		$this->assertStringContainsString( 'const primero = primerControlVisible();', $admin );
		$this->assertStringContainsString( 'el.offsetWidth > 0 || el.offsetHeight > 0', $admin, 'se filtra por visibilidad real' );
		$this->assertStringNotContainsString( 'modal.querySelector(\'select, input:not([type="hidden"])\')', $admin, 'ya no se enfoca el primer input aunque esté oculto' );
	}

	// ── #107 ────────────────────────────────────────────────────────────────

	public function test_turno_rapido_con_dias_enfocables_caption_scope_y_turnos_del_mes(): void {
		ob_start();
		\Convoca\Shifts\convoca_shifts_turno_rapido_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<caption', $html );
		$this->assertStringContainsString( 'scope="col"', $html );
		$this->assertStringContainsString( 'convoca-shifts-day-btn', $html, 'cada día es un botón enfocable' );
		$this->assertStringContainsString( '<span class="screen-reader-text">${etiquetaDia(dateObj)}</span>', $html, 'el nombre del día va como texto oculto dentro del botón (issue #123)' );
		$this->assertStringNotContainsString( 'aria-label="${etiquetaDia(dateObj)}"', $html, 'sin aria-label que no contiene el texto visible' );
		$this->assertStringNotContainsString( 'td.onclick', $html, 'el clic de ratón sobre la celda ya no es la única vía' );
		$this->assertStringContainsString( "restUrl + '?start='", $html, 'pide los turnos del mes a la REST' );
		$this->assertStringContainsString( 'convoca-shifts-day-content', $html );
	}

	// ── #112 ────────────────────────────────────────────────────────────────

	public function test_colores_de_la_paleta_con_contraste_aa(): void {
		$css = $this->css();
		$estados = \Convoca\Shifts\convoca_shifts_estados_turno();
		$ratio = static function ( string $hex1, string $hex2 ): float {
			$lum = static function ( string $hex ): float {
				$rgb = array_map( 'hexdec', str_split( ltrim( $hex, '#' ), 2 ) );
				$lin = array_map( static function ( $c ) { $c /= 255; return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4; }, $rgb );
				return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
			};
			$l1 = $lum( $hex1 );
			$l2 = $lum( $hex2 );
			return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
		};

		foreach ( array( 'abierto_disponible', 'abierto_ocupado', 'cerrado', 'cubierto' ) as $estado ) {
			$this->assertGreaterThanOrEqual(
				4.5,
				$ratio( $estados[ $estado ]['text'], $estados[ $estado ]['color'] ),
				"contraste del evento {$estado}"
			);
		}

		// «Hoy» de Turno Rápido: número en blanco sobre --conv-highlight (≥4,5:1) y no el texto del admin.
		$this->assertMatchesRegularExpression( '/--conv-highlight:\s*(#[0-9a-fA-F]{6})/', $css );
		preg_match( '/--conv-highlight:\s*(#[0-9a-fA-F]{6})/', $css, $m );
		$this->assertGreaterThanOrEqual( 4.5, $ratio( '#ffffff', $m[1] ), 'número del día de hoy en Turno Rápido' );
		$this->assertStringContainsString( 'color: #ffffff !important', $css );

		// Botón «Me apunto al siguiente» y preset activo: blanco sobre --conv-accent-cta (AA).
		preg_match( '/--conv-accent-cta:\s*(#[0-9a-fA-F]{6})/', $css, $a );
		$this->assertNotEmpty( $a, 'existe un color de CTA con contraste AA' );
		$this->assertGreaterThanOrEqual( 4.5, $ratio( '#ffffff', $a[1] ), 'botón primario / preset activo' );
		$this->assertStringContainsString( 'background: var(--conv-accent-cta)', $css );

		// «Cancelar» del modal: no el #64748b sobre #e3ded6 (3,55:1).
		$this->assertStringNotContainsString( 'color: #64748b !important', $css );
		$this->assertGreaterThanOrEqual( 4.5, $ratio( '#1d2327', '#e3ded6' ), 'cancelar del modal' );
	}

	// ── #113 ────────────────────────────────────────────────────────────────

	public function test_listado_con_columna_primaria_en_movil(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-admin-turnos-list.php' );
		$this->assertMatchesRegularExpression( "/_column_headers\s*=\s*array\(\s*\\\$this->get_columns\(\),\s*array\(\),\s*\\\$this->get_sortable_columns\(\),\s*'fecha'\s*\)/", $fuente, 'la cuarta entrada de _column_headers es la columna primaria' );
	}

	public function test_el_css_no_desborda_en_movil(): void {
		$css = $this->css();
		$this->assertStringContainsString( '.convoca-shifts-day-btn', $css );
		$this->assertMatchesRegularExpression( '/@media\s*\(max-width:\s*420px\)|@media\s*\(max-width:\s*480px\)/', $css, 'reglas de reflujo para pantallas pequeñas' );
		$this->assertStringContainsString( 'max-width: 100%', $css, 'los campos no se salen del ancho' );
	}

	/**
	 * #113: en móvil el listado enseña cada turno como tarjeta con horario/estado/responsable y las
	 * pantallas del panel refluyen a 320 (form-table en bloque, filtros con wrap).
	 */
	public function test_el_panel_refunde_en_movil_y_muestra_las_columnas_del_turno(): void {
		$css = $this->css();

		$this->assertStringContainsString( 'body.convoca-shifts-admin .wp-list-table', $css );
		$this->assertStringContainsString( 'display: block !important', $css, 'todas las celdas del turno visibles en móvil' );
		$this->assertStringContainsString( '.toggle-row { display: none !important; }', $css, 'sin «Mostrar más detalles»' );
		$this->assertStringContainsString( 'body.convoca-shifts-admin .tablenav .actions { flex-wrap: wrap !important; }', $css, 'los filtros no desbordan' );
		$this->assertStringContainsString( 'body.convoca-shifts-admin .form-table', $css, 'Generar e Importar refluyen' );
		$this->assertStringContainsString( '@media screen and (max-width: 782px)', $css );

		$plugin = (string) file_get_contents( dirname( __DIR__, 2 ) . '/convoca-shifts.php' );
		$this->assertStringContainsString( "'admin_body_class'", $plugin, 'la clase que activa esas reglas se añade al body' );
		$this->assertStringContainsString( 'convoca-shifts-admin', $plugin );

		$generador = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/cpt-turno.php' );
		$this->assertStringContainsString( 'convoca-shifts-dia-config', $generador );
		$this->assertStringContainsString( 'convoca-shifts-dia-horas', $generador );
	}

	// ── #114 ────────────────────────────────────────────────────────────────

	public function test_los_controles_del_generador_tienen_nombre(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/cpt-turno.php' );

		$this->assertStringContainsString( 'aria-label="\' . esc_attr( sprintf(', $fuente );
		$this->assertStringContainsString( 'Hora inicio del %s', $fuente );
		$this->assertStringContainsString( 'Hora fin del %s', $fuente );
		$this->assertStringContainsString( 'Actividad del %s', $fuente );
		$this->assertStringContainsString( 'Monitor/a del %s', $fuente );
	}

	public function test_el_buscador_del_listado_tiene_etiqueta(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-admin-turnos-list-page.php' );
		$this->assertStringContainsString( 'aria-label', $fuente );
	}

	/**
	 * #114: cada nonce de la pantalla Generar tiene su propio nombre de campo (y por tanto su id).
	 */
	public function test_los_nonces_del_generador_no_repiten_nombre(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/cpt-turno.php' );

		foreach ( array( 'convoca_shifts_duplicar_nonce', 'convoca_shifts_generar_nonce', 'convoca_shifts_exportar_nonce' ) as $campo ) {
			$this->assertStringContainsString( "'" . $campo . "'", $fuente, 'falta el campo de nonce ' . $campo );
		}
		$this->assertStringNotContainsString( "wp_nonce_field( 'convoca_shifts_generar_turnos_action' );", $fuente, 'sin nonce con id `_wpnonce` repetido' );
		$this->assertStringNotContainsString( "wp_nonce_field( 'convoca_shifts_exportar_csv_action' );", $fuente, 'sin nonce con id `_wpnonce` repetido' );

		// Y el manejador de exportar acepta el campo propio de Generar y del listado (#114, #125).
		$this->assertStringContainsString( "isset( \$_POST['convoca_shifts_exportar_nonce'] )", $fuente );
		$this->assertStringContainsString( "'duplicar_semana' === \$accion_post ? 'convoca_shifts_duplicar_nonce' : 'convoca_shifts_generar_nonce'", $fuente );
	}

	/**
	 * #121: el `.distignore` no excluye `assets/vendor` (solo el vendor de la raíz).
	 */
	public function test_el_distignore_no_excluye_el_vendor_de_los_assets(): void {
		$raiz    = dirname( __DIR__, 2 );
		$ignores = explode( "\n", (string) file_get_contents( $raiz . '/.distignore' ) );
		$lineas  = array_map( 'trim', $ignores );

		$this->assertNotContains( 'vendor/', $lineas, 'un patrón `vendor/` se lleva por delante assets/vendor/fullcalendar (#121)' );
		$this->assertContains( 'vendor/*', $lineas, 'solo el vendor de la raíz se excluye por patrón' );
		$this->assertFileExists( $raiz . '/assets/vendor/fullcalendar/index.global.min.js' );
	}

	// ── #116 ────────────────────────────────────────────────────────────────

	public function test_una_sola_pantalla_de_estado(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-settings.php' );

		$this->assertStringNotContainsString( "&tab=status", $fuente, 'no hay dos «Estado»' );
		$this->assertStringNotContainsString( 'convoca_shifts_render_status_tab', $fuente );
		$this->assertStringContainsString( "page=convoca_shifts_status", $fuente, 'la pestaña lleva a la pantalla única de Estado' );
	}

	// ── #124 / #125 (ronda 3) ───────────────────────────────────────────────

	/**
	 * Ratio de contraste WCAG 2.x entre dos colores (`#rgb`, `#rrggbb`).
	 */
	private function contraste( string $hex1, string $hex2 ): float {
		$lum = static function ( string $hex ): float {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$rgb = array_map( 'hexdec', str_split( $hex, 2 ) );
			$lin = array_map(
				static function ( $c ) {
					$c /= 255;
					return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
				},
				$rgb
			);
			return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
		};
		$l1 = $lum( $hex1 );
		$l2 = $lum( $hex2 );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/**
	 * Reglas CSS cuyo selector empieza por `$selector` (vale para selectores agrupados en varias líneas).
	 *
	 * @return array<int, array{selector: string, decl: array<string, string>}>
	 */
	private function reglasCss( string $css, string $selector ): array {
		$patron = '/^\s*(' . preg_quote( $selector, '/' ) . '\s*(?:,[^{}]*)?)\{([^{}]*)\}/m';
		preg_match_all( $patron, $css, $m, PREG_SET_ORDER );
		$reglas = array();
		foreach ( $m as $uno ) {
			$decl = array();
			foreach ( explode( ';', $uno[2] ) as $linea ) {
				$partes = explode( ':', $linea, 2 );
				if ( 2 === count( $partes ) ) {
					$decl[ strtolower( trim( $partes[0] ) ) ] = trim( $partes[1] );
				}
			}
			$reglas[] = array( 'selector' => $uno[1], 'decl' => $decl );
		}
		return $reglas;
	}

	/**
	 * Primera regla CSS cuyo selector empieza por `$selector`.
	 *
	 * @return array{selector: string, decl: array<string, string>}
	 */
	private function reglaCss( string $css, string $selector ): array {
		$reglas = $this->reglasCss( $css, $selector );
		$this->assertNotEmpty( $reglas, 'falta la regla CSS «' . $selector . '»' );
		return $reglas[0];
	}

	/**
	 * Color hexadecimal de una declaración CSS (`white` se normaliza).
	 *
	 * @param array<string, string> $decl Declaraciones de la regla.
	 */
	private function colorCss( array $decl, string $propiedad ): string {
		$this->assertArrayHasKey( $propiedad, $decl, 'la regla no declara ' . $propiedad );
		$valor = strtolower( trim( $decl[ $propiedad ] ) );
		if ( 'white' === $valor ) {
			return '#ffffff';
		}
		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/', $valor, 'color no reconocido: ' . $valor );
		return $valor;
	}

	/**
	 * #124: «Liberar mi turno» era blanco sobre #e74c3c = 3,82:1 (10 px en Lista, 11 px en Mes).
	 * Ahora el fondo es #c0392b (5,44:1), hover/foco #a93226 (6,62:1) y el foco pinta un anillo
	 * oscuro; las variantes de FullCalendar no sobreescriben color ni fondo, así que heredan el par.
	 */
	public function test_el_boton_liberar_mi_turno_tiene_contraste_aa_en_todos_los_estados(): void {
		$css  = $this->css();
		$base = $this->reglaCss( $css, '.convoca-shifts-event-action' );

		$texto = $this->colorCss( $base['decl'], 'color' );
		$fondo = $this->colorCss( $base['decl'], 'background' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $texto, $fondo ), 'reposo de «Liberar mi turno»' );
		$this->assertStringNotContainsString( '#e74c3c', strtolower( $base['decl']['background'] ), 'fuera el rojo de 3,82:1' );
		$this->assertStringNotContainsString( 'color: white', $css, 'sin el atajo `white` del botón' );

		// Hover y foco comparten fondo (y el foco añade anillo).
		$hover = $this->reglaCss( $css, '.convoca-shifts-event-action:hover' );
		$this->assertStringContainsString( ':focus-visible', $hover['selector'], 'hover y focus-visible van juntos' );
		$fondo_hover = $this->colorCss( $hover['decl'], 'background' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $texto, $fondo_hover ), 'hover y foco de «Liberar mi turno»' );
		$this->assertNotSame( $fondo, $fondo_hover, 'el hover se distingue del reposo' );

		// focus-visible añade un anillo oscuro (≥3:1 frente a fondos claros, WCAG 1.4.11).
		$anillo_css = '';
		foreach ( $this->reglasCss( $css, '.convoca-shifts-event-action:focus-visible' ) as $regla ) {
			if ( isset( $regla['decl']['outline'] ) ) {
				$anillo_css = strtolower( $regla['decl']['outline'] );
			}
		}
		$this->assertMatchesRegularExpression( '/^2px solid #[0-9a-f]{6}$/', $anillo_css, 'focus-visible pinta anillo propio' );
		preg_match( '/^2px solid (#[0-9a-f]{6})$/', $anillo_css, $anillo );
		$this->assertGreaterThanOrEqual( 3.0, $this->contraste( $anillo[1], '#ffffff' ), 'indicador de foco (WCAG 1.4.11)' );
		$this->assertGreaterThanOrEqual( 3.0, $this->contraste( $anillo[1], '#f6f7f7' ), 'indicador de foco sobre superficie' );

		// Las variantes de FullCalendar solo cambian disposición: los colores salen de la regla base.
		foreach (
			array(
				'.fc-daygrid-event .convoca-shifts-btn-liberar',
				'.fc-timegrid-event .convoca-shifts-btn-liberar',
				'.fc-list-event-title .convoca-shifts-btn-liberar',
			) as $variante
		) {
			$decl = $this->reglaCss( $css, $variante )['decl'];
			$this->assertArrayNotHasKey( 'color', $decl, 'la variante hereda el texto de la regla base: ' . $variante );
			$this->assertArrayNotHasKey( 'background', $decl, 'la variante hereda el fondo de la regla base: ' . $variante );
			$this->assertArrayNotHasKey( 'background-color', $decl, 'la variante hereda el fondo de la regla base: ' . $variante );
		}
	}

	/**
	 * #125: el botón «Exportar a CSV» del Listado usaba `_wpnonce` por defecto, el mismo `id` que pinta
	 * `WP_List_Table::display()`. Ahora manda `convoca_shifts_exportar_nonce`, que el manejador ya admite.
	 */
	public function test_el_exportar_del_listado_usa_nonce_con_nombre_propio(): void {
		$listado   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-admin-turnos-list-page.php' );
		$manejador = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/cpt-turno.php' );

		$this->assertStringContainsString(
			"wp_nonce_field( 'convoca_shifts_exportar_csv_action', 'convoca_shifts_exportar_nonce' )",
			$listado,
			'el listado manda su propio campo de nonce'
		);
		$this->assertStringNotContainsString(
			"wp_nonce_field( 'convoca_shifts_exportar_csv_action' )",
			$listado,
			'sin el nonce por defecto `_wpnonce`, que duplica el id del listado'
		);
		$this->assertStringContainsString( "'convoca_shifts_exportar_nonce'", $manejador, 'el manejador acepta ese nombre' );
	}
}
