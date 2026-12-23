---
title: SEPA Instant QR (Bankzahlungen in Euro)
category: payments
order: 5
meta_description: Akzeptieren Sie neben Bitcoin auch Euroüberweisungen über einen SEPA Instant QR-Code.
---

# SEPA Instant QR (Bankzahlungen in Euro)

Mit **SEPA Instant QR** können Sie beim Bezahlen **Banküberweisungen in Euro** akzeptieren: Der Kunde scannt einen QR-Code mit seiner Banking-App und sendet eine SEPA-Echtzeitüberweisung. Diese Option ergänzt Ihre Bitcoin- und Lightning-Zahlungen.

## Einrichtung

1. Öffnen Sie Ihren Shop und wählen Sie **SEPA Instant QR**.
2. Geben Sie die Bankdaten des Kontos ein, auf dem die Euroüberweisungen eingehen sollen, und aktivieren Sie die Methode.
3. Lassen Sie Bankbenachrichtigungen optional direkt an die B-Mail-Adresse des Shops senden. Unterstützte Nachrichten der Tatra banka können Zahlungseingänge nach Prüfung automatisch bestätigen.

## Prüfung von Bank-E-Mails

Eine automatische Bestätigung erfordert einen verifizierten Bankursprung sowie ein übereinstimmendes Empfängerkonto, eine Zahlungsreferenz, einen Betrag und eine Währung. Nachrichten mit fehlenden oder mehrdeutigen Nachweisen markieren eine Rechnung nicht als bezahlt. Wenn keine automatische Prüfung verfügbar ist, prüfen Sie den Eingang in Ihrer Banking-App und bestätigen Sie ihn manuell.

Der Serverbetreiber muss eine vertrauenswürdige Prüfung von Banknachrichten konfigurieren. Die Zustellung durch einen E-Mail-Anbieter allein verifiziert die absendende Bank nicht. Nicht unterstützte Nachrichtenformate und ältere Plugin-Versionen erfordern eine manuelle Prüfung. Die Bestätigungsdauer hängt von der Zustellung und Verarbeitung der Bankbenachrichtigung ab; eine sofortige Bestätigung ist nicht garantiert. FIO verwendet ein von der Bank begrenztes Abfrageintervall.

Unterstützte klassische Klartextnachrichten der Tatra banka können Zahlungen nach Prüfung der Banksignatur, des Empfängerkontos, der Referenz, des Betrags und der Währung automatisch bestätigen. Andere Formate, unsignierte Nachrichten und SLSP-E-Mails erfordern eine manuelle Prüfung. Die Unterstützung ist auf das dokumentierte klassische Format begrenzt; wenden Sie sich bei Formatänderungen an den Serverbetreiber. Die automatische Bestätigung über Fio, Revolut Business, Wise und NOP bleibt verfügbar.

## Revolut Business

Shops mit dem Plugin SEPA Instant QR ab Version 0.9.0 können abgeschlossene Zahlungseingänge direkt über die **Revolut Business API** bestätigen (erfordert einen Revolut-Business-Tarif mit API-Zugang, Grow oder höher). Ein Nur-Lese-API-Schlüssel aus der Revolut API Console reicht für 60-Sekunden-Polling oder manuelle Webhook-Einrichtung; die automatische Webhook-Registrierung benötigt zusätzlich Webhook-Schreibrechte. Wenn Ihr Schlüssel signierte Anfragen verlangt, erzeugen Sie in den SEPA-Einstellungen ein Ed25519-Signaturschlüsselpaar und hinterlegen Sie dessen öffentlichen Schlüssel beim betreffenden API-Schlüssel in der Revolut API Console - das Erzeugen allein registriert das Paar nicht bei Revolut. Es werden ausschließlich abgeschlossene Gutschriften bestätigt, deren aktuelle Revolut-Bankdaten mit der ursprünglichen Rechnungs-IBAN übereinstimmen.

## Wise

Shops mit dem Plugin SEPA Instant QR ab Version 0.9.0 können Zahlungseingänge zudem direkt über die **Wise API** bestätigen (persönliches oder geschäftliches API-Token aus Wise Settings -> API tokens). Erzeugen Sie für EWR/UK-Profile in den SEPA-Einstellungen ein RSA-2048-SCA-Schlüsselpaar und laden Sie den öffentlichen Schlüssel unter Wise -> Settings -> API tokens -> Manage public keys hoch, damit Kontoauszüge automatisch per PSD2 SCA signiert werden. Optional lässt sich ein Echtzeit-Webhook `balances#credit` (mit dem offiziellen RSA-SHA256-Schlüssel von Wise geprüft) zusätzlich zum 60-Sekunden-Polling registrieren. Es werden nur geprüfte Gutschriften bestätigt, deren strukturierte `paymentReference` und aktuelle Wise-IBAN zur Rechnung passen. Die Wise-API-Dokumentation beschränkt den Abruf von Kontoauszügen mit persönlichen Tokens derzeit auf Konten mit Sitz in den USA, Kanada, Australien, Neuseeland, Singapur und Malaysia. Führen Sie nach der Einrichtung **Bestätigungs-Backend testen** aus - der Test ruft einen Auszug Ihres Kontos ab - und verlassen Sie sich nur dann auf die automatische Wise-Bestätigung, wenn dieser Test bestanden ist.

**Welches Wise-API-Token verwenden.** Zur Bestätigung von Zahlungen reicht ein Nur-Lese-Token: Der Server liest etwa einmal pro Minute den Kontoauszug Ihres Wise-Guthabens und bestätigt eine Zahlung, wenn Referenz, Betrag und Empfänger-IBAN übereinstimmen. Ein Token mit Vollzugriff ist nur für den Echtzeit-Webhook nötig - Wise benachrichtigt den Server dann in dem Moment, in dem eine Zahlung eingeht, und der Server liest den Kontoauszug sofort, statt auf die nächste Minute zu warten. Für ein Nur-Lese-Token lehnt Wise die Registrierung des Webhooks ab, und die Seite meldet dies zusammen mit der Antwort von Wise (diese ausführliche Meldung erfordert das Plugin ab Version 0.9.0.4 - mit einem älteren Plugin zeigt die Seite nur einen allgemeinen Serverfehler); ohne Webhook werden Zahlungen durch das 60-Sekunden-Polling bestätigt - vorausgesetzt, **Bestätigungs-Backend testen** ist für die gespeicherten Einstellungen erfolgreich; eine abgelehnte Webhook-Registrierung sagt darüber nichts aus.

**Warnung:** Ein Token mit Vollzugriff kann mehr als lesen - die Wise API erlaubt ihm, Empfänger und Überweisungen in Ihrem Konto anzulegen (ob Geld tatsächlich abfließen kann, hängt von den Wise-Regeln für das Konto ab). Es wird verschlüsselt auf dem BTCPay-Server gespeichert und nie wieder angezeigt, behandeln Sie es dennoch wie einen Schlüssel zum Konto. Wenn eine Bestätigung innerhalb einer Minute genügt, bleiben Sie bei einem Nur-Lese-Token.

## Wo ist meine Zahlung

Jede ausstehende oder zu prüfende Zahlung mit einer Referenz, die mit `QR-` beginnt, hat die Schaltfläche **Wo ist meine Zahlung**. Sie fragt die öffentliche Diagnose des slowakischen Finanzverwaltungsdienstes NOP für sofortige Zahlungsbenachrichtigungen ab und zeigt den Verlauf: Transaktions-ID erstellt, Bankbenachrichtigung gespeichert, der Registrierkasse zugeordnet, bereitgestellt und empfangen.

Was Sie erwarten können:

- **NOP kennt diese ID** erscheint bei Shops, die Zahlungen über NOP mit einem eKasa-Zertifikat bestätigen, sowie bei Zahlungen, die ein Bankkonto mit aktivierten Benachrichtigungen gemeldet hat (Tatra banka, SLSP).
- **NOP hat diese ID nicht gesehen** ist bei manueller Bestätigung, Bestätigung über Fio oder Bank-E-Mails zur manuellen Prüfung normal: Die Referenzen werden lokal erzeugt, daher hat NOP auch dann nichts anzuzeigen, wenn das Geld bereits eingegangen und die Rechnung bestätigt ist. Dies bedeutet nicht, dass der Kunde nicht bezahlt hat - prüfen Sie Ihr Bankkonto.
- Der Verlauf zeigt niemals, welchem Konto das Geld gutgeschrieben wurde. Prüfen Sie den Eingang in Ihrer Banking-App, bevor Sie eine Zahlung als bezahlt markieren - satflux bestätigt über diese Ansicht keine Zahlung.

Dieselben Daten zeigt [kdejemojaplatba.sk](https://www.kdejemojaplatba.sk/), ein unabhängiger Betrachter desselben Dienstes.

## Hinweise

- Für alle Konten verfügbar, einschließlich Gastkonten.
- Zahlungen gehen auf **Ihr Bankkonto** ein - dieser von Ihnen kontrollierte Zahlungsweg in Euro ist von Bitcoin getrennt.
- Ergänzt [Rechnungsstellung](/documentation/getting-started-with-invoicing) und [Zuordnung von Bankzahlungen](/documentation/bank-payment-matching), mit denen eingehende Überweisungen Rechnungen zugeordnet werden können.
