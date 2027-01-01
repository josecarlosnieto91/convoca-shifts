<?php
/**
 * Integration tests for CPT_Turno — shift management (con WordPress real).
 *
 * Cada caso que necesita WordPress lo exige de verdad: si el entorno no está montado, el caso se
 * declara saltado con el motivo «WordPress real no cargado» y el CI hace fallar el job (issue #100).
 * Con `CONVOCA_WP_ROOT` apuntando al entorno de `bin/instalar-entorno-integracion.sh`, el plugin está
 * activo y estas comprobaciones se ejecutan contra el CPT, la taxonomía, las rutas REST y la tabla.
 */

namespace Convoca\Shifts\Tests;

class CPTTurnoIntegrationTest extends \PHPUnit\Framework\TestCase
{
    /** Los includes definen funciones sueltas: sin cargarlos, function_exists da false. */
    private static function cargar_includes(): void
    {
        static $hecho = false;
        if ($hecho) { return; }
        foreach (['admin-approval.php', 'rest-api.php'] as $f) {
            $ruta = dirname(__DIR__, 2) . '/includes/' . $f;
            if (file_exists($ruta)) { require_once $ruta; }
        }
        $hecho = true;
    }

    /** ¿Está WordPress cargado de verdad (y no los dobles de la suite unitaria)? */
    private static function wordpress_real(): bool
    {
        return defined('WPINC') && function_exists('post_type_exists') && function_exists('rest_get_server');
    }

    private function exigir_wordpress(): void
    {
        if (!self::wordpress_real()) {
            $this->markTestSkipped('WordPress real no cargado: monta el entorno con bin/instalar-entorno-integracion.sh y CONVOCA_WP_ROOT (issue #100).');
        }
    }

    public function test_class_exists(): void
    {
        self::cargar_includes();
        $this->assertTrue(function_exists('Convoca\\Shifts\\convoca_shifts_register_rest_routes'));
    }

    public function test_wordpress_real_cargado(): void
    {
        $this->exigir_wordpress();
        $this->assertTrue(defined('ABSPATH'));
        $this->assertTrue(function_exists('wp_load_alloptions'));
    }

    public function test_cpt_turno_registered(): void
    {
        $this->exigir_wordpress();
        $this->assertTrue(post_type_exists('centro_turno'), 'el CPT centro_turno está registrado con el plugin activo');
        $this->assertTrue(taxonomy_exists('convoca_shifts_actividad'), 'la taxonomía de actividades está registrada');
    }

    public function test_rest_routes_registered(): void
    {
        $this->exigir_wordpress();
        $routes = rest_get_server()->get_routes();
        $this->assertArrayHasKey('/convoca-shifts/v1/turnos', $routes);
        $this->assertArrayHasKey('/convoca-shifts/v1/turnos/(?P<id>\\d+)/apuntarse', $routes);
        $this->assertArrayHasKey('/convoca-shifts/v1/turnos/apuntarse-proximo', $routes);
        $this->assertArrayHasKey('/convoca-shifts/v1/turnos/proximo-libre', $routes);
    }

    public function test_activacion_crea_la_tabla_del_registro(): void
    {
        $this->exigir_wordpress();
        global $wpdb;
        $tabla      = $wpdb->prefix . 'convoca_shifts_activity_log';
        $encontrada = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tabla));
        $this->assertSame($tabla, $encontrada, 'la tabla del registro se crea al activar');
    }

    public function test_volunteer_lifecycle_listeners_exist(): void
    {
        self::cargar_includes();
        // admin-approval.php defines volunteer lifecycle listeners (UI moved to Convoca Members).
        $this->assertTrue(function_exists('Convoca\\Shifts\\convoca_shifts_on_volunteer_approved'));
        $this->assertTrue(function_exists('Convoca\\Shifts\\convoca_shifts_on_volunteer_revoked'));
    }
}
