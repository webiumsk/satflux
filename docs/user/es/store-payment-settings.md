---
title: "Ajustes de pago de la tienda"
category: payments
order: 4
meta_description: "Configure los tiempos de las facturas y los enlaces CSS públicos de la tienda."
updated: 2026-12-14
---

# Ajustes de pago de la tienda

## Tiempos de pago

Los ajustes de la tienda muestran los tiempos en minutos:

- La caducidad de las facturas y el temporizador admiten **de 1 a 34 560 minutos**.
- La supervisión de pagos admite **de 10 a 34 560 minutos**.

Son valores predeterminados de la tienda. Cambiarlos no elimina una retención existente del cambio de monedero ni modifica los plazos de facturas anteriores.

## Confirmaciones on-chain

En la pestaña **Pago**, **Considerar factura liquidada cuando el pago tenga** determina cuántas confirmaciones de bloque necesita un pago Bitcoin on-chain para que su factura quede liquidada: **1**, **2** o **6**. Los pagos Lightning se liquidan en cuanto se reciben y no se ven afectados.

Una tienda que antes liquidaba con pagos sin confirmar sigue mostrando esa opción hasta que la cambie. Las versiones más recientes de BTCPay Server ya no liquidan pagos sin confirmar y tratan esa opción como 1 confirmación.

## Idioma del checkout

Lo que ofrece la pestaña **Apariencia de checkout** depende de la versión de BTCPay Server que usa su cuenta:

- **Idioma para los clientes** - elija uno de los idiomas instalados en el servidor de pagos o mantenga **Idioma predeterminado del servidor**. Se aplica al checkout, los recibos, las solicitudes de pago, el punto de venta, los crowdfunds y las demás páginas que ven sus clientes. Los clientes no pueden cambiarlo en la página, y los textos que el idioma elegido no cubre permanecen en inglés. Como el resto de opciones de esta pestaña, forma parte de la personalización de pago de la tienda.
- En servidores anteriores, la pestaña ofrece en su lugar un idioma predeterminado del checkout y la detección automática del idioma del navegador del cliente.
- Cuando una nota sustituye estos controles, el administrador de Satflux establece el idioma para toda la tienda. Póngase en contacto con soporte para cambiarlo.

Un idioma que falta en la lista todavía no está instalado en el servidor de pagos - póngase en contacto con soporte para que lo añadan.

## CSS personalizado

Los enlaces CSS personalizados deben usar una URL HTTP o HTTPS completa. Corrija los enlaces no admitidos antes de guardar.
