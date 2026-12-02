<?php

namespace Klxm\ConsentKit\Module;

use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Override;
use Redaxo\Core\Content\AsModule;
use Redaxo\Core\Content\Module;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\MediaPicker;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Url;
use Redaxo\Core\Translation\Translatable;

use function Redaxo\Core\View\escape;
use function str_starts_with;

/**
 * „Externer Inhalt (mit Einwilligung)“: map, post, podcast or booking of a provider as iframe – only after consent or a
 * click (2-click placeholder of the shared core). Works with and without fluid; fluid shows it in the sidebar.
 * YouTube/Vimeo: fluid's video element or TipTap (they ask consent_kit themselves).
 */
#[AsModule('consent_kit_embed', new Translatable('consent_kit_module_embed'))]
final class EmbedModule extends Module
{
    #[Text(new Translatable('consent_kit_module_title'), maxLength: 120)]
    public string $title = '';

    #[Choice(new Translatable('consent_kit_module_service'), choices: self::services(...), required: true,
        note: new Translatable('consent_kit_module_service_note'))]
    public string $service = '';

    #[Url(new Translatable('consent_kit_module_url'), required: true, note: new Translatable('consent_kit_module_url_note'))]
    public string $url = '';

    #[Text(new Translatable('consent_kit_module_label'), required: true, maxLength: 160)]
    public string $label = '';

    #[Choice(new Translatable('consent_kit_module_ratio'), choices: ['16/9' => '16:9', '4/3' => '4:3', '1/1' => '1:1', '3/4' => '3:4', '9/16' => '9:16'])]
    public string $ratio = '16/9';

    #[Text(new Translatable('consent_kit_module_caption'), maxLength: 200)]
    public string $caption = '';

    /** Still behind the placeholder – from the media pool, so nothing is loaded from the provider before consent */
    #[MediaPicker(new Translatable('consent_kit_module_poster'), note: new Translatable('consent_kit_module_poster_note'))]
    public ?Media $poster = null;

    /** @return array<string, string> services that can be embedded with a placeholder */
    public static function services(): array
    {
        return Consent::enabled() ? Consent::embeddableServices() : [];
    }

    #[Override]
    public function output(): string
    {
        $service = null;
        foreach (Config::services(true) as $s) {
            if ($s['skey'] === $this->service) {
                $service = $s;
            }
        }
        if (null === $service || !Consent::urlFits($this->url, (array) $service['embed_hosts'])) {
            return '';   // unknown service or address outside its embed hosts: show nothing
        }
        $iframe = '<iframe src="' . escape($this->url) . '" title="' . escape($this->label) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>';
        $options = ['title' => $this->title ?: $this->label, 'ratio' => $this->ratio];
        // own image from the media pool; without it the core shows the still of YouTube/Vimeo (setting video_poster)
        if (null !== $this->poster && str_starts_with((string) $this->poster->type, 'image/')) {
            $options['poster'] = $this->poster->getUrl();
        }
        $html = Consent::embed($this->service, $iframe, $options);

        return '<figure class="consent-kit-embed">' . ('' !== $this->title ? '<h2>' . escape($this->title) . '</h2>' : '')
            . $html . ('' !== $this->caption ? '<figcaption>' . escape($this->caption) . '</figcaption>' : '') . '</figure>';
    }
}
