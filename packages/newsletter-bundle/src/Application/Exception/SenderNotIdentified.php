<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Exception;

use Phil\NewsletterBundle\Domain\Exception\NewsletterException;
use RuntimeException;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

/**
 * A sender profile without the name, the mailing address and the contact every commercial message must give: it sends
 * nothing. Messenger does not retry a message it stops: only the configuration mends it.
 */
final class SenderNotIdentified extends RuntimeException implements NewsletterException, UnrecoverableExceptionInterface
{
    public static function of(string $profile): self
    {
        return new self(\sprintf('The sender profile "%1$s" does not say who sends: set phil_newsletter.profiles.%1$s.identity, with its name, mailing_address and contact.', $profile));
    }
}
