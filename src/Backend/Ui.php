<?php

namespace Klxm\ConsentKit\Backend;

use Klxm\ConsentKitBase\I18n as CoreI18n;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Badge;
use Redaxo\Core\View\Component\BadgeVariant;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

use function Redaxo\Core\View\escape;

/**
 * Small markup helpers for the backend pages of consent_kit – only components and classes of the REDAXO core
 * (rex-field, rex-input, rex-check, rex-button, rex-badge, rex-table, Section). Every method returns escaped HTML.
 */
final class Ui
{
    /** Text of the addon (lang/*.lang), placeholders {0}, {1} … replaced and escaped */
    public static function t(string $key, string|int|float ...$args): string
    {
        return escape(self::raw($key, ...$args));
    }

    /** Unescaped text of the addon (for further processing, e.g. attributes via escape()) */
    public static function raw(string $key, string|int|float ...$args): string
    {
        $r = [];
        foreach (array_values($args) as $i => $a) {
            $r['{' . $i . '}'] = (string) $a;
        }

        return strtr(I18n::rawMsg($key), $r);
    }

    /** Label of the shared core (German source text, translated into the language of the user), escaped */
    public static function core(string $text, array $params = []): string
    {
        return escape(self::coreRaw($text, $params));
    }

    /** Unescaped label of the shared core (e.g. for options of a select, which escapes itself) */
    public static function coreRaw(string $text, array $params = []): string
    {
        return CoreI18n::admin($text, $params);
    }

    /** @param array<string, string|int|float|bool|null> $attrs */
    public static function attrs(array $attrs): string
    {
        $out = '';
        foreach ($attrs as $k => $v) {
            if (null === $v || false === $v) {
                continue;
            }
            $out .= ' ' . escape($k) . (true === $v ? '' : '="' . escape((string) $v) . '"');
        }

        return $out;
    }

    /** Form row of the core: label left, control, note and error below */
    public static function field(string $label, string $control, string $id = '', string $note = '', string $error = ''): string
    {
        $describedBy = [];
        if ('' !== $note && '' !== $id) {
            $describedBy[] = $id . '-note';
        }
        if ('' !== $error && '' !== $id) {
            $describedBy[] = $id . '-error';
        }
        if ([] !== $describedBy) {
            $control = (string) preg_replace('~(<(?:input|select|textarea)\b[^>]*\bid="' . preg_quote(escape($id), '~') . '")~',
                '$1 aria-describedby="' . escape(implode(' ', $describedBy)) . '"' . ('' !== $error ? ' aria-invalid="true"' : ''), $control, 1);
        }

        return '<div class="rex-field">'
            . ('' !== $label ? '<div class="rex-field-label">' . ('' !== $id ? '<label for="' . escape($id) . '">' . $label . '</label>' : $label) . '</div>' : '')
            . '<div class="rex-field-control">' . $control
            . ('' !== $note ? '<p class="rex-field-note"' . ('' !== $id ? ' id="' . escape($id) . '-note"' : '') . '>' . $note . '</p>' : '')
            . ('' !== $error ? '<p class="rex-field-error"' . ('' !== $id ? ' id="' . escape($id) . '-error"' : '') . '>' . escape($error) . '</p>' : '')
            . '</div></div>';
    }

    public static function input(string $name, string $value, string $id = '', array $attrs = []): string
    {
        return '<input class="rex-input"' . self::attrs(['id' => '' !== $id ? $id : null, 'name' => $name, 'value' => $value] + $attrs + ['type' => 'text']) . '>';
    }

    public static function textarea(string $name, string $value, string $id = '', int $rows = 3, array $attrs = []): string
    {
        return '<textarea class="rex-input"' . self::attrs(['id' => '' !== $id ? $id : null, 'name' => $name, 'rows' => $rows] + $attrs) . '>' . escape($value) . '</textarea>';
    }

    /**
     * @param array<string, string|array<string, string>> $options value => label (already translated, unescaped);
     *                                                     a nested array is an <optgroup> with the key as its label
     */
    public static function select(string $name, array $options, string $selected, string $id = '', array $attrs = []): string
    {
        $opt = static fn (string $v, string $l): string => '<option value="' . escape($v) . '"' . ($v === $selected ? ' selected' : '') . '>' . escape($l) . '</option>';
        $html = '';
        foreach ($options as $v => $l) {
            if (is_array($l)) {
                $html .= '<optgroup label="' . escape((string) $v) . '">';
                foreach ($l as $v2 => $l2) {
                    $html .= $opt((string) $v2, (string) $l2);
                }
                $html .= '</optgroup>';
            } else {
                $html .= $opt((string) $v, (string) $l);
            }
        }

        return '<select class="rex-input"' . self::attrs(['id' => '' !== $id ? $id : null, 'name' => $name] + $attrs) . '>' . $html . '</select>';
    }

    /** Checkbox in its label (core: .rex-check); $label is HTML */
    public static function check(string $name, bool $on, string $label, bool $disabled = false, string $value = '1'): string
    {
        return '<div class="rex-check"><label><input type="checkbox"' . self::attrs(['name' => $name, 'value' => $value, 'checked' => $on, 'disabled' => $disabled]) . '> ' . $label . '</label></div>';
    }

    /** POST form to the current page with CSRF token and action */
    public static function form(CsrfToken $csrf, string $func, string $inner, array $attrs = []): string
    {
        return '<form method="post"' . self::attrs(['action' => Url::currentBackendPage()] + $attrs) . '>' . $csrf->getHiddenField()
            . '<input type="hidden" name="func" value="' . escape($func) . '">' . $inner . '</form>';
    }

    public static function button(string $label, string $variant = '', array $attrs = []): string
    {
        return '<button class="rex-button"' . self::attrs(['type' => 'submit', 'data-variant' => '' !== $variant ? $variant : null] + $attrs) . '>' . $label . '</button>';
    }

    public static function badge(string $label, BadgeVariant $variant = BadgeVariant::Neutral): string
    {
        return (string) new Badge(label: $label, variant: $variant)->render();
    }

    /** $body is HTML */
    public static function section(string $title, string $body, bool $collapsible = false, bool $collapsed = false, string $options = '', bool $table = false): string
    {
        return (string) new Section(title: $title, body: $table ? '' : Html::raw($body), content: $table ? Html::raw($body) : '',
            options: Html::raw($options), collapsible: $collapsible, collapsed: $collapsed)->render();
    }

    /** Lines of a textarea (also separated by commas) */
    public static function lines(string $s): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~[\r\n,]+~', $s) ?: []), static fn (string $x): bool => '' !== $x));
    }
}
