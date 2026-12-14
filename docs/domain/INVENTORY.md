# Inventario

## Fuente canónica

La fuente de verdad es el proyecto Inventario/Firebase.

WordPress no debe utilizarse para corregir:

- Marca.
- Modelo.
- Estado.
- Disponibilidad.
- Imágenes.
- Tipo de equipo.
- Condición de destacado.

## Integraciones

### Inventario general

- Cloud Function: `listarEquiposWordpress`
- Consumidor: `wp-content/themes/blocksy-child/inc/tmd-inventory-api.php`

### Equipos destacados

- Cloud Function: `listarEquiposDestacadosWordpress`
- Consumidor: `wp-content/plugins/tm-equipos-destacados-v2/`

## Tipos aceptados

- `montacargas`
- `bateria`

No introducir nuevos tipos sin actualizar primero el contrato entre Inventario y WordPress.

## Publicación

Un registro puede mostrarse cuando:

- Su tipo es aceptado.
- Su estructura es válida.
- Su estado permite publicación.
- Contiene la información mínima requerida.

No inventar valores para completar registros inválidos.

## Destacados

- Máximo cinco elementos.
- Un equipo alquilado no debe presentarse como disponible.
- La selección debe originarse en Inventario, no en un arreglo manual de WordPress.

## Caché

WordPress puede conservar:

- Caché temporal de respuestas.
- Última respuesta válida como fallback.

El inventario general se actualiza mediante una tarea horaria de WP-Cron. Las
solicitudes públicas de `/equipos/` y `/energia/` leen únicamente la caché o el
último fallback válido; no deben esperar una consulta síncrona a Firebase. Si
el refresco falla, WordPress conserva la última copia válida.

No añadir polling periódico o recargas automáticas sin un requisito explícito.

## Cloud Functions

- Probar desde el workspace correcto.
- Desplegar desde la raíz correcta del proyecto.
- Utilizar un target específico.
- No desplegar todas las Functions por accidente.
- Verificar logs después del despliegue.

## Validación

Antes de afirmar cantidades:

1. Consultar nuevamente el endpoint.
2. Validar registros inválidos.
3. Verificar estados.
4. Confirmar que WordPress renderice los resultados.

## Promociones de venta (contrato candidato, no habilitado)

Inventario es dueño de la promoción opcional por unidad: porcentaje entero 1–99 y fechaFin UTC exclusiva o null. La ausencia del campo no anuncia descuento. La vigencia pública se acota a la fecha fin y a 30 minutos desde la instantánea válida; una invalidación conocida posterior impide mostrar esa promoción. La lista vacía válida sustituye el último catálogo. El fallback ordinario conserva su política anterior.

La sincronización por evento y respaldo cada 15 minutos requiere autorización operativa. El receptor POST /wp-json/tmd/v1/catalog-refresh acepta exclusivamente eventos firmados HMAC SHA-256 sobre timestamp + "." + cuerpo JSON; comprueba ventana de cinco minutos, versión e identificador, y relee la fuente autorizada. El watermark monotónico no se reinicia con reintentos. Las solicitudes no pueden escribir equipos ni precios. No incluir secretos en Git ni en JavaScript. TMD_INVENTORY_EVENT_REFRESH_ENABLED se configura solo tras validar la identidad, el secreto TMD_INVENTORY_WEBHOOK_SECRET y el disparador periódico; mientras tanto se conserva el cron anterior. Verificar exclusión de caché de página y CDN antes de activar promociones. No afirmar objetivo 5/15/30 sin medirlo.

### Confirmación de refresco

El receptor firmado responde con un recibo de la instantánea durable, que contiene eventId, sourceVersion, checkedAt, validUntil y promotionDigest. La huella SHA-256 se calcula sobre filas ordenadas de identificador UTF-8 en hexadecimal, porcentaje y vencimiento UTC en segundos (o guion si no vence), separadas por saltos de línea. No incluye datos privados. Firebase verifica que el recibo cubra el evento; la interfaz contrasta la huella con el inventario actual. El refresco tiene una espera mínima entre intentos de tres segundos y una escritura condicional bajo lock; los reintentos no renuevan la frescura. Verificar la escritura condicional en MariaDB y el caché de página en un entorno real antes de habilitar.

Validación 2026-11-29: el contrato de huella usa LF real y orden por identificador hexadecimal. El arnés PHP verifica varios equipos, expiración y orden; el arnés SQL test-tmd-inventory-snapshot-sql.php ejecutó las consultas del snapshot y watermark contra MySQL 9.2.0 aislado por socket. La prueba cruzada desde Inventario utiliza tests/fixtures/tmd-catalog-refresh-contract.php para verificar el consumidor PHP sin consultar producción. La prueba de MariaDB/WordPress completo y las medidas de caché/scheduler quedan para el entorno autorizado.

### Preflight operativo 2026-11-29

LiteSpeed Cache está activo en el VPS y las páginas /equipos/ y /energia/ aún producen cache hit; el receptor candidato no está desplegado. La exclusión explícita en el tema utiliza litespeed_control_set_nocache, DONOTCACHEPAGE y nocache_headers; esto no elimina entradas ya almacenadas. En el corte, excluir ambas URI y sus parámetros desde LiteSpeed y purgar solo esas páginas. Verificar respuestas HTTP reales sin cache hit, también en fichas y filtros, y conservar caché del resto del sitio. El cron WordPress horario se mantiene hasta habilitar el modo de eventos tras verificar Cloud Scheduler. El VPS usa MariaDB 10.11.

El secreto compartido ya existe en Secret Manager (WORDPRESS_CATALOG_WEBHOOK_SECRET, versión 1). Instalar su valor desde la consola de administración autorizada en la configuración privada de WordPress como TMD_INVENTORY_WEBHOOK_SECRET, sin imprimirlo en logs, chat, comandos con argumentos visibles ni Git. Mantener TMD_INVENTORY_EVENT_REFRESH_ENABLED=false hasta el corte coordinado. No guardar el secreto en el tema o plugin.

La exclusión de LiteSpeed ya se aplicó en producción el 2026-11-29, conservando las exclusiones existentes. Se purgaron únicamente las URL de equipos y energía y se verificaron dos peticiones HTTP consecutivas sin caché por página, además de consultas con filtros. La portada conserva cache hit. No se desplegó el receptor ni se activaron las promociones; queda instalar el secreto y efectuar el corte coordinado.

Actualización: por rotación preventiva, la versión 1 del secreto queda deshabilitada. Instalar exclusivamente la versión 2 y mantener el modo de eventos desactivado hasta la aceptación coordinada.

## Catálogo de repuestos (implementación local, activación pendiente)

El consumidor de `listarRepuestosWordpress` vive en `inc/tmd-parts-catalog.php`, con contrato en `inc/tmd-parts-catalog-contract.php` y vista en `inc/tmd-parts-catalog-view.php`. No comparte el snapshot, lock, watermark ni la tarea programada de equipos. Recibe solo fichas públicas; respuesta de hasta 8 MiB y 2.000 fichas. El snapshot se persiste con compare-and-set y fencing del lock; no se rejuvenece ante fallos, reintentos o respuestas iguales. Una invalidación conocida bloquea el fallback anterior. Las fichas y descuentos caducan a los 30 minutos de la fuente válida, y el descuento también en su fecha de expiración. No se consulta Firebase al visitar la página.

Configuración del corte (no provisionada ni habilitada en este trabajo):
- `TMD_PARTS_REFRESH_ENABLED`: gate técnico booleano, apagado por defecto. Registra WP-Cron independiente de 15 min como respaldo cuando está activo.
- `TMD_PARTS_WEBHOOK_SECRET`: secreto específico de repuestos, de al menos 32 caracteres, distinto del de equipos. El receptor POST `/wp-json/tmd/v1/parts-catalog-refresh` valida firma HMAC SHA-256 sobre timestamp + "." + cuerpo JSON, con ventana de cinco minutos. Eventos `change` avanzan el watermark; `reconcile` confirma la lectura. Responde con eventId, sourceVersion, checkedAt y validUntil de la instantánea durable; no es una confirmación del HTML/CDN. Cooldown de tres segundos.
- `TMD_PARTS_SCHEDULER_HANDOFF_ENABLED`: deshabilita el cron de respaldo solo tras acreditar la reconciliación externa. No confundir con publicación.
- `TMD_PARTS_PUBLIC_ENABLED`: gate comercial booleano independiente, apagado por defecto; requiere también gate técnico y página raíz publicada `repuestos` para mostrar el enlace. No crear la página ni habilitar el enlace durante pruebas sintéticas.

El catálogo usa GET server-rendered con búsqueda, filtros, paginación, ficha por ID y cotización por `tmd_repuesto` al contacto existente; la vista no usa WooCommerce. El servidor aplica no-store y exclusión LiteSpeed al catálogo y al contexto de cotización. JS oculta las fichas caducadas, elimina descuentos vencidos y bloquea restauración BFCache; no hace polling ni recarga automática. Las páginas ya abiertas no reciben invalidaciones remotas en tiempo real. Un corte autorizado debe comprobar página real, Rank Math, CF7, exclusiones de caché/CDN, secreto, IP de origen, IAM y scheduler real. No afirmar propagación de 5/15 minutos hasta probar el productor de eventos y el entorno.

Pruebas locales: `tests/test-tmd-parts-catalog-contract.php`, `tests/test-tmd-parts-catalog-refresh.php`, `tests/test-tmd-parts-catalog-view.php`, `tests/test-tmd-parts-catalog-js.js`, `tests/test-tmd-parts-snapshot-sql.php` (socket MySQL aislado), `tests/test-tmd-parts-browser.mjs` (Chromium y PHP sintéticos; Playwright instalado en Inventario). No representan una ejecución del WordPress productivo ni una entrega de correo.

### Productor de eventos de repuestos (validado localmente)

Inventario declara `actualizarCatalogoRepuestosWeb` y `reconciliarCatalogoRepuestosWeb`, con gate técnico `WORDPRESS_PARTS_SYNC_ENABLED=false`, destino `WORDPRESS_PARTS_REFRESH_URL` y cuenta de servicio dedicada `WORDPRESS_PARTS_REFRESH_FUNCTION_SERVICE_ACCOUNT`. Vincular exclusivamente el secreto `WORDPRESS_PARTS_WEBHOOK_SECRET` de Secret Manager al productor; su valor debe coincidir con TMD_PARTS_WEBHOOK_SECRET del receptor y ser distinto del secreto de equipos. No se provisionaron identidades ni secretos. La prueba cruzada CLI `tests/fixtures/tmd-parts-refresh-contract.php` ejecuta el receptor real con estado/HTTP sintéticos y el productor TypeScript verifica el recibo; no implica tráfico real. El recibo confirma instantánea durable y vigencia, no inclusión de ficha concreta ni render/CDN. Los nuevos placeholders seguros de Inventario se documentan pendientes de autorización para su plantilla; sin activar ninguna compuerta.

### Atributos técnicos públicos de repuestos

El productor proyecta los segmentos estructurados de la referencia SKU válida y medidas complementarias declaradas en la ficha, con etiquetas y unidades resueltas en Inventario. El campo opcional `atributosTecnicos` contiene exclusivamente pares `etiqueta` / `valor` (hasta 12, etiquetas únicas, límites 80/160 caracteres); el receptor rechaza estructuras incorrectas y conserva compatibilidad con respuestas anteriores sin el campo. Se renderizan en el detalle con escape de HTML. WordPress no decodifica SKU, no almacena un segundo registro de medidas ni infiere equivalencias. La ampliación del contrato requiere desplegar primero el consumidor compatible, luego el productor, en un corte autorizado; ningún cambio productivo en esta implementación.

El contrato de repuestos también admite `fabricanteNombre` y `familiaNombre` como etiquetas opcionales (máximo 160 caracteres) proyectadas por el catálogo SKU canónico. La vista usa etiquetas legibles cuando existen y mantiene códigos como fallback de instantáneas anteriores. Las opciones de familia conservan el código como valor de filtro. La búsqueda OEM/SKU ignora espacios y guiones únicamente para identificadores; la búsqueda textual permanece sin esa equivalencia. No se reescribe el SKU ni se replica la nomenclatura en PHP. El corte futuro debe instalar el consumidor compatible antes de emitir estos campos.
