<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * What the press said: the words, who said them, and where they were published.
 */
final readonly class Quote
{
    public const int TEXT_LENGTH = 1000;

    public const int SOURCE_LENGTH = 200;

    /** @var non-empty-string */
    public string $text;

    /** @var non-empty-string */
    public string $source;

    public ?string $url;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $text, string $source, ?string $url = null)
    {
        $this->text = Text::lines($text, self::TEXT_LENGTH, 'text of a quote');
        $this->source = Text::of($source, self::SOURCE_LENGTH, 'source of a quote');
        $this->url = null === $url ? null : Text::address($url, 'a quote');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(Values::string($values, 'text'), Values::string($values, 'source'), Values::optional($values, 'url'));
    }

    /**
     * @return array{text: string, source: string, url: ?string}
     */
    public function toArray(): array
    {
        return ['text' => $this->text, 'source' => $this->source, 'url' => $this->url];
    }
}
