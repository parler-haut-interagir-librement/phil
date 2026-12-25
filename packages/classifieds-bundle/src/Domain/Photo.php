<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;

/**
 * A photo of an ad: its identifier in the store of photos, and what it shows, for who does not see it.
 */
final readonly class Photo
{
    public const int ALT_LENGTH = 250;

    public const int ID_LENGTH = 64;

    private function __construct(
        public string $id,
        public string $alt,
    ) {
    }

    /**
     * @throws InvalidAd
     */
    public static function of(string $id, string $alt): self
    {
        return new self($id, self::alt($alt));
    }

    /**
     * @throws InvalidAd
     */
    public function describedAs(string $alt): self
    {
        return new self($this->id, self::alt($alt));
    }

    /**
     * @throws InvalidAd
     */
    public static function alt(string $alt): string
    {
        return PlainText::line($alt, 1, self::ALT_LENGTH)
            ?? throw InvalidAd::because(AdProblem::InvalidAltText, \sprintf('The description of a photo is 1 to %d characters on one line.', self::ALT_LENGTH));
    }
}
