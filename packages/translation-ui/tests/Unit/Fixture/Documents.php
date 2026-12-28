<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\Ujo\Block;
use Phil\Ujo\Document;

/**
 * The contents of a test. It counts what is read of them.
 */
final class Documents implements DocumentProvider
{
    /** @var array<array-key, SiteDocument> */
    public array $all = [];

    public int $found = 0;

    public int $listed = 0;

    #[Override]
    public function references(): iterable
    {
        foreach (array_keys($this->all) as $reference) {
            ++$this->listed;
            yield (string) $reference;
        }
    }

    #[Override]
    public function find(string $reference): ?SiteDocument
    {
        ++$this->found;

        return $this->all[$reference] ?? null;
    }

    /**
     * @param list<string>|null $languages
     */
    public function add(string $reference, Document $content, string $language = 'en', bool $isPublished = true, ?array $languages = null, string $title = ''): SiteDocument
    {
        return $this->all[$reference] = new SiteDocument($reference, new SourceDocument($content, LanguageTag::of($language), $title), $isPublished, null === $languages ? null : array_map(LanguageTag::of(...), $languages));
    }

    /**
     * A page of paragraphs, in the blocks `p1`, `p2`….
     */
    public static function page(string ...$paragraphs): Document
    {
        return new Document(array_map(static fn (int $index, string $text): Block => new Block('p'.($index + 1), 'paragraph', ['text' => $text]), array_keys(array_values($paragraphs)), array_values($paragraphs)));
    }
}
