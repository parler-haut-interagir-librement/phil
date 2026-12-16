<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * What the General Product Safety Regulation asks a product sold at a distance in the European Union to show (EU
 * 2023/988, art. 19), besides the product's own identifiers — its SKU and codes —: its manufacturer; the person
 * responsible for it in the Union when the manufacturer is established outside it; and its warnings or safety
 * information, by locale, in the languages of the countries it is sold to. Entered by hand: no public register
 * answers these questions.
 */
final readonly class SafetyInformation
{
    /** The locales of the warnings, at most. */
    public const int MAX_LOCALES = 30;

    /** The characters of the warnings in one locale, at most. */
    public const int MAX_WARNINGS = 4_000;

    /**
     * @param array<string, string> $warnings by locale, `fr` or `fr-CA`
     */
    public function __construct(
        public EconomicOperator $manufacturer,
        public ?EconomicOperator $responsiblePerson = null,
        public array $warnings = [],
    ) {
        if (\count($warnings) > self::MAX_LOCALES) {
            throw InvalidValue::because(\sprintf('Safety warnings take %d locales at most.', self::MAX_LOCALES));
        }

        foreach ($warnings as $locale => $text) {
            if (1 !== preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $locale)) {
                throw InvalidValue::because(\sprintf('"%s" is no locale: a language of two or three letters, then its subtags.', $locale));
            }

            if ('' === trim($text) || mb_strlen($text) > self::MAX_WARNINGS || !mb_check_encoding($text, 'UTF-8')) {
                throw InvalidValue::because(\sprintf('The safety warnings in %s take 1 to %d characters.', $locale, self::MAX_WARNINGS));
            }
        }
    }

    /**
     * The warnings of a locale, else of its language — `fr-CA` falls back on `fr` —; `null` when neither is given.
     */
    public function warningsIn(string $locale): ?string
    {
        return $this->warnings[$locale] ?? $this->warnings[explode('-', $locale, 2)[0]] ?? null;
    }

    /**
     * @return array{manufacturer: array<string, string>, responsible_person: array<string, string>|null, warnings: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'manufacturer' => $this->manufacturer->toArray(),
            'responsible_person' => $this->responsiblePerson?->toArray(),
            'warnings' => $this->warnings,
        ];
    }

    /**
     * Reads the information as `toArray()` wrote it; `null` for anything else.
     */
    public static function fromArray(mixed $stored): ?self
    {
        if (!\is_array($stored)) {
            return null;
        }

        $manufacturer = EconomicOperator::fromArray($stored['manufacturer'] ?? null);
        $responsible = EconomicOperator::fromArray($stored['responsible_person'] ?? null);
        $warnings = $stored['warnings'] ?? null;

        if (!$manufacturer instanceof EconomicOperator || (null !== ($stored['responsible_person'] ?? null) && !$responsible instanceof EconomicOperator) || !\is_array($warnings) || !array_all($warnings, static fn (mixed $text, mixed $locale): bool => \is_string($text) && \is_string($locale))) {
            return null;
        }

        try {
            /** @var array<string, string> $warnings */
            return new self($manufacturer, $responsible, $warnings);
        } catch (InvalidValue) {
            return null;
        }
    }
}
