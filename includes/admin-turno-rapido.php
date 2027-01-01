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
 * Quick Turno Addition Interface (Backend Calendar).
 *
 * @package CentroSocialTurnos
 */

namespace Convoca\Shifts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'Convoca\Shifts\convoca_shifts_add_turno_rapido_menu', 1 );
function convoca_shifts_add_turno_rapido_menu(): void {
	// 1. Add our custom page.
	add_submenu_page(
		'edit.php?post_type=centro_turno',
		__( 'Añadir Turno Rápido', 'convoca-shifts' ),
		__( 'Añadir Turno Rápido', 'convoca-shifts' ),
		'convoca_shifts_manage_turnos',
		'convoca_shifts_turno_rapido',
		'Convoca\\Shifts\\convoca_shifts_turno_rapido_page'
	);

	// 2. Remove the standard "Add New" submenu to avoid confusion.
	remove_submenu_page( 'edit.php?post_type=centro_turno', 'post-new.php?post_type=centro_turno' );
}

/**
 * Filter admin URLs to point "Add New" links to our custom page.
 * This affects the button next to the title in the list and the admin bar.
 */
add_filter( 'admin_url', 'Convoca\Shifts\convoca_shifts_redirect_add_new_url', 10, 2 );
/**
 * Documentación del método.
 *
 * @return mixed
 */
function convoca_shifts_redirect_add_new_url( mixed $url, mixed $path ) {
	if ( $path === 'post-new.php?post_type=centro_turno' ) {
		return admin_url( 'admin.php?page=convoca_shifts_turno_rapido' );
	}
	return $url;
}

/**
 * Force redirect if anyone accesses the standard post-new.php page directly via URL.
 */
add_action( 'admin_init', 'Convoca\Shifts\convoca_shifts_force_redirect_standard_editor' );
function convoca_shifts_force_redirect_standard_editor(): void {
	global $pagenow;
	if ( $pagenow === 'post-new.php' && isset( $_GET['post_type'] ) && $_GET['post_type'] === 'centro_turno' ) {
		wp_safe_redirect( admin_url( 'admin.php?page=convoca_shifts_turno_rapido' ) );
		exit;
	}
}

/**
 * Valida los datos del alta rápida en servidor (issue #99).
 *
 * @param string $date    Fecha Y-m-d.
 * @param string $h_start Hora inicio H:i.
 * @param string $h_end   Hora fin H:i.
 * @param string $estado  Estado del turno.
 * @return string|null Código de error, o null si los datos valen.
 */
function convoca_shifts_quick_add_validar( string $date, string $h_start, string $h_end, string $estado ): ?string {
	if ( ! in_array( $estado, array( 'abierto_disponible', 'abierto_ocupado', 'cerrado' ), true ) ) {
		return 'estado_invalido';
	}

	$fecha_valida = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date );
	if ( $fecha_valida ) {
		$dt           = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$fecha_valida = false !== $dt && $dt->format( 'Y-m-d' ) === $date;
	}
	if ( ! $fecha_valida ) {
		return 'fecha_invalida';
	}

	$hora_valida = static fn( string $hora ): bool => 1 === preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora );
	if ( ! $hora_valida( $h_start ) || ! $hora_valida( $h_end ) ) {
		return 'hora_invalida';
	}

	return null;
}

/**
 * Redirige con un código de error del alta rápida y corta (issue #99).
 *
 * @param string $codigo Código de error (se sanea; nunca es texto libre de la URL).
 * @return void
 */
function convoca_shifts_quick_add_redir_error( string $codigo ): void {
	wp_safe_redirect( admin_url( 'edit.php?post_type=centro_turno&convoca_shifts_msg=error&convoca_shifts_err=' . rawurlencode( $codigo ) ) );
	exit;
}

/**
 * Código de error si `convoca_shifts_insert_turno()` no creó el turno, o null si lo creó.
 *
 * @param mixed $post_id Resultado de `convoca_shifts_insert_turno()`.
 * @return string|null
 */
function convoca_shifts_quick_add_codigo_error( $post_id ): ?string {
	if ( is_wp_error( $post_id ) ) {
		return (string) $post_id->get_error_code();
	}
	return $post_id ? null : 'db_insert_error';
}

/**
 * Registra el alta rápida y vuelve al listado con el aviso de éxito.
 *
 * @param int    $post_id  Turno creado.
 * @param string $date     Fecha.
 * @param string $h_start  Hora de inicio.
 * @param string $h_end    Hora de fin.
 * @return void
 */
function convoca_shifts_quick_add_tras_crear( int $post_id, string $date, string $h_start, string $h_end ): void {
	convoca_shifts_log_activity( get_current_user_id(), $post_id, 'turno_creado', array( 'origen' => 'admin_rapido' ) );
	\Convoca\Core\Logger::info( "Turno rápido creado para el día $date ($h_start - $h_end)", 'Turnos', $post_id );
	wp_safe_redirect( admin_url( 'edit.php?post_type=centro_turno&convoca_shifts_msg=created' ) );
	exit;
}

/**
 * Handle the form submission for Quick Add Turno via admin-post.php.
 */
add_action( 'admin_post_convoca_shifts_quick_add_turno', 'Convoca\Shifts\convoca_shifts_process_quick_add_turno' );
function convoca_shifts_process_quick_add_turno(): void {
	if ( ! isset( $_POST['convoca_shifts_quick_add_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['convoca_shifts_quick_add_nonce'] ), 'convoca_shifts_quick_add_action' ) ) {
		convoca_shifts_quick_add_redir_error( 'nonce' );
	}

	if ( ! current_user_can( 'convoca_shifts_manage_turnos' ) ) {
		wp_die( esc_html__( 'No tienes permisos para realizar esta acción.', 'convoca-shifts' ) );
	}

	$date    = sanitize_text_field( wp_unslash( $_POST['convoca_shifts_date'] ?? '' ) );
	$h_start = sanitize_text_field( wp_unslash( $_POST['convoca_shifts_h_start'] ?? '' ) );
	$h_end   = sanitize_text_field( wp_unslash( $_POST['convoca_shifts_h_end'] ?? '' ) );
	$estado  = sanitize_text_field( wp_unslash( $_POST['convoca_shifts_estado'] ?? '' ) );
	$apoyo   = isset( $_POST['convoca_shifts_apoyo'] ) ? 1 : 0;

	$error = convoca_shifts_quick_add_validar( $date, $h_start, $h_end, $estado );
	if ( null !== $error ) {
		convoca_shifts_quick_add_redir_error( $error );
	}

	$post_id = convoca_shifts_insert_turno(
		array(
			'date'           => $date,
			'h_start'        => $h_start,
			'h_end'          => $h_end,
			'estado'         => $estado,
			'necesita_apoyo' => $apoyo,
		)
	);

	// `convoca_shifts_insert_turno()` devuelve 0 cuando `wp_insert_post()` falla (issue #99): antes el
	// `! is_wp_error()` daba por bueno el 0, registraba actividad sobre el turno 0 y anunciaba éxito.
	$codigo = convoca_shifts_quick_add_codigo_error( $post_id );
	if ( null !== $codigo ) {
		// El **código**, no el mensaje (shifts#83): un texto libre en la URL se puede sustituir desde fuera
		// y el panel lo pintaba con el aspecto de la aplicación.
		convoca_shifts_quick_add_redir_error( $codigo );
	}

	convoca_shifts_quick_add_tras_crear( (int) $post_id, $date, $h_start, $h_end );
}

/**
 * Handle success message in the main list.
 */
add_action( 'admin_notices', 'Convoca\Shifts\convoca_shifts_turno_rapido_notices' );
function convoca_shifts_turno_rapido_notices(): void {
	$screen = get_current_screen();
	// El listado propio también recibe el aviso (issue #108): la redirección del listado nativo
	// conserva la query y esta pantalla es la que se ve al crear con Turno Rápido.
	$pantallas = array( 'edit-centro_turno', 'centro_turno_page_convoca-shifts-turnos-list' );
	if ( $screen && in_array( $screen->id, $pantallas, true ) && isset( $_GET['convoca_shifts_msg'] ) ) {
		if ( $_GET['convoca_shifts_msg'] === 'created' ) {
			echo '<div class="convoca-alert convoca-alert--success" style="display:block;margin-bottom:20px;"><p>' . esc_html__( 'Turno creado correctamente.', 'convoca-shifts' ) . '</p></div>';
		} elseif ( $_GET['convoca_shifts_msg'] === 'error' ) {
			// Se traduce un **código**, no se pinta lo que traiga la URL (shifts#83). Cualquiera podía
			// mandar un enlace con `convoca_shifts_err=Tu sesión ha caducado, llama al 900…` y el panel lo
			// mostraba como aviso de la aplicación.
			$codigo = isset( $_GET['convoca_shifts_err'] ) ? sanitize_key( wp_unslash( $_GET['convoca_shifts_err'] ) ) : '';

			$mensajes = array(
				'nonce'            => __( 'La sesión ha caducado. Vuelve a intentarlo.', 'convoca-shifts' ),
				'empty_content'    => __( 'Faltan datos del turno.', 'convoca-shifts' ),
				'estado_invalido'  => __( 'El estado del turno no es válido.', 'convoca-shifts' ),
				'fecha_invalida'   => __( 'La fecha del turno no es válida.', 'convoca-shifts' ),
				'hora_invalida'    => __( 'La hora del turno no es válida.', 'convoca-shifts' ),
				'db_insert_error'  => __( 'No se ha podido guardar el turno en la base de datos. Vuelve a intentarlo; si se repite, avisa a quien mantiene el sistema.', 'convoca-shifts' ),
			);

			$err = $mensajes[ $codigo ] ?? __( 'No se ha podido crear el turno. Vuelve a intentarlo; si se repite, avisa a quien mantiene el sistema.', 'convoca-shifts' );

			echo '<div class="convoca-alert convoca-alert--danger" style="display:block;margin-bottom:20px;"><p><strong>Error:</strong> ' . esc_html( $err ) . '</p></div>';
		}
	}
}

/**
 * Render the Quick Add page.
 */
function convoca_shifts_turno_rapido_page(): void {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Añadir Turno Rápido', 'convoca-shifts' ); ?></h1>
		<div class="convoca-alert convoca-alert--info" style="display:block;margin-bottom:20px;">
			<p><?php esc_html_e( 'Selecciona un día en el calendario para crear un turno sin pasar por la pantalla de edición estándar.', 'convoca-shifts' ); ?></p>
		</div>

		<div id="convoca-shifts-admin-calendar-container" class="card" style="padding: 20px; max-width: 800px;">
<div id="convoca-shifts-calendar-controls" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
					<button type="button" id="convoca-shifts-prev-month" class="convoca-btn convoca-btn-outline">&laquo; Mes anterior</button>
					<h2 id="convoca-shifts-calendar-month-year" style="margin:0;"></h2>
					<button type="button" id="convoca-shifts-next-month" class="convoca-btn convoca-btn-outline">Mes siguiente &raquo;</button>
				</div>
			<div id="convoca-shifts-calendar-grid"></div>
		</div>

		</div>
		<?php
		add_action( 'admin_footer', 'Convoca\Shifts\convoca_shifts_render_quick_add_modal' );
		?>
</div>
		<?php
		add_action( 'admin_footer', 'Convoca\Shifts\convoca_shifts_render_quick_add_modal' );
		?>
	</div>

	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const grid = document.getElementById('convoca-shifts-calendar-grid');
		const monthYearLabel = document.getElementById('convoca-shifts-calendar-month-year');
		const modal = document.getElementById('convoca-shifts-quick-modal');
		const closeBtn = modal.querySelector('.convoca-shifts-close');
		const cancelBtn = modal.querySelector('.convoca-shifts-cancel-btn');
		const dateInput = document.getElementById('convoca_shifts_modal_date');
		const modalTitle = document.getElementById('convoca-shifts-modal-title');
		const restUrl = '<?php echo esc_url_raw( rest_url( 'convoca-shifts/v1/turnos' ) ); ?>';
		const restNonce = '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>';

		let viewDate = new Date();
		viewDate.setDate(1);
		let turnosPorDia = {};
		let ultimoDisparador = null;

		const monthNames = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"];

		function etiquetaDia(dateObj) {
			return 'Crear turno el ' + dateObj.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
		}

		function cargarTurnosDelMes(year, month) {
			const mm = String(month + 1).padStart(2, '0');
			const ultimoDia = new Date(year, month + 1, 0).getDate();
			const inicio = `${year}-${mm}-01T00:00:00`;
			const fin = `${year}-${mm}-${String(ultimoDia).padStart(2, '0')}T23:59:59`;
			turnosPorDia = {};
			grid.querySelectorAll('.convoca-shifts-day-content').forEach(c => { c.textContent = ''; });
			fetch(restUrl + '?start=' + encodeURIComponent(inicio) + '&end=' + encodeURIComponent(fin), {
				headers: { 'X-WP-Nonce': restNonce },
				credentials: 'same-origin'
			})
				.then(function(r) { return r.ok ? r.json() : []; })
				.then(function(eventos) {
					(Array.isArray(eventos) ? eventos : []).forEach(function(ev) {
						const dia = String(ev.start || '').slice(0, 10);
						const hora = String(ev.start || '').slice(11, 16);
						if (!turnosPorDia[dia]) { turnosPorDia[dia] = []; }
						turnosPorDia[dia].push(hora);
						const celda = grid.querySelector('[data-date="' + dia + '"] .convoca-shifts-day-content');
						if (celda) {
							const chip = document.createElement('span');
							chip.className = 'convoca-shifts-day-turno';
							chip.textContent = (hora ? hora + ' ' : '') + (ev.title || '');
							celda.appendChild(chip);
						}
					});
				})
				.catch(function() {});
		}

		function primerControlVisible() {
			// Issue #106: el modal enfocaba `#fe_h_start`, que vive en un bloque oculto hasta elegir
			// «Personalizado»; el foco se quedaba fuera y Escape/Tab no funcionaban. Se filtra por
			// visibilidad real (offsetWidth/Height) y se cae a la X si no hubiera más.
			const candidatos = modal.querySelectorAll('select:not([disabled]), input:not([disabled]):not([type="hidden"]), button:not([disabled]), a[href]');
			for (let i = 0; i < candidatos.length; i++) {
				const el = candidatos[i];
				if (el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0) { return el; }
			}
			return null;
		}

		function abrirModalPara(btn) {
			ultimoDisparador = btn;
			grid.querySelectorAll('.convoca-shifts-day-btn[aria-pressed="true"]').forEach(b => b.removeAttribute('aria-pressed'));
			btn.setAttribute('aria-pressed', 'true');
			const date = btn.dataset.date;
			dateInput.value = date;
			const d = new Date(date + 'T00:00:00');
			modalTitle.innerText = `Añadir Turno: ${d.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}`;

			document.querySelectorAll('.convoca-shifts-preset-btn').forEach(b => b.classList.remove('active'));
			const morningBtn = document.querySelector('.convoca-shifts-preset-btn[data-start="10:00"]');
			if (morningBtn) { morningBtn.classList.add('active'); }

			document.getElementById('convoca-shifts-custom-time-fields').style.display = 'none';
			document.getElementById('fe_h_start').value = '10:00';
			document.getElementById('fe_h_end').value = '13:00';

			modal.classList.add('is-active');
			const primero = primerControlVisible();
			if (primero) { primero.focus(); }
		}

		function renderCalendar() {
			const month = viewDate.getMonth();
			const year = viewDate.getFullYear();
			monthYearLabel.innerText = `${monthNames[month]} ${year}`;

			let html = `<table><caption class="screen-reader-text">Calendario de turnos de ${monthNames[month]} ${year}</caption><thead><tr>`;
			['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'].forEach(d => html += `<th scope="col">${d}</th>`);
			html += '</tr></thead><tbody><tr>';

			const firstDay = (new Date(year, month, 1).getDay() + 6) % 7; // Monday start.
			const daysInMonth = new Date(year, month + 1, 0).getDate();

			const today = new Date();
			today.setHours(0, 0, 0, 0);
			const todayTime = today.getTime();

			for (let i = 0; i < firstDay; i++) {
				html += '<td class="convoca-shifts-empty"></td>';
			}

			for (let day = 1; day <= daysInMonth; day++) {
				if ((day + firstDay - 1) % 7 === 0 && day > 1) html += '<tr>';

				const dateObj = new Date(year, month, day);
				dateObj.setHours(0, 0, 0, 0);
				const dateTime = dateObj.getTime();

				const dateStr = `${year}-${String(month+1).padStart(2,'0')}-${String(day).padStart(2,'0')}`;

				let classes = [];
				const isToday = dateTime === todayTime;
				const isPast = dateTime < todayTime;
				const isFuture = dateTime > todayTime;
				const isWeekend = (dateObj.getDay() === 0 || dateObj.getDay() === 6); // 0=Sun, 6=Sat

				if (isToday) classes.push('convoca-shifts-today');
				else if (isPast) classes.push('convoca-shifts-past-day');
				else if (isFuture) classes.push('convoca-shifts-future-day');

				if (isWeekend) classes.push('convoca-shifts-weekend');

				const isClickable = isToday || isFuture;
				// El nombre accesible del día va como texto oculto DENTRO del botón (issue #123): así
				// incluye también el número y los turnos que se pintan después, y axe no marca
				// `label-content-name-mismatch` (WCAG 2.5.3). Antes era un `aria-label` fijo que no
				// contenía el texto visible.
				const contenido = `<span class="screen-reader-text">${etiquetaDia(dateObj)}</span><span class="convoca-shifts-day-num">${day}</span><span class="convoca-shifts-day-content"></span>`;

				if (isClickable) {
					html += `<td class="${classes.join(' ')}" data-date="${dateStr}"><button type="button" class="convoca-shifts-day-btn" data-date="${dateStr}" aria-pressed="false">${contenido}</button></td>`;
				} else {
					html += `<td class="${classes.join(' ')}" data-date="${dateStr}"><span class="convoca-shifts-day-btn convoca-shifts-day-btn--disabled" aria-disabled="true">${contenido}</span></td>`;
				}

				if ((day + firstDay) % 7 === 0) html += '</tr>';
			}

			html += '</tbody></table>';
			grid.innerHTML = html;

			grid.querySelectorAll('button.convoca-shifts-day-btn').forEach(btn => {
				btn.addEventListener('click', function() { abrirModalPara(this); });
			});

			cargarTurnosDelMes(year, month);
		}

		// Preset logic (Admin): se engancha una vez, no en cada repintado del mes.
		document.querySelectorAll('.convoca-shifts-preset-btn').forEach(btn => {
			btn.addEventListener('click', function() {
				document.querySelectorAll('.convoca-shifts-preset-btn').forEach(b => b.classList.remove('active'));
				this.classList.add('active');

				const isCustom = this.dataset.custom;
				const customFields = document.getElementById('convoca-shifts-custom-time-fields');
				if (isCustom) {
					customFields.style.display = 'block';
				} else {
					customFields.style.display = 'none';
					let start = this.dataset.start;
					let end = this.dataset.end;
					const limitOpen = '<?php echo esc_js( Horario::apertura() ); ?>';
					const limitClose = '<?php echo esc_js( Horario::cierre() ); ?>';

					let adjusted = false;
					if (start < limitOpen) { start = limitOpen; adjusted = true; }
					if (end > limitClose) { end = limitClose; adjusted = true; }

					if (adjusted) {
						alert('Este horario predefinido se sale del margen permitido del centro y ha sido ajustado.');
					}

					document.getElementById('fe_h_start').value = start;
					document.getElementById('fe_h_end').value = end;
				}
			});
		});

		document.getElementById('convoca-shifts-prev-month').onclick = () => {
			viewDate.setMonth(viewDate.getMonth() - 1);
			renderCalendar();
		};
		document.getElementById('convoca-shifts-next-month').onclick = () => {
			viewDate.setMonth(viewDate.getMonth() + 1);
			renderCalendar();
		};

		const closeModal = () => {
			const estabaAbierto = modal.classList.contains('is-active');
			modal.classList.remove('is-active');
			if (estabaAbierto && ultimoDisparador && document.contains(ultimoDisparador)) {
				ultimoDisparador.focus();
			}
		};
		closeBtn.onclick = closeModal;
		cancelBtn.onclick = closeModal;
		window.onclick = (e) => { if (e.target == modal) closeModal(); };

		// Diálogo: Escape cierra y Tab no sale del modal (issue #106). El listener va en `document`:
		// si el foco se escapara del modal, Escape sigue cerrando en vez de quedarse sordo.
		document.addEventListener('keydown', function(e) {
			if (!modal.classList.contains('is-active')) { return; }
			if (e.key === 'Escape') { e.preventDefault(); closeModal(); return; }
			if (e.key !== 'Tab') { return; }
			const focusables = modal.querySelectorAll('button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), a[href]');
			if (!focusables.length) { return; }
			const primero = focusables[0];
			const ultimo = focusables[focusables.length - 1];
			if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
			else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
		});

		// Form validation (Admin Quick Add).
		const form = modal.querySelector('form');
		form.onsubmit = function(e) {
			let h_start = document.getElementById('fe_h_start').value;
			let h_end = document.getElementById('fe_h_end').value;
			const limitOpen = '<?php echo esc_js( Horario::apertura() ); ?>';
			const limitClose = '<?php echo esc_js( Horario::cierre() ); ?>';

			let adjusted = false;
			if (h_start < limitOpen) {
				h_start = limitOpen;
				adjusted = true;
			}
			if (h_end > limitClose) {
				h_end = limitClose;
				adjusted = true;
			}

			if (h_start >= h_end) {
				alert('La hora de fin debe ser posterior a la de inicio.');
				e.preventDefault();
				return;
			}

			if (adjusted) {
				alert('El horario del centro es de ' + limitOpen + 'h a ' + limitClose + 'h. Se ha ajustado el turno automáticamente.');
				document.getElementById('fe_h_start').value = h_start;
				document.getElementById('fe_h_end').value = h_end;
				e.preventDefault();
				return;
			}

			// Ya hay un turno ese día a esa hora: se avisa antes de duplicarlo (issue #107).
			const fechaSel = dateInput.value;
			if ((turnosPorDia[fechaSel] || []).indexOf(h_start) !== -1) {
				if (!confirm('Ya hay un turno el ' + fechaSel + ' a las ' + h_start + '. ¿Quieres crear otro igualmente?')) {
					e.preventDefault();
					return;
				}
			}
		};

		renderCalendar();
	});
	</script>
	<?php
	add_action( 'admin_footer', 'Convoca\Shifts\convoca_shifts_render_quick_add_modal' );
}

/**
 * Render the Quick Add modal in the footer.
 */
function convoca_shifts_render_quick_add_modal(): void {
	?>
	<!-- Modal Form (Moved to footer) -->
	<div id="convoca-shifts-quick-modal" class="convoca-shifts-modal" role="dialog" aria-modal="true" aria-labelledby="convoca-shifts-modal-title">
		<div class="convoca-shifts-modal-content">
			<button type="button" class="convoca-shifts-close" aria-label="<?php esc_attr_e( 'Cerrar', 'convoca-shifts' ); ?>">&times;</button>
			<h2 id="convoca-shifts-modal-title"><?php esc_html_e( 'Crear Nuevo Turno', 'convoca-shifts' ); ?></h2>
			<hr>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'convoca_shifts_quick_add_action', 'convoca_shifts_quick_add_nonce' ); ?>
				<input type="hidden" name="action" value="convoca_shifts_quick_add_turno">
				<input type="hidden" id="convoca_shifts_modal_date" name="convoca_shifts_date">

				<div class="convoca-shifts-form-group">
					<label><?php esc_html_e( 'Seleccionar Horario', 'convoca-shifts' ); ?></label>
					<div class="convoca-shifts-presets">
						<button type="button" class="convoca-shifts-preset-btn" data-start="10:00" data-end="13:00">☀️ <?php esc_html_e( 'Mañana (10-13h)', 'convoca-shifts' ); ?></button>
						<button type="button" class="convoca-shifts-preset-btn" data-start="17:00" data-end="20:00">🌇 <?php esc_html_e( 'Tarde (17-20h)', 'convoca-shifts' ); ?></button>
						<button type="button" class="convoca-shifts-preset-btn" data-custom="1">⚙️ <?php esc_html_e( 'Personalizado', 'convoca-shifts' ); ?></button>
					</div>
				</div>

				<div id="convoca-shifts-custom-time-fields" style="display:none; margin-top:15px; padding:15px; background:var(--wp--preset--color--blanco, #ffffff); border-radius:8px; border:1px solid var(--wp--preset--color--gris-medio, #e0e0e0);">
					<div class="convoca-shifts-form-row" style="margin-bottom:0;">
						<div class="convoca-shifts-form-group" style="margin-bottom:0;">
							<label for="fe_h_start"><?php esc_html_e( 'Hora Inicio', 'convoca-shifts' ); ?></label>
							<input type="time" name="convoca_shifts_h_start" id="fe_h_start" value="10:00" step="900">
						</div>
						<div class="convoca-shifts-form-group" style="margin-bottom:0;">
							<label for="fe_h_end"><?php esc_html_e( 'Hora Fin', 'convoca-shifts' ); ?></label>
							<input type="time" name="convoca_shifts_h_end" id="fe_h_end" value="13:00" step="900">
						</div>
					</div>
				</div>

				<div class="convoca-shifts-form-group">
					<label for="convoca_shifts_quick_estado"><?php esc_html_e( 'Estado Inicial', 'convoca-shifts' ); ?></label>
					<select name="convoca_shifts_estado" id="convoca_shifts_quick_estado" style="width: 100%;">
						<option value="abierto_disponible">🟡 Pendiente (Disponible para voluntarios)</option>
						<option value="abierto_ocupado">🔵 Ocupado (Actividad interna / No inscribible)</option>
						<option value="cerrado">🔴 Cerrado (Festivo / Sin apertura)</option>
					</select>
				</div>

				<div class="convoca-shifts-form-group" style="margin-top: 15px;">
					<label>
						<input type="checkbox" name="convoca_shifts_apoyo" value="1">
						<strong><?php esc_html_e( '🛟 Necesita apoyo', 'convoca-shifts' ); ?></strong>
					</label>
					<p class="description"><?php esc_html_e( 'Marca esto si el voluntario necesita acompañamiento (p.ej. no tiene llaves).', 'convoca-shifts' ); ?></p>
				</div>

<div class="convoca-shifts-modal-footer">
					<button type="button" class="convoca-btn convoca-btn-outline convoca-shifts-cancel-btn"><?php esc_html_e( 'Cancelar', 'convoca-shifts' ); ?></button>
					<button type="submit" class="convoca-btn convoca-btn-primary"><?php esc_html_e( 'Guardar Turno', 'convoca-shifts' ); ?></button>
				</div>
			</form>
		</div>
	</div>
	<?php
}
