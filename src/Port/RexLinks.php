<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKitBase\Port\Links;
use Override;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Language\Language;

/**
 * Legal pages: the setting of consent_kit (redaxo://ID, page:ID, ID or an address), otherwise the legal pages of fluid
 * (Klxm\Fluid\Legal\Legal – website settings) when fluid is installed.
 */
final class RexLinks implements Links
{
    #[Override]
    public function legal(string $which, string $setting, string $lang): array
    {
        $langId = $this->languageId($lang);
        if ('' === $setting && class_exists(\Klxm\Fluid\Legal\Legal::class)) {
            $a = \Klxm\Fluid\Legal\Legal::article($which);
            if (null !== $a) {
                $a = Article::get($a->id, $langId) ?? $a;

                return [$a->getUrl(), $a->id];
            }

            return [null, null];
        }
        if ('' === $setting) {
            return [null, null];
        }
        if (preg_match('~^(?:redaxo://|page:)?(\d+)$~', $setting, $m)) {
            $a = Article::get((int) $m[1], $langId);

            return null !== $a && $a->isOnline() ? [$a->getUrl(), $a->id] : [null, null];
        }

        return [$setting, null];
    }

    #[Override]
    public function currentPageId(): ?int
    {
        return Article::getCurrentId() ?: null;
    }

    private function languageId(string $code): int
    {
        foreach (Language::getAll() as $l) {
            if (strtolower($l->code) === strtolower($code)) {
                return $l->id;
            }
        }

        return Language::getCurrentId();
    }
}
