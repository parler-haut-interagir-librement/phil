<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Domain\Exception;

use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateKey;
use RuntimeException;

/**
 * A commercial template not rendered for sending, because the configuration does not say who sends it on that site.
 */
final class SenderNotIdentified extends RuntimeException implements EmailTemplatesException
{
    public static function of(TemplateKey $key, Site $site): self
    {
        return new self(\sprintf(
            'The commercial template "%s" is not sent %s: set phil_email_templates.commercial.sender, or commercial.sites for one site, with its name, mailing_address and contact.',
            $key->value,
            $site->isShared() ? 'without its sender' : \sprintf('by the site "%s" without its sender', $site->value),
        ));
    }
}
