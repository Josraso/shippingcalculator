# Changelog

## 2.3.1 — 2026-12-15

- **Arreglado:** la 2.3.0 daba error en todos los cálculos (llamaba a una función que PrestaShop no tiene). También en la prueba con provincia.

## 2.3.0 — 2026-12-15

- **Arreglado:** faltaban transportistas. A un visitante sin identificar solo se le mostraban los transportistas del grupo «Visitante»; ahora cuentan también los de «Invitado» y «Cliente», que es lo que tendrá al comprar.
- **Arreglado:** transportistas por importe que no salían. Si el transportista tiene guardado un tipo (peso o importe) pero sus precios para esa zona están en el otro, ahora se usan los que tiene.
- **Nuevo:** «Probar el cálculo» en la configuración: eliges producto, combinación, cantidad, país y provincia y te dice, transportista por transportista, si sale, con qué precio y, si no sale, por qué (zona, grupos, tramos, peso máximo, transportistas del producto…).

## 2.2.1 — 2026-12-15

- **Arreglado:** los transportistas de módulo con los tramos de precio o peso puestos a mano (como GLS) volvían a no dar precio. Ahora se calculan con sus tramos, como en el carrito. Solo los que calculan el precio con su propio módulo (MBE…) salen con «Se calcula al hacer el pedido».

## 2.2.0 — 2026-12-15

- **Arreglado en PrestaShop 9:** la calculadora no daba precio (usaba una función de precios que ya no existe).
- **Arreglado:** salía «Gratis» cuando el transportista no tenía precio para ese peso o zona; ahora se respeta lo que hace la tienda (precio del rango más alto o transportista desactivado fuera de rango) y no salen transportistas sin precios en esa zona.
- **Arreglado:** al cambiar de combinación (talla, color…) la calculadora dejaba de funcionar. Ahora sigue funcionando, recuerda el país y la provincia y recalcula sola. También funciona en la vista rápida de los listados.
- **Arreglado:** los transportistas marcados se perdían al editar un transportista (PrestaShop le cambia el número). Ahora se guardan por transportista y los de la versión anterior se pasan solos.
- **Cálculo como en el carrito:** peso de la combinación, cantidad elegida, precio con descuentos, envío gratis por importe o peso de la tienda, gastos de manipulación, coste adicional de envío del producto, IVA del transportista y moneda del cliente. Respeta los transportistas asignados al producto, sus medidas y peso máximos y los grupos de clientes.
- **Nuevo:** sale marcado el país (y la provincia) del cliente, o el de la tienda. Solo se ven provincias activas.
- **Nuevo:** opción para mostrar los transportistas de módulo (MBE…) con «Se calcula al hacer el pedido», y título del bloque configurable.
- Todo en castellano, también los mensajes de error, que ahora dicen qué pasa. Productos virtuales sin calculadora.
- Actualizaciones automáticas desde el servidor de josra.
- Limpieza: fuera plantillas, JS y CSS que no se usaban y la tabla que nunca se llegaba a crear.

## 2.1.0 — 2025-03-03

- Versión subida a GitHub: calculadora en la ficha de producto con selección de transportistas.
