<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A translator that writes each key of the domain `phil_easy_read` in brackets, to tell a translated message from its
 * key.
 */
final class BracketTranslator implements TranslatorInterface
{
    /**
     * @param array<array-key, mixed> $parameters
     */
    #[Override]
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return 'phil_easy_read' === $domain ? '['.$id.']' : $id;
    }

    #[Override]
    public function getLocale(): string
    {
        return 'en';
    }
}
