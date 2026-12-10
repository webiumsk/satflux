---
title: Ausgaben aus SuperFaktura importieren
category: invoicing
order: 12
updated: 2026-12-10
---

# Ausgaben aus SuperFaktura importieren

Öffnen Sie **Werkzeuge > Import** in Ihrem Unternehmen, wählen Sie **Ausgaben** und dann **Ausgaben importieren**. Der Import ist auch unter **Ausgaben > Import** verfügbar.

1. Wählen Sie den XLSX-Export aus SuperFaktura oder eine XLS-/CSV-Datei.
2. Prüfen Sie die Spaltenzuordnung. Ausstellungsdatum und Gesamtbetrag sind erforderlich.
3. Starten Sie den Import und prüfen Sie importierte und übersprungene Zeilen mit ihren Gründen.
4. **Ausgaben anzeigen** öffnet die Einträge aller Jahre.

Der aktuelle Export mit 33 Spalten wird automatisch erkannt. Originalnummern, Daten, Beträge und Zahlungssymbole bleiben erhalten. Lieferanten-, Kategorie-, Zahlungs- und Positionsangaben stehen in der internen Notiz. Es werden keine Lieferantenkontakte oder einzelnen Ausgabenpositionen angelegt.

Eine datierte, ausreichende Zahlung in der Ausgabenwährung markiert die Ausgabe als bezahlt. Teilzahlungen und Fremdwährungszahlungen bleiben zur Prüfung unbezahlt; die Zahlungsangaben bleiben erhalten. Ältere Dateien mit nur einem Zahlungsdatum behalten das bisherige Verhalten als bezahlt.

Vorhandene interne Nummern werden innerhalb des Unternehmens übersprungen. Ohne interne Nummer wird eine neue vergeben; ein erneuter Import solcher Zeilen erzeugt neue Ausgaben.

Grenzen: **10 MB, 2.000 Zeilen und 256 Spalten** je Datei. Ungültige oder zu lange Zeilen werden ohne Kürzung übersprungen. Formeln werden als Text behandelt.

Bei lokaler Rechnungsstellung wird die Datei im Browser verarbeitet und mit den bestehenden verschlüsselten Daten gespeichert. Sichern Sie Ihre Wiederherstellungsphrase. PDF-Anhänge werden separat importiert.


## Ausgaben suchen und filtern

Grenzen Sie die Liste mit Status und Ausstellungszeitraum ein. Anfangs wird das aktuelle Jahr angezeigt; wählen Sie alle Daten, einen voreingestellten Zeitraum oder eigene Datumsgrenzen. Unter **Mehr** finden Sie Betrag, Fälligkeit und Textsuche. Durchsucht werden interne Nummer, Lieferantenbelegnummer, Titel, variabler Verwendungszweck und Notizen.

Übernehmen Sie erweiterte Kriterien mit **Filtern**. Nutzen Sie auf dem Mobilgerät den Filterbereich. **Filter zurücksetzen** (auf Mobilgeräten **Alle löschen**) entfernt Suche und andere Kriterien. Änderungen der angewendeten Filter leeren die Auswahl. Summen und **alle auswählen** beziehen sich auf das gesamte gefilterte Ergebnis, auch auf weitere Seiten.

## Vorgaben für eine neue Ausgabe

Das variable Symbol folgt den Ziffern der Belegnummer einschließlich führender Nullen. Das Lieferdatum folgt dem Eingangsdatum. Eine manuelle Änderung des jeweiligen Vorgabewerts beendet diese Verknüpfung. Aus einem Anhang ausdrücklich extrahierte Werte bleiben erhalten; bestehende Ausgaben behalten ihre gespeicherten Werte. Ein manuell gelöschtes Lieferdatum bleibt auch nach dem Speichern und erneuten Öffnen leer.

Enthält die Belegnummer mehr als 32 Ziffern, bleibt das automatisch abgeleitete variable Symbol leer und die Belegnummer erhalten. Nach dem Kürzen der Nummer wird der Standardwert wieder übernommen, sofern Sie das Symbol nicht manuell bearbeiten.

Lokale Ausgabenänderungen warten vor dem Speichern auf einen laufenden Zahlungsabgleich. Kann der Browser Änderungen nicht koordinieren, laden Sie den Tab neu oder verwenden Sie einen aktuellen Browser. Bei einem unbestätigten Ergebnis laden Sie den Tab neu und prüfen Sie den gespeicherten Datensatz vor einem weiteren Versuch. Spätere bewusste Änderungen an einer bezahlten Ausgabe behalten deren bestehenden Zahlungsstatus bei.

Lösen Sie die Bankverknüpfung, bevor Sie Betrag oder Währung der verknüpften Ausgabe ändern. Offline-Zuordnungen werden nach der Synchronisierung erneut geprüft. Muss eine Verknüpfung geprüft werden, erscheint unter Zahlungen und bei der Ausgabe ein Hinweis. Lösen Sie die ungeklärte Bankverknüpfung vor einer erneuten Zuordnung. Andere Zuordnungen und separat erfasste Zahlungen bleiben erhalten. Verwenden Sie auf allen Geräten aktuelle Anwendungsversionen.

## Ausgabenübersicht

Die Übersicht unter **Ausgaben** umfasst alle Dokumente, die den aktuellen Filtern entsprechen, auf sämtlichen Seiten. Sie zeigt Anzahl, Gesamtsumme und Summe unbezahlter Ausgaben. Die Auswahl von Zeilen verändert die Übersicht nicht. Jede Währung hat eigene Summen.

Die Summe unbezahlter Ausgaben enthält die vollen Beträge der nicht als bezahlt markierten Dokumente. Teilzahlungen in importierten Notizen werden nicht automatisch abgezogen. Prüfen Sie diese Dokumente, bevor Sie den Wert als offenen Restbetrag verwenden.

## PDF-Anhänge einer einzelnen Ausgabe

Öffnen Sie eine Ausgabe und fügen Sie ihre PDF-Datei hinzu. Bei lokaler Rechnungsverwaltung werden Anhänge und extrahierte Felder mit Ihren verschlüsselten lokalen Daten gespeichert. Ein lokaler Anhang darf höchstens **10 MiB** groß sein. Wählen Sie im Formular zum Erstellen oder Bearbeiten **Speichern**, um vorgemerkte Anhänge zu speichern. Auf der Detailseite werden Anhänge sofort gespeichert, nachdem Sie die optionale ISDOC-Verarbeitung abgeschlossen oder übersprungen haben.

Direkt nach der Dateiauswahl bittet die App um Zustimmung zur vorübergehenden Serververarbeitung, um eingebettete ISDOC- oder Factur-X-/ZUGFeRD-Daten oder lesbaren PDF-Rechnungstext zu prüfen. Sie können den Anhang ohne Verarbeitung behalten. Der Anhang zeigt den Prüfstatus und bietet eine Wiederholung an. Werden unterstützte Daten gefunden, bestätigen Sie die Extraktion separat. Prüfung und Extraktion erfolgen vor **Speichern** im Formular; solange eine Entscheidung aussteht, bleibt Speichern gesperrt. Jede erfolgreiche Extraktion wird einmal auf Ihr bestehendes Kontingent oder Guthaben angerechnet. Es wird keine OCR durchgeführt: reine Bildscans können weiterhin angehängt und manuell erfasst werden. Neben einer PDF können Sie eine eigenständige ISDOC-Datei (`.isdoc` oder `.xml`) oder ein ISDOCX-Paket (`.isdocx`) anhängen. Ein Paket wird aus seinem ISDOC-Eintrag gelesen und als Anhang gespeichert, der nur heruntergeladen werden kann.

Eine PDF mit eingebetteten **Factur-X-/ZUGFeRD**-Rechnungsdaten - dem XML, das viele deutsche und französische Lieferanten in die PDF einbetten - wird aus diesen Daten statt aus dem sichtbaren Text gelesen: Lieferant, Rechnungsnummer, Rechnungs-, Liefer- und Fälligkeitsdatum, Betrag und Währung. Das Lieferdatum ist das in den Daten genannte, sonst das Ende des Abrechnungszeitraums, sonst das Rechnungsdatum. Der Betrag ist der Zahlbetrag oder der Rechnungsbetrag, wenn nichts mehr offen ist; eine Gutschrift ist negativ. Eine Lieferanten-IBAN wird nur bei einer einzigen Zahlung per Überweisung an den Lieferanten ohne Vorauszahlung übernommen, und eine Zahlungsreferenz wird nur dann zum variablen Symbol, wenn sie eine Zahl mit höchstens 10 Ziffern ist. Zahlungsdaten aus diesen Daten müssen wie bei Text-PDFs immer geprüft werden; sie markieren die Ausgabe nie von selbst als bezahlt und aktivieren keinen Zahlungs-QR. Prüfen Sie die Werte anhand der gedruckten Rechnung. Können die eingebetteten Daten nicht gelesen werden, wird nichts extrahiert und der sichtbare Text nicht ersatzweise verwendet; erfassen Sie die Felder manuell. Eine PDF, die auch ISDOC enthält, wird aus ISDOC gelesen.

Eine eigenständige **E-Rechnungs-XML**-Datei (`.xml`) in UBL- oder Cross-Industry-Invoice-Syntax (CII) - das Format von Peppol, XRechnung und anderen E-Rechnungen nach EN 16931 - wird nach denselben Regeln gelesen: Lieferant, Rechnungsnummer, Daten, Betrag und Währung sowie ein variables Symbol nur aus einer numerischen Referenz mit höchstens 10 Ziffern (in UBL wird das Präfix `/VS` akzeptiert). Die Lieferanten-IBAN wird nur übernommen, wenn das Dokument keine Gutschrift ist, die Zahlung eine einzige Überweisung ist, nichts vorausbezahlt wurde und die Datei keinen gesonderten Zahlungsempfänger nennt. Der in der Datei genannte Kontoname wird nicht mit dem Lieferanten verglichen; bestätigen Sie den Empfänger daher bei der Zahlungsprüfung. In UBL ist der Lieferant der rechtliche Name, sonst der Handelsname, und das Lieferdatum ist das Steuerdatum, sonst das Lieferdatum, sonst das Ende des Abrechnungszeitraums, sonst das Rechnungsdatum. Eine UBL-Gutschrift wird negativ, weil das Vorzeichen ihres Betrags umgekehrt wird. Eine Gutschrift, die bereits einen negativen Betrag nennt, wird daher positiv; prüfen Sie das Vorzeichen des übernommenen Betrags. Zahlungsdaten aus der Datei müssen immer geprüft werden; sie markieren die Ausgabe nie von selbst als bezahlt und aktivieren keinen Zahlungs-QR. Die Extraktion wird nur angeboten, wenn die Datei Rechnungsnummer, Rechnungsdatum, Lieferantennamen, Währung und Betrag nennt und eine Rechnung oder Gutschrift ist; Positionen und weitere Angaben werden nicht geprüft. Eine XML-Datei ohne diese Felder oder eine, die weder eine solche E-Rechnung noch ISDOC ist, bietet keine Extraktion an; Sie können sie als Anhang behalten und die Felder manuell erfassen.

Text-PDFs ergeben einen teilweise vorausgefüllten Entwurf anhand erkannter slowakischer, tschechischer, englischer, deutscher, polnischer oder spanischer Rechnungsbezeichnungen. Der Lieferantenname wird aus einer Bezeichnung wie **Lieferant** oder **Verkäufer** übernommen. Fehlt eine solche Bezeichnung, kann die App den Lieferanten schätzen: die einzige Firma, die ihre eigene Steuer- oder Registernummer vor einem gekennzeichneten, anders benannten Kunden angibt. Eine Schätzung ist im Formular und in der Vorschau gekennzeichnet und bringt nie ein Bankkonto mit. Eine Schätzung, die mit dem für Ihre Firma gespeicherten rechtlichen Namen oder Handelsnamen übereinstimmt, wird verworfen; ein im Dokument anders geschriebener Name wird möglicherweise nicht als Ihrer erkannt. Prüfen Sie sie anhand des Originaldokuments. Ein alleinstehendes **$** wird als USD gelesen, sofern das Dokument keine der wenigen erkannten anderen Dollar-Währungen oder Dollar-Länder nennt; dann bleibt die Währung leer. Eine Dollar-Währung außerhalb dieser Liste kann daher als USD eingetragen werden, prüfen Sie die Währung also anhand der Originalrechnung. Text-PDFs dürfen höchstens **25 Seiten** und innerhalb des bestehenden Anhangslimits **10 MiB** umfassen. Fehlende, widersprüchliche oder nicht unterstützte Felder bleiben leer und löschen keine gespeicherten Lieferanten- oder Kontodaten. Prüfen Sie die Werte am Originalbeleg. Speichern Sie sie im Erstellungs- oder Bearbeitungsformular nach der Prüfung. Auf der Ausgabendetailseite öffnet die Textextraktion eine Vorschau; erst **Extrahierte Werte speichern** ändert die Ausgabe. **Nur Anhang behalten** lässt ihre Felder unverändert. Die bestehende ISDOC-Extraktion auf der Detailseite übernimmt Daten weiterhin nach ihrer Extraktionsbestätigung. Zahlungsdaten aus Text-PDFs müssen immer geprüft werden; sie markieren die Ausgabe niemals automatisch als bezahlt und aktivieren keinen Zahlungs-QR. Fehlt beim ausgelesenen Betrag die Währung, wählen Sie vor dem Speichern die auf der Rechnung angegebene Währung aus.

Zeigt eine Text-PDF auch einen **vom Lieferanten gedruckten Zahlungs-QR-Code** - PAY by square, einen EPC-Code (SEPA) oder QR Platba -, wird nach Bestätigung der Extraktion auch dieser Code gelesen. Ihr Browser zeichnet die ersten drei Seiten und sucht den Code in dieser Zeichnung; weder die Zeichnung noch der Code werden irgendwohin gesendet, und es wird keine weitere Extraktion gezählt. Der Code füllt nur, was der Text leer gelassen hat: Lieferanten-IBAN, variables, konstantes und spezifisches Symbol und, wenn der Text keinen Betrag nennt, den zu zahlenden Betrag mit seiner Währung. Das Datum eines Codes wird nicht als Fälligkeitsdatum verwendet, weil es oft das Rechnungsdatum ist. Nennen Text und Code ein unterschiedliches Konto oder variables Symbol, wird keiner der beiden Werte übernommen, und das Formular weist darauf hin. Ein gedrucktes Konto, das vom Konto im Code abweicht, kann bedeuten, dass die Rechnung manipuliert wurde; klären Sie es mit dem Lieferanten. Ein Code, der mehrere Konten anbietet, liefert kein Konto. Daueraufträge, Lastschriften, mehrere Zahlungen in einem Code und Codes, die einander widersprechen, werden nicht gelesen, und eine Gutschrift übernimmt nichts aus einem Code. Der Kontoname im Code wird nicht mit dem Lieferanten verglichen. Werte aus dem Code müssen wie der übrige Entwurf einer Text-PDF geprüft werden, und im Ausgabendetail bleiben der gespeicherte Lieferant und das Konto erhalten. Ein Code kann übersehen werden, etwa ein sehr kleiner oder beschädigter; reine Bildscans werden nicht durchsucht.

Prüfen Sie nach der Textextraktion für einen **Zahlungs-QR** die Zahlungsdaten im Erstellungs- oder Bearbeitungsformular; öffnen Sie aus dem Ausgabendetail **Bearbeiten**. Vergleichen Sie Originalbeleg und Zahlungshistorie, prüfen Sie den genauen Empfänger, die Lieferanten-IBAN, Betrag, Währung und Zahlungsreferenz und bestätigen Sie, dass der gesamte Betrag unbezahlt ist. Wählen Sie **Speichern**. **Zahlungs-QR** steht in der Ausgabenliste nur bereit, wenn die Bedingungen unter **QR-Codes für Zahlungen** unten erfüllt sind. Kontaktauswahl und Extraktion ersetzen diese Prüfung nicht. Erfasste Zahlungsnachweise oder eine Bankverknüpfung verhindern die Bestätigung; die Extraktion markiert die Ausgabe nicht als bezahlt und aktiviert den QR nicht automatisch.

Wird das Speichern eines größeren Anhangs unterbrochen, versuchen Sie es erneut, solange die Datei noch ausgewählt ist. Entfernen Sie nach dem Neuladen den unvollständigen Anhang und wählen Sie die Originaldatei erneut aus. Schließen Sie den Upload ab oder entfernen Sie den unvollständigen Anhang, bevor Sie eine vollständige Sicherung erstellen.

## Lieferantenkontakt und IBAN

Wählen Sie bei einer neuen Ausgabe optional **Lieferantenkontakt**. Seine IBAN wird in **IBAN des Lieferanten** übernommen. Fehlt sie, wird das sicher aus PDF/XML desselben Lieferanten ausgelesene Konto verwendet; sonst bleibt das Feld leer. Name und IBAN können auch manuell eingegeben werden. Ein Konto eines anderen ausgelesenen Lieferanten wird nicht übernommen.

Gespeicherte Ausgaben behalten Namen und Konto auch nach Kontaktänderungen. Manuelle Änderungen und geleerte Kontofelder bleiben beim erneuten Auslesen erhalten; ändern Sie diese bewusst im Ausgabeneditor. Die interne Notiz bestimmt keinen QR-Zahlungsempfänger.

## QR-Codes für Zahlungen

Eine unbezahlte EUR-Ausgabe mit positivem Betrag, Lieferantenname mit höchstens 70 Zeichen, gültiger Lieferanten-IBAN und bis zu zehnstelliger Zahlungsreferenz bietet **Zahlungs-QR**. Wählen Sie **PAY by square** oder **PayMe**. Prüfen Sie Empfänger, genauen Betrag und Referenz in der Banking-App. Erstellen oder Scannen markiert die Ausgabe nicht als bezahlt. Für größere genaue Beträge außerhalb des PayMe-Limits verwenden Sie PAY by square.

Ohne IBAN gibt es keinen QR. Bezahlte oder stornierte Ausgaben, Bankkonflikte, negative Gutschriften und Importe mit Prüfbedarf bieten keinen Zahlungs-QR. Eine Kontaktauswahl ersetzt die Zahlungsprüfung nicht. Öffnen Sie bei einer älteren unbezahlten ISDOC/Peppol-Ausgabe **Bearbeiten**, prüfen Sie Originalbeleg und Zahlungshistorie und bestätigen Sie den genauen Empfänger, IBAN, Betrag, Währung, Zahlungsreferenz sowie den vollständig offenen Betrag. Nach dem Speichern steht **Zahlungs-QR** in der Ausgabenliste bereit. Wenn Sie Zahlungsdaten vor dem Speichern ändern, bestätigen Sie diese erneut. Ein erfasstes Zahlungsdatum, ein nicht null betragender oder unklarer Zahlungsbetrag sowie Bankverknüpfungen verhindern diese Bestätigung. Lieferantenangaben aus Notizen werden nicht in Zahlungsfelder übernommen.

## Erhaltene Gutschrift manuell hinzufügen

Wählen Sie unter **Ausgaben** die Aktion **Neue erhaltene Gutschrift** oder die Belegart **Erhaltene Gutschrift**. Geben Sie die eigene Belegnummer und Zahlungsreferenz, den Lieferanten und einen **negativen Gesamtbetrag** ein und speichern Sie. Gutschriften bleiben gekennzeichnet in Ausgaben und verringern die Summen. Sie erzeugen keinen QR für ausgehende Zahlungen und werden nicht mit Lastschriften für Ausgaben abgeglichen.

Im Ausgabedetail gibt es auch **Erhaltene Gutschrift hinzufügen**. Ein neues Formular übernimmt Lieferant und negativen Betrag; neue Nummer und Referenz bleiben leer. Es entsteht keine dauerhafte Verknüpfung zur ursprünglichen Ausgabe. Kundengutschriften bleiben unter Belege > Gutschriften.
