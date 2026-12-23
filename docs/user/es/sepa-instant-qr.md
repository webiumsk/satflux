---
title: SEPA Instant QR (pagos bancarios en euros)
category: payments
order: 5
meta_description: Acepta transferencias bancarias en euros mediante un código QR SEPA Instant junto con Bitcoin.
---

# SEPA Instant QR (pagos bancarios en euros)

**SEPA Instant QR** permite aceptar **transferencias bancarias en euros** al pagar: el cliente escanea un código QR con su aplicación bancaria y envía una transferencia SEPA Instant. Esta opción complementa tus pagos con Bitcoin y Lightning.

## Configuración

1. Abre tu tienda y entra en **SEPA Instant QR**.
2. Introduce los datos de la cuenta bancaria que recibirá las transferencias en euros y activa el método.
3. Opcionalmente, configura el envío de notificaciones bancarias directamente a la dirección de correo bancario de la tienda. Los mensajes compatibles de Tatra banka pueden confirmar automáticamente los pagos recibidos tras su verificación.

## Verificación del correo bancario

La confirmación automática requiere un origen bancario verificado y una cuenta receptora, una referencia de pago, un importe y una moneda coincidentes. Los mensajes con pruebas ausentes o ambiguas no marcan una factura como pagada. Cuando la verificación automática no esté disponible, comprueba la transferencia en tu aplicación bancaria y confírmala manualmente.

El operador del servidor debe configurar un verificador de correo bancario de confianza. La entrega por un proveedor de correo electrónico no verifica por sí sola el banco remitente. Los formatos de notificación no admitidos y las versiones antiguas del plugin requieren verificación manual. El tiempo de confirmación depende de la entrega y el procesamiento de la notificación bancaria; no se garantiza una confirmación inmediata. FIO utiliza un intervalo de consulta limitado por el banco.

Los mensajes clásicos de texto sin formato compatibles de Tatra banka pueden confirmar pagos automáticamente tras verificar la firma bancaria, la cuenta receptora, la referencia, el importe y la moneda. Otros formatos, los mensajes sin firma y los correos de SLSP requieren verificación manual. La compatibilidad se limita al formato clásico documentado; consulta al operador del servidor si el banco cambia sus notificaciones. La confirmación automática mediante Fio, Revolut Business, Wise y NOP sigue disponible.

## Revolut Business

Las tiendas con el plugin SEPA Instant QR en versión 0.9.0 o superior pueden confirmar transferencias entrantes completadas directamente mediante la **Revolut Business API** (requiere un plan Revolut Business con acceso API, Grow o superior). Una clave API de solo lectura de Revolut API Console basta para el sondeo de respaldo cada 60 segundos o la configuración manual del webhook; el registro automático del webhook requiere además permiso de escritura de webhooks. Si tu clave exige firma de solicitudes, genera un par de claves Ed25519 en los ajustes SEPA y pega su clave pública en esa clave API en Revolut API Console - generar el par por sí solo no lo registra en Revolut. La confirmación automática solo liquida abonos completados cuyos datos bancarios reales en Revolut coincidan con el IBAN original de la factura.

## Wise

Las tiendas con el plugin SEPA Instant QR en versión 0.9.0 o superior también pueden confirmar transferencias entrantes directamente mediante la **Wise API** (token API personal o empresarial desde Wise Settings -> API tokens). Para perfiles del EEE/UK, genera un par de claves RSA-2048 SCA en los ajustes SEPA y sube la clave pública en Wise -> Settings -> API tokens -> Manage public keys para que los extractos superen automáticamente la autenticación reforzada (PSD2 SCA). Opcionalmente registra un webhook en tiempo real `balances#credit` (verificado con la clave pública oficial RSA-SHA256 de Wise) junto con el sondeo de respaldo cada 60 segundos. Solo se liquidan abonos verificados cuya referencia estructurada (`paymentReference`) e IBAN real de Wise coincidan con la factura original. La documentación de la API de Wise limita actualmente el acceso a los extractos con tokens personales a cuentas con sede en EE. UU., Canadá, Australia, Nueva Zelanda, Singapur y Malasia. Tras la configuración, ejecuta **Probar backend de confirmación** - la prueba lee un extracto de tu cuenta - y confía en la confirmación automática de Wise solo cuando esa prueba se supere.

**Qué token de API de Wise usar.** Para confirmar pagos basta un token de solo lectura: el servidor lee el extracto de su saldo de Wise aproximadamente una vez por minuto y confirma un pago cuando coinciden la referencia, el importe y el IBAN receptor. Un token con acceso completo solo hace falta para el webhook en tiempo real - Wise avisa entonces al servidor en el momento en que llega un pago, y el servidor lee el extracto de inmediato en lugar de esperar al minuto siguiente. Con un token de solo lectura Wise rechaza el registro del webhook, y la página lo indica junto con la respuesta que dio Wise (este mensaje detallado requiere el plugin en versión 0.9.0.4 o superior - con un plugin más antiguo la página muestra solo un error general del servidor); sin el webhook, los pagos se confirman mediante el sondeo cada 60 segundos - siempre que **Probar backend de confirmación** tenga éxito con los ajustes guardados; un registro de webhook rechazado no dice nada al respecto.

**Advertencia:** un token con acceso completo puede hacer más que leer - la API de Wise le permite crear destinatarios y transferencias en su cuenta (que el dinero pueda salir realmente depende de las reglas de Wise para la cuenta). Se guarda cifrado en el servidor BTCPay y no vuelve a mostrarse, pero trátelo como una llave de la cuenta. Si le basta una confirmación en un minuto, quédese con un token de solo lectura.

## Dónde está mi pago

Cada pago pendiente o que necesita revisión cuya referencia empieza por `QR-` tiene un botón **Dónde está mi pago**. Consulta el diagnóstico público del notificador de pagos instantáneos NOP de la Administración Financiera de Eslovaquia y muestra la secuencia: ID de transacción creado, notificación bancaria guardada, asociada a la caja registradora, publicada y recibida.

Qué puedes esperar:

- **NOP conoce este ID** aparece en tiendas que confirman mediante NOP con un certificado eKasa y en pagos comunicados por una cuenta bancaria con notificaciones activadas (Tatra banka, SLSP).
- **NOP no ha visto este ID** es normal en tiendas con confirmación manual, mediante Fio o con correos bancarios que requieren revisión manual: sus referencias se generan localmente, por lo que NOP no tiene nada que mostrar aunque el dinero ya haya llegado y la factura esté confirmada. No significa que el cliente no haya pagado - comprueba tu cuenta bancaria.
- La secuencia nunca indica qué cuenta recibió el dinero. Comprueba la transferencia en tu aplicación bancaria antes de marcar un pago como pagado - satflux no confirma pagos desde esta pantalla.

[kdejemojaplatba.sk](https://www.kdejemojaplatba.sk/) es un visor independiente del mismo servicio y muestra los mismos datos.

## Notas

- Disponible para todas las cuentas, incluidas las de invitados.
- Los pagos llegan a **tu cuenta bancaria** - es una vía de pago en euros que controlas, separada de Bitcoin.
- Complementa la [facturación](/documentation/getting-started-with-invoicing) y la [conciliación de pagos bancarios](/documentation/bank-payment-matching), que permiten asociar las transferencias recibidas con tus facturas.
