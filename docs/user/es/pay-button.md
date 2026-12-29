---
title: Pay Button
category: payments
order: 2
meta_description: Añada un botón de pago Bitcoin a su sitio con un fragmento HTML.
updated: 2026-12-29
---

# Pay Button

Un **Pay Button** es un fragmento HTML para recibir Bitcoin o Lightning en su sitio, por ejemplo para propinas o donaciones.

## Crear un botón

1. Abra **Pay Button** en su tienda.
2. Elija el importe fijo o elegido por el cliente y la moneda.
3. Copie el HTML generado y péguelo en su página.

El visitante abre la pantalla de pago al pulsar el botón. Para una tienda completa, utilice la integración con WooCommerce en lugar de botones individuales.

## Dirección de retorno tras el pago

La **Redirección del navegador** opcional es la página a la que vuelve el cliente después de pagar. Debe ser una dirección HTTP o HTTPS completa, como `https://example.com/thanks?order=123`. Se rechazan las rutas relativas y otros esquemas de URL. Corrija las direcciones no válidas antes de copiar el código generado.

Si el código de su sitio contiene `redirectURL`, es anterior y no devuelve al cliente a esta dirección. Genere el código de nuevo y sustitúyalo en su sitio.

Para recibir avisos de pagos, configure las reglas de correo de la tienda. El botón no envía notificaciones a su servidor.
