<?php

namespace Klxm\ConsentKit;

use Klxm\ConsentKit\Port\RexContext;
use Klxm\ConsentKit\Port\RexLinks;
use Klxm\ConsentKit\Port\RexStore;
use Klxm\ConsentKit\Port\RexTexts;
use Klxm\ConsentKit\Port\RexTheme;
use Klxm\ConsentKit\Port\RexThumbnails;
use Klxm\ConsentKit\Backend\Tools;
use Klxm\ConsentKitBase\Basic\Embeds;
use Klxm\ConsentKitBase\Catalog;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Basic\Sanitizer;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\Dir;
use Redaxo\Core\Http\ExtensionPoint\ResponseOutputFilter;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;
use ReflectionClass;

/**
 * consent_kit for REDAXO 6 – the REDAXO side of the shared core klxm/consent_kit_base (also used by KLXM Studio):
 * ports for database, languages, links, domains and design, public endpoints, banner in the page head.
 */
final class ConsentKitAddon extends Addon
{
    #[Override]
    public function boot(): void
    {
        Perm::register();
        Ports::register(new RexStore(), new RexTexts(), new RexLinks(), new RexContext(), new RexTheme(), new Sanitizer(), new Embeds());
        Ports::registerThumbnails(new RexThumbnails());   // stills of YouTube/Vimeo behind placeholders
        self::configureFromClasses();
        self::refreshCore();
        // Open Cookie Database: a copy loaded on the page „Werkzeuge“ wins over the bundled one
        if (is_file(Tools::catalogFile())) {
            Catalog::useFile(Tools::catalogFile());
        }

        // page „Werkzeuge“: scanner of the core plus the bridge to the forms (pages cannot add scripts any more)
        $page = Core::isBackend() ? Request::get('page', 'string', '') : '';
        if ('consent_kit/tools' === $page) {
            Asset::addJsFile(Ports::context()->asset('js/consent-scan.mjs'), [Asset::JS_MODULE => true]);
            Asset::addJsFile(Ports::context()->asset('tools.mjs'), [Asset::JS_MODULE => true]);
        }
        // page „Design“: live preview with the web component of the core (consent.js loads consent-ui.mjs itself,
        // configuration from the page as JSON with cfg.preview) plus colour pickers and live variables (design.mjs)
        if ('consent_kit/design' === $page) {
            Asset::addJsFile(Ports::context()->asset('js/consent.js'), [Asset::JS_DEFERED => true]);
            Asset::addJsFile(Ports::context()->asset('design.mjs'), [Asset::JS_MODULE => true]);
        }

        // extension points for other addons: CONSENT_KIT_CONFIG (frontend configuration before output, params build)
        // and CONSENT_KIT_SAVED (readonly, a saved decision: id, action, accepted, rejected, revision, domain, lang)
        Config::filter(static fn (array $config, array $build): array => (array) Extension::dispatch(new ExtensionPoint('CONSENT_KIT_CONFIG', $config, ['build' => $build])));
        Config::listen(static function (array $entry): void {
            Extension::dispatch(new ExtensionPoint('CONSENT_KIT_SAVED', $entry, readonly: true));
        });

        // fluid: „Datenschutz-Einstellungen“ next to imprint and privacy policy (setting footer_link)
        Extension::register('FLUID_LEGAL_LINKS', static function (ExtensionPoint $ep): array {
            $links = (array) $ep->subject;
            foreach (Consent::footerLinks() as $l) {
                $links[] = ['type' => 'consent', 'label' => $l['label'], 'href' => $l['href']];
            }

            return $links;
        });

        if (!Core::isBackend()) {
            // Configuration as JSON + one script in <head> – only if a service needs consent (late: after fluid's head)
            Extension::register(ResponseOutputFilter::class, static function (ExtensionPoint $ep): string {
                $editing = class_exists(\Klxm\Fluid\Editing::class) && \Klxm\Fluid\Editing::active();
                $id = Article::getCurrentId();

                $html = (string) $ep->subject;
                // setting „auto_embeds“: iframes/<oembed> of known services (also from other addons) → 2-click placeholder
                if (!$editing && !empty(Consent::settings()['auto_embeds'])) {
                    $html = Consent::filterEmbeds($html);
                }

                return Consent::filterHtml($html, [
                    'editing' => $editing,
                    'page' => $id ? ['id' => $id] : null,
                    'loggedIn' => null !== Core::getUser(),
                    'nonce' => \Redaxo\Core\Http\Response::getNonce(),
                ]);
            }, ExtensionLevel::Late);
        }
    }

    #[Override]
    public function install(): void
    {
        Schema::install();
        self::publishCore();
    }

    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: Schema::TABLES);
    }

    #[Override]
    public function getPages(): iterable
    {
        $main = new MainPage('addons', 'consent_kit', I18n::msg('consent_kit_title'));
        $main->setIcon('rex-icon fa-solid fa-cookie-bite');
        $main->setRequiredPermissions(Perm::MANAGE);
        // tabs as in REDAXO 5: icons, „Hilfe“ on the right
        $icons = ['services' => 'fa-cubes', 'settings' => 'fa-sliders', 'design' => 'fa-paintbrush', 'texts' => 'fa-font',
            'log' => 'fa-rectangle-list', 'tools' => 'fa-wrench', 'help' => 'fa-book'];
        foreach ($icons as $p => $icon) {
            $page = new Page($p, I18n::msg('consent_kit_page_' . $p))->setIcon('rex-icon fa-solid ' . $icon);
            if ('help' === $p) {
                $page->setItemAttr('data-align', 'end');
            }
            $main->addSubpage($page);
        }

        yield $main;
    }

    /** Services and settings from classes of the project and other addons (#[AsConsentKitService], #[AsConsentKitSettings]) */
    private static function configureFromClasses(): void
    {
        $discovery = ClassDiscovery::getInstance();
        foreach ($discovery->discoverByAttribute(AsConsentKitService::class, ConsentKitService::class) as $class => $attr) {
            /** @var AsConsentKitService $attr */
            Config::service($attr->key, new $class()->definition());
        }
        foreach (array_keys($discovery->discoverByAttribute(AsConsentKitSettings::class, ConsentKitSettings::class)) as $class) {
            $c = new $class();
            Config::settings($c->settings());
            Config::design($c->design());
        }
    }

    /** Web component and stylesheet of the shared core into the public assets of the addon */
    public static function publishCore(): void
    {
        Dir::copy(self::coreAssets(), self::instance()->getAssetsPath());
    }

    /**
     * After an update of klxm/consent_kit_base (composer update) the public copies are outdated: the copies keep the
     * modification time of their source (File::copy), so a different time means a new core – three stat calls per request.
     */
    private static function refreshCore(): void
    {
        $src = self::coreAssets();
        foreach (['js/consent.js', 'js/consent-ui.mjs', 'css/consent.css'] as $file) {
            $dst = self::instance()->getAssetsPath($file);
            if (!is_file($dst) || @filemtime($src . '/' . $file) !== @filemtime($dst)) {
                self::publishCore();

                return;
            }
        }
    }

    private static function coreAssets(): string
    {
        return dirname((string) new ReflectionClass(Ports::class)->getFileName(), 2) . '/assets';
    }
}
