# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**klxm/consent_kit** ist die REDAXO-6-Hülle um den gemeinsamen Kern **klxm/consent_kit_base** (auch KLXM Studio). Was
für alle Systeme gilt (Vorlagen, Compiler, Web Component, Endpunkte, Protokoll, Rechtliches), gehört **in den Kern**;
hier nur die Anbindung an REDAXO 6.

## Aufbau

- `src/Port/` – Umsetzung der Ports des Kerns: `RexStore` (rex_sql, Tabellen in `src/Schema.php`), `RexTexts`, `RexLinks`
  (redaxo://ID, Rechtsseiten von fluid), `RexContext` (Websites/Domains von routes, Endpunkte), `RexTheme` (Design von fluid).
- `src/ConsentKitAddon.php` – Boot: Ports registrieren, Klassen-Konfiguration (`#[AsConsentKitService]`, `#[AsConsentKitSettings]`),
  OUTPUT_FILTER (Hinweis, `auto_embeds`), `FLUID_LEGAL_LINKS`; Install: Tabellen, Dateien des Kerns veröffentlichen.
- `src/Endpoints.php` + `src/Api/` – öffentliche Endpunkte (routes `#[AsRoutesEndpoint]` oder API-Funktionen).
- `src/Module/` – Core-Module „Externer Inhalt (mit Einwilligung)“, „Dienste und Cookies (Übersicht)“.
- `src/Console/` – `consent:add|status|selftest|purge` (+ Cronjob).
- `pages/` + `src/Backend/` – Backend nur mit Komponenten des Cores.

## Regeln

- Neue Funktionen zuerst im Kern (mit Selbsttest), dann Hüllen nachziehen – Studio-Chat informieren.
- Anmeldung per Attribut-Klasse; eigene Attribute mit AddOn-Namen.
- Texte nur über `lang/de_de.lang` und `lang/en_gb.lang`; Texte des Hinweises kommen aus dem Kern.
- Code-Kommentare und Commits englisch, CHANGELOG/Doku deutsch.
- Keine Inline-Skripte, keine `style`-Attribute im Frontend; Backend nur Core-Komponenten.
- Rechtliches: Änderungen am Verhalten mit Quelle (DSK, EDSA, Gesetz) begründen; nie Rechtsberatung versprechen.
- Tags nie verschieben, Version hochzählen (`2.0.0-beta.N`), Release mit Text aus CHANGELOG.

## Prüfen vor dem Commit

- `php -l` (PHP 8.5 im Container), `php bin/console consent:selftest`, `php bin/console consent:status`.
- Im Kern: `php bin/selftest` (consent_kit_base).
- Frontend: Hinweis, Speichern, Protokoll; Backend-Seiten einmal aufrufen.
