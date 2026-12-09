---
title: Revisar pagos y gastos duplicados
category: invoicing
order: 13
updated: 2026-12-08
---

# Revisar pagos y gastos duplicados

## Asociar un pago con un gasto existente

En **Pagos** de su empresa, elija la conciliación de gastos para un movimiento
saliente sin conciliar. Revise el gasto propuesto y confirme la asociación. Se
ofrecen los gastos sin movimiento bancario asociado con el mismo importe positivo
completo y la misma moneda, tanto pendientes como ya marcados como pagados. Primero
aparecen los que además comparten el símbolo variable del pago; si el pago no tiene
símbolo variable, cuenta en su lugar una referencia del documento coincidente. Si
el símbolo variable del pago difiere del del gasto, la coincidencia de la referencia
del documento no se tiene en cuenta. El resto se marca como coincidencia solo por importe, ordenado
desde la fecha más cercana al pago - así se asocia un pago con tarjeta sin símbolo
variable. Antes de confirmar una propuesta de este tipo, compruebe el proveedor y
la fecha. Los pagos parciales, superiores y los correos con dirección de pago no
verificada no son aptos.

Pase el cursor sobre el texto de la contraparte de un movimiento, enfóquelo con el
teclado o tóquelo para ver la descripción completa del pago, la cuenta de la
contraparte y el símbolo variable.

La confirmación marca un gasto pendiente como pagado con la fecha contable del
banco. Un gasto que ya marcó como pagado solo se asocia y conserva su propia fecha
de pago. En ningún caso se crea otro gasto. Las asociaciones obsoletas o conflictivas se rechazan.
Actualice la lista y revise los datos antes de volver a intentarlo.

Eliminar la asociación no cambia el estado de pago del gasto. Revise el gasto por
separado si también necesita corregir ese estado.

## Posibles gastos duplicados

Al introducir o editar un gasto, revise los avisos de posibles duplicados. Comparan
el número de documento, importe y moneda, o el título, fecha de recepción, importe
y moneda. No verifican que se trate del mismo proveedor.

Abra el registro existente propuesto para comprobarlo. El aviso no fusiona ni
elimina datos y no impide guardar un gasto independiente legítimo.

En la facturación local, las sugerencias se calculan en su dispositivo sin enviar
los datos locales de gastos al servidor.

Tras asignar las columnas en **Importar gastos**, la vista previa compara los
gastos existentes y las filas repetidas del archivo. Muestra hasta veinte avisos.
Revíselos antes de importar; la similitud no omite filas ni cambia las reglas de
conflicto de números internos. Los fallos de la comprobación se muestran por
separado y no significan que no existan duplicados.
