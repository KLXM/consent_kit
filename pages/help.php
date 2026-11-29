<?php

/**
 * Help (as in REDAXO 5, short): first steps, services, placeholders, modules, configuration in code, console, legal
 * notice, submitting presets. Texts from the lang files, code examples as <pre><code>.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Presets;
use Redaxo\Core\Filesystem\Url;

use function Redaxo\Core\View\escape;

$code = static fn (string $c): string => '<pre><code>' . escape($c) . '</code></pre>';
$p = static fn (string $key, string ...$args): string => '<p>' . Ui::raw($key, ...array_map(escape(...), $args)) . '</p>';

echo Ui::section(Ui::raw('consent_kit_help_start'), '<ol>'
    . '<li>' . Ui::raw('consent_kit_onboarding_1', escape(Url::backendPage('consent_kit/settings'))) . '</li>'
    . '<li>' . Ui::raw('consent_kit_onboarding_2', escape(Url::backendPage('consent_kit/services', ['func' => 'add']))) . '</li>'
    . '<li>' . Ui::raw('consent_kit_onboarding_3', escape(Url::backendPage('consent_kit/design'))) . '</li>'
    . '</ol>' . $p('consent_kit_help_start_note'));

echo Ui::section(Ui::raw('consent_kit_help_services'), $p('consent_kit_help_services_1', (string) count(Presets::all()))
    . $p('consent_kit_help_services_2') . $p('consent_kit_help_services_3'));

echo Ui::section(Ui::raw('consent_kit_help_embeds'), $p('consent_kit_help_embeds_1')
    . $code("<?= \\Klxm\\ConsentKitBase\\Consent::embed('youtube', '<iframe src=\"https://www.youtube-nocookie.com/embed/…\" title=\"…\"></iframe>') ?>")
    . $p('consent_kit_help_embeds_2')
    . $code("<?= \\Klxm\\ConsentKitBase\\Consent::settingsLink() ?>\n<?php if (\\Klxm\\ConsentKitBase\\Consent::has('matomo')): ?> … <?php endif ?>"));

echo Ui::section(Ui::raw('consent_kit_help_modules'), '<ul>'
    . '<li>' . Ui::raw('consent_kit_help_module_embed') . '</li>'
    . '<li>' . Ui::raw('consent_kit_help_module_overview') . '</li></ul>');

echo Ui::section(Ui::raw('consent_kit_help_code'), $p('consent_kit_help_code_1')
    . $code(<<<'PHP'
        use Klxm\ConsentKit\AsConsentKitService;
        use Klxm\ConsentKit\AsConsentKitSettings;
        use Klxm\ConsentKit\ConsentKitService;
        use Klxm\ConsentKit\ConsentKitSettings;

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
        PHP)
    . $p('consent_kit_help_code_2'));

echo Ui::section(Ui::raw('consent_kit_help_console'), '<table class="rex-table"><tbody>'
    . '<tr><th scope="row"><code>consent:add &lt;vorlage&gt; [--param k=v] [--active]</code></th><td>' . Ui::t('consent_kit_help_console_add') . '</td></tr>'
    . '<tr><th scope="row"><code>consent:status</code></th><td>' . Ui::t('consent_kit_help_console_status') . '</td></tr>'
    . '<tr><th scope="row"><code>consent:selftest</code></th><td>' . Ui::t('consent_kit_help_console_selftest') . '</td></tr>'
    . '<tr><th scope="row"><code>consent:purge [--days=N]</code></th><td>' . Ui::t('consent_kit_help_console_purge') . '</td></tr>'
    . '</tbody></table>', table: true);

echo Ui::section(Ui::raw('consent_kit_help_legal'), $p('consent_kit_help_legal_1') . $p('consent_kit_help_legal_2'));

echo Ui::section(Ui::raw('consent_kit_help_contribute'), $p('consent_kit_help_contribute_1'));
