# Changelog

## Unveröffentlicht (2.0.0-beta.1)

- Neu für REDAXO 6 auf dem gemeinsamen Kern klxm/consent_kit_base (auch KLXM Studio): Vorlagen, CSP ohne Inline-Code, barrierefreie Web Component, 2-Klick-Platzhalter, Google Consent Mode v2, GPC, Protokoll ohne IP-Adresse.
- Endpunkte unter `/consent/…` mit klxm/routes, sonst als API-Funktionen; Hinweis je Website von routes.
- Farben und Ecken des Hinweises aus dem Design von fluid (auch eigener Stil je Bereich).
- Konfiguration über Klassen: Dienste mit `#[AsConsentKitService]`, Einstellungen und Gestaltung mit `#[AsConsentKitSettings]` – gehen dem Backend vor.
- Backend: Dienste (aus Vorlage, eigene, aus dem Code nur lesend; Export/Import; alle erneut fragen), Einstellungen, Gestaltung mit Kontrastprüfung, Protokoll mit Kennzahlen, CSV und Stand, Status mit Warnungen.
- Modul „Externer Inhalt (mit Einwilligung)“ für Karten, Beiträge, Podcasts und Buchungen – mit und ohne fluid.
- fluid: „Datenschutz-Einstellungen“ unter „Rechtliches“ (Extension Point `FLUID_LEGAL_LINKS`).
- Modul „Dienste und Cookies (Übersicht)“ für die Datenschutzerklärung; Einstellung „Einbettungen automatisch absichern“ (iframes/oEmbed bekannter Dienste → Platzhalter); eigene Texte je Sprache (JSON); Consent Mode abschaltbar; Skript mit CSP-Nonce.
- Konsole: `consent:add`, `consent:status`, `consent:selftest`, `consent:purge` (täglich als Cronjob).
