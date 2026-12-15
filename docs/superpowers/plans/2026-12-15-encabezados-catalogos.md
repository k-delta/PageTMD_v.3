# Encabezados de catálogos Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rediseñar los encabezados de `/equipos/` y `/energia/` y añadir bajo cada título un banner visual con copy neutro.

**Architecture:** Un filtro `render_block_core/group` del tema hijo reconoce los dos grupos de encabezado por página y añade el banner en el renderizado. La imagen se selecciona de los registros activos que ya entrega el inventario en caché. Un ancla en el contenedor de resultados da destino a los CTA; CSS compartido del catálogo aplica la composición y el ajuste móvil.

**Tech Stack:** PHP, WordPress Gutenberg `render_block_core/group`, CSS y el modelo de inventario existente.

**Spec:** `docs/superpowers/specs/2026-12-15-encabezados-catalogos-design.md`

## Global Constraints

- Limitar el banner a las páginas 49 (`equipos`) y 63 (`energia`).
- Conservar los títulos “Equipos disponibles” y “Baterías disponibles”.
- Usar solo imágenes que ya provengan del inventario publicado; si no hay imagen, mostrar el texto y CTA sin imagen.
- El CTA apunta al contenedor de resultados del catálogo actual.
- No introducir afirmaciones de precios, descuentos, cupones o disponibilidad fuera de los datos vigentes del catálogo.
- No alterar filtros, tarjetas, promociones, fichas ni páginas distintas de los dos catálogos.
- No escribir contenido ni datos en WordPress productivo, y no desplegar.

## Review Focus

- La ruta de ficha individual no debe mostrar un banner del listado; revisar la guarda por `ficha`.
- Un registro sin imagen no debe dejar una columna vacía; revisar la clase y el CSS de fallback.
- Los dos CTA deben apuntar a un ID único presente en el HTML de resultados; revisar ambos catálogos.
- La regla del filtro de bloques debe coincidir solo con los grupos de título de las páginas 49 y 63; revisar nombres de clase y condiciones.
- El contenido debe apilarse en móvil sin ocultar el CTA ni provocar overflow; revisar las reglas adaptables y el ancho máximo.

---

### Task 1: Renderizar los banners sobre los resultados del inventario

**Files:**
- Modify: `wp-content/themes/blocksy-child/inc/tmd-inventory-api.php`

**Interfaces:**
- Consumes: `tmd_inventory_api_items_by_type('montacargas'|'bateria')` y los grupos existentes `tmd-catalog-heading-row` / `tmde-heading-row`.
- Produces: un banner con copy de la SPEC y una imagen opcional del inventario; los resultados llevan `id="tmd-api-results"` en las dos páginas de catálogo.

- [x] Añadir el renderizado del banner desde `render_block_core/group`, limitado a páginas 49 y 63 y a las clases exactas del encabezado.
- [x] Omitir el banner cuando `ficha` esté presente; elegir la primera imagen válida del catálogo local y permitir el banner sin imagen.
- [x] Añadir el destino accesible `tmd-api-results` al contenedor de resultados solo en las dos páginas objetivo.
- [x] Ejecutar `php -l wp-content/themes/blocksy-child/inc/tmd-inventory-api.php`.

### Task 2: Aplicar la composición visual adaptable

**Files:**
- Modify: `wp-content/themes/blocksy-child/assets/css/tmd-inventory-api.css`

**Interfaces:**
- Consumes: las clases del banner emitidas por Task 1.
- Produces: título más visible y banner azul claro con CTA amarillo, imagen a la derecha en escritorio y contenido apilado en móvil.

- [x] Estilizar los títulos y el banner con selectores limitados a las páginas 49 y 63; incluir estados de foco visibles y el caso sin imagen.
- [x] Revisar contraste, ajuste de textos largos y composición móvil según los criterios de la SPEC.
- [x] Ejecutar `git diff --check` y una revisión completa del diff.
