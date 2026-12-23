# Changelog

## 2.0.0-beta.9 – unveröffentlicht

- An den REDAXO-Core angepasst (#6906, typisierte Extension Points für Start, Ausgabe und Sitzung): Platzhalter und Konfiguration hängen an `ResponseOutputFilter`. **Verlangt** REDAXO-Core 6.x ab #6906.
- Standbilder von YouTube und Vimeo holt consent_kit jetzt über das Basis-AddOn **klxm/proxy** (Quelle `video`): Positivliste, gemeinsamer Cache mit videojs und tiptap, Pause bei Störungen. Verwaltung unter *System › Proxy*.
- **Verlangt** klxm/proxy.
- **Neues Recht „Code der Dienste“** (`consent_kit[code]`, wie consent_kit 1.17 für REDAXO 5): Wer nur `consent_kit[]` hat, pflegt Namen, Texte, Einträge, Gruppen, Status und die Werte der Platzhalter. HTML, JavaScript, CSP-Hosts, Ereignisse, Varianten, Einbettungs-Domains und Platzhalter-Definitionen sind ohne das Recht sichtbar, aber gesperrt; beim Speichern bleiben die gespeicherten Werte. Platzhalter-Werte dürfen dann keine Anführungszeichen, spitzen Klammern oder Leerzeichen enthalten. Eigene Vorlagen hochladen nur mit dem Recht; beim Import (JSON, consent_manager) werden Dienste mit Code übersprungen. Admins haben das Recht immer, die Konsole ebenso.
- **Achtung:** Rollen mit `consent_kit[]` bekommen das neue Recht nicht automatisch – wer bisher Code gepflegt hat und kein Admin ist, braucht es in der Rolle.
- **Verlangt** klxm/consent_kit_base 2.0.0-beta.8 (`Context::canEditCode()`, `CodeGuard`).

## 2.0.0-beta.8 – 2026-12-11

- Angepasst an REDAXO-Core #6853: Die Seiten „Dienste“ und „Werkzeuge“ liefen mit dem neuen Core auf einen Fehler. Die Dienste-Liste zeigt den Status jetzt als Schalter wie die Struktur des Cores und nutzt dessen Aktionen: Bearbeiten sichtbar, Verschieben und Löschen im Menü „…“.
- Verlangt REDAXO-Core 6.x ab #6853 (10.12.2026).

## 2.0.0-beta.7 – 2026-12-03

- Verlangt klxm/consent_kit_base ≥ 2.0.0-beta.7: Platzhalter mit Vorschaubild wachsen auf schmalen Bildschirmen wieder mit dem Inhalt (vorher waren Titel und dritte Schaltfläche abgeschnitten), Inhalt standardmäßig zentriert (`--ck-embed-align: start` für linksbündig).

## 2.0.0-beta.6 – 2026-12-03

- **Vorschaubild für YouTube und Vimeo:** Platzhalter ohne eigenes Bild zeigen das Standbild des Videos. Der Server lädt es einmal über den eigenen Endpunkt (`rex-api-call=consent_kit_thumb`, nur signierte Adressen) und legt es in den Assets des AddOns ab; der Browser fragt vor der Einwilligung nie beim Anbieter an. Gilt für das Modul „Externer Inhalt“, `Consent::embed()`, automatisch abgesicherte Einbettungen und AddOns, die den Platzhalter nutzen.
- Neue Einstellung unter „Erweitert“: **Vorschaubild für YouTube und Vimeo** (Standard an).
- Verlangt klxm/consent_kit_base ≥ 2.0.0-beta.6.

## 2.0.0-beta.5 – 2026-12-03

- Modul „Externer Inhalt“: neues Feld **Vorschaubild** aus dem Medienpool – es liegt abgedunkelt hinter dem Platzhalter und kommt von der eigenen Website, nicht vom Anbieter.
- README: Vorschaubild und Gestaltungsvariablen der Platzhalter und des Scrollbalkens.

## 2.0.0-beta.4 – 2026-12-03

- Verlangt klxm/consent_kit_base ≥ 2.0.0-beta.5 (nach dem Update `composer update` und `migrate`, die Dateien des Kerns werden neu veröffentlicht).
- Datenschutzerklärung, Impressum und „Einwilligung widerrufen“ stehen in Hinweis und Einstellungen immer sichtbar in der Fußzeile, in normaler Größe (Kern).
- Scroll-Hinweis und schmaler Scrollbalken in eigener Farbe (`--ck-scrollbar`, `--ck-dark-scrollbar`, `--ck-scrollbar-size`); die Box nutzt auf breiten Fenstern die volle Höhe (Kern).
- Widerruf löscht auch Cookies mit angehängter Kennung, etwa `_pk_id.3.ab12` von Matomo (Kern).
- Platzhalter: Vorschaubild über `Consent::embed($key, $html, ['poster' => '/media/standbild.jpg'])` und Gestaltung über `--ck-embed-*` (Kern).

## 2.0.0-beta.3 – 2026-11-29

- Verlangt klxm/consent_kit_base ≥ 2.0.0-beta.4.
- Dateien des Kerns (JS/CSS) werden nach einem Update von consent_kit_base automatisch neu veröffentlicht – bisher nur bei der Installation, Websites lieferten danach weiter die alten Dateien aus.
- Für andere AddOns: Erweiterungspunkte `CONSENT_KIT_CONFIG` und `CONSENT_KIT_SAVED`; README-Abschnitt „Für AddOns und Projekte“ (Dienste per Attribut aus jedem Paket, `Consent::has()`, `Consent::embed()`, JS-API, eigene CSP mit `Consent::cspMerge()`).
- Einstellungen: „Gültigkeit einer Ablehnung“ (`reject_days`), vorbereitet für den Digital Omnibus.
- Platzhalter nennen Drittland und Datenschutzerklärung des Anbieters (Kern).
- Import aus REDAXO 5 im Browser getestet; fehlende Angaben kommen aus der Vorlage (Kern).
- Prüfliste (`docs/rechtliches.md`) und Arbeitsliste aktualisiert.

## 2.0.0-beta.2 – 2026-11-29

- Verlangt klxm/consent_kit_base ≥ 2.0.0-beta.3.
- Datenschutzerklärung und Impressum mit der Linkauswahl des Cores (oder eine Adresse außerhalb der Struktur).
- Backend wie in REDAXO 5 (nur Komponenten des Cores, kein eigenes CSS, kein zusätzliches JavaScript): Reiter mit Icons – Dienste, Einstellungen, Design (bisher „Gestaltung“), Texte, Protokoll, Werkzeuge und rechts außen Hilfe. Der Reiter „Status“ entfällt.
- Dienste: Einstieg „In drei Schritten startklar“ (solange Rechtslinks oder Dienste fehlen), Status-Kasten in Spalten (Hinweis eingebunden, Hinweis je Website, Datenschutzerklärung/Impressum, Warnungen „Notwendig“, unvollständige Dienste, Widerruf erreichbar – jeweils mit Link), eine Tabelle mit Kopfzeile je Gruppe: Status-Schalter Online/Offline wie in der Struktur (unvollständige Dienste nicht einschaltbar), Name mit Schlüssel, Hinweise als Badges, Cookies/Speicher, Drittland, Knöpfe für Reihenfolge innerhalb der Gruppe, Bearbeiten und Löschen.
- Dienst hinzufügen als eigene Ansicht: Vorlagen als Karten mit Suche und Filter nach Gruppe (serverseitig), Zahl der Einträge, Beschreibung, „Hinzufügen“ führt direkt zum Bearbeiten; „Eigener Dienst“ als erste Karte, bereits angelegte Vorlagen markiert.
- Neue Seite „Texte“: alle Texte des Hinweises und die Gruppen je Sprache der Website als Felder (leer = mitgelieferter Text, als Platzhalter sichtbar). Das JSON-Feld „Eigene Texte“ und die Einleitungsfelder unter „Einstellungen“ entfallen; vorhandene Einleitungen werden beim Speichern der Texte übernommen.
- Neue Seite „Hilfe“: Einstieg, Dienste, Platzhalter, Module, Konfiguration im Code, Konsole, rechtlicher Hinweis, Vorlagen einreichen.
- Werkzeuge: zusätzlich Export/Import der Dienste als Vorlagen-Datei, „Alle erneut fragen“ und die Übersicht wie `consent:status` (bisher unter „Dienste“ bzw. „Status“).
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
