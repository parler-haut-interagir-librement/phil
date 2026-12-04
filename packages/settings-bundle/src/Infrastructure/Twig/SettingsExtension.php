<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Infrastructure\Twig;

use LogicException;
use Override;
use Phil\SettingsBundle\Application\DocumentAttributes;
use Phil\SettingsBundle\Application\Settings;
use Phil\SettingsBundle\Domain\Setting\Keys;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Two Twig functions: `phil_setting('key')`, the value of a setting for the current user or visitor, and
 * `phil_document_attributes()`, the attributes of the page's root element, to write in the layout:
 *
 * ```twig
 * <html lang="{{ app.request.locale }}" {{ phil_document_attributes() }}>
 * ```
 */
final class SettingsExtension extends AbstractExtension
{
    public function __construct(
        private readonly Settings $settings,
        private readonly DocumentAttributes $attributes,
    ) {
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('phil_setting', $this->settings->get(...)),
            new TwigFunction('phil_document_attributes', $this->documentAttributes(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * The attributes as HTML, written by `html()`.
     */
    private function documentAttributes(): string
    {
        return self::html($this->attributes->attributes());
    }

    /**
     * Writes attributes as HTML. A name is `data-` and the part a declaration gives, a value one of its choices, both
     * refused by their declaration unless lowercase letters, digits, `_` and `-`; the function is marked safe, so it
     * does not rely on that: a name is checked again, and refused unless it is one a declaration could give, and a
     * value is escaped.
     *
     * @internal
     *
     * @param array<string, string> $attributes the value by attribute name, `data-motion` => `reduce`
     *
     * @throws LogicException when a name is not that of a declared attribute
     */
    public static function html(array $attributes): string
    {
        $written = [];

        foreach ($attributes as $name => $value) {
            if (!str_starts_with($name, 'data-') || 1 !== preg_match(Keys::ATTRIBUTE, substr($name, 5))) {
                throw new LogicException('A document attribute is named "data-" and a lowercase letter, then up to 31 lowercase letters, digits or "-".');
            }

            $written[] = \sprintf('%s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
        }

        return implode(' ', $written);
    }
}
