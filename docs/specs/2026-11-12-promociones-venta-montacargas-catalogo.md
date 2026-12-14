# SPEC: Carrusel y descuentos individuales para venta de montacargas usados en el catálogo

## Estado

- **Borrador técnico y visual — pendiente de aprobación comercial.**
- Fecha: 2026-11-12.
- Superficie objetivo: `/equipos/`. Los mockups de la conversación son referencias de composición, no evidencia de ofertas vigentes.
- No autoriza implementación, publicación ni despliegue.

## Contexto

- [Solicitud] Conservar el catálogo actual de Tecnimontacargas, su barra lateral de filtros y sus tarjetas. Incorporar arriba un carrusel promocional inspirado conceptualmente en campañas de comercio electrónico, manteniendo tipografía, azul corporativo, superficies claras y acentos amarillos del sitio.
- [Solicitud] El CTA «Ver equipos en promoción» aplica un filtro en el mismo catálogo. Las tarjetas de cada equipo en promoción muestran **su porcentaje específico** (p. ej. 15 %, 20 % o 25 %; **ejemplos solamente**).
- [Decisión] Las promociones son **exclusivamente de venta de montacargas usados**. Nunca de alquiler, baterías ni equipos nuevos.
- [Decisión] Por ahora la negociación de precio sigue siendo comercial. No existe aprobación para mostrar precios, descuentos porcentuales reales ni una regla automática de antigüedad.
- [Evidencia] `docs/domain/INVENTORY.md` y `docs/architecture/REPO_MAP.md`: Inventario/Firebase es la fuente de verdad, vía Cloud Function `listarEquiposWordpress`; WordPress consume caché horaria y último resultado válido.
- [Evidencia] `wp-content/themes/blocksy-child/inc/tmd-inventory-api.php` genera tarjetas iniciales, JSON público, filtros del servidor y vista de detalle. `assets/js/tmd-inventory-api.js` filtra y pagina en el cliente.
- [Evidencia] `functions/src/application/usecases/PublicEquipmentCatalog.types.ts` del repositorio `Desktop/Inventario` no expone hoy un contrato público de promoción. `mapPublicEquipmentRecord` publica registros con `estado.codigo === 1`, condición necesaria pero no prueba de disponibilidad para venta.
- [Regla] `docs/domain/COMMERCE.md` mantiene desactivados tienda, carrito, checkout, cupones y pagos.

## Problema

El listado actual no permite distinguir oportunidades de **compra** ni filtrar exclusivamente las promociones. Un banner sin filtro no resolvería la exploración; un porcentaje genérico en todas las tarjetas induciría a error. El prototipo muestra valores ilustrativos que no pueden tratarse como descuentos reales.

## Objetivo

Destacar, sin duplicar catálogo, montacargas usados aprobados para una campaña de venta: carrusel informativo compacto, acceso con un clic al filtro y badge de descuento individual por equipo, únicamente cuando el porcentaje esté aprobado y sea comprobable.

## Fuera del alcance

- Rediseñar la página principal, el menú, el catálogo de energía `/energia/` o las tarjetas de productos que no tienen promoción.
- Crear una sección de tienda, productos WooCommerce, sistema de cupones, carrito, pagos, rebajas para alquiler o un inventario duplicado en WordPress.
- Establecer automáticamente descuento para equipos con más de seis años; la regla depende de decisión comercial de un tercero.
- Mostrar precios antes/después, porcentajes «hasta X %», urgencia artificial, fechas de cierre o disponibilidad no verificadas.
- Crear un nuevo CRM o modificar el mecanismo existente de contacto y asignación comercial.
- Realizar escrituras en producción, cambios de infraestructura, despliegues, commit o push.

## Requisitos funcionales

### RF-01. Ubicación y jerarquía del carrusel

1. Ubicar el bloque promocional en la **columna principal de `/equipos/`**, arriba de los resultados y del encabezado «Equipos disponibles», alineado con el borde de las tarjetas. La columna lateral de filtros conserva su ancho y posición.
2. Carrusel horizontal de altura contenida; color azul Tecnimontacargas con acentos amarillos, imágenes únicamente del inventario o recursos corporativos autorizados. No utilizar logos, fotografías o textos de Mercado Libre.
3. Texto seguro por defecto: **«Oportunidades de compra»**, «Montacargas usados seleccionados para venta» y CTA **«Ver equipos en promoción»**. No mostrar «cupones» ni «descuentos de hasta X %» sin aprobación explícita y fuente verificable.
4. El carrusel puede contener de **1 a 3 diapositivas válidas**: una general y, si existen y se aprueban, hasta dos de equipos reales. Con una diapositiva, ocultar flechas, puntos y controles inactivos; no inventar diapositivas para completar un mínimo.
5. Navegación manual accesible mediante flechas/puntos cuando haya más de una diapositiva, teclado, nombres accesibles y foco visible. Sin rotación automática; respetar preferencias de movimiento reducido.
6. En móvil, composición vertical compacta, texto y CTA legibles, sin ocultar controles ni desbordar horizontalmente.

### RF-02. Filtro «En promoción»

7. El CTA aplica `api_promocion=1` al catálogo de montacargas **sin navegar a una tienda distinta**, desplaza el foco o la vista al listado y anuncia los resultados.
8. El filtro permanece visible como chip con opción «Quitar filtro»; también puede activarse desde un control claro cerca del listado. «Limpiar filtros» debe desactivarlo.
9. Por defecto, la ruta `/equipos/` sin parámetro muestra el catálogo completo. En `/equipos/?api_promocion=1` se muestran **solo montacargas con promoción de venta válida** tanto en el HTML inicial (PHP) como después de interacciones (JavaScript).
10. Componer el filtro con marca, alturas, capacidad y parámetros existentes; conservar paginación, consulta por `ficha`, retroceso del navegador, URL compartible y comportamiento previo de los demás controles.
11. Si no hay coincidencias, mostrar «No encontramos montacargas en promoción con estos filtros» y la opción de limpiar el filtro. No mostrar cifras de resultados inventadas.
12. El encabezado «Equipos disponibles» continúa siendo el título del catálogo. La sección de promociones se oculta íntegramente si no existe ninguna promoción aprobada y válida, sin dejar espacio en blanco.

### RF-03. Etiqueta por equipo y detalle

13. En **cada tarjeta realmente promocionada** mostrar badge sobre la imagen: **«PROMOCIÓN · XX % OFF»**, calculado con el porcentaje propio de ese equipo, no con el porcentaje del banner ni de otro producto.
14. Una tarjeta sin porcentaje aprobado **no puede mostrar XX %**. Puede mostrar «Oportunidad de compra» únicamente si está autorizada para campaña sin descuento numérico.
15. La misma información debe aparecer en tarjetas SSR, tarjetas creadas por JS al filtrar/paginar y en la ficha `/equipos/?ficha=<id>`. Conservar títulos, datos técnicos, imágenes, «Ver ficha» y «Cotizar».
16. El CTA de una promoción lleva a su ficha o al flujo actual de contacto y deja claro que se consulta la **compra**, no el alquiler; preservar el identificador de equipo. Sin prometer reserva ni precio final cerrado.

### RF-04. Origen, vigencia y gobierno de descuentos

17. Inventario/Firebase controla activación, modalidad, elegibilidad, vigencia y porcentaje de cada promoción. WordPress solo consume datos públicos filtrados. No guardar promociones manuales divergentes en CPT ni en opciones de WordPress.
18. Publicar promoción solo si `tipo=montacargas`, `estado.codigo=1`, equipo **usado** de forma comprobada, **disponible para venta**, aprobado para campaña y dentro de vigencia.
19. El porcentaje requiere aprobación comercial y **precio base de referencia verificable** que respalde matemáticamente el descuento. Si no existe referencia y autorización, publicar campaña sin cifra, aunque el precio final se negocie.
20. Porcentaje público individual expresado como número entero entre 1 y 99; valores fuera de rango, negativos, nulos, texto libre o vigencias inválidas se rechazan. No atribuir 15 %, 20 % o 25 % a equipos del mockup.
21. Cuando un equipo se venda, alquile, deje de estar habilitado para venta, venza su campaña o se retire su aprobación, no debe conservar etiqueta ni aparecer en el filtro. Validar vigencia en el consumidor además del publicador.
22. Si el origen es un fallback de inventario obsoleto o no se puede verificar una campaña, **omitir los reclamos promocionales** y conservar el catálogo ordinario; no añadir peticiones síncronas a Firebase en cada página ni polling.

## Contratos propuestos (no existentes todavía)

### Entrada canónica de negocio — definir en Inventario

Ejemplo ilustrativo de datos **aprobados**, no crear ni insertar literalmente:

```json
{
  "tipo": "montacargas",
  "estado": {"codigo": 1},
  "venta": {
    "habilitada": true,
    "condicion": "usado",
    "promocion": {
      "activa": true,
      "aprobada": true,
      "porcentaje": 20,
      "inicio": "2026-11-15T00:00:00-05:00",
      "fin": "2026-12-15T23:59:59-05:00"
    }
  }
}
```

- La ruta definitiva de los campos internos se ajustará al modelo real de Inventario antes de implementar. No inferir «usado» por ausencia de `esNueva`.
- La justificación del precio de referencia y la autorización son privadas/auditables; **no exponer precios internos, datos de comerciales ni documentos de aprobación** en la API pública.
- La regla «mayor de 6 años» podría producir **candidatos** a revisión en una fase futura. No activa descuentos ni promociones hasta que se confirme y apruebe.

### Salida pública de `listarEquiposWordpress` — extensión opcional

```json
{
  "id": "ID_REAL_DEL_EQUIPO",
  "tipo": "montacargas",
  "estado": {"codigo": 1, "nombre": "Disponible"},
  "venta": {
    "habilitada": true,
    "condicion": "usado",
    "promocion": {
      "activa": true,
      "porcentaje": 20,
      "inicio": "2026-11-15T00:00:00-05:00",
      "fin": "2026-12-15T23:59:59-05:00"
    }
  }
}
```

- Este fragmento ilustra **solo los campos relevantes**, no reemplaza otros campos obligatorios del contrato actual.
- Ausencia de `venta` o `promocion` se interpreta como **sin promoción**. Conservar retrocompatibilidad de clientes antiguos.
- Representar en `tmd_inventory_api_card_data` la elegibilidad de promoción y el porcentaje aprobado; mismo contrato para HTML PHP, JSON SSR y filtros JS.
- Parámetro HTTP: `api_promocion=1` activa; vacío o ausente desactiva. Descartar valores desconocidos de forma segura.

## Diseño visual y contenido

- Prioridad: sitio B2B corporativo; promoción atractiva pero no tan invasiva como para eclipsar fichas técnicas o el catálogo.
- Colores: azul marino/azul del tema; amarillo como acento en banner, CTA y badge. Conservar jerarquías tipográficas, bordes y espaciados actuales. No forzar fondo amarillo de página completa.
- Descuentos por equipo: badge de alto contraste en esquina superior de fotografía; evitar tapar el equipo, texto o acciones. No recolorear todas las tarjetas.
- Banner: espacio para una fotografía real autorizada o ilustración institucional; no generar montacargas ficticios para publicarlos como inventario.
- «Promoción» se refiere a **campaña de venta** y «porcentaje de descuento» a **reducción aprobada respecto de un precio base verificable**. Son conceptos diferentes.
- Los mockups precedentes con 25 %, 20 %, 15 % y conteos de inventario son **simulaciones visuales**, no afirmaciones públicas.

## Casos límite

- Cero promociones aprobadas: no mostrar carrusel ni filtro de promoción activo; catálogo normal intacto.
- Una promoción: carrusel de una sola diapositiva sin flechas; filtro muestra exactamente esa tarjeta y porcentaje aprobado si existe.
- Varias promociones con porcentajes distintos: cada badge usa el dato propio, incluso al cambiar de página, ordenar o filtrar.
- Equipo en campaña sin porcentaje verificable: mostrar solamente «Oportunidad de compra», nunca «0 % OFF» ni cifra estimada.
- Campaña vencida, fechas sin zona horaria, datos mal tipados o respuesta incompleta: ocultar reclamos, sin error visible ni precios incorrectos.
- Equipo vendido/alquilado durante un ciclo de caché: la fuente deberá invalidar/refrescar oportunamente; el sistema público no puede garantizar tiempo real con el fallback horario. Suprimir publicidad con copia no confiable.
- Filtro combinado sin resultados, paginación vacía, URL directa, botón Atrás y caché tras expiración: interfaz consistente y reversible.
- Vista `/energia/`, cuenta y flujo de alquiler: idénticos al comportamiento previo.

## Archivos y módulos relacionados

- `wp-content/themes/blocksy-child/inc/tmd-inventory-api.php` — criterio SSR, modelo público, tarjetas, detalle, filtro y contenedor de carrusel.
- `wp-content/themes/blocksy-child/assets/js/tmd-inventory-api.js` — activación del filtro, URL, conteos, paginación y tarjetas dinámicas.
- `wp-content/themes/blocksy-child/assets/css/tmd-inventory-api.css` y `assets/css/tmd-catalog.css` — carrusel, chips, badges, diseño adaptable y contraste.
- Página `/equipos/` — comprobar composición de WordPress antes de insertar el carrusel para evitar contenido duplicado.
- `Desktop/Inventario/functions/src/application/usecases/PublicEquipmentCatalog.types.ts` y `PublicEquipmentCatalog.equipment.ts` — contrato/serialización pública.
- `Desktop/Inventario/functions/src/functions/listarEquiposWordpress.ts` — endpoint público existente, sin crear otro por defecto.
- `tests/test-tmd-inventory-api-js.js` y `tests/test-tmd-inventory-background-refresh.php` — ampliar pruebas existentes.
- `docs/domain/BUSINESS_RULES.md`, `docs/domain/INVENTORY.md` y `docs/domain/COMMERCE.md` — restricciones obligatorias.

## Criterios de aceptación

1. `/equipos/` conserva menú, sidebar y tarjetas; añade carrusel promocional arriba del encabezado/listado, únicamente con al menos una campaña válida.
2. El banner comunica que es **solo venta de usados**, tiene CTA que aplica el filtro real y es usable en escritorio, tableta, móvil y teclado.
3. El filtro `api_promocion=1` funciona al cargar URL directamente y después de interacciones, combina los demás filtros y permite quitarse sin perder navegación normal.
4. Cada montacargas con descuento válido muestra su porcentaje individual correcto: 15 %, 20 %, 25 % u otro valor **solo si está aprobado y respaldado**.
5. Ningún equipo sin promoción, vendido, alquilado, nuevo, de baterías o solo de alquiler exhibe descuento ni aparece en el filtro.
6. Todas las tarjetas renderizadas inicialmente por PHP y las creadas después por JS muestran exactamente el mismo badge; la ficha repite la información autorizada.
7. Sin campañas vigentes, no hay banner vacío, CTA roto ni promociones ficticias; el catálogo funciona igual que antes.
8. El contenido no afirma precios inventados, «hasta X %», cupones, vigencia limitada ni condiciones que no estén documentadas.
9. No se habilitan funcionalidades de comercio electrónico, no se duplican datos de inventario y no se agregan consultas síncronas por visita.
10. El resultado pasa comprobaciones de accesibilidad, diseño responsive, tests focalizados y regresiones de `/energia/`.

## Validación

- Pruebas unitarias: elegibilidad de usados/venta, rango y aprobación de porcentajes, vigencia, fuente incompleta, ausencia de campos y descuento por ID.
- Pruebas de integración: salida de Cloud Function, filtro SSR `api_promocion=1`, paridad PHP/JS, chip, reset, paginación, URL/`popstate` y ficha.
- Regresiones: ejecutar `tests/test-tmd-inventory-background-refresh.php` y `tests/test-tmd-inventory-api-js.js`, más pruebas nuevas de contratos públicos en Inventario.
- Visual: comparar con captura actual a 1440 px, tableta y móvil; verificar scroll, focos, textos y controles del carrusel con teclado.
- Producción: solo tras aprobación, respaldo verificado, despliegue mínimo por repositorio y revisión del endpoint real y del catálogo. No publicar cifras de mockups.

## Riesgos

- Porcentaje promocional sin precio de referencia auditable genera publicidad potencialmente engañosa.
- El endpoint actual no transmite las propiedades requeridas; una implementación solo en WordPress mostraría etiquetas sin respaldo.
- El fallback de caché puede mostrar equipos que cambiaron de estado; deben evitarse mensajes comerciales basados en copias no confiables.
- Colocar carrusel duplicado en contenido WordPress y plantilla rompe jerarquía; elegir una única fuente de render.
- CSS o JS globales podrían alterar el catálogo de energía; aislar clases y eventos a `/equipos/`.

## Decisiones pendientes (no bloquear redacción del SPEC)

1. **Porcentajes por equipo:** quién aprueba, cuál es la base verificable y si la venta negociada permite publicarlos. Mientras no exista, usar únicamente «Oportunidad de compra».
2. **Selección de equipos:** manual por comerciales vs candidatos por edad superior a 6 años; regla automática **no aprobada**.
3. **Gestión comercial:** rol autorizado, controles de aprobación y bitácora en Inventario.
4. **Material del carrusel:** fotografías reales autorizadas, copy final y diapositivas disponibles. No exigir tres campañas.
5. **Frecuencia de actualización e invalidación de cache:** confirmar mecanismo mínimo seguro para retirar promociones al vender un equipo.
6. **Contacto:** conservar «Cotizar» vigente. Ajustar texto específico de compra solo si se confirma el flujo comercial, sin introducir asignación individual todavía.
