# consent_kit for REDAXO 6

[Deutsch](README.md)

Cookie consent for REDAXO 6 – built on the shared core [klxm/consent_kit_base](https://github.com/KLXM/consent_kit_base),
which KLXM Studio uses as well. **Compatible with fluid** (colours from the kit's design, a "privacy settings" link
in the legal line, videos and the text editor ask for consent) – but runs without fluid, too.

| Notice (first layer) | Choosing services |
|---|---|
| ![Notice](docs/images/hinweis.png) | ![Settings](docs/images/einstellungen.png) |

## Features

- **Nothing before the decision:** no cookies, no storage, no code of the services; third-party hosts only after consent.
- **Presets** for more than 40 services (Google Analytics, Matomo, YouTube, Google Maps, Meta Pixel, LinkedIn …) with
  cookies, lifetimes, third countries and sources; your own services and services defined in code.
- **Accessible web component** (box, bar, dialog, off-canvas), "Reject all" on equal terms, design with contrast check.
- **2-click placeholders** for maps, posts and videos, naming the provider, third country and the provider's privacy
  policy – module "External content (with consent)", optionally applied to all iframes/oEmbed of known services.
- **Google Consent Mode v2**, Global Privacy Control, "notice only when needed".
- **Proof:** log without IP address, revision with texts and presentation, CSV, retention via cron job.
- **Overview for the privacy policy** – module "Services and cookies", always up to date.
- **CSP without inline code** (script with nonce), endpoints under `/consent/…` with [klxm/routes](https://github.com/KLXM/routes), otherwise as API functions.

## Installation

```bash
composer require klxm/consent_kit:^2.0@beta
php bin/console migrate
```

Then, in the backend under **Add-ons → Cookie consent → Services**, create services from presets, fill in their
placeholders and activate them. Without an active service that needs consent there is no notice and no script.

## Configuration in code

Like all REDAXO 6 add-ons by KLXM, via attribute classes – code takes precedence over the backend (code > database > preset):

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

## For add-ons and projects

Other add-ons and the project hook in without a hard dependency (`class_exists(Consent::class)` is enough as a check):

- **Bring services:** a class with `#[AsConsentKitService('key')]` in any package – it is found like the project's
  services. With the key of a preset, the values (`params`) are enough; otherwise the full definition (name, group,
  provider, cookies …).
- **Ask for consent (PHP):** `Consent::has('youtube')` – `true` when the visitor agreed to the current version of the service.
- **Third-party content as a 2-click placeholder:** `Consent::embed('youtube', $iframeHtml, ['title' => 'Trailer'])`;
  `Consent::embeddableServices()` lists the services for a choice in your own element. Until consent the content
  only sits in an inert `<template>`.
- **"Privacy settings" link:** `Consent::settingsLink()`; fluid gets it automatically via `FLUID_LEGAL_LINKS`.
- **Extension points:** `CONSENT_KIT_CONFIG` (configuration of the notice before output, parameter `build`) and
  `CONSENT_KIT_SAVED` (a saved decision: action, allowed and rejected services, revision, domain, language).
- **JavaScript:** `cmsConsent.has('youtube')`, `cmsConsent.onChange(fn)` or the `consentkit:change` event on
  `document`, `cmsConsent.open('settings')`.
- **Your own Content Security Policy:** `Consent::cspSources()` returns the hosts of the services the visitor
  consented to; `Consent::cspMerge($header)` adds them to an existing policy:

```php
header('Content-Security-Policy: ' . Consent::cspMerge("default-src 'self'; script-src 'self' 'nonce-" . Response::getNonce() . "'"));
```

## Console

| Command | |
|---|---|
| `consent:add <preset> [--param k=v] [--active]` | Create a service from a preset (`--list` shows all) |
| `consent:status` | Services per website, whether the notice appears, CSP hosts, warnings |
| `consent:selftest` | Self-test of the core |
| `consent:purge [--days=N]` | Clean up the log (runs daily as a cron job) |

## Legal framework

> **No legal advice.** The agency, developers and operator are responsible for setting up the actual website.
> **Have it reviewed by a lawyer or your data protection officer.**

Implemented according to § 25 TDDDG, GDPR, the German DSK guidance on digital services (1.2), EDPB guidelines,
BFSG/WCAG 2.2 and the requirements of Google Consent Mode – in detail in the
[core's README](https://github.com/KLXM/consent_kit_base#rechtlicher-rahmen) and in [docs/rechtliches.md](docs/rechtliches.md) (German).
Limits: no IAB TCF, no Google-certified CMP (not suitable for AdSense/Ad Manager/AdMob).

## License

MIT – see [LICENSE](LICENSE). The core is MIT-licensed as well.
