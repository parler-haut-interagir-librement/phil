<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A link of the kit — the site, a store page, a trailer, a social account —: a label and an HTTPS address or a path
 * of the site.
 */
final readonly class Link
{
    public const int LABEL_LENGTH = 120;

    /** @var non-empty-string */
    public string $label;

    /** @var non-empty-string */
    public string $url;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $label, string $url)
    {
        $this->label = Text::of($label, self::LABEL_LENGTH, 'label of a link');
        $this->url = Text::address($url, 'a link');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(Values::string($values, 'label'), Values::string($values, 'url'));
    }

    /**
     * @return array{label: string, url: string}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'url' => $this->url];
    }
}
