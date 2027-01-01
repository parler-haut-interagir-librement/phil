<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use Override;
use Stringable;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Why a member may not create a group: an English sentence for the logs and the APIs, and the message the page says in
 * its language.
 */
final readonly class CreationRefusal implements TranslatableInterface, Stringable
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(
        private string $sentence,
        private string $key,
        private array $parameters = [],
        private string $domain = 'phil_groups',
    ) {
    }

    #[Override]
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->key, $this->parameters, $this->domain, $locale);
    }

    #[Override]
    public function __toString(): string
    {
        return $this->sentence;
    }
}
