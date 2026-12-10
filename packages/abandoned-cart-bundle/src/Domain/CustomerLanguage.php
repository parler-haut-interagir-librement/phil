<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use Override;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Stringable;

/**
 * The language the customer chose for the cart, kept with it so that its reminder is written in that language, as
 * Québec's Charter of the French language asks of a commercial document once the customer has chosen (Law 96). It is a
 * locale as the translator reads it: a language, then an optional script and region, `fr`, `fr_CA`, `zh_Hant_TW`;
 * `fr-CA` and `FR_ca` read as `fr_CA`.
 */
final readonly class CustomerLanguage implements Stringable
{
    private const string LOCALE = '~^([a-z]{2,3})(?:_([a-z]{4}))?(?:_([a-z]{2}|[0-9]{3}))?$~Di';

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidAbandonedCart when the string is not a language, with an optional script and region
     */
    public static function fromString(string $locale): self
    {
        if (1 !== preg_match(self::LOCALE, str_replace('-', '_', $locale), $parts)) {
            throw InvalidAbandonedCart::because('Not a language, such as "fr" or "fr_CA".');
        }

        $script = $parts[2] ?? '';
        $region = $parts[3] ?? '';

        return new self(strtolower($parts[1]).('' === $script ? '' : '_'.ucfirst(strtolower($script))).('' === $region ? '' : '_'.strtoupper($region)));
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
