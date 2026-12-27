<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional\App;

use Override;
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\Ujo\Block;
use Phil\Ujo\Document;

/**
 * The articles of the application, written in English.
 */
final class ArticleDocuments implements DocumentProvider
{
    #[Override]
    public function references(): iterable
    {
        yield from ['article:1', 'article:2', 'article:secret'];
    }

    #[Override]
    public function find(string $reference): ?SiteDocument
    {
        return match ($reference) {
            'article:1' => new SiteDocument($reference, new SourceDocument(self::first(), LanguageTag::of('en'), 'A <new> hall')),
            'article:2' => new SiteDocument($reference, new SourceDocument(new Document(array_map(static fn (int $number): Block => new Block('p'.$number, 'paragraph', ['text' => 'Room number '.$number]), range(1, 120))), LanguageTag::of('en'), 'The rooms'), false, [LanguageTag::of('fr')]),
            'article:secret' => new SiteDocument($reference, new SourceDocument(self::first(), LanguageTag::of('en'), 'Secret')),
            default => null,
        };
    }

    public static function first(): Document
    {
        return new Document([
            new Block('h1', 'header', ['text' => 'A new hall', 'level' => 2]),
            new Block('p1', 'paragraph', ['text' => 'The hall opens on <b>Monday</b>.']),
            new Block('p2', 'paragraph', ['text' => 'Come and see <a href="https://example.org/">the plans</a>.']),
            new Block('i1', 'image', ['file' => ['url' => 'https://example.org/hall.png'], 'caption' => 'The hall', 'alt' => 'A large hall']),
        ]);
    }
}
