<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\ValueObject;

use Phil\NewsletterBundle\Domain\Model\Template;

/**
 * The layout a campaign names, as its template stood when it was read: its fingerprint is approved with the campaign,
 * and its source is kept by the send run, so that a template changed meanwhile changes no message. A template that is
 * not there is an empty source, which is the house layout.
 */
final readonly class Layout
{
    private function __construct(
        public string $source,
    ) {
    }

    public static function of(?Template $template): self
    {
        return new self($template->source ?? '');
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->source);
    }
}
