# Changelog

## Unveröffentlicht (2.0.0-beta.1)

- Neu für REDAXO 6 auf dem gemeinsamen Kern klxm/consent_kit_base (auch KLXM Studio): Vorlagen, CSP ohne Inline-Code, barrierefreie Web Component, 2-Klick-Platzhalter, Google Consent Mode v2, GPC, Protokoll ohne IP-Adresse.
- Endpunkte unter `/consent/…` mit klxm/routes, sonst als API-Funktionen; Hinweis je Website von routes.
- Farben und Ecken des Hinweises aus dem Design von fluid (auch eigener Stil je Bereich).
- Konfiguration über Klassen: Dienste mit `#[AsConsentKitService]`, Einstellungen und Gestaltung mit `#[AsConsentKitSettings]` – gehen dem Backend vor.
- Konsole: `consent:add`, `consent:status`, `consent:selftest`, `consent:purge` (täglich als Cronjob).
