<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * The catalogue files of a test, as the translator of Symfony gives them.
 */
final class Files implements TranslatorBagInterface
{
    /** @var array<string, MessageCatalogue> */
    private array $catalogues = [];

    /** @var array<string, array<string, array<array-key, string>>> what each locale wrote, by domain */
    private array $written = [];

    /**
     * Writes a file whole.
     *
     * @param array<array-key, string> $messages
     */
    public function write(string $locale, string $domain, array $messages, ?string $fallback = null): void
    {
        $this->written[$locale][$domain] = $messages;
        $catalogue = new MessageCatalogue($locale, $this->written[$locale]);

        if (null !== $fallback) {
            $catalogue->addFallbackCatalogue($this->getCatalogue($fallback));
        }

        $this->catalogues[$locale] = $catalogue;
    }

    #[Override]
    public function getCatalogue(?string $locale = null): MessageCatalogue
    {
        return $this->catalogues[$locale ?? 'en'] ??= new MessageCatalogue($locale ?? 'en');
    }

    /**
     * @return list<MessageCatalogue>
     */
    #[Override]
    public function getCatalogues(): array
    {
        return array_values($this->catalogues);
    }
}
