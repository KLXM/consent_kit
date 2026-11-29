# consent_kit für REDAXO 6 – Arbeitsliste

Stand 2026-11-29. Gemeinsamer Kern: [klxm/consent_kit_base](https://github.com/KLXM/consent_kit_base) (auch KLXM Studio).

## Vorgaben (Thomas)

- Ein Kern für KLXM Studio und REDAXO 6, beide **funktionsgleich**.
- **Neu denken, vereinfachen** – keine Rücksicht auf REDAXO 5. Will REDAXO 5 etwas davon, wird es dort nachgebaut.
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
- [ ] Backend: Dienste (Liste, Bearbeiten, Vorlagen, Varianten), Einstellungen, Gestaltung mit Kontrastprüfung, Protokoll mit CSV, Status
- [ ] fluid: Element „Externer Inhalt (mit Einwilligung)“, Fußlink „Datenschutz-Einstellungen“, Video/Karte über `cmsConsent`
- [ ] TipTap: Einbettungen (`data-consent-service`) über den Kern
- [ ] Erweiterungspunkte für andere AddOns (Dienste mitbringen, Platzhalter)
- [ ] CSP-Quellen für Projekte mit eigener Content Security Policy
- [ ] R5-Extras im Kern (Scanner, OCD, Import)
- [ ] Rechtliche Prüfliste umsetzen (docs/rechtliches.md), zuerst im Kern:
  - [ ] Erste Ebene konkret: Zwecke, Anbieter/Empfängerzahl, Drittland – Text anpassbar
  - [ ] Feld `third_country` (+ Grundlage DPF/SCC) in Vorlagen und Diensten
  - [ ] Revision speichert auch Texte, Beschriftungen, Layout (Nachweis)
  - [ ] Protokoll lückenlos: Cookie erst nach erfolgreichem Speichern bzw. Wiederholung; „einmal laden“ protokollieren
  - [ ] Platzhalter nennt Drittland und Datenschutzerklärung des Anbieters
  - [ ] Option ohne langlebige ID im Cookie, Abwägung in der Doku
  - [ ] Warnung bei Trackern in „Notwendig“ (fremde Hosts, GCM, Statistik-/Marketing-Vorlage)
  - [ ] Widerruf jederzeit erreichbar: Prüfung Fußlink, sonst schwebende Schaltfläche; Hinweis „Widerruf berührt bisherige Verarbeitung nicht“
  - [ ] WCAG 2.2: Box/Leiste verdeckt keinen Fokus (SC 2.4.11)
  - [ ] Doku: kein TCF/keine Google-CMP-Zertifizierung (AdSense/Ad Manager/AdMob ungeeignet)
  - [ ] Vorbereitet für den Digital Omnibus: Sperrfrist nach Ablehnung einstellbar, Zweck/Ausnahme je Dienst
- [ ] Doku de/en, README „Kompatibel mit fluid“, Screenshots, Release 2.0.0-beta.1
