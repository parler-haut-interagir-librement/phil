<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Application;

use Phil\EmailTemplatesBundle\Domain\ValueObject\SenderIdentity;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateKey;

/**
 * The templates whose emails are commercial, a promotion or a reminder, and who sends them: the application says so in
 * its configuration, out of the reach of whoever edits a template. No site sends under the name of another.
 */
final readonly class CommercialTemplates
{
    /**
     * @param list<string>                  $keys  the keys of the commercial templates
     * @param array<string, SenderIdentity> $sites who sends for a site, by its identifier; `''` for the shared scope
     */
    public function __construct(
        private array $keys = [],
        private array $sites = [],
    ) {
    }

    public function has(TemplateKey $key): bool
    {
        return \in_array($key->value, $this->keys, true);
    }

    public function senderOf(Site $site): ?SenderIdentity
    {
        return $this->sites[$site->value] ?? null;
    }
}
