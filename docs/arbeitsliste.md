# consent_kit für REDAXO 6 – Arbeitsliste

Stand 2026-11-29. Gemeinsamer Kern: [klxm/consent_kit_base](https://github.com/KLXM/consent_kit_base) (auch KLXM Studio).

## Vorgaben (Thomas)

- Ein Kern für KLXM Studio und REDAXO 6, beide **funktionsgleich**.
- **Neu denken, vereinfachen** – keine Rücksicht auf REDAXO 5.
- **REDAXO 5 (Entscheidung 29.11.):** keine Umstellung auf den Kern; FriendsOfREDAXO/consent_kit wird rechtlich und funktional angeglichen und bezieht die Vorlagen aus consent_kit_base (erledigt mit 1.7.0). Neue Dienste werden beim Kern eingereicht.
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
  - [x] Live-Vorschau, Reihenfolge der Dienste, Farbwähler, Seiten „Texte“ und „Hilfe“, Test im Browser mit Anmeldung (beta.2)
  - [ ] offen: Ereignisse/Varianten als Formular statt JSON, „auf Vorlage zurücksetzen“
- [x] fluid: Modul „Externer Inhalt (mit Einwilligung)“ (Core-Modul, auch ohne fluid), Fußlink über EP `FLUID_LEGAL_LINKS`, Video über `cmsConsent` (war schon da)
- [x] TipTap: Einbettungen fragen `cmsConsent.embed/allowEmbed` (war schon da)
- [x] Für andere AddOns: Dienste per `#[AsConsentKitService]` aus jedem Paket, Platzhalter mit `Consent::embed()`, `Consent::has()`, EPs `CONSENT_KIT_CONFIG` und `CONSENT_KIT_SAVED`, JS `cmsConsent` / Ereignis `consentkit:change` (README „Für AddOns und Projekte“)
- [x] CSP-Quellen für Projekte mit eigener Content Security Policy: `Consent::cspSources()`, `Consent::cspMerge($header)`
- [x] R5-Extras im Kern (Scanner, OCD, Import) – Hülle: Seite „Werkzeuge“, API-Funktion `consent_kit_scan`
  - [x] Import (JSON) im Browser getestet; Scanner bleibt bewusst API-Funktion mit CSRF-Token (kein öffentlicher Endpunkt unter routes)
- [ ] Rechtliche Prüfliste umsetzen (docs/rechtliches.md), zuerst im Kern:
  - [x] Erste Ebene konkret: Zwecke, Anbieter/Empfängerzahl, Drittland – Text anpassbar
  - [x] Feld `third_country` (+ Grundlage DPF/SCC) in Vorlagen und Diensten
  - [x] Revision speichert auch Texte, Beschriftungen, Layout (Nachweis)
  - [x] Protokoll lückenlos: Cookie erst nach erfolgreichem Speichern bzw. Wiederholung; „einmal laden“ protokollieren
  - [x] Platzhalter nennt Drittland und Datenschutzerklärung des Anbieters
  - [x] Option ohne langlebige ID im Cookie, Abwägung in der Doku
  - [x] Warnung bei Trackern in „Notwendig“ (fremde Hosts, GCM, Statistik-/Marketing-Vorlage)
  - [x] Widerruf jederzeit erreichbar: Prüfung Fußlink, sonst schwebende Schaltfläche; Hinweis „Widerruf berührt bisherige Verarbeitung nicht“
  - [x] WCAG 2.2: Box/Leiste verdeckt keinen Fokus (SC 2.4.11)
  - [x] Doku: kein TCF/keine Google-CMP-Zertifizierung (AdSense/Ad Manager/AdMob ungeeignet)
  - [x] Vorbereitet für den Digital Omnibus: Gültigkeit einer Ablehnung einstellbar (`reject_days`)
  - [ ] Zweck/Ausnahme je Dienst (z. B. aggregierte Reichweitenmessung ohne Einwilligung) – erst wenn der Text des Omnibus steht
- [x] REDAXO 5: angeglichen statt umgestellt – FriendsOfREDAXO/consent_kit 1.7.0 (Vorlagen aus dem Kern, Prüfung gegen Änderungen von Hand)
- [x] README mit Screenshots, „Kompatibel mit fluid“, Releases beta.1–beta.3
- [ ] Doku auf Englisch (README.en.md)
