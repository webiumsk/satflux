---
title: Importar gastos de SuperFaktura
category: invoicing
order: 12
updated: 2026-12-10
---

# Importar gastos de SuperFaktura

En su empresa, abra **Herramientas > Importar**, seleccione **Gastos** y después **Importar gastos**. También puede usar **Gastos > Importar**.

1. Seleccione el archivo XLSX de SuperFaktura o un archivo XLS/CSV.
2. Revise la asignación de columnas. La fecha de emisión y el total son obligatorios.
3. Inicie la importación y revise las filas importadas y omitidas, junto con sus motivos.
4. **Ver gastos** muestra los registros de todos los años.

La exportación actual de 33 columnas se reconoce automáticamente. Se conservan los números originales, fechas, importes y símbolos de pago. Los datos del proveedor, categoría, pagos y partidas se guardan en la nota interna. No se crean contactos de proveedores ni partidas de gastos independientes.

Un pago con fecha e importe suficiente en la moneda del gasto lo marca como pagado. Los pagos parciales y en otra moneda quedan pendientes de revisión, conservando sus datos originales. Los archivos antiguos que solo incluyen la fecha de pago mantienen el comportamiento anterior de pagado.

Los números internos existentes se omiten dentro de la empresa. Sin número interno se genera uno nuevo; volver a importar esas filas crea gastos nuevos.

Límites: **10 MB, 2.000 filas y 256 columnas** por archivo. Las filas no válidas o demasiado largas se omiten sin truncarlas. Las fórmulas se tratan como texto.

En la facturación local, el archivo se procesa en su navegador y se guarda con los datos cifrados existentes. Guarde su frase de recuperación. Los adjuntos PDF se importan por separado.


## Buscar y filtrar gastos

Acote la lista con los botones de estado y el periodo de emisión. Al abrir se muestra el año actual; puede elegir todas las fechas, un periodo predefinido o límites propios. Abra **Más** para filtrar el importe, el vencimiento y el texto. La búsqueda incluye el número interno, el número del documento del proveedor, el título, el símbolo variable y las notas.

Confirme los campos avanzados con **Filtrar**. En el móvil, use el panel de filtros. **Borrar filtros** (en el móvil **Borrar todo**) elimina la búsqueda y los demás criterios. Al cambiar los filtros aplicados se borra la selección actual. Los totales y **seleccionar todo** usan el resultado filtrado completo, incluidos los registros de otras páginas.

## Valores iniciales de un gasto nuevo

El símbolo variable sigue los dígitos del número del documento, incluidos los ceros iniciales. La fecha de entrega sigue la fecha de recepción. Al editar manualmente uno de estos valores, se detiene su vínculo. Se conservan los valores explícitos extraídos de un adjunto; los gastos existentes mantienen sus valores guardados. Una fecha de entrega borrada manualmente permanece vacía después de guardar y volver a abrir.

Si el número de documento contiene más de 32 dígitos, el símbolo variable automático queda vacío y se conserva el número de documento. Al acortar el número, vuelve a aplicarse el valor predeterminado mientras no se edite el símbolo manualmente.

Los cambios locales de gastos esperan a que termine la conciliación bancaria en curso antes de guardarse. Si el navegador no puede coordinar los cambios, recargue la pestaña o utilice un navegador actualizado. Si no se puede confirmar un resultado, recargue y compruebe el registro guardado antes de realizar otro intento. Las modificaciones deliberadas posteriores de un gasto pagado conservan su estado de pago existente.

Desvincule el pago bancario antes de cambiar el importe o la moneda del gasto vinculado. Las conciliaciones sin conexión se vuelven a confirmar tras la sincronización. Si un vínculo requiere revisión, se muestra un aviso en Pagos y en el gasto; elimine el vínculo pendiente antes de volver a conciliar. Se conservan las demás conciliaciones y los pagos registrados por separado. Utilice clientes actualizados en todos los dispositivos.

## Resumen de gastos

El resumen bajo **Gastos** incluye todos los documentos que coinciden con los filtros actuales, en todas las páginas. Muestra el número, el total y el importe de los gastos no pagados. Seleccionar filas no modifica el resumen. Cada moneda tiene sus propios totales.

El importe de los gastos no pagados suma los importes completos de los documentos no marcados como pagados. Los pagos parciales guardados en las notas de importación no se deducen automáticamente; revise esos documentos antes de usar esta cifra como saldo pendiente.

## Adjuntos PDF en un gasto individual

Abra un gasto y añada su PDF. En la facturación local, los adjuntos y los campos extraídos se guardan con sus datos locales cifrados. Cada adjunto local puede ocupar como máximo **10 MiB**. En el formulario de creación o edición, pulse **Guardar** para guardar los adjuntos pendientes. En la página de detalle del gasto se guardan inmediatamente al terminar u omitir el procesamiento ISDOC opcional.

Justo después de seleccionar un archivo, la aplicación solicita permiso para procesarlo temporalmente en el servidor y comprobar si contiene ISDOC o datos Factur-X / ZUGFeRD incrustados o texto legible de factura PDF. Puede conservar el adjunto sin procesarlo. El adjunto muestra el estado y permite repetir la comprobación. Si se encuentran datos compatibles, confirme la extracción por separado. La comprobación y la extracción se realizan antes de **Guardar** en el formulario; no se puede guardar mientras haya una decisión pendiente. Cada extracción correcta se descuenta una vez de su límite o créditos existentes. No se realiza OCR: puede adjuntar los documentos que solo contienen imágenes e introducir sus datos manualmente. Además de un PDF, puede adjuntar un archivo ISDOC independiente (`.isdoc` o `.xml`) o un paquete ISDOCX (`.isdocx`). El paquete se lee a partir de su entrada ISDOC y se conserva como un adjunto que solo se puede descargar.

Un PDF con datos de factura **Factur-X / ZUGFeRD** incrustados - el XML que muchos proveedores alemanes y franceses incluyen en el PDF - se lee a partir de esos datos en lugar del texto visible: proveedor, número de factura, fechas de emisión, entrega y vencimiento, importe y moneda. La fecha de entrega es la indicada en los datos; si falta, el final del periodo facturado; si falta, la fecha de emisión. El importe es el importe a pagar, o el total de la factura cuando no queda nada por pagar; una nota de crédito es negativa. El IBAN del proveedor solo se rellena cuando hay un único pago por transferencia bancaria al proveedor sin anticipo, y una referencia de pago solo se convierte en símbolo variable cuando es un número de 10 dígitos como máximo. Los datos de pago procedentes de estos datos siempre requieren revisión, igual que en los PDF con texto, y por sí solos nunca marcan el gasto como pagado ni habilitan el QR de pago. Compruebe los valores con la factura impresa. Si los datos incrustados no se pueden leer, no se extrae nada y no se usa el texto visible en su lugar; introduzca los campos manualmente. Un PDF que también contiene ISDOC se lee a partir de ISDOC.

Un archivo independiente de **XML de factura electrónica** (`.xml`) en sintaxis UBL o Cross Industry Invoice (CII) - el formato de Peppol, XRechnung y otras facturas electrónicas EN 16931 - se lee con las mismas reglas: proveedor, número de factura, fechas, importe y moneda, y el símbolo variable solo a partir de una referencia numérica de 10 dígitos como máximo (en UBL se acepta el prefijo `/VS`). El IBAN del proveedor solo se rellena cuando el documento no es una nota de crédito, el pago es una única transferencia bancaria, no hay anticipo y el archivo no indica un beneficiario distinto. El nombre de la cuenta indicado en el archivo no se compara con el proveedor, así que confirme el destinatario durante la revisión del pago. En UBL el proveedor es la razón social; si falta, el nombre comercial, y la fecha de entrega es la fecha de devengo del impuesto; si falta, la fecha de entrega; si falta, el final del periodo facturado; si falta, la fecha de emisión. Una nota de crédito UBL pasa a ser negativa porque se invierte el signo de su importe. Una nota de crédito que ya indica un importe negativo resulta por tanto positiva; compruebe el signo del importe extraído. Los datos de pago del archivo siempre requieren revisión y por sí solos nunca marcan el gasto como pagado ni habilitan el QR de pago. La extracción solo se ofrece cuando el archivo indica el número de factura, la fecha de emisión, el nombre del proveedor, la moneda y el importe, y es una factura o una nota de crédito; las líneas y otros datos no se comprueban. Un archivo XML sin estos campos, o que no es una factura electrónica de este tipo ni ISDOC, no ofrece extracción; puede conservarlo como adjunto e introducir los campos manualmente.

Los PDF con texto generan un borrador parcial a partir de etiquetas de factura reconocidas en eslovaco, checo, inglés, alemán, polaco o español. El nombre del proveedor se toma de una etiqueta como **Proveedor** o **Vendedor**. Si el documento no tiene esa etiqueta, la aplicación puede estimar el proveedor: la única empresa que indica su propio número fiscal o de registro antes de un cliente etiquetado con otro nombre. Una estimación se señala en el formulario y en la vista previa y nunca incluye una cuenta bancaria. Una estimación que coincide con la razón social o el nombre comercial guardados para su empresa se descarta; un nombre escrito de otra forma en el documento puede no reconocerse como suyo. Compruébela con el documento original. Un **$** sin más se interpreta como USD salvo que el documento mencione alguna de las pocas otras monedas o países con dólar que se reconocen; en ese caso la moneda queda vacía. Una moneda en dólares fuera de esa lista puede por tanto rellenarse como USD, así que compruebe la moneda con la factura original. Pueden tener hasta **25 páginas**, dentro del límite existente de **10 MiB** por adjunto. Los campos ausentes, contradictorios o incompatibles quedan sin rellenar y no borran el proveedor ni la cuenta guardados. Compare los valores con el documento original. En los formularios de creación o edición, guarde después de revisarlos. En el detalle del gasto, la extracción de texto abre una vista previa; solo **Guardar valores extraídos** modifica el gasto. **Conservar solo el adjunto** mantiene sus campos. La extracción ISDOC existente en el detalle sigue aplicando los datos tras su confirmación. Los datos de pago de PDF con texto siempre requieren revisión y nunca marcan el gasto como pagado ni habilitan automáticamente el QR de pago. Si el importe extraído no tiene moneda, seleccione la moneda que figura en la factura antes de guardar.

Cuando un PDF con texto muestra además un **código QR de pago impreso por el proveedor** - PAY by square, un código EPC (SEPA) o QR Platba -, al confirmar la extracción también se lee ese código. Su navegador dibuja las tres primeras páginas y busca el código en ese dibujo; ni el dibujo ni el código se envían a ningún sitio y no se cuenta ninguna extracción adicional. El código solo rellena lo que el texto dejó vacío: IBAN del proveedor, símbolo variable, constante y específico y, si el texto identifica el documento como factura pero no indica importe, el importe a pagar con su moneda. Una moneda indicada en el texto nunca se sustituye; si el código está en otra moneda, su importe no se toma. La fecha de un código no se usa como fecha de vencimiento, porque a menudo es la fecha de emisión. Si el texto y el código indican una cuenta o un símbolo variable distintos, no se rellena ninguno de los dos valores y el formulario lo advierte. Un valor que ya estaba en el formulario, como la cuenta de un contacto seleccionado o un valor que usted escribió, se conserva y el aviso lo indica; un símbolo variable que solo se derivaba del número del documento se borra. Una cuenta impresa que difiere de la del código puede significar que la factura ha sido manipulada; verifíquela con el proveedor. Un código que ofrece varias cuentas no aporta ninguna cuenta. Las órdenes permanentes, los adeudos directos y varios pagos en un mismo código no se leen. Si las tres primeras páginas muestran varios códigos de pago, deben coincidir en la cuenta, el importe y los símbolos; de lo contrario no se lee ninguno, y las páginas posteriores no se examinan. Una nota de crédito no toma nada de un código. El nombre de la cuenta del código no se compara con el proveedor. Los valores del código requieren revisión del pago igual que el resto del borrador de un PDF con texto, y en el detalle del gasto se conservan el proveedor y la cuenta guardados, así como un símbolo variable guardado en el que el texto y el código difieren; la vista previa lo indica. Un código puede pasar inadvertido, por ejemplo si es muy pequeño o está dañado; los escaneos sin texto no se examinan.

Para usar **QR de pago** después de extraer texto, revise los datos de pago en el formulario de creación o edición; desde el detalle del gasto, abra **Editar**. Compare el documento original y el historial de pagos, verifique el destinatario exacto, el IBAN del proveedor, el importe, la moneda y el símbolo variable, y confirme que todo el importe sigue pendiente. Pulse **Guardar**. **QR de pago** estará disponible en la lista de gastos solo si se cumplen las condiciones de **Códigos QR de pago** más abajo. Elegir un contacto o extraer campos no sustituye esta revisión. Los pagos registrados o un vínculo bancario impiden la confirmación; la extracción no marca el gasto como pagado ni habilita el QR automáticamente.

Si se interrumpe el guardado de un adjunto grande, vuelva a intentarlo mientras el archivo siga seleccionado. Tras recargar la página, elimine el adjunto incompleto y seleccione de nuevo el archivo original. Complete la carga o elimine el adjunto incompleto antes de crear una copia de seguridad completa.

## Contacto e IBAN del proveedor

Al crear un gasto, seleccione opcionalmente **Contacto del proveedor**. Su IBAN se copia en **IBAN del proveedor**. Si no tiene IBAN, se utiliza la cuenta extraída de forma segura del PDF/XML del mismo proveedor; si no hay ninguna, el campo queda vacío. También puede introducir nombre e IBAN manualmente. No se reutiliza la cuenta extraída de un proveedor distinto.

Los gastos guardados conservan nombre y cuenta aunque cambie el contacto. Las ediciones manuales y los campos borrados se conservan en extracciones posteriores; cámbielos expresamente en el editor. La nota interna no determina el destinatario del QR.

## Códigos QR de pago

Un gasto pendiente en EUR con importe positivo, nombre del proveedor de hasta 70 caracteres e IBAN válido del proveedor y símbolo variable de hasta 10 dígitos ofrece **QR de pago**. Elija **PAY by square** o **PayMe** y compruebe destinatario, importe exacto y referencia en la aplicación bancaria. Crear o escanear el QR no marca el gasto como pagado. Para importes exactos mayores que PayMe no admite, utilice PAY by square.

Sin IBAN no hay QR. Los gastos pagados o cancelados, conflictos bancarios, abonos negativos e importaciones que requieren revisar el pago no ofrecen QR. Elegir un contacto no sustituye la revisión del pago. En un gasto ISDOC/Peppol antiguo pendiente, abra **Editar**, compruebe el documento original y el historial de pagos y confirme el destinatario, IBAN, importe, moneda y símbolo variable exactos y que el importe completo sigue pendiente. Al guardar, **QR de pago** estará disponible en la lista de gastos. Si cambia los datos de pago antes de guardar, vuelva a confirmarlos. Una fecha de pago registrada, un importe pagado distinto de cero o ambiguo y los vínculos bancarios impiden esta confirmación. Los datos del proveedor en las notas no se copian a los campos de pago.

## Añadir una nota de crédito recibida

En **Gastos**, seleccione **Nueva nota de crédito recibida**, o elija **Nota de crédito recibida** como tipo de documento. Introduzca su propio número y símbolo variable, proveedor e **importe total negativo**, y guarde. Los abonos permanecen identificados en Gastos y reducen sus totales. No generan QR de pago saliente ni se vinculan a cargos bancarios de gastos.

El detalle también ofrece **Añadir nota de crédito recibida**. Abre un formulario con proveedor e importe negativo, dejando vacíos el nuevo número y la referencia. No crea un vínculo permanente con el gasto original. Los abonos emitidos a clientes permanecen en Documentos > Notas de crédito.
