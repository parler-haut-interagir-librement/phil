<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Exception;

use Phil\NewsletterBundle\Domain\Exception\NewsletterException;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use RuntimeException;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

/**
 * A site without a `base_url`, whose messages would have no address of its own to link to. Messenger does not retry a
 * message it stops: only the configuration mends it.
 */
final class SiteWithoutBaseUrl extends RuntimeException implements NewsletterException, UnrecoverableExceptionInterface
{
    public static function of(Site $site): self
    {
        return new self(\sprintf('The site "%1$s" has no base address for the links of its messages: set phil_newsletter.sites.%1$s.base_url.', $site->key));
    }
}
