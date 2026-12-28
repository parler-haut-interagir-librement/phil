<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A translator that is none of those of Symfony.
 */
final class OtherTranslator implements LocaleAwareInterface, TranslatorBagInterface, TranslatorInterface
{
    private string $locale = 'fr';

    /**
     * @param array<mixed> $parameters
     */
    #[Override]
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return $id;
    }

    #[Override]
    public function getLocale(): string
    {
        return $this->locale;
    }

    #[Override]
    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    #[Override]
    public function getCatalogue(?string $locale = null): MessageCatalogue
    {
        return new MessageCatalogue($locale ?? $this->locale);
    }

    #[Override]
    public function getCatalogues(): array
    {
        return [];
    }
}
