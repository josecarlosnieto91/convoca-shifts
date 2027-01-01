<?php
/**
 * Comprobación de contrato: los catálogos de traducción compilan, y el `.mo` que se publica es el suyo.
 *
 * Por qué existe: medido el 15/10/2026, `languages/convoca-shifts-en_US.po` **no compilaba**. Dos entradas
 * plural tenían el `msgstr` sin el índice `[0]`/`[1]`, que es error de sintaxis: `msgfmt` fallaba con dos
 * errores fatales y el `.mo` no se podía reconstruir con la herramienta estándar. El `.mo` que viajaba en el
 * repo lo había escrito WP-CLI, que lo tolera, así que el fallo no se veía por ningún lado: un catálogo roto
 * podía viajar, publicarse y dejar la traducción a medias sin que nada lo dijera.
 *
 * Qué comprueba:
 *   1. `msgfmt -c` (con comprobación de formato) compila cada `.po` y cada `.pot` de `languages/`.
 *   2. El `.mo` de cada `.po` está en el repo y coincide byte a byte con el recién compilado. `msgfmt` es
 *      determinista —verificado el 15/10/2026 con dos compilaciones del mismo fichero— así que la comparación
 *      es exacta y un `.mo` desfasado se ve.
 *
 * Prueba en negativo: un `.po` con el `msgstr` sin índice de plural (el fallo real que esto vigila) hace
 * fallar la comprobación; y un `.mo` que no corresponda a su `.po`, también.
 *
 * Si `msgfmt` no está instalado la comprobación FALLA, con el motivo escrito: un contrato que se salta a sí
 * mismo cuando falta la herramienta no vigila nada.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

class CatalogoDeTraduccionTest extends TestCase {

	/**
	 * Raíz del plugin (donde están `languages/` y `composer.json`).
	 */
	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Ficheros de catálogo de una extensión, dentro de `languages/`.
	 *
	 * @param string $extension po, pot o mo.
	 * @return array<int, string> Rutas absolutas.
	 */
	private function catalogos( string $extension ): array {
		return array_values( array_filter( (array) glob( $this->raiz() . '/languages/*.' . $extension ), 'is_file' ) );
	}

	/**
	 * Ejecuta msgfmt y devuelve el código de salida y la salida completa (sin perder el porqué del fallo).
	 *
	 * @param array<int, string> $argumentos Argumentos, sin el propio `msgfmt`.
	 * @return array{0: int, 1: string}
	 */
	private function msgfmt( array $argumentos ): array {
		$comando = 'msgfmt ' . implode( ' ', array_map( 'escapeshellarg', $argumentos ) ) . ' 2>&1';
		$salida  = array();
		$codigo  = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- herramienta de compilación en un test, sin entrada de usuario.
		exec( $comando, $salida, $codigo );
		return array( $codigo, implode( "\n", $salida ) );
	}

	public function test_msgfmt_esta_disponible(): void {
		list( $codigo, $salida ) = $this->msgfmt( array( '--version' ) );
		$this->assertSame(
			0,
			$codigo,
			'Sin gettext (msgfmt) este contrato no puede vigilar nada, así que se dice en vez de saltarse: ' . $salida
		);
	}

	public function test_los_catalogos_compilan(): void {
		$ficheros = array_merge( $this->catalogos( 'po' ), $this->catalogos( 'pot' ) );
		$this->assertNotEmpty( $ficheros, 'No hay ningún catálogo en languages/: si se han movido, este contrato ya no vigila nada.' );

		foreach ( $ficheros as $fichero ) {
			list( $codigo, $salida ) = $this->msgfmt( array( '-c', '-o', '/dev/null', $fichero ) );
			$this->assertSame(
				0,
				$codigo,
				'msgfmt no compila ' . basename( $fichero ) . ":\n" . $salida
			);
		}
	}

	/**
	 * Los literales traducibles del producto están en el `.pot` (issue #102).
	 *
	 * `CatalogoDeTraduccionTest` compilaba los catálogos y comparaba `.po`↔`.mo`, pero no miraba si una
	 * cadena nueva del código tiene entrada en el `.pot`: las 4 cadenas nuevas del editor y de REST no
	 * estaban y no se podían traducir.
	 */
	public function test_los_literales_del_producto_estan_en_el_pot(): void {
		$raiz = $this->raiz();
		$pot  = (string) file_get_contents( $raiz . '/languages/convoca-shifts.pot' );

		$msgids = array();
		$lineas = explode( "\n", $pot );
		for ( $i = 0; $i < count( $lineas ); $i++ ) {
			if ( 0 === strpos( $lineas[ $i ], 'msgid "' ) ) {
				$texto = substr( $lineas[ $i ], 7, -1 );
				while ( isset( $lineas[ $i + 1 ] ) && 0 === strpos( $lineas[ $i + 1 ], '"' ) ) {
					++$i;
					$texto .= substr( $lineas[ $i ], 1, -1 );
				}
				$msgids[ $this->descodificar_po( $texto ) ] = true;
			}
		}

		$ficheros = array_merge(
			array( $raiz . '/convoca-shifts.php', $raiz . '/uninstall.php' ),
			(array) glob( $raiz . '/includes/*.php' )
		);
		$faltan   = array();
		foreach ( $ficheros as $fichero ) {
			$codigo = (string) file_get_contents( $fichero );
			if ( preg_match_all( "/(?:\\b__|\\b_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_js)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'convoca-shifts'/", $codigo, $m ) ) {
				foreach ( $m[1] as $literal ) {
					$texto = $this->descodificar_php( $literal );
					if ( isset( $msgids[ $texto ] ) ) {
						continue;
					}
					$faltan[] = basename( $fichero ) . ': ' . $texto;
				}
			}
		}

		$this->assertSame( array(), array_values( array_unique( $faltan ) ), 'cadenas sin entrada en languages/convoca-shifts.pot' );
	}

	private function descodificar_po( string $texto ): string {
		return strtr( $texto, array( '\\n' => "\n", '\	' => "	", '\\"' => '"', '\\\\' => '\\' ) );
	}

	private function descodificar_php( string $texto ): string {
		return strtr( $texto, array( "\\'" => "'", '\\\\' => '\\' ) );
	}

	public function test_el_mo_corresponde_a_su_po(): void {
		foreach ( $this->catalogos( 'po' ) as $po ) {
			$mo = preg_replace( '/\.po$/', '.mo', $po );
			$this->assertFileExists(
				$mo,
				'Hay un .po sin su .mo: el catálogo no llegaría al sitio. Regenéralo con msgfmt -o.'
			);

			$temporal                = tempnam( sys_get_temp_dir(), 'convoca-mo-' );
			list( $codigo, $salida ) = $this->msgfmt( array( '-c', '-o', $temporal, $po ) );
			$this->assertSame( 0, $codigo, 'msgfmt no compila ' . basename( $po ) . ":\n" . $salida );

			$this->assertSame(
				md5_file( $temporal ),
				md5_file( $mo ),
				basename( $mo ) . ' no corresponde a ' . basename( $po ) . ': se quedó viejo. Regenéralo con msgfmt -o.'
			);
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Temporal de un test: no hay WP_Filesystem que aplicarle.
			unlink( $temporal );
		}
	}
}
