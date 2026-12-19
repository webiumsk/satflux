---
title: Exportación para el contable
category: accounting-exports
order: 1
meta_description: Entregue a su contable un paquete claro de facturas y gastos.
updated: 2026-12-18
---

# Exportación para el contable

Satflux reúne sus documentos en los formatos que admite el programa de su contable.

## Paquete de documentos

En la empresa, abra **Herramientas > Exportación para el contable** y seleccione el período. La selección utiliza la fecha de emisión de los documentos de esa empresa, incluidos los gastos registrados. No utiliza la fecha de importación ni la de pago. La exportación puede incluir:

- Documentos emitidos (facturas y notas de crédito) y sus PDF
- Gastos registrados
- Datos estructurados para programas de contabilidad, como ISDOC y Pohoda XML

Los archivos ISDOC y UBL generados corresponden a los documentos emitidos. Los originales compatibles guardados en los gastos recibidos pueden incluirse por separado. La vista previa de adjuntos cuenta esos originales recibidos; los PDF y XML generados de documentos emitidos no forman parte de esa cifra.

## Comprobar la selección

Una cifra de cero documentos recibidos significa que ningún gasto cumple los criterios de la selección de exportación actual. Compruebe la empresa, el período y las fechas de emisión mediante el enlace a Gastos; los gastos cancelados se excluyen. Si un documento sigue únicamente en el buzón de facturas electrónicas y aún no figura en Gastos, impórtelo primero.

## Las facturas Bitcoin quedan fuera

Los documentos numerados en la serie numérica Bitcoin de la empresa - las facturas Bitcoin y sus notas de crédito - no forman parte del paquete. La vista previa muestra cuántos documentos emitidos del periodo se han dejado fuera; el paquete en sí no los menciona.

Siguen siendo documentos emitidos de su empresa: entréguelos a su contable por separado. Los encontrará en la lista de documentos con el filtro **Bitcoin**, y el informe de IVA tiene una vista propia para ellos. En una empresa compartida, un miembro con el rol de contable tampoco los ve.

## Limitaciones de Pohoda

Pohoda XML incluye el desglose de IVA de los documentos emitidos. Los gastos recibidos se exportan como importes totales sin desglose de IVA; sus adjuntos originales pueden conservar información detallada del impuesto. Para documentos en moneda extranjera, la exportación de Pohoda utiliza un tipo de cambio de 1, que debe comprobarse durante la importación.

## Varias partes ZIP

Las selecciones grandes se dividen por número de documentos o tamaño de adjuntos. Varias partes pueden abarcar la misma fecha; no son períodos de calendario separados. La vista previa y el botón de descarga muestran el número de partes ZIP. Permita varias descargas si el navegador lo solicita y entregue todas las partes a su contable.

## Compartir directamente

También puede [compartir la empresa con su contable](/documentation/share-with-accountant) para que trabaje directamente en la aplicación.

## Otras opciones

- [Exportaciones CSV / XLSX](/documentation/csv-xlsx-exports) para hojas de cálculo
- Informe de IVA y auditoría en **Herramientas** de la empresa
