<?php
/**
 * Ejecuta el guardado del editor propio en un proceso aislado.
 *
 * `handle_save()` termina con `exit`, así que no se puede llamar dentro de PHPUnit sin matar la
 * prueba. Se lanza en un PHP hijo con el mismo arnés y se lee el estado final por un shutdown
 * function.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Arnés de guardado en subproceso.
 */
final class EditorSaveRunner {

	/**
	 * Lanza el editor con un POST y devuelve el estado final.
	 *
	 * @param array<string, mixed> $escenario Claves: stores, post, personas, horas_puerta, caps.
	 * @return array<string, mixed>
	 */
	public static function run( array $escenario ): array {
		$raiz = dirname( __DIR__, 2 );
		$bootstrap = $raiz . '/tests/bootstrap.php';

		$stores = array_merge(
			array(
				'options'   => array(),
				'post_meta' => array(),
				'user_meta' => array(),
				'usuarios'  => array(),
				'posts'     => array(),
			),
			(array) ( $escenario['stores'] ?? array() )
		);
		$caps   = (array) ( $escenario['caps'] ?? array( 'convoca_shifts_manage_turnos' => true ) );
		$post   = (array) ( $escenario['post'] ?? array() );
		$personas = (array) ( $escenario['personas'] ?? array() );

		$script = tempnam( sys_get_temp_dir(), 'convoca_editor_' );
		if ( false === $script ) {
			throw new \RuntimeException( 'No se pudo crear el script temporal.' );
		}

		$codigo = '<?php' . "\n";
		$codigo .= 'require ' . var_export( $bootstrap, true ) . ';' . "\n";
		$codigo .= '$GLOBALS["_wp_stores"] = ' . var_export( $stores, true ) . ';' . "\n";
		$codigo .= '$GLOBALS["_test_caps"] = ' . var_export( $caps, true ) . ';' . "\n";
		$codigo .= '$GLOBALS["_sh_db"] = array();' . "\n";
		if ( ! empty( $escenario['wp_futura'] ) ) {
			$codigo .= '$GLOBALS["_sh_wp_futura"] = true;' . "\n";
		}
		if ( ! empty( $escenario['horas_puerta'] ) ) {
			$codigo .= '$GLOBALS["__horas_puerta"] = true;' . "\n";
		}
		if ( array() !== $personas ) {
			$codigo .= '$GLOBALS["__shifts_filtros"][\Convoca\Shifts\Personas_Asignables::FILTRO] = static function($p, $ctx) { return ' . var_export( $personas, true ) . '; };' . "\n";
		}
		$codigo .= '$_POST = ' . var_export( $post, true ) . ';' . "\n";
		$codigo .= '$resultado = array("error" => null);' . "\n";
		$codigo .= 'register_shutdown_function(function() use (&$resultado) {' . "\n";
		$codigo .= '  $resultado["post_meta"] = $GLOBALS["_wp_stores"]["post_meta"] ?? array();' . "\n";
		$codigo .= '  $resultado["posts"] = $GLOBALS["_wp_stores"]["posts"] ?? array();' . "\n";
		$codigo .= '  $resultado["credit"] = $GLOBALS["__horas_credit"] ?? array();' . "\n";
		$codigo .= '  $resultado["revoke"] = $GLOBALS["__horas_revoke"] ?? array();' . "\n";
		$codigo .= '  echo "\n__RESULTADO__" . json_encode($resultado) . "__FIN__\n";' . "\n";
		$codigo .= '});' . "\n";
		$codigo .= 'try {' . "\n";
		$codigo .= '  ( new \Convoca\Shifts\Convoca_Shifts_Admin_Turno_Editor() )->handle_save();' . "\n";
		$codigo .= '} catch (\Throwable $e) {' . "\n";
		$codigo .= '  $resultado["error"] = $e->getMessage();' . "\n";
		$codigo .= '}' . "\n";

		file_put_contents( $script, $codigo );
		$salida = array();
		$codigo_salida = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' 2>&1', $salida, $codigo_salida );
		unlink( $script );

		$texto = implode( "\n", $salida );
		$inicio = strpos( $texto, '__RESULTADO__' );
		$fin    = strpos( $texto, '__FIN__' );
		if ( false === $inicio || false === $fin || $fin <= $inicio ) {
			throw new \RuntimeException( 'El guardado no devolvió resultado (código ' . $codigo_salida . '): ' . $texto );
		}

		$json = substr( $texto, $inicio + strlen( '__RESULTADO__' ), $fin - $inicio - strlen( '__RESULTADO__' ) );
		$datos = json_decode( $json, true );
		if ( ! is_array( $datos ) ) {
			throw new \RuntimeException( 'JSON inválido del guardado: ' . $json );
		}

		return $datos;
	}
}
