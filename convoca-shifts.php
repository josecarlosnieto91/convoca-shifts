<?php
/**
 * Plugin Name:       Convoca Shifts
 * Plugin URI:        https://getconvoca.app
 * Description:       Volunteer shift management for community centers.
 * Version: 2.5.69
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Tested up to:      7.2
 * Author:            Jose Carlos Nieto Ramos
 * Author URI:        https://getconvoca.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       convoca-shifts
 * Domain Path:       /languages
 * Requires Plugins:  convoca-core
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load translations.
add_action(
	'init',
	function () {
		wp_set_script_translations( 'convoca-shifts-scripts', 'convoca-shifts', plugin_dir_path( __FILE__ ) . 'languages/' );
		load_plugin_textdomain( 'convoca-shifts', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

if ( ! defined( 'CONVOCA_SHIFTS_DIR' ) ) {
	define( 'CONVOCA_SHIFTS_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_SHIFTS_URL' ) ) {
	define( 'CONVOCA_SHIFTS_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_SHIFTS_VERSION' ) ) {
	// Version del PLUGIN: es el cache-buster de los assets. Se deriva de la cabecera, como en el resto
	// del ecosistema. Estuvo clavada en 2.5.10 hasta la 2.5.22, asi que durante doce releases los assets
	// se sirvieron con ?ver=2.5.10 y los navegadores guardaban JS/CSS viejos bajo esa misma URL.
	$convoca_shifts_header = get_file_data( __FILE__, array( 'Version' => 'Version' ), 'plugin' );
	define( 'CONVOCA_SHIFTS_VERSION', ! empty( $convoca_shifts_header['Version'] ) ? $convoca_shifts_header['Version'] : '2.5.23' );
}
// Capacidades POR ENTRADA del CPT de turnos. Van con nombre propio porque WordPress las mete en
// `$post_type_meta_caps`, y una capacidad global metida ahí devuelve `do_not_allow` en cualquier
// comprobación sin id de entrada (el menú, el listado): el administrador recibía 403 (shifts#91).
if ( ! defined( 'CONVOCA_SHIFTS_CAP_EDIT_TURNO' ) ) {
	define( 'CONVOCA_SHIFTS_CAP_EDIT_TURNO', 'convoca_edit_turno' );
}
if ( ! defined( 'CONVOCA_SHIFTS_CAP_READ_TURNO' ) ) {
	define( 'CONVOCA_SHIFTS_CAP_READ_TURNO', 'convoca_read_turno' );
}
if ( ! defined( 'CONVOCA_SHIFTS_CAP_DELETE_TURNO' ) ) {
	define( 'CONVOCA_SHIFTS_CAP_DELETE_TURNO', 'convoca_delete_turno' );
}

if ( ! defined( 'CONVOCA_SHIFTS_DB_VERSION' ) ) {
	// Version de la BASE DE DATOS: el fingerprint que Convoca_Shifts_Upgrade_Manager compara contra la
	// opcion guardada para decidir que migraciones corren. Va SEPARADA de la del plugin porque no
	// significan lo mismo (en gateway ya son dos constantes): la del plugin sube en cada release, esta
	// solo cuando cambian las migraciones. Aqui queda el valor que tenia la constante unica (2.5.10) para
	// no disparar ninguna migracion que no tocaba.
	define( 'CONVOCA_SHIFTS_DB_VERSION', '2.5.56' );
}

/* ── Composer autoload ─────────────────────────────── */
$composer_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
	require_once $composer_autoload;
}

/*
 * ── Convoca Core, antes que nada ────────────────────────
 *
 * Esta comprobación estaba **al final** del arranque (shifts#77): se cargaban los dieciocho `require`, se
 * llamaban `Ical::init()` e `Importador::init()` y solo entonces se miraba si Core existe. Sin Core, esos
 * `init()` alcanzaban clases que no están —`\\Convoca\\Core\\Mailer` en la ruta de apuntarse, por ejemplo—
 * después de haber confirmado la asignación.
 *
 * Va antes de los `require` para que el plugin, sin su dependencia, no ejecute nada.
 */
if ( ! class_exists( '\\Convoca\\Core\\Utils' ) ) {
	add_action(
		'admin_notices',
		function (): void {
			printf(
				'<div class="notice notice-error"><p><strong>Convoca Shifts:</strong> Este plugin requiere el plugin <strong>Convoca Core</strong> activo.</p></div>'
			);
		}
	);
	return;
}

// Includes.
require_once CONVOCA_SHIFTS_DIR . 'includes/ical.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/privacidad-registro.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/importador.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/horario.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/duracion.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/semana-tipo.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/class-personas-asignables.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/cpt-turno.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/rest-api.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/shortcodes.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/admin-approval.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/admin-turno-rapido.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/admin-estadisticas.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/admin-settings.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/class-admin-turno-editor.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/class-admin-turnos-list.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/class-admin-turnos-list-page.php';
// El feed de calendario vive en la WEB, no en el panel: quien lo pide es el calendario del voluntario,
// desde fuera (issue #13). Puesto dentro de `is_admin()` no se registra nunca en la portada y la dirección
// devuelve la página normal.
Ical::init();

// Importación de plantillas: la página es de administración, pero el enganche no estorba fuera y así la
// subida se atiende siempre (issue #13).
Importador::init();

if ( is_admin() ) {
	new Convoca_Shifts_Admin_Turno_Editor();
	new Admin_Turnos_List_Page();
	Admin_Auditoria_Horas::init();
}
require_once CONVOCA_SHIFTS_DIR . 'includes/cron.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/widgets.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/blocks.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/Admin_Auditoria_Horas.php';

/*
── Convoca Core fallback ──────────────────────────
*/
// Core classes auto-loaded via Convoca Core's Composer PSR-4



/* ── Enqueue Styles ──────────────────────────────────── */
add_action(
	'admin_enqueue_scripts',
	function ( string $hook ): void {
		wp_register_style( 'convoca-shifts-style', CONVOCA_SHIFTS_URL . 'assets/css/estilo.css', array( 'convoca-core' ), CONVOCA_SHIFTS_VERSION );
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->post_type, array( 'centro_turno' ), true ) ) {
			wp_enqueue_style( 'convoca-shifts-style' );
		}
		if ( strpos( $hook, 'convoca_shifts_' ) !== false || strpos( $hook, 'centro_turno' ) !== false ) {
			wp_enqueue_style( 'convoca-shifts-style' );
		}
	}
);

// Clase en el <body> de las pantallas del plugin (issue #113): las reglas de reflujo para móvil
// de `estilo.css` se cuelgan de `body.convoca-shifts-admin` para no tocar nada fuera del plugin.
add_filter(
	'admin_body_class',
	function ( $classes ): string {
		$screen = get_current_screen();
		$clase  = ( $screen && ( 'centro_turno' === $screen->post_type || false !== strpos( (string) $screen->id, 'convoca' ) ) );
		if ( $clase && false === strpos( (string) $classes, 'convoca-shifts-admin' ) ) {
			$classes = trim( (string) $classes . ' convoca-shifts-admin' );
		}
		return (string) $classes;
	}
);


// PSR-4 autoloading handled by Composer (vendor/autoload.php)

/* ── Activation Hook ──────────────────────────────────────── */

/**
 * Activation hook
 */
register_activation_hook( __FILE__, 'Convoca\Shifts\convoca_shifts_activate_plugin' );
function convoca_shifts_activate_plugin(): void {
	convoca_shifts_register_cpt_centro_turno();
	convoca_shifts_create_log_table();
	flush_rewrite_rules();
	convoca_shifts_schedule_cron();

	// Los roles de personas son vocabulario del PRODUCTO y los crea Convoca Core
	// (`Capabilities::crear_roles()`). Shifts no los crea ni les añade capacidades: hacerlo era proveer
	// funcionalidad de otro plugin, y además fabricaba el rol que permitía asignar gente a los turnos en
	// sitios donde no hay gestión de personas. Quién puede asignarse lo dice
	// `Personas_Asignables`, cuyo valor por defecto es vacío.
}

function convoca_shifts_create_log_table(): void {
	global $wpdb;
	$table_name      = $wpdb->prefix . 'convoca_shifts_activity_log';
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        turno_id bigint(20) NOT NULL,
        action varchar(50) NOT NULL,
        data longtext DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
        PRIMARY KEY  (id),
        KEY user_id (user_id),
        KEY action (action),
        KEY created_at (created_at)
    ) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
}

/**
 * Log an activity to the custom table.
 */
function convoca_shifts_log_activity( mixed $user_id, mixed $turno_id, mixed $action, mixed $data = array() ): void {
	global $wpdb;
	$table_name = $wpdb->prefix . 'convoca_shifts_activity_log';

	// Cache existence of table to avoid SHOW TABLES on every log.
	if ( false === get_transient( 'convoca_shifts_log_table_exists' ) ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			convoca_shifts_create_log_table();
		}
		set_transient( 'convoca_shifts_log_table_exists', 1, DAY_IN_SECONDS );
	}

	$wpdb->insert(
		$table_name,
		array(
			'user_id'    => $user_id,
			'turno_id'   => $turno_id,
			'action'     => $action,
			'data'       => ! empty( $data ) ? wp_json_encode( $data ) : null,
			'created_at' => current_time( 'mysql' ),
		)
	);
}

/**
 * Deactivation hook
 */
register_deactivation_hook( __FILE__, 'Convoca\Shifts\convoca_shifts_deactivate_plugin' );
function convoca_shifts_deactivate_plugin(): void {
	convoca_shifts_clear_cron();
}

/**
 * Helper: Format a timestamp to Spanish readable date (locale-independent).
 *
 * @param int $timestamp Unix timestamp.
 * @return string Date formatted as "lunes 5 de mayo a las 14:00"
 */
function convoca_shifts_fecha_legible( int $timestamp ): string {
	static $dias  = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
	static $meses = array( '', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );

	$dia_semana = $dias[ (int) wp_date( 'w', $timestamp ) ];
	$dia_mes    = (int) wp_date( 'j', $timestamp );
	$mes        = $meses[ (int) wp_date( 'n', $timestamp ) ];
	$hora       = wp_date( 'H:i', $timestamp );

	return "$dia_semana $dia_mes de $mes a las $hora";
}

/**
 * Helper: Short Spanish date (day + month).
 *
 * @param int $timestamp Unix timestamp.
 * @return string e.g. "lunes 5 de mayo"
 */
function convoca_shifts_fecha_corta( int $timestamp ): string {
	static $dias  = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
	static $meses = array( '', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );

	$dia_semana = $dias[ (int) wp_date( 'w', $timestamp ) ];
	$dia_mes    = (int) wp_date( 'j', $timestamp );
	$mes        = $meses[ (int) wp_date( 'n', $timestamp ) ];

	return "$dia_semana $dia_mes de $mes";
}

require_once CONVOCA_SHIFTS_DIR . 'includes/No_Show_Manager.php';
require_once CONVOCA_SHIFTS_DIR . 'includes/Convoca_Shifts_Upgrade_Manager.php';

/**
 * Initialize Upgrade Manager
 */
add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( '\\Convoca\\Shifts\\Convoca_Shifts_Upgrade_Manager' ) ) {
			$upgrade_manager = new \Convoca\Shifts\Convoca_Shifts_Upgrade_Manager();
			$upgrade_manager->init();
		}
	},
	20
); // Priority 20 to ensure common is loaded.

/**
 * Admin notice if the required role is missing
 */
add_action( 'admin_notices', 'Convoca\Shifts\convoca_shifts_check_required_role' );
function convoca_shifts_check_required_role(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Allow user to dismiss this notice for 7 days.
	$dismissed = get_user_meta( get_current_user_id(), '_convoca_shifts_role_notice_dismissed', true );
	if ( $dismissed && time() - (int) $dismissed < DAY_IN_SECONDS * 7 ) {
		return;
	}

	if ( ! get_role( 'voluntario_aprobado' ) ) {
		?>
		<div class="convoca-alert convoca-alert--warning" style="display:block;margin-bottom:20px;">
			<p><strong><?php esc_html_e( 'Atención:', 'convoca-shifts' ); ?></strong> <?php esc_html_e( 'El rol "Voluntario Aprobado" no existe. Lo crea Convoca Core al cargar: comprueba que esté activo y actualizado.', 'convoca-shifts' ); ?>
			<?php
			// El enlace lleva nonce (shifts#85): el manejador hace `check_admin_referer`, así que sin él
			// el botón de cerrar respondía «el enlace ha caducado» y el aviso no se podía quitar nunca.
			// Y el `<strong>` va fuera del `esc_html_e`, que lo pintaba como texto literal.
			$convoca_dismiss = wp_nonce_url(
				add_query_arg( 'convoca_shifts_dismiss_role_notice', '1' ),
				'convoca_shifts_dismiss_role_notice'
			);
			?>
			<a href="<?php echo esc_url( $convoca_dismiss ); ?>" style="float:right;text-decoration:none;color:#646970;">✕</a></p>
		</div>
		<?php
	}
}

// Handle notice dismissal.
add_action(
	'admin_init',
	function () {
		if ( isset( $_GET['convoca_shifts_dismiss_role_notice'] ) && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'convoca_shifts_dismiss_role_notice' );
			update_user_meta( get_current_user_id(), '_convoca_shifts_role_notice_dismissed', time() );
			wp_safe_redirect( remove_query_arg( array( 'convoca_shifts_dismiss_role_notice', '_wpnonce' ) ) );
			exit;
		}
	}
);

/*
 * Diagnóstico compartido: Turnos aporta sus comprobaciones a la página Salud del núcleo.
 */
add_filter( 'convoca_system_checks', '\Convoca\Shifts\convoca_shifts_aportar_checks', 10, 2 );
