<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Phil\TranslationBundle\Application\Glossaries;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\InMemoryStore;
use Phil\TranslationMemory\Memory\TranslationMemory;
use Phil\TranslationMemory\Segmentation\Granularity;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationMemory\Variants;
use Phil\TranslationUi\Application\DocumentReader;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\Ujo\Document;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the two packages on stores in memory, at a fixed time.
 */
final class World
{
    public const string NOW = '2027-03-01 12:00:00.5 UTC';

    public Documents $documents;

    public Policy $policy;

    public Person $person;

    public MockClock $clock;

    public Segments $segments;

    public InMemoryTermRepository $terms;

    public InMemoryStore $store;

    public TranslationMemory $memory;

    public UjoSegmenter $segmenter;

    public Translations $translations;

    public SiteDocuments $site;

    public DocumentReader $reader;

    /**
     * @param list<string> $variants
     */
    public function __construct(Granularity $granularity = Granularity::Block, array $variants = Variants::DEFAULT)
    {
        $inheriting = new Variants($variants);
        $this->documents = new Documents();
        $this->policy = new Policy();
        $this->person = new Person();
        $this->clock = new MockClock(self::NOW);
        $this->segments = new Segments();
        $this->terms = new InMemoryTermRepository();
        $this->store = new InMemoryStore();
        $this->memory = new TranslationMemory($this->store, variants: $inheriting);
        $this->segmenter = new UjoSegmenter($granularity);
        $this->translations = new Translations($this->segments, $this->memory, new Glossaries($this->terms), $this->segmenter, $this->clock, variants: $inheriting, translators: $this->person, policy: $this->policy);
        $this->site = new SiteDocuments([$this->documents], $this->policy);
        $this->reader = new DocumentReader($this->translations, $this->segmenter);
    }

    /**
     * The page `page:1`, in English unless said otherwise.
     */
    public function page(string ...$paragraphs): SiteDocument
    {
        return $this->documents->add('page:1', Documents::page(...$paragraphs));
    }

    public function translate(SiteDocument $document, string $language, string $target, string $key = 'p1/text'): void
    {
        $this->prepare($document, $language);
        $this->translations->translate($document->reference, LanguageTag::of($language), $key, $target);
    }

    public function suggest(SiteDocument $document, string $language, string $target, string $key = 'p1/text'): void
    {
        $this->prepare($document, $language);
        $this->translations->suggest($document->reference, LanguageTag::of($language), $key, $target);
    }

    public function review(SiteDocument $document, string $language, string $key = 'p1/text'): void
    {
        $this->translations->review($document->reference, LanguageTag::of($language), $key);
    }

    public function prepare(SiteDocument $document, string $language): void
    {
        $this->translations->prepare($document->reference, $document->source->content, $document->source->language, LanguageTag::of($language));
    }

    /**
     * The same content, its source written again.
     */
    public function rewrite(SiteDocument $document, Document $content): SiteDocument
    {
        return $this->documents->add($document->reference, $content, $document->source->language->value, $document->isPublished, title: $document->source->title);
    }

    public function read(SiteDocument $document, string $language): DocumentReading
    {
        return $this->reader->read($document, LanguageTag::of($language));
    }

    public function view(SiteDocument $document, string $language, string $key = 'p1/text'): SegmentView
    {
        return $this->read($document, $language)->find($key) ?? throw new RuntimeException('The content has no text '.$key.'.');
    }

    public function record(string $reference, string $language, string $key = 'p1/text'): SegmentRecord
    {
        return $this->translations->records($reference, LanguageTag::of($language))[$key] ?? throw new RuntimeException('Nothing is stored for '.$key.'.');
    }
}
