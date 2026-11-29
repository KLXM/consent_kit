# consent_kit für REDAXO 6 – Arbeitsliste

Stand 2026-11-29. Gemeinsamer Kern: [klxm/consent_kit_base](https://github.com/KLXM/consent_kit_base) (auch KLXM Studio).

## Vorgaben (Thomas)

- Ein Kern für KLXM Studio und REDAXO 6, beide **funktionsgleich**.
- **Neu denken, vereinfachen** – keine Rücksicht auf REDAXO 5.
- **REDAXO 5 (neu, 29.11.):** das R5-AddOn FriendsOfREDAXO/consent_kit möglichst ebenfalls auf consent_kit_base umstellen (dann PHP ≥ 8.4); bestehende Installationen per Migration übernehmen.
- Fehlendes aus dem R5-AddOn in den Kern übernehmen (Cookie-Scanner, Open Cookie Database, Import aus consent_manager und R5-JSON, Texte je Sprache, `<oembed>`).
- **Konfiguration über Klassen** wie bei allen REDAXO-6-AddOns von KLXM: Dienste als Klassen (`#[AsConsentKitService]`), Einstellungen/Gestaltung im Code (`Project::configure()`), Vorrang **Code > Datenbank > Vorlage** (wie tiptap).
- **Rechtslage:** alles nach den aktuellen Vorschriften (DSGVO, TDDDG, ePrivacy, EDSA/DSK, BFSG/WCAG) – Prüfliste mit Belegen, Selbsttest prüft, was prüfbar ist.
- Zusammenspiel mit **fluid**, **TipTap** und späteren AddOns (Erweiterungspunkte, Attribute).
- Bestehende Projekte werden **migriert**, sofern die Erweiterung im Einsatz ist (Studio-Websites).
- PHP ≥ 8.4 im Kern, REDAXO-Hülle wie die übrigen AddOns (^8.5).

## Stand

- [x] Kern herausgelöst, Ports, `bin/selftest` (71 Prüfungen), eigenes Repo
- [x] Hülle: Tabellen, Ports (Store, Texts, Links, Context, Theme), Endpunkte (routes oder API-Funktionen), Hinweis im `<head>`
- [x] Konsole `consent:selftest`, `consent:status`, `consent:purge` (+ Cronjob 03:50), `consent:add`
- [x] Ende-zu-Ende lokal: Hinweis in fluid-Farben, Speichern → Cookie per Set-Cookie + Protokoll ohne IP, fremde Seite → 403
- [x] Konfiguration über Klassen: `#[AsConsentKitService]` (Dienste), `#[AsConsentKitSettings]` (Einstellungen, Gestaltung); Vorrang Code > Datenbank > Vorlage (Kern: `Config`)
- [x] Backend: Dienste (Liste, Bearbeiten, Vorlagen, Export/Import, alle erneut fragen), Einstellungen (Hinweis Rechtsberatung), Gestaltung mit Kontrastprüfung, Protokoll mit Kennzahlen, CSV und Stand, Status
  - [ ] offen: Live-Vorschau des Hinweises, Reihenfolge der Dienste, Ereignisse/Varianten als Formular statt JSON, „auf Vorlage zurücksetzen“, Test im Browser mit Anmeldung
- [x] fluid: Modul „Externer Inhalt (mit Einwilligung)“ (Core-Modul, auch ohne fluid), Fußlink über EP `FLUID_LEGAL_LINKS`, Video über `cmsConsent` (war schon da)
- [x] TipTap: Einbettungen fragen `cmsConsent.embed/allowEmbed` (war schon da)
- [ ] Erweiterungspunkte für andere AddOns (Dienste mitbringen, Platzhalter)
- [ ] CSP-Quellen für Projekte mit eigener Content Security Policy
- [x] R5-Extras im Kern (Scanner, OCD, Import) – Hülle: Seite „Werkzeuge“, API-Funktion `consent_kit_scan`
  - [ ] offen: Scanner im Browser mit Anmeldung testen; Scanner-Endpunkt auch unter routes (`/consent/scan`)
- [ ] Rechtliche Prüfliste umsetzen (docs/rechtliches.md), zuerst im Kern:
  - [x] Erste Ebene konkret: Zwecke, Anbieter/Empfängerzahl, Drittland – Text anpassbar
  - [x] Feld `third_country` (+ Grundlage DPF/SCC) in Vorlagen und Diensten
  - [x] Revision speichert auch Texte, Beschriftungen, Layout (Nachweis)
  - [x] Protokoll lückenlos: Cookie erst nach erfolgreichem Speichern bzw. Wiederholung; „einmal laden“ protokollieren
  - [ ] Platzhalter nennt Drittland und Datenschutzerklärung des Anbieters
  - [x] Option ohne langlebige ID im Cookie, Abwägung in der Doku
  - [x] Warnung bei Trackern in „Notwendig“ (fremde Hosts, GCM, Statistik-/Marketing-Vorlage)
  - [x] Widerruf jederzeit erreichbar: Prüfung Fußlink, sonst schwebende Schaltfläche; Hinweis „Widerruf berührt bisherige Verarbeitung nicht“
  - [x] WCAG 2.2: Box/Leiste verdeckt keinen Fokus (SC 2.4.11)
  - [x] Doku: kein TCF/keine Google-CMP-Zertifizierung (AdSense/Ad Manager/AdMob ungeeignet)
  - [ ] Vorbereitet für den Digital Omnibus: Sperrfrist nach Ablehnung einstellbar, Zweck/Ausnahme je Dienst
- [ ] REDAXO 5: Hülle auf consent_kit_base, Migration der R5-Tabellen und Einstellungen, PHP ≥ 8.4, als PR an FriendsOfREDAXO
- [ ] Doku de/en, README „Kompatibel mit fluid“, Screenshots, Release 2.0.0-beta.1
