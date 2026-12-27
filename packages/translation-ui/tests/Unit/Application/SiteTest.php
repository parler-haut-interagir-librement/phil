<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use ArrayIterator;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\Policy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SiteDocuments::class)]
#[CoversClass(SiteLanguages::class)]
final class SiteTest extends TestCase
{
    public function testTheContentsOfEveryProvider(): void
    {
        $first = new Documents();
        $second = new Documents();
        $first->add('a', Documents::page('A'));
        $first->add('7', Documents::page('Seven'));

        $second->add('a', Documents::page('Another'));
        $second->add('b', Documents::page('B'));

        $site = new SiteDocuments(new ArrayIterator([$first, $second]), new Policy());

        self::assertSame(['a', '7', 'b'], $site->references(LanguageTag::of('fr')));
        self::assertSame($first->all['a'], $site->get('a'));
        self::assertSame($second->all['b'], $site->get('b'));
        self::assertSame($second->all['b']->source, $site->find('b'));
        self::assertNull($site->get('c'));
        self::assertNull($site->find('c'));
    }

    public function testAReferenceThatCannotBeOneAsksNoProvider(): void
    {
        $documents = new Documents();
        $site = new SiteDocuments([$documents], new Policy());

        self::assertNull($site->get("a\0"));
        self::assertNull($site->get('../a'));
        self::assertSame(0, $documents->found);
    }

    public function testOnlyTheContentsThePersonTranslates(): void
    {
        $documents = new Documents();
        $documents->add('a', Documents::page('A'));
        $documents->add('b', Documents::page('B'));

        $policy = new Policy();
        $policy->languages = ['fr'];
        $policy->hidden = ['b'];

        $site = new SiteDocuments([$documents], $policy);

        self::assertSame(['a'], $site->references(LanguageTag::of('de'), LanguageTag::of('fr')));
        self::assertSame([], $site->references(LanguageTag::of('de')));
        self::assertSame([], $site->references());
    }

    public function testAProviderThatGivesAnotherContent(): void
    {
        $documents = new Documents();
        $documents->all['a'] = $documents->add('b', Documents::page('B'));

        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('The provider of document "a" gave document "b".');
        new SiteDocuments([$documents], new Policy())->get('a');
    }

    public function testAProviderThatNamesAContentWrongly(): void
    {
        $documents = new Documents();
        $documents->all['a/b'] = $documents->add('b', Documents::page('B'));

        $this->expectException(InvalidDocument::class);
        new SiteDocuments([$documents], new Policy())->references(LanguageTag::of('fr'));
    }

    public function testNoMoreThanTenThousandContentsAreListed(): void
    {
        $documents = new Documents();
        $content = $documents->add('b', Documents::page('B'));
        $documents->all = array_fill(1, 10_000, $content);
        self::assertCount(10_000, new SiteDocuments([$documents], new Policy())->references(LanguageTag::of('fr')));

        $documents->all[10_001] = $content;
        $references = new SiteDocuments([$documents], new Policy())->references(LanguageTag::of('fr'));
        self::assertCount(10_000, $references);
        self::assertSame('10000', array_last($references));
    }

    /**
     * Once the list is full, the rest of a provider is not read, nor the next one.
     */
    public function testAFullListStopsReading(): void
    {
        $first = new Documents();
        $first->all = array_fill(1, 10_005, $first->add('b', Documents::page('B')));

        $second = new Documents();
        $second->add('c', Documents::page('C'));
        new SiteDocuments([$first, $second], new Policy())->references(LanguageTag::of('fr'));

        self::assertSame([10_001, 0], [$first->listed, $second->listed]);
    }

    public function testTheLanguagesOfTheSite(): void
    {
        $languages = new SiteLanguages(['fr', 'fr_CA', 'fr-CA', 'zh-Hant-TW']);

        self::assertSame(['fr', 'fr-CA', 'zh-Hant-TW'], array_map(static fn (LanguageTag $language): string => $language->value, $languages->all));
        self::assertSame('fr-CA', $languages->find('fr_CA')?->value);
        self::assertSame('fr-CA', $languages->find('fr-ca')?->value);
        self::assertNull($languages->find('de'));
        self::assertNull($languages->find('not a language'));
    }

    public function testALanguageThatIsNotOne(): void
    {
        try {
            new SiteLanguages(['fr', '!!']);
            self::fail('A language was accepted.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertSame('"!!" is not a language to translate into.', $invalidDocument->getMessage());
            self::assertNotNull($invalidDocument->getPrevious());
        }
    }

    public function testASiteWithoutLanguageSaysWhatToSet(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('Name at least one language to translate into, in "phil_translation_ui.languages".');
        new SiteLanguages([]);
    }
}
