---
title: Export für Buchhalter
category: accounting-exports
order: 1
meta_description: Übergeben Sie Ihrem Buchhalter ein übersichtliches Paket aus Rechnungen und Ausgaben.
updated: 2026-12-08
---

# Export für Buchhalter

Satflux stellt Ihre Belege in Formaten zusammen, die Ihr Buchhaltungsprogramm unterstützt.

## Belegpaket

Öffnen Sie im Unternehmen **Werkzeuge > Export für Buchhalter** und wählen Sie den Zeitraum. Die Auswahl verwendet das Ausstellungsdatum der Belege dieses Unternehmens, einschließlich erfasster Ausgaben. Das Import- oder Zahlungsdatum ist dafür nicht maßgeblich. Der Export kann enthalten:

- Ausgestellte Belege (Rechnungen und Gutschriften) und ihre PDFs
- Erfasste Ausgaben
- Strukturierte Daten für Buchhaltungsprogramme, beispielsweise ISDOC und Pohoda XML

ISDOC und erzeugte UBL-Dateien betreffen ausgestellte Belege. Unterstützte Originale, die bei empfangenen Ausgaben gespeichert sind, können separat enthalten sein. Die Anlagenvorschau zählt diese empfangenen Originale; erzeugte PDFs und XML-Dateien ausgestellter Belege gehören nicht zu dieser Anzahl.

## Auswahl prüfen

Eine Anzahl von null empfangenen Belegen bedeutet, dass keine Ausgabe für die aktuelle Exportauswahl geeignet ist. Prüfen Sie Unternehmen, Zeitraum und über den Link zu Ausgaben die Ausstellungsdaten; stornierte Ausgaben werden ausgeschlossen. Ist ein Beleg bisher nur im E-Rechnungsposteingang und noch nicht unter Ausgaben vorhanden, importieren Sie ihn zuerst.

## Einschränkungen von Pohoda

Pohoda XML enthält die Umsatzsteueraufteilung ausgestellter Belege. Empfangene Ausgaben werden als Gesamtbeträge ohne Umsatzsteueraufteilung exportiert; ihre Originalanlagen können weiterhin detaillierte Steuerangaben enthalten. Für Fremdwährungsbelege verwendet der Pohoda-Export den Wechselkurs 1, der beim Import geprüft werden muss.

## Mehrere ZIP-Teile

Größere Auswahlen werden nach Beleganzahl oder Anlagengröße aufgeteilt. Teile können dasselbe Datum abdecken; es handelt sich nicht um getrennte Kalenderzeiträume. Vorschau und Download-Schaltfläche zeigen die Anzahl der ZIP-Teile. Erlauben Sie mehrere Downloads, wenn Ihr Browser danach fragt, und übergeben Sie Ihrem Buchhalter alle Teile.

## Direkt teilen

Sie können das [Unternehmen auch mit Ihrem Buchhalter teilen](/documentation/share-with-accountant), damit er direkt in der Anwendung arbeitet.

## Weitere Möglichkeiten

- [CSV- / XLSX-Exporte](/documentation/csv-xlsx-exports) für Tabellen
- Umsatzsteuerbericht und Audit unter **Werkzeuge** des Unternehmens
