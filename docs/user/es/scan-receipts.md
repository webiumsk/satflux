---
title: Escanear recibos
category: invoicing
order: 14
updated: 2026-12-28
---

# Escanear recibos

Añada a sus gastos los recibos de cajas eslovacas eKasa sin teclearlos. El código QR identifica el recibo y el servicio público de verificación de la Administración Financiera eslovaca devuelve sus datos.

## Añadir recibos

1. Abra **Gastos** y seleccione **Escanear recibos**.
2. Lea el código de una de estas formas:
   - **Activar cámara** y sostener el código QR del recibo delante de la cámara. Puede mostrar un recibo tras otro.
   - **Subir fotos** - puede elegir varias fotos a la vez.
   - En el campo **Código del recibo**, escriba el UID impreso en el recibo o use un lector USB de códigos QR, como los de las cajas de las tiendas: haga clic en el campo y lea el código.
3. Revise el proveedor, la fecha y el importe. Puede modificarlos.
4. Seleccione **Añadir a los gastos**. Hasta entonces, los recibos solo existen en esta página.

Si la cámara del ordenador no enfoca un código QR pequeño, escanee los recibos con el teléfono.

## Escanear con el teléfono

1. En la página de escaneo del ordenador, seleccione **Escanear con el teléfono**. Aparece un código QR.
2. Escanéelo con la cámara del teléfono y abra el enlace. El teléfono no necesita ninguna aplicación ni iniciar sesión.
3. Active la cámara en el teléfono y escanee un recibo tras otro, o seleccione **Hacer una foto de un recibo**. Para enviar fotos que ya tiene, seleccione **Subir fotos**. Si eKasa no confirma un recibo, el teléfono pide una foto.
4. Revise los recibos en el ordenador y seleccione **Añadir a los gastos**. Aparecen allí en unos segundos.

El código QR funciona durante una hora y cada recibo enviado lo prolonga, hasta un máximo de 12 horas. Un código QR nuevo o **Terminar el escaneo con el teléfono** anula el anterior. Si todavía funciona un código mostrado antes o en otro dispositivo, la página lo indica y permite anularlo. Quien tenga el código puede enviarle recibos, pero no ve sus gastos. Los recibos pertenecen a la empresa en cuya página se mostró el código. Las páginas de otras empresas solo muestran cuántos recibos no pueden abrir y permiten eliminarlos, por ejemplo si alguien le envió recibos no deseados.

Puede cerrar la página del ordenador mientras escanea. Los recibos le esperan durante 7 días. Si el teléfono pierde la conexión, mantenga abierta su página hasta que los recibos aparezcan como enviados. Si eKasa no confirmó un recibo y su foto llega después de añadirlo, seleccione **Guardar foto** para guardarla. Si el teléfono envía otra foto de un recibo que ya tiene una, la página conserva la primera. Si el recibo necesita una foto, la otra aparece cuando vuelva a abrir la página después de añadir el recibo. Para usarla, guarde la imagen de la página y adjúntela al gasto.

## Qué se guarda

El gasto se guarda como pagado el día de la compra, en euros y con el identificador del recibo como número de documento. Los números de empresa, fiscal y de IVA, el desglose del IVA y los artículos están en la nota interna. Si pagó con tarjeta, puede vincular después el movimiento bancario en **Pagos**, consulte [Revisar pagos de gastos](/documentation/expense-payment-review).

Un recibo que ya está entre los gastos de la empresa no se añade otra vez. La página avisa de un gasto con el mismo título, fecha e importe.

- **Pago de una factura:** un recibo así no aparece seleccionado. Añádalo solo si la factura no está entre sus gastos; de lo contrario, el importe contaría dos veces.
- **eKasa no conoce el recibo o no responde:** un recibo de una caja sin conexión puede aparecer más tarde en eKasa, y su código contiene la fecha y el importe. Compruébelos, complete el proveedor y añada el recibo. Los demás recibos solo llevan el UID en el código y no se pueden añadir hasta que eKasa los confirme, porque la página no sabría si ya los tiene. Compruebe el UID o inténtelo más tarde. Si aun así introduce ese recibo como un gasto normal, busque primero su fecha e importe entre sus gastos: el formulario no reconoce un recibo guardado con su otro código. Use el UID como número de documento para que la página de escaneo encuentre después el gasto.
- **Los documentos no válidos, ingresos y retiradas de efectivo** no se pueden añadir.

## Foto del recibo

La foto solo se guarda cuando los datos no están confirmados: eKasa no encontró el recibo, no respondió, o usted cambió la fecha o el importe. Entonces se guarda con el gasto una versión reducida de la foto subida; si escaneó el código con la cámara, puede adjuntar una. La página muestra la foto antes de guardarla; selecciónela para ampliarla. Compruebe que muestra este recibo, sobre todo si llegó del teléfono, porque Satflux no lo compara. Si la foto no se guardó, por ejemplo porque cerró la página, vuelva a escanear el recibo y la página le ofrecerá añadirla. La foto de un recibo que coincide con eKasa no se guarda. Pregunte a su contable si los datos de eKasa bastan como justificante.

## Límite de extracciones

Cada recibo con datos de eKasa que añade a los gastos usa una extracción del mismo límite que la lectura de archivos ISDOC y PDF. Cada recibo cuenta una vez, aunque anule su gasto y lo añada de nuevo. Ver un recibo escaneado, quitarlo o completarlo a mano no usa ninguna. La página muestra las extracciones restantes; Enterprise no tiene límite. Cuando se agoten, introduzca el recibo como un gasto normal.

## Privacidad

Su navegador envía el código del recibo directamente a la Administración Financiera eslovaca, no a través de Satflux. Satflux solo recibe un número que cuenta el recibo una vez, nunca el código del recibo ni sus datos. Se crea con su clave, por lo que Satflux no puede saber a qué recibo corresponde. El código QR de una foto se lee en su navegador. Los recibos del teléfono, incluidas las fotos, se cifran en el teléfono y solo pueden leerlos sus dispositivos con la frase de recuperación. Satflux los guarda cifrados hasta que los añada o los quite. Si no, los elimina automáticamente después de 7 días. El gasto guardado y la foto forman parte de sus datos cifrados.

El escaneo está disponible con la facturación local. Añada los recibos de otros países como gastos normales.
