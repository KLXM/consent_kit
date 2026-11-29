# Changelog

## Unveröffentlicht

- Gestaltung: echte Farbwähler neben jedem Farbfeld (in beide Richtungen verbunden; leeres Feld = Wert der Website, der Farbwähler zeigt ihn an; Knopf „Website-Wert“ leert das Feld wieder). Ohne JavaScript bleiben die Textfelder wie bisher.
- Gestaltung: Live-Vorschau wie in REDAXO 5 – der echte Hinweis mit den Diensten und Texten der Website (Sprache des Backends bzw. Startsprache), umschaltbar Hinweis/Einstellungen, hell/dunkel und Form; Farben und Maße wirken sofort (CSS-Variablen per CSSOM), Kontrastprüfung und CSS-Block rechnen mit. Klicks in der Vorschau setzen kein Cookie und werden nicht protokolliert. Skripte nur auf dieser Seite (`assets/design.mjs`, `consent.js` des Kerns).
- Kern: `Consent::previewConfig()` liefert die Konfiguration für die Vorschau (ohne aktiven optionalen Dienst mit Beispielgruppe).

## 2.0.0-beta.1 – 2026-11-29

- Neu für REDAXO 6 auf dem gemeinsamen Kern klxm/consent_kit_base (auch KLXM Studio): Vorlagen, CSP ohne Inline-Code, barrierefreie Web Component, 2-Klick-Platzhalter, Google Consent Mode v2, GPC, Protokoll ohne IP-Adresse.
- Endpunkte unter `/consent/…` mit klxm/routes, sonst als API-Funktionen; Hinweis je Website von routes.
- Farben und Ecken des Hinweises aus dem Design von fluid (auch eigener Stil je Bereich).
- Konfiguration über Klassen: Dienste mit `#[AsConsentKitService]`, Einstellungen und Gestaltung mit `#[AsConsentKitSettings]` – gehen dem Backend vor.
- Backend: Dienste (aus Vorlage, eigene, aus dem Code nur lesend; Export/Import; alle erneut fragen), Einstellungen, Gestaltung mit Kontrastprüfung, Protokoll mit Kennzahlen, CSV und Stand, Status mit Warnungen.
- Modul „Externer Inhalt (mit Einwilligung)“ für Karten, Beiträge, Podcasts und Buchungen – mit und ohne fluid.
- fluid: „Datenschutz-Einstellungen“ unter „Rechtliches“ (Extension Point `FLUID_LEGAL_LINKS`).
- Modul „Dienste und Cookies (Übersicht)“ für die Datenschutzerklärung; Einstellung „Einbettungen automatisch absichern“ (iframes/oEmbed bekannter Dienste → Platzhalter); eigene Texte je Sprache (JSON); Consent Mode abschaltbar; Skript mit CSP-Nonce.
- Konsole: `consent:add`, `consent:status`, `consent:selftest`, `consent:purge` (täglich als Cronjob).
- Neue Seite „Werkzeuge“ mit den Werkzeugen des Kerns: Cookie-Scanner (prüft eine Seite der eigenen Website, nur Namen, nie Werte; Vorschläge – Dienst aus Vorlage, eigener Dienst aus der Open Cookie Database, fehlende Einträge – werden auf dem Server neu berechnet und nach Klick übernommen), Open Cookie Database (Stand, „Aktuelle Fassung laden“ nur auf Knopfdruck in den Datenordner, Suche), Import aus consent_manager (Tabellen) und von Exporten (JSON von consent_kit R5/R6, KLXM Studio, consent_manager) mit Bericht und Bestätigung. Importierte und angelegte Dienste starten inaktiv.
- API-Funktion `consent_kit_scan` (nur Backend, CSRF-Token, Recht consent_kit[]).
