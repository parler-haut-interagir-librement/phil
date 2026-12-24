<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use RuntimeException;

/**
 * What is asked does not exist yet, or no longer can happen, in the exchange's current state.
 */
final class NotAvailable extends RuntimeException implements SecretSantaRefusal
{
    public static function notDrawn(): self
    {
        return new self('The exchange is not drawn yet.');
    }

    public static function alreadyDrawn(): self
    {
        return new self('The exchange is already drawn.');
    }

    public static function inPerson(): self
    {
        return new self('An exchange in person keeps no address.');
    }

    public static function addressNotYet(): self
    {
        return new self('Addresses are not shown yet.');
    }

    public static function noAddress(): self
    {
        return new self('Your receiver has not given an address yet.');
    }

    public static function tooManyQuestions(int $max): self
    {
        return new self(\sprintf('A giver asks at most %d questions.', $max));
    }

    public static function alreadyAnswered(): self
    {
        return new self('This question is already answered.');
    }
}
