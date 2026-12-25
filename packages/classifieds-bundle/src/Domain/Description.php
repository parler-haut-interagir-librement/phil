<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;

/**
 * The text of an ad, plain, its line breaks kept: {@see self::MIN_LENGTH} to {@see self::MAX_LENGTH} characters.
 */
final readonly class Description
{
    public const int MIN_LENGTH = 10;

    public const int MAX_LENGTH = 5_000;

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidAd
     */
    public static function of(string $value): self
    {
        $text = PlainText::lines($value, self::MIN_LENGTH, self::MAX_LENGTH);

        if (null === $text) {
            throw InvalidAd::because(AdProblem::InvalidDescription, \sprintf('A description is %d to %d characters of plain UTF-8 text.', self::MIN_LENGTH, self::MAX_LENGTH));
        }

        return new self($text);
    }
}
