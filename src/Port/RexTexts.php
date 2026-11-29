<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKitBase\Port\Texts;
use Override;
use Redaxo\Core\Core;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;

/** Languages of REDAXO: codes of the content languages, backend language of the user */
final class RexTexts implements Texts
{
    #[Override]
    public function languages(): array
    {
        return array_values(array_map(static fn (Language $l): string => strtolower($l->code), Language::getAll()));
    }

    #[Override]
    public function defaultLanguage(): string
    {
        return strtolower(Language::get(Language::getStartId())->code ?? 'de');
    }

    #[Override]
    public function currentLanguage(): string
    {
        return strtolower(Language::getCurrent()->code);
    }

    #[Override]
    public function adminLanguage(): string
    {
        return substr(I18n::getLanguage(), 0, 2) ?: (Core::isBackend() ? 'de' : $this->currentLanguage());
    }

    #[Override]
    public function normalize(string $code): ?string
    {
        $c = strtolower(trim($code));
        $all = $this->languages();
        if (in_array($c, $all, true)) {
            return $c;
        }
        $short = substr($c, 0, 2);

        return array_find($all, static fn (string $l): bool => $l === $short || str_starts_with($l, $short . '-')) ?? null;
    }
}
