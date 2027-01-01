<?php
/**
 * La matriz de CI cubre las versiones de PHP del ecosistema (issue #101).
 *
 * El plugin declara `Requires PHP: 8.2`, Convoca Enroll exige 8.4 y el entorno de desarrollo corre 8.5:
 * si la matriz solo ejecuta 8.2 y 8.3, la compatibilidad con lo que de verdad se despliega no se vigila.
 *
 * @package Convoca\Shifts\Tests
 */

namespace Convoca\Shifts\Tests;

use PHPUnit\Framework\TestCase;

final class MatrizPhpCiTest extends TestCase {

	private function ci(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/.github/workflows/ci.yml' );
	}

	public function test_la_matriz_incluye_84_y_85(): void {
		$ci = $this->ci();

		$this->assertMatchesRegularExpression( "/php:\s*\[[^\]]*'8\.4'[^\]]*\]/", $ci, 'PHP 8.4 tiene que estar en la matriz de tests' );
		$this->assertMatchesRegularExpression( "/php:\s*\[[^\]]*'8\.5'[^\]]*\]/", $ci, 'PHP 8.5 tiene que estar en la matriz de tests' );
	}
}
