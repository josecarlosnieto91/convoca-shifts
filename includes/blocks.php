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

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue block assets — with robust detection.
 *
 * In the editor: always load (SSR preview needs FullCalendar).
 * In the frontend: load if CST blocks/shortcodes are in content, widgets, or forced via filter.
 */
function convoca_shifts_enqueue_block_assets(): void {
	// Aquí había una rama `is_admin()` que no se ejecutaba nunca: `wp_enqueue_scripts`
	// solo se dispara en el front. El editor recibe los estilos por el `style` del bloque
	// (ver `convoca_shifts_register_blocks()`).

	// Frontend: robust detection.
	if ( convoca_shifts_should_load_assets() ) {
		wp_enqueue_style( 'convoca-shifts-style' );
		wp_enqueue_script( 'convoca-shifts-calendario' );
	}
}
add_action( 'wp_enqueue_scripts', 'Convoca\Shifts\convoca_shifts_enqueue_block_assets' ); // Changed from enqueue_block_assets for better frontend coverage.

/**
 * Robust detection of CST presence in current page.
 * Checks: Force filter, Post blocks, Post shortcodes, Widget shortcodes/blocks.
 *
 * @return mixed
 */
function convoca_shifts_should_load_assets() {
	// 1. Force load via filter.
	if ( apply_filters( 'convoca_shifts_force_enqueue_assets', false ) ) {
		return true;
	}

	// El resultado se calcula una vez por ficha (shifts#81): esto corre en `wp_enqueue_scripts`, en
	// **cada** página del front, y el barrido de widgets leía la opción de cada widget para volver a decir
	// que no. Se guarda en la caché de objetos, no en un `static`, para que se pueda invalidar al guardar.
	$actual = is_singular() ? get_post() : null;
	$clave  = 'convoca_shifts_assets_' . ( $actual ? (int) $actual->ID : 0 );

	$guardado = wp_cache_get( $clave, 'convoca_shifts' );

	if ( false !== $guardado ) {
		return (bool) $guardado;
	}

	$resultado = convoca_shifts_detectar_assets();

	wp_cache_set( $clave, $resultado ? 1 : 0, 'convoca_shifts' );

	return $resultado;
}

/**
 * La detección, separada para poder cachearla.
 *
 * @return bool
 */
function convoca_shifts_detectar_assets(): bool {

	$convoca_shifts_blocks = array(
		'centro-social/calendario',
		'centro-social/boton-apuntarse',
		'centro-social/resumen',
		'centro-social/proximos-turnos',
	);
	// Los shortcodes REALES (registrados en `includes/shortcodes.php`). Antes esta lista
	// llevaba nombres sin prefijo que no existen: `has_shortcode()` devolvía siempre false
	// y una página con `[convoca_calendario]` dependía del encolado tardío del shortcode.
	$convoca_shifts_shortcodes = array(
		'convoca_calendario',
		'convoca_boton_apuntarse',
		'convoca_resumen_turnos',
		'convoca_proximos_turnos',
		'convoca_suscripcion_turnos',
	);

	// 2. Check current post content (blocks and shortcodes).
	if ( is_singular() ) {
		$post = get_post();
		if ( $post ) {
			// Blocks.
			foreach ( $convoca_shifts_blocks as $block_name ) {
				if ( has_block( $block_name, $post ) ) {
					return true;
				}
			}
			// Shortcodes.
			foreach ( $convoca_shifts_shortcodes as $sh ) {
				if ( has_shortcode( $post->post_content, $sh ) ) {
					return true;
				}
			}
		}
	}

	// 3. Check active widgets (Text and Custom HTML).
	// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- wp_get_sidebars_widgets is needed for widget detection.
	$sidebars_widgets = wp_get_sidebars_widgets();
	if ( is_array( $sidebars_widgets ) ) {
		foreach ( $sidebars_widgets as $sidebar_id => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar_id || empty( $widgets ) || ! is_array( $widgets ) ) {
				continue;
			}

			foreach ( $widgets as $widget_id ) {
				$base   = preg_replace( '/-\d+$/', '', $widget_id );
				$num_m  = array();
				$number = preg_match( '/-(\d+)$/', $widget_id, $num_m ) ? (int) $num_m[1] : 0;
				// Una lectura por base, no una por widget (shifts#81). En la caché de objetos y no en un
				// `static`, para que guardar un widget la invalide.
				$clave_opcion     = 'convoca_shifts_widget_' . $base;
				$widget_instances = wp_cache_get( $clave_opcion, 'convoca_shifts' );

				if ( false === $widget_instances ) {
					$widget_instances = get_option( 'widget_' . $base );
					wp_cache_set( $clave_opcion, $widget_instances, 'convoca_shifts' );
				}

				if ( isset( $widget_instances[ $number ] ) ) {
					$instance = $widget_instances[ $number ];
					$content  = '';

					if ( 'text' === $base && isset( $instance['text'] ) ) {
						$content = $instance['text'];
					}
					if ( 'custom_html' === $base && isset( $instance['content'] ) ) {
						$content = $instance['content'];
					}
					if ( 'block' === $base && isset( $instance['content'] ) ) {
						$content = $instance['content'];
					}

					if ( ! empty( $content ) ) {
						// Shortcodes.
						foreach ( $convoca_shifts_shortcodes as $sh ) {
							if ( has_shortcode( $content, $sh ) ) {
								return true;
							}
						}
						// Blocks (strings).
						foreach ( $convoca_shifts_blocks as $bn ) {
							if ( strpos( $content, 'wp:' . $bn ) !== false || strpos( $content, $bn ) !== false ) {
								return true;
							}
						}
					}
				}
			}
		}
	}

	return false;
}

/**
 * Enqueue block editor specific assets (registration)
 */
function convoca_shifts_enqueue_block_editor_assets(): void {
	wp_enqueue_script(
		'convoca-shifts-blocks-js',
		CONVOCA_SHIFTS_URL . 'assets/js/blocks.js',
		array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-components', 'jquery' ),
		CONVOCA_SHIFTS_VERSION,
		true
	);
}
add_action( 'enqueue_block_editor_assets', 'Convoca\Shifts\convoca_shifts_enqueue_block_editor_assets' );

/**
 * Register Gutenberg blocks for Convoca Shifts
 */
function convoca_shifts_register_blocks(): void {

	$common_args = array(
		'apiVersion'    => 3,
		'category'      => 'convoca-turnos',
		'editor_script' => 'convoca-shifts-blocks-js', // This links the JS to the blocks.
		// La previsualización del bloque la pinta el servidor con el mismo markup que el
		// front, así que necesita la misma hoja: sin esto el calendario se veía desnudo
		// en el editor (la rama `is_admin()` de arriba era código muerto).
		'style'         => 'convoca-shifts-style',
	);

	// 1. Calendario.
	register_block_type(
		'centro-social/calendario',
		array_merge(
			$common_args,
			array(
				'render_callback' => 'Convoca\Shifts\convoca_shifts_render_block_calendario',
				'title'           => __( 'CST: Calendario', 'convoca-shifts' ),
				'icon'            => 'calendar-alt',
			)
		)
	);

	// 2. Botón Apuntarse.
	register_block_type(
		'centro-social/boton-apuntarse',
		array_merge(
			$common_args,
			array(
				'render_callback' => 'Convoca\Shifts\convoca_shifts_render_block_boton_apuntarse',
				'title'           => __( 'CST: Botón Apuntarse', 'convoca-shifts' ),
				'icon'            => 'plus-alt',
			)
		)
	);

	// 4. Resumen Turnos.
	register_block_type(
		'centro-social/resumen',
		array_merge(
			$common_args,
			array(
				'render_callback' => 'Convoca\Shifts\convoca_shifts_render_block_resumen',
				'title'           => __( 'CST: Resumen Semanal', 'convoca-shifts' ),
				'icon'            => 'chart-bar',
			)
		)
	);

	// 5. Próximos Turnos (Dynamic with attributes).
	register_block_type(
		'centro-social/proximos-turnos',
		array_merge(
			$common_args,
			array(
				'attributes'      => array(
					'cantidad' => array(
						'type'    => 'number',
						'default' => 5,
					),
				),
				'render_callback' => 'Convoca\Shifts\convoca_shifts_render_block_proximos_turnos',
				'title'           => __( 'CST: Próximos Turnos', 'convoca-shifts' ),
				'icon'            => 'list-view',
			)
		)
	);
}
add_action( 'init', 'Convoca\Shifts\convoca_shifts_register_blocks' );

/**
 * Render Callbacks
 *
 * @return mixed
 */
function convoca_shifts_render_block_calendario() {
	$output = convoca_shifts_calendario_centro();
	// Fail-safe trigger for dynamic loading (Gutenberg/AJAX).
	$output .= '<script>if(window.initCSTCalendar) { window.initCSTCalendar(document); } else if(window.parent && window.parent.initCSTCalendar) { window.parent.initCSTCalendar(document); }</script>';
	return $output;
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_render_block_boton_apuntarse() {
	return convoca_shifts_boton_apuntarse();
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_render_block_resumen() {
	return convoca_shifts_resumen_turnos();
}

/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_render_block_proximos_turnos( mixed $attributes ) {
	return convoca_shifts_proximos_turnos( $attributes );
}
