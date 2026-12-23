<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A photo or a screenshot of the kit: a medium of phil/media-bundle, whose alternative text, credit and license are
 * those of the medium, and an optional caption.
 */
final readonly class Photo
{
    public const int CAPTION_LENGTH = 300;

    /** @var non-empty-string */
    public string $medium;

    public ?string $caption;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $medium, ?string $caption = null)
    {
        $this->medium = Text::medium($medium, 'a photo');
        $this->caption = Text::optional($caption, self::CAPTION_LENGTH, 'caption of a photo');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(Values::string($values, 'medium'), Values::optional($values, 'caption'));
    }

    /**
     * @return array{medium: string, caption: ?string}
     */
    public function toArray(): array
    {
        return ['medium' => $this->medium, 'caption' => $this->caption];
    }
}
