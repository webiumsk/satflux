---
title: Belege scannen
category: invoicing
order: 14
updated: 2026-12-28
---

# Belege scannen

Belege slowakischer eKasa-Kassen fügen Sie Ihren Ausgaben ohne Abtippen hinzu. Der QR-Code bezeichnet den Beleg, und der öffentliche Prüfdienst der slowakischen Finanzverwaltung liefert seine Angaben.

## Belege hinzufügen

1. Öffnen Sie **Ausgaben** und wählen Sie **Belege scannen**.
2. Lesen Sie den Code auf eine dieser Arten ein:
   - **Kamera einschalten** und den QR-Code des Belegs vor die Kamera halten. Sie können einen Beleg nach dem anderen zeigen.
   - **Fotos hochladen** - Sie können mehrere Fotos auf einmal auswählen.
   - Im Feld **Belegcode** die auf dem Beleg gedruckte UID eingeben oder einen USB-Scanner für QR-Codes verwenden, wie Sie ihn von Ladenkassen kennen: Feld anklicken und den Code scannen.
3. Prüfen Sie Lieferant, Datum und Betrag. Sie können die Angaben ändern.
4. Wählen Sie **Zu den Ausgaben hinzufügen**. Bis dahin bestehen die Belege nur auf dieser Seite.

Wenn die Kamera des Computers einen kleinen QR-Code nicht scharf stellt, scannen Sie die Belege mit dem Telefon.

## Mit dem Telefon scannen

1. Wählen Sie auf der Scan-Seite am Computer **Mit dem Telefon scannen**. Ein QR-Code erscheint.
2. Scannen Sie ihn mit der Kamera des Telefons und öffnen Sie den Link. Das Telefon braucht keine App und keine Anmeldung.
3. Schalten Sie am Telefon die Kamera ein und scannen Sie einen Beleg nach dem anderen, oder wählen Sie **Beleg fotografieren**. Bereits vorhandene Fotos senden Sie mit **Fotos hochladen**. Bestätigt eKasa einen Beleg nicht, bittet das Telefon um ein Foto davon.
4. Prüfen Sie die Belege am Computer und wählen Sie **Zu den Ausgaben hinzufügen**. Sie erscheinen dort innerhalb weniger Sekunden.

Der QR-Code gilt eine Stunde, und jeder gesendete Beleg verlängert ihn, höchstens auf 12 Stunden. Ein neuer QR-Code oder **Scannen mit dem Telefon beenden** beendet den vorherigen. Gilt ein früher oder auf einem anderen Gerät angezeigter Code noch, weist die Seite darauf hin und Sie können ihn beenden. Wer den Code hat, kann Ihnen Belege senden, sieht aber Ihre Ausgaben nicht. Die Belege gehören zu der Firma, auf deren Seite der Code angezeigt wurde. Die Seiten anderer Firmen zeigen nur, wie viele Belege sie nicht öffnen können, und Sie können diese dort löschen, zum Beispiel wenn Ihnen jemand unerwünschte gesendet hat.

Die Seite am Computer können Sie während des Scannens schließen. Die Belege warten 7 Tage auf Sie. Verliert das Telefon die Verbindung, lassen Sie seine Seite geöffnet, bis die Belege als gesendet markiert sind. Hat eKasa einen Beleg nicht bestätigt und trifft sein Foto erst nach dem Hinzufügen ein, speichern Sie es mit **Foto speichern**. Sendet das Telefon ein weiteres Foto eines Belegs, der schon eines hat, behält die Seite das erste. Braucht der Beleg ein Foto, erscheint das andere, wenn Sie die Seite nach dem Hinzufügen des Belegs erneut öffnen. Um es zu verwenden, speichern Sie das Bild von der Seite und hängen Sie es an die Ausgabe an.

## Was gespeichert wird

Die Ausgabe wird als am Kauftag bezahlt gespeichert, in Euro und mit der Belegkennung als Belegnummer. Unternehmens-, Steuer- und USt-Nummer, die Steueraufstellung und die Positionen stehen in der internen Notiz. Bei Kartenzahlung können Sie die Bankbuchung später unter **Zahlungen** zuordnen, siehe [Zahlungen von Ausgaben prüfen](/documentation/expense-payment-review).

Ein Beleg, der bereits unter den Ausgaben der Firma ist, wird nicht erneut hinzugefügt. Auf eine Ausgabe mit gleicher Bezeichnung, gleichem Datum und Betrag weist die Seite hin.

- **Zahlung einer Rechnung:** Ein solcher Beleg ist nicht vorausgewählt. Fügen Sie ihn nur hinzu, wenn die Rechnung nicht unter Ihren Ausgaben ist, sonst zählt der Betrag doppelt.
- **eKasa kennt den Beleg nicht oder antwortet nicht:** Ein Beleg einer Kasse ohne Verbindung kann später in eKasa erscheinen, und sein Code enthält Datum und Betrag. Prüfen Sie beides, ergänzen Sie den Lieferanten und fügen Sie den Beleg hinzu. Andere Belege enthalten im Code nur die UID und können erst hinzugefügt werden, wenn eKasa sie bestätigt, weil die Seite sonst nicht erkennt, ob Sie den Beleg schon haben. Prüfen Sie die UID, oder versuchen Sie es später erneut. Wenn Sie einen solchen Beleg trotzdem als normale Ausgabe erfassen, suchen Sie zuerst Datum und Betrag unter Ihren Ausgaben: Das Formular erkennt keinen Beleg, der unter seinem anderen Code gespeichert ist. Verwenden Sie die UID als Belegnummer, damit die Scan-Seite die Ausgabe später findet.
- **Ungültige Belege, Einlagen und Entnahmen** können nicht hinzugefügt werden.

## Foto des Belegs

Ein Foto wird nur gespeichert, wenn die Angaben nicht bestätigt sind: eKasa hat den Beleg nicht gefunden, nicht geantwortet, oder Sie haben Datum oder Betrag geändert. Dann wird eine verkleinerte Version des hochgeladenen Fotos zur Ausgabe gespeichert; wenn Sie den Code mit der Kamera gescannt haben, können Sie ein Foto anhängen. Die Seite zeigt das Foto vor dem Speichern an; mit einem Klick vergrößern Sie es. Prüfen Sie, ob es diesen Beleg zeigt, besonders wenn es vom Telefon kam, denn Satflux vergleicht das nicht. Wurde das Foto nicht gespeichert, etwa weil Sie die Seite geschlossen haben, scannen Sie den Beleg erneut, und die Seite bietet an, es hinzuzufügen. Das Foto eines Belegs, der mit eKasa übereinstimmt, wird nicht gespeichert. Fragen Sie Ihre Buchhaltung, ob die Angaben aus eKasa zur Aufbewahrung genügen.

## Limit für Auslesungen

Jeder Beleg mit Angaben aus eKasa, den Sie zu den Ausgaben hinzufügen, verbraucht eine Auslesung aus demselben Limit wie das Auslesen von ISDOC- und PDF-Dateien. Jeder Beleg zählt einmal, auch wenn Sie seine Ausgabe stornieren und ihn erneut hinzufügen. Einen gescannten Beleg anzusehen, zu entfernen oder von Hand auszufüllen verbraucht keine. Die Seite zeigt die verbleibenden Auslesungen; Enterprise hat kein Limit. Wenn keine mehr übrig sind, erfassen Sie den Beleg als normale Ausgabe.

## Datenschutz

Ihr Browser sendet den Belegcode direkt an die slowakische Finanzverwaltung, nicht über Satflux. Satflux erhält nur eine Nummer, mit der der Beleg einmal gezählt wird, nie den Belegcode oder dessen Angaben. Sie entsteht mit Ihrem Schlüssel, daher erkennt Satflux nicht, für welchen Beleg sie steht. Den QR-Code auf einem Foto liest Ihr Browser. Belege vom Telefon einschließlich der Fotos werden auf dem Telefon verschlüsselt, und nur Ihre Geräte mit der Wiederherstellungsphrase können sie lesen. Satflux speichert sie verschlüsselt, bis Sie sie hinzufügen oder entfernen. Andernfalls löscht Satflux sie nach 7 Tagen automatisch. Die gespeicherte Ausgabe und das Foto gehören zu Ihren verschlüsselten Daten.

Das Scannen ist bei lokaler Rechnungsstellung verfügbar. Belege aus anderen Ländern fügen Sie als normale Ausgabe hinzu.
