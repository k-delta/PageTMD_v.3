# Diseño: encabezados de los catálogos de equipos y baterías

## Intención

Dar a `/equipos/` y `/energia/` una jerarquía superior inspirada en la referencia: conservar el título actual y sumar debajo un banner visual corto que ayude a orientar a quien consulta el catálogo.

## Alcance

- Mostrar el banner solo en las páginas 49 (`equipos`) y 63 (`energia`).
- Mantener los títulos “Equipos disponibles” y “Baterías disponibles”.
- Usar un mensaje distinto por catálogo, sin cupones, descuentos, precios ni promesas comerciales.
- Tomar la imagen de un equipo o una batería publicados en el inventario local ya consumido por el catálogo. Si ningún registro trae una imagen válida, conservar el banner con texto y enlace.
- Llevar el botón a los resultados del mismo catálogo.
- En ficha individual, conservar la vista de detalle sin el banner del listado.
- Mantener filtros, tarjetas, promociones existentes y comportamiento de paginación.

## Dirección visual

Banner de fondo azul claro, borde discreto y esquinas redondeadas; texto azul marino a la izquierda, imagen real del inventario a la derecha y CTA amarillo. En móvil, contenido apilado y legible, sin desbordamiento horizontal.

## Copy

- Equipos: “Explora los montacargas disponibles”. Texto de apoyo: “Revisa sus características técnicas y solicita una cotización desde cada ficha”. CTA: “Ver equipos”.
- Baterías: “Explora las baterías disponibles”. Texto de apoyo: “Consulta voltaje, capacidad y condición antes de solicitar una cotización”. CTA: “Ver baterías”.

## Enfoques considerados

1. Cambiar el contenido administrado de cada página: hace persistente el marcado en WordPress, pero requeriría escrituras y backups de contenido.
2. Añadir el banner desde el renderizado del bloque de título en el tema hijo: mantiene el contenido administrado intacto y permite limitar el cambio a las dos páginas. Este es el enfoque elegido.

## Fuera del alcance

- Carrusel de campañas, cupones, porcentajes de descuento o claims de disponibilidad distintos de los resultados actuales.
- Cambios a filtros, tarjetas, fichas, promociones existentes, navegación global o datos de Inventario/Firebase.
- Escrituras en WordPress productivo, despliegue o cambios de infraestructura.
