---
title: Ausgabenzahlungen und mögliche Duplikate prüfen
category: invoicing
order: 13
updated: 2026-12-08
---

# Ausgabenzahlungen und mögliche Duplikate prüfen

## Eine Zahlung einer bestehenden Ausgabe zuordnen

Wählen Sie unter **Zahlungen** Ihres Unternehmens bei einer noch nicht zugeordneten
ausgehenden Bewegung den Ausgabenabgleich. Prüfen Sie die vorgeschlagene Ausgabe
und bestätigen Sie die Zuordnung. Angeboten werden Ausgaben ohne
zugeordnete Bankbewegung mit demselben vollständigen positiven Betrag und derselben
Währung, unbezahlte ebenso wie bereits als bezahlt markierte. Zuerst stehen
Ausgaben, bei denen auch das variable Symbol der Zahlung übereinstimmt; hat die
Zahlung kein variables Symbol, zählt stattdessen eine übereinstimmende
Belegreferenz. Weicht das variable Symbol der Zahlung von dem der Ausgabe ab, wird
eine übereinstimmende Belegreferenz nicht berücksichtigt. Die
übrigen sind als Übereinstimmung nur nach Betrag gekennzeichnet und nach der Nähe
zum Zahlungsdatum sortiert - so wird eine Kartenzahlung ohne variables Symbol
zugeordnet. Prüfen Sie bei einem solchen Vorschlag vor der Bestätigung Lieferant
und Datum. Teilzahlungen, Überzahlungen und E-Mails ohne verifizierte
Zahlungsrichtung sind nicht geeignet.

Fahren Sie mit der Maus über den Text der Gegenpartei einer Bewegung, fokussieren
Sie ihn per Tastatur oder tippen Sie darauf, um die vollständige
Zahlungsbeschreibung, das Konto der Gegenpartei und das variable Symbol zu sehen.

Die Bestätigung markiert eine unbezahlte Ausgabe mit dem Bankbuchungsdatum als
bezahlt. Eine Ausgabe, die Sie bereits als bezahlt markiert haben, wird nur
zugeordnet und behält ihr eigenes Zahlungsdatum. In keinem Fall entsteht eine neue
Ausgabe. Veraltete oder widersprüchliche
Zuordnungen werden abgelehnt. Aktualisieren und prüfen Sie vor einem neuen Versuch
die aktuellen Daten.

Das Aufheben der Zuordnung ändert den Zahlungsstatus der Ausgabe nicht. Prüfen Sie
die Ausgabe gesondert, falls auch dieser Status korrigiert werden muss.

## Mögliche doppelte Ausgaben

Prüfen Sie beim Erfassen oder Bearbeiten einer Ausgabe mögliche Duplikatwarnungen.
Verglichen werden Belegnummer, Betrag und Währung oder Titel, Eingangsdatum,
Betrag und Währung. Ob es sich um denselben Lieferanten handelt, wird nicht geprüft.

Öffnen Sie den vorgeschlagenen bestehenden Eintrag zum Vergleich. Die Warnung
führt nichts zusammen, löscht keine Daten und verhindert nicht das Speichern einer
berechtigten eigenständigen Ausgabe.

Bei lokaler Rechnungsstellung werden die Vorschläge auf Ihrem Gerät berechnet,
ohne lokale Ausgabendaten an den Server zu senden.

Nach der Spaltenzuordnung unter **Ausgaben importieren** prüft die Vorschau auch
bestehende Ausgaben und wiederholte Zeilen innerhalb der Datei. Sie zeigt bis zu
zwanzig Hinweise. Prüfen Sie diese vor dem Import; Ähnlichkeit allein überspringt
keine Zeile und ändert die bisherigen Konfliktregeln für interne Nummern nicht.
Fehlgeschlagene Duplikatprüfungen werden gesondert angezeigt und bedeuten nicht,
dass keine Duplikate vorhanden sind.
