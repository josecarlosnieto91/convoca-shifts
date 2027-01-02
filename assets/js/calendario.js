jQuery(document).ready(function ($) {

    window.initConvocaShiftsCalendar = function(container) {
        if (typeof FullCalendar === 'undefined') {
            console.error('FullCalendar is not loaded.');
            return;
        }
        var $el = $(container).find('#convoca-shifts-calendario');

        // Overlap check helper
        function hasOverlap(newEvent) {
            var cal = window.convocaShiftsCalendarInstance;
            if (!cal) return false;
            var myEvents = cal.getEvents().filter(function(ev) {
                // `es_mio` es el booleano que la REST da a quien no gestiona turnos (issue #103):
                // para un gestor sigue estando `responsable_id`.
                if (ev.extendedProps.es_mio === true) { return true; }
                return ev.extendedProps.responsable_id !== undefined &&
                    parseInt(ev.extendedProps.responsable_id) === parseInt(convocaShiftsData.userId);
            });
            var newStart = newEvent.start;
            var newEnd = newEvent.end || new Date(newStart.getTime() + 2 * 60 * 60 * 1000); // Default 2h if no end
            return myEvents.some(function(ev) {
                var evStart = ev.start;
                var evEnd = ev.end || new Date(evStart.getTime() + 2 * 60 * 60 * 1000);
                return newStart < evEnd && newEnd > evStart;
            });
        }
        if ($el.length === 0) return;

        // Loop through each calendar found (in case there are multiple blocks)
        $el.each(function() {
            var calendarEl = this;
            if ($(calendarEl).hasClass('fc')) return;

            function getInitialView() {
                var savedView = localStorage.getItem('convoca_shifts_calendar_view_' + calendarEl.id);
                if (savedView && ['dayGridMonth', 'timeGridWeek', 'listWeek'].includes(savedView)) {
                    return savedView;
                }
                return window.innerWidth < 768 ? 'listWeek' : 'dayGridMonth';
            }

            var isAutoChangingView = false;

            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: getInitialView(),
                datesSet: function (dateInfo) {
                    if (!isAutoChangingView) {
                        localStorage.setItem('convoca_shifts_calendar_view_' + calendarEl.id, dateInfo.view.type);
                    }
                },
                locale: convocaShiftsData.locale || 'es',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,listWeek'
                },
                buttonText: {
                    today: convocaShiftsData.i18n.today,
                    month: convocaShiftsData.i18n.month,
                    week: convocaShiftsData.i18n.week,
                    list: convocaShiftsData.i18n.list
                },
                firstDay: 1,
                dayMaxEvents: 2,
                moreLinkText: function (n) { return convocaShiftsData.i18n.more.replace('%s', n); },
                eventDisplay: 'block',
                noEventsContent: function () {
                    var html = convocaShiftsData.msgNoEvents;
                    if (convocaShiftsData.canManage) {
                        var urlGenerador = convocaShiftsData.adminUrl || '/wp-admin/edit.php?post_type=centro_turno&page=convoca_shifts_generar_turnos';
                        html += ' <a href="' + urlGenerador + '">' + convocaShiftsData.i18n.createWeek + '</a>';
                    }
                    return { html: html };
                },
                windowResize: function (view) {
                    if (window.innerWidth < 768) {
                        if (calendar.view.type !== 'listWeek') {
                            isAutoChangingView = true;
                            calendar.changeView('listWeek');
                            isAutoChangingView = false;
                        }
                    } else {
                        if (calendar.view.type === 'listWeek') {
                            var savedView = localStorage.getItem('convoca_shifts_calendar_view_' + calendarEl.id);
                            if (savedView && savedView !== 'listWeek') {
                                isAutoChangingView = true;
                                calendar.changeView(savedView);
                                isAutoChangingView = false;
                            } else if (!savedView) {
                                isAutoChangingView = true;
                                calendar.changeView('dayGridMonth');
                                isAutoChangingView = false;
                            }
                        }
                    }
                },
                events: function (fetchInfo, successCallback, failureCallback) {
                    $.ajax({
                        url: convocaShiftsData.restUrl,
                        type: 'GET',
                        data: {
                            start: fetchInfo.startStr,
                            end: fetchInfo.endStr
                        },
                        // La API REST de WordPress ignora la cookie si no hay nonce: sin esta cabecera el
                        // calendario pedía los eventos como anónimo (sin responsable, apoyo ni notas) y
                        // pinchar un turno libre no hacía nada (issue #103).
                        beforeSend: function (xhr) {
                            if (convocaShiftsData && convocaShiftsData.nonce) {
                                xhr.setRequestHeader('X-WP-Nonce', convocaShiftsData.nonce);
                            }
                        },
                        success: function (response) {
                            successCallback(response);
                            mostrarVacioSiProcede(calendar, response);
                            var $resumen = $('.convoca-shifts-resumen-turnos');
                            if ($resumen.length > 0) {
                                var total = 0;
                                var sin_cubrir = 0;
                                response.forEach(function (ev) {
                                    if (ev.extendedProps.estado !== 'cerrado') {
                                        total++;
                                        if (ev.extendedProps.libre === true) {
                                            sin_cubrir++;
                                        }
                                    }
                                });
                                if (total > 0) {
                                    $resumen.html(convocaShiftsData.i18n.summaryWithShifts.replace('%1$d', sin_cubrir).replace('%2$d', total));
                                } else {
                                    $resumen.html(convocaShiftsData.i18n.summaryEmpty);
                                }
                            }
                        },
                        error: function () {
                            failureCallback();
                        }
                    });
                },
                eventDidMount: function (info) {
                    var event = info.event;
                    var props = event.extendedProps;
                    var $el = $(info.el);
                    var isMonth = calendar.view.type === 'dayGridMonth';
                    var isList = calendar.view.type === 'listWeek';
                    var isTimeGrid = calendar.view.type === 'timeGridWeek' || calendar.view.type === 'timeGridDay';

                    if (props.necesita_apoyo === 1) {
                        var titleEl = $el.find('.fc-event-title, .fc-list-event-title');
                        if (titleEl.length) {
                            titleEl.append(' <span class="convoca-shifts-badge-apoyo" title="' + convocaShiftsData.i18n.supportTitle + '">' + convocaShiftsData.i18n.supportBadge + '</span>');
                        }
                    }

                    if (props.estado === 'abierto_ocupado') {
                        if (isList) {
                            var details = [];
                            if (props.actividad) details.push('<b>' + convocaShiftsData.i18n.activity + '</b> ' + props.actividad);
                            if (props.monitor) details.push('<b>' + convocaShiftsData.i18n.monitor + '</b> ' + props.monitor);
                            if (details.length) {
                                $el.find('.fc-list-event-title').append(' <span class="convoca-shifts-resp-inline">(' + details.join(' | ') + ')</span>');
                            }
                        } else if (!isMonth) {
                            if (props.actividad) {
                                $el.find('.fc-event-main').append('<div class="convoca-shifts-event-resp">📝 ' + props.actividad + '</div>');
                            }
                            if (props.monitor) {
                                $el.find('.fc-event-main').append('<div class="convoca-shifts-event-resp">👤 ' + props.monitor + '</div>');
                            }
                        }
                    } else {
                        if (props.responsable_nombre) {
                            if (isList) {
                                $el.find('.fc-list-event-title').append(' <span class="convoca-shifts-resp-inline">(👤 ' + props.responsable_nombre + ')</span>');
                            } else if (!isMonth) {
                                var respHtml = '<div class="convoca-shifts-event-resp">👤 ' + props.responsable_nombre + '</div>';
                                $el.find('.fc-event-main').append(respHtml);
                            }
                        } else if (props.monitor) {
                            if (isList) {
                                $el.find('.fc-list-event-title').append(' <span class="convoca-shifts-resp-inline">(👤 ' + props.monitor + ')</span>');
                            } else if (!isMonth) {
                                var monitorHtml = '<div class="convoca-shifts-event-resp">👤 ' + props.monitor + '</div>';
                                $el.find('.fc-event-main').append(monitorHtml);
                            }
                        }
                    }

                    if (props.actividad_url) {
                        var linkHtml = '<a href="' + props.actividad_url + '" target="_blank" class="convoca-shifts-event-link" onclick="event.stopPropagation();">' + convocaShiftsData.i18n.moreInfo + '</a>';
                        if (isList) {
                            $el.find('.fc-list-event-title').append(' ' + linkHtml);
                        } else {
                            $el.find('.fc-event-main').append(linkHtml);
                        }
                    }

                    if (props.notas) {
                        var notesHtml = '<span class="convoca-shifts-notes-icon" title="' + props.notas.replace(/"/g, '&quot;') + '"> 📝</span>';
                        $el.find('.fc-event-title, .fc-list-event-title').append(notesHtml);
                    }

                    if (!isList && !isTimeGrid) {
                        var timeStr = event.start.getHours() + ':' + (event.start.getMinutes() < 10 ? '0' : '') + event.start.getMinutes();
                        $el.find('.fc-event-main').prepend('<span class="convoca-shifts-event-time-top">' + timeStr + '</span>');
                    }

                    if (convocaShiftsData.canManage && props.estado === 'abierto_disponible' && (props.es_mio === true || (props.responsable_id !== undefined && Number(props.responsable_id) === Number(convocaShiftsData.userId)))) {
                        var btnHtml = '<button class="convoca-shifts-event-action convoca-shifts-btn-liberar" title="' + convocaShiftsData.i18n.releaseShift + '">' + convocaShiftsData.i18n.releaseShift + '</button>';
                        if (isList) {
                            $el.find('.fc-list-event-title').append(btnHtml);
                        } else {
                            $el.find('.fc-event-main').append(btnHtml);
                        }

                        $el.find('.convoca-shifts-btn-liberar').on('click', function (e) {
                            e.stopPropagation(); e.preventDefault();
                            if (!confirm(convocaShiftsData.confirmLiberar)) return;
                            var $btn = $(this);
                            var originalText = $btn.text();
                            $btn.text('...');
                            $el.css('opacity', '0.5');
                            $el.css('pointer-events', 'none');
                            $.ajax({
                                url: convocaShiftsData.restUrl + '/' + event.id + '/desapuntarse',
                                type: 'POST',
                                beforeSend: function (xhr) { xhr.setRequestHeader('X-WP-Nonce', convocaShiftsData.nonce); },
                                success: function (response) {
                                    if (response.success) { calendar.refetchEvents(); }
                                    else { alert(response.message || convocaShiftsData.msgError); $btn.text(originalText); $el.css('opacity', '1'); }
                                },
                                error: function (xhr) {
                                    var res = xhr.responseJSON;
                                    alert((res && res.message) ? res.message : convocaShiftsData.msgError);
                                    $btn.text(originalText); $el.css('opacity', '1');
                                },
                                complete: function () { $el.css('pointer-events', 'auto'); }
                            });
                        });
                    }
                },
                eventClick: function (info) {
                    var event = info.event;
                    var props = event.extendedProps;
                    console.log('CST eventClick:', event.id, props.estado, props.responsable_id, 'userId:', convocaShiftsData.userId, 'canManage:', convocaShiftsData.canManage);
                    if (props.estado === 'abierto_ocupado' && props.actividad_url) { window.open(props.actividad_url, '_blank'); return; }
                    if (!convocaShiftsData.canManage) { console.log('CST: blocked by canManage'); return; }
                    if (props.estado === 'abierto_disponible' && props.libre === true) {
                        if (convocaShiftsData.confirmSignup && !confirm(convocaShiftsData.i18n.signupConfirm)) return;
                        // Overlap check
                        if (convocaShiftsData.userId > 0 && hasOverlap(event)) {
                            if (!confirm(convocaShiftsData.i18n.overlapConfirm)) return;
                        }
                        var $el = $(info.el);
                        $el.css('opacity', '0.5'); $el.css('pointer-events', 'none');
                        console.log('CST: sending AJAX to', convocaShiftsData.restUrl + '/' + event.id + '/apuntarse');
                        $.ajax({
                            url: convocaShiftsData.restUrl + '/' + event.id + '/apuntarse',
                            type: 'POST',
                            beforeSend: function (xhr) {
                                console.log('CST: setting nonce header:', convocaShiftsData.nonce);
                                xhr.setRequestHeader('X-WP-Nonce', convocaShiftsData.nonce);
                            },
                            success: function (response) {
                                console.log('CST: AJAX success', response);
                                if (response.success) { calendar.refetchEvents(); }
                                else { alert(response.message || convocaShiftsData.msgError); $el.css('opacity', '1'); if (response.code === 'ya_cubierto') calendar.refetchEvents(); }
                            },
                            error: function (xhr) {
                                console.log('CST: AJAX error', xhr.status, xhr.responseJSON);
                                var res = xhr.responseJSON;
                                alert((res && res.message) ? res.message : convocaShiftsData.msgError);
                                $el.css('opacity', '1'); if (res && res.code === 'ya_cubierto') calendar.refetchEvents();
                            },
                            complete: function () { $el.css('pointer-events', 'auto'); }
                        });
                    }
                },
                dateClick: function (info) {
                    if (!convocaShiftsData.canManage) return;
                    const today = new Date(); today.setHours(0, 0, 0, 0);
                    if (info.date < today) return;
                    const modal = $('#convoca-shifts-frontend-modal');
                    const dateStr = info.dateStr;
                    $('#convoca-shifts-fe-modal-title').text(convocaShiftsData.i18n.createTitle.replace('%s', info.date.toLocaleDateString(convocaShiftsData.locale || undefined)));
                    $('.convoca-shifts-preset-btn').removeClass('active');
                    $('.convoca-shifts-preset-btn[data-start="10:00"]').addClass('active');
                    $('#convoca-shifts-custom-time-fields').hide();
                    $('#fe_h_start').val('10:00'); $('#fe_h_end').val('13:00');
                    window.convocaShiftsModalOpener = (info.jsEvent && info.jsEvent.target) ? info.jsEvent.target : null;
                    modal.data('date', dateStr).addClass('is-active');
                    $('#fe_estado').trigger('focus');
                }
            });

            calendar.render();
            $(calendarEl).addClass('fc'); // Mark as initialized
            // Los iconos de FullCalendar son decorativos; los botones ya llevan nombre.
            calendarEl.querySelectorAll('.fc-icon').forEach(function (icon) {
                icon.setAttribute('aria-hidden', 'true');
            });
            var prevBtn = calendarEl.querySelector('.fc-prev-button');
            var nextBtn = calendarEl.querySelector('.fc-next-button');
            if (prevBtn) prevBtn.setAttribute('aria-label', convocaShiftsData.i18n.prev);
            if (nextBtn) nextBtn.setAttribute('aria-label', convocaShiftsData.i18n.next);
            // El área desplazable del calendario tiene que poder recorrerse con teclado (#40), pero
            // dentro de la <table> de FullCalendar no se puede meter un elemento enfocable: axe marca
            // `aria-required-children` crítico (issue #105). Si el scroller vive dentro de la tabla,
            // el foco y el papel de región van al contenedor del calendario, que está fuera.
            var scrollerFueraDeTabla = null;
            calendarEl.querySelectorAll('.fc-scroller, .fc-scroller-liquid-absolute').forEach(function (scroller) {
                if (scroller.closest('table')) { return; }
                scrollerFueraDeTabla = scroller;
                scroller.setAttribute('tabindex', '0');
                scroller.setAttribute('role', 'region');
                scroller.setAttribute('aria-label', convocaShiftsData.i18n.calendarRegion);
            });
            if (!scrollerFueraDeTabla) {
                calendarEl.setAttribute('tabindex', '0');
                calendarEl.setAttribute('role', 'region');
                calendarEl.setAttribute('aria-label', convocaShiftsData.i18n.calendarRegion);
            }
            window.convocaShiftsCalendarInstance = calendar;
        });
    }

    // Mensaje de vacío también en Mes y Semana (issue #111): FullCalendar solo pinta `noEventsContent`
    // en la vista Lista. Se muestra un aviso encima del calendario cuando la vista no tiene turnos.
    function mostrarVacioSiProcede(calendar, response) {
        var $wrapper = $(calendar.el).closest('.convoca-shifts-calendario-wrapper');
        if ($wrapper.length === 0) { return; }
        $wrapper.find('.convoca-shifts-vacio').remove();
        if (response && response.length === 0 && calendar.view.type !== 'listWeek') {
            var html = convocaShiftsData.msgNoEvents;
            if (convocaShiftsData.canManage) {
                var urlGenerador = convocaShiftsData.adminUrl || '/wp-admin/edit.php?post_type=centro_turno&page=convoca_shifts_generar_turnos';
                html += ' <a href="' + urlGenerador + '">' + convocaShiftsData.i18n.createWeek + '</a>';
            }
            $wrapper.prepend('<p class="convoca-shifts-vacio" role="status">' + html + '</p>');
        }
    }

    // Carga del próximo turno libre: va aparte de `initConvocaShiftsCalendar` para que
    // `[convoca_resumen_turnos]` funcione también en páginas sin calendario (issue #110). Antes la
    // petición vivía detrás del `return` de «no hay calendario» y el bloque se quedaba en «Cargando…».
    function cargarProximoLibre() {
        var $destino = $('.convoca-shifts-proximo-libre');
        if ($destino.length === 0 || $destino.data('cargado') || typeof convocaShiftsData === 'undefined') { return; }
        $destino.data('cargado', true);
        $.ajax({
            url: convocaShiftsData.restUrl + '/proximo-libre',
            type: 'GET',
            beforeSend: function (xhr) {
                if (convocaShiftsData.nonce) { xhr.setRequestHeader('X-WP-Nonce', convocaShiftsData.nonce); }
            },
            // `.text()`, no `.html()` (shifts#87): el texto lo compone el servidor y lleva la fecha,
            // que sale de una meta escribible por REST. Con `.html()`, una fecha con marcado se
            // pintaba como marcado.
            success: function (response) { $destino.text(response.texto || ''); },
            error: function () { $destino.text(convocaShiftsData.msgError || ''); }
        });
    }

    window.cargarProximoLibreConvoca = cargarProximoLibre;

    // Initial load
    cargarProximoLibre();
    window.initConvocaShiftsCalendar(document);

    // MutationObserver to detect changes in the DOM
    var observer = new MutationObserver(function(mutations) {
        window.initConvocaShiftsCalendar(document);
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true
    });

    // Modal de creación: es un diálogo (role=dialog en el markup). Al abrir entra el foco, Escape
    // cierra devolviendo el foco a quien lo abrió y Tab no se sale (issue #106).
    function cerrarModalFrontend() {
        var $modal = $('#convoca-shifts-frontend-modal');
        var estabaAbierto = $modal.hasClass('is-active');
        $modal.removeClass('is-active');
        if (estabaAbierto && window.convocaShiftsModalOpener && document.contains(window.convocaShiftsModalOpener)) {
            window.convocaShiftsModalOpener.focus();
        }
    }

    $(document).on('click', '.convoca-shifts-close-frontend, .convoca-shifts-fe-cancel', function () {
        cerrarModalFrontend();
    });

    $(document).on('keydown', function (e) {
        var $modal = $('#convoca-shifts-frontend-modal');
        if ($modal.length === 0 || !$modal.hasClass('is-active')) { return; }
        if (e.key === 'Escape') { e.preventDefault(); cerrarModalFrontend(); return; }
        if (e.key !== 'Tab') { return; }
        var $focusables = $modal.find('button:not([disabled]), input:not([disabled]), select:not([disabled]), a[href]');
        if ($focusables.length === 0) { return; }
        var primero = $focusables[0];
        var ultimo = $focusables[$focusables.length - 1];
        if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
        else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
    });

    $(document).on('click', '.convoca-shifts-preset-btn', function () {
        $('.convoca-shifts-preset-btn').removeClass('active');
        $(this).addClass('active');
        const isCustom = $(this).data('custom');
        if (isCustom) { $('#convoca-shifts-custom-time-fields').slideDown(); }
        else {
            $('#convoca-shifts-custom-time-fields').slideUp();
            let start = $(this).data('start'); let end = $(this).data('end');
            const limitOpen = convocaShiftsData.horaApertura; const limitClose = convocaShiftsData.horaCierre;
            let adjusted = false;
            if (start < limitOpen) { start = limitOpen; adjusted = true; }
            if (end > limitClose) { end = limitClose; adjusted = true; }
            if (adjusted) alert(convocaShiftsData.msgAdjusted);
            $('#fe_h_start').val(start); $('#fe_h_end').val(end);
        }
    });

    $(document).on('click', '#convoca-shifts-fe-save', function () {
        const $btn = $(this);
        const modal = $('#convoca-shifts-frontend-modal');
        let h_start = $('#fe_h_start').val(); let h_end = $('#fe_h_end').val();
        const limitOpen = convocaShiftsData.horaApertura; const limitClose = convocaShiftsData.horaCierre;
        let adjusted = false;
        if (h_start < limitOpen) { h_start = limitOpen; adjusted = true; }
        if (h_end > limitClose) { h_end = limitClose; adjusted = true; }
        if (h_start >= h_end) { alert(convocaShiftsData.i18n.endAfterStart); return; }
        if (adjusted) {
            alert(convocaShiftsData.i18n.scheduleOutOfRange.replace('%1$s', limitOpen).replace('%2$s', limitClose));
            $('#fe_h_start').val(h_start); $('#fe_h_end').val(h_end); return;
        }
        const data = {
            date: modal.data('date'), h_start: h_start, h_end: h_end,
            estado: $('#fe_estado').val(), apoyo: $('#fe_apoyo').is(':checked')
        };
        $btn.prop('disabled', true).text(convocaShiftsData.i18n.saving);
        $.ajax({
            url: convocaShiftsData.restUrl + '/crear',
            type: 'POST',
            beforeSend: function (xhr) { xhr.setRequestHeader('X-WP-Nonce', convocaShiftsData.nonce); },
            data: data,
            success: function (response) {
                modal.removeClass('is-active');
                if (window.convocaShiftsCalendarInstance) window.convocaShiftsCalendarInstance.refetchEvents();
                $('#fe_apoyo').prop('checked', false);
            },
            error: function (xhr) { alert(convocaShiftsData.errorCrear); },
            complete: function () { $btn.prop('disabled', false).text(convocaShiftsData.i18n.save); }
        });
    });
});
