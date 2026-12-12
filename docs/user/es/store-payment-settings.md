---
title: "Ajustes de pago de la tienda"
category: payments
order: 4
meta_description: "Configure los tiempos de las facturas y los enlaces CSS públicos de la tienda."
updated: 2026-12-12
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

Según la versión de BTCPay Server que usa su cuenta, la pestaña **Apariencia de checkout** ofrece un idioma predeterminado del checkout y la detección automática del idioma del navegador del cliente. Cuando una nota sustituye estos controles, el checkout usa un único idioma para toda la tienda, establecido por el administrador de Satflux, y los clientes no pueden cambiarlo en la página de checkout. Póngase en contacto con soporte para cambiarlo.

## CSS personalizado

Los enlaces CSS personalizados deben usar una URL HTTP o HTTPS completa. Corrija los enlaces no admitidos antes de guardar.
