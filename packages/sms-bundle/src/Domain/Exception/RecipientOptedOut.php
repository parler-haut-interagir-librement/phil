<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Exception;

use RuntimeException;

/**
 * The recipient withdrew their consent: nothing is sent to them until they give it again.
 */
final class RecipientOptedOut extends RuntimeException implements SmsExceptionInterface
{
    public static function number(string $number): self
    {
        return new self(\sprintf('The number "%s" withdrew its consent to receive texts.', $number));
    }
}
