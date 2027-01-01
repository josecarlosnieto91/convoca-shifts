## [2.5.69] — 2027-01-02

### Corregido

- **Correcciones del banco Convoca 2027 (27 issues)**

## [2.5.68] — 2026-12-28

### Cambiado

- **Testado hasta WordPress 7.2** — readme y cabecera al día con la última versión de WordPress

## [2.5.67] — 2026-12-22

### Corregido

- **H-035** — Desapuntarse libera turnos ya realizados o pasados sin revocar las horas
- **H-036** — La escritura REST de metas del turno cambia asistencia y responsable sin pasar por Hour_Sync
- **H-139** — Crear un turno ya marcado como realizado desde el editor propio no acredita horas
- **H-140** — El editor propio guarda estados y horas sin lista blanca ni validación de formato
- **H-143** — La migración 2.5.2 renombra y borra `_convoca_miembro_id` en todo postmeta sin acotar a registro_hora
- **H-144** — readme, README y Ajustes prometen funciones y versiones que el código no tiene

## [2.5.66] — 2026-12-12

### Cambiado

- **Vendor por el lock en el CI**
- PHPStan medía otros stubs: cache por composer.json e instalación highest. Va por lock y locked, como en assistant.

## [2.5.65] — 2026-12-12

### Cambiado

- **Crear turnos se comprueba con la capacidad del modulo**
- core#148: el guardia pedia edit_posts, primitiva que el monitor ya no tiene.

## [2.5.64] — 2026-12-12

### Cambiado

- **Capacidades propias por modulo: el monitor deja de necesitar las del blog**
- core#148: actividad, centro_turno y los CPT de cursos ya no usan capability_type post; el rol monitor_actividad pierde las ocho primitivas *_posts y las pantallas del modulo pasan a su capacidad real.

## [2.5.64] — 2026-12-11

### Corregido

- **El menú Turnos ya no da 403 al administrador** (shifts#91). `edit_post`, `read_post` y
  `delete_post` estaban mapeadas a `convoca_shifts_manage_turnos`, y WordPress mete ese valor en
  `$post_type_meta_caps`: cualquier comprobación de esa capacidad **sin id de entrada** —el menú, el
  listado— caía en la rama de `map_meta_cap()` que devuelve `do_not_allow`, y ni el administrador
  pasaba. Ahora las tres primitivas llevan nombre propio (`convoca_edit_turno`, `convoca_read_turno`,
  `convoca_delete_turno`) y `convoca_shifts_bridge_meta_caps()` las resuelve contra
  `convoca_shifts_manage_turnos` cuando hay una entrada delante. Las globales siguen como estaban.

### Pruebas

- `CapacidadesDelTurnoTest`: las tres primitivas con nombre propio, ninguna apuntando a la global, y el
  puente enganchado a `map_meta_cap`. `TurnoRegistroTest` actualizado al registro nuevo.

## [2.5.63] — 2026-12-07

### Rendimiento

- **La detección de bloques se cachea por ficha (#81).** Corre en `wp_enqueue_scripts`, en **cada** página
  del front, y recorría todos los widgets leyendo la opción de cada uno para volver a decir que no. Ahora
  el resultado va a la caché de objetos —no a un `static`, para que guardar la entrada lo invalide— y la
  opción de cada base de widget se lee una vez, no una por widget.

### Semana tipo

- **La fecha se valida antes de abrir la transacción (#86).** Se abría la transacción y, si la fecha no
  valía, un `return` se llevaba el `WP_Error` sin deshacerla: quedaba abierta en esa conexión hasta el
  final de la petición.
- **La zona es la del sitio (#86).** `strtotime()` en la zona de PHP y `wp_date()` en la del sitio no
  hablan del mismo día cuando el offset es negativo: la semana salía corrida.
- **Offsets de día validados (#86).** Un índice fuera de 0–6 generaba turnos a meses vista sin que nadie
  lo hubiera pedido.

### Volcado CSV

- **Las fechas existentes se leen una vez (#88).** `ya_existe()` hacía un `get_posts` con `LIKE` **por
  fila**: un CSV de 500 líneas lanzaba 500 consultas sobre `postmeta`, cada una con un LIKE que no usa
  índice. Ahora se leen todas al empezar y se comparan en memoria.
- **Sin la persona, la fila no se importa (#88).** Se avisaba del error y se creaba el turno igual, sin
  responsable: el error convivía con un turno que parecía correcto y ya nadie volvía a mirarlo.

### Pruebas

546 pruebas, 1553 aserciones. Siete casos nuevos; tres fallan al reponer su defecto. El arnés devuelve ids
con `fields => 'ids'`, como WordPress.

## [2.5.62] — 2026-12-07

### Concurrencia

- **Apuntarse ya no bloquea todos tus turnos anteriores (#74).** Había un `SELECT … FOR UPDATE` que comparaba
  `_fecha_inicio` (fecha y hora completas) con `_hora_fin` (`HH:MM`) como límite superior: el rango salía
  mal y bloqueaba *todos* los turnos previos de la persona. Y su resultado **no se usaba**. Dos bloqueos
  amplios dentro de una transacción son la receta de un interbloqueo entre dos personas apuntándose a la
  vez. El solape real lo decide `check_user_overlap()`, que sí compara fechas con fechas.
- **La relectura dentro del cerrojo invalida la caché (#75).** Con caché de objetos persistente,
  `get_post_meta()` devolvía el valor de antes del bloqueo y esta petición volvía a asignar un turno que
  otro acababa de cubrir.
- **Una meta vacía es «sin asignar» (#75).** `(int) '' === 0` pasaba el filtro como libre, y luego el
  `UPDATE … meta_value = '0'` no casaba con `''`: el socio recibía 409 y el turno quedaba inasignable.

### Correo

- **Los cuatro envíos miran el retorno (#76).** El recordatorio se marcaba como enviado aunque
  `Mailer::send()` devolviera `false`: un fallo de envío se convertía en un aviso perdido **y silencioso**.
  Ahora se marca solo si salió, y si no queda en el registro y el siguiente pase lo reintenta.

### Arranque

- **Core se comprueba antes de cargar nada (#77).** La comprobación estaba al final: se cargaban los
  dieciocho `require` y se llamaban `Ical::init()` e `Importador::init()` antes de mirar si Core existe.
  Sin Core, esos `init()` alcanzaban clases que no están, con la asignación ya confirmada.

### Revisión de voluntarios

- **Revocar no pisa el estado de un turno que ya ocurrió (#78).** Y no libera los turnos en los que la
  persona solo figura como monitor: se le quita del monitor y se respeta la plaza del responsable.

### Panel

- **El aviso de error traduce un código, no refleja la URL (#83).** Cualquiera podía mandar un enlace con
  `convoca_shifts_err=Tu sesión ha caducado, llama al 900…` y el panel lo pintaba como aviso de la
  aplicación. Phishing reflejado con la ropa del sistema.

### Migración

- **La 2.5.2 ya no puede dejar dos filas con la misma clave (#89).** `postmeta` no tiene índice único:
  si una ficha ya tenía `_convoca_member_id`, el `UPDATE` a secas dejaba dos y `get_post_meta` devolvía la
  primera, que podía ser la vieja.

### Pruebas

539 pruebas, 1537 aserciones. Diez casos nuevos; tres fallan al reponer su defecto.

## [2.5.61] — 2026-12-07

### Lo que el plugin dice de sí mismo

- **La guía de Ajustes documenta shortcodes que existen (#79).** Decía `[calendario_centro]`,
  `[proximos_turnos]` y `[boton_apuntarse]`: **ninguno** está registrado. Los reales llevan prefijo
  `convoca_`. Quien copiaba el código publicaba texto literal.
  Y había dos que sí existen y no aparecían: `[convoca_proximos_turnos]` y `[convoca_suscripcion_turnos]`.
- **El diagnóstico de páginas buscaba el shortcode inventado (#79).** `check_pages` comprobaba
  `has_shortcode( …, 'calendario_centro' )`, así que **avisaba siempre** de «existe pero sin el shortcode»,
  aunque estuviera bien puesto. El aviso se volvía ruido y se ignoraba.
- **Retirado el banner de «Analytics Avanzados» (#84).** Prometía gráficos de evolución, tendencias y
  exportación avanzada. Nada de este plugin depende de la licencia: las estadísticas y la exportación están
  abiertas. Un claim sin función detrás no se sostiene ni con licencia ni sin ella.
- **El aviso del rol se puede cerrar (#85).** El enlace no llevaba nonce y el manejador lo exige, así que
  cerraba con «el enlace ha caducado» y el aviso no se quitaba nunca. Y el `<strong>` iba dentro de
  `esc_html_e`, que lo pintaba como texto literal en pantalla.

### Traducciones

Catálogo al día.

### Pruebas

528 pruebas, 1511 aserciones. Cinco casos nuevos; tres fallan al reponer su defecto.

## [2.5.60] — 2026-12-07

### Lo que se pinta

- **El «próximo libre» se pinta como texto, no como HTML (#87).** El JS hacía `.html(response.texto)` con un
  texto que compone el servidor y que lleva la fecha del turno, sacada de una meta escribible por REST. Y
  cuando la fecha no se podía leer, el servidor devolvía **el meta crudo**. Ahora el JS usa `.text()` y el
  servidor devuelve cadena vacía si no hay fecha legible.
- **El widget no pasa su propia salida por `wp_kses_post` (#80).** Es una trampa a futuro: el día que la
  función devuelva un `<script>` —como ya hace el shortcode del botón— kses lo borra y el widget queda mudo,
  con el JS visible como texto.
  **Comprobado en la demo que hoy no estaba roto**: `convoca_shifts_boton_apuntarse()` devuelve 217
  caracteres sin `<script>`, y el widget no está configurado en ningún sitio. Se arregla la trampa, no un
  fallo que se esté viendo.

### Pruebas

523 pruebas, 1487 aserciones. Cuatro casos nuevos; tres fallan al reponer su defecto.

## [2.5.59] — 2026-12-07

### Permisos y validación

- **Los Ajustes piden una capacidad del plugin, no la de Enroll (#90).** Usaban `manage_inscripciones`, que
  la concede Convoca Enroll: en un sitio sin Enroll **nadie** podía abrir los ajustes, ni el administrador.
- **Reparar la tabla del registro exige nonce y permiso (#82).** Bastaba una URL GET para ejecutar DDL, y el
  enlace quedaba en el historial del navegador.
- **Los estados tienen lista blanca (#72).** `_estado_real` y `_estado` son lo que decide si un turno
  acredita horas: se escribían con `sanitize_text_field`, que limpia pero no valida. Cualquier cadena
  entraba, desde un POST manipulado o desde un formulario futuro. Ahora se comprueba contra la lista en los
  dos caminos que escriben (meta boxes y edición rápida).
- **`[proximos_turnos cantidad="999999"]` ya no pide el histórico entero (#73).** Acotada entre 1 y 50.

### Pruebas

519 pruebas, 1478 aserciones. Ocho casos nuevos; tres fallan al reponer su defecto.

## [2.5.58] — 2026-12-07

### Una transacción, una dueña

- **`Hour_Sync` deja de abrir su propia transacción cuando la abre otro (#58).** Hacía `START TRANSACTION`,
  que en MySQL **confirma** la del llamador, y luego su `COMMIT`: el `ROLLBACK` de quien marcaba la
  asistencia no deshacía nada. Si la sincronización fallaba, `_estado_real` quedaba en `realizado` **sin
  horas y sin aviso**. Ahora recibe `$en_transaccion`: si es suya, la abre y la cierra; si es del llamador,
  la usa y **relanza** el error para que él deshaga.
- **`cambiar_asistencia()` agrupa sus dos operaciones.** Quitar las horas al anterior y acreditarlas al
  nuevo iban en transacciones separadas: si la segunda fallaba, el anterior quedaba sin sus horas y el nuevo
  sin las suyas. Ahora van juntas o no van.
  Y si no hay nada que tocar, no se abre ninguna — el guardado normal de un turno no paga una ida y vuelta
  al servidor por un cambio que no toca el libro.

### Exportaciones

- **La exportación de turnos deja rastro (#67).** Lleva nombre y correo de todos los voluntarios y las notas
  internas: sacar la lista de personas del sitio no quedaba registrado en ninguna parte. Ahora se anota en
  `convoca_shifts_activity_log`.
- **Y va por lotes de 200 con las metas primadas.** Con `posts_per_page => -1` traía todos los turnos a
  memoria y resolvía las metas de cada fila una a una.
- **La capacidad se comprueba antes que el nonce.** Al revés, quien no podía exportar recibía el mensaje del
  nonce en vez del de permisos.

### Pruebas

511 pruebas, 1462 aserciones. Siete casos nuevos sobre las transacciones y la exportación.

## [2.5.57] — 2026-12-07

### Una sola cifra para las horas

- **Acreditar, auditar y pintar usan la misma regla (#69).** Había **tres** cálculos y discrepaban:
  `Hour_Sync` acreditaba con regla de medianoche, la auditoría calculaba por su cuenta sin ella, y las
  estadísticas sumaban `INTERVAL 2 HOUR` de reserva cuando faltaba la hora de fin. Resultado: la columna
  «Horas (Aprobadas)» no salía del libro y el mismo turno valía una cosa u otra según la pantalla.
  Ahora hay una función, `convoca_shifts_duracion_horas()`, y las tres la llaman. Las estadísticas suman
  además la meta `_convoca_shifts_horas_contabilizadas`, que es lo que de verdad consta.
  Un turno sin hora de fin da **0**, no 2 horas: un dato inventado nadie lo revisa.
  Y un turno de más de 16 horas se descarta — con hora de fin igual a la de inicio, la regla de medianoche
  daba 24, y 24 horas acreditadas por un dedazo es peor que 0.

### Rendimiento y datos

- **El total de horas invalida la caché (#71).** Se escribía por SQL para no salir de la transacción, y con
  caché de objetos persistente `get_user_meta` devolvía el total viejo. Ahora se borra la entrada. Y si una
  carrera dejó dos filas del contador, se suman en una y se borra la otra.
- **La auditoría hace una consulta, no una por voluntario (#70).** Era un `COUNT` con subselect sobre
  `postmeta` —que no tiene índice por valor— por cada persona de la tabla. Ahora un `GROUP BY` y las metas
  primadas de una vez.

### Pruebas

504 pruebas, 1445 aserciones. Seis casos nuevos sobre la duración: normal, medios, medianoche, sin hora de
fin, sin turno y fin igual al inicio.

## [2.5.56] — 2026-12-07

### Seguridad

- **El feed iCal de cada voluntario se puede revocar y caduca con la cuenta (#61).** El testigo era un HMAC
  de `user_id` y la sal del sitio: imposible de retirar sin cambiar las sales —lo que desloguea a todo el
  mundo— y viajaba en una URL, así que acababa en los logs del proxy y en la caja de suscripción del correo.
  Ahora cada persona tiene un secreto aleatorio propio en `user_meta`; revocar el feed es una llamada, y
  revocar al voluntario (`convoca_voluntario_revocado`) lo revoca en el acto. Un testigo de una cuenta
  borrada tampoco abre nada.

### Privacidad

- **El registro de actividad tiene retención, índice y respuesta a las solicitudes de privacidad (#68).** La
  tabla guardaba `user_id`, la acción y, en los conflictos, un volcado por cada solape, y **no se purgaba
  nunca**. Ahora: purga diaria a los 180 días en el cron que ya existía, índice en `created_at` (la consulta
  de un rango hacía recorrido completo) y exportador y borrador en la herramienta de privacidad de
  WordPress. La desinstalación borra además `_convoca_no_shows`, que se quedaba.

### Correctitud

- **Los turnos no llevan al voluntario como autor (#65).** `wp_insert_post` sin `post_author` ponía al
  usuario actual, que en la ruta pública es el voluntario. Ahora el autor es el sistema (0) y el filtro REST
  tampoco devuelve `author`.
  Las dos comprobaciones que pedía el informe salieron **negativas** en la demo: `/wp/v2/users` responde 403
  sin sesión y `/wp/v2/centro_turno` ya devolvía `author: null`. Se arregla igual porque el rastro no debía
  estar ahí, no porque se pueda leer hoy.
- **`convoca_shifts_clear_cron()` volvía a llamar a `wp_unschedule_event` sin `\`.** Dentro del namespace
  eso busca `Convoca\Shifts\wp_unschedule_event`, que no existe: al desactivar el plugin, las tareas
  programadas no se quitaban y el error se tragaba. Detectado por el analizador al tocar el fichero.

### Pruebas

498 pruebas, 1436 aserciones. Diez casos nuevos; siete fallan al reponer su defecto.

## [2.5.55] — 2026-12-06

### Corregido

- **Revocar horas ya no queda bloqueado por la puerta del libro (#57).** La puerta solo se aplica
  al acreditar (`realizado`); cualquier otro estado puede retirar lo acreditado.
- **Los turnos que cruzan la medianoche acreditan lo que duran (#59).** 22:00-02:00 son cuatro horas,
  no cero, sin aviso.
- **Los avisos de falta no se reenvían al guardar otra vez el mismo estado (#60).** Solo se notifica
  en la transición real.
- **El DTEND del feed iCal respeta la zona del sitio (#62).** `DateTimeImmutable` en `wp_timezone()`
  en lugar de `strtotime()` + `wp_date()`.
- **«Duplicar semana» copia la hora de fin tal cual (#63).** `13:00` ya no se convierte en 14:00.
- **Los nombres de voluntarios no salen a visitantes anónimos (#64).** Sin `convoca_shifts_manage_turnos`
  se muestra «Cubierto», como ya hacían la REST y el título del CPT.
- **El tipo de contenido usa capacidades propias (#66).** Los roles nativos de WordPress ya no pueden
  editar turnos sin `convoca_shifts_manage_turnos`.

## [2.5.54] — 2026-12-06

### Corregido

- **El editor propio de turnos ya no pierde ni duplica horas (#51, #52).** Marcar la asistencia desde el
  editor llama al libro de horas, igual que la edición rápida y las acciones en bloque. Al reasignar un
  turno realizado se revocan las horas del anterior y se acreditan al nuevo: antes el marcador
  `_convoca_shifts_horas_contabilizadas` dejaba al primero cobrado y al segundo sin cobrar.
- **`/turnos` exige rango y lo acota a 100 días (#54).** Sin rango, un anónimo descargaba todo el
  histórico, con una consulta de términos por turno. Ahora las metas y los términos del rango se cargan
  de una vez.
- **El recordatorio llega a los turnos sin `_estado_real` (#55).** El `NOT IN` generaba INNER JOIN y
  descartaba los turnos creados por el generador, el importador o REST. El filtro se hace leyendo el
  valor del turno, y los turnos nuevos nacen con `pendiente`.
- **«Recalcular» ya no borra las horas que no son de turnos (#56).** El total se toma del libro de
  horas (inscripciones incluidas); el cálculo por turnos queda como respaldo para sitios anteriores al libro.

## [2.5.53] — 2026-11-27

### Corregido

- **El shortcode del botón ya no deja un hueco (#44).** Sin sesión muestra la invitación a acceder y,
  con la cuenta pendiente de aprobación, el mismo aviso que el calendario. Con la cuenta aprobada
  sigue mostrando «Me apunto al siguiente turno libre».

## [2.5.52] — 2026-11-27

### Corregido

- **El calendario y el iCal ya no se cortan sin avisar (#43).** `/turnos` devuelve todos los turnos
  del rango consultado (antes 200) y el feed iCal todos los del voluntario en su periodo (antes 300).

## [2.5.51] — 2026-11-27

### Corregido

- **La asignación bloquea la fila del turno, no la meta (#42).** Un turno sembrado o importado sin
  `_id_responsable` ya no permite dos asignaciones simultáneas: el cerrojo es la fila de `wp_posts`,
  que siempre existe. `apuntarse-proximo` relee la meta dentro del cerrojo y la segunda petición
  recibe `ya_cubierto`.

## [2.5.50] — 2026-11-27

### Corregido

- **El solapamiento por el final ya se detecta (#41).** `_hora_fin` (HH:MM) se convierte con la fecha
  del turno, no con la de hoy; la consulta compara el fin completo del turno existente. 10:00–13:00
  y 12:00–15:00 del mismo día chocan; días distintos y el turno que empieza al acabar el anterior no.

## [2.5.49] — 2026-11-27

### Corregido

- **El calendario se recorre con teclado (#40).** El área desplazable de FullCalendar recibe
  `tabindex="0"`, `role="region"` y un nombre que explica usar las flechas; desaparece
  `scrollable-region-focusable` en escritorio.

## [2.5.48] — 2026-11-27

### Corregido

- **La API pública de turnos no expone planificación interna (#4).** `/turnos` solo sirve estado y
  actividad sin sesión; `/wp/v2/centro_turno` filtra las metas internas y el título público deja de
  llevar el nombre del responsable o del monitor. Con `convoca_shifts_manage_turnos` se mantiene el detalle.

## [2.5.47] — 2026-11-11

### Corregido

- **Calendario con texto de contraste y controles accesibles**
- El evento expone textColor y los controles de navegación llevan aria-label y aria-hidden.

## [2.5.46] — 2026-11-09

### Cambiado

- **El saldo de horas se actualiza sobre una fila concreta, no con un UPSERT sin índice único**

## [2.5.45] — 2026-11-08

### Corregido

- **fuera la paleta de un cliente del PHP** (#35): el aviso «Sin cubrir» usa el acento del sitio
  (`--conv-accent-strong`), los bordes y fondos usan los tokens neutros y las pantallas de administración
  pasan a los colores de WordPress. Ya no queda `#d35400` ni ningún gris de la paleta incrustado.

Prueba nueva: falla si reaparece un color de cliente en cualquier PHP del plugin.

## [2.5.44] — 2026-11-08

### Cambiado

- **el CSS deja de depender de la paleta del tema**: La hoja de turnos usa tokens neutros en vez de **64 presets del tema** y **14 colores** de la paleta de un cliente. Los plugins usan tokens `--conv-*` con valor
  neutro y el tema de Convoca los rellena con su paleta, así que su aspecto no cambia. Prueba nueva
  (`CssTokensTest`) que falla si vuelven los presets o un color de cliente.

## [2.5.43] — 2026-11-08

### Corregido

- **el cron se asegura en cada carga, no solo en la activación** (#33): `convoca_shifts_schedule_cron()`
  se engancha también a `init`. Un sitio ya activo —o al que un plugin de caché le vacía la tabla de
  cron— se quedaba sin recordatorios ni limpieza, en silencio. Es idempotente: si el evento existe, no
  se toca. Tres pruebas nuevas, y el doble de `wp_schedule_event` ahora apunta el evento y rechaza
  duplicados como WordPress, para que la prueba pueda comprobarlo.

## [2.5.42] — 2026-11-02

### Cambiado

- **un formulario, tres widgets**: Calendario, Botón y Resumen tenían el mismo `form()` y el mismo
  `update()` copiados; pasan a un trait `Formulario_Titulo`. El de «Próximos» no lo usa porque lleva
  además la cantidad. Las pruebas de los cuatro formularios se amplían a los dos que no estaban
  cubiertos: 453 pruebas.

## [2.5.41] — 2026-11-02

### Cambiado

- **suelo de PHP a 8.2**: Core lo exige desde 2.3.55 (la librería de QR que ahora comparte pide 8.2). Declararlo evita prometer una versión en la que el plugin no puede funcionar.

## [2.5.40] — 2026-11-01

### Cambiado

- **el arreglo de una comprobación va aparte**: `Diagnostico::resultado()` se queda en
  cuatro parámetros y el texto del arreglo se añade con `con_arreglo()` (core 2.3.54).
  Mismos textos y mismas severidades.

## [2.5.39] — 2026-11-01

### Cambiado

- **`Admin_Status` delega en Core**: las comprobaciones de PHP, tablas y cron y el
  pintado pasan a `Convoca\Core\Admin\Diagnostico`. La comprobación de la página del
  calendario sigue aquí. La API pública de la clase no cambia.
- **arnés de pruebas**: el bootstrap registra el autoloader real de Core (sin cargar
  su bootstrap entero, que chocaría con los dobles de este repo), para que las pruebas
  puedan usar clases nuevas del núcleo.

## [2.5.38] — 2026-11-01

### Cambiado

- **las estadisticas cuentan los mismos estados que el listado**

## [2.5.37] — 2026-11-01

### Cambiado

- **la pantalla de estado, en el autoload**

## [2.5.36] — 2026-10-28

### Corregido

- **el diagnóstico pedía una página que nunca podía reconocer**: la comprobación del calendario exigía
  `[calendario_centro]`, pero el shortcode real es `[convoca_calendario]`. Como la búsqueda usa
  `has_shortcode()`, que necesita el shortcode registrado, ese check salía en rojo en cualquier
  instalación aunque la página existiera.
- Añadido un test de coherencia: todo shortcode que el diagnóstico pide tiene que estar registrado por
  el plugin, y un control negativo para que el test no pase por accidente.

## [2.5.35] — 2026-10-26

### Cambiado

- **caches de la semana, correo de auditoria y estadisticas**
- La cache del resumen se invalida con las claves que se leen.
- La columna Email de auditoria deja de salir vacia.
- El recuento y la lista de huecos hablan de la misma semana.
- La estadistica deja de cachearse en un static irrescatable.

## [2.5.34] — 2026-10-21

### Corregido

- **FullCalendar se sirve desde el plugin, no desde un CDN.** Se cargaba desde `cdn.jsdelivr.net`, y
  wordpress.org no admite recursos de terceros en un plugin (`EnqueuedResourceOffloading`): la revisión del
  directorio lo rechaza. Ahora la librería viaja en `assets/vendor/fullcalendar/` (v6.1.15, con su banner de
  licencia) y se registra con la URL del propio plugin.
- De paso, el calendario deja de depender de que un CDN externo esté disponible o siga sirviendo esa
  versión exacta.

### Verificado

- El fichero **viaja en el paquete**: `assets/vendor/` no queda excluido por el patrón `vendor/` del
  `.distignore` (comprobado con el empaquetador real, no leyendo el patrón).
## [2.5.33] — 2026-10-21

### Cambiado

- **Shifts deja de decidir quién acredita horas.** `Hour_Sync` miraba el rol `voluntario_aprobado`, la
  capacidad `gestionar_mis_turnos` y un meta para saber si acreditar: eso es administrar personas y además
  acreditaba en sitios donde no hay gestión de personas. Ahora pregunta a la puerta del libro
  (`Hour_Ledger::puede_acreditar_horas()`), que por defecto dice **no**. El turno se marca realizado
  igual; las horas no se acreditan.
- **Revocar sigue permitido siempre**: si un turno pasa a «no asistió», las horas que hubiera hay que
  quitarlas, y eso es limpieza, no acreditación.

### Pruebas

- `HourSyncPuertaTest` (3 casos) blinda el orden —la puerta ANTES de escribir en el libro—, que revocar
  no quede detrás de ella, y que no vuelva a nombrarse el rol ni la capacidad en este camino. Probado en
  negativo: sin la puerta, el test cae (2 fallos).
- El doble de `Convoca\Core\Hour_Ledger` de los tests nace con la puerta **cerrada**, como el de verdad.

## [2.5.32] — 2026-10-21

### Añadido

- **La asignación se valida al guardar, no sólo al pintar.** El selector ya sólo ofrecía personas de la
  lista, pero un POST a mano podía traer cualquier id. Ahora los siete sitios que escriben `_monitor` y
  `_id_responsable` pasan por `Personas_Asignables::id_a_guardar()`: se guarda el id sólo si está en la
  lista, y si no se **conserva lo que había** (un rechazo no borra una asignación anterior).
- **Liberar un turno se puede siempre**, también sin gestión de personas: quitar a alguien no es
  asignarlo, y bloquearlo dejaría turnos con un monitor que ya no debería estar. Los dos caminos que
  ponen el responsable a 0 no se tocan.

### Pruebas

- 3 casos nuevos: el id colado se rechaza, el rechazo no borra la asignación previa y liberar funciona
  en los dos contextos.

## [2.5.31] — 2026-10-21

### Cambiado

- **Shifts deja de administrar miembros.** No crea roles ni les añade capacidades: el vocabulario de
  personas (`voluntario_aprobado`, `monitor_actividad`) lo define y lo crea **Convoca Core**, y quién es
  voluntario o monitor lo dicen sus fichas y aprobaciones. Antes Shifts creaba el rol «por si faltaba», y
  eso era lo que permitía asignar gente a los turnos en un sitio **sin** gestión de personas.
- **Las personas se piden, no se buscan.** Los ocho sitios que hacían `get_users()` por rol o por
  capacidad (tres selectores de voluntario, dos de monitor, la auditoría de horas y las dos pantallas de
  estadísticas) usan ahora el contrato `convoca_shifts_personas_asignables` (clase
  `Personas_Asignables`), con **valor por defecto vacío**. Sin nadie que lo aporte no hay selector, no se
  puede asignar y no hay horas que auditar, que es la regla de producto.
- La nota en la pantalla del turno explica por qué no hay a nadie a quien asignar en vez de mostrar un
  desplegable vacío, y el aviso del rol manda a Convoca Core, que es quien lo mantiene.

### Pruebas

- 8 casos nuevos en `PersonasAsignablesTest`: por defecto no hay nadie, dos contextos que no se mezclan,
  `permitida()` sólo acepta lo que está en la lista, admite ids sueltos y objetos, no duplica, y lo que
  devuelva el filtro no puede romper la pantalla.

## [2.5.30] — 2026-10-21

### Cambiado

- **Aporta sus comprobaciones de diagnóstico** al núcleo por el filtro `convoca_system_checks`.

## [2.5.29] — 2026-10-20

### Arreglado

- **La detección de shortcodes usaba nombres que no existen.** La lista era
  `calendario_centro, boton_apuntarse, resumen_turnos, proximos_turnos`; los shortcodes reales
  llevan prefijo `convoca_`. `has_shortcode()` devolvía siempre `false`, así que una página con
  `[convoca_calendario]` dependía del encolado tardío del shortcode y su hoja acababa en el footer.
- **El editor enseñaba el calendario sin estilos.** En `wp_enqueue_scripts` había una rama
  `if ( is_admin() )` que no se ejecuta nunca (ese hook solo dispara en el front) y los bloques no
  declaraban `style`: la previsualización SSR se pintaba desnuda. Ahora `$common_args` declara el
  estilo y la rama muerta está fuera.
- **`dashicons` viajaba en todas las páginas del sitio.** Se encolaba en `init`; el único icono del
  front es el del botón de apuntarse, que ya lo encola.
- **Tres clases del front sin ninguna regla**: `convoca-shifts-suscripcion`, su `__url` y
  `convoca-shifts-proximos-lista` (la URL del `.ics` salía como texto suelto).

### Cambiado

- La hoja depende ya del handle `convoca-core` (la capa común no llegaba por dependencia).
- Los títulos de bloque dejan de llamarse `CST:` y pasan a `Convoca:` (se veían así en el insertador
  de cualquier instalación).
- `Requires Plugins` deja de exigir `convoca-members`: el código no usa ni una clase ni una función
  de Members.
- El CSV de ejemplo de la prueba del importador usa nombres neutros.

## [2.5.28] — 2026-10-20

### Cambiado
- La plantilla CSV de importación ya no trae un identificador de persona real en las columnas de
  monitor y responsable: usa marcadores neutros (`monitor-ejemplo`, `responsable-ejemplo`).

## [2.5.27] — 2026-10-16

### Arreglado
- **El aviso salía sin fecha ni hora: «¡Te has apuntado al turno del  a las !» (issue #20).** El turno se
  guardaba como `2026-10-23 :00` cuando la hora iba vacía —no es una fecha válida—, y el aviso hacía
  `wp_date()` sobre el resultado de `strtotime()` **sin comprobarlo**: `false` entra, cadena vacía sale.
  Ahora un turno sin hora se guarda como fecha completa con `_sin_hora` marcado, y el aviso dice el día
  y **no inventa una hora**; si la fecha viene mal formada, cae al título del turno en vez de imprimir
  espacios en blanco.
- **El modal de crear turno quedaba claro sobre claro en modo oscuro (~1,08:1, issue #21).** Usaba
  `--wp--preset--color--blanco`, un preset que el tema no remapea en `.dark-mode`, con el texto en
  `antracita`, que en oscuro vale #F4F6F8. Ahora el modal, sus botones de preset, las etiquetas, los
  campos y el bloque de hora personalizada se pintan con los tokens oscuros del tema.

## [2.5.26] — 2026-10-16

### Arreglado
- **El calendario era ilegible con el tema en modo oscuro.** El plugin fijaba colores claros a mano: la
  leyenda en `#f9f9f9` con texto `#f4f6f8` (un contraste de ~1:1, texto sobre su propio color), los fines
  de semana en `#fffcf8` con `!important`, los días futuros en blanco y el «hoy» en amarillo. Sobre el
  fondo oscuro del tema no se leía nada. Ahora usa los tokens del tema (`--dark-surface`, `--dark-elevated`,
  `--dark-bg`, `--dark-text`) en un bloque `dark-mode`, sin fijar ningún color claro. Medido en las tres
  vistas (mes, semana y lista): cero fondos claros.
### Añadido
- `tests/Unit/ModoOscuro*`: vigila que el estilo no vuelva a fijar colores claros para el modo oscuro.

## [2.5.25] — 2026-10-16

### Arreglado
- **El botón «Me apunto al siguiente turno libre» no hacía nada (issue #17).** Su JS usaba `cstData`, un objeto
  que **no existe**: el script localiza `convocaShiftsData` (y es el que usa `calendario.js`, por eso el calendario
  sí funcionaba). Al pulsar, el navegador lanzaba un `ReferenceError`: ni llamada al endpoint —que existe y
  funciona— ni mensaje en pantalla, así que el voluntario se quedaba creyendo que se había apuntado. Ahora usa el
  objeto que se localiza de verdad, **avisa si falta la configuración** en vez de callarse, y el refresco del
  calendario busca la instancia con su nombre real (`convocaShiftsCalendarInstance`).
- **El listado de próximos turnos mostraba el código a la vista (issue #18).** El estado se imprimía con
  `esc_html()` y el estado lleva HTML: en la página se leían las etiquetas (`<span style="color:#d35400…">⚠ Sin
  cubrir</span>`). Se escapa el nombre del responsable al construir la cadena y se interpreta el marcado al
  pintarlo (`wp_kses_post`). Y un turno creado **sin horario** ya no se anuncia «a las 00:00», que parece una hora
  y no lo es: dice «sin hora fijada».

## [2.5.23] — 2026-10-15

## [2.5.24] — 2026-10-15

### Cambiado
- **Los dos exportadores de CSV usan la ceremonia del núcleo (issue convoca-core#16).** El listado de turnos y las
  estadísticas de voluntariado vuelcan ya por `\Convoca\Core\Utils::stream_csv()`, con generador para las filas.
- **Contrato `UnaSolaCeremoniaCsvTest`** (probado en negativo): nadie abre `php://output` ni llama a `fputcsv` en este
  plugin, y los dos exportadores declarados usan el ayudante.

### Corregido
- **El listado de turnos no escapaba NINGUNA celda.** Las notas de un turno que empezaran por `=`, `+`, `-` o `@`
  viajaban tal cual a la hoja de cálculo de quien abre el CSV (inyección de fórmulas).
- **Los dos salían con el separador por omisión de PHP (`,`)**, que Excel en español no reconoce.
- **Las estadísticas dejan de perder los ceros:** un voluntario con 0 faltas o 0 turnos realizados salía con la celda
  en blanco, y el escapado dependía de un `class_exists()` (si el núcleo no estaba cargado, no protegía nada).

### Corregido
- **Los assets se servían con `?ver=2.5.10` yendo el plugin por la 2.5.22 (issue #15).** La constante de
  versión hacía **dos trabajos con requisitos opuestos**: cache-buster de los assets —que sube en cada
  release— y fingerprint de las migraciones (`Convoca_Shifts_Upgrade_Manager::get_db_version()`), que no tiene
  por qué moverse cuando no cambia ninguna migración. Fundidas, se quedó atrás **doce releases**.

### Cambiado
- Las dos versiones quedan **separadas**, como ya estaban en gateway: `CONVOCA_SHIFTS_VERSION` es la del
  plugin (derivada de la cabecera, no un literal) y `CONVOCA_SHIFTS_DB_VERSION` es la de la base de datos,
  con **el valor que ya tenía** (2.5.10) para no disparar ninguna migración que no tocaba. `get_db_version()`
  lee la nueva.
- Contrato nuevo (`tests/Unit/VersionYFingerprintTest.php`), probado en negativo contra el fichero anterior.

## [2.5.22] — 2026-10-15

### Arreglado
- **La desinstalación no borraba tres opciones del plugin (issue #10).** `convoca_shifts_aviso_socio_en`,
  `convoca_shifts_aviso_admin_cada` y `convoca_shifts_ventana_dias` se guardaban y se quedaban en la base para
  siempre. Las ha encontrado la **prueba de contrato** que lee las claves del propio código.

### Pruebas
- `tests/Unit/OpcionesSeBorranAlDesinstalarTest.php`. **Negativo probado**: quitando una opción, la prueba cae y
  la nombra.

## [2.5.21] — 2026-10-15

### Corregido
- **Un «SÍ» con tilde y en mayúsculas no contaba como sí.** `strtolower()` es byte a byte y no baja las vocales
  acentuadas, así que `SÍ` —tal cual se escribe muchas veces en una hoja de cálculo— se quedaba fuera de la
  lista y la columna «apoyo» salía en blanco. Ahora se quitan los acentos antes de bajar a minúsculas y se
  aceptan también `Verdadero` y `V`. Lo destapó el arnés de verificación, no la suite.

### Pruebas
- El caso del «sí» cubre ahora las dos cajas y las tildes. **Negativo probado**: volviendo al `strtolower`
  simple, la prueba cae.
- Suite 87 en verde, PHPCS 0, PHPStan `[OK]`.

## [2.5.20] — 2026-10-15

### Arreglado
- **El exportador de turnos a CSV no tenía botón.** Existía desde hace tiempo —`convoca_shifts_exportar_csv_turnos()`,
  enganchado a `admin_init`, con su nonce y sus columnas— pero **ninguna pantalla lo lanzaba**: la promesa de la
  web estaba en el código y no había forma de usarla. Ahora tiene su botón en el listado de turnos, que es donde
  se busca («📥 Exportar a CSV»).
- Prueba nueva `AccionesConBotonTest`: recorre las acciones que el plugin sabe atender y exige que cada una
  aparezca en algo que la dispare. Una función que sólo se puede llamar por correo no existe para quien usa el
  plugin. **Negativo probado**: quitando el botón, la prueba cae.

### Pruebas
- Suite 85 en verde, PHPCS 0, PHPStan `[OK]`.

## [2.5.19] — 2026-10-15

### Corregido
- **La descarga de la plantilla devolvía HTML.** Medido en la demo: `header()` dentro del render de la página
  llega tarde —WordPress ya ha mandado la cabecera y pintado el marco del panel—, así que el botón de descarga
  entregaba la plantilla envuelta en la página. Se atiende en `admin_init`, antes de que exista salida.

### Pruebas
- La prueba de contrato exige ahora que la descarga esté enganchada en `admin_init`, no en el render.
- Suite 84 en verde, PHPCS 0, PHPStan `[OK]`.

## [2.5.18] — 2026-10-15

### Añadido
- **Importación de turnos desde plantilla (issue #13).** La web prometía «Importa plantillas desde Excel para
  alta masiva de turnos» y no existía: el alta masiva era rellenar una semana en el panel, que no es un
  fichero. Ahora hay una página **«Importar turnos»** en el menú de turnos, con la plantilla descargable y la
  subida del fichero relleno.
  - Se lee **CSV**, que es lo que Excel abre y guarda de serie, sin meter una librería de hojas de cálculo en el
    plugin. Se entienden las dos costumbres: la coma y el **punto y coma** de Excel en español, y el BOM que
    mete al guardar.
  - Las fechas se leen como se escriben aquí: **`05/11/2026` es el 5 de noviembre**, no el 11 de mayo; también
    valen `5-11-2026` y `2026-11-05`. Las horas se normalizan (`9:00` → `09:00`).
  - Cada fila mala se explica con **su número de línea** y no se lleva por delante las buenas. La actividad y
    las personas se resuelven por nombre, usuario, correo o número.
  - **No duplica**: un turno que ya existe ese día a esa hora se cuenta como repetido y se deja en paz, con el
    mismo criterio que el generador de semanas.
  - La creación de cada turno se delega en `convoca_shifts_insert_turno()`, la del generador: horario del
    centro, estado y título se calculan en un solo sitio.

### Pruebas
- `tests/Unit/ImportadorTest.php`: la plantilla que se descarga **se importa a sí misma** sin errores, el
  separador de Excel, el BOM, que una fila mala no arrastre a las buenas y diga en qué línea, y que `05/11`
  sea noviembre. **Negativos probados**: poniendo el orden `m/d/Y` primero caen dos pruebas, y volviendo a
  `array_shift` cae la de los números de línea.
- Suite 84 en verde, PHPCS 0, PHPStan `[OK]`. Sin deprecaciones (`str_getcsv` con el escape explícito).

## [2.5.17] — 2026-10-15

### Corregido
- **El feed partía líneas cortas por la mitad.** Medido en la demo, con el feed ya sirviendo: el evento llega
  unido con CRLF y se plegaba como si fuera **una sola línea**, así que el corte caía donde tocara —un
  `DTSTAMP` de 24 caracteres salió partido en dos y el resumen quedó «SUMMARY:🟢 C» / «ubierto»—. Ahora se pliega
  **cada línea por su cuenta**, y la prueba lo deja por escrito: una línea corta no puede partirse.

### Pruebas
- Caso nuevo en `IcalTest` que coloca una línea corta justo en el punto donde caería el corte del bloque.
  **Negativo probado**: volviendo a plegar el bloque entero, la prueba cae («no contiene SUMMARY:Turno corto»).
- Suite 75 en verde, PHPCS 0, PHPStan `[OK]`.

## [2.5.16] — 2026-10-15

### Añadido
- **Feed de calendario de los turnos de cada voluntario (issue #13).** La web prometía «Exportación a iCal,
  Google Calendar» y no existía nada — cero apariciones de `ics` en el plugin. Se sirve un **feed
  suscribible**: el voluntario pega la dirección en su calendario y sus turnos se mantienen al día solos, sin
  volver a descargar nada. Google Calendar se suscribe a una URL `.ics` igual que cualquier otro, así que la
  misma dirección cubre las dos promesas.
  - La dirección es personal y **estable** (una suscripción que caduca no sirve): lleva un testigo firmado con
    la sal del sitio y comparado en tiempo constante. Sin testigo válido, 403.
  - Los turnos van en **UTC** y con las líneas plegadas a 75 octetos por carácter completo (un acento partido
    en dos rompe el calendario), con el escapado del RFC 5545. Un turno que cruza la medianoche termina al día
    siguiente en vez de acabar antes de empezar.
  - La caja con la dirección y las instrucciones para Google Calendar sale **dentro del resumen de turnos**, que
    es donde el voluntario mira, y también como shortcode `[convoca_suscripcion_turnos]`.

### Pruebas
- `tests/Unit/IcalTest.php`: escapado (comas, puntos y coma, barras y saltos), plegado a 75 octetos sin partir
  acentos y sin perder un byte, y el contrato del feed (ruta, tipo de contenido, campos obligatorios, testigo
  firmado, enganche y caja en el resumen). **Negativo probado**: desactivando el plegado caen dos pruebas.
- Suite 74 en verde, PHPCS 0, PHPStan `[OK]`.

# Changelog — convoca-shifts

## [2.5.15] - 2026-10-15

### Seguridad

- **La API pública de turnos devolvía la planificación interna a quien preguntara sin sesión** (#4): el
  responsable, su nombre, las notas, el monitor y si el turno necesita apoyo. Ahora solo se sirven a quien
  puede gestionar turnos (misma capacidad que usan las pantallas del plugin); sin sesión quedan la fecha, la
  hora, el estado y la actividad.
- Y la otra puerta llevaba al mismo sitio y además **el `auth_callback` no bastaba**: en WordPress autoriza
  las ESCRITURAS, no las lecturas, así que con `show_in_rest` a `true` las metas seguían viajando en la
  respuesta de `/wp/v2/centro_turno` (medido: `_id_responsable`, `_notas`, `_necesita_apoyo`, `_estado_real`,
  `_monitor`, el motivo de ausencia y la fecha de aviso). Se cierra la lectura con
  `rest_prepare_centro_turno`, que las quita para quien no gestiona turnos, y se deja el `auth_callback`
  que sí sirve: el de las escrituras.


## [2.5.14] - 2026-10-15

### Corregido

- **Repetir «Crear semana tipo» duplicaba los turnos** (#12): el control de existentes comparaba
  `_hora_fin` contra `'2026-11-09 13:00:00'`, pero ese metadato guarda **solo la hora** (`'13:00'`), así que
  la comparación no coincidía nunca y la segunda pasada volvía a insertar la semana entera, dejando cada
  día con dos turnos idénticos. Ahora se compara contra los formatos reales (`_hora_fin` con la hora y
  `_fecha_inicio` con la fecha y hora), y también se miran los turnos en borrador. El mismo defecto estaba
  en **duplicar semana**, y se corrige igual.

## [2.5.13] - 2026-10-15

### Corregido

- **La pantalla de Editar Turno salía sin título de documento** (#11): es la variante del #7, que ya se
  arregló en el listado. La pestaña salía como «‹ Convoca Demo — WordPress» porque la pantalla del plugin
  es oculta (padre `null`) y WordPress no le pone título. Se completa con el filtro `admin_title`, cubriendo
  las dos puertas a la pantalla: la del plugin y la de `post.php` de un turno.

## [2.5.12] - 2026-10-15

### Corregido

- **«Crear semana tipo» no generaba nada** (auditoría de navegador, #9): el saneado del POST pasaba el
  array de días —que es un array de arrays— por `sanitize_text_field()`, y esa función devuelve **cadena
  vacía** para un array, así que el generador recibía `['0' => '', '1' => '', …]`, no encontraba ningún día
  activo y respondía siempre «Se han generado 0 turnos nuevos.». El saneado se hace ahora campo a campo
  (`convoca_shifts_sanear_dias()`, en `includes/semana-tipo.php`), conservando el anidamiento.
- **Editar Turno no guardaba nunca** (#10): el campo nonce se imprimía **antes** de abrir el `<form>`, así
  que no viajaba en el POST y el manejador cortaba en la primera comprobación con «Acceso denegado.»
  (HTTP 500). El nonce va ahora dentro del formulario, con una prueba que vigila ese orden.

### Notas

- #5 (comprobación de duplicados con `get_posts()` dentro de una transacción) **no se reproduce**: las dos
  rutas que lo usan están protegidas por un bloqueo del núcleo con clave única en tabla propia
  (`convoca_lock_convoca_shifts_creating_week` / `…duplicating_week`), que serializa las peticiones antes
  de abrir la transacción. Medido: dos generaciones simultáneas de la misma semana → una crea los turnos y
  la otra no crea ninguno. Se deja escrito en el issue; el riesgo sigue latente si alguien quita el bloqueo.

## [2.5.11] - 2026-10-15

### Corregido

- **Tres defectos del calendario y del panel** (auditoría de navegador):
  - Con las horas de apertura y cierre guardadas **vacías**, el turno rápido no guardaba y los turnos
    nacían sin hora: `get_option( ..., '09:00' )` no aplica el valor por defecto cuando la opción existe
    vacía. Ahora el vacío se trata como «sin configurar» (`Horario::apertura()`/`cierre()`).
  - La pantalla «Todos los Turnos» no tenía título de documento: la pestaña salía como «‹ Convoca Demo —
    WordPress».
  - El enlace «Ir a Acceso» del calendario apuntaba a `#`: la opción de la página de acceso no se
    registraba en ningún sitio, así que no había forma de configurarla. Se registra y, si está vacía, se
    usa la página de acceso de WordPress en vez de un enlace que no lleva a ninguna parte.

## [2.5.9] - 2026-10-13

### Arreglado

- El comentario `translators:` de las casillas del listado de turnos estaba encima del `sprintf`, no de
  la propia `__()`, y Plugin Check lo rechaza (WordPress.WP.I18n.MissingTranslatorsComment). El texto
  del nombre accesible es el mismo; solo cambia dónde está el comentario.

## [2.5.8] - 2026-10-13

### Arreglado (accesibilidad, issue #2)

- **41 nodos serious/critical medidos con axe en 8 pantallas del panel**: los controles sin nombre
  accesible y los contrastes que no llegaban a AA.
  - Seis casillas de fila del listado de turnos: ahora llevan `aria-label` con la fecha del turno
    (antes el lector solo decía «casilla de verificación»).
  - Tres selects de filtro (estado, asistencia, apoyo) y **siete** selects de día de la pantalla de
    generación: ahora llevan etiqueta (visible para lectores, oculta a la vista).
  - El campo «hora de cierre» de los ajustes, que estaba rotulado solo por el texto contiguo.
  - Contraste: el gris `#94a3b8` (**2,56:1** sobre blanco) pasa a `#475569` (**7,58:1**), en el
    «No» de la columna de apoyo, en los textos del bloque PRO y en el CSS propio del plugin.

## [2.5.7] - 2026-10-13

### Arreglado

- **El aviso del turno rápido dejó de decir «Error desconocido»**: cuando el guardado no devolvía
  detalle, el usuario veía ese literal sin saber qué había pasado. Ahora explica qué intentar.

### Pruebas

- `MensajesDeErrorTest` (nuevo), probado en negativo.

## v2.5.6 (2026-10-12)

### Arreglado
- **PHPCS a 0 avisos y 0 errores** en todo el ecosistema, sin el silenciador
  `ignore_warnings_on_exit` en el CI. Entre los avisos habia defectos reales:
  un `var_dump` alcanzable por URL (`?debug=1`) que volcaba los metadatos de una
  inscripcion sin escapar, una clase `CLI_Webhooks` declarada en dos ficheros
  (fatal si se cargaban ambos) y 30 `wp_redirect` que pasan a `wp_safe_redirect`.
- 11 `@` que ocultaban errores de PHP, sustituidos por comprobaciones reales: un `@`
  no arregla nada, esconde el sintoma y deja el registro de avisos mintiendo.
- 14 `error_log()` que solo escribian en el log del servidor pasan al `Logger` del
  ecosistema, que ademas los muestra en el panel.
- `urlencode()` -> `rawurlencode()` en 4 sitios (en una query string, `urlencode`
  codifica el espacio como `+`), `in_array` con comparacion estricta, comparaciones
  `===`, `current_time('timestamp')` y `serialize()` sustituido por `wp_json_encode`.

### Notas
- Sin cambios de comportamiento en los flujos de usuario: lo arreglado son avisos
  del analizador, seguridad de redirecciones y registro de errores.

## v2.5.5 (2026-10-11)

### Corregido
- **La página de Estadísticas de voluntarios no mostraba datos y llenaba el log de errores de base de datos.** `convoca_shifts_preload_voluntario_stats()` usaba dos alias de tabla que no estaban declarados en ningún JOIN: `pm_fecha` (en el `MAX()` de la primera consulta) y `pm_fecha2` (en el `TIMESTAMPDIFF` de la segunda). MySQL devolvía `Unknown column 'pm_fecha.meta_value' in 'SELECT'`, la consulta entera fallaba y la función devolvía el array vacío; como `WP_DEBUG_DISPLAY` está en false, el error no se veía en pantalla, solo en el log, y la pantalla salía sencillamente sin datos. Reproducido en Lugg y en la demo del 11/10/2026. Se añade el `LEFT JOIN` de `_fecha_inicio` a las dos consultas y `pm_fecha2` pasa a ser `pm_fecha`.

## v2.5.4 (2026-10-09)

### Corregido
- **El recordatorio de turno no encontraba los turnos a los que avisar.** La consulta exigía estado
  `publish`, pero WordPress marca como `future` (entrada programada) cualquier entrada con fecha a
  más de un minuto en el futuro, y la ventana del recordatorio es, precisamente, futura: los turnos
  creados desde el editor del panel se quedaban sin aviso. La consulta busca ahora los dos estados.
  Se añade prueba del cron (`ReminderCronTest`), que antes no existía.
- **La desinstalación no limpiaba los widgets y moría a medias.** Los cuatro widgets guardan su
  configuración en `widget_convoca_shifts_*` y no se borraban; además el bloque nuevo usaba `$wpdb`
  antes del `global $wpdb;`, así que era nulo (fatal a medias: no se borraban ni el registro de
  actividad ni las opciones de los widgets).
- **La constante de versión vuelve a ir con el header.** `CONVOCA_SHIFTS_VERSION` es el fingerprint
  del `Upgrade_Manager` y se quedó en 2.5.2, así que la migración de la 2.5.3 (vínculo
  turno↔registro_hora) nunca se consideraba pendiente y no corría.

### Añadido
- **`Convoca\Core\Mailer` como punto único de los correos:** el recordatorio y el aviso por faltas
  salen con la identidad visual común y copia a la asociación; los avisos al administrador pasan por
  el mismo punto pero sin copia (ya van a la asociación).

### Internamente
- Doble fiel de `Convoca\Core\Mailer` para las pruebas y ajustes para dejar el CI en verde (PHPStan y
  estilo).

## v2.5.3 (2026-09-25)

### Corregido
- El mismo defecto que en Enroll: desmarcar un turno dejaba sus horas contando y volver a marcarlo
  las duplicaba. La acreditación pasa ahora por `Convoca\Core\Hour_Ledger` (un registro por turno,
  invalidado al desmarcar y reactivado al re-marcar). Se elimina el escritor duplicado de
  `registro_hora` que vivía en `Hour_Sync`.

### Migración
- `Upgrade_Manager` 2.5.3: enlaza los registros de horas de turnos con su turno cuando se puede
  demostrar (el turno existe y su responsable es el voluntario del registro). Idempotente; los
  casos no demostrables se dejan intactos y se cuentan en el log.


## v2.5.2 (2026-09-05)

### 🔐 Security
- Nonce en el dismiss de avisos + fix de meta con espacio en Hour_Sync

### ✨ Improvements
- Analíticas avanzadas (PRO)
- Textos genéricos sin referencias a «Centro de ejemplo»

### 🐛 Fixes
- Namespace REST renombrado de `centro/v1` a `convoca-shifts/v1`

### 📦 Infrastructure
- Preparación WordPress.org: PCP 0 errores, i18n completo, iconos/banners, CI plugin-check

## v2.5.1 (2026-06-24)

### 🐛 Fixes
- Corregido callback de generar turnos sin namespace (causaba fatal error en admin)
- Fix en creación rápida de turnos (turno rápido)

### 📦 Infrastructure
- Updated release ZIPs on getconvoca.app
- Demo environment synchronized

---
