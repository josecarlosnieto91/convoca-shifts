<?php

/**
 * Convoca Shifts
 *
 * @package    Convoca\Shifts
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Custom list page for centro_turno using WP_List_Table.
 *
 * @package CentroSocialTurnos
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Turnos_List_Page {

	public function __construct() {
		add_action( 'load-edit.php', array( $this, 'redirect_native_list' ) );
		add_filter( 'admin_bar_menu', array( $this, 'customize_admin_bar' ), 80 );
		add_action( 'admin_menu', array( $this, 'register_page' ), 20 );
	}

	/**
	 * Registrar la página personalizada fuera del menú lateral (sin entrada visible).
	 */
	public function register_page(): void {
		add_submenu_page(
			null, // null = página oculta, sin entrada en el menú.
			__( 'Turnos', 'convoca-shifts' ),
			__( 'Turnos', 'convoca-shifts' ),
			'convoca_shifts_manage_turnos',
			'convoca-shifts-turnos-list',
			array( $this, 'render_page' )
		);

		// La página es oculta (padre null), así que WordPress no le pone título y la pestaña salía sin
		// nombre: «‹ Convoca Demo — WordPress». El h1 sí estaba; lo que faltaba era el título del
		// documento. Esto lo completa sin tocar el h1.
		add_filter( 'admin_title', array( $this, 'titulo_documento' ), 10, 2 );
	}

	/**
	 * Título del documento para la pantalla de todos los turnos.
	 *
	 * @param string $admin_title Título completo que ha montado WordPress.
	 * @param string $title       Título de la página.
	 * @return mixed
	 */
	public function titulo_documento( $admin_title, $title ) {
		$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'convoca-shifts-turnos-list' !== $pagina ) {
			return $admin_title;
		}

		return __( 'Todos los Turnos', 'convoca-shifts' ) . $admin_title . $title;
	}

	/**
	 * Redirect from native edit.php?post_type=centro_turno to our custom page.
	 */
	public function redirect_native_list(): void {
		global $typenow;
		if ( $typenow === 'centro_turno' && ! isset( $_GET['page'] ) ) {
			// Se conservan los avisos de la redirección (issue #108): sin esto, crear un turno con
			// Turno Rápido redirigía aquí y el `convoca_shifts_msg=created` se perdía por el camino.
			$destino = admin_url( 'edit.php?post_type=centro_turno&page=convoca-shifts-turnos-list' );
			foreach ( array( 'convoca_shifts_msg', 'convoca_shifts_err' ) as $clave ) {
				if ( isset( $_GET[ $clave ] ) ) {
					$destino = add_query_arg( $clave, sanitize_key( wp_unslash( (string) $_GET[ $clave ] ) ), $destino );
				}
			}
			wp_safe_redirect( $destino );
			exit;
		}
	}

	/**
	 * Fix the admin bar "All Turnos" link.
	 */
	public function customize_admin_bar( \WP_Admin_Bar $wp_admin_bar ): void {
		$node = $wp_admin_bar->get_node( 'edit-post_type-archives' );
		if ( ! $node ) {
			$node = $wp_admin_bar->get_node( 'archive' );
		}
		$list_node = $wp_admin_bar->get_node( 'edit-centro_turno' );
		if ( $list_node instanceof \stdClass ) {
			$list_node->href = admin_url( 'edit.php?post_type=centro_turno&page=convoca-shifts-turnos-list' );
			$wp_admin_bar->add_node( $list_node );
		}
	}

	/**
	 * Render the custom list page.
	 */
	public function render_page(): void {
		$table = new Admin_Turnos_List();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Turnos', 'convoca-shifts' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=centro_turno&page=convoca_shifts_turno_rapido' ) ); ?>" class="convoca-btn convoca-btn-primary" style="margin-left:10px;">
				+ <?php esc_html_e( 'Añadir Turno Rápido', 'convoca-shifts' ); ?>
			</a>
			<hr class="wp-header-end">

			<?php
			// Exportar los turnos a CSV (issue #13). El exportador existía desde hace tiempo
			// —`convoca_shifts_exportar_csv_turnos()`, enganchado a `admin_init`— pero **no tenía botón en
			// ninguna pantalla**: la promesa de la web existía en el código y no había forma de usarla. Va
			// aquí, con su nonce y el mismo nombre de acción que espera el manejador. El campo lleva nombre
			// propio (`convoca_shifts_exportar_nonce`): el `_wpnonce` por defecto duplicaba el id que pinta
			// `WP_List_Table::display()` (shifts#125).
			?>
			<form method="post" action="" style="display:inline-block;margin:0 0 12px;">
				<?php wp_nonce_field( 'convoca_shifts_exportar_csv_action', 'convoca_shifts_exportar_nonce' ); ?>
				<input type="hidden" name="convoca_shifts_action" value="exportar_csv">
				<button type="submit" class="convoca-btn convoca-btn-outline">
					<?php esc_html_e( '📥 Exportar a CSV', 'convoca-shifts' ); ?>
				</button>
			</form>

			<form method="get">
				<input type="hidden" name="post_type" value="centro_turno">
				<input type="hidden" name="page" value="convoca-shifts-turnos-list">
				<?php
				$convoca_busqueda = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
				?>
				<p class="search-box">
					<label class="screen-reader-text" for="search_id"><?php esc_html_e( 'Buscar turno...', 'convoca-shifts' ); ?></label>
					<input type="search" id="search_id" name="s" value="<?php echo esc_attr( $convoca_busqueda ); ?>" aria-label="<?php esc_attr_e( 'Buscar turno...', 'convoca-shifts' ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Buscar turno...', 'convoca-shifts' ); ?></button>
				</p>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}
}
