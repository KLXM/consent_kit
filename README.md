# consent_kit für REDAXO 6

[English](README.en.md)

Cookie-Einwilligung für REDAXO 6 – auf dem gemeinsamen Kern [klxm/consent_kit_base](https://github.com/KLXM/consent_kit_base),
den auch KLXM Studio nutzt. **Kompatibel mit fluid** (Farben aus dem Design des Kits, Link „Datenschutz-Einstellungen“
unter „Rechtliches“, Videos und Text-Editor fragen die Einwilligung ab) – läuft aber auch ohne fluid.

| Hinweis (erste Ebene) | Dienste auswählen |
|---|---|
| ![Hinweis](docs/images/hinweis.png) | ![Einstellungen](docs/images/einstellungen.png) |

## Was es kann

- **Nichts vor der Entscheidung:** keine Cookies, kein Speicher, kein Code der Dienste; fremde Hosts erst nach Einwilligung.
- **Vorlagen** für über 40 Dienste (Google Analytics, Matomo, YouTube, Google Maps, Meta Pixel, LinkedIn …) mit Cookies,
  Laufzeiten, Drittländern und Quellen; eigene Dienste und Dienste aus dem Code.
- **Barrierefreie Web Component** (Box, Leiste, Dialog, Off-Canvas), „Alle ablehnen“ gleichwertig, Gestaltung mit Kontrastprüfung.
- **2-Klick-Platzhalter** für Karten, Beiträge und Videos, mit Anbieter, Drittland und Datenschutzerklärung des Anbieters – Modul „Externer Inhalt (mit Einwilligung)“, auf Wunsch automatisch für alle iframes/oEmbed bekannter Dienste.
- **Google Consent Mode v2**, Global Privacy Control, „Hinweis nur, wenn nötig“.
- **Nachweis:** Protokoll ohne IP-Adresse, Stand mit Texten und Darstellung, CSV, Aufbewahrung per Cronjob.
- **Übersicht für die Datenschutzerklärung** – Modul „Dienste und Cookies“, immer aktuell.
- **CSP ohne Inline-Code** (Skript mit Nonce), Endpunkte als API-Funktionen des Cores.

## Installation

```bash
composer require klxm/consent_kit:^2.0@beta
php bin/console migrate
```

Danach im Backend unter **AddOns → Cookie-Einwilligung → Dienste** Dienste aus Vorlagen anlegen, Platzhalter ausfüllen,
aktivieren. Ohne aktiven einwilligungspflichtigen Dienst erscheint kein Hinweis und kein Skript.

## Konfiguration im Code

Wie alle REDAXO-6-AddOns von KLXM per Attribut-Klasse – der Code geht dem Backend vor (Code > Datenbank > Vorlage):

```php
#[AsConsentKitService('matomo')]
final class Matomo extends ConsentKitService
{
    public function definition(): array
    {
        return ['params' => ['matomo_url' => 'https://stats.example.org/', 'site_id' => '3']];
    }
}

#[AsConsentKitSettings]
final class Consent extends ConsentKitSettings
{
    public function settings(): array { return ['layout' => 'bar', 'privacy' => 'redaxo://12']; }
    public function design(): array { return ['accent' => '#0B5FFF']; }
}
```

## Für AddOns und Projekte

Andere AddOns und das Projekt binden sich ohne Abhängigkeit im Code an (`class_exists(Consent::class)` reicht als Prüfung):

- **Dienste mitbringen:** eine Klasse mit `#[AsConsentKitService('schluessel')]` in einem beliebigen Paket – sie wird
  wie die Dienste des Projekts gefunden. Mit dem Schlüssel einer Vorlage genügen die Angaben (`params`), sonst die
  vollständige Definition (Name, Gruppe, Anbieter, Cookies …).
- **Einwilligung abfragen (PHP):** `Consent::has('youtube')` – `true`, wenn der Besucher dem Dienst in seiner aktuellen
  Fassung zugestimmt hat.
- **Fremde Inhalte als 2-Klick-Platzhalter:** `Consent::embed('youtube', $iframeHtml, ['title' => 'Trailer'])`;
  mit Vorschaubild `['poster' => '/media/standbild.jpg']` (eigene Adresse, nie das Bild des Anbieters). Gestaltung über `--ck-embed-radius`, `--ck-embed-overlay`, `--ck-embed-blur` und weitere `--ck-embed-*`; Scrollbalken des Hinweises über `--ck-scrollbar`, `--ck-scrollbar-size`.
  `Consent::embeddableServices()` listet die Dienste für eine Auswahl im eigenen Element. Der Inhalt steht bis zur
  Einwilligung nur im inerten `<template>`.
- **Link „Datenschutz-Einstellungen“:** `Consent::settingsLink()`; fluid bekommt ihn über `FLUID_LEGAL_LINKS` von selbst.
- **Erweiterungspunkte:** `CONSENT_KIT_CONFIG` (Konfiguration des Hinweises vor der Ausgabe, Parameter `build`) und
  `CONSENT_KIT_SAVED` (gespeicherte Entscheidung: Aktion, erlaubte und abgelehnte Dienste, Stand, Domain, Sprache).
- **JavaScript:** `cmsConsent.has('youtube')`, `cmsConsent.onChange(fn)` bzw. das Ereignis `consentkit:change` am
  `document`, `cmsConsent.open('settings')`.
- **Eigene Content Security Policy:** `Consent::cspSources()` liefert die Hosts der Dienste, in die der Besucher
  eingewilligt hat; `Consent::cspMerge($header)` fügt sie in eine vorhandene Richtlinie ein:

```php
header('Content-Security-Policy: ' . Consent::cspMerge("default-src 'self'; script-src 'self' 'nonce-" . Response::getNonce() . "'"));
```

## Konsole

| Befehl | |
|---|---|
| `consent:add <vorlage> [--param k=v] [--active]` | Dienst aus einer Vorlage anlegen (`--list` zeigt alle) |
| `consent:status` | Dienste je Website, ob der Hinweis erscheint, CSP-Hosts, Warnungen |
| `consent:selftest` | Selbsttest des Kerns |
| `consent:purge [--days=N]` | Protokoll bereinigen (läuft täglich als Cronjob) |

## Rechte

| Recht | Erlaubt |
|---|---|
| `consent_kit[]` | Backend-Seiten: Dienste (Name, Texte, Einträge, Gruppe, Status, Werte der Platzhalter), Texte, Gestaltung, Einstellungen, Protokoll, Werkzeuge |
| `consent_kit[code]` | zusätzlich Code der Dienste: HTML, JavaScript, CSP-Hosts, Ereignisse, Varianten, Einbettungs-Domains, Platzhalter-Definitionen; eigene Vorlagen hochladen; Import von Diensten mit Code |

Admins haben beide Rechte. Ohne `consent_kit[code]` sind die Code-Felder sichtbar, aber gesperrt (Kern: `CodeGuard`).

## Rechtlicher Rahmen

> **Keine Rechtsberatung.** Für die Einrichtung der konkreten Website sind Agentur, Entwickler und Betreiber verantwortlich.
> **Lassen Sie sie von einer Rechtsanwältin bzw. einem Rechtsanwalt oder Ihrer bzw. Ihrem Datenschutzbeauftragten prüfen.**

Umgesetzt nach § 25 TDDDG, DSGVO, der Orientierungshilfe der DSK für digitale Dienste (1.2), den Leitlinien des EDSA,
BFSG/WCAG 2.2 und den Vorgaben zum Google Consent Mode – im Einzelnen in der
[README des Kerns](https://github.com/KLXM/consent_kit_base#rechtlicher-rahmen) und in [docs/rechtliches.md](docs/rechtliches.md).
Grenzen: kein IAB TCF, keine Google-zertifizierte CMP (nicht für AdSense/Ad Manager/AdMob).

## Lizenz

MIT – siehe [LICENSE](LICENSE). Der Kern steht ebenfalls unter MIT.
